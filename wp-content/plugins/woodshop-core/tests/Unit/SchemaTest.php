<?php
/**
 * Every PRD table is defined, prefixed ws_, has a primary key, and money columns are integers.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Woodshop\Core\Install\Schema;

final class SchemaTest extends TestCase {

	private const EXPECTED = array(
		'ws_leads', 'ws_lead_notes', 'ws_otp', 'ws_catalog_downloads', 'ws_tier_log',
		'ws_suppliers', 'ws_product_suppliers', 'ws_prices', 'ws_price_history',
		'ws_reservations', 'ws_notification_log', 'ws_agent_jobs', 'ws_agent_suggestions',
		'ws_intake_items', 'ws_purchase_orders', 'ws_wallet',
		'ws_wheel_spins',
		'ws_audit_log',
	);

	public function test_all_prd_tables_defined(): void {
		$this->assertEqualsCanonicalizing( self::EXPECTED, array_keys( Schema::tables() ) );
	}

	public function test_each_table_has_dbdelta_primary_key(): void {
		foreach ( Schema::tables() as $name => $body ) {
			// dbDelta requires exactly two spaces after PRIMARY KEY.
			$this->assertMatchesRegularExpression( '/PRIMARY KEY  \(/', $body, $name );
		}
	}

	public function test_money_columns_are_integers_not_floats(): void {
		foreach ( Schema::tables() as $name => $body ) {
			if ( preg_match_all( '/^\s*(cost|total|price_\w+)\s+(\w+)/m', $body, $m, PREG_SET_ORDER ) ) {
				foreach ( $m as $col ) {
					$this->assertSame( 'BIGINT', $col[2], "$name.{$col[1]} must be BIGINT (integer toman)" );
				}
			}
		}
	}
}
