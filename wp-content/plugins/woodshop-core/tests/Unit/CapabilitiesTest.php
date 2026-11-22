<?php
/**
 * AC-0.1 (role layer): sales, warehouse and partner never hold a cost/margin capability.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Woodshop\Core\Roles\Capabilities;

final class CapabilitiesTest extends TestCase {

	public function test_non_admin_roles_cannot_see_cost(): void {
		foreach ( Capabilities::role_map() as $slug => $def ) {
			foreach ( Capabilities::COST_CAPS as $cap ) {
				$this->assertNotContains( $cap, $def['caps'], "$slug must not have $cap" );
			}
		}
	}

	public function test_partner_is_read_only(): void {
		$this->assertSame( array( 'read' ), Capabilities::role_map()['ws_partner']['caps'] );
	}

	public function test_role_caps_are_known(): void {
		foreach ( Capabilities::role_map() as $slug => $def ) {
			foreach ( $def['caps'] as $cap ) {
				if ( str_starts_with( $cap, 'ws_' ) ) {
					$this->assertContains( $cap, Capabilities::CUSTOM, "$slug uses unknown cap $cap" );
				}
			}
		}
	}
}
