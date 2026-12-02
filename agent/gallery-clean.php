<?php
/**
 * Gallery clean-up (owner request 1405/09/09): every supplier photo in a product
 * gallery becomes a SQUARE image without the supplier's marks.
 *
 *  - Photos with overlays (Mano's mirrors from mano-store.com: title banner, code
 *    box, «صنایع دستی چوبی مانو / mano_woodcraft» box, grey side panels):
 *    a Gemini image model removes the overlays and returns a 1:1 photo; a second
 *    Gemini call checks that the product is unchanged and no text/logo is left.
 *    If that check fails, the deterministic crop below is used instead.
 *  - Plain photos (the Telegram posts): Gemini only reports the product's box;
 *    the square crop itself is computed here, so the product is never cut. When the
 *    product is taller than the photo is wide, the square is filled out at the sides
 *    with a blurred copy of the photo.
 *
 * The cover (first image of the 11 agent products) is never touched.
 *
 * Usage: php agent/gallery-clean.php --sample ID[:index] ...   → agent/gallery-samples/, nothing uploaded
 *        php agent/gallery-clean.php --apply [ID ...]           → replace gallery images on the site
 */

declare( strict_types=1 );
require __DIR__ . '/lib.php';
require __DIR__ . '/catalog.php';
require __DIR__ . '/wc.php';

const CLEAN_IMAGE_MODEL = 'gemini-3.1-flash-image';
const CLEAN_SIZE        = 1200;
const CLEAN_LOG         = AGENT_DATA . '/gallery-clean.json';

$apply  = in_array( '--apply', $argv, true );
$sample = in_array( '--sample', $argv, true );
$ids    = array_values( array_filter( array_slice( $argv, 1 ), static fn( $a ) => ! str_starts_with( $a, '--' ) ) );
if ( ! $apply && ! $sample ) {
	exit( "Usage: --sample ID[:index] ... | --apply [ID ...]\n" );
}
$tmp = AGENT_ROOT . '/gallery-samples';
@mkdir( $tmp, 0777, true );
$done = is_file( CLEAN_LOG ) ? json_decode( (string) file_get_contents( CLEAN_LOG ), true ) : array();

if ( $sample ) {
	foreach ( $ids as $arg ) {
		[ $id, $idx ] = array_pad( explode( ':', $arg ), 2, null );
		$p            = wc_request( 'GET', "/wp-json/wc/v3/products/$id?_fields=id,sku,name,images" );
		foreach ( $p['images'] as $k => $im ) {
			if ( null !== $idx && (int) $idx !== $k ) {
				continue;
			}
			$src = "$tmp/{$p['sku']}-$k-before.jpg";
			file_put_contents( $src, agent_http( 'GET', $im['src'], null, array(), 120 )['body'] );
			$r = clean_photo( $src, $p['name'], "$tmp/{$p['sku']}-$k-after.jpg" );
			echo "{$p['sku']} #$k | {$r['method']}" . ( $r['note'] ? " | {$r['note']}" : '' ) . "\n";
		}
	}
	exit( 0 );
}

