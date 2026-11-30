<?php
/**
 * Customer order SMS (P1 subset of FR-3.11): order received, payment
 * approved, order shipped with tracking code.
 *
 * Flow: order hook → `ws_event` → one row in `ws_notification_log` (status
 * queued / skipped) → Action Scheduler job `ws_sms_send` at the allowed time
 * (quiet hours 22–08 Tehran) → panel adapter → status sent / failed, with
 * retry and backoff. Each event is sent at most once per order. The result is
 * also written as an order note.
 *
 * Settings: WooCommerce › پیکربندی › پیشرفته › پیامک (SmsSettings).
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Notifications;

use WC_Order;
use Woodshop\Core\Checkout\CheckoutRules;
use Woodshop\Core\Orders\TrackingRules;

final class OrderSms {

	public const TABLE     = 'ws_notification_log';
	public const HOOK_SEND = 'ws_sms_send';
	private const GROUP    = 'woodshop-core';

	private static ?SmsGatewayInterface $gateway = null;

	public static function register(): void {
		add_action( 'woocommerce_checkout_order_processed', array( self::class, 'on_checkout' ), 20, 1 );
		add_action( 'woocommerce_order_status_changed', array( self::class, 'on_status' ), 20, 3 );
		add_action( 'ws_event', array( self::class, 'on_event' ), 10, 2 );
		add_action( self::HOOK_SEND, array( self::class, 'send' ), 10, 1 );
	}

	public static function gateway(): SmsGatewayInterface {
		return self::$gateway ??= new MeliPayamak();
	}

	/**
	 * Test seam.
	 *
	 * @param SmsGatewayInterface|null $gateway Adapter.
	 */
	public static function use_gateway( ?SmsGatewayInterface $gateway ): void {
		self::$gateway = $gateway;
	}

	/* ---- Order hooks → events ---- */

	/**
	 * New order from the classic checkout.
	 *
	 * @param int $order_id Order id.
	 */
	public static function on_checkout( $order_id ): void {
		do_action( 'ws_event', 'order_received', array( 'order_id' => (int) $order_id ) );
	}

	/**
	 * Payment approved: on-hold/pending → processing (card transfer approved,
	 * or a gateway payment). Cash on delivery is not a payment yet.
	 *
	 * @param int    $order_id Order id.
	 * @param string $from     Old status.
	 * @param string $to       New status.
	 */
	public static function on_status( $order_id, $from, $to ): void {
		if ( 'processing' !== $to || ! in_array( $from, array( 'on-hold', 'pending' ), true ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( $order instanceof WC_Order && 'cod' !== $order->get_payment_method() ) {
			do_action( 'ws_event', 'retail_order_paid', array( 'order_id' => (int) $order_id ) );
		}
	}

	/**
	 * Event bus listener (FR-3.11).
	 *
	 * @param string               $event   Event key.
	 * @param array<string, mixed> $payload Payload with order_id.
	 */
	public static function on_event( $event, $payload ): void {
		$event = (string) $event;
		if ( ! isset( SmsRules::EVENTS[ $event ] ) || ! is_array( $payload ) ) {
			return;
		}
		$order = wc_get_order( (int) ( $payload['order_id'] ?? 0 ) );
		if ( $order instanceof WC_Order ) {
			self::queue( $event, $order );
		}
	}

	/* ---- Queue ---- */

	/**
	 * Log and schedule one event for an order.
	 *
	 * @param string   $event Event key.
	 * @param WC_Order $order Order.
	 */
	public static function queue( string $event, WC_Order $order ): int {
		$sent_key = '_ws_sms_' . $event;
		if ( '' !== (string) $order->get_meta( $sent_key ) ) {
			return 0; // Once per order and event.
		}

		$mobile  = CheckoutRules::normalize_mobile( (string) $order->get_billing_phone() ) ?? '';
		$body_id = (int) get_option( 'ws_sms_body_' . $event, 0 );
		$args    = SmsRules::args( $event, self::payload( $order ) );

		$reason = '';
		if ( 'yes' !== get_option( 'ws_sms_enabled', 'no' ) ) {
			$reason = 'disabled';
		} elseif ( ! self::gateway()->ready() ) {
			$reason = 'no_api_key';
		} elseif ( $body_id <= 0 ) {
			$reason = 'no_template';
		} elseif ( '' === $mobile ) {
			$reason = 'no_mobile';
		}

		$id = self::log_insert(
			$event,
			'' === $mobile ? '-' : $mobile,
			array(
				'order_id' => $order->get_id(),
				'body_id'  => $body_id,
				'args'     => $args,
				'tries'    => 0,
			),
			'' === $reason ? 'queued' : 'skipped',
			$reason
		);

		$order->update_meta_data( $sent_key, (string) $id );
		if ( '' !== $reason ) {
			/* translators: 1: event label, 2: reason code */
			$order->add_order_note( sprintf( __( 'پیامک «%1$s» فرستاده نشد (%2$s).', 'woodshop-core' ), SmsRules::EVENTS[ $event ], $reason ) );
			$order->save();
			return $id;
		}
		$order->save();

		$at = SmsRules::send_at( time() );
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( $at, self::HOOK_SEND, array( $id ), self::GROUP );
		} else {
			self::send( $id );
		}
		return $id;
	}

	/**
	 * Template values for an order.
	 *
	 * @param WC_Order $order Order.
	 * @return array<string, string>
	 */
	public static function payload( WC_Order $order ): array {
		$carrier = TrackingRules::carrier( (string) $order->get_meta( '_ws_tracking_carrier' ) );
		return array(
			'name'     => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			'order_no' => (string) $order->get_order_number(),
			'amount'   => number_format( (int) round( (float) $order->get_total() ) ) . ' تومان',
			'carrier'  => TrackingRules::CARRIERS[ $carrier ],
			'tracking' => (string) $order->get_meta( '_ws_tracking_code' ),
		);
	}

	/* ---- Sending (Action Scheduler job) ---- */

	/**
	 * Send one queued message.
	 *
	 * @param int $log_id Row in ws_notification_log.
	 */
	public static function send( $log_id ): void {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own log table, prefixed name.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $log_id ), ARRAY_A );
		if ( ! is_array( $row ) || ! in_array( $row['status'], array( 'queued', 'retry' ), true ) ) {
			return;
		}
		$payload = json_decode( (string) $row['payload'], true );
		$payload = is_array( $payload ) ? $payload : array();
		$tries   = (int) ( $payload['tries'] ?? 0 ) + 1;

		$result = self::gateway()->send_pattern( (string) $row['recipient'], (int) ( $payload['body_id'] ?? 0 ), (array) ( $payload['args'] ?? array() ) );

		$payload['tries'] = $tries;
		$delay            = $result->ok || ! $result->retryable ? null : SmsRules::retry_delay( $tries );
		$status           = $result->ok ? 'sent' : ( null !== $delay ? 'retry' : 'failed' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own log table.
		$wpdb->update(
			$table,
			array(
				'status'       => $status,
				'provider_ref' => '' === $result->ref ? null : substr( $result->ref, 0, 64 ),
				'error'        => '' === $result->error ? null : substr( $result->error, 0, 255 ),
				'payload'      => wp_json_encode( $payload ),
				'sent_at'      => $result->ok ? current_time( 'mysql', true ) : null,
			),
			array( 'id' => (int) $log_id )
		);

		if ( null !== $delay && function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + $delay, self::HOOK_SEND, array( (int) $log_id ), self::GROUP );
		}

		$logger = wc_get_logger();
		$masked = CheckoutRules::mask_mobile( (string) $row['recipient'] );
		$logger->info( sprintf( 'sms %s #%d to %s: %s %s', $row['event'], (int) $log_id, $masked, $status, $result->error ), array( 'source' => 'woodshop-core' ) );

		if ( 'retry' === $status ) {
			return;
		}
		$order = wc_get_order( (int) ( $payload['order_id'] ?? 0 ) );
		if ( $order instanceof WC_Order ) {
			$label = SmsRules::EVENTS[ (string) $row['event'] ] ?? (string) $row['event'];
			$order->add_order_note(
				$result->ok
					/* translators: %s: event label */
					? sprintf( __( 'پیامک «%s» برای مشتری فرستاده شد.', 'woodshop-core' ), $label )
					/* translators: 1: event label, 2: error */
					: sprintf( __( 'ارسال پیامک «%1$s» ناموفق بود: %2$s', 'woodshop-core' ), $label, $result->error )
			);
		}
	}

	/**
	 * Insert a log row.
	 *
	 * @param string               $event     Event key.
	 * @param string               $recipient Mobile or '-'.
	 * @param array<string, mixed> $payload   Payload.
	 * @param string               $status    queued|skipped.
	 * @param string               $error     Skip reason.
	 */
	private static function log_insert( string $event, string $recipient, array $payload, string $status, string $error ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own log table.
		$wpdb->insert(
			$wpdb->prefix . self::TABLE,
			array(
				'event'      => $event,
				'recipient'  => $recipient,
				'channel'    => 'sms',
				'payload'    => wp_json_encode( $payload ),
				'status'     => $status,
				'error'      => '' === $error ? null : $error,
				'created_at' => current_time( 'mysql', true ),
			)
		);
		return (int) $wpdb->insert_id;
	}
}
