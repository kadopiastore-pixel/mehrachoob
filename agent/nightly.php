<?php
/**
 * Nightly cover job (docs/AUTOMATION-INTAKE.md, steps 5–7), 23:00:
 *  1. find products whose folder now has {SKU}-cover.(png|jpg|jpeg|webp) made by the owner;
 *  2. QA: a Gemini vision model compares the cover with the original photos and the post facts;
 *  3. reply ONCE under the original post with the cover and the product card:
 *     verdict (accepted / rejected + reasons), name, SKU, category, retail price,
 *     the specs shown on the site and any gaps.
 *     pass → square 1600 WebP, draft product on the site (if API access is set)
 *            and a «✅ approve» button; a human group admin pressing it publishes
 *            the product (bot.php).
 *     fail → the cover is set aside as {SKU}-cover-rejected-n; owner makes a new one.
 *
 * Usage: php agent/nightly.php [--dry] [SKU ...]
 */

declare( strict_types=1 );
require __DIR__ . '/lib.php';
require __DIR__ . '/catalog.php';
require __DIR__ . '/wc.php';
require __DIR__ . '/inbox.php';

const QA_MODEL = 'gemini-3.5-flash';

$dry  = in_array( '--dry', $argv, true );
$only = array_values( array_filter( array_slice( $argv, 1 ), static fn( $a ) => '--dry' !== $a ) );
$log  = array();

foreach ( glob( AGENT_PRODUCTS . '/*/info.json' ) as $info_file ) {
	$dir  = dirname( $info_file );
	$info = json_decode( (string) file_get_contents( $info_file ), true );
	$sku  = $info['sku'];
	if ( $only && ! in_array( $sku, $only, true ) ) {
		continue;
	}
	if ( in_array( $info['status'], array( 'awaiting_approval', 'published' ), true ) ) {
		continue;
	}
	$covers = glob( "$dir/$sku-cover.{png,jpg,jpeg,webp,PNG,JPG,JPEG,WEBP}", GLOB_BRACE );
	if ( ! $covers ) {
		continue;
	}
	$cover   = $covers[0];
	$sources = array_slice( glob( "$dir/$sku-source-*.jpg" ), 0, 4 );

	// ---- QA ---------------------------------------------------------------------
	try {
		$qa = qa_cover( $info, $sources, $cover );
	} catch ( Throwable $e ) {
		$log[] = "$sku | QA error: " . $e->getMessage();
		continue; // Try again tomorrow night.
	}
	$info['qa'] = $qa + array( 'checked_at' => date( 'c' ), 'cover_file' => basename( $cover ) );

	if ( 'pass' !== $qa['verdict'] ) {
		$n       = count( glob( "$dir/$sku-cover-rejected-*" ) ) + 1;
		$set_by  = sprintf( '%s/%s-cover-rejected-%d.%s', $dir, $sku, $n, pathinfo( $cover, PATHINFO_EXTENSION ) );
		$reasons = $qa['issues'] ? "\n• " . implode( "\n• ", $qa['issues'] ) : '';
		$card    = product_card( $info, "❌ کاور رد شد{$reasons}\n↩️ کاور جدید را با نام {$sku}-cover.png در پوشه بگذارید." );
		$info['status']      = 'cover_rejected';
		$info['rejected_at'] = date( 'c' );
		if ( ! $dry ) {
			rename( $cover, $set_by );
			[ $mid, $is_cap ]         = post_card( $info, $set_by, $card, null );
			$info['telegram']['card'] = array( 'message_id' => $mid, 'caption' => $is_cap );
			product_save( $dir, $info );
		}
		$log[] = "$sku | REJECTED | " . implode( ' ; ', $qa['issues'] ) . ( $dry ? "\n$card" : '' );
		continue;
	}

	// ---- Pass: normalise, upload as draft, card with the approve button ---------
	$webp = "$dir/$sku-cover-final.webp"; // 1600×1600 on the brand background.
	$info['status']      = 'awaiting_approval';
	$info['cover_ok_at'] = date( 'c' );
	$notes               = $qa['issues'];
	if ( ! $dry ) {
		cover_finalize( (string) file_get_contents( $cover ), $webp );
		if ( wc_ready() ) {
			try {
				$info['wc_id']       = wc_upload_product( $info, $webp, $sources );
				$info['uploaded_at'] = date( 'c' );
			} catch ( Throwable $e ) {
				$log[] = "$sku | upload failed: " . $e->getMessage();
				$notes[] = 'آپلود پیش‌نویس ناموفق بود؛ با دکمه‌ی تأیید دوباره امتحان می‌شود.';
			}
		} else {
			$notes[] = 'دسترسی API سایت هنوز تنظیم نشده؛ تا آن موقع انتشار ممکن نیست.';
		}
	}
	$card = product_card( $info, '✅ کاور تأیید شد — در انتظار تأیید مدیر برای انتشار', $notes );
	if ( ! $dry ) {
		[ $mid, $is_cap ]         = post_card( $info, $webp, $card, approve_keyboard( $sku ) );
		$info['telegram']['card'] = array( 'message_id' => $mid, 'caption' => $is_cap );
		product_save( $dir, $info );
	}
	$log[] = "$sku | PASS | " . ( isset( $info['wc_id'] ) ? 'draft #' . $info['wc_id'] : 'not uploaded' ) . ( $dry ? "\n$card" : '' );
}

