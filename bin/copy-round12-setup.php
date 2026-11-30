<?php
/**
 * Homepage copy round 12 (owner, 1405/09/09): the serveware tile
 * «تخته مزه» reads «تخته سرو و مزه».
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
$apply  = ! empty( $_GET['apply'] );
$report = array( 'mode' => $apply ? 'apply' : 'dry-run' );

$home = get_post( (int) get_option( 'page_on_front' ) );
if ( ! $home ) {
	exit( wp_json_encode( array( 'error' => 'no front page' ) ) );
}
$new = preg_replace( '/(\[mw_tiles title="ظروف سرو و پذیرایی"[^\]]*\d+\|)تخته مزه(\|)/u', '$1تخته سرو و مزه$2', $home->post_content, 1, $count );
$report['mezze_tile'] = $count ? 'ok' : 'NOT FOUND';

if ( $apply && $count ) {
	wp_update_post(
		wp_slash(
			array(
				'ID'           => $home->ID,
				'post_content' => $new,
			)
		)
	);
}

echo wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
