<?php
/**
 * Daily intake (docs/AUTOMATION-INTAKE.md, steps 1–2), 08:00: take the posts
 * queued by bot.php, parse each product, assign category + SKU (with size
 * code N / S / M / L), download the photos into agent/products/{SKU}/ with a
 * ready-to-paste Gemini prompt. Nothing is posted in the group now: the group
 * hears about a product only once its cover is checked (nightly.php).
 * Posts that cannot be coded are kept in data/issues.json for the 18:00 report.
 *
 * Usage: php agent/ingest.php [--dry]   (--dry: no folders, queue kept)
 */

declare( strict_types=1 );
require __DIR__ . '/lib.php';
require __DIR__ . '/catalog.php';
require __DIR__ . '/wc.php';
require __DIR__ . '/inbox.php';

$dry = in_array( '--dry', $argv, true );
@mkdir( AGENT_DATA . '/raw', 0777, true );
@mkdir( AGENT_PRODUCTS, 0777, true );

if ( ! $dry ) {
	try {
		tg_collect( 0 ); // Picks up anything bot.php has not queued yet.
	} catch ( Throwable $e ) {
		echo 'collect skipped: ' . $e->getMessage() . "\n"; // 409 while bot.php is long-polling: fine.
	}
}

$files = glob( AGENT_DATA . '/queue/*.json' );
if ( ! $files ) {
	echo "Nothing new.\n";
	exit( 0 );
}

// Group messages into posts (album = one post).
$posts = array();
foreach ( $files as $f ) {
	$u   = json_decode( (string) file_get_contents( $f ), true );
	$m   = $u['message'] ?? $u['channel_post'];
	$key = $m['media_group_id'] ?? ( 'm' . $m['message_id'] );
	$p   = &$posts[ $key ];
	$p['photos'] = $p['photos'] ?? array();
	if ( ! empty( $m['photo'] ) ) {
		$p['photos'][] = $m['photo'];
	}
	if ( ! empty( $m['caption'] ) || ! empty( $m['text'] ) ) {
		$p['caption']    = $m['caption'] ?? $m['text'];
		$p['message_id'] = $m['message_id'];
	}
	$p['message_id'] = $p['message_id'] ?? $m['message_id'];
	$p['album'][]    = $m['message_id']; // Every photo of the post, so a reply on any of them finds the product.
	$p['chat_id']    = (int) $m['chat']['id'];
	$p['origin']     = $m['forward_origin']['chat']['title'] ?? $m['forward_origin']['sender_user_name'] ?? ( $p['origin'] ?? '' );
	$p['has_doc']    = ( $p['has_doc'] ?? false ) || ! empty( $m['document'] );
	unset( $p );
}

$reg     = registry_load();
$issues  = is_file( AGENT_DATA . '/issues.json' ) ? json_decode( (string) file_get_contents( AGENT_DATA . '/issues.json' ), true ) : array();
$summary = array();
$issue   = static function ( array $post, string $text ) use ( &$issues, &$summary ) {
	$issues[]  = array( 'chat_id' => $post['chat_id'], 'message_id' => $post['message_id'], 'text' => $text, 'at' => date( 'c' ) );
	$summary[] = "issue | msg {$post['message_id']} | $text";
};

