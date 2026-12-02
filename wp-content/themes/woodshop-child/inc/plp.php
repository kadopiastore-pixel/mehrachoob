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
		// Square cards use the larger image; the 247px crop looks soft on wide screens.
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
	} elseif ( is_shop() && mw_plp_space() ) {
		/* translators: %s: room name, e.g. ورودی */
		$title = sprintf( __( 'همه‌ی محصولات %s', 'woodshop-child' ), mw_plp_space()['name'] );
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
		// Two lines, the rest behind «بیشتر» (after Tikamoon, owner 1405/09/09).
		echo '<div class="mw-plp-intro" id="mw-plp-intro">' . wp_kses_post( wpautop( $intro ) ) . '</div>';
		printf(
			'<button type="button" class="mw-plp-intro-more" aria-expanded="false" aria-controls="mw-plp-intro" data-less="%2$s" hidden>%1$s</button>',
			esc_html__( 'بیشتر', 'woodshop-child' ),
			esc_attr__( 'بستن', 'woodshop-child' )
		);
	}
	echo '</header>';
	mw_plp_subcats();
}

/**
 * The sub-categories as round line icons under the title (after Tikamoon,
 * owner 1405/09/09). They work as a filter on the same page: ?sub=<child>
 * on the parent category (JS swaps the grid in place; without JS it is the
 * same page, filtered). A second tap on the active icon clears it. On a
 * child category page the icons lead back to the parent, filtered.
 */
