<?php
/**
 * Mirror packaging fee (owner 1405/09/10).
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Woodshop\Core\Checkout\PackagingFee;

final class PackagingFeeTest extends TestCase {

	public function test_default_is_250000_toman(): void {
		$this->assertSame( 250000, PackagingFee::per_unit( false ) );
		$this->assertSame( 250000, PackagingFee::per_unit( '' ) );
		$this->assertSame( 250000, PackagingFee::per_unit( '25.5' ) );
	}

	public function test_stored_amount_and_zero_switch_off(): void {
		$this->assertSame( 300000, PackagingFee::per_unit( '300000' ) );
		$this->assertSame( 0, PackagingFee::per_unit( 0 ) );
	}

	public function test_fee_per_unit(): void {
		$this->assertSame( 0, PackagingFee::total( 250000, 0 ) );
		$this->assertSame( 250000, PackagingFee::total( 250000, 1 ) );
		$this->assertSame( 750000, PackagingFee::total( 250000, 3 ) );
	}

	public function test_mirrors_and_their_sub_categories_only(): void {
		$cats = PackagingFee::DEFAULT_CATS;
		$this->assertTrue( PackagingFee::applies( array( 'floor-mirrors', 'wooden-mirrors' ), $cats ) );
		$this->assertFalse( PackagingFee::applies( array( 'wooden-serveware', 'sugar-bowls' ), $cats ) );
		$this->assertFalse( PackagingFee::applies( array(), $cats ) );
	}

	public function test_tabletop_mirror_is_150000(): void {
		$this->assertSame( 150000, PackagingFee::rate( array( 'tabletop-mirrors', 'wooden-mirrors' ), 250000 ) );
		$this->assertSame( 250000, PackagingFee::rate( array( 'floor-mirrors', 'wooden-mirrors' ), 250000 ) );
	}
}
