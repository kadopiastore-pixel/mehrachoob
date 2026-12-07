<?php
/**
 * Wallet and wheel rules.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Woodshop\Core\Loyalty\WalletRules;
use Woodshop\Core\Loyalty\WheelRules;

final class LoyaltyRulesTest extends TestCase {

	public function test_cashback_is_three_percent_of_products_not_paid_by_wallet(): void {
		$this->assertSame( 23700, WalletRules::cashback( 790000, 0 ) );
		$this->assertSame( 18000, WalletRules::cashback( 790000, 190000 ) );
		$this->assertSame( 0, WalletRules::cashback( 100000, 150000 ) );
		$this->assertSame( 2, WalletRules::cashback( 99, 0 ) );
	}

	public function test_balance_ignores_expired_lots(): void {
		$lots = array(
			array(
				'id'        => 1,
				'remaining' => 5000,
				'expires'   => 100,
			),
			array(
				'id'        => 2,
				'remaining' => 7000,
				'expires'   => 300,
			),
		);
		$this->assertSame( 12000, WalletRules::balance( $lots, 50 ) );
		$this->assertSame( 7000, WalletRules::balance( $lots, 100 ) );
	}

	public function test_spending_takes_soonest_expiry_first(): void {
		$lots = array(
			array(
				'id'        => 1,
				'remaining' => 5000,
				'expires'   => 900,
			),
			array(
				'id'        => 2,
				'remaining' => 3000,
				'expires'   => 500,
			),
			array(
				'id'        => 3,
				'remaining' => 9000,
				'expires'   => 10,
			),
		);
		$r    = WalletRules::allocate( $lots, 6000, 100 );
		$this->assertSame(
			array(
				2 => 3000,
				1 => 3000,
			),
			$r['take']
		);
		$this->assertSame( 0, $r['short'] );
		$this->assertSame( 2000, WalletRules::allocate( $lots, 10000, 100 )['short'] );
	}

	public function test_wallet_can_pay_the_whole_order(): void {
		$this->assertSame( 400000, WalletRules::use_amount( 900000, 400000 ) );
		$this->assertSame( 50000, WalletRules::use_amount( 50000, 400000 ) );
		$this->assertSame( 90 * 86400 + 5, WalletRules::expires_at( 5 ) );
	}

	public function test_wheel_parse_and_pick(): void {
		$r = WheelRules::parse( "۵۰ هزار تومان اعتبار | wallet | ۵۰۰۰۰ | 2\nپوچ | none | 0 | 5\nبد | percent | 300 | 1\nارسال رایگان | freeship | 0 | 3" );
		$this->assertSame( array( 3 ), $r['errors'] );
		$this->assertCount( 3, $r['prizes'] );
		$this->assertSame( 50000, $r['prizes'][0]['value'] );
		$this->assertSame( 10, WheelRules::total_weight( $r['prizes'] ) );
		$this->assertSame( 0, WheelRules::pick( $r['prizes'], 1 ) );
		$this->assertSame( 1, WheelRules::pick( $r['prizes'], 2 ) );
		$this->assertSame( 2, WheelRules::pick( $r['prizes'], 9 ) );
	}
}