function mw_plp_subcats(): void {
	$term = get_queried_object();
	if ( ! $term instanceof WP_Term || 'product_cat' !== $term->taxonomy || ! function_exists( 'mw_space_icon' ) ) {
		return;
	}
	$args = array(
		'taxonomy'   => 'product_cat',
		'hide_empty' => false,
		'menu_order' => 'ASC', // The order set in Products › Categories.
	);
	$kids = get_terms( $args + array( 'parent' => $term->term_id ) );
	if ( $kids ) {
		$base   = mw_plp_url( array( 'sub' ) );
		$active = mw_plp_sub_term( $term );
	} elseif ( $term->parent ) {
		$kids   = get_terms( $args + array( 'parent' => $term->parent ) );
		$base   = (string) get_term_link( (int) $term->parent, 'product_cat' );
		$active = $term;
	}
	if ( ! is_array( $kids ) || ! $kids ) {
		return;
	}
	$items = '';
	foreach ( $kids as $kid ) {
		$on     = $active && $kid->term_id === $active->term_id;
		$items .= sprintf(
			'<li><a class="mw-plp-sub%1$s" href="%2$s" rel="nofollow"%3$s><span class="mw-plp-sub__icon">%4$s</span><span class="mw-plp-sub__name">%5$s</span></a></li>',
			$on ? ' is-on' : '',
			esc_url( $on ? $base : add_query_arg( 'sub', $kid->slug, $base ) ),
			$on ? ' aria-pressed="true"' : ' aria-pressed="false"',
			mw_space_icon( $kid->slug ),
			esc_html( mw_space_short_name( $kid->slug, $kid->name ) )
		);
	}
	printf(
		'<nav class="mw-plp-subs" aria-label="%1$s"><ul>%2$s</ul></nav>',
		esc_attr__( 'زیردسته‌ها', 'woodshop-child' ),
		$items // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	);
}

/**
 * The child category picked with ?sub= on its parent's page, or null.
 *
 * @param WP_Term $parent Parent category.
 */
function mw_plp_sub_term( WP_Term $parent ): ?WP_Term {
	if ( empty( $_GET['sub'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return null;
	}
	$sub = get_term_by( 'slug', sanitize_title( wp_unslash( $_GET['sub'] ) ), 'product_cat' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	return $sub instanceof WP_Term && (int) $sub->parent === (int) $parent->term_id ? $sub : null;
}

// ?sub=<child>: only that child's products on the parent's page.
add_action(
	'pre_get_posts',
	static function ( $q ) {
		if ( is_admin() || ! $q->is_main_query() || ! $q->is_tax( 'product_cat' ) || empty( $_GET['sub'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$parent = get_term_by( 'slug', (string) $q->get( 'product_cat' ), 'product_cat' );
		$sub    = $parent instanceof WP_Term ? mw_plp_sub_term( $parent ) : null;
		if ( ! $sub ) {
			return;
		}
		$tax   = (array) $q->get( 'tax_query' );
		$tax[] = array(
			'taxonomy'         => 'product_cat',
			'field'            => 'term_id',
			'terms'            => array( $sub->term_id ),
			'include_children' => true,
		);
		$q->set( 'tax_query', $tax );
	}
);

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
	if ( $range && $range[1] > $range[0] ) {
		return mw_plp_slider_form( $min_key, $max_key, $unit, $range, $keep, $action );
	}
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
 * The range as «کمترین» / «بیشترین» boxes over a two-handle slider, like
 * Digikala (owner 1405/09/11). The boxes carry the query keys, so typing
 * works without JS; plp.js keeps boxes and handles in step, writes the
 * numbers in Persian digits and drops a key left at its end.
 *
 * @param string $min_key Query key for the lower value.
 * @param string $max_key Query key for the upper value.
 * @param string $unit    Unit label.
 * @param array  $range   Lowest and highest value on this page.
 * @param string $keep    Hidden inputs for the other filters.
 * @param string $action  Form action.
 */
function mw_plp_slider_form( string $min_key, string $max_key, string $unit, array $range, string $keep, string $action ): string {
	$step = (int) max( 1, 10 ** floor( log10( max( 1, ( $range[1] - $range[0] ) / 100 ) ) ) );
	$lo   = intdiv( $range[0], $step ) * $step;
	$hi   = (int) ( ceil( $range[1] / $step ) * $step );
	$a    = '' !== mw_plp_get( $min_key ) ? max( $lo, min( $hi, (int) mw_plp_get( $min_key ) ) ) : $lo;
	$b    = '' !== mw_plp_get( $max_key ) ? max( $a, min( $hi, (int) mw_plp_get( $max_key ) ) ) : $hi;
	$pct  = static fn( int $v ): string => (string) round( ( $v - $lo ) * 100 / max( 1, $hi - $lo ), 2 );
	$num  = static fn( int $v ): string => mw_fa_digits( number_format( $v ) );
	$box = static fn( string $key, string $label, int $v ): string => sprintf(
		'<label class="mw-plp-box"><span class="mw-plp-box__label">%1$s</span><span class="mw-plp-box__field"><input type="text" inputmode="numeric" name="%2$s" value="%3$s" data-box="%4$s" autocomplete="off"><em>%5$s</em></span></label>',
		esc_html( $label ),
		esc_attr( $key ),
		esc_attr( $num( $v ) ),
		$key === $min_key ? 'min' : 'max',
		esc_html( $unit )
	);
	return sprintf(
		'<form class="mw-plp-range mw-plp-range--slider" method="get" action="%1$s" data-lo="%2$d" data-hi="%3$d">%4$s<div class="mw-plp-boxes">%5$s%6$s</div><div class="mw-plp-slider" style="--a:%7$s%%;--b:%8$s%%"><span class="mw-plp-slider__track"><span class="mw-plp-slider__fill"></span></span><input type="range" min="%2$d" max="%3$d" step="%9$d" value="%10$d" aria-label="%11$s" tabindex="-1"><input type="range" min="%2$d" max="%3$d" step="%9$d" value="%12$d" aria-label="%13$s" tabindex="-1"></div><p class="mw-plp-slider__ends"><span>%14$s</span><span>%15$s</span></p><button type="submit" class="mw-plp-apply">%16$s</button></form>',
		esc_url( $action ),
		$lo,
		$hi,
		$keep, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped hidden inputs.
		$box( $min_key, __( 'کمترین', 'woodshop-child' ), $a ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $box.
		$box( $max_key, __( 'بیشترین', 'woodshop-child' ), $b ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $box.
		esc_attr( $pct( $a ) ),
		esc_attr( $pct( $b ) ),
		$step,
		$a,
		esc_attr__( 'کمترین', 'woodshop-child' ),
		$b,
		esc_attr__( 'بیشترین', 'woodshop-child' ),
		esc_html( $num( $lo ) ),
		esc_html( $num( $hi ) ),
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

/* ---- All products of one room: /shop/?space=key (owner 1405/09/09) ---- */

/**
 * The room asked for on the shop page, or null.
 *
 * @return array|null
 */
function mw_plp_space(): ?array {
	if ( empty( $_GET['space'] ) || ! function_exists( 'mw_space_map' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return null;
	}
	$key = sanitize_key( wp_unslash( $_GET['space'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	return mw_space_map()[ $key ] ?? null;
}

add_action(
	'pre_get_posts',
	static function ( $q ) {
		if ( is_admin() || ! $q->is_main_query() || ! $q->is_post_type_archive( 'product' ) ) {
			return;
		}
		$space = mw_plp_space();
		if ( ! $space ) {
			return;
		}
		$tax   = (array) $q->get( 'tax_query' );
		$tax[] = array(
			'taxonomy'         => 'product_cat',
			'field'            => 'slug',
			'terms'            => $space['cats'],
			'include_children' => true,
		);
		$q->set( 'tax_query', $tax );
	}
);

// A filtered copy of the shop: keep it out of the index.
add_filter(
	'wp_robots',
	static function ( $robots ) {
		if ( ( function_exists( 'is_shop' ) && is_shop() && mw_plp_space() ) || ( is_tax( 'product_cat' ) && ! empty( $_GET['sub'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	}
);

/* ---- Mixed grid (after Tikamoon's mobile listing, owner 1405/09/09) -------------
 * On every listing page (categories, shop, search, space pages): two cards,
 * then one big card across two columns (two rows on desktop), a card and an
 * offer tile, and so on. 16 products a page: big cards (phones only) at the
 * 3rd and 11th product, offer tiles before the 5th and the 14th. That fills
 * whole rows on phones (16 + 2 + 2 = 20 cells, 2 columns) and on desktop
 * (16 + 2 = 18 cells, 3 columns), so «مشاهده‌ی بیشتر» never leaves a gap.
 */

const MW_MIX_BIG      = array( 2, 10 );
const MW_MIX_OFFER    = array( 4, 13 ); // Second row, beside products, never the first (owner 1405/09/09).
const MW_MIX_PER_PAGE = 16;

add_filter(
	'loop_shop_per_page',
	static function ( $n ) {
		return mw_plp_is() || is_search() ? MW_MIX_PER_PAGE : $n;
	},
	30
);

/** Products on the page now being drawn (the last page may be short). */
function mw_mix_count_here(): int {
	$per   = max( 1, (int) wc_get_loop_prop( 'per_page' ) );
	$total = (int) wc_get_loop_prop( 'total' );
	$page  = max( 1, (int) wc_get_loop_prop( 'current_page' ) );
	return max( 0, min( $per, $total - ( $page - 1 ) * $per ) );
}

/** Is this loop a listing that gets the mixed grid? */
function mw_mix_on(): bool {
	if ( ! empty( $GLOBALS['mw_mix_force'] ) ) {
		return true;
	}
	if ( is_admin() || ( function_exists( 'is_product' ) && is_product() ) ) {
		return false;
	}
	return mw_plp_is() || ( is_search() && 'product' === get_query_var( 'post_type' ) );
}

add_filter(
	'woocommerce_product_loop_start',
	static function ( $html ) {
		if ( ! mw_mix_on() ) {
			return $html;
		}
		$GLOBALS['mw_mix_i']      = -1;
		$GLOBALS['mw_mix_active'] = true;
		return preg_replace( '/class="products\b/', 'class="products mw-mix', (string) $html, 1 );
	},
	20
);

add_filter(
	'woocommerce_product_loop_end',
	static function ( $html ) {
		// A short list (fewer than five products) still gets the offer tile, at its end.
		$shown = (int) ( $GLOBALS['mw_mix_i'] ?? -1 ) + 1;
		$tile  = '';
		if ( ! empty( $GLOBALS['mw_mix_active'] ) && $shown > 0 && $shown <= MW_MIX_OFFER[0] && (int) wc_get_loop_prop( 'current_page' ) <= 1 ) {
			$GLOBALS['mw_mix_i'] = MW_MIX_OFFER[0];
			$tile                = mw_mix_offer_tile();
		}
		$GLOBALS['mw_mix_active'] = false;
		return $tile . $html;
	}
);

// Count the cards; the offer tile goes in before the fifth.
add_filter(
	'wc_get_template_part',
	static function ( $template, $slug, $name ) {
		if ( 'content' === $slug && 'product' === $name && ! empty( $GLOBALS['mw_mix_active'] ) ) {
			$i = ++$GLOBALS['mw_mix_i'];
			if ( in_array( $i, MW_MIX_OFFER, true ) && $i < mw_mix_count_here() ) {
				echo mw_mix_offer_tile(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}
		}
		return $template;
	},
	10,
	3
);

/** Is the card being drawn now a big one? */
function mw_mix_is_big(): bool {
	$i = (int) ( $GLOBALS['mw_mix_i'] ?? -1 );
	// Not so close to the end of a short last page that it would stand alone.
	return ! empty( $GLOBALS['mw_mix_active'] ) && in_array( $i, MW_MIX_BIG, true ) && $i + 4 <= mw_mix_count_here();
}

add_filter(
	'woocommerce_post_class',
	static function ( $classes ) {
		if ( mw_mix_is_big() ) {
			$classes[] = 'mw-big';
		}
		return $classes;
	}
);

// The big card's label: «پیشنهاد ما» for hand-picked products, else «پرفروش‌ترین» once it has sold.
add_action(
	'flatsome_woocommerce_shop_loop_images',
	static function () {
		global $product;
		if ( ! mw_mix_is_big() || ! $product instanceof WC_Product ) {
			return;
		}
		$label = $product->get_total_sales() > 0 && $product->get_menu_order() >= 0 ? __( 'پرفروش‌ترین', 'woodshop-child' ) : __( 'پیشنهاد ما', 'woodshop-child' );
		echo '<span class="mw-big__label">' . esc_html( $label ) . '</span>';
	},
	25
);

// In the default order, hand-picked products, then best sellers, take the big places.
add_filter(
	'the_posts',
	static function ( $posts, $q ) {
		if ( is_admin() || ! $q->is_main_query() || count( $posts ) < 3 || ! empty( $_GET['orderby'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return $posts;
		}
		if ( ! ( $q->is_post_type_archive( 'product' ) || $q->is_tax( get_object_taxonomies( 'product' ) ) ) ) {
			return $posts;
		}
		// Hand-picked products (menu order below 0, e.g. the ones with clean
		// photos) come first, then the best sellers.
		$picks = array();
		$sales = array();
		foreach ( $posts as $k => $post ) {
			if ( (int) $post->menu_order < 0 ) {
				$picks[ $k ] = (int) $post->menu_order;
			}
			$sales[ $k ] = (int) get_post_meta( $post->ID, 'total_sales', true );
		}
		asort( $picks );
		arsort( $sales );
		$top = array_slice( array_unique( array_merge( array_keys( $picks ), array_keys( array_filter( $sales ) ) ) ), 0, count( MW_MIX_BIG ) );
		if ( ! $top ) {
			return $posts;
		}
		$picked = array();
		foreach ( $top as $k ) {
			$picked[] = $posts[ $k ];
		}
		$rest = array_values( array_diff_key( $posts, array_flip( $top ) ) );
		foreach ( MW_MIX_BIG as $n => $slot ) {
			if ( isset( $picked[ $n ] ) && $slot <= count( $rest ) ) {
				array_splice( $rest, $slot, 0, array( $picked[ $n ] ) );
			} elseif ( isset( $picked[ $n ] ) ) {
				$rest[] = $picked[ $n ];
			}
		}
		return $rest;
	},
	10,
	2
);

/** The offer tile: one per page, taking turns page by page. */
function mw_mix_offer_tile(): string {
	$offers = apply_filters(
		'mw_mix_offers',
		array(
			array(
				'eyebrow' => __( 'فروش عمده', 'woodshop-child' ),
				'title'   => __( 'برای فروشگاه یا پروژه می‌خرید؟', 'woodshop-child' ),
				'cta'     => __( 'قیمت همکاری بگیرید', 'woodshop-child' ),
				'url'     => home_url( '/wholesale/' ),
			),
			array(
				'eyebrow' => __( 'ارسال', 'woodshop-child' ),
				'title'   => __( 'ارسال به سراسر ایران', 'woodshop-child' ),
				'cta'     => __( 'شیوه‌ی ارسال', 'woodshop-child' ),
				'url'     => home_url( '/shipping/' ),
			),
		)
	);
	if ( ! $offers ) {
		return '';
	}
	$page = max( 1, (int) get_query_var( 'paged' ), (int) ( $_GET['product-page'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$nth  = (int) array_search( (int) ( $GLOBALS['mw_mix_i'] ?? 0 ), MW_MIX_OFFER, true );
	// While the discount code runs, it takes the first tile of every page.
	$code = mw_mix_coupon();
	if ( $code && 0 === $nth ) {
		return $code;
	}
	$turn  = $code ? $page - 1 : ( $page - 1 ) * count( MW_MIX_OFFER ) + $nth;
	$offer = $offers[ $turn % count( $offers ) ];
	return sprintf(
		'<div class="col mw-offer-col"><a class="mw-offer-tile" href="%1$s"><span class="mw-offer-tile__mark" aria-hidden="true"></span><span class="mw-offer-tile__eyebrow">%2$s</span><strong class="mw-offer-tile__title">%3$s</strong><span class="mw-offer-tile__cta">%4$s</span></a></div>',
		esc_url( $offer['url'] ),
		esc_html( $offer['eyebrow'] ),
		esc_html( $offer['title'] ),
		esc_html( $offer['cta'] )
	);
}

/** Code of the discount shown on the listings (owner 1405/09/11: the first-order 10%, same as the promo bar). */
const MW_MIX_COUPON = 'firstwood10';

/**
 * The discount-code tile, or '' when the coupon is gone, off or past its date
 * (then the other offers come back by themselves).
 */
function mw_mix_coupon(): string {
	if ( ! function_exists( 'wc_get_coupon_id_by_code' ) ) {
		return '';
	}
	$id = wc_get_coupon_id_by_code( MW_MIX_COUPON );
	if ( ! $id || 'publish' !== get_post_status( $id ) ) {
		return '';
	}
	$coupon  = new WC_Coupon( $id );
	$expires = $coupon->get_date_expires();
	if ( $expires && $expires->getTimestamp() < time() ) {
		return '';
	}
	$amount = (int) $coupon->get_amount();
	$title  = 'percent' === $coupon->get_discount_type()
		/* translators: %s: percent, Persian digits */
		? sprintf( __( '%s٪ تخفیف برای اولین خرید', 'woodshop-child' ), mw_fa_digits( (string) $amount ) )
		/* translators: %s: amount in toman, Persian digits */
		: sprintf( __( '%s تومان تخفیف', 'woodshop-child' ), mw_fa_digits( number_format( $amount ) ) );
	$code   = strtoupper( $coupon->get_code() );
	return sprintf(
		'<div class="col mw-offer-col"><div class="mw-offer-tile mw-offer-tile--code"><span class="mw-offer-tile__mark" aria-hidden="true"></span><span class="mw-offer-tile__eyebrow">%1$s</span><strong class="mw-offer-tile__title">%2$s</strong><span class="mw-offer-tile__code" dir="ltr">%3$s</span><button type="button" class="mw-offer-tile__cta" data-code="%3$s" data-done="%5$s" onclick="var b=this;(navigator.clipboard?navigator.clipboard.writeText(b.dataset.code):Promise.reject()).then(function(){b.textContent=b.dataset.done;}).catch(function(){window.prompt(b.textContent,b.dataset.code);});">%4$s</button></div></div>',
		esc_html__( 'با کد تخفیف', 'woodshop-child' ),
		esc_html( $title ),
		esc_attr( $code ),
		esc_html__( 'کپی کد', 'woodshop-child' ),
		esc_attr__( 'کپی شد', 'woodshop-child' )
	);
}


/* ---- Black promo bar under the menu (after Tikamoon, owner 1405/09/09) ----
 * Listing and space pages only; it scrolls away with the page. Shows the
 * first-order code while the coupon is live. */

/** Code shown in the promo bar. */
const MW_PROMO_COUPON = 'firstwood10';

/*
 * Top bars (owner 1405/09/11): the Flatsome top bar («… · ارسال به سراسر
 * ایران») is gone, so there is one dark bar, the first-order code:
 *  - desktop: above the header, on every page;
 *  - mobile: above the header on the homepage, under the header and menu
 *    elsewhere.
 * It is printed in both places; CSS shows the right one. Not on cart,
 * checkout or account pages.
 */
add_filter( 'theme_mod_topbar_show', '__return_false' );

/**
 * The promo bar HTML, or '' when the coupon is missing, expired or not a percent.
 *
 * @param string $where top|under.
 */
function mw_promo_bar( string $where ): string {
	if ( ! function_exists( 'wc_get_coupon_id_by_code' ) || is_cart() || is_checkout() || is_account_page() ) {
		return '';
	}
	$id = wc_get_coupon_id_by_code( MW_PROMO_COUPON );
	if ( ! $id || 'publish' !== get_post_status( $id ) ) {
		return '';
	}
	$coupon  = new WC_Coupon( $id );
	$expires = $coupon->get_date_expires();
	if ( $expires && $expires->getTimestamp() < time() || 'percent' !== $coupon->get_discount_type() ) {
		return '';
	}
	$code = strtoupper( $coupon->get_code() );
	return sprintf(
		'<div class="mw-promo mw-promo--%5$s"><p class="mw-promo__in"><span>%1$s</span> <span class="mw-promo__code" dir="ltr">%2$s</span> <button type="button" class="mw-promo__copy" data-code="%2$s" data-done="%4$s" onclick="var b=this;(navigator.clipboard?navigator.clipboard.writeText(b.dataset.code):Promise.reject()).then(function(){b.textContent=b.dataset.done;}).catch(function(){window.prompt(b.textContent,b.dataset.code);});">%3$s</button></p></div>',
		esc_html(
			/* translators: %s: percent in Persian digits */
			sprintf( __( '%s٪ تخفیف برای اولین خرید با کد', 'woodshop-child' ), mw_fa_digits( (string) (int) $coupon->get_amount() ) )
		),
		esc_attr( $code ),
		esc_html__( 'کپی کد', 'woodshop-child' ),
		esc_attr__( 'کپی شد', 'woodshop-child' ),
		esc_attr( $where )
	);
}
add_action(
	'flatsome_before_header',
	static function () {
		echo mw_promo_bar( 'top' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	},
	5
);
add_action(
	'flatsome_after_header',
	static function () {
		if ( ! is_front_page() ) {
			echo mw_promo_bar( 'under' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		}
	},
	5
);
