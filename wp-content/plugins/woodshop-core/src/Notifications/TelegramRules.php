<?php
/**
 * Telegram message texts (owner 1405/09/10: while the SMS panel has no
 * credit, every order message goes to the owner's Telegram bot instead).
 * Each message carries the customer's mobile and the text the customer SMS
 * would have had, so the owner can forward it by hand. Pure, unit-tested.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Notifications;

use Woodshop\Core\Support\Digits;

final class TelegramRules {

	/** Event => heading of the owner message. */
	public const EVENTS = array(
		'order_received'    => '🛒 سفارش تازه',
		'receipt_uploaded'  => '🧾 رسید کارت‌به‌کارت رسید',
		'retail_order_paid' => '✅ پرداخت تأیید شد',
		'order_shipped'     => '📦 سفارش ارسال شد',
	);

	/**
	 * The SMS text the customer would get, or '' when the event has none.
	 *
	 * @param string                $event Event key.
	 * @param array<string, string> $p     Payload (name, order_no, amount, carrier, tracking, track_url).
	 */
	public static function customer_text( string $event, array $p ): string {
		$name = '' === trim( $p['name'] ?? '' ) ? 'مشتری' : trim( $p['name'] );
		$no   = $p['order_no'] ?? '';
		switch ( $event ) {
			case 'order_received':
				return "{$name} عزیز، سفارش {$no} به مبلغ " . ( $p['amount'] ?? '' ) . ' در مهرآچوب ثبت شد. پیگیری: ' . ( $p['track_url'] ?? '' );
			case 'retail_order_paid':
				return "{$name} عزیز، پرداخت سفارش {$no} تأیید شد و سفارش در حال آماده‌سازی است. مهرآچوب";
			case 'order_shipped':
				$code = trim( $p['tracking'] ?? '' );
				return "{$name} عزیز، سفارش {$no} با " . ( $p['carrier'] ?? '' ) . ' ارسال شد.' . ( '' === $code ? '' : " کد رهگیری: {$code}" ) . ' مهرآچوب';
		}
		return '';
	}

	/**
	 * Full owner message (plain text, Persian digits outside codes).
	 *
	 * @param string                $event Event key.
	 * @param array<string, string> $p     Payload; also mobile, items, payment, admin_url.
	 */
	public static function owner_text( string $event, array $p ): string {
		$lines   = array( ( self::EVENTS[ $event ] ?? $event ) . ' ' . Digits::persian( (string) ( $p['order_no'] ?? '' ) ) );
		$lines[] = 'مشتری: ' . trim( ( $p['name'] ?? '' ) . ' ' . ( $p['mobile'] ?? '' ) );
		if ( '' !== ( $p['amount'] ?? '' ) ) {
			$lines[] = 'مبلغ: ' . Digits::persian( $p['amount'] );
		}
		if ( '' !== ( $p['payment'] ?? '' ) ) {
			$lines[] = 'پرداخت: ' . $p['payment'];
		}
		if ( '' !== ( $p['items'] ?? '' ) ) {
			$lines[] = "اقلام:\n" . Digits::persian( $p['items'] );
		}
		if ( '' !== ( $p['admin_url'] ?? '' ) ) {
			$lines[] = 'مدیریت: ' . $p['admin_url'];
		}
		$sms = self::customer_text( $event, $p );
		if ( '' !== $sms ) {
			$lines[] = "\nمتن پیامک مشتری (برای ارسال دستی به " . ( $p['mobile'] ?? '-' ) . "):\n" . $sms;
		}
		return mb_substr( implode( "\n", $lines ), 0, 4000 );
	}
}
