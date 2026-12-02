<?php
/**
 * Homepage occasion collections (owner, 1405/09/08, round 9): three arch
 * cards (the arch of the logo) in a row that scrolls sideways on phones.
 * Quiet and refined: a photo in the arch with a fine inner arch line and a
 * thin terracotta outline arch behind it that moves on hover; the middle
 * card sits lower. Owner's three (round 12): جهیزیه، هدیه، هفت‌سین.
 *
 *   [mw_occasions title="" lead="" items="photo|name|line|link;…"]
 *   photo: a product category slug (its photo) or att:<attachment-slug>.
 *   link: tag:<product-tag-slug> (a collection) or anything mw_home_link takes.
 *
 * @package woodshop-child
 */

defined( 'ABSPATH' ) || exit;

/**
 * Attachment id for a photo field.
 *
 * @param string $photo Category slug or att:<attachment-slug>.
 */
function mw_occasions_photo( string $photo ): int {
	if ( ctype_digit( $photo ) ) {
		return (int) $photo; // An attachment ID (UX Builder image picker).
	}
	if ( str_starts_with( $photo, 'att:' ) ) {
		$found = get_posts(
			array(
				'post_type'   => 'attachment',
				'name'        => sanitize_title( substr( $photo, 4 ) ),
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		);
		return $found ? (int) $found[0] : 0;
	}
	$term = get_term_by( 'slug', sanitize_title( $photo ), 'product_cat' );
	return $term ? (int) get_term_meta( $term->term_id, 'thumbnail_id', true ) : 0;
}

/**
 * Link of a card: tag:<slug> is a collection (product tag), else as mw_home_link.
 *
 * @param string $target Link field.
 */
function mw_occasions_link( string $target ): string {
	if ( str_starts_with( $target, 'tag:' ) ) {
		$link = get_term_link( sanitize_title( substr( $target, 4 ) ), 'product_tag' );
		return is_wp_error( $link ) ? '' : $link;
	}
	return mw_home_link( $target );
}

/**
 * Render the section.
 *
 * @param array|string $atts Attributes.
 * @return string
 */
function mw_occasions_shortcode( $atts ): string {
	$atts = shortcode_atts(
		array(
			'title' => 'کالکشن‌های مهرآچوب',
			'lead'  => '',
			'items' => implode(
				';',
				array(
					'att:mehrachoob-collection-jahiziyeh|جهیزیه‌ی چوبی|برای خانه‌ی تازه|tag:jahiziyeh',
					'att:mehrachoob-collection-gift|هدیه‌ی چوبی|هدیه‌ای ماندگار|tag:wooden-gifts',
					'att:mehrachoob-collection-haft-sin|ست یلدا و هفت‌سین|برای شب یلدا و سفره‌ی نوروز|tag:haft-sin-set',
				)
			),
		),
		$atts,
		'mw_occasions'
	);

	$cards = '';
	foreach ( mw_home_items( (string) $atts['items'] ) as $row ) {
		$thumb = mw_occasions_photo( (string) ( $row[0] ?? '' ) );
		$link  = mw_occasions_link( (string) ( $row[3] ?? '' ) );
		$img   = $thumb ? wp_get_attachment_image(
			$thumb,
			'large',
			false,
			array(
				'class'   => 'mw-occ__img',
				'loading' => 'lazy',
				'sizes'   => '(max-width: 849px) 66vw, 340px',
				'alt'     => (string) ( $row[1] ?? '' ),
			)
		) : '';
		$cards .= sprintf(
			'<li class="mw-occ__item"><a class="mw-occ__card" href="%1$s"><span class="mw-occ__frame"><span class="mw-occ__outline" aria-hidden="true"></span><span class="mw-occ__arch">%2$s</span></span><h3 class="mw-occ__name">%3$s</h3><span class="mw-occ__line">%4$s</span><span class="mw-occ__go">%5$s<span aria-hidden="true">←</span></span></a></li>',
			esc_url( $link ? $link : '#' ),
			$img,
			esc_html( $row[1] ?? '' ),
			esc_html( $row[2] ?? '' ),
			esc_html__( 'دیدن کالکشن', 'woodshop-child' )
		);
	}
	if ( '' === $cards ) {
		return '';
	}
	return '<div class="container mw-occ-wrap">' . mw_home_head( (string) $atts['title'], (string) $atts['lead'] ) . '<div class="mw-occ-rail"><ul class="mw-occ">' . $cards . '</ul></div></div>';
}
add_shortcode( 'mw_occasions', 'mw_occasions_shortcode' );

/**
 * Collection pages (product tags) read «کالکشن‌ها › name» in the breadcrumb,
 * not WooCommerce's «محصولات برچسب خورده "…"».
 *
 * @param array<int, array<int, string>> $crumbs Crumbs: [ text, url ].
 * @return array<int, array<int, string>>
 */
function mw_occasions_breadcrumb( array $crumbs ): array {
	if ( ! function_exists( 'is_product_tag' ) || ! is_product_tag() || ! $crumbs ) {
		return $crumbs;
	}
	$term = get_queried_object();
	if ( ! $term instanceof WP_Term ) {
		return $crumbs;
	}
	array_pop( $crumbs );
	$crumbs[] = array( __( 'کالکشن‌ها', 'woodshop-child' ), home_url( '/' ) );
	$crumbs[] = array( $term->name, '' );
	return $crumbs;
}
add_filter( 'woocommerce_get_breadcrumb', 'mw_occasions_breadcrumb' );
