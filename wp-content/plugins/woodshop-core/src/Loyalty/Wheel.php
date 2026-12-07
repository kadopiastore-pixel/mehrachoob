<?php
/**
 * Lucky wheel (owner 1405/09/16): every order paid through an installment
 * gateway gives the customer one spin. The customer spins in «حساب کاربری ›
 * گردونه‌ی شانس»; the server picks the prize (WheelRules, owner's prizes and
 * chances) and the prize stays listed in the profile:
 *  - wallet: credit in the wallet (Wallet::credit, 90 days);
 *  - percent / freeship: a one-time code that only this customer can use
 *    (90 days);
 *  - gift: shown in the profile and noted on the order for the team;
 *  - none: «پوچ».
 *
 * Settings: WooCommerce › پیکربندی › پیشرفته › گردونه‌ی شانس.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Loyalty;

use WC_Order;
use Woodshop\Core\Support\Digits;

final class Wheel {

	public const TABLE           = 'ws_wheel_spins';
	public const ENDPOINT        = 'lucky-wheel';
	public const OPTION_ON       = 'ws_wheel_enabled';
	public const OPTION_GATEWAYS = 'ws_wheel_gateways';
	public const OPTION_PRIZES   = 'ws_wheel_prizes';
	private const SECTION        = 'ws_wheel';
	private const META_COUPON    = '_ws_wheel_user';

	public static function register(): void {
		add_action( 'woocommerce_order_status_changed', array( self::class, 'on_status' ), 30, 3 );
		add_action( 'init', static fn() => add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES ) );
		add_filter( 'woocommerce_get_query_vars', static fn( $v ) => $v + array( self::ENDPOINT => self::ENDPOINT ) );
		add_filter( 'woocommerce_account_menu_items', array( self::class, 'menu' ), 31 );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( self::class, 'account_page' ) );
		add_action( 'wp_ajax_ws_wheel_spin', array( self::class, 'spin' ) );
		add_filter( 'woocommerce_coupon_is_valid', array( self::class, 'own_coupon_only' ), 10, 2 );
		add_filter( 'woocommerce_get_sections_advanced', array( self::class, 'section' ) );
		add_filter( 'woocommerce_get_settings_advanced', array( self::class, 'settings' ), 10, 2 );
	}

	private static function table(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * The owner's prizes.
	 *
	 * @return list<array{label:string, type:string, value:int, weight:int}>
	 */
	public static function prizes(): array {
		return WheelRules::parse( (string) get_option( self::OPTION_PRIZES, '' ) )['prizes'];
	}

	private static function active(): bool {
		return 'yes' === get_option( self::OPTION_ON, 'no' ) && WheelRules::total_weight( self::prizes() ) > 0;
	}

	/**
	 * One spin per order paid through an installment gateway.
	 *
	 * @param int    $order_id Order.
	 * @param string $from     Old status.
	 * @param string $to       New status.
	 */
	public static function on_status( $order_id, $from, $to ): void {
		global $wpdb;
		if ( ! in_array( $to, array( 'processing', 'completed', 'shipped' ), true ) || ! self::active() ) {
			return;
		}
		$order    = wc_get_order( $order_id );
		$gateways = (array) get_option( self::OPTION_GATEWAYS, array() );
		if ( ! $order instanceof WC_Order || ! $order->get_customer_id() || ! in_array( $order->get_payment_method(), $gateways, true ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; UNIQUE(order_id) keeps it to one spin.
		$ok = $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO ' . self::table() . ' (user_id, order_id, status, created_at) VALUES (%d, %d, %s, %s)', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- prefixed table name.
				$order->get_customer_id(),
				$order->get_id(),
				'ready',
				current_time( 'mysql', true )
			)
		);
		if ( $ok ) {
			$order->add_order_note( __( 'یک فرصت گردونه‌ی شانس به مشتری داده شد.', 'woodshop-core' ) );
		}
	}

	/**
	 * AJAX: spin once. The server picks and gives the prize.
	 */
	public static function spin(): void {
		global $wpdb;
		check_ajax_referer( 'ws_wheel_spin' );
		$user = get_current_user_id();
		$all  = self::prizes();
		$sum  = WheelRules::total_weight( $all );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- own table.
		$spin = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . " WHERE user_id = %d AND status = 'ready' ORDER BY id LIMIT 1", $user ), ARRAY_A );
		if ( ! $user || ! $spin || $sum <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'فرصت چرخاندن ندارید.', 'woodshop-core' ) ) );
		}
		// Claim the spin first, so a double click cannot spin twice.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- own table.
		$claimed = $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . " SET status = 'spinning' WHERE id = %d AND status = 'ready'", (int) $spin['id'] ) );
		if ( ! $claimed ) {
			wp_send_json_error( array( 'message' => __( 'فرصت چرخاندن ندارید.', 'woodshop-core' ) ) );
		}
		$index = WheelRules::pick( $all, random_int( 0, $sum - 1 ) );
		$prize = $all[ $index ];
		$code  = self::deliver( $prize, $user, (int) $spin['order_id'] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$wpdb->update(
			self::table(),
			array(
				'status'      => 'done',
				'prize_label' => $prize['label'],
				'prize_type'  => $prize['type'],
				'prize_value' => $prize['value'],
				'coupon_code' => $code ? $code : null,
				'spun_at'     => current_time( 'mysql', true ),
			),
			array( 'id' => (int) $spin['id'] )
		);
		wp_send_json_success(
			array(
				'index'   => $index,
				'label'   => $prize['label'],
				'type'    => $prize['type'],
				'code'    => $code,
				'message' => self::message( $prize, $code ),
			)
		);
	}

	/**
	 * Give the prize. Returns the coupon code, if any.
	 *
	 * @param array $prize    Prize.
	 * @param int   $user     User.
	 * @param int   $order_id Order that earned the spin.
	 */
	private static function deliver( array $prize, int $user, int $order_id ): string {
		$order = wc_get_order( $order_id );
		if ( 'wallet' === $prize['type'] ) {
			Wallet::credit( $user, (int) $prize['value'], 'prize', $order_id, 'جایزه‌ی گردونه: ' . $prize['label'] );
		}
		$code = '';
		if ( in_array( $prize['type'], array( 'percent', 'freeship' ), true ) ) {
			$code   = 'WHEEL' . strtoupper( substr( bin2hex( random_bytes( 4 ) ), 0, 6 ) );
			$coupon = new \WC_Coupon();
			$coupon->set_code( $code );
			$coupon->set_discount_type( 'percent' );
			$coupon->set_amount( 'percent' === $prize['type'] ? (int) $prize['value'] : 0 );
			$coupon->set_free_shipping( 'freeship' === $prize['type'] );
			$coupon->set_usage_limit( 1 );
			$coupon->set_individual_use( true );
			$coupon->set_date_expires( WalletRules::expires_at( time() ) );
			$coupon->set_description( 'جایزه‌ی گردونه‌ی شانس — ' . $prize['label'] );
			$coupon->update_meta_data( self::META_COUPON, (string) $user );
			$coupon->save();
		}
		if ( $order instanceof WC_Order ) {
			/* translators: %s: prize */
			$order->add_order_note( sprintf( __( 'جایزه‌ی گردونه‌ی شانس: %s', 'woodshop-core' ), $prize['label'] . ( $code ? " ($code)" : '' ) ) );
		}
		return $code;
	}

	private static function message( array $prize, string $code ): string {
		switch ( $prize['type'] ) {
			case 'none':
				return __( 'این بار پوچ شد. با خرید بعدی دوباره شانس‌تان را امتحان کنید.', 'woodshop-core' );
			case 'wallet':
				/* translators: %s: amount */
				return sprintf( __( 'تبریک! %s تومان به کیف پولتان اضافه شد.', 'woodshop-core' ), Digits::persian( number_format( (int) $prize['value'] ) ) );
			case 'gift':
				/* translators: %s: gift */
				return sprintf( __( 'تبریک! «%s» با سفارش بعدی‌تان فرستاده می‌شود.', 'woodshop-core' ), $prize['label'] );
		}
		/* translators: 1: prize, 2: code */
		return sprintf( __( 'تبریک! %1$s — کد شما: %2$s (تا ۳ ماه، یک بار)', 'woodshop-core' ), $prize['label'], $code );
	}

	/**
	 * Wheel codes work only for the customer who won them.
	 *
	 * @param bool       $valid  Valid so far.
	 * @param \WC_Coupon $coupon Coupon.
	 * @throws \Exception When someone else uses it.
	 */
	public static function own_coupon_only( $valid, $coupon ) {
		if ( ! $valid || ! $coupon instanceof \WC_Coupon ) {
			return $valid;
		}
		$owner = (int) $coupon->get_meta( self::META_COUPON );
		if ( $owner && get_current_user_id() !== $owner ) {
			throw new \Exception( esc_html__( 'این کد مخصوص حساب دیگری است.', 'woodshop-core' ) );
		}
		return $valid;
	}

	/* ---- My account ---- */

	/**
	 * Menu item, after «کیف پول».
	 *
	 * @param array<string, string> $items Menu.
	 * @return array<string, string>
	 */
	public static function menu( $items ): array {
		$out = array();
		foreach ( (array) $items as $key => $label ) {
			$out[ $key ] = $label;
			if ( Wallet::ENDPOINT === $key ) {
				$out[ self::ENDPOINT ] = __( 'گردونه‌ی شانس', 'woodshop-core' );
			}
		}
		$out[ self::ENDPOINT ] ??= __( 'گردونه‌ی شانس', 'woodshop-core' );
		return $out;
	}

	public static function account_page(): void {
		global $wpdb;
		$user = get_current_user_id();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- own table.
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE user_id = %d ORDER BY id DESC LIMIT 50', $user ), ARRAY_A );
		$ready  = count( array_filter( $rows, static fn( $r ) => 'ready' === $r['status'] ) );
		$prizes = self::prizes();
		echo '<div class="ws-wheel">';
		if ( $ready && $prizes && self::active() ) {
			$n     = count( $prizes );
			$slice = 360 / $n;
			$segs  = '';
			foreach ( $prizes as $i => $p ) {
				$a0    = deg2rad( $i * $slice - 90 );
				$a1    = deg2rad( ( $i + 1 ) * $slice - 90 );
				$mid   = deg2rad( ( $i + 0.5 ) * $slice - 90 );
				$segs .= sprintf(
					'<path d="M100 100 L%1$.2f %2$.2f A100 100 0 %5$d 1 %3$.2f %4$.2f Z" class="ws-wheel__seg ws-wheel__seg--%6$d"/>',
					100 + 100 * cos( $a0 ),
					100 + 100 * sin( $a0 ),
					100 + 100 * cos( $a1 ),
					100 + 100 * sin( $a1 ),
					$slice > 180 ? 1 : 0,
					$i % 2
				);
				$segs .= sprintf(
					'<text x="%1$.2f" y="%2$.2f" transform="rotate(%3$.2f %1$.2f %2$.2f)" class="ws-wheel__txt">%4$s</text>',
					100 + 62 * cos( $mid ),
					100 + 62 * sin( $mid ),
					( $i + 0.5 ) * $slice,
					esc_html( mb_substr( $p['label'], 0, 18 ) )
				);
			}
			printf(
				'<div class="ws-wheel__stage"><div class="ws-wheel__pin" aria-hidden="true"></div><svg class="ws-wheel__disc" viewBox="0 0 200 200" data-n="%1$d" aria-hidden="true">%2$s<circle cx="100" cy="100" r="14" class="ws-wheel__hub"/></svg></div><p class="ws-wheel__count">%3$s</p><button type="button" class="button ws-wheel__go" data-nonce="%4$s" data-url="%5$s">%6$s</button><p class="ws-wheel__result" role="status"></p>',
				(int) $n,
				$segs, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- numbers and escaped labels.
				/* translators: %s: spins */
				esc_html( sprintf( __( '%s فرصت چرخاندن دارید.', 'woodshop-core' ), Digits::persian( (string) $ready ) ) ),
				esc_attr( wp_create_nonce( 'ws_wheel_spin' ) ),
				esc_url( admin_url( 'admin-ajax.php' ) ),
				esc_html__( 'بچرخان', 'woodshop-core' )
			);
			self::script();
		} else {
			echo '<p class="ws-wheel__intro">' . esc_html__( 'با هر خرید قسطی، یک بار گردونه‌ی شانس را می‌چرخانید: اعتبار کیف پول، کد تخفیف، ارسال رایگان یا یک هدیه‌ی چوبی.', 'woodshop-core' ) . '</p>';
		}
		$won = array_filter( $rows, static fn( $r ) => 'done' === $r['status'] );
		if ( $won ) {
			echo '<h3 class="ws-wheel__title">' . esc_html__( 'جایزه‌های من', 'woodshop-core' ) . '</h3><ul class="ws-wheel__prizes">';
			foreach ( $won as $r ) {
				printf(
					'<li class="ws-wheel__prize ws-wheel__prize--%1$s"><b>%2$s</b>%3$s<span>%4$s</span></li>',
					esc_attr( (string) $r['prize_type'] ),
					esc_html( (string) $r['prize_label'] ),
					$r['coupon_code'] ? ' <code class="ws-latin">' . esc_html( (string) $r['coupon_code'] ) . '</code>' : '',
					esc_html( Digits::persian( wp_date( 'Y/m/d', (int) strtotime( $r['spun_at'] . ' UTC' ) ) ) )
				);
			}
			echo '</ul>';
		}
		echo '</div>';
	}

	private static function script(): void {
		?>
<script>
(function () {
	var btn = document.querySelector('.ws-wheel__go');
	var disc = document.querySelector('.ws-wheel__disc');
	var out = document.querySelector('.ws-wheel__result');
	if (!btn || !disc) { return; }
	var turned = 0;
	btn.addEventListener('click', function () {
		btn.disabled = true;
		out.textContent = '';
		var body = new URLSearchParams({ action: 'ws_wheel_spin', _ajax_nonce: btn.dataset.nonce });
		fetch(btn.dataset.url, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); })
			.then(function (j) {
				if (!j.success) { out.textContent = (j.data && j.data.message) || ''; return; }
				var n = parseInt(disc.dataset.n, 10), slice = 360 / n;
				// The pin is at the top: bring the middle of the won slice there.
				var target = 360 - (j.data.index + 0.5) * slice;
				turned += 360 * 6 + ((target - turned % 360) + 360) % 360;
				disc.style.transform = 'rotate(' + turned + 'deg)';
				setTimeout(function () { out.textContent = j.data.message; location.hash = 'won'; setTimeout(function () { location.reload(); }, 3500); }, 5200);
			})
			.catch(function () { btn.disabled = false; });
	});
})();
</script>
		<?php
	}

	/* ---- Settings ---- */

	/**
	 * Section tab.
	 *
	 * @param array<string, string> $sections Sections.
	 * @return array<string, string>
	 */
	public static function section( $sections ): array {
		$sections                  = (array) $sections;
		$sections[ self::SECTION ] = __( 'گردونه‌ی شانس', 'woodshop-core' );
		return $sections;
	}

	/**
	 * Fields.
	 *
	 * @param array  $settings Settings.
	 * @param string $section  Section.
	 * @return array
	 */
	public static function settings( $settings, $section ): array {
		if ( self::SECTION !== $section ) {
			return (array) $settings;
		}
		$gateways = array();
		if ( function_exists( 'WC' ) ) {
			foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gw ) {
				$gateways[ $id ] = $gw->get_method_title() . ' (' . $id . ')';
			}
		}
		$parsed = WheelRules::parse( (string) get_option( self::OPTION_PRIZES, '' ) );
		$status = $parsed['errors']
			/* translators: %s: line numbers */
			? sprintf( __( 'این خط‌ها درست نیستند و نادیده گرفته می‌شوند: %s', 'woodshop-core' ), implode( '، ', $parsed['errors'] ) )
			/* translators: %s: count */
			: sprintf( __( '%s جایزه تعریف شده است.', 'woodshop-core' ), count( $parsed['prizes'] ) );
		return array(
			array(
				'type'  => 'title',
				'id'    => 'ws_wheel_title',
				'title' => __( 'گردونه‌ی شانس خریدهای قسطی', 'woodshop-core' ),
				'desc'  => __( 'هر سفارشی که با درگاه‌های قسطی پرداخت شود، یک بار چرخاندن گردونه به مشتری می‌دهد. مشتری در «حساب کاربری › گردونه‌ی شانس» می‌چرخاند و جایزه همان‌جا می‌ماند.', 'woodshop-core' ),
			),
			array(
				'type'    => 'checkbox',
				'id'      => self::OPTION_ON,
				'title'   => __( 'فعال', 'woodshop-core' ),
				'default' => 'no',
			),
			array(
				'type'    => 'multiselect',
				'id'      => self::OPTION_GATEWAYS,
				'title'   => __( 'درگاه‌های قسطی', 'woodshop-core' ),
				'options' => $gateways,
				'class'   => 'wc-enhanced-select',
				'default' => array(),
			),
			array(
				'type'              => 'textarea',
				'id'                => self::OPTION_PRIZES,
				'title'             => __( 'جایزه‌ها', 'woodshop-core' ),
				'desc'              => __( 'هر خط یک جایزه: عنوان | نوع | مقدار | وزن. نوع‌ها: wallet (اعتبار، مقدار = تومان)، percent (کد تخفیف، مقدار = درصد)، freeship (ارسال رایگان)، gift (هدیه)، none (پوچ). وزن = شانس نسبی؛ مثلاً وزن ۵ دو و نیم برابر وزن ۲ است.', 'woodshop-core' ) . ' ' . $status,
				'default'           => '',
				'css'               => 'min-height:180px;direction:rtl',
				'custom_attributes' => array( 'placeholder' => "۵۰ هزار تومان اعتبار | wallet | 50000 | 2\nکد ۱۰٪ تخفیف | percent | 10 | 3\nارسال رایگان | freeship | 0 | 3\nزیرلیوانی چوبی | gift | 0 | 1\nپوچ | none | 0 | 5" ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'ws_wheel_title',
			),
		);
	}
}
