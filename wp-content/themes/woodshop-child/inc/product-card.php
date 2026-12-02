<?php
/**
 * Product card for every product grid (owner, 1405/09/07): the same language
 * as the homepage offer cards. Hooks into Flatsome's content-product.php; no
 * parent template is copied or edited.
 *
 * - One chip on the photo corner (Tikamoon pattern): frosted glass for «جدید»
 *   and «ناموجود», solid ink for «٪ تخفیف».
 * - Category name under the product name.
 * - «افزودن به سبد» slides up from the bottom of the photo on hover.
 * - Prices with Persian digits on the storefront (display only; data stays Latin).
 *
 * @package woodshop-child
 */

defined( 'ABSPATH' ) || exit;

/** Days a product counts as new. */
const MW_CARD_NEW_DAYS = 30;

/**
 * Latin and Arabic-Indic digits to Persian digits.
 *
 * @param string $text Text.
 * @return string
 */
function mw_fa_digits( string $text ): string {
	return strtr(
		$text,
		array(
			'0' => '۰',
			'1' => '۱',
			'2' => '۲',
			'3' => '۳',
			'4' => '۴',
			'5' => '۵',
			'6' => '۶',
			'7' => '۷',
			'8' => '۸',
			'9' => '۹',
			',' => '٬',
		)
	);
}

/**
 * Storefront prices in Persian digits. Admin screens keep Latin digits.
 *
 * @param string $formatted Formatted number.
 * @return string
 */
function mw_card_price_digits( $formatted ) {
	if ( is_admin() && ! wp_doing_ajax() ) {
		return $formatted;
	}
	return mw_fa_digits( (string) $formatted );
}
add_filter( 'formatted_woocommerce_price', 'mw_card_price_digits', 20 );

/**
 * Discount in whole percent, or 0.
 *
 * @param WC_Product $product Product.
 * @return int
 */
function mw_card_discount( $product ): int {
	if ( ! $product->is_on_sale() ) {
		return 0;
	}
	if ( $product->is_type( 'variable' ) ) {
		$best = 0;
		foreach ( $product->get_children() as $child_id ) {
			$child = wc_get_product( $child_id );
			if ( $child && $child->is_on_sale() ) {
				$best = max( $best, mw_card_discount( $child ) );
			}
		}
		return $best;
	}
	$regular = (int) $product->get_regular_price();
	$sale    = (int) $product->get_sale_price();
	return $regular > 0 && $sale > 0 && $sale < $regular ? (int) round( ( $regular - $sale ) * 100 / $regular ) : 0;
}

/** One chip on the photo corner, as on Tikamoon: soft rectangle, not a pill (owner, 1405/09/07). */
function mw_card_badges(): void {
	global $product;
	if ( ! $product instanceof WC_Product ) {
		return;
	}

	$badge = '';
	if ( ! $product->is_in_stock() ) {
		$badge = '<span class="mw-chip mw-chip--oos">' . esc_html__( 'ناموجود', 'woodshop-child' ) . '</span>';
	} elseif ( 'onbackorder' === $product->get_stock_status() ) {
		$badge = '<span class="mw-chip mw-chip--pre">' . esc_html__( 'پیش‌سفارش', 'woodshop-child' ) . '</span>';
	} elseif ( mw_card_discount( $product ) > 0 ) {
		$badge = '<span class="mw-chip mw-chip--sale">' . esc_html( mw_fa_digits( (string) mw_card_discount( $product ) ) ) . '٪ ' . esc_html__( 'تخفیف', 'woodshop-child' ) . '</span>';
	} else {
		$created = $product->get_date_created();
		if ( $created && $created->getTimestamp() > time() - MW_CARD_NEW_DAYS * DAY_IN_SECONDS ) {
			$badge = '<span class="mw-chip mw-chip--new">' . esc_html__( 'جدید', 'woodshop-child' ) . '</span>';
		}
	}

	if ( $badge ) {
		echo '<span class="mw-card-badges">' . $badge . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
	}
}
add_action( 'flatsome_woocommerce_shop_loop_images', 'mw_card_badges', 20 );

