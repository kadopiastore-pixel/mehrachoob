<?php
/**
 * Store-credit wallet (owner 1405/09/16): 3 % cashback on cash payments,
 * wheel prizes and refunds as credit lots that expire after 90 days; the
 * customer can pay any part of an order, up to all of it, from the wallet.
 * Rules: WalletRules. Ledger table: {prefix}ws_wallet (one row per credit lot
 * or debit; credits keep a `remaining` amount).
 *
 * The wallet belongs to a customer account, so only logged-in customers earn
 * and spend it.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Loyalty;

use WC_Order;
use Woodshop\Core\Support\Digits;

final class Wallet {

	public const TABLE    = 'ws_wallet';
	public const ENDPOINT = 'wallet';
	/** Payment methods that count as cash (no installments). */
	public const OPTION_CASH    = 'ws_wallet_cash_gateways';
	public const DEFAULT_CASH   = array( 'ws_card_transfer', 'gateland' );
	private const SESSION_KEY   = 'ws_use_wallet';
	private const META_CASHBACK = '_ws_wallet_cashback';
	private const META_USED     = '_ws_wallet_used';
	private const META_BACK     = '_ws_wallet_returned';

	public static function register(): void {
		add_action( 'woocommerce_order_status_changed', array( self::class, 'on_status' ), 30, 3 );
		add_action( 'woocommerce_cart_calculate_fees', array( self::class, 'apply_fee' ), 99 );
		add_action( 'woocommerce_checkout_update_order_review', array( self::class, 'read_choice' ) );
		add_action( 'woocommerce_review_order_before_payment', array( self::class, 'checkout_box' ) );
		add_action( 'woocommerce_checkout_order_created', array( self::class, 'spend_for_order' ) );
		// Block checkout / Store API orders carry the same fee: take the wallet there too.
		add_action( 'woocommerce_store_api_checkout_order_processed', array( self::class, 'spend_for_order' ) );
		add_action( 'woocommerce_after_checkout_validation', array( self::class, 'validate' ), 20, 2 );
		add_action( 'init', static fn() => add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES ) );
		add_filter( 'woocommerce_get_query_vars', static fn( $v ) => $v + array( self::ENDPOINT => self::ENDPOINT ) );
		add_filter( 'woocommerce_account_menu_items', array( self::class, 'menu' ), 30 );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( self::class, 'account_page' ) );
		// New account pages (wallet, wheel): refresh permalinks once after an update.
		add_action(
			'init',
			static function (): void {
				if ( '2' !== get_option( 'ws_loyalty_rules' ) ) {
					flush_rewrite_rules( false );
					update_option( 'ws_loyalty_rules', '2', false );
				}
			},
			99
		);
	}

	/**
	 * Ledger table name.
	 */
	private static function table(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Credit lots of a user.
	 *
	 * @param int $user_id User.
	 * @return list<array{id:int, remaining:int, expires:int}>
	 */
	public static function lots( int $user_id ): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- own ledger table.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, remaining, expires_at FROM {$table} WHERE user_id = %d AND amount > 0 AND remaining > 0", $user_id ), ARRAY_A );
		return array_map(
			static fn( $r ) => array(
				'id'        => (int) $r['id'],
				'remaining' => (int) $r['remaining'],
				'expires'   => (int) strtotime( (string) $r['expires_at'] . ' UTC' ),
			),
			$rows
		);
	}

	public static function balance( int $user_id ): int {
		return $user_id ? WalletRules::balance( self::lots( $user_id ), time() ) : 0;
	}

	/**
	 * Add a credit lot. Returns its id.
	 *
	 * @param int    $user_id  User.
	 * @param int    $amount   Toman.
	 * @param string $kind     cashback|prize|refund|manual.
	 * @param int    $order_id Related order.
	 * @param string $note     Short note.
	 */
	public static function credit( int $user_id, int $amount, string $kind, int $order_id, string $note ): int {
		global $wpdb;
		if ( $user_id <= 0 || $amount <= 0 ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own ledger table.
		$wpdb->insert(
			self::table(),
			array(
				'user_id'    => $user_id,
				'kind'       => $kind,
				'amount'     => $amount,
				'remaining'  => $amount,
				'order_id'   => $order_id ? $order_id : null,
				'note'       => mb_substr( $note, 0, 190 ),
				'expires_at' => gmdate( 'Y-m-d H:i:s', WalletRules::expires_at( time() ) ),
				'created_at' => current_time( 'mysql', true ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Spend from the wallet, soonest expiry first. Returns what was taken.
	 *
	 * @param int    $user_id  User.
	 * @param int    $amount   Toman.
	 * @param string $kind     spend|reverse.
	 * @param int    $order_id Related order.
	 * @param string $note     Short note.
	 */
	public static function debit( int $user_id, int $amount, string $kind, int $order_id, string $note ): int {
		global $wpdb;
		$alloc = WalletRules::allocate( self::lots( $user_id ), $amount, time() );
		$taken = 0;
		foreach ( $alloc['take'] as $lot_id => $t ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- own ledger table; guarded so a lot never goes below zero.
			$ok = $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET remaining = remaining - %d WHERE id = %d AND remaining >= %d', $t, $lot_id, $t ) );
			if ( ! $ok ) {
				continue;
			}
			$taken += $t;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own ledger table.
			$wpdb->insert(
				self::table(),
				array(
					'user_id'    => $user_id,
					'kind'       => $kind,
					'amount'     => -$t,
					'remaining'  => 0,
					'order_id'   => $order_id ? $order_id : null,
					'lot_id'     => $lot_id,
					'note'       => mb_substr( $note, 0, 190 ),
					'created_at' => current_time( 'mysql', true ),
				)
			);
		}
		return $taken;
	}

	/* ---- Cashback, refunds ---- */

	/**
	 * Payment methods that earn cashback.
	 *
	 * @return list<string>
	 */
	public static function cash_gateways(): array {
		$v = get_option( self::OPTION_CASH, self::DEFAULT_CASH );
		return is_array( $v ) ? array_values( array_map( 'strval', $v ) ) : self::DEFAULT_CASH;
	}

	/**
	 * Products total after coupons, whole toman.
	 *
	 * @param WC_Order $order Order.
	 */
	private static function items_total( WC_Order $order ): int {
		$sum = 0;
		foreach ( $order->get_items() as $item ) {
			$sum += (int) round( (float) $item->get_total() );
		}
		return $sum;
	}

	/**
	 * Cashback once a cash payment is confirmed; give it back when the
	 * order is cancelled, refunded or failed; return wallet money spent on
	 * an order that did not go through.
	 *
	 * @param int    $order_id Order.
	 * @param string $from     Old status.
	 * @param string $to       New status.
	 */
	public static function on_status( $order_id, $from, $to ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || ! $order->get_customer_id() ) {
			return;
		}
		$user = $order->get_customer_id();
		$paid = in_array( $to, array( 'processing', 'completed', 'shipped' ), true );
		if ( $paid && '' === (string) $order->get_meta( self::META_CASHBACK ) && in_array( $order->get_payment_method(), self::cash_gateways(), true ) ) {
			$amount = WalletRules::cashback( self::items_total( $order ), (int) $order->get_meta( self::META_USED ) );
			$lot    = self::credit( $user, $amount, 'cashback', $order->get_id(), sprintf( 'کش‌بک ۳٪ سفارش %s', $order->get_order_number() ) );
			$order->update_meta_data( self::META_CASHBACK, $lot ? $lot . ':' . $amount : '0:0' );
			if ( $lot ) {
				/* translators: %s: amount */
				$order->add_order_note( sprintf( __( 'کش‌بک %s تومان به کیف پول مشتری اضافه شد.', 'woodshop-core' ), Digits::persian( number_format( $amount ) ) ) );
			}
			$order->save();
		}
		if ( ! in_array( $to, array( 'cancelled', 'refunded', 'failed' ), true ) ) {
			return;
		}
		// Take the cashback back.
		$cb = (string) $order->get_meta( self::META_CASHBACK );
		if ( '' !== $cb && ! str_ends_with( $cb, ':back' ) ) {
			$amount = (int) ( explode( ':', $cb )[1] ?? 0 );
			if ( $amount > 0 ) {
				self::debit( $user, $amount, 'reverse', $order->get_id(), sprintf( 'برگشت کش‌بک سفارش %s', $order->get_order_number() ) );
			}
			$order->update_meta_data( self::META_CASHBACK, $cb . ':back' );
		}
		// Give back what was paid from the wallet.
		$used = (int) $order->get_meta( self::META_USED );
		if ( $used > 0 && '' === (string) $order->get_meta( self::META_BACK ) ) {
			self::credit( $user, $used, 'refund', $order->get_id(), sprintf( 'بازگشت اعتبار سفارش %s', $order->get_order_number() ) );
			$order->update_meta_data( self::META_BACK, (string) $used );
			/* translators: %s: amount */
			$order->add_order_note( sprintf( __( '%s تومان اعتبار به کیف پول مشتری برگشت.', 'woodshop-core' ), Digits::persian( number_format( $used ) ) ) );
		}
		$order->save();
	}

	/* ---- Checkout ---- */

	/**
	 * The «use my wallet» tick box comes with every order review update.
	 *
	 * @param string $post_data Serialized checkout form.
	 */
	public static function read_choice( $post_data ): void {
		parse_str( (string) $post_data, $data );
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( self::SESSION_KEY, ! empty( $data['ws_use_wallet'] ) ? 1 : 0 );
		}
	}

	/**
	 * Negative fee «پرداخت از کیف پول», up to the order total.
	 *
	 * @param \WC_Cart $cart Cart.
	 */
	public static function apply_fee( $cart ): void {
		if ( ! $cart instanceof \WC_Cart || ! is_user_logged_in() || ! WC()->session || ! WC()->session->get( self::SESSION_KEY ) ) {
			return;
		}
		$balance = self::balance( get_current_user_id() );
		$fees    = 0;
		foreach ( $cart->get_fees() as $fee ) {
			$fees += (int) round( (float) $fee->amount );
		}
		$total = (int) round( (float) $cart->get_subtotal() - (float) $cart->get_discount_total() + (float) $cart->get_shipping_total() ) + $fees;
		$use   = WalletRules::use_amount( $balance, $total );
		if ( $use > 0 ) {
			$cart->add_fee( __( 'پرداخت از کیف پول', 'woodshop-core' ), -$use, false );
		}
	}

	/** Wallet amount on the current cart (the negative fee). */
	private static function cart_use(): int {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return 0;
		}
		foreach ( WC()->cart->get_fees() as $fee ) {
			if ( __( 'پرداخت از کیف پول', 'woodshop-core' ) === $fee->name ) {
				return (int) round( - (float) $fee->amount );
			}
		}
		return 0;
	}

	/** Tick box above the payment methods. */
	public static function checkout_box(): void {
		if ( ! is_user_logged_in() ) {
			printf(
				'<p class="ws-wallet-note">%s</p>',
				esc_html__( 'با ورود به حساب کاربری، ۳٪ مبلغ خریدهای نقدی به کیف پولتان برمی‌گردد.', 'woodshop-core' )
			);
			return;
		}
		$balance = self::balance( get_current_user_id() );
		if ( $balance <= 0 ) {
			printf( '<p class="ws-wallet-note">%s</p>', esc_html__( 'با پرداخت نقدی، ۳٪ مبلغ این خرید به کیف پولتان برمی‌گردد.', 'woodshop-core' ) );
			return;
		}
		$on = WC()->session && WC()->session->get( self::SESSION_KEY );
		printf(
			'<label class="ws-wallet-use"><input type="checkbox" name="ws_use_wallet" value="1" %1$s onchange="jQuery(document.body).trigger(\'update_checkout\')"> <span>%2$s <b>%3$s</b></span></label>',
			checked( $on, true, false ),
			esc_html__( 'پرداخت از کیف پول، موجودی:', 'woodshop-core' ),
			esc_html( Digits::persian( number_format( $balance ) ) . ' تومان' )
		);
	}

	/**
	 * The balance must still cover the wallet part when the order is placed.
	 *
	 * @param array     $data   Posted data.
	 * @param \WP_Error $errors Errors.
	 */
	public static function validate( $data, $errors ): void {
		$use = self::cart_use();
		if ( $use > 0 && $use > self::balance( get_current_user_id() ) ) {
			$errors->add( 'ws_wallet', __( 'موجودی کیف پول تغییر کرده است. صفحه را دوباره بارگذاری کنید.', 'woodshop-core' ) );
		}
	}

	/**
	 * Take the wallet part when the order is created.
	 *
	 * @param WC_Order $order Order.
	 * @throws \Exception When the wallet no longer covers its part (stops the payment).
	 */
	public static function spend_for_order( $order ): void {
		if ( ! $order instanceof WC_Order || ! $order->get_customer_id() ) {
			return;
		}
		$use = 0;
		foreach ( $order->get_fees() as $fee ) {
			if ( __( 'پرداخت از کیف پول', 'woodshop-core' ) === $fee->get_name() ) {
				$use += (int) round( - (float) $fee->get_total() );
			}
		}
		// Once per order: a second hook (classic + Store API) must not take it twice.
		if ( $use <= 0 || '' !== (string) $order->get_meta( self::META_USED ) ) {
			return;
		}
		$taken = self::debit( $order->get_customer_id(), $use, 'spend', $order->get_id(), sprintf( 'خرید سفارش %s', $order->get_order_number() ) );
		$order->update_meta_data( self::META_USED, (string) $taken );
		if ( WC()->session ) {
			WC()->session->set( self::SESSION_KEY, 0 );
		}
		if ( ! WalletRules::fully_paid( $use, $taken ) ) {
			// Two checkouts spent the same credit at once: the discount is not covered.
			// Fail the order (on_status gives back what was taken) and stop the payment.
			$order->add_order_note( sprintf( 'کیف پول کافی نبود (لازم: %1$s، برداشت‌شده: %2$s). سفارش ناموفق شد.', number_format( $use ), number_format( $taken ) ) );
			$order->save();
			$order->update_status( 'failed' );
			throw new \Exception( esc_html__( 'موجودی کیف پول تغییر کرده است. صفحه را دوباره بارگذاری کنید.', 'woodshop-core' ) );
		}
		/* translators: %s: amount */
		$order->add_order_note( sprintf( __( '%s تومان از کیف پول مشتری پرداخت شد.', 'woodshop-core' ), Digits::persian( number_format( $taken ) ) ) );
		$order->save();
	}

	/* ---- My account ---- */

	/**
	 * «کیف پول» after «سفارش‌ها».
	 *
	 * @param array<string, string> $items Menu.
	 * @return array<string, string>
	 */
	public static function menu( $items ): array {
		$out = array();
		foreach ( (array) $items as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'orders' === $key ) {
				$out[ self::ENDPOINT ] = __( 'کیف پول', 'woodshop-core' );
			}
		}
		$out[ self::ENDPOINT ] ??= __( 'کیف پول', 'woodshop-core' );
		return $out;
	}

	public static function account_page(): void {
		global $wpdb;
		$user  = get_current_user_id();
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- own ledger table.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT kind, amount, remaining, note, expires_at, created_at FROM {$table} WHERE user_id = %d ORDER BY id DESC LIMIT 50", $user ), ARRAY_A );
		$fmt  = static fn( $mysql ) => Digits::persian( wp_date( 'Y/m/d', (int) strtotime( $mysql . ' UTC' ) ) );
		echo '<div class="ws-wallet">';
		printf(
			'<div class="ws-wallet__balance"><span>%1$s</span><strong>%2$s <small>%3$s</small></strong><p>%4$s</p></div>',
			esc_html__( 'موجودی کیف پول', 'woodshop-core' ),
			esc_html( Digits::persian( number_format( self::balance( $user ) ) ) ),
			esc_html__( 'تومان', 'woodshop-core' ),
			esc_html__( 'با هر خرید نقدی ۳٪ مبلغ به کیف پول برمی‌گردد. هر اعتبار تا ۳ ماه قابل استفاده است و در صفحه‌ی پرداخت می‌توانید با آن کل یا بخشی از سفارش را بپردازید.', 'woodshop-core' )
		);
		if ( ! $rows ) {
			echo '<p class="ws-wallet__empty">' . esc_html__( 'هنوز تراکنشی ندارید.', 'woodshop-core' ) . '</p></div>';
			return;
		}
		echo '<table class="ws-wallet__list shop_table"><thead><tr><th>' . esc_html__( 'تاریخ', 'woodshop-core' ) . '</th><th>' . esc_html__( 'شرح', 'woodshop-core' ) . '</th><th>' . esc_html__( 'مبلغ (تومان)', 'woodshop-core' ) . '</th><th>' . esc_html__( 'اعتبار تا', 'woodshop-core' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$amount = (int) $r['amount'];
			$credit = $amount > 0;
			$until  = $credit && $r['expires_at'] ? ( (int) $r['remaining'] > 0 ? $fmt( (string) $r['expires_at'] ) : __( 'خرج شد', 'woodshop-core' ) ) : '—';
			printf(
				'<tr class="%1$s"><td>%2$s</td><td>%3$s</td><td dir="ltr">%4$s</td><td>%5$s</td></tr>',
				$credit ? 'is-in' : 'is-out',
				esc_html( $fmt( (string) $r['created_at'] ) ),
				esc_html( (string) $r['note'] ),
				esc_html( ( $credit ? '+' : '−' ) . Digits::persian( number_format( abs( $amount ) ) ) ),
				esc_html( $until )
			);
		}
		echo '</tbody></table></div>';
	}
}
