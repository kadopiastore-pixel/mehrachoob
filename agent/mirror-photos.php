<?php
/**
 * Owner's final mirror photos → the mirror's gallery on the site (owner, 1405/09/09–10).
 *
 * Folder: products/mirore/{SKU}/ — everything except the old Mano photos ({SKU}-n.jpg).
 * Order: a name with «cover» / «کاور» first, then names starting with a number
 * (1, 2, 3 …), then the rest («Untitled», detail shots).
 * Every photo is centre-cropped to a 1200 px square; the FIRST one (the cover)
 * always gets the logo watermark (cover_watermark(): light logo on a dark corner).
 * The gallery is replaced; the folder then moves to products/Done/{SKU} with a DONE.txt.
 *
 * Usage: php agent/mirror-photos.php [--dry] [SKU ...]   new photos in products/mirore
 *        php agent/mirror-photos.php --redo SKU ...       again, from products/Done/{SKU}
 */

declare( strict_types=1 );
require __DIR__ . '/lib.php';
require __DIR__ . '/catalog.php';
require __DIR__ . '/wc.php';

const MIRROR_DIR  = AGENT_PRODUCTS . '/mirore';
const MIRROR_LOG  = AGENT_DATA . '/mirror-photos.json';
const MIRROR_SIZE = 1200;

$dry  = in_array( '--dry', $argv, true );
$redo = in_array( '--redo', $argv, true );
$only = array_values( array_filter( array_slice( $argv, 1 ), static fn( $a ) => ! str_starts_with( $a, '--' ) ) );
$log  = is_file( MIRROR_LOG ) ? json_decode( (string) file_get_contents( MIRROR_LOG ), true ) : array();
$tmp  = AGENT_DATA . '/mirror-tmp';
@mkdir( $tmp, 0777, true );

$dirs = $redo ? array_map( static fn( $s ) => AGENT_DONE . "/$s", $only ) : glob( MIRROR_DIR . '/MIR-*', GLOB_ONLYDIR );
foreach ( $dirs as $dir ) {
	$sku = basename( $dir );
	if ( ( $only && ! in_array( $sku, $only, true ) ) || ! is_dir( $dir ) ) {
		continue;
	}
	$files = mirror_final_photos( $dir, $sku );
	if ( ! $files ) {
		continue;
	}
	$p = wc_request( 'GET', '/wp-json/wc/v3/products?status=any&sku=' . rawurlencode( $sku ) . '&_fields=id,name,images,permalink' );
	if ( ! $p ) {
		echo "$sku | not on the site\n";
		continue;
	}
	$p = $p[0];
	echo "$sku #{$p['id']} | " . implode( ', ', array_map( 'basename', $files ) ) . ( $dry ? " [dry]\n" : "\n" );
	if ( $dry ) {
		continue;
	}
	$images = array();
	foreach ( $files as $k => $f ) {
		$out      = "$tmp/$sku-" . ( $k + 1 ) . '.webp';
		mirror_square( $f, $out, 0 === $k );
		$images[] = array( 'id' => wc_media( $out, $p['name'] ) );
		unlink( $out );
	}
	$r            = wc_request( 'PUT', "/wp-json/wc/v3/products/{$p['id']}", array( 'images' => $images ), array( 'Content-Type: application/json' ) );
	$log[ $sku ]  = array(
		'id'          => $p['id'],
		'old'         => array_column( $p['images'], 'id' ),
		'new'         => array_column( $r['images'], 'id' ),
		'files'       => array_map( 'basename', $files ),
		'watermarked' => true,
		'at'          => date( 'c' ),
	);
	file_put_contents( MIRROR_LOG, json_encode( $log, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) );
	$done = product_done( $dir );
	file_put_contents(
		"$done/DONE.txt",
		'تمام‌شده: ' . date( 'Y-m-d' ) . "\nروی سایت: #{$p['id']} — " . rawurldecode( (string) $p['permalink'] ) .
		"\nعکس‌های سایت (به ترتیب، اولی با واترمارک): " . implode( '، ', $log[ $sku ]['files'] ) .
		"\nفایل‌های {$sku}-n.jpg عکس‌های قدیمی مانو هستند و دیگر روی سایت نیستند.\n"
	);
	echo "$sku | gallery: " . implode( ',', $log[ $sku ]['new'] ) . ' | ' . ( $done === $dir ? 'folder stays' : 'moved to Done' ) . "\n";
}

/** The owner's photos in order (see the header); the old Mano photos are skipped. */
function mirror_final_photos( string $dir, string $sku ): array {
	$files = array();
	foreach ( glob( "$dir/*.{jpg,jpeg,png,webp,JPG,JPEG,PNG,WEBP}", GLOB_BRACE ) as $f ) {
		if ( ! preg_match( '/^' . preg_quote( $sku, '/' ) . '-\d+\.jpg$/i', basename( $f ) ) ) {
			$files[] = $f;
		}
	}
	$rank = static function ( string $f ): array {
		$n = pathinfo( $f, PATHINFO_FILENAME );
		if ( preg_match( '/cover|کاور/iu', $n ) ) {
			return array( 0, 0, $n );
		}
		return preg_match( '/^(\d+)/', $n, $m ) ? array( 1, (int) $m[1], $n ) : array( 2, 0, $n );
	};
	usort( $files, static fn( $a, $b ) => $rank( $a ) <=> $rank( $b ) );
	return $files;
}

/** Centre square, 1200 px WebP; the cover gets the watermark. */
function mirror_square( string $src, string $out, bool $watermark ): void {
	$im   = imagecreatefromstring( (string) file_get_contents( $src ) );
	$w    = imagesx( $im );
	$h    = imagesy( $im );
	$side = min( $w, $h );
	$dst  = imagecreatetruecolor( MIRROR_SIZE, MIRROR_SIZE );
	imagecopyresampled( $dst, $im, 0, 0, intdiv( $w - $side, 2 ), intdiv( $h - $side, 2 ), MIRROR_SIZE, MIRROR_SIZE, $side, $side );
	if ( $watermark ) {
		cover_watermark( $dst );
	}
	imagewebp( $dst, $out, 88 );
}
