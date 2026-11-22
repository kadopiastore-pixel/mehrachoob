<?php
/**
 * Card-to-card receipt rules (PRD P1 payment, N23).
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Woodshop\Core\Payments\ReceiptRules;

final class ReceiptRulesTest extends TestCase {

	public function test_accepts_photo_and_pdf(): void {
		$this->assertNull( ReceiptRules::validate_file( 0, 200_000, 'resid.JPG', 'image/jpeg' ) );
		$this->assertNull( ReceiptRules::validate_file( 0, 200_000, 'resid.png', 'image/png' ) );
		$this->assertNull( ReceiptRules::validate_file( 0, 200_000, 'resid.webp', 'image/webp' ) );
		$this->assertNull( ReceiptRules::validate_file( 0, 200_000, 'bank.pdf', 'application/pdf' ) );
	}

	public function test_rejects_disguised_or_other_files(): void {
		// A PHP file renamed to .jpg: content type does not match the extension.
		$this->assertSame( 'bad_type', ReceiptRules::validate_file( 0, 1000, 'shell.jpg', 'text/x-php' ) );
		$this->assertSame( 'bad_type', ReceiptRules::validate_file( 0, 1000, 'shell.php', 'image/jpeg' ) );
		$this->assertSame( 'bad_type', ReceiptRules::validate_file( 0, 1000, 'resid.gif', 'image/gif' ) );
		$this->assertSame( 'bad_type', ReceiptRules::validate_file( 0, 1000, 'noext', 'image/jpeg' ) );
	}

	public function test_size_limits_and_php_errors(): void {
		$this->assertSame( 'empty', ReceiptRules::validate_file( 0, 0, 'a.jpg', 'image/jpeg' ) );
		$this->assertNull( ReceiptRules::validate_file( 0, ReceiptRules::MAX_BYTES, 'a.jpg', 'image/jpeg' ) );
		$this->assertSame( 'too_large', ReceiptRules::validate_file( 0, ReceiptRules::MAX_BYTES + 1, 'a.jpg', 'image/jpeg' ) );
		$this->assertSame( 'too_large', ReceiptRules::validate_file( 1, 0, 'a.jpg', '' ) ); // UPLOAD_ERR_INI_SIZE.
		$this->assertSame( 'upload_error', ReceiptRules::validate_file( 4, 0, '', '' ) ); // UPLOAD_ERR_NO_FILE.
	}

	public function test_upload_only_for_this_gateway_while_waiting(): void {
		$id = ReceiptRules::GATEWAY_ID;
		$this->assertTrue( ReceiptRules::can_upload( $id, 'on-hold', ReceiptRules::STATE_NONE ) );
		$this->assertTrue( ReceiptRules::can_upload( $id, 'on-hold', ReceiptRules::STATE_REJECTED ) );
		$this->assertTrue( ReceiptRules::can_upload( $id, 'on-hold', ReceiptRules::STATE_UPLOADED ) ); // Replace before review.
		$this->assertFalse( ReceiptRules::can_upload( $id, 'on-hold', ReceiptRules::STATE_APPROVED ) );
		$this->assertFalse( ReceiptRules::can_upload( $id, 'processing', ReceiptRules::STATE_NONE ) );
		$this->assertFalse( ReceiptRules::can_upload( $id, 'cancelled', ReceiptRules::STATE_NONE ) );
		$this->assertFalse( ReceiptRules::can_upload( 'cod', 'on-hold', ReceiptRules::STATE_NONE ) );
	}

	public function test_review_needs_a_waiting_receipt(): void {
		$this->assertTrue( ReceiptRules::can_review( 'on-hold', ReceiptRules::STATE_UPLOADED ) );
		$this->assertFalse( ReceiptRules::can_review( 'on-hold', ReceiptRules::STATE_NONE ) );
		$this->assertFalse( ReceiptRules::can_review( 'on-hold', ReceiptRules::STATE_APPROVED ) );
		$this->assertFalse( ReceiptRules::can_review( 'processing', ReceiptRules::STATE_UPLOADED ) );
	}

	public function test_digits(): void {
		$this->assertSame( '0123456789', ReceiptRules::latin_digits( '۰۱۲۳۴۵۶۷۸۹' ) );
		$this->assertSame( '0123456789', ReceiptRules::latin_digits( '٠١٢٣٤٥٦٧٨٩' ) );
		$this->assertSame( '۱۲۳۴ ۵۶۷۸', ReceiptRules::persian_digits( '1234 5678' ) );
	}

	public function test_reference_keeps_digits_only(): void {
		$this->assertSame( '123456', ReceiptRules::clean_reference( ' ۱۲۳-۴۵۶ ' ) );
		$this->assertSame( '', ReceiptRules::clean_reference( 'abc' ) );
		$this->assertSame( 30, strlen( ReceiptRules::clean_reference( str_repeat( '9', 40 ) ) ) );
	}

	public function test_card_number_format(): void {
		$this->assertSame( '6037 9911 2233 4455', ReceiptRules::format_card( '6037-9911-2233-4455' ) );
		$this->assertSame( '6037 9911 2233 4455', ReceiptRules::format_card( '۶۰۳۷۹۹۱۱۲۲۳۳۴۴۵۵' ) );
		$this->assertSame( '', ReceiptRules::format_card( '6037 9911 2233' ) );
		$this->assertSame( '', ReceiptRules::format_card( 'IR12 3456' ) );
	}
}
