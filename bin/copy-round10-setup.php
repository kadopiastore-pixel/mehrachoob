<?php
/**
 * Homepage copy round 10 (owner, 1405/09/09; docs/HOME-COPY-DRAFT.md):
 *  - hero button verb «دیدن»,
 *  - coffee band: title, text, button,
 *  - serveware tiles: lead,
 *  - spaces: title, lead and the four descriptions,
 *  - haft-sin collection tag renamed «ست یلدا و هفت‌سین» (slug kept).
 * Strings set in theme code (mirrors row, new-in, reels, product cards) and
 * the SEO title ship with the theme / woodshop-core, not here.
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
	'hero_button'   => array( '/(\[button text=")مشاهده(?:\x{200C}ی)? محصولات(")/u', '$1دیدن محصولات$2' ),
	'coffee_title'  => array( '/(\[mw_band[^\]]*\btitle=")صبح‌ها از اینجا شروع می‌شود(")/u', '$1گوشه‌ی قهوه‌ی چوبی$2' ),
	'coffee_button' => array( '/(\[mw_band[^\]]*\blink_text=")خرید لوازم قهوه و چای(")/u', '$1دیدن لوازم قهوه و چای$2' ),
	'coffee_text'   => array( '/کافی‌بار، لوازم اسپرسو، فنجان و جعبه‌ی چای؛ هر چه برای یک گوشه‌ی دنج قهوه لازم دارید، از چوب\./u', 'کافی‌بار برای جا دادن دستگاه و فنجان‌ها، و لوازم کوچک‌تر مثل ماگ‌استند و جعبه‌ی چای.' ),
	'serve_lead'    => array( '/(\[mw_tiles title="ظروف سرو و پذیرایی" lead=")[^"]*(")/u', '$1سینی، کاسه و تخته‌ی سرو چوبی، در اندازه‌های تک‌نفره تا مهمانی$2' ),
	'spaces_title'  => array( '/(\[mw_spaces title=")[^"]*(")/u', '$1خرید بر اساس فضا$2' ),
	'spaces_lead'   => array( '/(\[mw_spaces[^\]]*\blead=")[^"]*(")/u', '$1فضا را انتخاب کنید تا محصولات مناسب همان‌جا را ببینید.$2' ),
	'space_kitchen' => array( '/(\d+\|آشپزخانه\|[^|]*\|)[^;"\]]*/u', '$1تخته‌ی برش، قاشق، کفگیر و ادویه‌دان' ),
	'space_dining'  => array( '/(\d+\|سفره و پذیرایی\|[^|]*\|)[^;"\]]*/u', '$1اردوخوری، سینی و تخته‌ی مزه' ),
	'space_living'  => array( '/(\d+\|نشیمن\|[^|]*\|)[^;"\]]*/u', '$1میز عسلی، شمعدان، ساعت و دیوارکوب' ),
	'space_entry'   => array( '/(\d+\|ورودی\|[^|]*\|)[^;"\]]*/u', '$1آینه‌ی قدی، جاکلیدی و کنسول' ),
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

// Haft-sin collection now also covers Yalda (owner, 1405/09/09): rename the
// tag, keep its slug so links and tagged products stay.
$tag = get_term_by( 'slug', 'haft-sin-set', 'product_tag' );
if ( ! $tag ) {
	$report['yalda_tag'] = 'NOT FOUND';
} elseif ( 'ست یلدا و هفت‌سین' === $tag->name ) {
	$report['yalda_tag'] = 'already renamed';
} else {
	$report['yalda_tag'] = 'rename «' . $tag->name . '» → «ست یلدا و هفت‌سین»';
	if ( $apply ) {
		wp_update_term( $tag->term_id, 'product_tag', array( 'name' => 'ست یلدا و هفت‌سین' ) );
	}
}

echo wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