echo ( $dry ? "[DRY RUN]\n" : '' ) . ( $log ? implode( "\n", $log ) : 'No new covers.' ) . "\n";
/**
 * Compare the owner-made cover with the original photos and the facts from the post.
 * Returns ['verdict' => 'pass'|'fail', 'issues' => [Persian strings], 'checks' => [...]].
 */
function qa_cover( array $info, array $sources, string $cover ): array {
	$facts = "Product: {$info['name']}\nDimensions: " . ( $info['dimensions'] ?: 'unknown' ) . "\nMaterial: {$info['wood']}";
	if ( $info['variants'] ) {
		$facts .= "\nSold as separate single pieces in these sizes: " . implode( ', ', array_column( $info['variants'], 'label' ) ) . ' (each size has its own price and code).';
	}
	$prompt = <<<TXT
The first images are ORIGINAL photos of a wooden product from the supplier. The LAST image is a generated e-commerce COVER that must show exactly the same product.
Facts from the supplier post:
$facts

Check the cover strictly:
1. same_product: same shape, proportions, parts (legs, stems, handles, compartments, lids), number of pieces, and wood colour/grain style as the originals? Nothing invented, removed or merged? If the facts say the product is sold as single pieces, the cover must show ONE piece, not a stack or tiered stand.
2. background: plain, light warm grey (#F6F7F6-like), no props, no text, no watermark, no logos.
3. framing: square, product centred, filling roughly 60–90% of the frame, front view.
4. quality: sharp, realistic, even soft lighting, natural shadow.
Answer as JSON only:
{"verdict":"pass"|"fail","issues":["short problem in Persian", ...],"checks":{"same_product":true|false,"background":true|false,"framing":true|false,"quality":true|false}}
Use "fail" if same_product is false or any check is clearly wrong. Minor notes may be listed as issues with verdict "pass".
TXT;
	$parts = array();
	foreach ( array_merge( $sources, array( $cover ) ) as $p ) {
		$mime    = str_ends_with( strtolower( $p ), '.png' ) ? 'image/png' : ( str_ends_with( strtolower( $p ), '.webp' ) ? 'image/webp' : 'image/jpeg' );
		$parts[] = array( 'inline_data' => array( 'mime_type' => $mime, 'data' => base64_encode( (string) file_get_contents( $p ) ) ) );
	}
	$parts[] = array( 'text' => $prompt );
	$r       = agent_http(
		'POST',
		'https://generativelanguage.googleapis.com/v1beta/models/' . QA_MODEL . ':generateContent',
		json_encode(
			array(
				'contents'         => array( array( 'role' => 'user', 'parts' => $parts ) ),
				'generationConfig' => array( 'responseMimeType' => 'application/json', 'temperature' => 0 ),
			)
		),
		array( 'Content-Type: application/json', 'x-goog-api-key: ' . agent_need( 'GEMINI_API_KEY' ) ),
		180
	);
	$j = json_decode( $r['body'], true );
	if ( 200 !== $r['code'] ) {
		throw new RuntimeException( 'HTTP ' . $r['code'] . ' ' . strtok( $j['error']['message'] ?? '', "\n" ) );
	}
	$out = json_decode( (string) ( $j['candidates'][0]['content']['parts'][0]['text'] ?? '' ), true );
	if ( ! is_array( $out ) || ! isset( $out['verdict'] ) ) {
		throw new RuntimeException( 'QA answer was not valid JSON' );
	}
	$out['issues'] = array_values( array_filter( (array) ( $out['issues'] ?? array() ) ) );
	return $out;
}
