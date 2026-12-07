<?php
/**
 * Module registry (PRD §2.3). Modules are added milestone by milestone.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core;

final class Plugin {

	private static ?Plugin $instance = null;

	private bool $booted = false;

	/**
	 * Feature flags (PRD §7). All off by default; turned on per phase.
	 */
	public const FLAGS = array(
		'ws_b2b_enabled'    => false, // P6.
		'ws_intake_enabled' => false, // P2.
		'ws_agents_enabled' => false, // P2+.
		'ws_store_open'     => false, // Pre-launch demo (owner 1405/09/09): no orders until on.
	);

	public static function instance(): Plugin {
		return self::$instance ??= new self();
	}

	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		load_plugin_textdomain( 'woodshop-core', false, dirname( plugin_basename( WS_CORE_FILE ) ) . '/languages' );

		// Schema/roles stay current after a code update, without re-activation.
		add_action( 'admin_init', array( Install\Installer::class, 'maybe_upgrade' ) );

		// M3: card-to-card payment with receipt upload (P1 payment, N23).
		Payments\CardTransfer::register();

		// Persian digits in all front-end text (owner 1405/09/10).
		Support\PersianDigits::register();

		// Users list, login throttling, security headers.
		Security\Hardening::register();

		// FR-1.9: basic SEO head tags and homepage schema until Rank Math (P3).
		Seo\Head::register();

		// AC-1.9, FR-1.6: noindex for empty categories and filtered listings.
		Seo\Robots::register();

		// FR-1.11: Google Tag Manager container (async, non-blocking).
		Integrations\Gtm::register();

		// FR-1.6: height-range and in-stock listing filters (PLP filter bar).
		Catalog\ListingFilters::register();

		// Pre-order (onbackorder) wording and preparation time (owner 1405/09/10).
		Catalog\Preorder::register();

		// 250,000 toman packaging fee per mirror, as a cart fee (owner 1405/09/10).
		Checkout\PackagingFee::register();

		// FR-1.7: Iranian mobile/postcode fields; `shipped` status with tracking code.
		Checkout\Fields::register();
		Orders\ShippingTracking::register();
		// FR-1.8: guest order tracking page (/track/, [ws_order_track]).
		Orders\TrackPage::register();
		// Branded invoice / proforma for customers, replacing the Flatsome Plus page (owner 1405/09/12).
		Orders\Invoice::register();

		// AC-1.4, FR-3.11 (P1 subset): customer order SMS through the Melipayamak panel.
		Notifications\OrderSms::register();
		Notifications\SmsSettings::register();
		// Owner 1405/09/10: order messages to the owner's Telegram bot while SMS has no credit.
		Notifications\Telegram::register();

		// Wallet with 3% cashback on cash payments, and the lucky wheel for installment orders (owner 1405/09/16).
		Loyalty\Wallet::register();
		Loyalty\Wheel::register();

		// First-order-only discount codes (FIRSTWOOD10, owner 1405/09/11).
		add_filter( 'woocommerce_coupon_is_valid', array( self::class, 'first_order_coupon' ), 10, 2 );

		// eNamad domain check (1405/09/10): an empty /10452419.txt at the site root.
		add_action( 'parse_request', array( self::class, 'verification_files' ), 0 );

		// Pre-launch: the store is browsable, but nobody can place an order or pay.
		if ( ! self::flag( 'ws_store_open' ) ) {
			self::close_checkout();
		}

		// M2+: register feature modules here (Catalog, Pricing, Inventory, Intake, …),
		// each guarded by its feature flag where the PRD says so.
	}

	/**
	 * Close ordering until `ws_store_open` is on: no payment methods on the
	 * front end, a notice on cart and checkout, and both the classic checkout
	 * and the Store API (block checkout) refuse to create an order.
	 */
	private static function close_checkout(): void {
		$message = static fn(): string => __( 'فروشگاه در حال آماده‌سازی است و ثبت سفارش و پرداخت فعلاً بسته است.', 'woodshop-core' );

		add_filter(
			'woocommerce_available_payment_gateways',
			static fn( $gateways ) => is_admin() && ! wp_doing_ajax() ? $gateways : array(),
			999
		);
		$notice = static function () use ( $message ): void {
			if ( function_exists( 'wc_print_notice' ) ) {
				wc_print_notice( $message(), 'notice' );
			}
		};
		add_action( 'woocommerce_before_cart', $notice );
		add_action( 'woocommerce_before_checkout_form', $notice, 1 );
		add_filter( 'woocommerce_order_button_html', static fn(): string => '' );
		add_action(
			'woocommerce_after_checkout_validation',
			static function ( $data, \WP_Error $errors ) use ( $message ): void {
				$errors->add( 'ws_store_closed', $message() );
			},
			999,
			2
		);
		add_action(
			'woocommerce_store_api_checkout_update_order_from_request',
			static function () use ( $message ): void {
				throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'ws_store_closed', esc_html( $message() ), 403 );
			},
			1
		);
	}

	/**
	 * Refuse a first-order-only code (Checkout\CheckoutRules::FIRST_ORDER_COUPONS)
	 * when the customer, by account or billing email, already has an order.
	 *
	 * @param bool       $valid  Valid so far.
	 * @param \WC_Coupon $coupon Coupon.
	 * @throws \Exception When the customer has ordered before (WooCommerce shows the message).
	 */
	public static function first_order_coupon( $valid, $coupon ) {
		if ( ! $valid || ! $coupon instanceof \WC_Coupon || ! in_array( strtolower( $coupon->get_code() ), Checkout\CheckoutRules::FIRST_ORDER_COUPONS, true ) ) {
			return $valid;
		}
		$args  = array(
			'limit'  => 1,
			'return' => 'ids',
			'status' => array( 'wc-pending', 'wc-processing', 'wc-on-hold', 'wc-completed', 'wc-' . Orders\TrackingRules::STATUS ),
		);
		$count = 0;
		$user  = get_current_user_id();
		if ( $user ) {
			$count = count( wc_get_orders( $args + array( 'customer_id' => $user ) ) );
		}
		$email = function_exists( 'WC' ) && WC()->customer ? (string) WC()->customer->get_billing_email() : '';
		if ( ! $count && '' !== $email ) {
			$count = count( wc_get_orders( $args + array( 'billing_email' => $email ) ) );
		}
		if ( ! Checkout\CheckoutRules::coupon_allowed( $coupon->get_code(), $count ) ) {
			throw new \Exception( esc_html__( 'این کد تخفیف فقط برای اولین خرید است.', 'woodshop-core' ) );
		}
		return $valid;
	}

	/** Empty files that outside services ask to find at the site root. */
	public const VERIFICATION_FILES = array( '10452419.txt' );

	/**
	 * Answer /<name> for VERIFICATION_FILES with an empty 200 text/plain
	 * (no file can be written to the host from here; WordPress gets the
	 * request because the file does not exist on disk).
	 */
	public static function verification_files(): void {
		$path = trim( (string) wp_parse_url( wp_unslash( (string) ( $_SERVER['REQUEST_URI'] ?? '' ) ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared to a fixed list only.
		if ( ! in_array( $path, self::VERIFICATION_FILES, true ) ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Length: 0' );
		exit;
	}

	public static function flag( string $name ): bool {
		$default = self::FLAGS[ $name ] ?? false;
		return (bool) get_option( $name, $default );
	}
}
