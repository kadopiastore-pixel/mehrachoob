<?php
/**
 * Import Mehra Wood's own mirrors from mano-store.com (owner approval 1405/08,
 * see docs/CATEGORIES.md) as DRAFT products. Prices are copied only as a
 * reference and the products stay drafts until the owner approves the prices.
 *
 * Idempotent: each product is matched by the _mano_id meta. Runs in batches so
 * a shared host does not time out: ?batch=0, ?batch=1, ... (6 products each).
 *
 * Web use (no SSH on the host): copy next to wp-load.php under a random name,
 * open it while logged in as an administrator, then DELETE the copy.
 */

if ( ! defined( 'ABSPATH' ) ) {
	require __DIR__ . '/wp-load.php';
	if ( ! current_user_can( 'manage_options' ) ) {
		status_header( 403 );
		exit( 'Forbidden' );
	}
	header( 'Content-Type: application/json; charset=utf-8' );
}
@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

const MW_BATCH_SIZE = 6;
$batch              = isset( $_GET['batch'] ) ? max( 0, (int) $_GET['batch'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

// Mano product id => [English slug, clean Persian name (null = keep)].
$map = array(
	// Floor mirrors (mano category 202).
	20528 => array( 'floor-mirror-rectangle', null ),
	20525 => array( 'floor-mirror-deforme-economy', null ),
	20520 => array( 'floor-mirror-zhina', 'آینه قدی ژینا' ),
	20511 => array( 'floor-mirror-deforme-wave-super-beech', 'آینه قدی دفرمه موج‌دار چوب سوپر راش' ),
	20505 => array( 'floor-mirror-rira', null ),
	20503 => array( 'floor-mirror-rectangle-economy', null ),
	20498 => array( 'floor-mirror-diba', null ),
	20493 => array( 'floor-mirror-pardis', null ),
	20487 => array( 'floor-mirror-deforme', null ),
	20481 => array( 'floor-mirror-window', 'آینه قدی پنجره‌ای' ),
	20475 => array( 'floor-mirror-deforme-wave', 'آینه قدی دفرمه موج‌دار' ),
	20462 => array( 'floor-mirror-deniz', null ),
	20457 => array( 'floor-mirror-dome', null ),
	20453 => array( 'floor-mirror-darya', null ),
	20449 => array( 'floor-mirror-levin-1', 'آینه قدی لوین ۱' ),
	20445 => array( 'floor-mirror-abtin', null ),
	20440 => array( 'floor-mirror-dome-economy', null ),
	20436 => array( 'floor-mirror-sky', null ),
	20432 => array( 'floor-mirror-levin-2', 'آینه قدی لوین ۲' ),
	// Tabletop mirrors (mano category 259).
	20708 => array( 'tabletop-mirror-dome-economy', 'آینه رومیزی گنبدی پایه چوبی اقتصادی' ),
	20123 => array( 'tabletop-mirror-autumn-leaf', 'آینه رومیزی برگ خزان' ),
	20119 => array( 'tabletop-mirror-deforme-walnut', 'آینه رومیزی دفرمه چوب گردو' ),
);

// ---- Categories: wooden-mirrors > floor-mirrors / tabletop-mirrors ----------
function mw_cat( $slug, $name, $parent = 0 ) {
	$t = get_term_by( 'slug', $slug, 'product_cat' );
	if ( $t ) {
		return (int) $t->term_id;
	}
	$r = wp_insert_term( $name, 'product_cat', array( 'slug' => $slug, 'parent' => $parent ) );
	return is_wp_error( $r ) ? 0 : (int) $r['term_id'];
}
$root  = mw_cat( 'wooden-mirrors', 'آینه چوبی' );
$cats  = array(
	202 => mw_cat( 'floor-mirrors', 'آینه قدی', $root ),
	259 => mw_cat( 'tabletop-mirrors', 'آینه رومیزی', $root ),
);

// ---- Fetch source -------------------------------------------------------------
$source = array();
foreach ( array_keys( $cats ) as $mano_cat ) {
	$res = wp_remote_get( "https://mano-store.com/wp-json/wc/store/v1/products?category=$mano_cat&per_page=100", array( 'timeout' => 30 ) );
	if ( is_wp_error( $res ) ) {
		exit( wp_json_encode( array( 'error' => $res->get_error_message() ) ) );
	}
	foreach ( json_decode( wp_remote_retrieve_body( $res ), true ) as $p ) {
		$p['_mano_cat']        = $mano_cat;
		$source[ $p['id'] ] = $p;
	}
}
$ids   = array_keys( $map );
$slice = array_slice( $ids, $batch * MW_BATCH_SIZE, MW_BATCH_SIZE );

/**
 * Turn mano's short description lines into clean attributes.
 * Example input: "ابعاد : ارتفاع 180\nچوب روس\nآینه برند دماوند".
 */
function mw_parse_short( $html ) {
	$lines = array_filter( array_map( 'trim', preg_split( '/\R/u', wp_strip_all_tags( $html ) ) ) );
	$attr  = array();
	foreach ( $lines as $l ) {
		$l = preg_replace( '/\s+/u', ' ', $l );
		if ( preg_match( '/ارتفاع\s*:?\s*([0-9۰-۹]+)/u', $l, $m ) ) {
			$attr['ارتفاع'] = strtr( $m[1], array_combine( preg_split( '//u', '۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY ), range( 0, 9 ) ) ) . ' سانتی‌متر';
		} elseif ( preg_match( '/^(چوب|جنس)/u', $l ) ) {
			$attr['جنس'] = trim( preg_replace( '/^جنس\s*/u', '', $l ) );
		} elseif ( preg_match( '/برند\s+(.+)$/u', $l, $m ) ) {
			$attr['سازنده'] = trim( $m[1] );
		}
	}
	return $attr;
}

$done = array();
foreach ( $slice as $mano_id ) {
	if ( empty( $source[ $mano_id ] ) ) {
		$done[] = array( 'mano_id' => $mano_id, 'status' => 'missing at source' );
		continue;
	}
	$p     = $source[ $mano_id ];
	$slug  = $map[ $mano_id ][0];
	$name  = $map[ $mano_id ][1] ? $map[ $mano_id ][1] : trim( preg_replace( '/\s+/u', ' ', $p['name'] ) );
	$div   = 10 ** (int) $p['prices']['currency_minor_unit'];
	$price = (int) round( (int) $p['prices']['regular_price'] / $div ); // Integer toman (docs/DEV-RULES.md).

	$existing   = get_posts(
		array(
			'post_type'   => 'product',
			'post_status' => 'any',
			'meta_key'    => '_mano_id',
			'meta_value'  => $mano_id,
			'fields'      => 'ids',
			'numberposts' => 1,
		)
	);
	$product    = $existing ? wc_get_product( $existing[0] ) : new WC_Product_Simple();
	$is_new     = ! $existing;
	$attributes = mw_parse_short( $p['short_description'] );

	if ( $is_new ) {
		$product->set_status( 'draft' ); // Published only after the owner approves the price.
	}
	$product->set_name( $name );
	$product->set_slug( $slug );
	$product->set_category_ids( array_filter( array( $root, $cats[ $p['_mano_cat'] ] ) ) );
	$product->set_stock_status( $p['is_in_stock'] ? 'instock' : 'onbackorder' ); // Not at the supplier → pre-order, 3 weeks (owner 1405/09/10).
	$product->set_short_description( '' );
	$product->set_description( "<p>* ۲۵۰ هزار تومان هزینه‌ی بسته‌بندی جداگانه</p>
<p>ارسال به سراسر ایران با باربری</p>" ); // Owner 1405/09/10.

	$wc_attrs = array();
	foreach ( $attributes as $label => $value ) {
		if ( 'سازنده' === $label ) {
			continue; // Brand line kept as meta only; the owner decides what to show.
		}
		$a = new WC_Product_Attribute();
		$a->set_name( $label );
		$a->set_options( array( $value ) );
		$a->set_visible( true );
		$wc_attrs[] = $a;
	}
	$product->set_attributes( $wc_attrs );

	$product_id = $product->save();
	update_post_meta( $product_id, '_mano_id', $mano_id );
	update_post_meta( $product_id, '_mano_sku', $p['sku'] );
	update_post_meta( $product_id, '_mano_permalink', rawurldecode( $p['permalink'] ) );
	update_post_meta( $product_id, '_mano_price_reference', $price ); // Reference only; see review sheet.
	if ( ! empty( $attributes['سازنده'] ) ) {
		update_post_meta( $product_id, '_mano_brand', $attributes['سازنده'] );
	}

	// Images: only on first import (owner replacements are never overwritten).
	$imported = 0;
	if ( ! get_post_thumbnail_id( $product_id ) ) {
		$gallery = array();
		foreach ( $p['images'] as $i => $im ) {
			$att = media_sideload_image( $im['src'], $product_id, $name, 'id' );
			if ( is_wp_error( $att ) ) {
				continue;
			}
			update_post_meta( $att, '_wp_attachment_image_alt', $name );
			update_post_meta( $att, '_mano_src', $im['src'] );
			++$imported;
			if ( 0 === $i ) {
				set_post_thumbnail( $product_id, $att );
			} else {
				$gallery[] = $att;
			}
		}
		$product = wc_get_product( $product_id );
		$product->set_gallery_image_ids( $gallery );
		$product->save();
	}

	$done[] = array(
		'id'        => $product_id,
		'mano_id'   => $mano_id,
		'name'      => $name,
		'slug'      => $slug,
		'ref_price' => $price,
		'stock'     => $p['is_in_stock'] ? 'instock' : 'onbackorder',
		'attrs'     => $attributes,
		'images'    => $imported,
		'status'    => $is_new ? 'created (draft)' : 'updated',
	);
}

echo wp_json_encode(
	array(
		'batch'      => $batch,
		'next_batch' => ( $batch + 1 ) * MW_BATCH_SIZE < count( $ids ) ? $batch + 1 : null,
		'total'      => count( $ids ),
		'products'   => $done,
	),
	JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
);
