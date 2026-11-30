<?php
/**
 * UX round 9 (owner, 1405/09/08):
 *  1. «فضاها» back to four spaces: «میز مزه» merges into the dining space,
 *     renamed «سفره و پذیرایی» (its own photo; the mezze photo goes).
 *  2. Check that the photo of the Yalda/Nowruz collection
 *     (attachment «mehrachoob-home-serve-table») exists.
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
$content = $home->post_content;

// 1. Spaces.
$new = preg_replace( '/;\d+\|میز مزه\|[^;"\]]*/u', '', $content, 1, $removed );
$new = preg_replace( '/(\d+)\|ناهارخوری\|[^|]*\|[^;"\]]*/u', '$1|سفره و پذیرایی|wooden-serveware|ظرف سرو، اردوخوری و تخته‌ی مزه برای سفره و مهمانی', $new, 1, $renamed );
$report['spaces'] = 'mezze row removed: ' . $removed . ', dining renamed: ' . $renamed;
if ( $apply && $new !== $content ) {
	wp_update_post(
		wp_slash(
			array(
				'ID'           => $home->ID,
				'post_content' => $new,
			)
		)
	);
}

// 2. Collection photo.
$att                 = get_posts(
	array(
		'post_type'   => 'attachment',
		'name'        => 'mehrachoob-home-serve-table',
		'numberposts' => 1,
		'fields'      => 'ids',
	)
);
$report['yalda_photo'] = $att ? 'found #' . $att[0] : 'MISSING';

echo wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
