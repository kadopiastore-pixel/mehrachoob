<?php
/**
 * Card-to-card payment flow (PRD P1 payment, N23; same receipt mechanism as
 * FR-2.6, built early): order on-hold → customer uploads the bank receipt on
 * the thank-you page or in «حساب کاربری › سفارش‌ها» → staff approve in the
 * order screen → processing (or reject with a reason → customer re-uploads).
 *
 * Order meta: `_ws_payment_receipt_id` (private file, ReceiptStore),
 * `_ws_receipt_state`, `_ws_receipt_ref`, `_ws_receipt_uploaded_at`,
 * `_ws_receipt_reject_reason`. HPOS-safe: only WC_Order getters/setters.
 * Fires `ws_receipt_uploaded` for notifications (PRD §FR-3.11 `receipt_uploaded`).
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Payments;

use WC_Order;
use WP_Post;

final class CardTransfer {

	private const META_FILE   = '_ws_payment_receipt_id';
	private const META_STATE  = '_ws_receipt_state';
	private const META_REF    = '_ws_receipt_ref';
	private const META_AT     = '_ws_receipt_uploaded_at';
	private const META_REASON = '_ws_receipt_reject_reason';

	public static function register(): void {
		add_filter( 'woocommerce_payment_gateways', array( self::class, 'add_gateway' ) );
		add_action( 'woocommerce_thankyou_' . ReceiptRules::GATEWAY_ID, array( self::class, 'render_for_order_id' ), 5 );
		add_action( 'woocommerce_view_order', array( self::class, 'render_for_view_order' ), 5 );
		add_action( 'template_redirect', array( self::class, 'handle_upload' ) );
		add_action( 'woocommerce_email_before_order_table', array( self::class, 'email_details' ), 10, 3 );
		add_action( 'add_meta_boxes', array( self::class, 'add_meta_box' ) );
		add_action( 'admin_post_ws_receipt_view', array( self::class, 'serve_receipt' ) );
		add_action( 'admin_post_ws_receipt_review', array( self::class, 'review' ) );
	}

	/**
	 * Register the gateway with WooCommerce.
	 *
	 * @param array<int, string|object> $gateways Gateway classes.
	 * @return array<int, string|object>
	 */
	public static function add_gateway( array $gateways ): array {
		$gateways[] = CardTransferGateway::class;
		return $gateways;
	}

	private static function gateway(): ?CardTransferGateway {
		$all = WC()->payment_gateways()->payment_gateways();
		$gw  = $all[ ReceiptRules::GATEWAY_ID ] ?? null;
		return $gw instanceof CardTransferGateway ? $gw : null;
	}

	private static function state( WC_Order $order ): string {
		return (string) $order->get_meta( self::META_STATE );
	}

	// ---- Customer side -------------------------------------------------------

	/**
	 * Thank-you page.
	 *
	 * @param int $order_id Order id.
	 */
	public static function render_for_order_id( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( $order instanceof WC_Order ) {
			self::render( $order );
		}
	}

	/**
	 * My Account → view order.
	 *
	 * @param int $order_id Order id.
	 */
	public static function render_for_view_order( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( $order instanceof WC_Order && ReceiptRules::GATEWAY_ID === $order->get_payment_method() ) {
			self::render( $order );
		}
	}

	private static function render( WC_Order $order ): void {
		$gateway = self::gateway();
		if ( ! $gateway ) {
			return;
		}
		$state  = self::state( $order );
		$status = $order->get_status();
		$d      = $gateway->details();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only result code set by handle_upload().
		$result = isset( $_GET['ws_receipt'] ) ? sanitize_key( wp_unslash( $_GET['ws_receipt'] ) ) : '';

		echo '<section class="ws-card-transfer" dir="rtl">';
		echo '<h2>' . esc_html__( 'پرداخت کارت به کارت', 'woodshop-core' ) . '</h2>';

		if ( '' !== $result ) {
			$ok = 'ok' === $result;
			printf(
				'<p class="ws-ct-notice %s" role="status">%s</p>',
				esc_attr( $ok ? 'is-ok' : 'is-error' ),
				esc_html( self::message( $result ) )
			);
		}

		if ( ReceiptRules::STATE_APPROVED === $state ) {
			echo '<p class="ws-ct-notice is-ok">' . esc_html__( 'پرداخت شما تأیید شد. سفارش در حال آماده‌سازی است.', 'woodshop-core' ) . '</p></section>';
			return;
		}
		if ( ! ReceiptRules::can_upload( $order->get_payment_method(), $status, $state ) ) {
			echo '</section>';
			return;
		}

		echo '<ol class="ws-ct-steps">';
		echo '<li>' . wp_kses_post(
			sprintf(
				/* translators: %s: order total */
				__( 'مبلغ %s را به کارت زیر واریز کنید.', 'woodshop-core' ),
				'<strong>' . wc_price( (float) $order->get_total() ) . '</strong>'
			)
		) . '</li>';
		echo '<li>' . esc_html__( 'تصویر رسید (عکس یا PDF) را همین‌جا آپلود کنید.', 'woodshop-core' ) . '</li>';
		echo '</ol>';

		echo '<dl class="ws-ct-card">';
		if ( '' !== $d['card'] ) {
			printf(
				'<dt>%s</dt><dd><span class="ws-ct-number" dir="ltr">%s</span> <button type="button" class="button ws-ct-copy" data-copy="%s">%s</button></dd>',
				esc_html__( 'شماره کارت', 'woodshop-core' ),
				esc_html( ReceiptRules::persian_digits( $d['card'] ) ),
				esc_attr( str_replace( ' ', '', $d['card'] ) ),
				esc_html__( 'کپی', 'woodshop-core' )
			);
		}
		if ( '' !== $d['holder'] ) {
			printf( '<dt>%s</dt><dd>%s</dd>', esc_html__( 'به نام', 'woodshop-core' ), esc_html( $d['holder'] ) );
		}
		if ( '' !== $d['bank'] ) {
			printf( '<dt>%s</dt><dd>%s</dd>', esc_html__( 'بانک', 'woodshop-core' ), esc_html( $d['bank'] ) );
		}
		if ( '' !== $d['sheba'] ) {
			printf(
				'<dt>%s</dt><dd><span dir="ltr">%s</span> <button type="button" class="button ws-ct-copy" data-copy="%s">%s</button></dd>',
				esc_html__( 'شبا', 'woodshop-core' ),
				esc_html( $d['sheba'] ),
				esc_attr( $d['sheba'] ),
				esc_html__( 'کپی', 'woodshop-core' )
			);
		}
		echo '</dl>';

		if ( ReceiptRules::STATE_UPLOADED === $state ) {
			echo '<p class="ws-ct-notice is-ok">' . esc_html__( 'رسید شما دریافت شد و در حال بررسی است. اگر رسید اشتباه بوده، می‌توانید رسید درست را جایگزین کنید.', 'woodshop-core' ) . '</p>';
		} elseif ( ReceiptRules::STATE_REJECTED === $state ) {
			$reason = (string) $order->get_meta( self::META_REASON );
			echo '<p class="ws-ct-notice is-error">' . esc_html__( 'رسید قبلی تأیید نشد.', 'woodshop-core' ) . ( '' !== $reason ? ' ' . esc_html( $reason ) : '' ) . '</p>';
		}
		if ( '' !== $d['review_time'] ) {
			echo '<p class="ws-ct-hint">' . esc_html( $d['review_time'] ) . '</p>';
		}

		$order_id = $order->get_id();
		echo '<form class="ws-ct-form" method="post" enctype="multipart/form-data">';
		wp_nonce_field( 'ws_receipt_upload_' . $order_id, '_ws_receipt_nonce' );
		printf( '<input type="hidden" name="ws_receipt_order" value="%d">', (int) $order_id );
		printf( '<input type="hidden" name="ws_order_key" value="%s">', esc_attr( $order->get_order_key() ) );
		printf(
			'<p><label for="ws_receipt_file">%s</label><input type="file" id="ws_receipt_file" name="ws_receipt_file" accept=".jpg,.jpeg,.png,.webp,.pdf,image/*,application/pdf" required></p>',
			esc_html__( 'تصویر رسید (jpg، png، webp یا pdf، حداکثر ۵ مگابایت)', 'woodshop-core' )
		);
		printf(
			'<p><label for="ws_receipt_ref">%s</label><input type="text" id="ws_receipt_ref" name="ws_receipt_ref" inputmode="numeric" dir="ltr" autocomplete="off" maxlength="40"></p>',
			esc_html__( 'شماره پیگیری واریز (اختیاری)', 'woodshop-core' )
		);
		printf( '<p><button type="submit" class="button alt">%s</button></p>', esc_html__( 'ارسال رسید', 'woodshop-core' ) );
		echo '</form>';
		echo '</section>';

		self::print_assets();
	}

	private static function message( string $code ): string {
		$messages = array(
			'ok'           => __( 'رسید با موفقیت ارسال شد. بعد از بررسی، نتیجه را به شما اطلاع می‌دهیم.', 'woodshop-core' ),
			'too_large'    => __( 'حجم فایل بیشتر از ۵ مگابایت است.', 'woodshop-core' ),
			'bad_type'     => __( 'فقط عکس (jpg، png، webp) یا PDF قابل قبول است.', 'woodshop-core' ),
			'empty'        => __( 'فایلی انتخاب نشده است.', 'woodshop-core' ),
			'not_allowed'  => __( 'برای این سفارش امکان ارسال رسید وجود ندارد.', 'woodshop-core' ),
			'upload_error' => __( 'ارسال فایل انجام نشد. دوباره تلاش کنید.', 'woodshop-core' ),
		);
		return $messages[ $code ] ?? $messages['upload_error'];
	}

	/** Copy buttons and minimal layout; the child theme may restyle `.ws-card-transfer`. */
	private static function print_assets(): void {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		?>
		<style>
			.ws-card-transfer{border:1px solid #e5ddd8;padding:20px 24px;margin:24px 0}
			.ws-ct-card{display:grid;grid-template-columns:max-content 1fr;gap:8px 16px;margin:16px 0}
			.ws-ct-card dt{color:#6b5b53}.ws-ct-card dd{margin:0}
			.ws-ct-number{font-size:1.25em;letter-spacing:.06em;font-weight:600}
			.ws-ct-notice{padding:10px 14px}.ws-ct-notice.is-ok{background:#eef6f0;color:#2f7d4f}.ws-ct-notice.is-error{background:#fbeeea;color:#a84b24}
			.ws-ct-form label{display:block;margin-bottom:4px}.ws-ct-hint{color:#6b5b53;font-size:.9em}
		</style>
		<script>
			document.addEventListener('click', function (e) {
				var b = e.target.closest('.ws-ct-copy');
				if (!b || !navigator.clipboard) { return; }
				navigator.clipboard.writeText(b.getAttribute('data-copy')).then(function () {
					var t = b.textContent; b.textContent = <?php echo wp_json_encode( __( 'کپی شد', 'woodshop-core' ) ); ?>;
					setTimeout(function () { b.textContent = t; }, 1500);
				});
			});
		</script>
		<?php
	}

	/** Receive the customer's receipt (POST to the thank-you or view-order page). */
	public static function handle_upload(): void {
		if ( ! isset( $_POST['ws_receipt_order'], $_POST['_ws_receipt_nonce'] ) ) {
			return;
		}
		$order_id = absint( $_POST['ws_receipt_order'] );
		$back     = wp_get_referer() ? wp_get_referer() : home_url( '/' );
		$fail     = static function ( string $code ) use ( $back ): void {
			wp_safe_redirect( add_query_arg( 'ws_receipt', $code, $back ) );
			exit;
		};

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_ws_receipt_nonce'] ) ), 'ws_receipt_upload_' . $order_id ) ) {
			$fail( 'not_allowed' );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			$fail( 'not_allowed' );
		}
		$key    = isset( $_POST['ws_order_key'] ) ? sanitize_text_field( wp_unslash( $_POST['ws_order_key'] ) ) : '';
		$owner  = $order->get_customer_id() && $order->get_customer_id() === get_current_user_id();
		$by_key = '' !== $key && hash_equals( $order->get_order_key(), $key );
		if ( ( ! $owner && ! $by_key ) || ! ReceiptRules::can_upload( $order->get_payment_method(), $order->get_status(), self::state( $order ) ) ) {
			$fail( 'not_allowed' );
		}
		// Back to the page the form was on: thank-you page (guest, has the key) or My Account.
		$back = $by_key ? $order->get_checkout_order_received_url() : $order->get_view_order_url();
		$fail = static function ( string $code ) use ( $back ): void {
			wp_safe_redirect( add_query_arg( 'ws_receipt', $code, $back ) );
			exit;
		};

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- file array; each part is checked below.
		$file = $_FILES['ws_receipt_file'] ?? null;
		if ( ! is_array( $file ) || ! isset( $file['tmp_name'], $file['name'], $file['size'], $file['error'] ) ) {
			$fail( 'empty' );
		}
		$tmp  = (string) $file['tmp_name'];
		$name = sanitize_file_name( (string) $file['name'] );
		$mime = '';
		if ( '' !== $tmp && is_uploaded_file( $tmp ) ) {
			$check = wp_check_filetype_and_ext( $tmp, $name, ReceiptRules::ALLOWED );
			$mime  = is_string( $check['type'] ) ? $check['type'] : '';
			if ( is_string( $check['proper_filename'] ) && '' !== $check['proper_filename'] ) {
				$name = $check['proper_filename'];
			}
		}
		$error = ReceiptRules::validate_file( (int) $file['error'], (int) $file['size'], $name, $mime );
		if ( null !== $error ) {
			$fail( $error );
		}
		$stored = ReceiptStore::save( $tmp, strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) );
		if ( null === $stored ) {
			$fail( 'upload_error' );
		}

		$ref      = ReceiptRules::clean_reference( isset( $_POST['ws_receipt_ref'] ) ? sanitize_text_field( wp_unslash( $_POST['ws_receipt_ref'] ) ) : '' );
		$replaced = '' !== (string) $order->get_meta( self::META_FILE );
		$order->update_meta_data( self::META_FILE, $stored );
		$order->update_meta_data( self::META_STATE, ReceiptRules::STATE_UPLOADED );
		$order->update_meta_data( self::META_REF, $ref );
		$order->update_meta_data( self::META_AT, (string) time() );
		$order->delete_meta_data( self::META_REASON );
		$order->add_order_note(
			( $replaced ? __( 'مشتری رسید جدید آپلود کرد.', 'woodshop-core' ) : __( 'مشتری رسید کارت به کارت را آپلود کرد.', 'woodshop-core' ) )
			. ( '' !== $ref ? ' ' . sprintf( /* translators: %s: bank reference number */ __( 'شماره پیگیری: %s', 'woodshop-core' ), $ref ) : '' )
		);
		$order->save();

		/**
		 * A card-to-card receipt was uploaded and waits for review.
		 *
		 * @param WC_Order $order Order.
		 */
		do_action( 'ws_receipt_uploaded', $order );

		wp_safe_redirect( add_query_arg( 'ws_receipt', 'ok', $back ) );
		exit;
	}

	/**
	 * Card details in the customer's "on-hold" email, with a link to upload the receipt.
	 *
	 * @param WC_Order $order         Order.
	 * @param bool     $sent_to_admin Admin copy.
	 * @param bool     $plain_text    Plain-text email.
	 */
	public static function email_details( $order, $sent_to_admin, $plain_text ): void {
		if ( $sent_to_admin || ! $order instanceof WC_Order || ReceiptRules::GATEWAY_ID !== $order->get_payment_method()
			|| ! ReceiptRules::can_upload( $order->get_payment_method(), $order->get_status(), self::state( $order ) ) ) {
			return;
		}
		$gateway = self::gateway();
		if ( ! $gateway ) {
			return;
		}
		$d    = $gateway->details();
		$link = $order->get_checkout_order_received_url();
		$card = ReceiptRules::persian_digits( $d['card'] );
		if ( $plain_text ) {
			echo esc_html__( 'پرداخت کارت به کارت', 'woodshop-core' ) . "\n";
			echo esc_html__( 'شماره کارت', 'woodshop-core' ) . ': ' . esc_html( $card ) . "\n";
			echo esc_html__( 'به نام', 'woodshop-core' ) . ': ' . esc_html( $d['holder'] ) . "\n";
			echo esc_html__( 'آپلود رسید', 'woodshop-core' ) . ': ' . esc_url_raw( $link ) . "\n\n";
			return;
		}
		printf(
			'<h2>%1$s</h2><p>%2$s <strong dir="ltr">%3$s</strong>%4$s</p><p><a href="%5$s">%6$s</a></p>',
			esc_html__( 'پرداخت کارت به کارت', 'woodshop-core' ),
			esc_html__( 'مبلغ سفارش را به این کارت واریز کنید:', 'woodshop-core' ),
			esc_html( $card ),
			'' !== $d['holder'] ? ' — ' . esc_html( $d['holder'] ) : '',
			esc_url( $link ),
			esc_html__( 'آپلود تصویر رسید', 'woodshop-core' )
		);
	}

	// ---- Staff side ----------------------------------------------------------

	/** Receipt box on the order edit screen (HPOS and legacy). */
	public static function add_meta_box(): void {
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'ws-receipt', __( 'رسید کارت به کارت', 'woodshop-core' ), array( self::class, 'render_meta_box' ), $screen, 'side', 'high' );
	}

	/**
	 * Order screen box: receipt preview and approve / reject.
	 *
	 * @param WP_Post|WC_Order $post_or_order Legacy post or HPOS order.
	 */
	public static function render_meta_box( $post_or_order ): void {
		$order = $post_or_order instanceof WP_Post ? wc_get_order( $post_or_order->ID ) : $post_or_order;
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		if ( ReceiptRules::GATEWAY_ID !== $order->get_payment_method() ) {
			echo '<p>' . esc_html__( 'روش پرداخت این سفارش کارت به کارت نیست.', 'woodshop-core' ) . '</p>';
			return;
		}
		$state = self::state( $order );
		$file  = (string) $order->get_meta( self::META_FILE );
		$id    = $order->get_id();
		$label = array(
			ReceiptRules::STATE_NONE     => __( 'هنوز رسیدی آپلود نشده', 'woodshop-core' ),
			ReceiptRules::STATE_UPLOADED => __( 'منتظر بررسی', 'woodshop-core' ),
			ReceiptRules::STATE_APPROVED => __( 'تأیید شده', 'woodshop-core' ),
			ReceiptRules::STATE_REJECTED => __( 'رد شده (منتظر رسید جدید)', 'woodshop-core' ),
		);
		echo '<p><strong>' . esc_html( $label[ $state ] ?? $state ) . '</strong></p>';

		if ( '' !== $file ) {
			$view = wp_nonce_url( admin_url( 'admin-post.php?action=ws_receipt_view&order=' . $id ), 'ws_receipt_view_' . $id );
			if ( str_ends_with( $file, '.pdf' ) ) {
				printf( '<p><a href="%s" target="_blank" rel="noopener">%s</a></p>', esc_url( $view ), esc_html__( 'باز کردن رسید (PDF)', 'woodshop-core' ) );
			} else {
				printf( '<p><a href="%1$s" target="_blank" rel="noopener"><img src="%1$s" alt="" style="max-width:100%%;height:auto;border:1px solid #ddd"></a></p>', esc_url( $view ) );
			}
			$ref = (string) $order->get_meta( self::META_REF );
			$at  = (int) $order->get_meta( self::META_AT );
			if ( '' !== $ref ) {
				echo '<p>' . esc_html__( 'شماره پیگیری:', 'woodshop-core' ) . ' <code>' . esc_html( $ref ) . '</code></p>';
			}
			if ( $at ) {
				echo '<p>' . esc_html__( 'زمان آپلود:', 'woodshop-core' ) . ' ' . esc_html( wp_date( get_option( 'date_format' ) . ' H:i', $at ) ) . '</p>';
			}
			printf( '<p>%s <strong>%s</strong></p>', esc_html__( 'مبلغ سفارش:', 'woodshop-core' ), wp_kses_post( wc_price( (float) $order->get_total() ) ) );
		}

		if ( ReceiptRules::can_review( $order->get_status(), $state ) ) {
			$base    = admin_url( 'admin-post.php?action=ws_receipt_review&order=' . $id );
			$approve = wp_nonce_url( add_query_arg( 'decision', 'approve', $base ), 'ws_receipt_review_' . $id );
			$reject  = wp_nonce_url( add_query_arg( 'decision', 'reject', $base ), 'ws_receipt_review_' . $id );
			printf(
				'<p><a class="button button-primary" href="%s" onclick="return confirm(%s)">%s</a> <a class="button" href="%s" onclick="var r=prompt(%s);if(r===null){return false;}this.href+=\'&reason=\'+encodeURIComponent(r);">%s</a></p>',
				esc_url( $approve ),
				esc_attr( wp_json_encode( __( 'مبلغ در حساب نشسته است؟ با تأیید، سفارش به «در حال انجام» می‌رود.', 'woodshop-core' ) ) ),
				esc_html__( 'تأیید پرداخت', 'woodshop-core' ),
				esc_url( $reject ),
				esc_attr( wp_json_encode( __( 'دلیل رد رسید (برای مشتری ایمیل می‌شود):', 'woodshop-core' ) ) ),
				esc_html__( 'رد رسید', 'woodshop-core' )
			);
		}
	}

	/** Stream a stored receipt to staff only. */
	public static function serve_receipt(): void {
		$id = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
		if ( ! current_user_can( 'edit_shop_orders' ) || ! check_admin_referer( 'ws_receipt_view_' . $id ) ) {
			wp_die( esc_html__( 'دسترسی ندارید.', 'woodshop-core' ), '', array( 'response' => 403 ) );
		}
		$order = wc_get_order( $id );
		$path  = $order instanceof WC_Order ? ReceiptStore::path( (string) $order->get_meta( self::META_FILE ) ) : null;
		if ( null === $path ) {
			wp_die( esc_html__( 'رسید پیدا نشد.', 'woodshop-core' ), '', array( 'response' => 404 ) );
		}
		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		nocache_headers();
		header( 'Content-Type: ' . ReceiptRules::ALLOWED[ $ext ] );
		header( 'Content-Disposition: inline; filename="receipt-' . $id . '.' . $ext . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	/** Approve (→ processing) or reject (customer is emailed and may re-upload). */
	public static function review(): void {
		$id = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
		if ( ! current_user_can( 'edit_shop_orders' ) || ! check_admin_referer( 'ws_receipt_review_' . $id ) ) {
			wp_die( esc_html__( 'دسترسی ندارید.', 'woodshop-core' ), '', array( 'response' => 403 ) );
		}
		$order = wc_get_order( $id );
		if ( ! $order instanceof WC_Order || ! ReceiptRules::can_review( $order->get_status(), self::state( $order ) ) ) {
			wp_die( esc_html__( 'این رسید قابل بررسی نیست.', 'woodshop-core' ) );
		}
		$user     = wp_get_current_user()->display_name;
		$decision = isset( $_GET['decision'] ) ? sanitize_key( wp_unslash( $_GET['decision'] ) ) : '';

		if ( 'approve' === $decision ) {
			$order->update_meta_data( self::META_STATE, ReceiptRules::STATE_APPROVED );
			/* translators: %s: staff member name */
			$order->add_order_note( sprintf( __( 'رسید کارت به کارت توسط %s تأیید شد.', 'woodshop-core' ), $user ) );
			$order->save();
			$order->payment_complete( (string) $order->get_meta( self::META_REF ) );
		} elseif ( 'reject' === $decision ) {
			$reason = isset( $_GET['reason'] ) ? trim( sanitize_textarea_field( wp_unslash( $_GET['reason'] ) ) ) : '';
			if ( '' !== $reason && ! preg_match( '/[.!؟?]$/u', $reason ) ) {
				$reason .= '.';
			}
			$order->update_meta_data( self::META_STATE, ReceiptRules::STATE_REJECTED );
			$order->update_meta_data( self::META_REASON, $reason );
			/* translators: %s: staff member name */
			$order->add_order_note( sprintf( __( 'رسید توسط %s رد شد.', 'woodshop-core' ), $user ) );
			$order->add_order_note(
				__( 'رسید پرداخت شما تأیید نشد.', 'woodshop-core' )
				. ( '' !== $reason ? ' ' . $reason : '' ) . ' '
				. sprintf( /* translators: %s: link to upload a new receipt */ __( 'لطفاً رسید درست را از این صفحه آپلود کنید: %s', 'woodshop-core' ), $order->get_checkout_order_received_url() ),
				1 // Customer note: WooCommerce emails it.
			);
			$order->save();
		}
		wp_safe_redirect( $order->get_edit_order_url() );
		exit;
	}
}
