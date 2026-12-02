<?php
/**
 * Pre-order preparation time (owner 1405/09/10).
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Woodshop\Core\Catalog\Preorder;

final class PreorderTest extends TestCase {

	public function test_weeks_defaults_to_three(): void {
		$this->assertSame( 3, Preorder::weeks( false ) );
		$this->assertSame( 3, Preorder::weeks( '' ) );
		$this->assertSame( 3, Preorder::weeks( 0 ) );
		$this->assertSame( 3, Preorder::weeks( 99 ) );
		$this->assertSame( 3, Preorder::weeks( 'abc' ) );
	}

	public function test_weeks_keeps_a_valid_value(): void {
		$this->assertSame( 4, Preorder::weeks( '4' ) );
		$this->assertSame( 1, Preorder::weeks( 1 ) );
	}

	public function test_label_uses_persian_digits(): void {
		$this->assertSame( '۳ هفته‌ی کاری', Preorder::weeks_label( 3 ) );
		$this->assertSame( '۱۲ هفته‌ی کاری', Preorder::weeks_label( 12 ) );
	}

	public function test_non_product_is_not_preorder(): void {
		$this->assertFalse( Preorder::is_preorder( null ) );
	}
}
