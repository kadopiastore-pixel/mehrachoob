<?php
/**
 * Give products their English slugs from Woodshop\Core\Catalog\ProductSlugs
 * (FR-1.9), matched by SKU. Idempotent. Also renames «آینه قدی لوین» to
 * «آینه قدی لوین ۱» (owner, 1405/09/10: known as Levin 1 and Levin 2).
 *
 * Run with WP-CLI:   wp eval-file bin/product-slugs-setup.php [dry]
 * Or on a host without SSH: copy it next to wp-load.php under a random name,
 * open it while logged in as an administrator, then DELETE the copy.
 */

if ( ! defined( 'ABSPATH' ) ) {
	require __DIR__ . '/wp-load.php';
	if ( ! current_user_can( 'manage_options' ) ) {
		status_header( 403 );
		exit( 'Forbidden' );
	}
	header( 'Content-Type: application/json; charset=utf-8' );
	$mw_dry = isset( $_GET['dry'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
} else {
	$mw_dry = in_array( 'dry', isset( $args ) ? (array) $args : array(), true );
}

if ( ! class_exists( \Woodshop\Core\Catalog\ProductSlugs::class ) ) {
	exit( "woodshop-core is not active\n" );
}

$log = array( $mw_dry ? 'DRY RUN' : 'LIVE RUN' );
foreach ( \Woodshop\Core\Catalog\ProductSlugs::BY_SKU as $sku => $slug ) {
	$id = wc_get_product_id_by_sku( $sku );
	if ( ! $id ) {
		$log[] = "missing $sku";
		continue;
	}
	$product = wc_get_product( $id );
	$changed = array();

	if ( 'MIR-MHC-015' === $sku && 'آینه قدی لوین' === $product->get_name() ) {
		$product->set_name( 'آینه قدی لوین ۱' );
		$changed[] = 'name';
	}
	if ( $product->get_slug() !== $slug ) {
		$taken = get_page_by_path( $slug, OBJECT, 'product' );
		if ( $taken && (int) $taken->ID !== (int) $id ) {
			$log[] = "conflict $sku: «$slug» is used by #{$taken->ID}";
			continue;
		}
		$changed[] = urldecode( $product->get_slug() ) . " => $slug";
		$product->set_slug( $slug );
	}

	if ( ! $changed ) {
		$log[] = "ok $sku $slug";
		continue;
	}
	if ( ! $mw_dry ) {
		$product->save();
	}
	$log[] = "#$id $sku: " . implode( ', ', $changed );
}

echo wp_json_encode( $log, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ), "\n";