/**
 * The short line under the product name, after Tikamoon (owner 1405/09/09):
 * the product's short description when it has one, else its wood and size
 * from the attributes («چوب روس · ارتفاع ۱۸۰ سانتی‌متر»), else its category.
 */
function mw_card_category(): void {
	global $product;
	if ( ! $product instanceof WC_Product ) {
		return;
	}
	$line = mw_card_line( $product );
	if ( '' === $line ) {
		$line = mw_card_category_name( $product );
	}
	if ( '' !== $line ) {
		echo '<p class="mw-card-cat">' . esc_html( $line ) . '</p>';
	}
}

/**
 * Wood · size from the product data, or its short description; '' if neither.
 *
 * @param WC_Product $product Product.
 */
function mw_card_line( WC_Product $product ): string {
	$short = trim( wp_strip_all_tags( (string) $product->get_short_description() ) );
	if ( '' !== $short ) {
		return wp_trim_words( $short, 10, '…' );
	}
	if ( ! class_exists( '\Woodshop\Core\Catalog\ListingRules' ) ) {
		return '';
	}
	// Same rule as the auto-filled short description (woodshop-core).
	$attrs = array();
	foreach ( $product->get_attributes() as $attr ) {
		if ( ! $attr instanceof WC_Product_Attribute ) {
			continue;
		}
		$label = wc_attribute_label( $attr->get_name(), $product );
		$vals  = $attr->is_taxonomy() ? wc_get_product_terms( $product->get_id(), $attr->get_name(), array( 'fields' => 'names' ) ) : $attr->get_options();
		if ( ! isset( $attrs[ $label ] ) ) {
			$attrs[ $label ] = (string) ( $vals[0] ?? '' );
		}
	}
	return \Woodshop\Core\Catalog\ListingRules::short_line( $attrs );
}

/**
 * The deepest category of the product, without «چوبی».
 *
 * @param WC_Product $product Product.
 */
function mw_card_category_name( WC_Product $product ): string {
	$terms = get_the_terms( $product->get_id(), 'product_cat' );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return '';
	}
	$skip  = (int) get_option( 'default_product_cat' );
	$pick  = null;
	$depth = -1;
	foreach ( $terms as $term ) {
		if ( (int) $term->term_id === $skip ) {
			continue;
		}
		$d = count( get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) );
		if ( $d > $depth ) {
			$pick  = $term;
			$depth = $d;
		}
	}
	return $pick ? (string) preg_replace( '/\s*چوبی$/u', '', $pick->name ) : '';
}

/** Heart on the photo: saves the product to the wishlist (assets/js/mega-menu.js). */
function mw_card_wish(): void {
	global $product;
	if ( ! $product instanceof WC_Product ) {
		return;
	}
	printf(
		'<button type="button" class="mw-wish" data-id="%1$d" aria-pressed="false" aria-label="%2$s"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20s-7-4.4-9.2-8.6C1.4 8.7 3 5.5 6.2 5.1 8.4 4.8 10.2 6 12 8c1.8-2 3.6-3.2 5.8-2.9 3.2.4 4.8 3.6 3.4 6.3C19 15.6 12 20 12 20z"/></svg></button>',
		(int) $product->get_id(),
		esc_attr( sprintf( /* translators: %s: product name */ __( 'افزودن «%s» به علاقه‌مندی‌ها', 'woodshop-child' ), $product->get_name() ) )
	);
}
add_action( 'flatsome_woocommerce_shop_loop_images', 'mw_card_wish', 30 );
add_action( 'woocommerce_shop_loop_item_title', 'mw_card_category', 20 );

/** «افزودن به سبد» in the slide-up area of the photo; nothing for products that cannot be bought. */
function mw_card_add_to_cart(): void {
	global $product;
	if ( ! $product instanceof WC_Product || ! $product->is_in_stock() || ! $product->is_purchasable() ) {
		return;
	}
	echo '<span class="mw-card-add">';
	woocommerce_template_loop_add_to_cart();
	echo '</span>';
}
add_action( 'flatsome_product_box_actions', 'mw_card_add_to_cart', 5 );

