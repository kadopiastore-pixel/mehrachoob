<?php
/**
 * Product listing pages (shop, categories) after Tikamoon (owner, 1405/09/06):
 * full width, centred title with a short intro, a horizontal filter bar with
 * drop-down panels (sort, price, wood with round swatches, style, grade,
 * height, availability), active-filter chips, «مشاهده‌ی بیشتر» instead of
 * page numbers, and the long category text at the bottom (FR-1.3).
 *
 * Display only: attribute and price filters are WooCommerce's own query
 * keys; height and stock come from woodshop-core (Catalog\ListingFilters).
 * Filtered URLs are noindex (woodshop-core Seo\Robots).
 *
 * The category text is split at <!--more-->: before = intro under the title,
 * after = long text under the grid.
 *
 * @package woodshop-child
 */

defined( 'ABSPATH' ) || exit;

/** Is this a product listing page? */
function mw_plp_is(): bool {
	return function_exists( 'is_shop' ) && ( is_shop() || is_product_taxonomy() );
}

// Full width on listings; the filters live in the bar, not in a sidebar.
add_filter(
	'theme_mod_category_sidebar',
	static function ( $value ) {
		return ! is_admin() && did_action( 'wp' ) && mw_plp_is() ? 'none' : $value;
	}
);

add_action(
	'wp',
	static function () {
		if ( is_admin() || ! mw_plp_is() ) {
			return;
		}
		// Flatsome's title bar (breadcrumb, result count, sort) is replaced by ours.
		remove_action( 'flatsome_after_header', 'flatsome_category_header' );
		remove_action( 'woocommerce_archive_description', 'woocommerce_taxonomy_archive_description', 10 );
		remove_action( 'woocommerce_archive_description', 'woocommerce_product_archive_description', 10 );
		remove_action( 'woocommerce_shop_loop_header', 'woocommerce_product_taxonomy_archive_header', 10 );
		// Flatsome sets the loop up inside its title bar; do it ourselves.
		add_action( 'woocommerce_before_main_content', 'wc_setup_loop', 1 );
		add_action( 'woocommerce_before_main_content', 'mw_plp_header', 40 );
		add_action( 'woocommerce_before_shop_loop', 'mw_plp_bar', 25 );
		add_action( 'woocommerce_no_products_found', 'mw_plp_bar', 5 );
		add_action( 'woocommerce_after_shop_loop', 'mw_plp_more', 20 );
		add_action( 'flatsome_products_after', 'mw_plp_seo_text', 5 );
		// Tall 2:3 cards need the larger, uncropped image (the 247px crop looks soft).
		add_filter(
			'single_product_archive_thumbnail_size',
			static function () {
				return 'woocommerce_single';
			}
		);
		add_filter(
			'body_class',
			static function ( $classes ) {
				$classes[] = 'mw-plp';
				return $classes;
			}
		);
	}
);

add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( ! mw_plp_is() ) {
			return;
		}
		$version = wp_get_theme()->get( 'Version' );
		wp_enqueue_style( 'mw-plp', get_stylesheet_directory_uri() . '/assets/css/plp.css', array( 'woodshop-child' ), $version );
		wp_enqueue_script(
			'mw-plp',
			get_stylesheet_directory_uri() . '/assets/js/plp.js',
			array(),
			$version,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'mw-plp',
			'mwPlp',
			array(
				'more'    => __( 'مشاهده‌ی بیشتر', 'woodshop-child' ),
				'loading' => __( 'در حال بارگذاری…', 'woodshop-child' ),
				'shown'   => __( 'نمایش %1$s از %2$s محصول', 'woodshop-child' ),
			)
		);
	},
	30
);

/* ---- Data ---------------------------------------------------------------- */

/**
 * Current listing URL without page number or the given keys.
 *
 * @param string[] $drop Query keys to remove.
 */
function mw_plp_url( array $drop = array() ): string {
	$url = home_url( add_query_arg( null, null ) );
	$url = preg_replace( '#/page/\d+/?#', '/', $url );
	return remove_query_arg( array_merge( array( 'paged', 'product-page' ), $drop ), $url );
}

