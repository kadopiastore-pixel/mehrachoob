<?php
/**
 * Homepage SEO data fix (FR-1.9), idempotent. Run once on each site after
 * deploying woodshop-core with Woodshop\Core\Seo:
 *
 * 1. Homepage: the first <h1> becomes HomeSeo::H1 (owner, 1405/09/05: mirrors
 *    and wooden decor, not "handmade"); every other <h1> is stored as <h2>.
 * 2. "Handmade" claims in the hero kicker, footer block and top bar are
 *    replaced (the products are generally not handmade).
 * 3. Placeholder alt "تصویر موقت" becomes descriptive alt (or empty alt for
 *    background art). Images the owner already re-described are left alone.
 *
 * Run with WP-CLI:   wp eval-file bin/seo-home-setup.php
 * Or on a host without SSH: copy it next to wp-load.php under a random name,
 * open it while logged in as an administrator, then DELETE the copy.
 */

if ( ! defined( 'ABSPATH' ) ) {
	require __DIR__ . '/wp-load.php';
	if ( ! current_user_can( 'manage_options' ) ) {
		status_header( 403 );
		exit( 'Forbidden' );
	}
	header( 'Content-Type: application/json; charset=utf-8' );
}

if ( ! class_exists( \Woodshop\Core\Seo\HomeSeo::class ) ) {
	exit( "woodshop-core is not active\n" );
}

$log = array();

// Old text => new text. Only exact matches change, so owner edits survive.
$mw_copy = array(
	'مهرآچوب · ساخت دست'                               => 'مهرآچوب · پخش عمده و تکی',
	'محصولات چوبی دست‌ساز، از کارگاه ما به خانه‌ی شما.' => 'پخش عمده و تکی آینه، ظروف و محصولات دکوراتیو چوبی.',
);

// ---- 1 + 2. Homepage content -------------------------------------------------
$front_id = (int) get_option( 'page_on_front' );
$front    = $front_id ? get_post( $front_id ) : null;
if ( $front ) {
	$content = strtr( $front->post_content, $mw_copy );
	$seen    = 0;
	$content = preg_replace_callback(
		'#<h1(\s[^>]*)?>(.*?)</h1>#is',
		static function ( $m ) use ( &$seen ) {
			++$seen;
			if ( 1 === $seen ) {
				return '<h1' . ( $m[1] ?? '' ) . '>' . esc_html( \Woodshop\Core\Seo\HomeSeo::H1 ) . '</h1>';
			}
			return '<h2' . ( $m[1] ?? '' ) . '>' . $m[2] . '</h2>';
		},
		$content
	);
	if ( $content !== $front->post_content ) {
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $front_id,
					'post_content' => $content,
				)
			)
		);
		$log[] = "homepage $front_id updated ($seen h1 found)";
	} else {
		$log[] = "homepage $front_id already up to date";
	}
} else {
	$log[] = 'no static front page';
}

// ---- 2. Footer block and top bar --------------------------------------------
$footer = get_page_by_path( 'mw-footer', OBJECT, 'blocks' );
if ( $footer ) {
	$new = strtr( $footer->post_content, $mw_copy );
	if ( $new !== $footer->post_content ) {
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $footer->ID,
					'post_content' => $new,
				)
			)
		);
		$log[] = "footer block {$footer->ID} updated";
	}
}
$topbar = (string) get_theme_mod( 'topbar_left', '' );
$new    = str_replace( 'ساخت دست ایرانی', 'فروش عمده و تکی', $topbar );
if ( $new !== $topbar ) {
	set_theme_mod( 'topbar_left', $new );
	$log[] = 'topbar_left updated';
}

// ---- 3. Image alt text ---------------------------------------------------------
$ids = get_posts(
	array(
		'post_type'   => 'attachment',
		'post_status' => 'inherit',
		'meta_key'    => '_mw_placeholder',
		'fields'      => 'ids',
		'numberposts' => 100,
	)
);
foreach ( $ids as $id ) {
	$name = (string) get_post_meta( $id, '_mw_placeholder', true );
	$alt  = \Woodshop\Core\Seo\HomeSeo::placeholder_alt( $name );
	$old  = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
	if ( null === $alt || 'تصویر موقت' !== $old ) {
		continue;
	}
	update_post_meta( $id, '_wp_attachment_image_alt', $alt );
	$log[] = "alt $id $name => " . ( '' === $alt ? '(empty)' : $alt );
}
foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'meta_key' => '_mw_theme_photo', 'fields' => 'ids', 'numberposts' => 20 ) ) as $id ) {
	$old = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
	if ( str_contains( $old, ' دست‌ساز' ) ) {
		update_post_meta( $id, '_wp_attachment_image_alt', str_replace( ' دست‌ساز', '', $old ) );
		$log[] = "alt $id theme photo: removed «دست‌ساز»";
	}
}

echo wp_json_encode( $log, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ), "\n";
