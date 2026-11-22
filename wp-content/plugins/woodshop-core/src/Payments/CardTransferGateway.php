<?php
/**
 * «کارت به کارت» payment method (PRD P1 payment, N23): the order is placed
 * on-hold, the customer transfers the total to the shop's card and uploads
 * the bank receipt; staff approve it and the order moves to processing.
 *
 * The card details are entered by the owner in WooCommerce → پیکربندی →
 * پرداخت‌ها → کارت به کارت. Nothing here sets a price or amount: the amount
 * shown is the order total.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Payments;

use WC_Order;
use WC_Payment_Gateway;

final class CardTransferGateway extends WC_Payment_Gateway {

	public const ID = ReceiptRules::GATEWAY_ID;

	public function __construct() {
		$this->id                 = self::ID;
		$this->icon               = '';
		$this->has_fields         = false;
		$this->method_title       = __( 'کارت به کارت', 'woodshop-core' );
		$this->method_description = __( 'مشتری مبلغ سفارش را به کارت فروشگاه واریز می‌کند و تصویر رسید را آپلود می‌کند. سفارش تا تأیید رسید «در انتظار بررسی» می‌ماند.', 'woodshop-core' );
		$this->supports           = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title       = (string) $this->get_option( 'title' );
		$this->description = (string) $this->get_option( 'description' );

		// WC's process_admin_options() returns bool; the action callback must return void.
		add_action(
			'woocommerce_update_options_payment_gateways_' . $this->id,
			function (): void {
				$this->process_admin_options();
			}
		);
	}

	public function init_form_fields(): void {
		$this->form_fields = array(
			'enabled'     => array(
				'title'   => __( 'فعال‌سازی', 'woodshop-core' ),
				'type'    => 'checkbox',
				'label'   => __( 'پرداخت کارت به کارت فعال باشد', 'woodshop-core' ),
				'default' => 'no',
			),
			'title'       => array(
				'title'   => __( 'عنوان', 'woodshop-core' ),
				'type'    => 'text',
				'default' => __( 'کارت به کارت', 'woodshop-core' ),
			),
			'description' => array(
				'title'   => __( 'توضیح در صفحه‌ی پرداخت', 'woodshop-core' ),
				'type'    => 'textarea',
				'default' => __( 'بعد از ثبت سفارش، شماره کارت فروشگاه نمایش داده می‌شود. مبلغ را واریز کنید و تصویر رسید را در همان صفحه یا در «حساب کاربری › سفارش‌ها» آپلود کنید.', 'woodshop-core' ),
			),
			'card_number' => array(
				'title'       => __( 'شماره کارت', 'woodshop-core' ),
				'type'        => 'text',
				'description' => __( '۱۶ رقم، بدون فاصله یا با فاصله.', 'woodshop-core' ),
				'default'     => '',
			),
			'card_holder' => array(
				'title'   => __( 'نام صاحب کارت', 'woodshop-core' ),
				'type'    => 'text',
				'default' => '',
			),
			'bank_name'   => array(
				'title'   => __( 'نام بانک', 'woodshop-core' ),
				'type'    => 'text',
				'default' => '',
			),
			'sheba'       => array(
				'title'       => __( 'شماره شبا (اختیاری)', 'woodshop-core' ),
				'type'        => 'text',
				'description' => __( 'برای واریز پایا/ساتنا. با IR شروع می‌شود.', 'woodshop-core' ),
				'default'     => '',
			),
			'review_time' => array(
				'title'   => __( 'متن زمان بررسی', 'woodshop-core' ),
				'type'    => 'text',
				'default' => __( 'رسید شما در ساعات کاری حداکثر تا چند ساعت بررسی می‌شود.', 'woodshop-core' ),
			),
		);
	}

	/** Hidden at checkout until the owner has entered a valid card number. */
	public function is_available(): bool {
		return parent::is_available() && '' !== ReceiptRules::format_card( (string) $this->get_option( 'card_number' ) );
	}

	/**
	 * Validate the card number when the owner saves the settings.
	 *
	 * @param string $key   Field key.
	 * @param string $value Posted value.
	 */
	public function validate_card_number_field( $key, $value ): string {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		$card = ReceiptRules::format_card( $value );
		if ( '' === $card ) {
			\WC_Admin_Settings::add_error( __( 'شماره کارت باید ۱۶ رقم باشد.', 'woodshop-core' ) );
			return (string) $this->get_option( 'card_number' );
		}
		return $card;
	}

	/**
	 * Place the order on-hold and send the customer to the thank-you page,
	 * where the card details and the receipt form are shown.
	 *
	 * @param int $order_id Order id.
	 * @return array{result: string, redirect: string}
	 */
	public function process_payment( $order_id ): array {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return array(
				'result'   => 'failure',
				'redirect' => '',
			);
		}
		$order->update_status( 'on-hold', __( 'در انتظار واریز کارت به کارت و آپلود رسید.', 'woodshop-core' ) );
		wc_maybe_reduce_stock_levels( $order_id );
		WC()->cart->empty_cart();

		return array(
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order ),
		);
	}

	/**
	 * Card details for display.
	 *
	 * @return array{card: string, holder: string, bank: string, sheba: string, review_time: string}
	 */
	public function details(): array {
		return array(
			'card'        => ReceiptRules::format_card( (string) $this->get_option( 'card_number' ) ),
			'holder'      => (string) $this->get_option( 'card_holder' ),
			'bank'        => (string) $this->get_option( 'bank_name' ),
			'sheba'       => strtoupper( preg_replace( '/\s+/', '', (string) $this->get_option( 'sheba' ) ) ?? '' ),
			'review_time' => (string) $this->get_option( 'review_time' ),
		);
	}
}
