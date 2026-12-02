<?php
/**
 * Card photo breathing room (owner 1405/09/11): when a product's cover photo
 * is cropped (the product touches an edge) or off-centre, give it free space
 * on all four sides, matched to its background:
 *
 *  - plain studio background → the product is re-centred on a square of the
 *    background colour, the product taking at most 80 % of the side;
 *  - photo with a scene (room, shop) → the whole photo shrinks to 84 % and the
 *    border is filled with a soft, blurred extension of the same photo.
 *
 * The check is deterministic (pixel colours only, no AI). A photo that already
 * has room, or that this script made (file name ending in -cover-room), is
 * left alone, so the script can run again on new products.
 *
 * Usage: php agent/pad-photos.php --check            → list, nothing changed
 *        php agent/pad-photos.php --sample [SKU …]   → agent/runs/pad/*.webp, nothing uploaded
 *        php agent/pad-photos.php --apply  [SKU …]   → replace the cover on the site
 */

declare( strict_types=1 );
require __DIR__ . '/lib.php';
require __DIR__ . '/wc.php';

const PAD_SIZE      = 1600;
const PAD_MIN_EDGE  = 0.035; // Product closer than 3.5 % to an edge = cropped (a soft shadow may come closer).
const PAD_OFFCENTRE = 0.10;  // Left/right (or top/bottom) margins differ by more than 10 %.
const PAD_FILL      = 0.80;  // Plain background: product's longest side on the new square.
const PAD_SCENE     = 0.84;  // Scene: the photo's size inside the new square.

$mode = $argv[1] ?? '';
$only = array_slice( $argv, 2 );
if ( ! in_array( $mode, array( '--check', '--sample', '--apply' ), true ) ) {
	exit( "Usage: --check | --sample [SKU ...] | --apply [SKU ...]\n" );
}
$out_dir = AGENT_ROOT . '/runs/pad';
@mkdir( $out_dir, 0777, true );

/** Largest channel difference between two RGB colours. */
function pad_dist( array $a, array $b ): int {
	return max( abs( $a[0] - $b[0] ), abs( $a[1] - $b[1] ), abs( $a[2] - $b[2] ) );
}

function pad_rgb( GdImage $im, int $x, int $y ): array {
	$c = imagecolorat( $im, $x, $y );
	return array( ( $c >> 16 ) & 255, ( $c >> 8 ) & 255, $c & 255 );
}

/**
 * Background colour, plain or not, and the product box as fractions of the
 * photo (null when nothing stands out from the background).
 *
 * @return array{plain: bool, bg: array, box: ?array}
 */
function pad_analyse( GdImage $src ): array {
	$w  = imagesx( $src );
	$h  = imagesy( $src );
	$sw = 200;
	$sh = (int) round( 200 * $h / $w );
	$s  = imagecreatetruecolor( $sw, $sh );
	imagecopyresampled( $s, $src, 0, 0, 0, 0, $sw, $sh, $w, $h );
	$corner = static function ( int $x0, int $y0 ) use ( $s ): array {
		$sum = array( 0, 0, 0 );
		for ( $x = $x0; $x < $x0 + 6; $x++ ) {
			for ( $y = $y0; $y < $y0 + 6; $y++ ) {
				$p = pad_rgb( $s, $x, $y );
				for ( $i = 0; $i < 3; $i++ ) {
					$sum[ $i ] += $p[ $i ];
				}
			}
		}
		return array_map( static fn( $v ) => intdiv( $v, 36 ), $sum );
	};
	$bg      = $corner( 0, 0 );
	// Plain: all four corners close to the top-left one (studio sweep, soft vignette allowed).
	$plain = pad_dist( $bg, $corner( $sw - 6, 0 ) ) < 24 && pad_dist( $bg, $corner( 0, $sh - 6 ) ) < 40 && pad_dist( $bg, $corner( $sw - 6, $sh - 6 ) ) < 40;
	$l     = $sw;
	$t     = $sh;
	$r     = -1;
	$b     = -1;
	for ( $y = 0; $y < $sh; $y++ ) {
		for ( $x = 0; $x < $sw; $x++ ) {
			if ( $x < $sw * 0.3 && $y > $sh * 0.72 ) {
				continue; // Watermark corner.
			}
			if ( pad_dist( pad_rgb( $s, $x, $y ), $bg ) >= 48 ) {
				$l = min( $l, $x );
				$r = max( $r, $x );
				$t = min( $t, $y );
				$b = max( $b, $y );
			}
		}
	}
	$box = $r < 0 ? null : array( $l / $sw, $t / $sh, ( $r + 1 ) / $sw, ( $b + 1 ) / $sh );
	return array( 'plain' => $plain, 'bg' => $bg, 'box' => $box );
}

