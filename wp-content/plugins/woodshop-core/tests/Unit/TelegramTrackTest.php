<?php
/**
 * Telegram texts and tracking steps.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Woodshop\Core\Notifications\TelegramRules;
use Woodshop\Core\Orders\TrackingRules;

final class TelegramTrackTest extends TestCase {

	public function test_owner_text_has_mobile_and_customer_sms(): void {
		$text = TelegramRules::owner_text(
			'order_shipped',
			array(
				'name'     => 'علی',
				'order_no' => '512',
				'mobile'   => '09121234567',
				'carrier'  => 'پست',
				'tracking' => 'AB1234',
			)
		);
		$this->assertStringContainsString( '۵۱۲', $text );
		$this->assertStringContainsString( '09121234567', $text );
		$this->assertStringContainsString( 'کد رهگیری: AB1234', $text );
	}

	public function test_receipt_has_no_customer_sms(): void {
		$this->assertSame( '', TelegramRules::customer_text( 'receipt_uploaded', array() ) );
	}

	public function test_steps(): void {
		$this->assertSame( 0, TrackingRules::step( 'on-hold' ) );
		$this->assertSame( 3, TrackingRules::step( 'shipped' ) );
		$this->assertSame( 4, TrackingRules::step( 'completed' ) );
		$this->assertSame( -1, TrackingRules::step( 'cancelled' ) );
	}

	public function test_clean_order_no(): void {
		$this->assertSame( '512', TrackingRules::clean_order_no( ' #۵۱۲ ' ) );
		$this->assertSame( '', TrackingRules::clean_order_no( '12a' ) );
	}
}
