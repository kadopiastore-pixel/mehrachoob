<?php
/**
 * Hardening rules, the catalog agent's limited role and the wallet guard.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Woodshop\Core\Loyalty\WalletRules;
use Woodshop\Core\Roles\Capabilities;
use Woodshop\Core\Security\Hardening;

final class SecurityTest extends TestCase {

	public function test_user_routes_are_detected(): void {
		$this->assertTrue( Hardening::is_users_route( '/wp/v2/users' ) );
		$this->assertTrue( Hardening::is_users_route( '/wp/v2/users/(?P<id>[\d]+)' ) );
		$this->assertFalse( Hardening::is_users_route( '/wp/v2/users/me' ) );
		$this->assertFalse( Hardening::is_users_route( '/wc/v3/customers' ) );
	}

	public function test_login_locks_after_five_failures(): void {
		$this->assertFalse( Hardening::locked( 4 ) );
		$this->assertTrue( Hardening::locked( 5 ) );
	}

	public function test_catalog_agent_cannot_touch_orders_users_or_settings(): void {
		$caps = Capabilities::role_map()['ws_catalog_agent']['caps'];
		$this->assertContains( 'edit_products', $caps );
		$this->assertContains( 'upload_files', $caps );
		foreach ( $caps as $cap ) {
			$this->assertDoesNotMatchRegularExpression( '/shop_order|shop_coupon|user|option|manage_woocommerce|plugin|theme|delete/', $cap );
		}
	}

	public function test_wallet_part_must_be_fully_taken(): void {
		$this->assertTrue( WalletRules::fully_paid( 50000, 50000 ) );
		$this->assertTrue( WalletRules::fully_paid( 0, 0 ) );
		$this->assertFalse( WalletRules::fully_paid( 50000, 20000 ) );
	}
}
