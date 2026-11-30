<?php
/**
 * Homepage copy round 11 (owner, 1405/09/09):
 *  - spaces title back to «هر گوشه‌ی خانه را با چوب گرم کنید»,
 *  - serveware tile «تخته سرو» reads «تخته مزه»,
 *  - coffee band eyebrow «قهوه و چای», so it no longer repeats the title
 *    «گوشه‌ی قهوه‌ی چوبی»,
 *  - footer column heading «مهرآچوب» → «درباره‌ی ما», eNamad placeholder text removed.
 * The reels lead ships with the theme (inc/product-bands.php).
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

// Pattern => replacement; each must match once.
$rules = array(
	'spaces_title'   => array( '/(\[mw_spaces title=")[^"]*(")/u', '$1هر گوشه‌ی خانه را با چوب گرم کنید$2' ),
	'mezze_tile'     => array( '/(\[mw_tiles title="ظروف سرو و پذیرایی"[^\]]*\d+\|)تخته سرو(\|)/u', '$1تخته مزه$2' ),
	'coffee_eyebrow' => array( '/(\[mw_band[^\]]*\beyebrow=")گوشه‌ی قهوه(")/u', '$1قهوه و چای$2' ),
);

$new = $content;
foreach ( $rules as $key => $rule ) {
	$new            = preg_replace( $rule[0], $rule[1], $new, 1, $count );
	$report[ $key ] = $count ? 'ok' : 'NOT FOUND';
}
$report['changed'] = $new !== $content;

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

// Footer: the «مهرآچوب» column heading reads «درباره‌ی ما» (owner, round 11).
$footer = get_page_by_path( 'mw-footer', OBJECT, 'blocks' );
if ( ! $footer ) {
	$report['footer_heading'] = 'NOT FOUND (no mw-footer block)';
} else {
	$fnew                     = preg_replace( '#<h3>مهرآچوب</h3>#u', '<h3>درباره‌ی ما</h3>', $footer->post_content, 1, $fcount );
	$report['footer_heading'] = $fcount ? 'ok' : ( str_contains( $footer->post_content, '<h3>درباره‌ی ما</h3>' ) ? 'already done' : 'NOT FOUND' );
	$fnew                     = preg_replace( '#(<div class="mw-enamad">)جای نماد اینماد(</div>)#u', '$1$2', $fnew, 1, $ecount );
	$report['footer_enamad']  = $ecount ? 'ok' : 'NOT FOUND';
	if ( $apply && ( $fcount || $ecount ) ) {
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $footer->ID,
					'post_content' => $fnew,
				)
			)
		);
	}
}
echo wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