foreach ( $posts as $post ) {
	if ( empty( $post['caption'] ) ) {
		if ( $post['has_doc'] ) {
			$issue( $post, 'فایل/PDF دریافت شد؛ پردازش فایل هنوز در اتوماسیون نیست.' );
		} elseif ( $post['photos'] ) {
			$issue( $post, 'پست متن (نام، کد، قیمت) ندارد.' );
		}
		continue;
	}

	$data = parse_caption( $post['caption'] );
	$cls  = classify( $data['name'] );
	$sup  = supplier_code( $post['origin'] ) ?? 'UNK';
	if ( 'UNK' === $sup ) {
		$data['flags'][] = 'تأمین‌کننده ناشناخته: «' . $post['origin'] . '»';
	}
	if ( ! $cls ) {
		$issue( $post, "«{$data['name']}»: دسته تشخیص داده نشد." );
		continue;
	}
	[ $cat, $cat_slug, $sub_slug ] = $cls;
	// No supplier code in the post (e.g. Mano's mirrors): the product name is the
	// registry key instead, so a re-forward of the same post still finds its SKU.
	// parse_caption() already flagged «کد تأمین‌کننده پیدا نشد» for the card.
	$keys = $data['codes'] ?: array( name_key( $data['name'] ) );

	[ $base, $is_new ] = assign_sku( $reg, $cat, $sup, $keys );
	$twin              = name_taken( $data['name'], $base );
	if ( $twin ) {
		$data['flags'][] = "نام تکراری با {$twin}؛ یک کلمه‌ی متمایز (فرم، رنگ، اندازه) اضافه کنید";
	}
	$sku               = product_sku( $base, (bool) $data['variants'] );
	if ( ! $is_new && ( product_dir( $base ) || product_dir( "$base-N" ) ) ) {
		$summary[] = "duplicate | {$data['name']} | $base";
		continue;
	}

	// Sizes → one variation each: {BASE}-S / -M / -L.
	$variants = array();
	$codes    = size_codes( array_column( $data['variants'], 'label' ) );
	$fallback = false;
	foreach ( $data['variants'] as $i => $v ) {
		[ $vb, $vbasis ] = price_base( $sup, (string) $v['code'], (int) $v['cost'] );
		$fallback        = $fallback || ( 'wholesale' === $vbasis && $v['cost'] > 0 );
		$variants[]      = array(
			'sku'           => "$base-{$codes[$i]}",
			'size'          => $codes[ $i ],
			'label'         => $v['label'],
			'supplier_code' => $v['code'],
			'cost'          => $v['cost'],
			'price_base'    => $vb,
			'price_basis'   => $vbasis,
			'retail'        => retail_price( $vb ),
		);
	}
	[ $pb, $pbasis ] = price_base( $sup, (string) ( $data['codes'][0] ?? '' ), (int) $data['cost'] );
	if ( ! $variants && 'wholesale' === $pbasis && $data['cost'] > 0 ) {
		$fallback = true;
	}
	if ( $fallback && 'MAN' === $sup ) {
		$data['flags'][] = 'قیمت در سایت مانو پیدا نشد؛ قیمت = عمده‌ی پست + ۳۰٪';
	}
	if ( count( $variants ) > 3 ) {
		$data['flags'][] = 'بیش از ۳ سایز؛ کد سایزها را بررسی کنید';
	}

	$dir = AGENT_PRODUCTS . '/' . $sku;
	$n   = 0;
	if ( ! $dry ) {
		@mkdir( $dir, 0777, true );
		foreach ( $post['photos'] as $sizes ) {
			$tmp = tg_download_photo( $sizes, $dir );
			rename( $tmp, sprintf( '%s/%s-source-%d.jpg', $dir, $sku, ++$n ) );
		}
	}

	$info = array(
		'sku'            => $sku,
		'base_sku'       => $base,
		'name'           => $data['name'],
		'source_name'    => $data['source_name'],
		'category'       => $cat_slug,
		'subcategory'    => $sub_slug,
		'supplier'       => $sup,
		'supplier_codes' => $data['codes'],
		'dimensions'     => $data['dimensions'],
		'wood'           => $data['wood'],
		'cost'           => $data['cost'],
		'price_base'     => $pb,
		'price_basis'    => $pbasis,
		'retail'         => retail_price( $pb ),
		'variants'       => $variants,
		'photos'         => $n,
		'flags'          => $data['flags'],
		'telegram'       => array( 'chat_id' => $post['chat_id'], 'message_id' => $post['message_id'], 'album' => $post['album'] ),
		'caption'        => $post['caption'],
		'status'         => 'waiting_cover',
		'received_at'    => date( 'c' ),
	);
	if ( ! $dry ) {
		product_save( $dir, $info );
		write_prompt( $dir, $info );
	}
	$summary[] = "new | {$data['name']} | $sku | $cat_slug/$sub_slug" . ( $data['flags'] ? ' | ' . implode( '; ', $data['flags'] ) : '' );
}

if ( ! $dry ) {
	registry_save( $reg );
	file_put_contents( AGENT_DATA . '/issues.json', json_encode( $issues, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) );
	foreach ( $files as $f ) {
		rename( $f, AGENT_DATA . '/raw/' . basename( $f ) );
	}
}
echo ( $dry ? "[DRY RUN]\n" : '' ) . implode( "\n", $summary ) . "\n";
