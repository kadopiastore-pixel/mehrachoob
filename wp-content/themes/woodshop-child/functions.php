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

/*
 * Phone header: the bell (Flatsome "html-4" element, nav_position_text_top) sits beside the menu
 * button instead of with account and cart (owner 1405/09/09).
 */
add_filter(
	'theme_mod_header_mobile_elements_right',
	static function ( $items ) {
		return is_array( $items ) ? array_values( array_diff( $items, array( 'html-4' ) ) ) : $items;
	}
);
add_filter(
	'theme_mod_header_mobile_elements_left',
	static function ( $items ) {
		$items = is_array( $items ) ? $items : array();
		return in_array( 'html-4', $items, true ) ? $items : array_merge( $items, array( 'html-4' ) );
	}
);

/*
 * Cart and checkout, step by step (owner 1405/09/10): one numbered stepper
 * (سبد خرید › اطلاعات و ارسال › پرداخت و تأیید), the checkout form in two short
 * numbered groups, and the extra steps gone: no country field while we only
 * sell in Iran, the cart updates itself, order notes and coupon fold away.
 * Styles: assets/css/round5.css («Checkout steps»).
 */

/**
 * The stepper. 1 = cart, 2 = checkout, 3 = order received.
 *
 * @param int $current Current step.
 */
function mw_checkout_steps( int $current ): void {
	$steps = array(
		1 => array( __( 'سبد خرید', 'woodshop-child' ), wc_get_cart_url() ),
		2 => array( __( 'اطلاعات و ارسال', 'woodshop-child' ), wc_get_checkout_url() ),
		3 => array( __( 'پرداخت و تأیید', 'woodshop-child' ), '' ),
	);
	$out = '';
	foreach ( $steps as $n => $s ) {
		$state = $n < $current ? 'is-done' : ( $n === $current ? 'is-on' : '' );
		$inner = '<span class="mw-steps__n">' . esc_html( mw_fa_digits( (string) $n ) ) . '</span><span class="mw-steps__t">' . esc_html( $s[0] ) . '</span>';
		$out  .= '<li class="' . esc_attr( $state ) . '"' . ( $n === $current ? ' aria-current="step"' : '' ) . '>' . ( $n < $current && $s[1] ? '<a href="' . esc_url( $s[1] ) . '">' . $inner . '</a>' : $inner ) . '</li>';
	}
	echo '<ol class="mw-steps" aria-label="' . esc_attr__( 'مراحل خرید', 'woodshop-child' ) . '">' . $out . '</ol>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
}
add_action( 'woocommerce_before_cart', static fn() => mw_checkout_steps( 1 ), 1 );
add_action( 'woocommerce_before_checkout_form', static fn() => mw_checkout_steps( 2 ), 0 );
add_action( 'woocommerce_before_thankyou', static fn() => mw_checkout_steps( 3 ), 1 );

// No country choice while the store only ships inside Iran.
foreach ( array( 'woocommerce_billing_fields', 'woocommerce_shipping_fields' ) as $mw_hook ) {
	add_filter(
		$mw_hook,
		static function ( $fields ) {
			if ( ! function_exists( 'WC' ) || count( (array) WC()->countries->get_allowed_countries() ) !== 1 ) {
				return $fields;
			}
			foreach ( array( 'billing_country', 'shipping_country' ) as $key ) {
				if ( isset( $fields[ $key ] ) ) {
					$fields[ $key ]['class'][] = 'mw-hidden-field';
				}
			}
			return $fields;
		},
		40
	);
}

