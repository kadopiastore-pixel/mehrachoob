<?php
/**
 * Invoice rules: whole toman, document title, access.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Woodshop\Core\Orders\InvoiceRules;

final class InvoiceRulesTest extends TestCase {

	public function test_toman_parses_woocommerce_amounts(): void {
		$this->assertSame( 510000, InvoiceRules::toman( '510000' ) );
		$this->assertSame( 510000, InvoiceRules::toman( '510000.00' ) );
		$this->assertSame( 510000, InvoiceRules::toman( 510000 ) );
		$this->assertSame( 2, InvoiceRules::toman( '1.5' ) );
		$this->assertSame( 1, InvoiceRules::toman( '1.49' ) );
		$this->assertSame( -90000, InvoiceRules::toman( '-90000' ) );
		$this->assertSame( 120000, InvoiceRules::toman( '۱۲۰۰۰۰' ) );
		$this->assertSame( 0, InvoiceRules::toman( '' ) );
		$this->assertSame( 0, InvoiceRules::toman( 'abc' ) );
	}

	public function test_format_groups_thousands(): void {
		$this->assertSame( '2,210,000', InvoiceRules::format( 2210000 ) );
		$this->assertSame( '0', InvoiceRules::format( 0 ) );
	}

	public function test_title_by_status(): void {
		$this->assertSame( 'پیش‌فاکتور', InvoiceRules::title( 'pending' ) );
		$this->assertSame( 'پیش‌فاکتور', InvoiceRules::title( 'on-hold' ) );
		$this->assertSame( 'فاکتور فروش', InvoiceRules::title( 'processing' ) );
		$this->assertSame( 'فاکتور فروش', InvoiceRules::title( 'shipped' ) );
		$this->assertSame( 'فاکتور فروش', InvoiceRules::title( 'completed' ) );
	}

	public function test_access(): void {
		$this->assertTrue( InvoiceRules::can_view( true, 0, 5, '', 'wc_order_abc' ) );
		$this->assertTrue( InvoiceRules::can_view( false, 5, 5, '', 'wc_order_abc' ) );
		$this->assertFalse( InvoiceRules::can_view( false, 6, 5, '', 'wc_order_abc' ) );
		$this->assertTrue( InvoiceRules::can_view( false, 0, 0, 'wc_order_abc', 'wc_order_abc' ) );
		$this->assertFalse( InvoiceRules::can_view( false, 0, 0, 'wc_order_abd', 'wc_order_abc' ) );
		$this->assertFalse( InvoiceRules::can_view( false, 0, 0, '', '' ) );
		$this->assertFalse( InvoiceRules::can_view( false, 0, 0, '', 'wc_order_abc' ) );
	}
}
