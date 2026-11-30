<?php
/**
 * Homepage "collections" section: a large image strip beside a list of
 * category names. Hovering or focusing a name shows its image; swiping or
 * scrolling the strip highlights the matching name (DESIGN.md §4, row 3;
 * layout reference: nkuku.com "Shop by room", mirrored for RTL).
 *
 * Usage in UX Builder (Text or HTML element):
 *   [mw_collections]
 *   [mw_collections title="خرید بر اساس دسته" cats="wooden-mirrors,wooden-serveware"]
 *
 * @package woodshop-child
 */

defined( 'ABSPATH' ) || exit;

/**
 * Categories for the section: the given slugs in that order, or every
 * top-level product category except "uncategorized".
 *
 * @param string $slugs Comma-separated product_cat slugs.
 * @return WP_Term[]
 */
function mw_collections_terms( string $slugs ): array {
	$slugs = array_filter( array_map( 'sanitize_title', explode( ',', $slugs ) ) );

	if ( $slugs ) {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'slug'       => $slugs,
				'hide_empty' => false,
				'orderby'    => 'slug__in',
			)
		);
	} else {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'parent'     => 0,
				'hide_empty' => false,
				'orderby'    => 'term_order',
				'exclude'    => array( (int) get_option( 'default_product_cat' ) ),
			)
		);
	}

	if ( is_wp_error( $terms ) ) {
		return array();
	}

	// A card without a picture breaks the section, so skip those (empty ones only when MW_HOME_HIDE_EMPTY).
	return array_values(
		array_filter(
			$terms,
			static fn( $term ) => $term instanceof WP_Term && (int) get_term_meta( $term->term_id, 'thumbnail_id', true ) > 0 && ( ! MW_HOME_HIDE_EMPTY || mw_cat_has_products( $term ) )
		)
	);
}

/**
 * Render the section.
 *
 * @param array|string $atts Shortcode attributes.
 */
function mw_collections_shortcode( $atts ): string {
	$atts = shortcode_atts(
		array(
			'title' => __( 'خرید بر اساس دسته', 'woodshop-child' ),
			'cats'  => '',
		),
		$atts,
		'mw_collections'
	);

	$terms = mw_collections_terms( (string) $atts['cats'] );
	if ( ! $terms ) {
		return '';
	}

	wp_enqueue_style( 'woodshop-child-collections' );
	wp_enqueue_script( 'woodshop-child-collections' );

	$title   = (string) $atts['title'];
	$slides  = '';
	$links   = '';
	$soon    = __( 'به‌زودی', 'woodshop-child' );
	$counter = 0;

	foreach ( $terms as $i => $term ) {
		$url = get_term_link( $term );
		if ( is_wp_error( $url ) ) {
			continue;
		}
		$img = wp_get_attachment_image(
			(int) get_term_meta( $term->term_id, 'thumbnail_id', true ),
			'large',
			false,
			array(
				'alt'      => '',
				'sizes'    => '(max-width: 849px) 85vw, 40vw',
				'loading'  => 0 === $i ? 'eager' : 'lazy',
				'decoding' => 'async',
			)
		);

		$slides .= sprintf(
			'<a class="mw-coll__slide" href="%1$s" tabindex="-1" aria-hidden="true" data-index="%2$d">%3$s<span class="mw-coll__stamp">%4$s</span></a>',
			esc_url( $url ),
			(int) $counter,
			$img,
			esc_html( $title )
		);

		$links .= sprintf(
			'<a class="mw-coll__link" href="%1$s" data-index="%2$d" aria-current="%3$s">%4$s%5$s</a>',
			esc_url( $url ),
			(int) $counter,
			0 === $counter ? 'true' : 'false',
			esc_html( $term->name ),
			0 === (int) $term->count ? '<small class="mw-coll__soon">' . esc_html( $soon ) . '</small>' : ''
		);
		++$counter;
	}

	return sprintf(
		'<section class="mw-coll" aria-label="%1$s"><h2 class="screen-reader-text">%1$s</h2><div class="mw-coll__media"><div class="mw-coll__track">%2$s</div></div><nav class="mw-coll__list" aria-label="%1$s">%3$s</nav></section>',
		esc_attr( $title ),
		$slides,
		$links
	);
}
add_shortcode( 'mw_collections', 'mw_collections_shortcode' );

add_action(
	'wp_enqueue_scripts',
	static function () {
		$version = wp_get_theme()->get( 'Version' );
		$base    = get_stylesheet_directory_uri() . '/assets';

		wp_register_style( 'woodshop-child-collections', $base . '/css/collections.css', array( 'woodshop-child' ), $version );
		wp_register_script(
			'woodshop-child-collections',
			$base . '/js/collections.js',
			array(),
			$version,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		// Load the CSS in <head> when the page uses the shortcode (no flash).
		$post = get_post();
		if ( is_singular() && $post instanceof WP_Post && has_shortcode( $post->post_content, 'mw_collections' ) ) {
			wp_enqueue_style( 'woodshop-child-collections' );
		}
	},
	25
);