/**
 * Published product ids of the current listing, before any filter.
 *
 * @return int[]
 */
function mw_plp_base_ids(): array {
	static $ids = null;
	if ( null !== $ids ) {
		return $ids;
	}
	$args = array(
		'status'     => 'publish',
		'visibility' => 'catalog',
		'limit'      => 500,
		'return'     => 'ids',
	);
	$term = get_queried_object();
	if ( $term instanceof WP_Term && 'product_cat' === $term->taxonomy ) {
		$args['category'] = array( $term->slug );
	} elseif ( $term instanceof WP_Term && 'product_tag' === $term->taxonomy ) {
		$args['tag'] = array( $term->slug );
	}
	$ids = array_map( 'intval', (array) wc_get_products( $args ) );
	return $ids;
}

/**
 * Selected slugs of an attribute filter.
 *
 * @param string $attr Attribute name without pa_.
 * @return string[]
 */
function mw_plp_selected( string $attr ): array {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$raw = isset( $_GET[ 'filter_' . $attr ] ) ? sanitize_text_field( wp_unslash( $_GET[ 'filter_' . $attr ] ) ) : '';
	return array_values( array_filter( array_map( 'sanitize_title', explode( ',', $raw ) ) ) );
}

/**
 * A GET value as text.
 *
 * @param string $key Key.
 */
function mw_plp_get( string $key ): string {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
}

/**
 * Terms of an attribute used by products in this listing.
 *
 * @param string $attr Attribute name without pa_.
 * @return WP_Term[]
 */
function mw_plp_terms( string $attr ): array {
	$ids = mw_plp_base_ids();
	if ( ! $ids || ! taxonomy_exists( 'pa_' . $attr ) ) {
		return array();
	}
	$terms = wp_get_object_terms(
		$ids,
		'pa_' . $attr,
		array(
			'orderby' => 'name',
			'fields'  => 'all',
		)
	);
	if ( is_wp_error( $terms ) ) {
		return array();
	}
	$unique = array();
	foreach ( $terms as $t ) {
		$unique[ $t->term_id ] = $t;
	}
	return array_values( $unique );
}

/**
 * Min and max of a numeric product meta in this listing.
 *
 * @param string $key Meta key (_price, _height).
 * @return array{0: int, 1: int}|null
 */
function mw_plp_range( string $key ): ?array {
	$vals = array();
	foreach ( mw_plp_base_ids() as $id ) {
		$v = (float) get_post_meta( $id, $key, true );
		if ( $v > 0 ) {
			$vals[] = $v;
		}
	}
	return $vals ? array( (int) floor( min( $vals ) ), (int) ceil( max( $vals ) ) ) : null;
}

/**
 * Swatch background for a wood term: term meta `ws_swatch` (attachment), a
 * swatch photo from assets/img/wood, or a wood-coloured fill.
 *
 * @param WP_Term $term Term.
 */
function mw_plp_wood_swatch( WP_Term $term ): string {
	$img = (int) get_term_meta( $term->term_id, 'ws_swatch', true );
	if ( $img ) {
		$url = wp_get_attachment_image_url( $img, 'thumbnail' );
		if ( $url ) {
			return 'background-image:url(' . esc_url( $url ) . ')';
		}
	}
	// Swatch photos from Tikamoon's material filter (owner's choice, 1405/09/06),
	// matched to the nearest look of each wood.
	$files = array(
		'روس'      => 'oak',
		'نراد'     => 'oak',
		'رابر'     => 'oak',
		'بامبو'    => 'oak',
		'راش'      => 'mindi',
		'سوپر راش' => 'mindi',
		'گردو'     => 'dark_mindi_wood',
		'توسکا'    => 'acacia',
		'اقاقیا'   => 'acacia',
		'ساج'      => 'teak',
		'شیشم'     => 'sheesham',
		'سنجد'     => 'mango',
		'انبه'     => 'mango',
		'حصیر'     => 'rattan',
		'راتان'    => 'rattan',
		'فلز'      => 'metal',
		'آهن'      => 'metal',
	);
	if ( isset( $files[ $term->name ] ) ) {
		return 'background-image:url(' . esc_url( get_stylesheet_directory_uri() . '/assets/img/wood/' . $files[ $term->name ] . '.png' ) . ')';
	}
	return '--mw-wood-c:#c9a27c';
}