/**
 * Short, clear button labels in the grid.
 *
 * @param string     $text    Label.
 * @param WC_Product $product Product.
 * @return string
 */
function mw_card_add_to_cart_text( $text, $product ) {
	if ( ! doing_action( 'flatsome_product_box_actions' ) ) {
		return $text;
	}
	return $product->is_type( 'simple' ) ? __( 'افزودن به سبد', 'woodshop-child' ) : __( 'انتخاب گزینه‌ها', 'woodshop-child' );
}
add_filter( 'woocommerce_product_add_to_cart_text', 'mw_card_add_to_cart_text', 20, 2 );

/*
 * Wishlist (owner 1405/09/09): hearts on the cards keep product IDs in the
 * visitor's browser (localStorage, assets/js/mega-menu.js); /wishlist/ lists
 * them through the public Store API. The header heart points there.
 */
foreach ( array( 'nav_position_text_top', 'nav_position_text', 'top_right_text', 'topbar_left', 'topbar_right' ) as $mw_mod ) {
	add_filter(
		'theme_mod_' . $mw_mod,
		static function ( $html ) {
			return is_string( $html ) ? str_replace( 'href="/my-account/" aria-label="علاقه‌مندی‌ها"', 'href="/wishlist/" aria-label="علاقه‌مندی‌ها"', $html ) : $html;
		}
	);
}

/** [mw_wishlist]: the saved products, drawn in the browser. */
function mw_wishlist_shortcode(): string {
	return sprintf(
		'<h1 class="mw-wishlist__title">%6$s</h1><div class="mw-wishlist" id="mw-wishlist" data-empty="%1$s" data-remove="%2$s" data-shop="%3$s" data-shop-text="%4$s"><p class="mw-wishlist__note">%5$s</p></div>',
		esc_attr__( 'هنوز محصولی به علاقه‌مندی‌ها اضافه نکرده‌اید. روی قلب کارت هر محصول بزنید تا اینجا بماند.', 'woodshop-child' ),
		esc_attr__( 'حذف', 'woodshop-child' ),
		esc_url( wc_get_page_permalink( 'shop' ) ),
		esc_attr__( 'دیدن محصولات', 'woodshop-child' ),
		esc_html__( 'در حال بارگذاری…', 'woodshop-child' ),
		esc_html__( 'علاقه‌مندی‌ها', 'woodshop-child' )
	);
}
add_shortcode( 'mw_wishlist', 'mw_wishlist_shortcode' );

/** «در ۲ سایز · ۲ رنگ» under the price of variable products (owner 1405/09/10). */
function mw_card_versions(): void {
	global $product;
	if ( ! $product instanceof WC_Product || ! $product->is_type( 'variable' ) ) {
		return;
	}
	$parts = array();
	foreach ( $product->get_variation_attributes() as $name => $options ) {
		$label = wc_attribute_label( $name, $product );
		$count = count( (array) $options );
		if ( $count < 2 ) {
			continue;
		}
		/* translators: 1: number in Persian digits, 2: attribute label, e.g. سایز */
		$parts[] = sprintf( __( '%1$s %2$s', 'woodshop-child' ), mw_fa_digits( (string) $count ), $label );
	}
	if ( $parts ) {
		echo '<p class="mw-card-versions">' . esc_html( __( 'در', 'woodshop-child' ) . ' ' . implode( ' · ', $parts ) ) . '</p>';
	}
}
add_action( 'woocommerce_after_shop_loop_item_title', 'mw_card_versions', 20 );

// The wishlist is private to each browser: keep its page out of search.
add_filter(
	'wp_robots',
	static function ( $robots ) {
		if ( is_page() && has_shortcode( (string) get_post_field( 'post_content', get_queried_object_id() ), 'mw_wishlist' ) ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	}
);
