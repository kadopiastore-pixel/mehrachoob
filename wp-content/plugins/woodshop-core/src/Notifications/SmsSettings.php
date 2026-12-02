<?php
/**
 * SMS settings: WooCommerce › پیکربندی › پیشرفته › پیامک.
 * Only template ids and the on/off switch live in the DB; the API key is a
 * wp-config.php constant (docs/DEV-RULES.md: secrets never in the DB).
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Notifications;

final class SmsSettings {

	private const SECTION = 'ws_sms';

	public static function register(): void {
		add_filter( 'woocommerce_get_sections_advanced', array( self::class, 'section' ) );
		add_filter( 'woocommerce_get_settings_advanced', array( self::class, 'settings' ), 10, 2 );
	}

	/**
	 * Add the section tab.
	 *
	 * @param array<string, string> $sections Sections.
	 * @return array<string, string>
	 */
	public static function section( $sections ): array {
		$sections                  = (array) $sections;
		$sections[ self::SECTION ] = __( 'پیامک', 'woodshop-core' );
		return $sections;
	}

	/**
	 * Section fields.
	 *
	 * @param array<int, array<string, mixed>> $settings Settings.
	 * @param string                           $section  Current section.
	 * @return array<int, array<string, mixed>>
	 */
	public static function settings( $settings, $section ): array {
		if ( self::SECTION !== $section ) {
			return (array) $settings;
		}
		$ready = OrderSms::gateway()->ready();
		$out   = array(
			array(
				'type'  => 'title',
				'id'    => 'ws_sms_title',
				'title' => __( 'پیامک سفارش (ملی‌پیامک، خط خدماتی اشتراکی)', 'woodshop-core' ),
				'desc'  => $ready
					? __( 'کلید API در wp-config.php پیدا شد.', 'woodshop-core' )
					: __( 'کلید API تعریف نشده است. در wp-config.php بنویسید: define( \'WS_MELIPAYAMAK_API_KEY\', \'…\' );', 'woodshop-core' ),
			),
			array(
				'type'    => 'checkbox',
				'id'      => 'ws_sms_enabled',
				'title'   => __( 'ارسال پیامک', 'woodshop-core' ),
				'desc'    => __( 'پیامک‌های سفارش برای مشتری فرستاده شوند (بین ساعت ۲۲ تا ۸ صبح در صف می‌مانند).', 'woodshop-core' ),
				'default' => 'no',
			),
		);
		foreach ( SmsRules::EVENTS as $event => $label ) {
			$vars = array();
			foreach ( SmsRules::ARGS[ $event ] as $i => $name ) {
				$vars[] = '{' . $i . '} = ' . self::var_label( $name );
			}
			$out[] = array(
				'type'              => 'number',
				'id'                => 'ws_sms_body_' . $event,
				'title'             => $label,
				/* translators: %s: list of template variables */
				'desc'              => sprintf( __( 'کد الگو (bodyId) در پنل. متغیرها: %s', 'woodshop-core' ), implode( '، ', $vars ) ),
				'default'           => '',
				'custom_attributes' => array( 'min' => '0' ),
			);
		}
		$out[] = array(
			'type' => 'sectionend',
			'id'   => 'ws_sms_title',
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$result = isset( $_GET['ws_tg'] ) ? sanitize_key( wp_unslash( $_GET['ws_tg'] ) ) : '';
		$out[]  = array(
			'type'  => 'title',
			'id'    => 'ws_tg_title',
			'title' => __( 'پیام سفارش‌ها در بات بله', 'woodshop-core' ),
			'desc'  => esc_html( Telegram::status() )
				. ( 'ok' === $result ? '<br><strong>' . esc_html__( 'پیام آزمایشی فرستاده شد.', 'woodshop-core' ) . '</strong>' : '' )
				. ( 'fail' === $result ? '<br><strong>' . esc_html__( 'پیام فرستاده نشد؛ خطا بالا نوشته شده.', 'woodshop-core' ) . '</strong>' : '' )
				. ( 'nochat' === $result ? '<br><strong>' . esc_html__( 'پیامی از شما در بات پیدا نشد. اول در بله به بات خودتان پیام بدهید.', 'woodshop-core' ) . '</strong>' : '' )
				. '<br><a class="button button-primary" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ws_bot_connect' ), 'ws_bot_connect' ) ) . '">' . esc_html__( 'اتصال به بات', 'woodshop-core' ) . '</a> '
				. '<a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ws_telegram_test' ), 'ws_telegram_test' ) ) . '">' . esc_html__( 'ارسال پیام آزمایشی', 'woodshop-core' ) . '</a>',
		);
		$out[]  = array(
			'type' => 'sectionend',
			'id'   => 'ws_tg_title',
		);
		return $out;
	}

	private static function var_label( string $name ): string {
		$labels = array(
			'name'     => __( 'نام مشتری', 'woodshop-core' ),
			'order_no' => __( 'شماره سفارش', 'woodshop-core' ),
			'amount'   => __( 'مبلغ', 'woodshop-core' ),
			'carrier'  => __( 'روش ارسال', 'woodshop-core' ),
			'tracking' => __( 'کد رهگیری', 'woodshop-core' ),
		);
		return $labels[ $name ] ?? $name;
	}
}
