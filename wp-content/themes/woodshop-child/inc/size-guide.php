<?php
/**
 * «راهنمای ابعاد» tab for mirrors (FR-1.5): a drawing with the product's own
 * height and width, a dimension table, and short tips for choosing a size.
 * Only for products in the wooden-mirrors category tree. Display only.
 *
 * Height comes from the product dimensions, or else from the «ارتفاع»
 * attribute (e.g. "180 سانتی‌متر").
 *
 * @package woodshop-child
 */

defined( 'ABSPATH' ) || exit;

/**
 * Is the product a mirror (wooden-mirrors or one of its children)?
 *
 * @param WC_Product $product Product.
 */
function mw_size_guide_is_mirror( WC_Product $product ): bool {
	$root = get_term_by( 'slug', 'wooden-mirrors', 'product_cat' );
	if ( ! $root ) {
		return false;
	}
	foreach ( $product->get_category_ids() as $id ) {
		if ( (int) $id === (int) $root->term_id || term_is_ancestor_of( (int) $root->term_id, (int) $id, 'product_cat' ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Dimensions in cm: height, width, depth (0 = unknown) and weight in kg.
 *
 * @param WC_Product $product Product.
 * @return array{h: float, w: float, d: float, kg: float}
 */
function mw_size_guide_dims( WC_Product $product ): array {
	$h = (float) $product->get_height();
	if ( $h <= 0 ) {
		$attr = (string) $product->get_attribute( 'ارتفاع' );
		if ( preg_match( '/(\d+(?:[.,]\d+)?)/', str_replace( array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' ), array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ), $attr ), $m ) ) {
			$h = (float) str_replace( ',', '.', $m[1] );
		}
	}
	return array(
		'h'  => $h,
		'w'  => (float) $product->get_width(),
		'd'  => (float) $product->get_length(),
		'kg' => (float) $product->get_weight(),
	);
}

add_filter(
	'woocommerce_product_tabs',
	static function ( $tabs ) {
		global $product;
		if ( ! $product instanceof WC_Product || ! mw_size_guide_is_mirror( $product ) ) {
			return $tabs;
		}
		$tabs['mw_size_guide'] = array(
			'title'    => __( 'راهنمای ابعاد', 'woodshop-child' ),
			'priority' => 25,
			'callback' => 'mw_size_guide_render',
		);
		return $tabs;
	},
	20
);

/**
 * Tab body.
 */
function mw_size_guide_render(): void {
	global $product;
	if ( ! $product instanceof WC_Product ) {
		return;
	}
	$d   = mw_size_guide_dims( $product );
	$num = static function ( float $v, string $unit ): string {
		$text = rtrim( rtrim( number_format( $v, 1, '.', '' ), '0' ), '.' );
		return mw_fa_digits( $text ) . ' ' . $unit;
	};
	$is_floor = $d['h'] >= 120;

	// Drawing: a tall or a small arched frame with the known measures.
	$h_label = $d['h'] > 0 ? $num( $d['h'], 'سانتی‌متر' ) : __( 'ارتفاع', 'woodshop-child' );
	$w_label = $d['w'] > 0 ? $num( $d['w'], 'سانتی‌متر' ) : __( 'عرض', 'woodshop-child' );
	$frame_h = $is_floor ? 200 : 120;
	$frame_w = $is_floor ? 80 : 90;
	$x       = 110;
	$known   = array();
	if ( $d['h'] > 0 ) {
		$known[] = __( 'ارتفاع', 'woodshop-child' ) . ' ' . $h_label;
	}
	if ( $d['w'] > 0 ) {
		$known[] = __( 'عرض', 'woodshop-child' ) . ' ' . $w_label;
	}
	$aria = __( 'نقشه‌ی ابعاد آینه', 'woodshop-child' ) . ( $known ? ': ' . implode( '، ', $known ) : '' );
	$y       = 20 + ( 200 - $frame_h );
	?>
	<div class="mw-size-guide" dir="rtl">
		<svg class="mw-size-guide__svg" viewBox="0 0 300 264" role="img" aria-label="<?php echo esc_attr( $aria ); ?>">
			<path d="M<?php echo (int) $x; ?> <?php echo (int) ( $y + $frame_h ); ?> V<?php echo (int) ( $y + $frame_w / 2 ); ?> A<?php echo (int) ( $frame_w / 2 ); ?> <?php echo (int) ( $frame_w / 2 ); ?> 0 0 1 <?php echo (int) ( $x + $frame_w ); ?> <?php echo (int) ( $y + $frame_w / 2 ); ?> V<?php echo (int) ( $y + $frame_h ); ?> Z" fill="none" stroke="currentColor" stroke-width="6"/>
			<line x1="<?php echo (int) ( $x + $frame_w + 22 ); ?>" y1="<?php echo (int) $y; ?>" x2="<?php echo (int) ( $x + $frame_w + 22 ); ?>" y2="<?php echo (int) ( $y + $frame_h ); ?>" stroke="currentColor" stroke-width="1.5" marker-start="url(#mw-sg-a)" marker-end="url(#mw-sg-a)"/>
			<line x1="<?php echo (int) $x; ?>" y1="<?php echo (int) ( $y + $frame_h + 16 ); ?>" x2="<?php echo (int) ( $x + $frame_w ); ?>" y2="<?php echo (int) ( $y + $frame_h + 16 ); ?>" stroke="currentColor" stroke-width="1.5" marker-start="url(#mw-sg-a)" marker-end="url(#mw-sg-a)"/>
			<text x="<?php echo (int) ( $x + $frame_w + 30 ); ?>" y="<?php echo (int) ( $y + $frame_h / 2 ); ?>" font-size="12" fill="currentColor" text-anchor="start" direction="rtl"><?php echo esc_html( $h_label ); ?></text>
			<text x="<?php echo (int) ( $x + $frame_w / 2 ); ?>" y="<?php echo (int) ( $y + $frame_h + 34 ); ?>" font-size="12" fill="currentColor" text-anchor="middle" direction="rtl"><?php echo esc_html( $w_label ); ?></text>
			<defs><marker id="mw-sg-a" viewBox="0 0 10 10" refX="5" refY="5" markerWidth="5" markerHeight="5" orient="auto-start-reverse"><path d="M0 0 L10 5 L0 10 z" fill="currentColor"/></marker></defs>
		</svg>

		<table class="mw-size-guide__table shop_attributes">
			<tbody>
			<?php
			$rows = array(
				__( 'ارتفاع', 'woodshop-child' ) => $d['h'] > 0 ? $num( $d['h'], 'سانتی‌متر' ) : '',
				__( 'عرض', 'woodshop-child' )   => $d['w'] > 0 ? $num( $d['w'], 'سانتی‌متر' ) : '',
				__( 'عمق', 'woodshop-child' )   => $d['d'] > 0 ? $num( $d['d'], 'سانتی‌متر' ) : '',
				__( 'وزن', 'woodshop-child' )   => $d['kg'] > 0 ? $num( $d['kg'], 'کیلوگرم' ) : '',
			);
			foreach ( $rows as $label => $value ) {
				if ( '' !== $value ) {
					printf( '<tr><th>%s</th><td>%s</td></tr>', esc_html( $label ), esc_html( $value ) );
				}
			}
			?>
			</tbody>
		</table>

		<ul class="mw-size-guide__tips">
			<?php if ( $is_floor ) : ?>
				<li><?php esc_html_e( 'برای دیدن قد کامل، ارتفاع آینه باید دست‌کم نصف قد شما باشد؛ آینه‌ی ۱۸۰ سانتی‌متری برای بیشتر افراد کافی است.', 'woodshop-child' ); ?></li>
				<li><?php esc_html_e( 'آینه‌ی قدی را می‌توانید به دیوار تکیه دهید یا با پیچ روی دیوار نصب کنید؛ پیش از خرید، ارتفاع زیر سقف و جای قرنیز را اندازه بگیرید.', 'woodshop-child' ); ?></li>
				<li><?php esc_html_e( 'کنار در ورودی یا روبه‌روی پنجره، آینه‌ی بزرگ نور اتاق را بیشتر و فضا را بازتر نشان می‌دهد.', 'woodshop-child' ); ?></li>
			<?php else : ?>
				<li><?php esc_html_e( 'آینه‌ی رومیزی را برای میز آرایش، کنسول یا کنار تخت انتخاب کنید؛ عمق و عرض سطح را پیش از خرید اندازه بگیرید.', 'woodshop-child' ); ?></li>
			<?php endif; ?>
			<li><?php esc_html_e( 'ابعاد ممکن است تا حدود یک سانتی‌متر با عدد جدول فرق داشته باشد.', 'woodshop-child' ); ?></li>
		</ul>
	</div>
	<?php
}

/* =============================================================================
 * Product page after Tikamoon (owner 1405/09/09). Square gallery on the right
 * with thumbnails under it and zoom; on the left: promo, name, short line,
 * dimensions with icons, key points, price, wishlist + add to cart, delivery.
 * Under them: four trust cards, then the details as an accordion.
 * Styles: assets/css/round5.css («Product page»).
 * ========================================================================== */

// Accordion instead of tabs; zoom on hover on the photos.
add_filter( 'theme_mod_product_display', static fn( $v ) => is_admin() ? $v : 'accordian' );
add_filter( 'theme_mod_product_zoom', static fn( $v ) => is_admin() ? $v : 1 );

add_action(
	'wp',
	static function () {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_excerpt', 20 );
		remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_meta', 40 );
		remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_sharing', 50 );
		add_action( 'woocommerce_single_product_summary', 'mw_pdp_promo', 4 );
		add_action( 'woocommerce_single_product_summary', 'mw_pdp_subtitle', 6 );
		add_action( 'woocommerce_single_product_summary', 'mw_pdp_dims', 7 );
		add_action( 'woocommerce_single_product_summary', 'mw_pdp_points', 8 );
		add_action( 'woocommerce_single_product_summary', 'mw_pdp_delivery', 31 );
		add_action( 'woocommerce_single_product_summary', 'mw_pdp_tags', 32 );
		add_action( 'woocommerce_before_single_product_summary', 'mw_pdp_share', 25 );
		add_action( 'woocommerce_after_add_to_cart_button', 'mw_pdp_wish' );
		add_action( 'woocommerce_after_single_product_summary', 'mw_pdp_trust', 5 );
	}
);

/** First-order code, as on the listings (same coupon as the black bar). */
function mw_pdp_promo(): void {
	if ( ! function_exists( 'wc_get_coupon_id_by_code' ) || ! defined( 'MW_PROMO_COUPON' ) ) {
		return;
	}
	$id = wc_get_coupon_id_by_code( MW_PROMO_COUPON );
	if ( ! $id || 'publish' !== get_post_status( $id ) ) {
		return;
	}
	$coupon  = new WC_Coupon( $id );
	$expires = $coupon->get_date_expires();
	if ( ( $expires && $expires->getTimestamp() < time() ) || 'percent' !== $coupon->get_discount_type() ) {
		return;
	}
	$code = strtoupper( $coupon->get_code() );
	printf(
		'<div class="mw-pdp-deal"><span class="mw-pdp-deal__icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/></svg></span><span class="mw-pdp-deal__text"><strong>%1$s</strong><span>%2$s <b dir="ltr">%3$s</b></span></span><button type="button" class="mw-pdp-deal__copy" data-code="%3$s" data-done="%5$s" onclick="var b=this;(navigator.clipboard?navigator.clipboard.writeText(b.dataset.code):Promise.reject()).then(function(){b.textContent=b.dataset.done;}).catch(function(){window.prompt(b.textContent,b.dataset.code);});">%4$s</button></div>',
		esc_html(
			/* translators: %s: percent, Persian digits */
			sprintf( __( '%s٪ تخفیف برای اولین خرید', 'woodshop-child' ), mw_fa_digits( (string) (int) $coupon->get_amount() ) )
		),
		esc_html__( 'با کد', 'woodshop-child' ),
		esc_attr( $code ),
		esc_html__( 'کپی کد', 'woodshop-child' ),
		esc_attr__( 'کپی شد', 'woodshop-child' )
	);
}

/** The short description as a quiet line under the name. */
function mw_pdp_subtitle(): void {
	global $product;
	if ( ! $product instanceof WC_Product ) {
		return;
	}
	$line = trim( wp_strip_all_tags( (string) $product->get_short_description() ) );
	if ( '' === $line && function_exists( 'mw_card_line' ) ) {
		$line = mw_card_line( $product );
	}
	if ( '' !== $line ) {
		echo '<p class="mw-pdp-sub">' . esc_html( $line ) . '</p>';
	}
}

/**
 * Height, width, length, diameter from the product (dimensions fields, the
 * «ارتفاع» attribute, or the «ابعاد» text), in whole cm.
 *
 * @param WC_Product $product Product.
 * @return array<string, int> label key => cm
 */
function mw_pdp_dim_values( WC_Product $product ): array {
	$out = array();
	$d   = function_exists( 'mw_size_guide_dims' ) ? mw_size_guide_dims( $product ) : array();
	if ( ! empty( $d['h'] ) ) {
		$out['h'] = (int) round( $d['h'] );
	}
	if ( ! empty( $d['w'] ) ) {
		$out['w'] = (int) round( $d['w'] );
	}
	if ( ! empty( $d['d'] ) ) {
		$out['l'] = (int) round( $d['d'] );
	}
	$raw = (string) $product->get_attribute( 'ابعاد (سانتی‌متر)' );
	if ( '' !== $raw ) {
		$raw  = str_replace( array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' ), array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ), $raw );
		$keys = array(
			'l' => 'طول',
			'w' => 'عرض',
			'd' => 'قطر',
			'h' => 'ارتفاع',
		);
		foreach ( $keys as $k => $word ) {
			if ( ! isset( $out[ $k ] ) && preg_match( '/' . $word . '\s*([\d.]+)/u', $raw, $m ) ) {
				$out[ $k ] = (int) round( (float) $m[1] );
			}
		}
	}
	return array_filter( $out );
}

/** Dimensions with small line icons, like Tikamoon's Height / Width / Depth. */
function mw_pdp_dims(): void {
	global $product;
	if ( ! $product instanceof WC_Product ) {
		return;
	}
	$vals = mw_pdp_dim_values( $product );
	if ( ! $vals ) {
		return;
	}
	$meta  = array(
		'h' => array( __( 'ارتفاع', 'woodshop-child' ), '<path d="M12 3v18M8 7l4-4 4 4M8 17l4 4 4-4"/>' ),
		'w' => array( __( 'عرض', 'woodshop-child' ), '<path d="M3 12h18M7 8l-4 4 4 4M17 8l4 4-4 4"/>' ),
		'l' => array( __( 'طول', 'woodshop-child' ), '<path d="M3 12h18M7 8l-4 4 4 4M17 8l4 4-4 4"/>' ),
		'd' => array( __( 'قطر', 'woodshop-child' ), '<circle cx="12" cy="12" r="8"/><path d="M6.5 17.5l11-11"/>' ),
	);
	$items = '';
	foreach ( array( 'h', 'w', 'l', 'd' ) as $k ) {
		if ( empty( $vals[ $k ] ) ) {
			continue;
		}
		$items .= sprintf(
			'<li><span class="mw-pdp-dims__icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round">%1$s</svg></span><span><small>%2$s</small><b>%3$s</b></span></li>',
			$meta[ $k ][1],
			esc_html( $meta[ $k ][0] ),
			esc_html( mw_fa_digits( (string) $vals[ $k ] ) . ' ' . __( 'سانتی‌متر', 'woodshop-child' ) )
		);
	}
	echo '<ul class="mw-pdp-dims">' . $items . '</ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
}

/** Key points with check marks, from the product's own data. */
function mw_pdp_points(): void {
	global $product;
	if ( ! $product instanceof WC_Product ) {
		return;
	}
	$points = array();
	$wood   = mw_pdp_attr( $product, 'جنس چوب' );
	$mat    = mw_pdp_attr( $product, 'جنس' );
	if ( '' !== $wood ) {
		/* translators: %s: wood, e.g. گردو */
		$points[] = sprintf( __( 'ساخته‌شده از چوب طبیعی %s', 'woodshop-child' ), $wood );
	} elseif ( '' !== $mat ) {
		$short    = class_exists( '\Woodshop\Core\Catalog\ListingRules' ) ? \Woodshop\Core\Catalog\ListingRules::short_line( array( 'جنس' => $mat ) ) : $mat;
		/* translators: %s: material */
		$points[] = sprintf( __( 'جنس: %s', 'woodshop-child' ), $short );
	}
	$style = mw_pdp_attr( $product, 'سبک' );
	if ( '' !== $style ) {
		/* translators: %s: style, e.g. دفرمه */
		$points[] = sprintf( __( 'طرح %s', 'woodshop-child' ), $style );
	}
	if ( function_exists( 'mw_size_guide_is_mirror' ) && mw_size_guide_is_mirror( $product ) ) {
		$points[] = __( 'راهنمای ابعاد و جای نصب در همین صفحه', 'woodshop-child' );
	}
	$points[] = __( 'ارسال به سراسر ایران', 'woodshop-child' );
	$items    = '';
	foreach ( $points as $p ) {
		$items .= '<li>' . esc_html( $p ) . '</li>';
	}
	echo '<ul class="mw-pdp-points">' . $items . '</ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
}

/**
 * First value of an attribute found by its label (taxonomy or custom), or ''.
 *
 * @param WC_Product $product Product.
 * @param string     $label   Label, e.g. «جنس چوب».
 */
function mw_pdp_attr( WC_Product $product, string $label ): string {
	foreach ( $product->get_attributes() as $attr ) {
		if ( ! $attr instanceof WC_Product_Attribute || wc_attribute_label( $attr->get_name(), $product ) !== $label ) {
			continue;
		}
		$vals = $attr->is_taxonomy() ? wc_get_product_terms( $product->get_id(), $attr->get_name(), array( 'fields' => 'names' ) ) : $attr->get_options();
		return trim( (string) ( $vals[0] ?? '' ) );
	}
	return '';
}

/** The heart next to «افزودن به سبد». */
function mw_pdp_wish(): void {
	if ( function_exists( 'mw_card_wish' ) ) {
		mw_card_wish();
	}
}

/** Delivery line under the buttons. */
function mw_pdp_delivery(): void {
	global $product;
	$lead = __( 'ارسال به سراسر ایران.', 'woodshop-child' );
	if ( $product instanceof WC_Product && class_exists( '\Woodshop\Core\Catalog\Preorder' ) ) {
		$cls  = '\Woodshop\Core\Catalog\Preorder';
		$lead = 'onbackorder' === $product->get_stock_status()
			/* translators: %s: «۳ هفته‌ی کاری» */
			? sprintf( __( 'پیش‌سفارش، آماده‌سازی %s.', 'woodshop-child' ), $cls::weeks_label( $cls::weeks( get_option( $cls::OPTION, $cls::DEFAULT_WEEKS ) ) ) )
			: $cls::ship_label() . '، ' . __( 'به سراسر ایران.', 'woodshop-child' );
	}
	printf(
		'<p class="mw-pdp-ship"><b>%1$s</b> <a href="%2$s">%3$s</a></p>',
		esc_html( $lead ),
		esc_url( home_url( '/shipping/' ) ),
		esc_html__( 'زمان و هزینه‌ی ارسال', 'woodshop-child' )
	);
}

/** Four trust cards under the product, like Tikamoon's FSC / assembly row. */
function mw_pdp_trust(): void {
	$cards = array(
		array( __( 'چوب طبیعی', 'woodshop-child' ), '<path d="M12 22V12"/><path d="M12 12c-3 0-6-2.5-6-6 3 0 6 2.5 6 6zM12 15c3 0 6-2.5 6-6-3 0-6 2.5-6 6z"/>', '' ),
		array( __( 'ارسال به سراسر ایران', 'woodshop-child' ), '<path d="M3 7h11v9H3zM14 10h4l3 3v3h-7z"/><circle cx="7" cy="18" r="1.6"/><circle cx="17" cy="18" r="1.6"/>', home_url( '/shipping/' ) ),
		array( __( 'شرایط بازگرداندن کالا', 'woodshop-child' ), '<path d="M4 12a8 8 0 1 0 2.4-5.7"/><path d="M4 4v4h4"/>', home_url( '/returns/' ) ),
		array( __( 'خرید عمده با قیمت همکاری', 'woodshop-child' ), '<path d="M3 9l1.5-5h15L21 9M4 9v11h16V9M3 9h18"/><path d="M9 20v-6h6v6"/>', home_url( '/wholesale/' ) ),
	);
	$out = '';
	foreach ( $cards as $c ) {
		$inner = sprintf( '<svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">%1$s</svg><span>%2$s</span>', $c[1], esc_html( $c[0] ) );
		$out  .= $c[2] ? '<li><a href="' . esc_url( $c[2] ) . '">' . $inner . '</a></li>' : '<li><div>' . $inner . '</div></li>';
	}
	echo '<ul class="mw-pdp-trust">' . $out . '</ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
}

// Accordion: product code and category first in «مشخصات فنی»; care and delivery sections.
add_filter(
	'woocommerce_product_tabs',
	static function ( $tabs ) {
		if ( isset( $tabs['description'] ) ) {
			$tabs['description']['title'] = __( 'توضیحات محصول', 'woodshop-child' );
		}
		$tabs['additional_information'] = array(
			'title'    => __( 'مشخصات فنی', 'woodshop-child' ),
			'priority' => 20,
			'callback' => 'mw_pdp_specs',
		);
		$tabs['mw_care']                = array(
			'title'    => __( 'نگهداری از چوب', 'woodshop-child' ),
			'priority' => 30,
			'callback' => 'mw_pdp_care',
		);
		$tabs['mw_shipping']            = array(
			'title'    => __( 'ارسال و بازگرداندن', 'woodshop-child' ),
			'priority' => 35,
			'callback' => 'mw_pdp_shipping',
		);
		// One place for buyers' words (owner 1405/09/10): WooCommerce reviews,
		// named «تجربه‌های خرید»; the theme's separate «feedback» box goes.
		unset( $tabs['feedback'] );
		if ( isset( $tabs['reviews'] ) ) {
			global $product;
			$count                       = $product instanceof WC_Product ? (int) $product->get_review_count() : 0;
			$tabs['reviews']['priority'] = 40;
			$tabs['reviews']['title']    = $count
				/* translators: %s: number of reviews, Persian digits */
				? sprintf( __( 'تجربه‌های خرید (%s)', 'woodshop-child' ), mw_fa_digits( (string) $count ) )
				: __( 'تجربه‌های خرید', 'woodshop-child' );
		}
		return $tabs;
	},
	98 // Before WooCommerce sorts the sections (99), after the theme adds «feedback».
);

/** «مشخصات فنی»: code, category, then the attributes table. */
function mw_pdp_specs(): void {
	global $product;
	if ( ! $product instanceof WC_Product ) {
		return;
	}
	$rows = '';
	// The product code is for us, not the shopper: a quiet note on the title row (moved there by the script below).
	if ( $product->get_sku() ) {
		printf( '<span class="mw-acc-sku" hidden>%1$s <b dir="ltr">%2$s</b></span>', esc_html__( 'شناسه', 'woodshop-child' ), esc_html( $product->get_sku() ) );
	}
	$cats = wc_get_product_category_list( $product->get_id(), '، ' );
	if ( $cats ) {
		$rows .= '<tr><th>' . esc_html__( 'دسته', 'woodshop-child' ) . '</th><td>' . wp_kses_post( $cats ) . '</td></tr>';
	}
	if ( $rows ) {
		echo '<table class="woocommerce-product-attributes shop_attributes mw-pdp-spec-top"><tbody>' . $rows . '</tbody></table>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}
	wc_display_product_attributes( $product );
}

/** «نگهداری از چوب». */
function mw_pdp_care(): void {
	$items = array(
		__( 'برای گردگیری از دستمال نرم و خشک استفاده کنید.', 'woodshop-child' ),
		__( 'آب یا مایعات را روی چوب نگذارید و اگر ریخت، زود خشکش کنید.', 'woodshop-child' ),
		__( 'از مواد شوینده‌ی قوی، سفیدکننده و پاک‌کننده‌های ساینده استفاده نکنید.', 'woodshop-child' ),
		__( 'محصول را دور از نور مستقیم آفتاب و منبع گرما نگه دارید تا رنگ و فرم چوب ثابت بماند.', 'woodshop-child' ),
		__( 'هر چند ماه یک بار با کمی روغن مخصوص چوب، سطح آن را تازه کنید.', 'woodshop-child' ),
	);
	echo '<ul class="mw-pdp-care">';
	foreach ( $items as $i ) {
		echo '<li>' . esc_html( $i ) . '</li>';
	}
	echo '</ul>';
}

/** «ارسال و بازگرداندن». */
function mw_pdp_shipping(): void {
	printf(
		'<p>%1$s</p><p><a href="%2$s">%3$s</a> · <a href="%4$s">%5$s</a></p>',
		esc_html__( 'سفارش‌ها به سراسر ایران ارسال می‌شوند. زمان و هزینه‌ی ارسال به شهر مقصد و اندازه‌ی محصول بستگی دارد.', 'woodshop-child' ),
		esc_url( home_url( '/shipping/' ) ),
		esc_html__( 'شیوه‌ی ارسال', 'woodshop-child' ),
		esc_url( home_url( '/returns/' ) ),
		esc_html__( 'شرایط بازگرداندن کالا', 'woodshop-child' )
	);
}

/*
 * Hover zoom on the main photo (desktop): the photo grows 2× and follows the
 * pointer. A tap or click still opens Flatsome's full-screen lightbox, where
 * phones can pinch to zoom.
 */
add_action(
	'wp_footer',
	static function () {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		?>
<script>
(function () {
	if (!window.matchMedia('(hover: hover) and (pointer: fine)').matches) { return; }
	document.addEventListener('mousemove', function (e) {
		var box = e.target.closest('.product-gallery .woocommerce-product-gallery__image');
		document.querySelectorAll('.mw-zooming').forEach(function (el) { if (el !== box) { el.classList.remove('mw-zooming'); el.querySelector('img').style.transformOrigin = ''; } });
		if (!box) { return; }
		var img = box.querySelector('img');
		var r = box.getBoundingClientRect();
		img.style.transformOrigin = ((e.clientX - r.left) / r.width * 100) + '% ' + ((e.clientY - r.top) / r.height * 100) + '%';
		box.classList.add('mw-zooming');
	});
})();
</script>
		<?php
	},
	30
);

/** Product tags as small chips under the delivery line (owner 1405/09/09). */
function mw_pdp_tags(): void {
	global $product;
	if ( ! $product instanceof WC_Product ) {
		return;
	}
	$terms = get_the_terms( $product->get_id(), 'product_tag' );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return;
	}
	$out = '';
	foreach ( $terms as $t ) {
		$out .= sprintf( '<li><a href="%1$s">%2$s</a></li>', esc_url( get_term_link( $t ) ), esc_html( $t->name ) );
	}
	printf(
		'<div class="mw-pdp-tags"><span>%1$s</span><ul>%2$s</ul></div>',
		esc_html__( 'مناسب برای', 'woodshop-child' ),
		$out // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	);
}

/**
 * Share button, moved onto the main photo by the script below: the phone's
 * own share sheet where there is one, else a small menu (copy link,
 * WhatsApp, Telegram).
 */
function mw_pdp_share(): void {
	$url   = get_permalink();
	$title = get_the_title();
	printf(
		'<div class="mw-share" id="mw-share" hidden><button type="button" class="mw-share__btn" aria-expanded="false" aria-controls="mw-share-menu" aria-label="%1$s" data-url="%2$s" data-title="%3$s"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="19" r="2.5"/><path d="M8.2 10.8l7.6-4.4M8.2 13.2l7.6 4.4"/></svg></button><ul class="mw-share__menu" id="mw-share-menu" hidden><li><button type="button" class="mw-share__copy" data-done="%5$s">%4$s</button></li><li><a href="%6$s" target="_blank" rel="noopener">%7$s</a></li><li><a href="%8$s" target="_blank" rel="noopener">%9$s</a></li></ul></div>',
		esc_attr__( 'اشتراک‌گذاری', 'woodshop-child' ),
		esc_url( $url ),
		esc_attr( $title ),
		esc_html__( 'کپی لینک', 'woodshop-child' ),
		esc_attr__( 'لینک کپی شد', 'woodshop-child' ),
		esc_url( 'https://wa.me/?text=' . rawurlencode( $title . ' ' . $url ) ),
		esc_html__( 'واتس‌اپ', 'woodshop-child' ),
		esc_url( 'https://t.me/share/url?url=' . rawurlencode( $url ) . '&text=' . rawurlencode( $title ) ),
		esc_html__( 'تلگرام', 'woodshop-child' )
	);
}

add_action(
	'wp_footer',
	static function () {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		?>
<script>
(function () {
	var sku = document.querySelector('.mw-acc-sku');
	var specTitle = document.getElementById('accordion-additional_information-label');
	if (sku && specTitle) { specTitle.appendChild(sku); sku.hidden = false; }
	var box = document.getElementById('mw-share');
	var gal = document.querySelector('.product-gallery .product-images');
	if (!box || !gal) { return; }
	gal.appendChild(box);
	box.hidden = false;
	var btn = box.querySelector('.mw-share__btn');
	var menu = box.querySelector('.mw-share__menu');
	function close() { menu.hidden = true; btn.setAttribute('aria-expanded', 'false'); }
	btn.addEventListener('click', function (e) {
		e.preventDefault(); e.stopPropagation();
		if (navigator.share && window.matchMedia('(pointer: coarse)').matches) {
			navigator.share({ title: btn.dataset.title, url: btn.dataset.url }).catch(function () {});
			return;
		}
		menu.hidden = !menu.hidden;
		btn.setAttribute('aria-expanded', menu.hidden ? 'false' : 'true');
	});
	box.querySelector('.mw-share__copy').addEventListener('click', function (e) {
		var c = e.currentTarget;
		e.stopPropagation();
		(navigator.clipboard ? navigator.clipboard.writeText(btn.dataset.url) : Promise.reject()).then(function () { c.textContent = c.dataset.done; setTimeout(close, 900); }).catch(function () { window.prompt('', btn.dataset.url); });
	});
	document.addEventListener('click', function (e) { if (!box.contains(e.target)) { close(); } });
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { close(); } });
})();
</script>
		<?php
	},
	31
);


/* ---- Variable products: buttons and swatches instead of dropdowns -----------
 * (owner 1405/09/10). The WooCommerce <select> stays in the page and keeps
 * driving the variation form; the buttons only set it. Colours get round
 * swatches (MW_SWATCHES), everything else pill buttons. The main price on
 * the page follows the chosen variation.
 */

/**
 * Colour name => swatch colour. Names not listed get a neutral swatch.
 *
 * @return array<string, string>
 */
function mw_swatch_colors(): array {
	return array(
		'طبیعی'       => '#c8996a',
		'روشن'        => '#d9b48a',
		'گردویی'      => '#7a4a2a',
		'گردویی تیره' => '#5a3520',
		'قهوه‌ای'     => '#6b4226',
		'تیره'        => '#4a2c18',
		'مشکی'        => '#1e1a17',
		'سفید'        => '#f4f1ec',
		'طوسی'        => '#9b9690',
		'عسلی'        => '#c08a3e',
		'راش'         => '#d4a373',
	);
}

add_action(
	'wp_footer',
	static function () {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		$colors = mw_swatch_colors();
		?>
<script>
(function () {
	var form = document.querySelector('form.variations_form');
	if (!form || !window.jQuery) { return; }
	var $ = window.jQuery;
	var COLORS = <?php echo wp_json_encode( $colors, JSON_UNESCAPED_UNICODE ); ?>;
	var priceBox = document.querySelector('.product-info .price-wrapper .price');
	var basePrice = priceBox ? priceBox.innerHTML : '';

	form.querySelectorAll('table.variations select').forEach(function (sel) {
		var row = sel.closest('tr');
		var label = row ? (row.querySelector('th label, .label label') || {}).textContent || '' : '';
		var isColor = /رنگ/.test(label);
		var list = document.createElement('div');
		list.className = 'mw-var' + (isColor ? ' mw-var--color' : '');
		list.setAttribute('role', 'radiogroup');
		if (label) { list.setAttribute('aria-label', label.trim()); }
		[].forEach.call(sel.options, function (o) {
			if (!o.value) { return; }
			var b = document.createElement('button');
			b.type = 'button';
			b.className = 'mw-var__opt';
			b.dataset.value = o.value;
			b.setAttribute('role', 'radio');
			if (isColor) {
				var dot = document.createElement('span');
				dot.className = 'mw-var__dot';
				dot.style.background = COLORS[o.textContent.trim()] || '#cfc8bf';
				b.appendChild(dot);
				b.setAttribute('aria-label', o.textContent.trim());
				b.title = o.textContent.trim();
			} else {
				b.textContent = o.textContent.trim();
			}
			b.addEventListener('click', function () {
				$(sel).val(sel.value === o.value ? '' : o.value).trigger('change');
			});
			list.appendChild(b);
		});
		sel.classList.add('mw-var__select');
		sel.parentNode.insertBefore(list, sel);
		if (isColor) {
			var name = document.createElement('span');
			name.className = 'mw-var__name';
			list.parentNode.insertBefore(name, list);
		}
	});

	function sync() {
		form.querySelectorAll('table.variations select').forEach(function (sel) {
			var list = sel.parentNode.querySelector('.mw-var');
			if (!list) { return; }
			var avail = [].map.call(sel.options, function (o) { return o.value; });
			list.querySelectorAll('.mw-var__opt').forEach(function (b) {
				var on = b.dataset.value === sel.value;
				b.classList.toggle('is-on', on);
				b.setAttribute('aria-checked', on ? 'true' : 'false');
				b.disabled = avail.indexOf(b.dataset.value) < 0;
			});
			var name = sel.parentNode.querySelector('.mw-var__name');
			if (name) { var o = sel.options[sel.selectedIndex]; name.textContent = o && o.value ? o.textContent.trim() : ''; }
		});
	}
	$(form).on('woocommerce_update_variation_values change', 'select', sync);
	$(form).on('woocommerce_update_variation_values', sync);
	var skuBox = document.querySelector('.mw-acc-sku b');
	var baseSku = skuBox ? skuBox.textContent : '';
	$(form).on('found_variation', function (e, v) {
		if (priceBox && v && v.price_html) { priceBox.innerHTML = $(v.price_html).html() || v.price_html; }
		if (skuBox && v && v.sku) { skuBox.textContent = v.sku; }
		sync();
	});
	$(form).on('reset_data', function () { if (priceBox) { priceBox.innerHTML = basePrice; } if (skuBox) { skuBox.textContent = baseSku; } sync(); });
	setTimeout(sync, 50);
})();
</script>
		<?php
	},
	32
);