/**
 * Does the photo need room? The product (or, in a scene, whatever differs
 * from the top-left corner colour) comes closer than 5 % to an edge, or, on
 * a plain background, sits off-centre.
 */
function pad_needed( GdImage $src, array $a ): bool {
	if ( null === $a['box'] ) {
		return false;
	}
	list( $l, $t, $r, $b ) = $a['box'];
	$ml = $l;
	$mr = 1 - $r;
	$mt = $t;
	$mb = 1 - $b;
	if ( min( $ml, $mr, $mt, $mb ) < PAD_MIN_EDGE ) {
		return true; // Cropped: the product (or the scene) runs into an edge.
	}
	return $a['plain'] && ( abs( $ml - $mr ) > PAD_OFFCENTRE || abs( $mt - $mb ) > PAD_OFFCENTRE + 0.04 );
}

/**
 * New square image with room on all sides. The photo is scaled down (plain
 * background: the product box is centred and takes PAD_FILL of the side;
 * scene: the photo takes PAD_SCENE), the border continues the photo's own
 * edge colours, blurred, and the seam is feathered so no frame shows.
 */
function pad_photo( GdImage $src, array $a ): GdImage {
	$w = imagesx( $src );
	$h = imagesy( $src );
	if ( $a['plain'] && $a['box'] ) {
		list( $l, $t, $r, $b ) = $a['box'];
		$bw = ( $r - $l ) * $w;
		$bh = ( $b - $t ) * $h;
		$k  = min( PAD_FILL * PAD_SIZE / max( $bw, $bh ), PAD_SIZE / max( $w, $h ) );
		$cx = ( $l + $r ) / 2 * $w;
		$cy = ( $t + $b ) / 2 * $h;
	} else {
		$k  = PAD_SCENE * PAD_SIZE / max( $w, $h );
		$cx = $w / 2;
		$cy = $h / 2;
	}
	$dw = (int) round( $w * $k );
	$dh = (int) round( $h * $k );
	$dx = (int) round( PAD_SIZE / 2 - $cx * $k );
	$dy = (int) round( PAD_SIZE / 2 - $cy * $k );
	// Keep the photo inside the square.
	$dx = max( min( $dx, 0 > PAD_SIZE - $dw ? 0 : PAD_SIZE - $dw ), min( 0, PAD_SIZE - $dw ) );
	$dy = max( min( $dy, 0 > PAD_SIZE - $dh ? 0 : PAD_SIZE - $dh ), min( 0, PAD_SIZE - $dh ) );

	$dst = imagecreatetruecolor( PAD_SIZE, PAD_SIZE );
	imagecopyresampled( $dst, $src, $dx, $dy, 0, 0, $dw, $dh, $w, $h );
	$x0 = max( 0, $dx );
	$y0 = max( 0, $dy );
	$x1 = min( PAD_SIZE, $dx + $dw ) - 1;
	$y1 = min( PAD_SIZE, $dy + $dh ) - 1;
	// Stretch the photo's edge rows/columns outwards.
	$strip = max( 2, (int) round( 0.01 * PAD_SIZE ) );
	if ( $y0 > 0 ) {
		imagecopyresampled( $dst, $dst, $x0, 0, $x0, $y0, $x1 - $x0 + 1, $y0, $x1 - $x0 + 1, $strip );
	}
	if ( $y1 < PAD_SIZE - 1 ) {
		imagecopyresampled( $dst, $dst, $x0, $y1 + 1, $x0, $y1 - $strip + 1, $x1 - $x0 + 1, PAD_SIZE - 1 - $y1, $x1 - $x0 + 1, $strip );
	}
	if ( $x0 > 0 ) {
		imagecopyresampled( $dst, $dst, 0, 0, $x0, 0, $x0, PAD_SIZE, $strip, PAD_SIZE );
	}
	if ( $x1 < PAD_SIZE - 1 ) {
		imagecopyresampled( $dst, $dst, $x1 + 1, 0, $x1 - $strip + 1, 0, PAD_SIZE - 1 - $x1, PAD_SIZE, $strip, PAD_SIZE );
	}
	// Blurred copy for the border.
	$small = imagecreatetruecolor( 120, 120 );
	imagecopyresampled( $small, $dst, 0, 0, 0, 0, 120, 120, PAD_SIZE, PAD_SIZE );
	for ( $i = 0; $i < 8; $i++ ) {
		imagefilter( $small, IMG_FILTER_GAUSSIAN_BLUR );
	}
	$blur = imagecreatetruecolor( PAD_SIZE, PAD_SIZE );
	imagecopyresampled( $blur, $small, 0, 0, 0, 0, PAD_SIZE, PAD_SIZE, 120, 120 );
	// Border = blurred; photo = sharp, faded into the border over a short band.
	$band = (int) round( 0.035 * PAD_SIZE );
	for ( $y = 0; $y < PAD_SIZE; $y++ ) {
		for ( $x = 0; $x < PAD_SIZE; $x++ ) {
			$inside = $x >= $x0 && $x <= $x1 && $y >= $y0 && $y <= $y1;
			if ( $inside ) {
				$d = min( $x0 > 0 ? $x - $x0 : $band, $x1 < PAD_SIZE - 1 ? $x1 - $x : $band, $y0 > 0 ? $y - $y0 : $band, $y1 < PAD_SIZE - 1 ? $y1 - $y : $band );
				if ( $d >= $band ) {
					continue;
				}
				$f = $d / $band;
			} else {
				$f = 0.0;
			}
			$p = imagecolorat( $dst, $x, $y );
			$q = imagecolorat( $blur, $x, $y );
			$c = 0;
			foreach ( array( 16, 8, 0 ) as $sh ) {
				$c |= ( (int) round( ( ( $p >> $sh ) & 255 ) * $f + ( ( $q >> $sh ) & 255 ) * ( 1 - $f ) ) ) << $sh;
			}
			imagesetpixel( $dst, $x, $y, $c );
		}
	}
	return $dst;
}

