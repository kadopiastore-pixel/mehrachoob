<?php
/**
 * Mehra Wood child theme. Visual changes only (PRD §2.4).
 *
 * @package woodshop-child
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/inc/category-visibility.php';
require_once __DIR__ . '/inc/collections.php';
require_once __DIR__ . '/inc/worlds.php';
require_once __DIR__ . '/inc/home-sections.php';
require_once __DIR__ . '/inc/back-to-top.php';
require_once __DIR__ . '/inc/product-card.php';
require_once __DIR__ . '/inc/size-guide.php';
require_once __DIR__ . '/inc/plp.php';
require_once __DIR__ . '/inc/round5.php';
require_once __DIR__ . '/inc/occasions.php';
require_once __DIR__ . '/inc/product-bands.php';

add_action(
	'wp_enqueue_scripts',
	static function () {
		$version = wp_get_theme()->get( 'Version' );

		// Self-hosted Persian font (FR-1.1: WOFF2 + font-display: swap).
		wp_enqueue_style(
			'woodshop-child-fonts',
			get_stylesheet_directory_uri() . '/assets/css/fonts.css',
			array(),
			$version
		);

		wp_enqueue_style(
			'woodshop-child',
			get_stylesheet_uri(),
			array( 'flatsome-main', 'woodshop-child-fonts' ),
			$version
		);

		// Line icons (Lucide, ISC) in place of Flatsome's icon font.
		wp_enqueue_style(
			'woodshop-child-icons',
			get_stylesheet_directory_uri() . '/assets/css/icons.css',
			array( 'woodshop-child' ),
			$version
		);

		// Mega menu row with scroll arrows.
		wp_enqueue_script(
			'woodshop-child-mega-menu',
			get_stylesheet_directory_uri() . '/assets/js/mega-menu.js',
			array(),
			$version,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'woodshop-child-mega-menu',
			'mwMegaMenu',
			array(
				'next' => __( 'بعدی', 'woodshop-child' ),
				'prev' => __( 'قبلی', 'woodshop-child' ),
			)
		);
	},
	20
);

/**
 * Mega menu: show the category image next to each product-category sub item
 * (reference: walnutaddicted.com). Falls back to the parent category image,
 * so a new sub-category is never shown without a picture.
 */
add_filter(
	'nav_menu_item_title',
	static function ( $title, $item, $args, $depth ) {
		if ( 1 !== (int) $depth || 'product_cat' !== $item->object ) {
			return $title;
		}
		$location = isset( $args->theme_location ) ? $args->theme_location : '';
		if ( ! in_array( $location, array( 'primary', 'primary_mobile' ), true ) ) {
			return $title;
		}

		$term_id  = (int) $item->object_id;
		$thumb_id = (int) get_term_meta( $term_id, 'thumbnail_id', true );
		if ( ! $thumb_id ) {
			$term = get_term( $term_id, 'product_cat' );
			if ( $term instanceof WP_Term && $term->parent ) {
				$thumb_id = (int) get_term_meta( $term->parent, 'thumbnail_id', true );
			}
		}
		if ( ! $thumb_id ) {
			return $title;
		}

		$img = wp_get_attachment_image(
			$thumb_id,
			'thumbnail',
			false,
			array(
				'alt'      => '',
				'loading'  => 'lazy',
				'decoding' => 'async',
			)
		);
		return $img ? '<span class="mw-mm-thumb">' . $img . '</span><span class="mw-mm-label">' . $title . '</span>' : $title;
	},
	10,
	4
);

/**
 * Preload the font so the first paint already uses Estedad.
 */
add_action(
	'wp_head',
	static function () {
		printf(
			'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
			esc_url( get_stylesheet_directory_uri() . '/assets/fonts/Estedad-VF.woff2' )
		);
	},
	1
);

/**
 * Use the same font in the block editor and UX Builder previews.
 */
add_action(
	'enqueue_block_editor_assets',
	static function () {
		wp_enqueue_style(
			'woodshop-child-fonts',
			get_stylesheet_directory_uri() . '/assets/css/fonts.css',
			array(),
			wp_get_theme()->get( 'Version' )
		);
	}
);

/**
 * One <h1> per page. The homepage heroes were authored with two, so demote
 * every later heading in the content to <h2> at render time (the stored
 * content stays untouched and the first slide keeps the real H1).
 */
add_filter(
	'the_content',
	static function ( $content ) {
		if ( is_admin() || false === stripos( $content, '<h1' ) ) {
			return $content;
		}

		$seen = 0;
		return preg_replace_callback(
			'#<h1(\s[^>]*)?>(.*?)</h1>#is',
			static function ( $match ) use ( &$seen ) {
				++$seen;
				if ( 1 === $seen ) {
					return $match[0];
				}
				return '<h2' . ( $match[1] ?? '' ) . '>' . $match[2] . '</h2>';
			},
			$content
		);
	},
	20
);

// SEO head tags and homepage schema live in woodshop-core (Woodshop\Core\Seo\Head).