add_action(
	'wp_footer',
	static function () {
		if ( ! function_exists( 'is_cart' ) || ( ! is_cart() && ! is_checkout() ) ) {
			return;
		}
		?>
<script>
(function () {
	// Cart: quantities save themselves; no «بروزرسانی سبد خرید» step.
	var t;
	document.addEventListener('change', function (e) {
		if (!e.target.matches('.woocommerce-cart-form input.qty')) { return; }
		clearTimeout(t);
		t = setTimeout(function () {
			var b = document.querySelector('.woocommerce-cart-form [name="update_cart"]');
			if (b) { b.disabled = false; b.click(); }
		}, 600);
	});
	// Checkout: two numbered groups. Added here, after WooCommerce has put
	// the fields in their order, and again whenever it re-orders them.
	var HEADS = { billing_first_name_field: <?php echo wp_json_encode( __( 'گیرنده', 'woodshop-child' ) ); ?>, billing_state_field: <?php echo wp_json_encode( __( 'نشانی ارسال', 'woodshop-child' ) ); ?> };
	function heads() {
		Object.keys(HEADS).forEach(function (id) {
			var f = document.getElementById(id);
			if (!f) { return; }
			var h = document.querySelector('.mw-co-head[data-for="' + id + '"]') || document.createElement('h3');
			h.className = 'mw-co-head'; h.dataset.for = id; h.textContent = HEADS[id];
			if (f.previousElementSibling !== h) { f.parentNode.insertBefore(h, f); }
		});
	}
	heads();
	if (window.jQuery) { window.jQuery(document.body).on('country_to_state_changed updated_checkout', function () { setTimeout(heads, 0); }); }
	// Cart: the coupon field behind one link.
	var cf = document.querySelector('form.ux-cart-coupon');
	if (cf && !document.querySelector('.mw-coupon-toggle')) {
		var ct = document.createElement('button');
		ct.type = 'button'; ct.className = 'mw-notes-toggle mw-coupon-toggle';
		ct.textContent = <?php echo wp_json_encode( __( 'کد تخفیف دارید؟', 'woodshop-child' ) ); ?>;
		cf.hidden = true; cf.parentNode.insertBefore(ct, cf);
		ct.addEventListener('click', function () { cf.hidden = false; ct.hidden = true; var i = cf.querySelector('input'); if (i) { i.focus(); } });
	}
	// Checkout: order notes behind one link.
	var notes = document.querySelector('.woocommerce-additional-fields__field-wrapper');
	if (notes && !document.querySelector('.mw-notes-toggle')) {
		var a = document.createElement('button');
		a.type = 'button';
		a.className = 'mw-notes-toggle';
		a.textContent = <?php echo wp_json_encode( __( '+ افزودن توضیح برای سفارش', 'woodshop-child' ) ); ?>;
		notes.hidden = !(notes.querySelector('textarea') || {}).value;
		notes.parentNode.insertBefore(a, notes);
		a.hidden = !notes.hidden;
		a.addEventListener('click', function () { notes.hidden = false; a.hidden = true; var ta = notes.querySelector('textarea'); if (ta) { ta.focus(); } });
	}
	// Checkout: the coupon as one quiet line in the order summary (owner
	// 1405/09/12). WooCommerce's own coupon form stays hidden and does the work.
	var real = document.querySelector('form.checkout_coupon');
	var T = <?php echo wp_json_encode( array( 'label' => __( 'کد تخفیف دارید؟', 'woodshop-child' ), 'ph' => __( 'کد تخفیف', 'woodshop-child' ), 'apply' => __( 'اعمال', 'woodshop-child' ), 'empty' => __( 'کد تخفیف را بنویسید.', 'woodshop-child' ) ), JSON_UNESCAPED_UNICODE ); ?>;
	function couponBox() {
		var review = document.getElementById('order_review');
		if (!real || !review || review.querySelector('.mw-co-coupon')) { return; }
		var box = document.createElement('div');
		box.className = 'mw-co-coupon';
		box.innerHTML = '<button type="button" class="mw-co-coupon__toggle" aria-expanded="false"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/></svg><span></span></button><div class="mw-co-coupon__row"><input type="text" autocomplete="off" spellcheck="false"><button type="button" class="button"></button></div><p class="mw-co-coupon__msg" role="status" hidden></p>';
		box.querySelector('.mw-co-coupon__toggle span').textContent = T.label;
		var input = box.querySelector('input'), go = box.querySelector('.mw-co-coupon__row .button'), msg = box.querySelector('.mw-co-coupon__msg');
		input.placeholder = T.ph; input.setAttribute('aria-label', T.ph); go.textContent = T.apply;
		var pay = review.querySelector('#payment');
		review.insertBefore(box, pay || null);
		box.querySelector('.mw-co-coupon__toggle').addEventListener('click', function () {
			var open = box.classList.toggle('is-open');
			this.setAttribute('aria-expanded', open ? 'true' : 'false');
			if (open) { input.focus(); }
		});
		function apply() {
			var code = input.value.trim();
			msg.hidden = false;
			if (!code) { msg.className = 'mw-co-coupon__msg is-error'; msg.textContent = T.empty; return; }
			msg.hidden = true;
			real.querySelector('[name="coupon_code"]').value = code;
			if (window.jQuery) { window.jQuery(real).trigger('submit'); } else { real.requestSubmit(); }
		}
		go.addEventListener('click', apply);
		input.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); apply(); } });
	}
	couponBox();
	if (window.jQuery) {
		window.jQuery(document.body).on('updated_checkout', couponBox);
		// Show WooCommerce's answer under the field instead of at the top of the page.
		window.jQuery(document.body).on('applied_coupon_in_checkout', function () {
			setTimeout(function () {
				var box = document.querySelector('.mw-co-coupon'), msg = box && box.querySelector('.mw-co-coupon__msg');
				if (!msg || !real) { return; }
				// Errors land inside WooCommerce's hidden form, success notices before it or at the top.
				var err = real.querySelector('.coupon-error-notice, .woocommerce-error');
				var ok = !err && document.querySelector('.woocommerce-notices-wrapper .woocommerce-message, form.checkout_coupon ~ .woocommerce-message, .woocommerce-form-coupon-toggle ~ .woocommerce-message, .woocommerce > .woocommerce-message');
				var note = err || ok;
				if (!note) { return; }
				msg.className = 'mw-co-coupon__msg ' + (err ? 'is-error' : 'is-ok');
				msg.textContent = note.textContent.replace(/\s+/g, ' ').trim();
				msg.hidden = false;
				if (ok) { note.remove(); box.querySelector('input').value = ''; }
			}, 50);
		});
	}
})();
</script>
		<?php
	},
	40
);