$products = array();
for ( $page = 1; $page < 5; $page++ ) {
	$batch    = wc_request( 'GET', '/wp-json/wc/v3/products?status=publish&per_page=100&page=' . $page );
	$products = array_merge( $products, $batch );
	if ( count( $batch ) < 100 ) {
		break;
	}
}

foreach ( $products as $p ) {
	$sku = (string) $p['sku'];
	if ( ( $only && ! in_array( $sku, $only, true ) ) || empty( $p['images'][0]['src'] ) ) {
		continue;
	}
	$img = $p['images'][0];
	// Already given room by this script (its uploads end in -cover-room): never shrink twice.
	if ( str_contains( (string) $img['src'], '-cover-room' ) ) {
		printf( "%-16s %-6s %s
", $sku, '-', 'ok (done before)' );
		continue;
	}
	$r   = agent_http( 'GET', $img['src'] );
	$src = 200 === $r['code'] ? @imagecreatefromstring( $r['body'] ) : false;
	if ( ! $src ) {
		echo "$sku: could not load the cover\n";
		continue;
	}
	imagepalettetotruecolor( $src );
	$a    = pad_analyse( $src );
	$need = pad_needed( $src, $a );
	printf( "%-16s %-6s %s\n", $sku, $a['plain'] ? 'plain' : 'scene', $need ? 'NEEDS ROOM' : 'ok' );
	if ( ! $need || '--check' === $mode ) {
		continue;
	}
	$file = "$out_dir/$sku-cover-room.webp";
	imagewebp( pad_photo( $src, $a ), $file, 88 );
	if ( '--apply' === $mode ) {
		$new    = wc_media( $file, (string) ( $img['alt'] ?: $p['name'] ) );
		$images = array( array( 'id' => $new ) );
		foreach ( array_slice( $p['images'], 1 ) as $other ) {
			$images[] = array( 'id' => $other['id'] );
		}
		wc_request( 'PUT', '/wp-json/wc/v3/products/' . $p['id'], array( 'images' => $images ), array( 'Content-Type: application/json' ) );
		echo "  → replaced cover with #$new\n";
	}
}
