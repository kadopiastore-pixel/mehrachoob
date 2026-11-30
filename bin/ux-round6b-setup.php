<?php
/**
 * UX round 6, undo (owner, 1405/09/08): «بیشتر جستجو می‌شود» goes back after
 * the wholesale band, where it was before round 6.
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
if ( $home ) {
	$content  = $home->post_content;
	$searches = '/\[section class="mw-section mw-home mw-searches"\].*?\[\/section\]/su';
	$dark     = '/\[section class="mw-section mw-home mw-dark"\].*?\[\/section\]/su';
	if ( ! preg_match( $searches, $content, $s ) || ! preg_match( $dark, $content, $d ) ) {
		$report['order'] = 'sections not found; nothing changed';
	} elseif ( strpos( $content, $s[0] ) > strpos( $content, $d[0] ) ) {
		$report['order'] = 'already after the wholesale band';
	} else {
		$new             = str_replace( $s[0] . "\n", '', $content );
		$new             = str_replace( $s[0], '', $new );
		$new             = str_replace( $d[0], $d[0] . "\n" . $s[0], $new );
		$report['order'] = 'searches section moved back after wholesale';
		if ( $apply ) {
			wp_update_post(
				wp_slash(
					array(
						'ID'           => $home->ID,
						'post_content' => $new,
					)
				)
			);
		}
	}
}
echo wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