/* ---- Header ---------------------------------------------------------------- */

/** Breadcrumb, centred title and short intro. */
function mw_plp_header(): void {
	$title = '';
	$intro = '';
	if ( is_search() ) {
		/* translators: %s: search phrase */
		$title = sprintf( __( 'نتیجه‌ی جستجو برای «%s»', 'woodshop-child' ), get_search_query() );
	} elseif ( is_shop() ) {
		$title = __( 'فروشگاه', 'woodshop-child' );
		$page  = get_post( wc_get_page_id( 'shop' ) );
		$intro = $page ? (string) $page->post_excerpt : '';
	} else {
		$title = single_term_title( '', false );
		$intro = mw_plp_description_part( 0 );
	}
	echo '<header class="mw-plp-head">';
	if ( function_exists( 'woocommerce_breadcrumb' ) ) {
		woocommerce_breadcrumb(
			array(
				'wrap_before' => '<nav class="mw-plp-crumbs" aria-label="' . esc_attr__( 'مسیر صفحه', 'woodshop-child' ) . '">',
				'wrap_after'  => '</nav>',
				'delimiter'   => '<span aria-hidden="true"> › </span>',
			)
		);
	}
	echo '<h1 class="mw-plp-title">' . esc_html( $title ) . '</h1>';
	if ( '' !== trim( wp_strip_all_tags( $intro ) ) ) {
		echo '<div class="mw-plp-intro">' . wp_kses_post( wpautop( $intro ) ) . '</div>';
	}
	echo '</header>';
}

/**
 * Category description, part 0 (before <!--more-->) or 1 (after).
 *
 * @param int $part Part.
 */
function mw_plp_description_part( int $part ): string {
	$term = get_queried_object();
	if ( ! $term instanceof WP_Term ) {
		return '';
	}
	$parts = preg_split( '/<!--\s*more\s*-->/i', (string) $term->description, 2 );
	return trim( (string) ( $parts[ $part ] ?? '' ) );
}

/** Long category text under the grid (FR-1.3). */
function mw_plp_seo_text(): void {
	if ( is_paged() ) {
		return;
	}
	$text = mw_plp_description_part( 1 );
	if ( '' !== $text ) {
		echo '<section class="mw-plp-seo">' . wp_kses_post( wpautop( $text ) ) . '</section>';
	}
}

/* ---- Filter bar ------------------------------------------------------------- */

/**
 * One filter button and its panel.
 *
 * @param string $id     Panel id.
 * @param string $label  Button label.
 * @param int    $active Number of active choices (0 = none).
 * @param string $body   Panel HTML (already escaped).
 * @param string $mod    Extra class.
 */
function mw_plp_filter( string $id, string $label, int $active, string $body, string $mod = '' ): string {
	$count = $active > 0 ? ' <span class="mw-plp-f__n">' . esc_html( mw_fa_digits( (string) $active ) ) . '</span>' : '';
	return sprintf(
		'<div class="mw-plp-f %1$s%2$s"><button type="button" class="mw-plp-f__btn" aria-expanded="false" aria-controls="%3$s">%4$s%5$s<span class="mw-plp-f__caret" aria-hidden="true"></span></button><div class="mw-plp-f__panel" id="%3$s" role="dialog" aria-label="%6$s" hidden><div class="mw-plp-f__sheet-head"><strong>%6$s</strong><button type="button" class="mw-plp-f__close" aria-label="%7$s">×</button></div>%8$s</div></div>',
		esc_attr( $mod ),
		$active > 0 ? ' is-active' : '',
		esc_attr( $id ),
		'mw-plp-f--sort' === $mod ? '<span class="mw-plp-f__icon" aria-hidden="true">⇅</span>' . esc_html( $label ) : esc_html( $label ),
		$count,
		esc_attr( $label ),
		esc_attr__( 'بستن', 'woodshop-child' ),
		$body
	);
}

