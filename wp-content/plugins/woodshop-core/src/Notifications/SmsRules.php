<?php
/**
 * Pure SMS rules (FR-3.11, P1 subset): quiet hours, template arguments and
 * retry backoff. No WordPress calls, unit-tested.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Notifications;

use DateTimeImmutable;
use DateTimeZone;

final class SmsRules {

	/** Customer events sent in P1 => Persian label for the settings page. */
	public const EVENTS = array(
		'order_received'    => 'ثبت سفارش',
		'retail_order_paid' => 'تأیید پرداخت',
		'order_shipped'     => 'ارسال سفارش (کد رهگیری)',
	);

	/**
	 * Template arguments, in order ({0}, {1}, …) as registered in the SMS
	 * panel. Keys must exist in the payload given to args().
	 */
	public const ARGS = array(
		'order_received'    => array( 'name', 'order_no', 'amount' ),
		'retail_order_paid' => array( 'name', 'order_no' ),
		'order_shipped'     => array( 'name', 'order_no', 'carrier', 'tracking' ),
	);

	public const QUIET_START = 22;
	public const QUIET_END   = 8;
	public const MAX_TRIES   = 4;

	/**
	 * When may a customer SMS go out? Quiet hours 22:00–08:00 Tehran time
	 * (FR-3.11): during them, the message waits until 08:00.
	 *
	 * @param int $now Unix time.
	 * @return int Unix time to send (== $now outside quiet hours).
	 */
	public static function send_at( int $now ): int {
		$tz   = new DateTimeZone( 'Asia/Tehran' );
		$time = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $tz );
		$hour = (int) $time->format( 'G' );
		if ( $hour >= self::QUIET_END && $hour < self::QUIET_START ) {
			return $now;
		}
		$day = $hour >= self::QUIET_START ? $time->modify( '+1 day' ) : $time;
		return $day->setTime( self::QUIET_END, 0 )->getTimestamp();
	}

	/**
	 * Ordered template arguments for an event. Empty values become '-' so the
	 * panel never rejects a message for a blank argument.
	 *
	 * @param string                $event   Event key.
	 * @param array<string, string> $payload Values by name.
	 * @return list<string>
	 */
	public static function args( string $event, array $payload ): array {
		$out = array();
		foreach ( self::ARGS[ $event ] ?? array() as $key ) {
			$value = trim( (string) ( $payload[ $key ] ?? '' ) );
			$out[] = '' === $value ? '-' : mb_substr( $value, 0, 60 );
		}
		return $out;
	}

	/**
	 * Delay before retry number $attempt (1-based): 1, 5, 30 minutes; null when
	 * no more retries.
	 *
	 * @param int $attempt Attempt that just failed.
	 */
	public static function retry_delay( int $attempt ): ?int {
		$delays = array(
			1 => 60,
			2 => 300,
			3 => 1800,
		);
		return $attempt < self::MAX_TRIES ? ( $delays[ $attempt ] ?? null ) : null;
	}
}
