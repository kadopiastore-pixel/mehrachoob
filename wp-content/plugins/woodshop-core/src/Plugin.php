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

		// FR-1.9: basic SEO head tags and homepage schema until Rank Math (P3).
		Seo\Head::register();

		// AC-1.9, FR-1.6: noindex for empty categories and filtered listings.
		Seo\Robots::register();

		// FR-1.6: height-range and in-stock listing filters (PLP filter bar).
		Catalog\ListingFilters::register();

		// FR-1.7: Iranian mobile/postcode fields; `shipped` status with tracking code.
		Checkout\Fields::register();
		Orders\ShippingTracking::register();

		// AC-1.4, FR-3.11 (P1 subset): customer order SMS through the Melipayamak panel.
		Notifications\OrderSms::register();
		Notifications\SmsSettings::register();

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

	public static function flag( string $name ): bool {
		$default = self::FLAGS[ $name ] ?? false;
		return (bool) get_option( $name, $default );
	}
}
