<?php
/**
 * UX round 5, fix: on phones the bell is Flatsome's «HTML 4» element
 * (nav_position_text_top), not «HTML 2» (the top-bar text).
 * Dry run by default; &apply=1 writes. Web use: upload, open as admin, delete.
 *
 * @package woodshop
 */

if ( ! defined( 'ABSPATH' ) ) {
	require __DIR__ . '/wp-load.php';
	if ( ! current_user_can( 'manage_options' ) ) {
		status_header( 403 );
		exit( 'Forbidden' );
	}
	header( 'Content-Type: application/json; charset=utf-8' );
}
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admin-only one-off script.
$apply = ! empty( $_GET['apply'] );
$key   = 'header_mobile_elements_right';
$new   = array( 'html-4', 'account', 'cart' );
$old   = get_theme_mod( $key );
if ( $apply ) {
	set_theme_mod( $key, $new );
}
echo wp_json_encode(
	array(
		'mode' => $apply ? 'apply' : 'dry-run',
		$key   => wp_json_encode( $old ) . ' → ' . wp_json_encode( $new ),
	),
	JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
);
