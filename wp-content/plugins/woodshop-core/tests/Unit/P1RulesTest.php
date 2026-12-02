<?php
/**
 * P1 rules: digits, checkout fields, tracking, robots, SMS (FR-1.6, FR-1.7, AC-1.9, FR-3.11).
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Woodshop\Core\Checkout\CheckoutRules;
use Woodshop\Core\Notifications\SmsRules;
use Woodshop\Core\Orders\TrackingRules;
use Woodshop\Core\Seo\RobotsRules;
use Woodshop\Core\Support\Digits;

final class P1RulesTest extends TestCase {

	public function test_first_order_coupon(): void {
		$this->assertTrue( CheckoutRules::coupon_allowed( 'FIRSTWOOD15', 0 ) );
		$this->assertTrue( CheckoutRules::coupon_allowed( ' firstwood10 ', 0 ) );
		$this->assertFalse( CheckoutRules::coupon_allowed( 'FirstWood15', 1 ) );
		$this->assertFalse( CheckoutRules::coupon_allowed( 'firstwood15', 3 ) );
		$this->assertTrue( CheckoutRules::coupon_allowed( 'mehra10', 5 ) );
	}

	public function test_digits_both_ways(): void {
		$this->assertSame( '0912 345', Digits::latin( '۰۹۱۲ ٣٤٥' ) );
		$this->assertSame( '۱۲,۵۰۰,۰۰۰', Digits::persian( '12,500,000' ) );
	}

	public function test_persian_digits_leave_markup_alone(): void {
		$html = '<span class="w-10" data-x="5">1,200&#8204;&nbsp;3</span>';
		$this->assertSame( '<span class="w-10" data-x="5">۱,۲۰۰&#8204;&nbsp;۳</span>', Digits::persian( $html ) );
	}

	public function test_mobile_normalisation(): void {
		foreach ( array( '09121234567', '۰۹۱۲۱۲۳۴۵۶۷', '+989121234567', '00989121234567', '989121234567', '9121234567', '0912 123 4567', '0912-123-4567' ) as $in ) {
			$this->assertSame( '09121234567', CheckoutRules::normalize_mobile( $in ), $in );
		}
		foreach ( array( '', '02112345678', '0912123456', '091212345678', 'abc', '+1 555 1234567' ) as $in ) {
			$this->assertNull( CheckoutRules::normalize_mobile( $in ), $in );
		}
	}

	public function test_postcode_and_mask(): void {
		$this->assertSame( '1234567890', CheckoutRules::normalize_postcode( '۱۲۳۴۵-۶۷۸۹۰' ) );
		$this->assertNull( CheckoutRules::normalize_postcode( '123456789' ) );
		$this->assertSame( '0912***4567', CheckoutRules::mask_mobile( '09121234567' ) );
	}

	public function test_tracking_code_and_carrier(): void {
		$this->assertSame( '123456789012345678901234', TrackingRules::clean_code( ' ۱۲۳۴۵۶۷۸۹۰۱۲۳۴۵۶۷۸۹۰۱۲۳۴ ' ) );
		$this->assertSame( 'TPX-5521', TrackingRules::clean_code( 'tpx-5521' ) );
		$this->assertSame( '', TrackingRules::clean_code( '12' ) );
		$this->assertSame( 'post', TrackingRules::carrier( 'unknown' ) );
		$this->assertSame( 'tipax', TrackingRules::carrier( 'TIPAX' ) );
		$this->assertSame( 'missing_code', TrackingRules::validate( 'post', '' ) );
		$this->assertNull( TrackingRules::validate( 'courier', '' ) );
		$this->assertNull( TrackingRules::validate( 'tipax', 'ABCD12' ) );
	}

	public function test_robots_for_listings(): void {
		$this->assertTrue( RobotsRules::listing_noindex( true, 0, array() ) );
		$this->assertFalse( RobotsRules::listing_noindex( true, 1, array() ) );
		$this->assertFalse( RobotsRules::listing_noindex( false, 1, array( 'paged' => '2' ) ) );
		$this->assertTrue( RobotsRules::listing_noindex( false, 1, array( 'filter_wood_type' => 'walnut' ) ) );
		$this->assertTrue( RobotsRules::listing_noindex( true, 5, array( 'min_price' => '100' ) ) );
		$this->assertTrue( RobotsRules::is_filtered( array( 'orderby' => 'price' ) ) );
		$this->assertFalse( RobotsRules::is_filtered( array( 's' => 'آینه' ) ) );
	}

	public function test_quiet_hours_tehran(): void {
		$tz = new \DateTimeZone( 'Asia/Tehran' );
		$at = static fn( string $t ): int => ( new \DateTimeImmutable( $t, $tz ) )->getTimestamp();
		$this->assertSame( $at( '2026-11-27 10:00' ), SmsRules::send_at( $at( '2026-11-27 10:00' ) ) );
		$this->assertSame( $at( '2026-11-27 21:59' ), SmsRules::send_at( $at( '2026-11-27 21:59' ) ) );
		$this->assertSame( $at( '2026-11-28 08:00' ), SmsRules::send_at( $at( '2026-11-27 22:00' ) ) );
		$this->assertSame( $at( '2026-11-28 08:00' ), SmsRules::send_at( $at( '2026-11-28 03:15' ) ) );
		$this->assertSame( $at( '2026-11-28 08:00' ), SmsRules::send_at( $at( '2026-11-28 08:00' ) ) );
	}

	public function test_sms_args_and_retry(): void {
		$this->assertSame(
			array( 'مریم رضایی', '1052', 'پست', '-' ),
			SmsRules::args(
				'order_shipped',
				array(
					'name'     => 'مریم رضایی',
					'order_no' => '1052',
					'carrier'  => 'پست',
					'tracking' => ' ',
				)
			)
		);
		$this->assertSame( array(), SmsRules::args( 'unknown', array() ) );
		$this->assertSame( 60, SmsRules::retry_delay( 1 ) );
		$this->assertSame( 1800, SmsRules::retry_delay( 3 ) );
		$this->assertNull( SmsRules::retry_delay( 4 ) );
	}
}