/**
 * Range form (price in toman, height in cm).
 *
 * @param string                  $min_key Min query key.
 * @param string                  $max_key Max query key.
 * @param string                  $unit    Unit label.
 * @param array{0:int,1:int}|null $range   Placeholder range.
 */
function mw_plp_range_form( string $min_key, string $max_key, string $unit, ?array $range ): string {
	$keep = '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	foreach ( wp_unslash( $_GET ) as $k => $v ) {
		if ( in_array( $k, array( $min_key, $max_key, 'paged', 'product-page' ), true ) || ! is_scalar( $v ) ) {
			continue;
		}
		$keep .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) $v ) . '">';
	}
	$action = strtok( mw_plp_url(), '?' );
	$ph_min = $range ? mw_fa_digits( number_format( $range[0] ) ) : '';
	$ph_max = $range ? mw_fa_digits( number_format( $range[1] ) ) : '';
	return sprintf(
		'<form class="mw-plp-range" method="get" action="%1$s">%2$s<label><span>%3$s</span><input type="text" inputmode="numeric" name="%4$s" value="%5$s" placeholder="%6$s"></label><label><span>%7$s</span><input type="text" inputmode="numeric" name="%8$s" value="%9$s" placeholder="%10$s"></label><span class="mw-plp-range__unit">%11$s</span><button type="submit" class="mw-plp-apply">%12$s</button></form>',
		esc_url( $action ),
		$keep,
		esc_html__( 'از', 'woodshop-child' ),
		esc_attr( $min_key ),
		esc_attr( mw_plp_get( $min_key ) ),
		esc_attr( $ph_min ),
		esc_html__( 'تا', 'woodshop-child' ),
		esc_attr( $max_key ),
		esc_attr( mw_plp_get( $max_key ) ),
		esc_attr( $ph_max ),
		esc_html( $unit ),
		esc_html__( 'اعمال', 'woodshop-child' )
	);
}

/**
 * Link that toggles one attribute term.
 *
 * @param string $attr     Attribute name without pa_.
 * @param string $slug     Term slug.
 * @param array  $selected Selected slugs.
 */
function mw_plp_toggle_url( string $attr, string $slug, array $selected ): string {
	$next = in_array( $slug, $selected, true ) ? array_diff( $selected, array( $slug ) ) : array_merge( $selected, array( $slug ) );
	$url  = mw_plp_url( array( 'filter_' . $attr, 'query_type_' . $attr ) );
	if ( $next ) {
		$url = add_query_arg(
			array(
				'filter_' . $attr     => implode( ',', $next ),
				'query_type_' . $attr => 'or',
			),
			$url
		);
	}
	return $url;
}

