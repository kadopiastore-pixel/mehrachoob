<?php
/**
 * UX round 7 (owner, 1405/09/08):
 *  1. Homepage gets the «کالکشن‌ها» section ([mw_occasions], arch cards)
 *     between «فضاها» and the dark wholesale band.
 *  2. «فضاها» gets «میز مزه» after «ناهارخوری»: the appetizer-board photo
 *     (mehrachoob-home-serve-board.jpg, uploaded next to this script) is
 *     imported into the media library once.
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
$apply   = ! empty( $_GET['apply'] );
$report  = array( 'mode' => $apply ? 'apply' : 'dry-run' );
$section = '[section class="mw-section mw-home mw-occasions"][mw_occasions][/section]';
$dark    = '[section class="mw-section mw-home mw-dark"]';

$home = get_post( (int) get_option( 'page_on_front' ) );
if ( ! $home ) {
	$report['result'] = 'no front page';
} elseif ( str_contains( $home->post_content, '[mw_occasions' ) ) {
	$report['result'] = 'already there';
} elseif ( ! str_contains( $home->post_content, $dark ) ) {
	$report['result'] = 'wholesale band not found; nothing changed';
} else {
	$new              = str_replace( $dark, $section . "\n" . $dark, $home->post_content );
	$report['result'] = 'collections section added before the wholesale band';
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
// 2. «میز مزه» in the spaces section.
$home = get_post( (int) get_option( 'page_on_front' ) );
if ( $home && ! str_contains( $home->post_content, '|میز مزه|' ) ) {
	$att = get_posts(
		array(
			'post_type'   => 'attachment',
			'name'        => 'mehrachoob-home-serve-board',
			'numberposts' => 1,
			'fields'      => 'ids',
		)
	);
	$id  = $att ? (int) $att[0] : 0;
	$src = __DIR__ . '/mehrachoob-home-serve-board.jpg';
	if ( ! $id && $apply && is_readable( $src ) ) {
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = wp_tempnam( 'mehrachoob-home-serve-board.jpg' );
		copy( $src, $tmp );
		$id = (int) media_handle_sideload(
			array(
				'name'     => 'mehrachoob-home-serve-board.jpg',
				'tmp_name' => $tmp,
			),
			0,
			'میز مزه با تخته‌ی سرو چوبی، پنیر، انجیر، گردو و عسل'
		);
		if ( $id ) {
			update_post_meta( $id, '_wp_attachment_image_alt', 'میز مزه با تخته‌ی سرو چوبی، پنیر، انجیر و گردو' );
		}
	}
	$home = get_post( $home->ID ); // Fresh copy after step 1.
	if ( preg_match( '/(\d+\|ناهارخوری\|[^;"\]]*)/u', $home->post_content, $m ) ) {
		$row             = ( $id ? $id : 'NEW' ) . '|میز مزه|appetizer-dishes|اردوخوری، تخته‌ی سرو و ظرف‌های مزه برای مهمانی';
		$report['mezze'] = ( $id ? 'image #' . $id : 'image will be imported on apply' ) . '; row after: ' . $m[1];
		if ( $apply && $id ) {
			wp_update_post(
				wp_slash(
					array(
						'ID'           => $home->ID,
						'post_content' => str_replace( $m[1], $m[1] . ';' . $row, $home->post_content ),
					)
				)
			);
		}
	} else {
		$report['mezze'] = 'ناهارخوری row not found';
	}
} else {
	$report['mezze'] = 'already there';
}

echo wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
