<?php
/**
 * Order messages to the owner's bot: Bale first (owner 1405/09/11, reachable
 * from Iranian hosts), Telegram as a fallback. Bale's bot API is the same
 * as Telegram's at https://tapi.bale.ai.
 *
 * Token in wp-config.php only (never in the DB or git):
 *   define( 'WS_BALE_BOT_TOKEN', '…' );        // from @botfather in Bale
 *   (or WS_TELEGRAM_BOT_TOKEN, with optional WS_TELEGRAM_API relay)
 * Chat id (not a secret): WS_BALE_CHAT_ID / WS_TELEGRAM_CHAT_ID, or the
 * option ws_bot_chat_id saved by «اتصال به بات» on the settings page after
 * the owner sends the bot a message.
 *
 * Sending runs in Action Scheduler (async), so checkout never waits on the bot.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Notifications;

use WC_Order;
use Woodshop\Core\Checkout\CheckoutRules;

final class Telegram {

	public const HOOK = 'ws_telegram_send';

	public static function register(): void {
		add_action( 'ws_event', array( self::class, 'on_event' ), 20, 2 );
		add_action(
			'ws_receipt_uploaded',
			static function ( $order ): void {
				if ( $order instanceof WC_Order ) {
					self::on_event( 'receipt_uploaded', array( 'order_id' => $order->get_id() ) );
				}
			}
		);
		add_action( self::HOOK, array( self::class, 'send_event' ), 10, 2 );
		add_action( 'admin_post_ws_telegram_test', array( self::class, 'test' ) );
		add_action( 'admin_post_ws_bot_connect', array( self::class, 'connect' ) );
	}

	public const OPTION_CHAT = 'ws_bot_chat_id';

	/** Bot token: Bale first, then Telegram. */
	private static function token(): string {
		return '' !== self::conf( 'WS_BALE_BOT_TOKEN' ) ? self::conf( 'WS_BALE_BOT_TOKEN' ) : self::conf( 'WS_TELEGRAM_BOT_TOKEN' );
	}

	public static function is_bale(): bool {
		return '' !== self::conf( 'WS_BALE_BOT_TOKEN' );
	}

	private static function base(): string {
		if ( self::is_bale() ) {
			return 'https://tapi.bale.ai';
		}
		return '' !== self::conf( 'WS_TELEGRAM_API' ) ? rtrim( self::conf( 'WS_TELEGRAM_API' ), '/' ) : 'https://api.telegram.org';
	}

	private static function chat_id(): string {
		foreach ( array( 'WS_BALE_CHAT_ID', 'WS_TELEGRAM_CHAT_ID' ) as $name ) {
			if ( '' !== self::conf( $name ) ) {
				return self::conf( $name );
			}
		}
		return trim( (string) get_option( self::OPTION_CHAT, '' ) );
	}

	/**
	 * «اتصال به بات»: read the bot's latest message (the owner sends it
	 * anything first) and save that chat id; then send a confirmation.
	 */
	public static function connect(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.
			wp_die( esc_html__( 'دسترسی ندارید.', 'woodshop-core' ), 403 );
		}
		check_admin_referer( 'ws_bot_connect' );
		$result = 'nochat';
		if ( '' !== self::token() ) {
			$response = wp_remote_get( self::base() . '/bot' . self::token() . '/getUpdates', array( 'timeout' => 20 ) );
			$body     = is_wp_error( $response ) ? null : json_decode( (string) wp_remote_retrieve_body( $response ), true );
			$chat     = '';
			foreach ( (array) ( $body['result'] ?? array() ) as $update ) {
				$msg  = $update['message'] ?? $update['channel_post'] ?? array();
				$chat = isset( $msg['chat']['id'] ) ? (string) $msg['chat']['id'] : $chat;
			}
			if ( is_wp_error( $response ) ) {
				update_option( self::OPTION_ERROR, current_time( 'mysql' ) . ' ' . substr( $response->get_error_message(), 0, 200 ), false );
				$result = 'fail';
			} elseif ( '' !== $chat ) {
				update_option( self::OPTION_CHAT, $chat, false );
				$result = self::send( __( '✅ بات مهرآچوب وصل شد. پیام سفارش‌ها از این به بعد اینجا می‌آید.', 'woodshop-core' ) ) ? 'ok' : 'fail';
			}
		}
		wp_safe_redirect( add_query_arg( 'ws_tg', $result, admin_url( 'admin.php?page=wc-settings&tab=advanced&section=ws_sms' ) ) );
		exit;
	}

	/** Last send error, for the settings page. */
	public const OPTION_ERROR = 'ws_telegram_last_error';

	/**
	 * Status line for the settings page (never shows the token).
	 */
	public static function status(): string {
		if ( '' === self::token() ) {
			return __( 'توکن بات تعریف نشده است. در wp-config.php ثابت WS_BALE_BOT_TOKEN را تعریف کنید.', 'woodshop-core' );
		}
		$name = self::is_bale() ? __( 'بله', 'woodshop-core' ) : __( 'تلگرام', 'woodshop-core' );
		if ( '' === self::chat_id() ) {
			/* translators: 1: messenger name, 2: messenger name */
			return sprintf( __( 'توکن بات %1$s پیدا شد. حالا در %2$s به بات خودتان یک پیام بدهید و بعد «اتصال به بات» را بزنید.', 'woodshop-core' ), $name, $name );
		}
		$err = (string) get_option( self::OPTION_ERROR, '' );
		/* translators: %s: messenger name */
		return sprintf( __( 'بات %s وصل است.', 'woodshop-core' ), $name ) . ( '' !== $err ? ' ' . __( 'آخرین خطا:', 'woodshop-core' ) . ' ' . $err : '' );
	}

	/** «پیام آزمایشی» button on the settings page. */
	public static function test(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.
			wp_die( esc_html__( 'دسترسی ندارید.', 'woodshop-core' ), 403 );
		}
		check_admin_referer( 'ws_telegram_test' );
		$ok = self::send( __( '✅ پیام آزمایشی از مهرآچوب. اتصال بات درست است.', 'woodshop-core' ) );
		if ( $ok ) {
			delete_option( self::OPTION_ERROR );
		}
		wp_safe_redirect( add_query_arg( 'ws_tg', $ok ? 'ok' : 'fail', admin_url( 'admin.php?page=wc-settings&tab=advanced&section=ws_sms' ) ) );
		exit;
	}

	public static function ready(): bool {
		return '' !== self::token() && '' !== self::chat_id();
	}

	private static function conf( string $name ): string {
		return defined( $name ) ? trim( (string) constant( $name ) ) : '';
	}

	/**
	 * Queue one message per order and event.
	 *
	 * @param string $event   Event key.
	 * @param mixed  $payload Payload with order_id.
	 */
	public static function on_event( $event, $payload ): void {
		$event = (string) $event;
		if ( ! isset( TelegramRules::EVENTS[ $event ] ) || ! is_array( $payload ) || ! self::ready() ) {
			return;
		}
		$order_id = (int) ( $payload['order_id'] ?? 0 );
		$order    = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || '' !== (string) $order->get_meta( '_ws_tg_' . $event ) ) {
			return;
		}
		$order->update_meta_data( '_ws_tg_' . $event, (string) time() );
		$order->save_meta_data();
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::HOOK, array( $event, $order_id ), 'woodshop-core' );
		} else {
			self::send_event( $event, $order_id );
		}
	}

	/**
	 * Build and send the owner message.
	 *
	 * @param string $event    Event key.
	 * @param int    $order_id Order id.
	 */
	public static function send_event( $event, $order_id ): void {
		$order = wc_get_order( (int) $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$text = TelegramRules::owner_text( (string) $event, self::payload( $order ) );
		$ok   = self::send( $text );
		$order->add_order_note(
			$ok
				/* translators: %s: event label */
				? sprintf( __( 'پیام تلگرام «%s» برای مدیر فرستاده شد.', 'woodshop-core' ), TelegramRules::EVENTS[ (string) $event ] ?? $event )
				/* translators: %s: event label */
				: sprintf( __( 'ارسال پیام تلگرام «%s» ناموفق بود (گزارش WooCommerce › وضعیت › گزارش‌ها).', 'woodshop-core' ), TelegramRules::EVENTS[ (string) $event ] ?? $event )
		);
	}

	/**
	 * Values for the texts.
	 *
	 * @param WC_Order $order Order.
	 * @return array<string, string>
	 */
	public static function payload( WC_Order $order ): array {
		$p     = OrderSms::payload( $order );
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$items[] = '• ' . $item->get_name() . ' × ' . $item->get_quantity();
		}
		$p['mobile']    = CheckoutRules::normalize_mobile( (string) $order->get_billing_phone() ) ?? (string) $order->get_billing_phone();
		$p['items']     = implode( "\n", $items );
		$p['payment']   = (string) $order->get_payment_method_title();
		$p['admin_url'] = $order->get_edit_order_url();
		$p['track_url'] = home_url( '/track/' );
		return $p;
	}

	/**
	 * POST sendMessage. Returns success.
	 *
	 * @param string $text Message.
	 */
	public static function send( string $text ): bool {
		if ( ! self::ready() ) {
			return false;
		}
		$response = wp_remote_post(
			self::base() . '/bot' . self::token() . '/sendMessage',
			array(
				'timeout' => 20,
				'body'    => array(
					'chat_id'                  => self::chat_id(),
					'text'                     => $text,
					'disable_web_page_preview' => 'true',
				),
			)
		);
		$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			$err  = is_wp_error( $response ) ? $response->get_error_message() : 'http ' . $code;
			$body = is_wp_error( $response ) ? '' : substr( (string) wp_remote_retrieve_body( $response ), 0, 160 );
			$err  = substr( str_replace( self::token(), '***', $err . ' ' . $body ), 0, 240 );
			update_option( self::OPTION_ERROR, current_time( 'mysql' ) . ' ' . $err, false );
			wc_get_logger()->warning( 'telegram: ' . $err, array( 'source' => 'woodshop-core' ) );
			return false;
		}
		return true;
	}
}
