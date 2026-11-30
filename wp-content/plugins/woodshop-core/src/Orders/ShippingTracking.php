<?php
/**
 * `shipped` order status with carrier and tracking code (FR-1.7, FR-1.8).
 *
 * Staff pick the carrier and type the tracking code in the order screen, then
 * set the status to «ارسال شد». The customer sees the code in «حساب کاربری ›
 * سفارش‌ها» and in emails, and `ws_event( 'order_shipped' )` is fired once the
 * order is shipped and (for post/Tipax) has a code; OrderSms sends the SMS.
 *
 * Order meta: `_ws_tracking_carrier`, `_ws_tracking_code`, `_ws_shipped_event`.
 * HPOS-safe: only WC_Order getters/setters.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Orders;

use WC_Order;
use WP_Post;

final class ShippingTracking {

	public const META_CARRIER = '_ws_tracking_carrier';
	public const META_CODE    = '_ws_tracking_code';
	private const META_FIRED  = '_ws_shipped_event';
	private const NONCE       = 'ws_tracking_nonce';

	public static function register(): void {
		add_action( 'init', array( self::class, 'register_status' ) );
		add_filter( 'wc_order_statuses', array( self::class, 'add_status' ) );
		add_filter( 'woocommerce_order_is_paid_statuses', array( self::class, 'paid_statuses' ) );
		add_filter( 'woocommerce_valid_order_statuses_for_order_again', array( self::class, 'paid_statuses' ) );
		add_filter( 'woocommerce_reports_order_statuses', array( self::class, 'paid_statuses' ) );

		add_action( 'add_meta_boxes', array( self::class, 'add_meta_box' ) );
		// Before WC_Meta_Box_Order_Data::save (40), so the status change already sees the code.
		add_action( 'woocommerce_process_shop_order_meta', array( self::class, 'save' ), 30 );
		// After the status was saved: fire the event if the order is now shipped.
		add_action( 'woocommerce_process_shop_order_meta', array( self::class, 'after_save' ), 60 );
		add_action( 'woocommerce_order_status_' . TrackingRules::STATUS, array( self::class, 'maybe_fire' ) );

		add_action( 'woocommerce_order_details_after_order_table', array( self::class, 'customer_details' ) );
		add_action( 'woocommerce_email_order_meta', array( self::class, 'email_details' ), 20, 3 );
		add_action( 'admin_head', array( self::class, 'admin_css' ) );
	}

	public static function register_status(): void {
		register_post_status(
			'wc-' . TrackingRules::STATUS,
			array(
				'label'                     => _x( 'ارسال شد', 'Order status', 'woodshop-core' ),
				'public'                    => false,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of orders */
				'label_count'               => _n_noop( 'ارسال شد <span class="count">(%s)</span>', 'ارسال شد <span class="count">(%s)</span>', 'woodshop-core' ),
			)
		);
	}

	/**
	 * Insert «ارسال شد» right after «در حال انجام».
	 *
	 * @param array<string, string> $statuses Status key => label.
	 * @return array<string, string>
	 */
	public static function add_status( array $statuses ): array {
		$out = array();
		foreach ( $statuses as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'wc-processing' === $key ) {
				$out[ 'wc-' . TrackingRules::STATUS ] = _x( 'ارسال شد', 'Order status', 'woodshop-core' );
			}
		}
		$out[ 'wc-' . TrackingRules::STATUS ] ??= _x( 'ارسال شد', 'Order status', 'woodshop-core' );
		return $out;
	}

	/**
	 * A shipped order is a paid order (reports, order again, downloads).
	 *
	 * @param array<int, string> $statuses Status slugs without prefix.
	 * @return array<int, string>
	 */
	public static function paid_statuses( $statuses ): array {
		$statuses   = (array) $statuses;
		$statuses[] = TrackingRules::STATUS;
		return array_values( array_unique( $statuses ) );
	}

	/* ---- Admin ---- */

	/**
	 * Order screen meta box.
	 */
	public static function add_meta_box(): void {
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'ws-tracking', __( 'ارسال و کد رهگیری', 'woodshop-core' ), array( self::class, 'render_meta_box' ), $screen, 'side', 'high' );
	}

	/**
	 * Meta box body.
	 *
	 * @param WP_Post|WC_Order $post_or_order Post (legacy) or order (HPOS).
	 */
	public static function render_meta_box( $post_or_order ): void {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$carrier = TrackingRules::carrier( (string) $order->get_meta( self::META_CARRIER ) );
		$code    = (string) $order->get_meta( self::META_CODE );

		wp_nonce_field( 'ws_tracking_save', self::NONCE );
		echo '<p><label for="ws_tracking_carrier">' . esc_html__( 'روش ارسال', 'woodshop-core' ) . '</label><br><select id="ws_tracking_carrier" name="ws_tracking_carrier" style="width:100%">';
		foreach ( TrackingRules::CARRIERS as $key => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $key ), selected( $carrier, $key, false ), esc_html( $label ) );
		}
		echo '</select></p>';
		printf(
			'<p><label for="ws_tracking_code">%s</label><br><input type="text" id="ws_tracking_code" name="ws_tracking_code" value="%s" dir="ltr" style="width:100%%" autocomplete="off"></p>',
			esc_html__( 'کد رهگیری', 'woodshop-core' ),
			esc_attr( $code )
		);
		echo '<p class="description">' . esc_html__( 'کد را وارد کنید و وضعیت سفارش را «ارسال شد» بگذارید؛ پیامک کد رهگیری برای مشتری فرستاده می‌شود. برای پست و تیپاکس کد الزامی است.', 'woodshop-core' ) . '</p>';
	}

	/**
	 * Save carrier and code from the order screen.
	 *
	 * @param int $order_id Order id.
	 */
	public static function save( $order_id ): void {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), 'ws_tracking_save' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$carrier = TrackingRules::carrier( isset( $_POST['ws_tracking_carrier'] ) ? sanitize_key( wp_unslash( $_POST['ws_tracking_carrier'] ) ) : '' );
		$code    = TrackingRules::clean_code( isset( $_POST['ws_tracking_code'] ) ? sanitize_text_field( wp_unslash( $_POST['ws_tracking_code'] ) ) : '' );

		$old_code = (string) $order->get_meta( self::META_CODE );
		$order->update_meta_data( self::META_CARRIER, $carrier );
		$order->update_meta_data( self::META_CODE, $code );
		if ( $old_code !== $code && '' !== $code ) {
			/* translators: 1: carrier, 2: tracking code */
			$order->add_order_note( sprintf( __( 'کد رهگیری ثبت شد: %1$s — %2$s', 'woodshop-core' ), TrackingRules::CARRIERS[ $carrier ], $code ) );
		}
		$order->save();
	}

	/**
	 * Order was saved from the admin screen.
	 *
	 * @param int $order_id Order id.
	 */
	public static function after_save( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( $order instanceof WC_Order && $order->has_status( TrackingRules::STATUS ) ) {
			self::maybe_fire( (int) $order_id );
		}
	}

	/**
	 * Fire `order_shipped` once, when the order is shipped and has what the
	 * carrier needs.
	 *
	 * @param int $order_id Order id.
	 */
	public static function maybe_fire( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || '' !== (string) $order->get_meta( self::META_FIRED ) ) {
			return;
		}
		$carrier = TrackingRules::carrier( (string) $order->get_meta( self::META_CARRIER ) );
		$code    = (string) $order->get_meta( self::META_CODE );
		if ( null !== TrackingRules::validate( $carrier, $code ) ) {
			$order->add_order_note( __( 'سفارش «ارسال شد» است ولی کد رهگیری ندارد؛ پیامک ارسال فرستاده نشد. کد را وارد و سفارش را ذخیره کنید.', 'woodshop-core' ) );
			return;
		}
		$order->update_meta_data( self::META_FIRED, (string) time() );
		$order->save();

		do_action(
			'ws_event',
			'order_shipped',
			array(
				'order_id' => $order->get_id(),
				'carrier'  => $carrier,
				'tracking' => $code,
			)
		);
	}

	/* ---- Customer side ---- */

	/**
	 * «حساب کاربری › سفارش» and the thank-you page.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function customer_details( $order ): void {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$line = self::line( $order );
		if ( '' !== $line ) {
			echo '<section class="ws-tracking" dir="rtl"><h2>' . esc_html__( 'ارسال سفارش', 'woodshop-core' ) . '</h2><p>' . esc_html( $line ) . '</p></section>';
		}
	}

	/**
	 * Emails.
	 *
	 * @param WC_Order $order         Order.
	 * @param bool     $sent_to_admin Admin copy.
	 * @param bool     $plain_text    Plain-text email.
	 */
	public static function email_details( $order, $sent_to_admin = false, $plain_text = false ): void {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$line = self::line( $order );
		if ( '' === $line ) {
			return;
		}
		if ( $plain_text ) {
			echo "\n" . esc_html( $line ) . "\n";
			return;
		}
		echo '<p dir="rtl"><strong>' . esc_html( $line ) . '</strong></p>';
	}

	private static function line( WC_Order $order ): string {
		$code = (string) $order->get_meta( self::META_CODE );
		if ( '' === $code ) {
			return '';
		}
		$carrier = TrackingRules::carrier( (string) $order->get_meta( self::META_CARRIER ) );
		/* translators: 1: carrier, 2: tracking code */
		return sprintf( __( 'ارسال با %1$s — کد رهگیری: %2$s', 'woodshop-core' ), TrackingRules::CARRIERS[ $carrier ], $code );
	}

	public static function admin_css(): void {
		echo '<style>.order-status.status-shipped{background:#d7e4dc;color:#354a3e}</style>';
	}
}
