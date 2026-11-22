<?php
/**
 * Apply the owner-approved mirror prices and publish (owner, 1405/08/27:
 * "use the prices from the same source" = mano-store reference prices).
 *
 * - Products imported by bin/import-mano-mirrors.php carry _mano_price_reference.
 * - Price > 0: set the regular price (integer toman) and publish.
 * - Price 0 (no price at the source): leave as draft for the owner.
 * - Fixes the source typo "بنده آهنی" → "بدنه آهنی".
 *
 * Web use: copy next to wp-load.php under a random name, open it while logged
 * in as an administrator, then DELETE the copy.
 */

if ( ! defined( 'ABSPATH' ) ) {
	require __DIR__ . '/wp-load.php';
	if ( ! current_user_can( 'manage_options' ) ) {
		status_header( 403 );
		exit( 'Forbidden' );
	}
	header( 'Content-Type: application/json; charset=utf-8' );
}

$ids = get_posts(
	array(
		'post_type'   => 'product',
		'post_status' => array( 'draft', 'publish', 'pending', 'private' ),
		'meta_key'    => '_mano_id',
		'fields'      => 'ids',
		'numberposts' => -1,
	)
);

$out = array();
foreach ( $ids as $id ) {
	$product = wc_get_product( $id );
	$price   = (int) get_post_meta( $id, '_mano_price_reference', true );

	// Typo fix in the material attribute.
	$attrs = $product->get_attributes();
	foreach ( $attrs as $a ) {
		if ( $a instanceof WC_Product_Attribute && ! $a->is_taxonomy() ) {
			$a->set_options( array_map( static fn( $v ) => str_replace( 'بنده آهنی', 'بدنه آهنی', $v ), $a->get_options() ) );
		}
	}
	$product->set_attributes( $attrs );

	if ( $price > 0 ) {
		$product->set_regular_price( (string) $price ); // Integer toman, no decimals.
		$product->set_status( 'publish' );
		$state = 'published';
	} else {
		$state = 'kept draft (no price at source)';
	}
	$product->save();
	$out[] = array(
		'id'    => $id,
		'name'  => $product->get_name(),
		'price' => $price,
		'state' => $state,
	);
}

echo wp_json_encode( $out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
