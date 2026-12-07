<?php
/**
 * Branded customer invoice (owner 1405/09/12). Replaces the Flatsome Plus
 * invoice page: its links (`?flatsomeplus_factory=<id>` on the thank-you and
 * account pages) and our own `?ws_invoice=<id>&key=<order key>` open this
 * print-ready page in the Mehrachoob brand instead. «پیش‌فاکتور» until the
 * order is paid, «فاکتور فروش» after. Print or «Save as PDF» from the browser.
 *
 * Seller details come from WooCommerce › Settings › General (store address)
 * plus the «فاکتور» fields added there; empty ones are left out.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Orders;

use WC_Order;
use WC_Order_Item_Product;
use Woodshop\Core\Support\Digits;

final class Invoice {

	/** Seller fields in WooCommerce › Settings › General: option => label. */
	public const SELLER_FIELDS = array(
		'ws_invoice_legal_name'    => 'نام حقوقی فروشنده',
		'ws_invoice_national_id'   => 'شناسه‌ی ملی / کد ملی',
		'ws_invoice_economic_code' => 'کد اقتصادی',
		'ws_invoice_phone'         => 'تلفن',
		'ws_invoice_footer'        => 'متن پایین فاکتور',
	);

	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'maybe_render' ), 0 );
		add_filter( 'woocommerce_general_settings', array( self::class, 'settings' ) );
	}

	/**
	 * Invoice URL for an order (thank-you key included, so guests can open it).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function url( WC_Order $order ): string {
		return add_query_arg(
			array(
				'ws_invoice' => $order->get_id(),
				'key'        => $order->get_order_key(),
			),
			home_url( '/' )
		);
	}

	/**
	 * Seller fields under the store address.
	 *
	 * @param array<int, array<string, mixed>> $settings General settings.
	 * @return array<int, array<string, mixed>>
	 */
	public static function settings( $settings ): array {
		$add = array(
			array(
				'title' => __( 'اطلاعات فروشنده روی فاکتور', 'woodshop-core' ),
				'type'  => 'title',
				'desc'  => __( 'روی فاکتور و پیش‌فاکتور مشتری می‌آید؛ خانه‌ی خالی نمایش داده نمی‌شود. نشانی از «نشانی فروشگاه» بالای همین صفحه خوانده می‌شود.', 'woodshop-core' ),
				'id'    => 'ws_invoice_seller',
			),
		);
		foreach ( self::SELLER_FIELDS as $id => $label ) {
			$add[] = array(
				'title' => $label,
				'id'    => $id,
				'type'  => 'ws_invoice_footer' === $id ? 'textarea' : 'text',
				'css'   => 'min-width:320px',
			);
		}
		$add[] = array(
			'type' => 'sectionend',
			'id'   => 'ws_invoice_seller',
		);
		return array_merge( (array) $settings, $add );
	}

	public static function maybe_render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only page; access is checked below.
		$id = absint( wp_unslash( $_GET['ws_invoice'] ?? $_GET['flatsomeplus_factory'] ?? 0 ) );
		if ( ! $id ) {
			return;
		}
		$key = sanitize_text_field( wp_unslash( (string) ( $_GET['key'] ?? '' ) ) );
		// phpcs:enable
		$order = wc_get_order( $id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$ok = InvoiceRules::can_view(
			current_user_can( 'edit_shop_orders' ),
			get_current_user_id(),
			(int) $order->get_customer_id(),
			$key,
			(string) $order->get_order_key()
		);
		// Customer data: never in the page cache.
		nocache_headers();
		do_action( 'litespeed_control_set_nocache', 'ws invoice' );
		if ( ! $ok ) {
			wp_die( esc_html__( 'برای دیدن این فاکتور از لینک صفحه‌ی سفارش یا حساب کاربری‌تان وارد شوید.', 'woodshop-core' ), '', array( 'response' => 403 ) );
		}
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		echo Digits::persian_html( self::html( $order ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in html().
		exit;
	}

	/**
	 * Amount as «۱۲۰٬۰۰۰ تومان» (digits turned Persian later, on the page).
	 *
	 * @param int $toman Amount.
	 */
	private static function money( int $toman ): string {
		return esc_html( InvoiceRules::format( $toman ) ) . ' <small>' . esc_html__( 'تومان', 'woodshop-core' ) . '</small>';
	}

	/**
	 * Label => value rows as one line of spans; empty values are skipped.
	 *
	 * @param array<string, string> $rows Rows.
	 */
	private static function facts( array $rows ): string {
		$out = '';
		foreach ( $rows as $label => $value ) {
			if ( '' !== trim( $value ) ) {
				$out .= '<span><em>' . esc_html( $label ) . ':</em> ' . esc_html( $value ) . '</span>';
			}
		}
		return $out;
	}

	private static function address( WC_Order $order, string $type ): string {
		$get    = static fn( string $f ): string => (string) $order->{"get_{$type}_{$f}"}();
		$states = function_exists( 'WC' ) ? (array) WC()->countries->get_states( $get( 'country' ) ? $get( 'country' ) : 'IR' ) : array();
		$state  = $states[ $get( 'state' ) ] ?? $get( 'state' );
		$parts  = array_filter( array( $state, $get( 'city' ), $get( 'address_1' ), $get( 'address_2' ) ) );
		return implode( '، ', array_map( 'trim', $parts ) );
	}

	private static function html( WC_Order $order ): string {
		$status = $order->get_status();
		$title  = InvoiceRules::title( $status );
		$logo   = (int) get_theme_mod( 'site_logo' );
		$logo   = $logo ? (string) wp_get_attachment_image_url( $logo, 'full' ) : '';
		$font   = get_stylesheet_directory_uri() . '/assets/fonts/Estedad-VF.woff2';
		$back   = $order->get_customer_id() && get_current_user_id() === (int) $order->get_customer_id() ? $order->get_view_order_url() : $order->get_checkout_order_received_url();

		// Seller.
		$store  = array_filter(
			array(
				(string) get_option( 'woocommerce_store_city' ),
				(string) get_option( 'woocommerce_store_address' ),
				(string) get_option( 'woocommerce_store_address_2' ),
			)
		);
		$seller = array(
			__( 'فروشنده', 'woodshop-core' )     => (string) get_bloginfo( 'name' ),
			__( 'نام حقوقی', 'woodshop-core' )   => (string) get_option( 'ws_invoice_legal_name' ),
			__( 'شناسه‌ی ملی', 'woodshop-core' ) => (string) get_option( 'ws_invoice_national_id' ),
			__( 'کد اقتصادی', 'woodshop-core' )  => (string) get_option( 'ws_invoice_economic_code' ),
			__( 'نشانی', 'woodshop-core' )       => implode( '، ', $store ),
			__( 'کد پستی', 'woodshop-core' )     => (string) get_option( 'woocommerce_store_postcode' ),
			__( 'تلفن', 'woodshop-core' )        => (string) get_option( 'ws_invoice_phone' ),
			__( 'وب‌سایت', 'woodshop-core' )     => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
		);

		// Buyer.
		$buyer = array(
			__( 'خریدار', 'woodshop-core' )  => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			__( 'تلفن', 'woodshop-core' )    => (string) $order->get_billing_phone(),
			__( 'ایمیل', 'woodshop-core' )   => (string) $order->get_billing_email(),
			__( 'نشانی', 'woodshop-core' )   => self::address( $order, 'billing' ),
			__( 'کد پستی', 'woodshop-core' ) => (string) $order->get_billing_postcode(),
		);
		$ship  = $order->has_shipping_address() ? self::address( $order, 'shipping' ) : '';
		if ( '' !== $ship && self::address( $order, 'billing' ) !== $ship ) {
			$buyer[ __( 'نشانی ارسال', 'woodshop-core' ) ] = $ship . ( $order->get_shipping_postcode() ? ' — ' . $order->get_shipping_postcode() : '' );
		}

		// Items.
		$rows = '';
		$n    = 0;
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			++$n;
			$product  = $item->get_product();
			$qty      = max( 1, (int) $item->get_quantity() );
			$subtotal = InvoiceRules::toman( $item->get_subtotal() );
			$total    = InvoiceRules::toman( $item->get_total() );
			$unit     = InvoiceRules::toman( $order->get_item_subtotal( $item, false, true ) );
			$thumb    = $product && $product->get_image_id() ? (string) wp_get_attachment_image_url( (int) $product->get_image_id(), 'thumbnail' ) : '';
			$meta     = wp_strip_all_tags(
				(string) wc_display_item_meta(
					$item,
					array(
						'echo'      => false,
						'before'    => '',
						'after'     => '',
						'separator' => '، ',
					)
				)
			);
			$rows    .= sprintf(
				'<tr><td class="n">%1$s</td><td class="p">%2$s<div><b>%3$s</b>%4$s</div></td><td class="ws-latin sku">%5$s</td><td class="c">%6$s</td><td>%7$s</td><td>%8$s</td><td><b>%9$s</b></td></tr>',
				esc_html( (string) $n ),
				$thumb ? '<img src="' . esc_url( $thumb ) . '" alt="">' : '',
				esc_html( $item->get_name() ),
				'' !== $meta ? '<small>' . esc_html( $meta ) . '</small>' : '',
				esc_html( $product ? (string) $product->get_sku() : '' ),
				esc_html( (string) $qty ),
				self::money( $unit ),
				$subtotal > $total ? self::money( $subtotal - $total ) : '—',
				self::money( $total )
			);
		}

		// Totals.
		$totals   = array();
		$totals[] = array( __( 'جمع کالاها', 'woodshop-core' ), self::money( InvoiceRules::toman( $order->get_subtotal() ) ) );
		$discount = InvoiceRules::toman( $order->get_total_discount() );
		if ( $discount > 0 ) {
			$codes    = $order->get_coupon_codes();
			$totals[] = array( __( 'تخفیف', 'woodshop-core' ) . ( $codes ? ' <span class="ws-latin">(' . esc_html( strtoupper( implode( '، ', $codes ) ) ) . ')</span>' : '' ), '− ' . self::money( $discount ) );
		}
		foreach ( $order->get_fees() as $fee ) {
			$totals[] = array( esc_html( $fee->get_name() ), self::money( InvoiceRules::toman( $fee->get_total() ) ) );
		}
		if ( $order->get_shipping_method() || InvoiceRules::toman( $order->get_shipping_total() ) > 0 ) {
			$ship_total = InvoiceRules::toman( $order->get_shipping_total() );
			$totals[]   = array( esc_html__( 'ارسال', 'woodshop-core' ) . ' <small>(' . esc_html( $order->get_shipping_method() ) . ')</small>', $ship_total > 0 ? self::money( $ship_total ) : esc_html__( 'رایگان یا پس‌کرایه', 'woodshop-core' ) );
		}
		$tax = InvoiceRules::toman( $order->get_total_tax() );
		if ( $tax > 0 ) {
			$totals[] = array( esc_html__( 'مالیات بر ارزش افزوده', 'woodshop-core' ), self::money( $tax ) );
		}
		$total_rows = '';
		foreach ( $totals as $t ) {
			$total_rows .= '<tr><td>' . $t[0] . '</td><td>' . $t[1] . '</td></tr>';
		}
		$total_rows .= '<tr class="last"><td>' . esc_html__( 'مبلغ نهایی', 'woodshop-core' ) . '</td><td>' . self::money( InvoiceRules::toman( $order->get_total() ) ) . '</td></tr>';

		$meta_rows = self::facts(
			array(
				__( 'شماره', 'woodshop-core' )      => (string) $order->get_order_number(),
				__( 'تاریخ', 'woodshop-core' )      => $order->get_date_created() ? wp_strip_all_tags( wc_format_datetime( $order->get_date_created(), 'j F Y' ) ) : '',
				__( 'وضعیت', 'woodshop-core' )      => wc_get_order_status_name( $status ),
				__( 'روش پرداخت', 'woodshop-core' ) => (string) $order->get_payment_method_title(),
			)
		);
		$note      = trim( (string) $order->get_customer_note() );
		$footer    = trim( (string) get_option( 'ws_invoice_footer' ) );

		ob_start();
		?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $title . ' ' . $order->get_order_number() . ' — ' . get_bloginfo( 'name' ) ); ?></title>
<style>
@font-face{font-family:Estedad;src:url("<?php echo esc_url( $font ); ?>") format("woff2");font-weight:100 900;font-display:swap}
@page{size:A4;margin:10mm}
*{box-sizing:border-box}
body{margin:0;background:#eeeae4;font-family:Estedad,Tahoma,sans-serif;color:#1E0D05;font-size:13px;line-height:1.7}
.bar{display:flex;justify-content:center;gap:10px;padding:16px}
.bar a,.bar button{display:inline-flex;align-items:center;min-height:44px;padding:0 22px;border:0;border-radius:8px;font:600 14px Estedad,Tahoma,sans-serif;cursor:pointer;text-decoration:none}
.bar button{background:#C2541E;color:#fff} .bar button:hover{background:#A8471A}
.bar a{background:#fff;color:#1E0D05;box-shadow:inset 0 0 0 1px #E4DCCF}
.doc{width:210mm;max-width:100%;margin:0 auto 32px;padding:12mm 13mm;background:#fff;box-shadow:0 6px 28px rgba(30,13,5,.08)}
.top{display:flex;justify-content:space-between;align-items:flex-start;gap:24px}
.top img{width:46mm;height:auto}
.meta{text-align:left} .meta h1{margin:0 0 4px;font-size:26px;font-weight:800;color:#61351C}
.meta span{display:block} em{font-style:normal;color:#73766E}
.rule{display:flex;justify-content:center;gap:9px;margin:10px 0 12px}
.rule i{width:8px;height:8px;background:#61351C;transform:rotate(45deg)} .rule i:nth-child(2){background:#B0491F}
.box{background:#F4EFE5;border:1px solid #E4DCCF;border-radius:6px;padding:8px 12px;margin-bottom:8px}
.box h2{margin:0 0 2px;font-size:13px;color:#61351C}
.box p{margin:0;display:flex;flex-wrap:wrap;gap:2px 22px}
table{border-collapse:collapse;width:100%}
.items{margin-top:4px}
.items th{background:#61351C;color:#fff;font-weight:700;font-size:12px;padding:7px 6px;text-align:right;border:1px solid #61351C}
.items td{border:1px solid #E4DCCF;padding:6px;vertical-align:middle}
.items tr:nth-child(even) td{background:#FAF7F2}
.items td.n,.items td.c{text-align:center;color:#73766E;width:34px}
.items td.p{display:flex;align-items:center;gap:8px} .items td.p img{width:40px;height:40px;object-fit:cover;border-radius:4px}
.items td.p small{display:block;color:#73766E}
.items td.sku{direction:ltr;text-align:right;color:#73766E;font-size:11px}
small{font-size:.85em;color:#73766E}
.bottom{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:12px;align-items:start}
.tot td{border:1px solid #E4DCCF;padding:6px 10px} .tot td:last-child{text-align:left;white-space:nowrap}
.tot tr.last td{background:#61351C;color:#fff;font-weight:700;border-color:#61351C} .tot tr.last small{color:#F4EFE5}
.note h3{margin:0 0 4px;font-size:13px;color:#61351C} .note p{margin:0 0 8px}
.foot{margin-top:18px;padding-top:8px;border-top:1px solid #E4DCCF;text-align:center;font-size:11.5px;color:#73766E}
@media (max-width:760px){.doc{padding:16px}.top{flex-direction:column-reverse}.meta{text-align:right}.bottom{grid-template-columns:1fr}.items th:nth-child(3),.items td.sku{display:none}}
@media print{body{background:#fff}.bar{display:none}.doc{box-shadow:none;margin:0;padding:0;width:auto}}
</style>
</head>
<body>
<div class="bar"><button type="button" onclick="window.print()"><?php esc_html_e( 'چاپ یا ذخیره‌ی PDF', 'woodshop-core' ); ?></button><a href="<?php echo esc_url( $back ); ?>"><?php esc_html_e( 'بازگشت به سفارش', 'woodshop-core' ); ?></a></div>
<main class="doc">
	<div class="top">
		<?php
		if ( $logo ) :
			?>
			<img src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>"><?php endif; ?>
		<div class="meta"><h1><?php echo esc_html( $title ); ?></h1><?php echo $meta_rows; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in facts(). ?></div>
	</div>
	<div class="rule" aria-hidden="true"><i></i><i></i><i></i></div>
	<section class="box"><h2><?php esc_html_e( 'فروشنده', 'woodshop-core' ); ?></h2><p><?php echo self::facts( $seller ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in facts(). ?></p></section>
	<section class="box"><h2><?php esc_html_e( 'خریدار', 'woodshop-core' ); ?></h2><p><?php echo self::facts( $buyer ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in facts(). ?></p></section>
	<table class="items">
		<thead><tr><th>#</th><th><?php esc_html_e( 'کالا', 'woodshop-core' ); ?></th><th><?php esc_html_e( 'کد کالا', 'woodshop-core' ); ?></th><th><?php esc_html_e( 'تعداد', 'woodshop-core' ); ?></th><th><?php esc_html_e( 'قیمت واحد', 'woodshop-core' ); ?></th><th><?php esc_html_e( 'تخفیف', 'woodshop-core' ); ?></th><th><?php esc_html_e( 'مبلغ', 'woodshop-core' ); ?></th></tr></thead>
		<tbody><?php echo $rows; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when built. ?></tbody>
	</table>
	<div class="bottom">
		<div class="note">
			<?php if ( '' !== $note ) : ?>
				<h3><?php esc_html_e( 'یادداشت سفارش', 'woodshop-core' ); ?></h3><p><?php echo esc_html( $note ); ?></p>
			<?php endif; ?>
			<h3><?php esc_html_e( 'پیگیری سفارش', 'woodshop-core' ); ?></h3><p class="ws-latin"><?php echo esc_html( (string) wp_parse_url( home_url( '/track/' ), PHP_URL_HOST ) . '/track' ); ?></p>
		</div>
		<table class="tot"><?php echo $total_rows; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when built. ?></table>
	</div>
	<div class="foot"><?php echo '' !== $footer ? nl2br( esc_html( $footer ) ) : esc_html__( 'از خرید شما سپاسگزاریم.', 'woodshop-core' ); ?></div>
</main>
</body>
</html>
		<?php
		return (string) ob_get_clean();
	}
}
