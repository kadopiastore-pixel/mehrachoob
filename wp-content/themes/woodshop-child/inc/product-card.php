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

/** Category name under the product name: the deepest category of the product. */
function mw_card_category(): void {
	global $product;
	if ( ! $product instanceof WC_Product ) {
		return;
	}
	$terms = get_the_terms( $product->get_id(), 'product_cat' );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return;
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
	if ( $pick ) {
		echo '<p class="mw-card-cat">' . esc_html( preg_replace( '/\s*چوبی$/u', '', $pick->name ) ) . '</p>';
	}
}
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