// ---- Apply: every product on the site --------------------------------------------
$products = array();
for ( $page = 1; $page < 10; $page++ ) {
	$batch = wc_request( 'GET', "/wp-json/wc/v3/products?per_page=100&page=$page&status=any&_fields=id,sku,name,images" );
	if ( ! $batch ) {
		break;
	}
	$products = array_merge( $products, $batch );
}
foreach ( $products as $p ) {
	if ( ! $p['images'] || ( $ids && ! in_array( (string) $p['id'], $ids, true ) ) ) {
		continue;
	}
	$has_cover = (bool) preg_match( '/-cover-final/', basename( $p['images'][0]['src'] ) );
	$new       = array();
	$changed   = false;
	foreach ( $p['images'] as $k => $im ) {
		if ( ( 0 === $k && $has_cover ) || isset( $done[ (string) $im['id'] ] ) ) {
			$new[] = array( 'id' => $im['id'] ); // Cover, or already a cleaned image.
			continue;
		}
		try {
			$src = "$tmp/{$p['sku']}-$k-before.jpg";
			file_put_contents( $src, agent_http( 'GET', $im['src'], null, array(), 120 )['body'] );
			$out = "$tmp/{$p['sku']}-$k-square.jpg";
			$r   = clean_photo( $src, $p['name'], $out );
			$mid = wc_media( $out, $p['name'] );
			$new[]                   = array( 'id' => $mid );
			$done[ (string) $mid ]   = array( 'from' => $im['id'], 'sku' => $p['sku'], 'method' => $r['method'], 'note' => $r['note'], 'at' => date( 'c' ) );
			$changed                 = true;
			echo "{$p['sku']} #$k | {$im['id']} → $mid | {$r['method']}" . ( $r['note'] ? " | {$r['note']}" : '' ) . "\n";
		} catch ( Throwable $e ) {
			$new[] = array( 'id' => $im['id'] );
			echo "{$p['sku']} #$k | ERROR " . $e->getMessage() . "\n";
		}
		file_put_contents( CLEAN_LOG, json_encode( $done, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) );
	}
	if ( $changed ) {
		wc_request( 'PUT', "/wp-json/wc/v3/products/{$p['id']}", array( 'images' => $new ), array( 'Content-Type: application/json' ) );
		echo "{$p['sku']} | gallery updated\n";
	}
}

/**
 * Square, mark-free version of one photo. Returns ['method' => ..., 'note' => ...].
 */
function clean_photo( string $src, string $name, string $out ): array {
	$look = retry( static fn() => gemini_json(
		"Product photo of «{$name}» (a wooden product). Answer as JSON only:\n" .
		'{"overlays": true|false, "box": [ymin, xmin, ymax, xmax]}' . "\n" .
		'"overlays": true if the image has added graphics on top of the photo: text banners, product codes, shop names, logos, social handles, or decorative panels/frames around the photo. Labels that are physically in the scene (price tags on shelves) are NOT overlays.' . "\n" .
		'"box": bounding box of the main product (all of it, including legs, handles, stand), normalised 0–1000.',
		array( image_part( $src ) )
	) );
	$look = isset( $look[0] ) ? $look[0] : $look;
	$box  = array_map( 'intval', (array) ( $look['box'] ?? array( 0, 0, 1000, 1000 ) ) );

	if ( ! empty( $look['overlays'] ) ) {
		try {
			$g = retry( static fn() => gemini_image(
				CLEAN_IMAGE_MODEL,
				'Remove every added graphic from this photo: text banners, product codes, shop names, logos, social media handles, and the decorative grey side panels/frame around the photo. ' .
				'Return only the real underlying photograph as a square 1:1 image, extending the real background naturally where the panels were. ' .
				'Do NOT change the product in any way: same shape, proportions, wood colour, grain, mirror reflection and every detail. Do not add anything. No text, no logos, no watermark.',
				array( $src )
			) );
			$cand = $out . '.cand.png';
			file_put_contents( $cand, $g['png'] );
			$qa = retry( static fn() => gemini_json(
				"The first image is the ORIGINAL photo of «{$name}». The second is an edited version that should only remove added text/logos/panels.\n" .
				'Answer as JSON only: {"same_product": true|false, "marks_left": true|false, "issue": "short reason in Persian or empty"}' . "\n" .
				'"same_product": the product has the same shape, proportions, parts, colour and details (nothing invented, removed or merged). "marks_left": any text, code, shop name, handle or logo is still visible.',
				array( image_part( $src ), image_part( $cand ) )
			) );
			$qa = isset( $qa[0] ) ? $qa[0] : $qa;
			if ( ! empty( $qa['same_product'] ) && empty( $qa['marks_left'] ) ) {
				square_save( imagecreatefromstring( (string) file_get_contents( $cand ) ), $out );
				unlink( $cand );
				return array( 'method' => 'gemini-clean', 'note' => '' );
			}
			unlink( $cand );
			$note = 'ویرایش Gemini رد شد: ' . ( $qa['issue'] ?? '' );
		} catch ( Throwable $e ) {
			$note = 'Gemini: ' . $e->getMessage();
		}
		square_crop( $src, $box, $out );
		return array( 'method' => 'crop (overlays may remain)', 'note' => $note );
	}
	square_crop( $src, $box, $out );
	return array( 'method' => 'crop', 'note' => '' );
}

