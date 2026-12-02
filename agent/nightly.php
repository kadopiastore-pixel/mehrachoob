<?php
/**
 * Nightly cover job (docs/AUTOMATION-INTAKE.md, steps 5–7), 23:00:
 *  1. find products whose folder now has a cover made by the owner: {SKU}-cover.(png|jpg|jpeg|webp),
 *     or — when it was saved under another name (Untitled.webp, a Gemini download…) —
 *     the newest other image in the folder (find_cover()); it is renamed to {SKU}-cover.*;
 *  2. QA: a Gemini vision model compares the cover with the original photos and the post facts;
 *  3. reply ONCE under the original post with the cover and the product card:
 *     verdict (accepted / rejected + reasons), name, SKU, category, retail price,
 *     the specs shown on the site and any gaps.
 *     pass → square 1600 WebP, draft product on the site (if API access is set)
 *            and two buttons: «✅ approved, publish» and «✏️ needs a fix».
 *            Uploaded products move to products/Done/{SKU}.
 *            Only a human group admin can press them (bot.php); a fix request
 *            is then written as a reply and applied at once (edits.php).
 *     fail → the cover is set aside as {SKU}-cover-rejected-n; owner makes a new one.
 *
 * Usage: php agent/nightly.php [--dry] [SKU ...]
 */

declare( strict_types=1 );
require __DIR__ . '/lib.php';
require __DIR__ . '/catalog.php';
require __DIR__ . '/wc.php';
require __DIR__ . '/inbox.php';

$dry  = in_array( '--dry', $argv, true );
$only = array_values( array_filter( array_slice( $argv, 1 ), static fn( $a ) => '--dry' !== $a ) );
$log  = array();

// Anything already on the site but still among the open folders (a move that
// failed because the folder was open in Explorer) goes to Done now.
foreach ( glob( AGENT_PRODUCTS . '/*/info.json' ) as $info_file ) {
	$i = json_decode( (string) file_get_contents( $info_file ), true );
	if ( ! empty( $i['wc_id'] ) && ! $dry ) {
		$moved = product_done( dirname( $info_file ) ) !== dirname( $info_file );
		$log[] = "{$i['sku']} | on the site → " . ( $moved ? 'moved to Done' : 'move to Done failed' );
	}
}

foreach ( glob( AGENT_PRODUCTS . '/*/info.json' ) as $info_file ) {
	$dir  = dirname( $info_file );
	$info = json_decode( (string) file_get_contents( $info_file ), true );
	$sku  = $info['sku'];
	if ( $only && ! in_array( $sku, $only, true ) ) {
		continue;
	}
	if ( in_array( $info['status'], array( 'awaiting_approval', 'needs_edit', 'published' ), true ) ) {
		continue;
	}
	$cover = find_cover( $dir, $sku );
	if ( ! $cover ) {
		continue;
	}
	if ( ! str_starts_with( basename( $cover ), "$sku-cover." ) ) {
		$named = "$dir/$sku-cover." . strtolower( pathinfo( $cover, PATHINFO_EXTENSION ) );
		$log[] = "$sku | cover found as «" . basename( $cover ) . '»' . ( $dry ? '' : ' → renamed to ' . basename( $named ) );
		if ( ! $dry ) {
			rename( $cover, $named );
			$cover = $named;
		}
	}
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
			$info['telegram']['card'] = post_card( $info, $set_by, $card, null );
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
	$info['notes'] = $notes;
	$card          = product_card( $info, card_header( $info ), $notes );
	if ( ! $dry ) {
		// Telegram gets the copy with the info band (tagline + Instagram); the site keeps the plain cover.
		$share                    = cover_share( $cover, "$dir/$sku-telegram.jpg", $webp );
		$info['telegram']['card'] = post_card( $info, $share, $card, card_keyboard( $sku ) );
		product_save( $dir, $info );
		if ( ! empty( $info['wc_id'] ) ) {
			product_done( $dir ); // On the site (as a draft): files are finished.
		}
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
	$out = gemini_json( $prompt, $parts );
	if ( ! isset( $out['verdict'] ) && isset( $out[0]['verdict'] ) ) {
		$out = $out[0]; // The model sometimes wraps the object in a list.
	}
	if ( ! isset( $out['verdict'] ) ) {
		throw new RuntimeException( 'QA answer has no verdict' );
	}
	$out['issues'] = array_values( array_filter( (array) ( $out['issues'] ?? array() ) ) );
	return $out;
}

/**
 * The owner's cover for this product. The exact name {SKU}-cover.* wins; otherwise
 * the newest image that is not a supplier photo, a rejected/final cover or a
 * lifestyle shot, and is newer than the last rejected cover (so an old attempt
 * left in the folder is never sent twice). A name containing «cover» is preferred.
 */
function find_cover( string $dir, string $sku ): ?string {
	$exact = glob( "$dir/$sku-cover.{png,jpg,jpeg,webp,PNG,JPG,JPEG,WEBP}", GLOB_BRACE );
	if ( $exact ) {
		return $exact[0];
	}
	$rejected_at = 0;
	foreach ( glob( "$dir/$sku-cover-rejected-*" ) as $r ) {
		$rejected_at = max( $rejected_at, (int) filemtime( $r ) );
	}
	$found = array();
	foreach ( glob( "$dir/*.{png,jpg,jpeg,webp,PNG,JPG,JPEG,WEBP}", GLOB_BRACE ) as $f ) {
		$name = basename( $f );
		if ( preg_match( '/-source-\d+\.|-cover-rejected-|-cover-final|-telegram.|lifestyle/i', $name ) || filemtime( $f ) <= $rejected_at ) {
			continue;
		}
		$found[] = $f;
	}
	$rank = static fn( string $f ): array => array( false !== stripos( basename( $f ), 'cover' ), (int) filemtime( $f ) );
	usort( $found, static fn( $a, $b ) => $rank( $b ) <=> $rank( $a ) );
	return $found[0] ?? null;
}
