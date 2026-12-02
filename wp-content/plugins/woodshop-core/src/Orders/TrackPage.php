<?php
/**
 * Order tracking for guests (FR-1.8): `[ws_order_track]` on the /track/
 * page. The customer types the order number and the mobile used at
 * checkout; both must match. Shows a step bar (TrackingRules::STEPS), the
 * carrier and tracking code, and the items. Five tries per 10 minutes per IP.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Orders;

use WC_Order;
use Woodshop\Core\Checkout\CheckoutRules;
use Woodshop\Core\Support\Digits;

final class TrackPage {

	private const MAX_TRIES = 5;

	public static function register(): void {
		add_shortcode( 'ws_order_track', array( self::class, 'render' ) );
		// Never cache answers that contain an order.
		add_action(
			'template_redirect',
			static function (): void {
				if ( isset( $_POST['ws_track_no'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read-only lookup, rate limited.
					nocache_headers();
					if ( ! defined( 'DONOTCACHEPAGE' ) ) {
						define( 'DONOTCACHEPAGE', true );
					}
				}
			}
		);
	}

	private static function ip_key(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return 'ws_track_' . md5( $ip );
	}

	/**
	 * Find the order, or an error message.
	 *
	 * @param string $no     Order number.
	 * @param string $mobile Mobile.
	 * @return WC_Order|string
	 */
	private static function lookup( string $no, string $mobile ) {
		$tries = (int) get_transient( self::ip_key() );
		if ( $tries >= self::MAX_TRIES ) {
			return __( 'تعداد تلاش‌ها زیاد شد. ده دقیقه‌ی دیگر دوباره امتحان کنید.', 'woodshop-core' );
		}
		$no     = TrackingRules::clean_order_no( $no );
		$mobile = CheckoutRules::normalize_mobile( $mobile ) ?? '';
		$order  = '' !== $no ? wc_get_order( (int) $no ) : null;
		if ( $order instanceof WC_Order && '' !== $mobile && CheckoutRules::normalize_mobile( (string) $order->get_billing_phone() ) === $mobile ) {
			return $order;
		}
		set_transient( self::ip_key(), $tries + 1, 10 * MINUTE_IN_SECONDS );
		return __( 'سفارشی با این شماره و موبایل پیدا نشد. شماره‌ی سفارش را از پیامک یا ایمیل ثبت سفارش بردارید.', 'woodshop-core' );
	}

	public static function render(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- read-only lookup, rate limited.
		$no     = isset( $_POST['ws_track_no'] ) ? sanitize_text_field( wp_unslash( $_POST['ws_track_no'] ) ) : '';
		$mobile = isset( $_POST['ws_track_mobile'] ) ? sanitize_text_field( wp_unslash( $_POST['ws_track_mobile'] ) ) : '';
		// phpcs:enable
		$result = '' !== $no ? self::lookup( $no, $mobile ) : null;

		ob_start();
		?>
<div class="ws-track">
	<form class="ws-track__form" method="post" action="">
		<p><label for="ws-track-no"><?php esc_html_e( 'شماره‌ی سفارش', 'woodshop-core' ); ?></label>
		<input id="ws-track-no" name="ws_track_no" type="text" inputmode="numeric" autocomplete="off" required value="<?php echo esc_attr( $no ); ?>"></p>
		<p><label for="ws-track-mobile"><?php esc_html_e( 'شماره‌ی موبایل', 'woodshop-core' ); ?></label>
		<input id="ws-track-mobile" name="ws_track_mobile" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" placeholder="09xxxxxxxxx" required value="<?php echo esc_attr( $mobile ); ?>"></p>
		<button type="submit" class="button"><?php esc_html_e( 'پیگیری سفارش', 'woodshop-core' ); ?></button>
	</form>
		<?php
		if ( is_string( $result ) ) {
			echo '<p class="ws-track__error" role="alert">' . esc_html( $result ) . '</p>';
		} elseif ( $result instanceof WC_Order ) {
			self::print_order( $result );
		}
		echo '</div>';
		return (string) ob_get_clean();
	}

	private static function print_order( WC_Order $order ): void {
		$step = TrackingRules::step( $order->get_status() );
		printf(
			'<h2 class="ws-track__title">%1$s %2$s</h2><p class="ws-track__meta">%3$s · %4$s</p>',
			esc_html__( 'سفارش', 'woodshop-core' ),
			esc_html( Digits::persian( (string) $order->get_order_number() ) ),
			esc_html( Digits::persian( wc_format_datetime( $order->get_date_created() ) ) ),
			esc_html( wc_get_order_status_name( $order->get_status() ) )
		);
		if ( $step < 0 ) {
			echo '<p class="ws-track__error">' . esc_html__( 'این سفارش لغو یا ناموفق شده است. برای پیگیری با ما تماس بگیرید.', 'woodshop-core' ) . '</p>';
		} else {
			echo '<ol class="ws-track__steps">';
			foreach ( TrackingRules::STEPS as $i => $label ) {
				$cls = $i < $step ? 'is-done' : ( $i === $step ? 'is-current' : '' );
				printf( '<li class="%1$s"%3$s><span>%2$s</span></li>', esc_attr( $cls ), esc_html( $label ), $i === $step ? ' aria-current="step"' : '' );
			}
			echo '</ol>';
		}
		$code = (string) $order->get_meta( ShippingTracking::META_CODE );
		if ( '' !== $code ) {
			$carrier = TrackingRules::CARRIERS[ TrackingRules::carrier( (string) $order->get_meta( ShippingTracking::META_CARRIER ) ) ];
			printf(
				'<p class="ws-track__code">%1$s: <b>%2$s</b> · %3$s: <code class="ws-track__no" dir="ltr">%4$s</code></p>',
				esc_html__( 'ارسال با', 'woodshop-core' ),
				esc_html( $carrier ),
				esc_html__( 'کد رهگیری', 'woodshop-core' ),
				esc_html( $code )
			);
			if ( 'post' === TrackingRules::carrier( (string) $order->get_meta( ShippingTracking::META_CARRIER ) ) ) {
				echo '<p><a href="https://tracking.post.ir/" target="_blank" rel="noopener">' . esc_html__( 'پیگیری مرسوله در سایت پست', 'woodshop-core' ) . '</a></p>';
			}
		}
		echo '<ul class="ws-track__items">';
		foreach ( $order->get_items() as $item ) {
			printf( '<li>%1$s × %2$s</li>', esc_html( $item->get_name() ), esc_html( Digits::persian( (string) $item->get_quantity() ) ) );
		}
		echo '</ul>';
	}
}
