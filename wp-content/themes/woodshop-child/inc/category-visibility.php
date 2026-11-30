<?php
/**
 * Empty categories (no published product yet), owner 1405/09/06:
 * - Menus (mega menu, mobile): full menu, empty categories included (owner,
 *   1405/09/08). MW_MENU_HIDE_EMPTY turns hiding there back on.
 * - Footer category links: hidden until the first product is published.
 * - Homepage sections: still shown, with «به‌زودی» (owner, later the same
 *   day: «بزار توی هوم پیج باشه، فقط ایندکس نشن»). MW_HOME_HIDE_EMPTY turns
 *   hiding there back on.
 * - Always noindex (woodshop-core Seo\Robots).
 *
 * @package woodshop-child
 */

defined( 'ABSPATH' ) || exit;

/** Hide empty categories in homepage sections too (off: owner wants them shown). */
const MW_HOME_HIDE_EMPTY = false;

/** Hide empty categories in the menus (off: owner wants the full menu, 1405/09/08). */
const MW_MENU_HIDE_EMPTY = false;

/**
 * Does the category (or one of its children) have a published, visible product?
 *
 * @param WP_Term|int|string $term Term, id or slug.
 */
function mw_cat_has_products( $term ): bool {
	static $cache = array();
	if ( ! $term instanceof WP_Term ) {
		$term = is_numeric( $term ) ? get_term( (int) $term, 'product_cat' ) : get_term_by( 'slug', (string) $term, 'product_cat' );
	}
	if ( ! $term instanceof WP_Term || 'product_cat' !== $term->taxonomy ) {
		return true; // Not a category: leave it alone.
	}
	if ( ! isset( $cache[ $term->term_id ] ) ) {
		if ( class_exists( '\Woodshop\Core\Seo\Robots' ) ) {
			$cache[ $term->term_id ] = \Woodshop\Core\Seo\Robots::published_count( $term ) > 0;
		} else {
			$cache[ $term->term_id ] = (int) get_term_meta( $term->term_id, 'product_count_product_cat', true ) > 0;
		}
	}
	return $cache[ $term->term_id ];
}

/**
 * Keep only categories with products.
 *
 * @param WP_Term[] $terms Terms.
 * @return WP_Term[]
 */
function mw_cats_with_products( array $terms ): array {
	if ( ! MW_HOME_HIDE_EMPTY ) {
		return $terms;
	}
	return array_values( array_filter( $terms, 'mw_cat_has_products' ) );
}

// Menus: drop empty category items and everything under them.
add_filter(
	'wp_nav_menu_objects',
	static function ( $items ) {
		if ( ! MW_MENU_HIDE_EMPTY || is_admin() || ! is_array( $items ) ) {
			return $items;
		}
		$drop = array();
		foreach ( $items as $item ) {
			if ( 'taxonomy' === $item->type && 'product_cat' === $item->object && ! mw_cat_has_products( (int) $item->object_id ) ) {
				$drop[ (int) $item->ID ] = true;
			}
		}
		if ( ! $drop ) {
			return $items;
		}
		// Children of dropped items go too (several passes for deep menus).
		do {
			$added = false;
			foreach ( $items as $item ) {
				$parent = (int) $item->menu_item_parent;
				if ( $parent && isset( $drop[ $parent ] ) && ! isset( $drop[ (int) $item->ID ] ) ) {
					$drop[ (int) $item->ID ] = true;
					$added                   = true;
				}
			}
		} while ( $added );
		return array_values( array_filter( $items, static fn( $item ) => ! isset( $drop[ (int) $item->ID ] ) ) );
	},
	20
);

/**
 * Remove <li> links to empty categories from block / UX HTML (footer lists).
 *
 * @param string $html HTML.
 */
function mw_strip_empty_cat_links( string $html ): string {
	if ( ! str_contains( $html, 'product-category/' ) ) {
		return $html;
	}
	return (string) preg_replace_callback(
		'#<li[^>]*>\s*<a[^>]+href="[^"]*/product-category/(?:[^"/]+/)*([^"/]+)/?"[^>]*>.*?</a>\s*</li>#su',
		static function ( $m ) {
			return mw_cat_has_products( rawurldecode( $m[1] ) ) ? $m[0] : '';
		},
		$html
	);
}

add_filter(
	'do_shortcode_tag',
	static function ( $output, $tag ) {
		if ( is_admin() || ! is_string( $output ) || ! in_array( $tag, array( 'block', 'ux_html', 'ux_text', 'text' ), true ) ) {
			return $output;
		}
		return mw_strip_empty_cat_links( $output );
	},
	20,
	2
);
