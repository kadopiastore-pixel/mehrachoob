<?php
/**
 * Pure rules for the card-to-card payment (PRD §FR-1.8 P1 payment, N23):
 * which uploads are accepted, when a customer may upload, and how card
 * numbers and reference numbers are normalised. No WordPress calls, so the
 * rules are unit-tested (docs/DEV-RULES.md: deterministic and tested).
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Payments;

final class ReceiptRules {

	/** WooCommerce payment method id of the card-to-card gateway. */
	public const GATEWAY_ID = 'ws_card_transfer';

	/** Largest accepted receipt file, in bytes (5 MB). */
	public const MAX_BYTES = 5 * 1024 * 1024;

	/** Extension => MIME type. Photos of a bank receipt or a PDF from a bank app. */
	public const ALLOWED = array(
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'webp' => 'image/webp',
		'pdf'  => 'application/pdf',
	);

	/** Order statuses in which the customer may upload (or re-upload) a receipt. */
	public const UPLOAD_STATUSES = array( 'on-hold', 'pending' );

	public const STATE_NONE     = '';
	public const STATE_UPLOADED = 'uploaded';
	public const STATE_APPROVED = 'approved';
	public const STATE_REJECTED = 'rejected';

	/**
	 * Check an uploaded file. Returns null when it is fine, otherwise an error code:
	 * 'upload_error', 'empty', 'too_large', 'bad_type'.
	 *
	 * @param int    $php_error     $_FILES[...]['error'].
	 * @param int    $size          Size in bytes.
	 * @param string $file_name     Original file name (only the extension is used).
	 * @param string $detected_mime MIME type detected from the file content.
	 */
	public static function validate_file( int $php_error, int $size, string $file_name, string $detected_mime ): ?string {
		if ( 0 !== $php_error ) {
			return 1 === $php_error || 2 === $php_error ? 'too_large' : 'upload_error';
		}
		if ( $size <= 0 ) {
			return 'empty';
		}
		if ( $size > self::MAX_BYTES ) {
			return 'too_large';
		}
		$ext = strtolower( pathinfo( $file_name, PATHINFO_EXTENSION ) );
		if ( ! isset( self::ALLOWED[ $ext ] ) || self::ALLOWED[ $ext ] !== $detected_mime ) {
			return 'bad_type';
		}
		return null;
	}

	/**
	 * May the customer upload a receipt for this order now?
	 * Only for this gateway, while the order waits for payment, and never after
	 * the shop approved a receipt.
	 *
	 * @param string $payment_method Order payment method id.
	 * @param string $status         Order status without the wc- prefix.
	 * @param string $state          Receipt state (STATE_*).
	 */
	public static function can_upload( string $payment_method, string $status, string $state ): bool {
		return self::GATEWAY_ID === $payment_method
			&& in_array( $status, self::UPLOAD_STATUSES, true )
			&& self::STATE_APPROVED !== $state;
	}

	/**
	 * May the shop approve or reject now? Only when a receipt is waiting.
	 *
	 * @param string $status Order status without the wc- prefix.
	 * @param string $state  Receipt state (STATE_*).
	 */
	public static function can_review( string $status, string $state ): bool {
		return self::STATE_UPLOADED === $state && in_array( $status, self::UPLOAD_STATUSES, true );
	}

	/**
	 * Persian and Arabic-Indic digits to Latin (data keeps Latin digits).
	 *
	 * @param string $value Text.
	 */
	public static function latin_digits( string $value ): string {
		$arabic = array(
			'٠' => '0',
			'١' => '1',
			'٢' => '2',
			'٣' => '3',
			'٤' => '4',
			'٥' => '5',
			'٦' => '6',
			'٧' => '7',
			'٨' => '8',
			'٩' => '9',
		);
		return strtr( $value, self::digit_map() + $arabic );
	}

	/**
	 * Latin digits to Persian, for display (docs/DEV-RULES.md: Persian digits in UI).
	 *
	 * @param string $value Text.
	 */
	public static function persian_digits( string $value ): string {
		return strtr( $value, array_flip( self::digit_map() ) );
	}

	/**
	 * Bank reference / tracking number typed by the customer: digits only,
	 * at most 30. Returns '' when nothing usable is left.
	 *
	 * @param string $value Raw input.
	 */
	public static function clean_reference( string $value ): string {
		$digits = preg_replace( '/\D+/', '', self::latin_digits( $value ) ) ?? '';
		return substr( $digits, 0, 30 );
	}

	/**
	 * A 16-digit card number grouped as "1234 5678 9012 3456", or '' when the
	 * value is not 16 digits after removing spaces and dashes.
	 *
	 * @param string $value Raw input.
	 */
	public static function format_card( string $value ): string {
		$digits = preg_replace( '/[\s\-]+/', '', self::latin_digits( $value ) ) ?? '';
		if ( 1 !== preg_match( '/^\d{16}$/', $digits ) ) {
			return '';
		}
		return implode( ' ', str_split( $digits, 4 ) );
	}

	/**
	 * Persian digit => Latin digit, Persian first.
	 *
	 * @return array<string, string>
	 */
	private static function digit_map(): array {
		return array(
			'۰' => '0',
			'۱' => '1',
			'۲' => '2',
			'۳' => '3',
			'۴' => '4',
			'۵' => '5',
			'۶' => '6',
			'۷' => '7',
			'۸' => '8',
			'۹' => '9',
		);
	}
}
