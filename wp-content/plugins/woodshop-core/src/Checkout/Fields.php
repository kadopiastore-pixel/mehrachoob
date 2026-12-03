<?php
/**
 * Iranian checkout fields (FR-1.7): mobile required and normalised to
 * 09xxxxxxxxx, 10-digit postcode, email optional, no company field.
 * Province/city come from the Persian WooCommerce plugin.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Checkout;

use WP_Error;

final class Fields {

	public static function register(): void {
		add_filter( 'woocommerce_billing_fields', array( self::class, 'billing_fields' ), 20 );
		add_filter( 'woocommerce_shipping_fields', array( self::class, 'shipping_fields' ), 20 );
		// The checkout JS re-applies country locale labels; keep them in step.
		add_filter( 'woocommerce_get_country_locale_default', array( self::class, 'locale_fields' ), 20 );
		add_filter( 'woocommerce_get_country_locale', array( self::class, 'country_locale' ), 20 );
		add_filter( 'woocommerce_checkout_posted_data', array( self::class, 'normalize_posted' ) );
		add_action( 'woocommerce_after_checkout_validation', array( self::class, 'validate' ), 10, 2 );
		add_filter( 'woocommerce_process_myaccount_field_billing_phone', array( self::class, 'normalize_phone_value' ) );
		add_filter( 'woocommerce_coupon_error', array( self::class, 'coupon_error' ), 10, 3 );
		add_filter( 'woocommerce_process_myaccount_field_billing_postcode', array( self::class, 'normalize_postcode_value' ) );
		add_filter( 'woocommerce_process_myaccount_field_shipping_postcode', array( self::class, 'normalize_postcode_value' ) );
	}

	/**
	 * Billing fields.
	 *
	 * @param array<string, array<string, mixed>> $fields Fields.
	 * @return array<string, array<string, mixed>>
	 */
	public static function billing_fields( array $fields ): array {
		unset( $fields['billing_company'] );
		if ( isset( $fields['billing_phone'] ) ) {
			$fields['billing_phone']['label']             = __( 'شماره موبایل', 'woodshop-core' );
			$fields['billing_phone']['required']          = true;
			$fields['billing_phone']['type']              = 'tel';
			$fields['billing_phone']['placeholder']       = '۰۹۱۲۳۴۵۶۷۸۹';
			$fields['billing_phone']['custom_attributes'] = array(
				'inputmode' => 'numeric',
				'dir'       => 'ltr',
			);
			$fields['billing_phone']['priority']          = 25;
		}
		if ( isset( $fields['billing_email'] ) ) {
			$fields['billing_email']['required']    = false;
			$fields['billing_email']['label']       = __( 'ایمیل', 'woodshop-core' );
			$fields['billing_email']['placeholder'] = __( 'برای دریافت فاکتور', 'woodshop-core' );
		}
		return self::postcode( $fields, 'billing_postcode' );
	}

	/**
	 * Shipping fields.
	 *
	 * @param array<string, array<string, mixed>> $fields Fields.
	 * @return array<string, array<string, mixed>>
	 */
	public static function shipping_fields( array $fields ): array {
		unset( $fields['shipping_company'] );
		return self::postcode( $fields, 'shipping_postcode' );
	}

	/**
	 * Locale defaults used by the checkout JS.
	 *
	 * @param array<string, array<string, mixed>> $locale Field => props.
	 * @return array<string, array<string, mixed>>
	 */
	public static function locale_fields( $locale ): array {
		$locale          = (array) $locale;
		$locale['phone'] = array_merge(
			(array) ( $locale['phone'] ?? array() ),
			array(
				'label'    => __( 'شماره موبایل', 'woodshop-core' ),
				'required' => true,
				'hidden'   => false,
				'priority' => 25,
			)
		);
		// Province before city (the city list depends on it), both before the street.
		$locale['state']    = array_merge( (array) ( $locale['state'] ?? array() ), array( 'priority' => 42 ) );
		$locale['city']     = array_merge( (array) ( $locale['city'] ?? array() ), array( 'priority' => 44 ) );
		$locale['postcode'] = array_merge(
			(array) ( $locale['postcode'] ?? array() ),
			array(
				'label'       => __( 'کد پستی ۱۰ رقمی', 'woodshop-core' ),
				'placeholder' => __( '۱۰ رقم، بدون خط تیره', 'woodshop-core' ),
			)
		);
		foreach ( self::address_hints() as $field => $props ) {
			$locale[ $field ] = array_merge( (array) ( $locale[ $field ] ?? array() ), $props );
		}
		return $locale;
	}

	/**
	 * Iran's locale entry.
	 *
	 * @param array<string, array<string, array<string, mixed>>> $locales Country => fields.
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public static function country_locale( $locales ): array {
		$locales       = (array) $locales;
		$locales['IR'] = self::locale_fields( (array) ( $locales['IR'] ?? array() ) );
		return $locales;
	}

	/**
	 * Postcode label and keyboard.
	 *
	 * @param array<string, array<string, mixed>> $fields Fields.
	 * @param string                              $key    Field key.
	 * @return array<string, array<string, mixed>>
	 */
	private static function postcode( array $fields, string $key ): array {
		$prefix = strstr( $key, '_', true );
		if ( isset( $fields[ $prefix . '_state' ] ) ) {
			$fields[ $prefix . '_state' ]['priority'] = 42;
		}
		if ( isset( $fields[ $prefix . '_city' ] ) ) {
			$fields[ $prefix . '_city' ]['priority'] = 44;
		}
		foreach ( self::address_hints() as $field => $props ) {
			if ( isset( $fields[ $prefix . '_' . $field ] ) ) {
				$fields[ $prefix . '_' . $field ] = array_merge( $fields[ $prefix . '_' . $field ], $props );
			}
		}
		if ( isset( $fields[ $key ] ) ) {
			$fields[ $key ]['placeholder']       = __( '۱۰ رقم، بدون خط تیره', 'woodshop-core' );
			$fields[ $key ]['label']             = __( 'کد پستی ۱۰ رقمی', 'woodshop-core' );
			$fields[ $key ]['custom_attributes'] = array(
				'inputmode' => 'numeric',
				'dir'       => 'ltr',
				'maxlength' => '12',
			);
		}
		return $fields;
	}

	/**
	 * Store Latin, normalised values.
	 *
	 * @param array<string, mixed> $data Posted checkout data.
	 * @return array<string, mixed>
	 */
	public static function normalize_posted( array $data ): array {
		if ( isset( $data['billing_phone'] ) ) {
			$data['billing_phone'] = self::normalize_phone_value( (string) $data['billing_phone'] );
		}
		foreach ( array( 'billing_postcode', 'shipping_postcode' ) as $key ) {
			if ( isset( $data[ $key ] ) ) {
				$data[ $key ] = self::normalize_postcode_value( (string) $data[ $key ] );
			}
		}
		return $data;
	}

	public static function normalize_phone_value( string $value ): string {
		return CheckoutRules::normalize_mobile( $value ) ?? trim( $value );
	}

	public static function normalize_postcode_value( string $value ): string {
		return CheckoutRules::normalize_postcode( $value ) ?? trim( $value );
	}

	/**
	 * Reject numbers that are not an Iranian mobile or postcode.
	 *
	 * @param array<string, mixed> $data   Posted data (already normalised).
	 * @param WP_Error             $errors Errors.
	 */
	public static function validate( $data, $errors ): void {
		if ( ! $errors instanceof WP_Error || ! is_array( $data ) ) {
			return;
		}
		$phone = (string) ( $data['billing_phone'] ?? '' );
		if ( '' !== $phone && null === CheckoutRules::normalize_mobile( $phone ) ) {
			$errors->add( 'validation', __( 'شماره موبایل درست نیست. مثال: 09121234567', 'woodshop-core' ) );
		}
		$keys = array( 'billing_postcode' );
		if ( ! empty( $data['ship_to_different_address'] ) ) {
			$keys[] = 'shipping_postcode';
		}
		foreach ( $keys as $key ) {
			$code = (string) ( $data[ $key ] ?? '' );
			if ( '' !== $code && null === CheckoutRules::normalize_postcode( $code ) ) {
				$errors->add( 'validation', __( 'کد پستی باید ۱۰ رقم باشد.', 'woodshop-core' ) );
				break;
			}
		}
	}

	/**
	 * Address labels and placeholders (owner 1405/09/12): a short label above
	 * each field; the placeholder only shows the expected format, never a
	 * sample name or address that could be mistaken for filled-in data.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function address_hints(): array {
		return array(
			'address_1' => array(
				'label'       => __( 'نشانی', 'woodshop-core' ),
				'placeholder' => __( 'خیابان، کوچه، پلاک', 'woodshop-core' ),
			),
			'address_2' => array(
				'label'       => __( 'واحد و طبقه (اختیاری)', 'woodshop-core' ),
				'placeholder' => __( 'مثلاً طبقه ۲، واحد ۵', 'woodshop-core' ),
				'label_class' => array(),
			),
		);
	}

	/**
	 * Plain wording when a code that skips sale items meets a cart of sale
	 * items only (owner 1405/09/12: two discounts never stack).
	 *
	 * @param string $message  WooCommerce message.
	 * @param int    $err_code Error code.
	 * @param mixed  $coupon   Coupon.
	 */
	public static function coupon_error( $message, $err_code, $coupon ) {
		$sale_codes = array( \WC_Coupon::E_WC_COUPON_NOT_APPLICABLE, \WC_Coupon::E_WC_COUPON_NOT_VALID_SALE_ITEMS );
		if ( $coupon instanceof \WC_Coupon && $coupon->get_exclude_sale_items() && in_array( (int) $err_code, $sale_codes, true ) ) {
			return __( 'این کد روی محصولاتی که خودشان تخفیف دارند اعمال نمی‌شود.', 'woodshop-core' );
		}
		return $message;
	}
}
