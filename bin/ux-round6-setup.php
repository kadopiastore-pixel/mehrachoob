<?php
/**
 * UX round 6 (owner, 1405/09/08) on the live store:
 *
 *  1. Phone header: logo back in the middle (hamburger stays on the start side).
 *  2. Sticky header the same height as the normal one, so only colours change.
 *  3. Homepage: the light «بیشتر جستجو می‌شود» section moves up between the
 *     warm «فضاها» band and the dark green wholesale band, so two coloured
 *     sections no longer touch.
 *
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
$report = array(
	'mode'       => $apply ? 'apply' : 'dry-run',
	'theme_mods' => array(),
	'order'      => '',
);

$mods = array(
	'logo_position_mobile'         => 'center',
	'header_mobile_elements_left'  => array( 'menu-icon' ),
	'header_mobile_elements_right' => array( 'html-4', 'account', 'cart' ),
	'header_height_sticky'         => (int) get_theme_mod( 'header_height', 90 ),
);
foreach ( $mods as $key => $value ) {
	$report['theme_mods'][ $key ] = wp_json_encode( get_theme_mod( $key ), JSON_UNESCAPED_UNICODE ) . ' → ' . wp_json_encode( $value, JSON_UNESCAPED_UNICODE );
	if ( $apply ) {
		set_theme_mod( $key, $value );
	}
}

$home = get_post( (int) get_option( 'page_on_front' ) );
if ( $home ) {
	$content = $home->post_content;
	$re_find = '/\[section class="mw-section mw-home mw-searches"\].*?\[\/section\]/su';
	$dark    = '[section class="mw-section mw-home mw-dark"]';
	if ( ! preg_match( $re_find, $content, $m ) || ! str_contains( $content, $dark ) ) {
		$report['order'] = 'sections not found; nothing changed';
	} elseif ( strpos( $content, $m[0] ) < strpos( $content, $dark ) ) {
		$report['order'] = 'already before the wholesale band';
	} else {
		$new = str_replace( $m[0], '', $content );
		$new = preg_replace( '/\n{3,}/', "\n\n", $new );
		$new = str_replace( $dark, $m[0] . "\n" . $dark, $new );
		$report['order'] = 'searches section moved before wholesale (' . strlen( $m[0] ) . ' chars)';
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
