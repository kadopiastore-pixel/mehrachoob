<?php
/**
 * UX round 5 (owner, 1405/09/08): mobile header after Tikamoon, a hero that
 * moves on phones, categories as a 3×3 grid on phones, Khaya-like serving
 * tiles, the «فضاها» section after Nkuku's mobile «Shop by room», and small
 * fixes (one-line «همه‌ی آینه‌ها», a quieter coffee text).
 * Styles: assets/css/round5.css (site-wide: the header is on every page).
 * Script: assets/js/home.js (front page only).
 *
 * @package woodshop-child
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'wp_enqueue_scripts',
	static function () {
		$version = wp_get_theme()->get( 'Version' );
		wp_enqueue_style( 'mw-round5', get_stylesheet_directory_uri() . '/assets/css/round5.css', array( 'woodshop-child' ), $version );

		// Front page, and the space pages (their product row uses the same rail).
		$space = is_page() && has_shortcode( (string) get_post_field( 'post_content', get_queried_object_id() ), 'mw_space' );
		if ( ! is_front_page() && ! $space ) {
			return;
		}
		wp_enqueue_script(
			'mw-home',
			get_stylesheet_directory_uri() . '/assets/js/home.js',
			array(),
			$version,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	},
	40
);

// WordPress 6.7+ adds sizes="auto" to lazy images; in the stacked «فضاها»
// photos and the sideways rails that picks a 360px file, blurry on phones.
// Every image here already has its own sizes attribute.
add_filter( 'wp_img_tag_add_auto_sizes', '__return_false' );
