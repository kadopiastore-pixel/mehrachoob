<?php
/**
 * UX round 8 (owner, 1405/09/08): product bands after a reference design.
 *  1. In the mirrors section, «محبوب‌ترین آینه‌ها» (heading + Flatsome
 *     product slider) becomes [mw_bestsellers] (inc/product-bands.php).
 *  2. [mw_offers]: title «پیشنهاد ویژه», up to 8 products in the row.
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

// 1. Best sellers.
if ( str_contains( $content, '[mw_bestsellers' ) ) {
	$report['bestsellers'] = 'already there';
} elseif ( preg_match( '/<div class="container mw-subhead">.*?<\/div>\s*\[ux_products[^\]]*\](?:\[\/ux_products\])?/su', $content, $m ) ) {
	$content               = str_replace( $m[0], '[mw_bestsellers cat="wooden-mirrors" link="wooden-mirrors"]', $content );
	$report['bestsellers'] = 'replaced: ' . mb_substr( wp_strip_all_tags( $m[0] ), 0, 60 ) . '…';
} else {
	$report['bestsellers'] = 'old heading + slider not found';
}

// 2. Offers.
$before  = $content;
$content = preg_replace_callback(
	'/\[mw_offers\b[^\]]*\]/u',
	static function ( $m ) {
		$s = preg_replace( '/limit="\d+"/', 'limit="8"', $m[0] );
		return preg_replace( '/title="[^"]*"/u', 'title="پیشنهاد ویژه"', $s );
	},
	$content
);
$report['offers'] = $before === $content ? 'no change' : 'title and limit updated';

if ( $apply && $content !== $home->post_content ) {
	wp_update_post(
		wp_slash(
			array(
				'ID'           => $home->ID,
				'post_content' => $content,
			)
		)
	);
}
echo wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