/*
 * Speed (owner 1405/09/10): flatsome-plus loads its PDF invoice libraries
 * (jsPDF + html2canvas, ~310 KB gzip) and the Jalali date picker on every
 * page. Only the cart and checkout use them («دریافت پیش فاکتور», extra
 * checkout fields), so they are dropped elsewhere.
 */
add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( is_admin() || ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) ) {
			return;
		}
		foreach ( array( 'jstopdf', 'htmltopdf', 'kamadatepicker' ) as $handle ) {
			wp_dequeue_script( $handle );
		}
		wp_dequeue_style( 'kamadatepickercss' );
	},
	1000
);

/*
 * Order totals on «سفارش دریافت شد» and «مشاهده‌ی سفارش» (owner 1405/09/16).
 * Flatsome Plus's order-details template prints the order total as «مجموع
 * کالاها» and leaves out coupons and fees (packaging, wallet). Its block is
 * hidden (round5.css) and WooCommerce's own totals take its place: subtotal,
 * discount, shipping, fees, payment method and total.
 */
add_action(
	'woocommerce_order_details_after_order_table',
	static function ( $order ) {
		if ( ! defined( 'PTEXT_DOMAIN' ) || ! $order instanceof WC_Order ) {
			return;
		}
		echo '<table class="shop_table mw-ty-totals"><tbody>';
		foreach ( $order->get_order_item_totals() as $key => $row ) {
			printf( '<tr class="mw-ty-totals__%1$s"><th>%2$s</th><td>%3$s</td></tr>', esc_attr( (string) $key ), wp_kses_post( (string) $row['label'] ), wp_kses_post( (string) $row['value'] ) );
		}
		if ( $order->get_customer_note() ) {
			printf( '<tr class="mw-ty-totals__note"><th>%1$s</th><td>%2$s</td></tr>', esc_html__( 'توضیح سفارش:', 'woodshop-child' ), wp_kses( nl2br( wc_wptexturize_order_note( $order->get_customer_note() ) ), array( 'br' => array() ) ) );
		}
		echo '</tbody></table>';
	},
	20
);