/** Deterministic square around the product box (0–1000); blurred side fill when it cannot fit. */
function square_crop( string $src, array $box, string $out ): void {
	$im = imagecreatefromstring( (string) file_get_contents( $src ) );
	$w  = imagesx( $im );
	$h  = imagesy( $im );
	[ $y0, $x0, $y1, $x1 ] = array( $box[0] * $h / 1000, $box[1] * $w / 1000, $box[2] * $h / 1000, $box[3] * $w / 1000 );
	$need = (int) ceil( max( $x1 - $x0, $y1 - $y0 ) * 1.08 ); // Product + a small margin.
	$side = max( min( $w, $h ), min( $need, max( $w, $h ) ) );
	$cx   = ( $x0 + $x1 ) / 2;
	$cy   = ( $y0 + $y1 ) / 2;
	$sx   = (int) round( min( max( $cx - $side / 2, 0 ), max( $w - $side, 0 ) ) );
	$sy   = (int) round( min( max( $cy - $side / 2, 0 ), max( $h - $side, 0 ) ) );
	$sq   = imagecreatetruecolor( $side, $side );
	if ( $side > $w || $side > $h ) {
		// Blurred, enlarged copy as the backdrop, the real photo centred on top.
		$bg = imagecreatetruecolor( 64, 64 );
		imagecopyresampled( $bg, $im, 0, 0, 0, 0, 64, 64, $w, $h );
		for ( $i = 0; $i < 6; $i++ ) {
			imagefilter( $bg, IMG_FILTER_GAUSSIAN_BLUR );
		}
		imagecopyresampled( $sq, $bg, 0, 0, 0, 0, $side, $side, 64, 64 );
		imagefilter( $sq, IMG_FILTER_BRIGHTNESS, 25 );
		$cw = min( $w, $side );
		$ch = min( $h, $side );
		imagecopy( $sq, $im, (int) ( ( $side - $cw ) / 2 ), (int) ( ( $side - $ch ) / 2 ), $side > $w ? 0 : $sx, $side > $h ? 0 : $sy, $cw, $ch );
	} else {
		imagecopy( $sq, $im, 0, 0, $sx, $sy, $side, $side );
	}
	square_save( $sq, $out );
}

function square_save( GdImage $im, string $out ): void {
	$s   = min( imagesx( $im ), imagesy( $im ) );
	$dst = imagecreatetruecolor( CLEAN_SIZE, CLEAN_SIZE );
	imagecopyresampled( $dst, $im, 0, 0, (int) ( ( imagesx( $im ) - $s ) / 2 ), (int) ( ( imagesy( $im ) - $s ) / 2 ), CLEAN_SIZE, CLEAN_SIZE, $s, $s );
	imagejpeg( $dst, $out, 88 );
}

function image_part( string $path ): array {
	$head = (string) file_get_contents( $path, false, null, 0, 12 );
	$mime = str_starts_with( $head, "\x89PNG" ) ? 'image/png' : ( str_contains( $head, 'WEBP' ) ? 'image/webp' : 'image/jpeg' );
	return array( 'inline_data' => array( 'mime_type' => $mime, 'data' => base64_encode( (string) file_get_contents( $path ) ) ) );
}

/** Gemini through the proxy times out now and then: three tries, short pause between. */
function retry( callable $fn, int $tries = 3 ) {
	for ( $i = 1; ; $i++ ) {
		try {
			return $fn();
		} catch ( Throwable $e ) {
			if ( $i >= $tries ) {
				throw $e;
			}
			sleep( 5 );
		}
	}
}