/** The bar: sort and filter buttons, product count, then active chips. */
function mw_plp_bar(): void {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;

	$html = '';

	// Sort.
	$orderby = mw_plp_get( 'orderby' );
	$sorts   = array(
		''           => __( 'پیشنهاد ما', 'woodshop-child' ),
		'date'       => __( 'جدیدترین', 'woodshop-child' ),
		'popularity' => __( 'پرفروش‌ترین', 'woodshop-child' ),
		'price'      => __( 'ارزان‌ترین', 'woodshop-child' ),
		'price-desc' => __( 'گران‌ترین', 'woodshop-child' ),
	);
	$list    = '<ul class="mw-plp-list">';
	foreach ( $sorts as $key => $label ) {
		$url   = '' === $key ? mw_plp_url( array( 'orderby' ) ) : add_query_arg( 'orderby', $key, mw_plp_url() );
		$on    = $orderby === $key || ( '' === $key && ( '' === $orderby || 'menu_order' === $orderby ) );
		$list .= sprintf( '<li><a class="mw-plp-opt mw-plp-opt--radio%s" href="%s" rel="nofollow"%s>%s</a></li>', $on ? ' is-on' : '', esc_url( $url ), $on ? ' aria-current="true"' : '', esc_html( $label ) );
	}
	$list .= '</ul>';
	$html .= mw_plp_filter( 'mw-plp-sort', __( 'مرتب‌سازی', 'woodshop-child' ), 0, $list, 'mw-plp-f--sort' );

	// Price.
	$price_on = '' !== mw_plp_get( 'min_price' ) || '' !== mw_plp_get( 'max_price' );
	$html    .= mw_plp_filter( 'mw-plp-price', __( 'قیمت', 'woodshop-child' ), $price_on ? 1 : 0, mw_plp_range_form( 'min_price', 'max_price', __( 'تومان', 'woodshop-child' ), mw_plp_range( '_price' ) ) );

	// Attributes.
	$attrs = array(
		'wood_type' => __( 'جنس چوب', 'woodshop-child' ),
		'style'     => __( 'سبک', 'woodshop-child' ),
		'grade'     => __( 'سطح کیفیت', 'woodshop-child' ),
		'color'     => __( 'رنگ', 'woodshop-child' ),
	);
	foreach ( $attrs as $attr => $label ) {
		$terms = mw_plp_terms( $attr );
		if ( ! $terms ) {
			continue;
		}
		$selected = mw_plp_selected( $attr );
		$swatch   = 'wood_type' === $attr;
		$body     = '<ul class="' . ( $swatch ? 'mw-plp-swatches' : 'mw-plp-list' ) . '">';
		foreach ( $terms as $t ) {
			$on    = in_array( $t->slug, $selected, true );
			$url   = mw_plp_toggle_url( $attr, $t->slug, $selected );
			$body .= $swatch
				? sprintf( '<li><a class="mw-plp-swatch%s" href="%s" rel="nofollow"%s><span class="mw-plp-swatch__dot" style="%s"></span><span>%s</span></a></li>', $on ? ' is-on' : '', esc_url( $url ), $on ? ' aria-current="true"' : '', esc_attr( mw_plp_wood_swatch( $t ) ), esc_html( $t->name ) )
				: sprintf( '<li><a class="mw-plp-opt mw-plp-opt--check%s" href="%s" rel="nofollow"%s>%s</a></li>', $on ? ' is-on' : '', esc_url( $url ), $on ? ' aria-current="true"' : '', esc_html( $t->name ) );
		}
		$body .= '</ul>';
		$html .= mw_plp_filter( 'mw-plp-' . $attr, $label, count( $selected ), $body );
	}

	// Height.
	$h_range = mw_plp_range( '_height' );
	if ( $h_range && $h_range[0] !== $h_range[1] ) {
		$h_on  = '' !== mw_plp_get( 'ws_hmin' ) || '' !== mw_plp_get( 'ws_hmax' );
		$html .= mw_plp_filter( 'mw-plp-height', __( 'ارتفاع', 'woodshop-child' ), $h_on ? 1 : 0, mw_plp_range_form( 'ws_hmin', 'ws_hmax', __( 'سانتی‌متر', 'woodshop-child' ), $h_range ) );
	}

	// Availability.
	$stock_on = '1' === mw_plp_get( 'ws_stock' );
	$url      = $stock_on ? mw_plp_url( array( 'ws_stock' ) ) : add_query_arg( 'ws_stock', '1', mw_plp_url() );
	$body     = sprintf( '<ul class="mw-plp-list"><li><a class="mw-plp-opt mw-plp-opt--check%s" href="%s" rel="nofollow">%s</a></li></ul>', $stock_on ? ' is-on' : '', esc_url( $url ), esc_html__( 'فقط کالاهای موجود', 'woodshop-child' ) );
	$html    .= mw_plp_filter( 'mw-plp-stock', __( 'موجودی', 'woodshop-child' ), $stock_on ? 1 : 0, $body );

	$total = (int) wc_get_loop_prop( 'total' );
	/* translators: %s: number of products */
	$count = sprintf( __( '%s محصول', 'woodshop-child' ), mw_fa_digits( (string) $total ) );

	echo '<div class="mw-plp-bar" data-mw-plp-bar><div class="mw-plp-bar__filters">' . $html . '</div><p class="mw-plp-bar__count">' . esc_html( $count ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- parts escaped above.
	echo '<div class="mw-plp-backdrop" hidden></div>';
	mw_plp_chips( $attrs );
}

/**
 * Active filters as removable chips, plus «پاک کردن همه».
 *
 * @param array<string, string> $attrs Attribute name => label.
 */
function mw_plp_chips( array $attrs ): void {
	$chips = array();
	$all   = array( 'min_price', 'max_price', 'ws_hmin', 'ws_hmax', 'ws_stock' );
	foreach ( $attrs as $attr => $label ) {
		$all[]    = 'filter_' . $attr;
		$all[]    = 'query_type_' . $attr;
		$selected = mw_plp_selected( $attr );
		foreach ( $selected as $slug ) {
			$term = get_term_by( 'slug', $slug, 'pa_' . $attr );
			if ( $term ) {
				$chips[] = array( $term->name, mw_plp_toggle_url( $attr, $slug, $selected ) );
			}
		}
	}
	$range_chip = static function ( string $min_key, string $max_key, string $unit ) use ( &$chips ): void {
		$min = mw_plp_get( $min_key );
		$max = mw_plp_get( $max_key );
		if ( '' === $min && '' === $max ) {
			return;
		}
		$text    = trim( ( '' !== $min ? 'از ' . mw_fa_digits( $min ) . ' ' : '' ) . ( '' !== $max ? 'تا ' . mw_fa_digits( $max ) . ' ' : '' ) . $unit );
		$chips[] = array( $text, mw_plp_url( array( $min_key, $max_key ) ) );
	};
	$range_chip( 'min_price', 'max_price', __( 'تومان', 'woodshop-child' ) );
	$range_chip( 'ws_hmin', 'ws_hmax', __( 'سانتی‌متر', 'woodshop-child' ) );
	if ( '1' === mw_plp_get( 'ws_stock' ) ) {
		$chips[] = array( __( 'فقط موجود', 'woodshop-child' ), mw_plp_url( array( 'ws_stock' ) ) );
	}
	if ( ! $chips ) {
		return;
	}
	echo '<div class="mw-plp-chips">';
	foreach ( $chips as [ $text, $url ] ) {
		/* translators: %s: filter value */
		printf( '<a class="mw-plp-chip" href="%s" rel="nofollow" aria-label="%s">%s<span aria-hidden="true">×</span></a>', esc_url( $url ), esc_attr( sprintf( __( 'حذف فیلتر %s', 'woodshop-child' ), $text ) ), esc_html( $text ) );
	}
	printf( '<a class="mw-plp-clear" href="%s" rel="nofollow">%s</a>', esc_url( mw_plp_url( $all ) ), esc_html__( 'پاک کردن همه', 'woodshop-child' ) );
	echo '</div>';
}

/** «مشاهده‌ی بیشتر»: JS loads the next page into the grid; page links stay for no-JS. */
function mw_plp_more(): void {
	$total    = (int) wc_get_loop_prop( 'total' );
	$per_page = (int) wc_get_loop_prop( 'per_page' );
	$current  = max( 1, (int) wc_get_loop_prop( 'current_page' ) );
	$pages    = (int) wc_get_loop_prop( 'total_pages' );
	if ( $total <= 0 ) {
		return;
	}
	$shown = min( $total, $current * $per_page );
	/* translators: 1: shown, 2: total */
	$text = sprintf( __( 'نمایش %1$s از %2$s محصول', 'woodshop-child' ), mw_fa_digits( (string) $shown ), mw_fa_digits( (string) $total ) );
	echo '<div class="mw-plp-more" data-total="' . esc_attr( (string) $total ) . '">';
	echo '<p class="mw-plp-more__count">' . esc_html( $text ) . '</p>';
	echo '<span class="mw-plp-more__bar"><span style="width:' . esc_attr( (string) round( 100 * $shown / $total ) ) . '%"></span></span>';
	if ( $current < $pages ) {
		printf( '<a class="mw-plp-more__btn" href="%s" data-next>%s</a>', esc_url( get_pagenum_link( $current + 1 ) ), esc_html__( 'مشاهده‌ی بیشتر', 'woodshop-child' ) );
	}
	echo '</div>';
}
