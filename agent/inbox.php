<?php
/**
 * Telegram inbox plumbing shared by bot.php, ingest.php and nightly.php:
 *  - tg_collect(): the only place that calls getUpdates. New posts in the inbox
 *    group are queued in agent/data/queue/ for the 08:00 ingest; button presses
 *    (callback queries) are handled at once.
 *  - The product card (cover + extracted data + two buttons) and the
 *    approval: a human admin of the group (creator/administrator, not a bot)
 *    presses «✅ approved, publish» → the draft product is published on the site,
 *    or «✏️ needs a fix» → the bot asks what to change.
 *  - Admins' fix requests (a reply under a product message, or any message that
 *    names a SKU) are applied at once by edits.php and never queued as posts.
 */

declare( strict_types=1 );
require_once __DIR__ . '/edits.php';

const APPROVE_PREFIX = 'pub:';
const FIX_PREFIX     = 'fix:';

/**
 * Fetch updates once (long-poll up to $timeout seconds). Returns the number of updates.
 */
function tg_collect( int $timeout = 0 ): int {
	$inbox       = (int) agent_need( 'TELEGRAM_INBOX_CHAT_ID' );
	$offset_file = AGENT_DATA . '/telegram-offset.txt';
	$offset      = is_file( $offset_file ) ? (int) file_get_contents( $offset_file ) : 0;
	$token       = agent_need( 'TELEGRAM_BOT_TOKEN' );
	$r           = agent_http(
		'POST',
		"https://api.telegram.org/bot$token/getUpdates",
		json_encode(
			array(
				'offset'          => $offset,
				'limit'           => 100,
				'timeout'         => $timeout,
				'allowed_updates' => array( 'message', 'channel_post', 'callback_query' ),
			)
		),
		array( 'Content-Type: application/json' ),
		$timeout + 30
	);
	$j = json_decode( $r['body'], true );
	if ( empty( $j['ok'] ) ) {
		throw new RuntimeException( 'getUpdates: ' . ( $j['description'] ?? $r['error'] ) );
	}
	@mkdir( AGENT_DATA . '/queue', 0777, true );
	foreach ( $j['result'] as $u ) {
		$offset = max( $offset, $u['update_id'] + 1 );
		if ( isset( $u['callback_query'] ) ) {
			try {
				handle_callback( $u['callback_query'] );
			} catch ( Throwable $e ) {
				echo date( 'H:i:s' ) . ' callback error: ' . $e->getMessage() . "\n";
			}
			continue;
		}
		$m = $u['message'] ?? $u['channel_post'] ?? null;
		if ( $m && (int) $m['chat']['id'] === $inbox && ! ( $m['from']['is_bot'] ?? false ) ) {
			try {
				$handled = handle_edit_message( $m );
			} catch ( Throwable $e ) {
				$handled = true; // It was an edit request; never queue it as a product post.
				echo date( 'H:i:s' ) . ' edit error: ' . $e->getMessage() . "\n";
				try {
					tg_reply( $inbox, "⚠️ اصلاح انجام نشد (خطای اتصال یا سایت). چند دقیقه‌ی دیگر دوباره بفرستید.\n" . mb_substr( $e->getMessage(), 0, 200 ), (int) $m['message_id'] );
				} catch ( Throwable $e2 ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				}
			}
			if ( $handled ) {
				file_put_contents( $offset_file, (string) $offset );
				continue;
			}
			file_put_contents( sprintf( '%s/queue/%012d.json', AGENT_DATA, $u['update_id'] ), json_encode( $u, JSON_UNESCAPED_UNICODE ) );
		}
		// Offset is saved after every update so a crash never replays a handled button press.
		file_put_contents( $offset_file, (string) $offset );
	}
	file_put_contents( $offset_file, (string) $offset );
	return count( $j['result'] );
}

/** Find a product folder by its SKU (info.json "sku"). */
function product_dir( string $sku ): ?string {
	foreach ( array( AGENT_PRODUCTS, AGENT_DONE ) as $root ) {
		$d = $root . '/' . basename( $sku );
		if ( is_file( "$d/info.json" ) ) {
			return $d;
		}
	}
	return null;
}

/** The two buttons under a product card. */
function card_keyboard( string $sku ): array {
	return array(
		array(
			array( 'text' => '✅ تأیید است، انتشار یابد', 'callback_data' => APPROVE_PREFIX . $sku ),
			array( 'text' => '✏️ اصلاح شود', 'callback_data' => FIX_PREFIX . $sku ),
		),
	);
}

/** Card header for the product's current status. */
function card_header( array $info ): string {
	return match ( $info['status'] ) {
		'needs_edit'     => '✏️ نیازمند اصلاح — درخواست: ' . ( $info['fix_requested_by']['name'] ?? 'مدیر' ) . "\n↩️ اصلاح را روی همین پیام ریپلای کنید.",
		'published'      => '🟢 منتشر شد — تأیید: ' . ( $info['approved_by']['name'] ?? '' ) . "\n🔗 " . ( $info['url'] ?? '' ),
		'cover_rejected' => '❌ کاور رد شد' . ( empty( $info['qa']['issues'] ) ? '' : "\n• " . implode( "\n• ", $info['qa']['issues'] ) ),
		default          => '✅ کاور تأیید شد — در انتظار تأیید مدیر برای انتشار',
	};
}

/** Rebuild the card from info.json (after an edit or a status change). */
function refresh_card( array $info ): void {
	$keyboard = in_array( $info['status'], array( 'awaiting_approval', 'needs_edit' ), true ) ? card_keyboard( $info['sku'] ) : array();
	update_card( $info, product_card( $info, card_header( $info ), $info['notes'] ?? $info['qa']['issues'] ?? array() ), $keyboard );
}

/** Is this user a human admin (creator/administrator) of the inbox group? Cached 10 minutes. */
function tg_is_admin( array $user ): bool {
	static $cache = array();
	if ( ! empty( $user['is_bot'] ) ) {
		return false;
	}
	$id = (int) $user['id'];
	if ( ! isset( $cache[ $id ] ) || $cache[ $id ][1] < time() ) {
		$member       = tg_api( 'getChatMember', array( 'chat_id' => (int) agent_need( 'TELEGRAM_INBOX_CHAT_ID' ), 'user_id' => $id ) );
		$cache[ $id ] = array( in_array( $member['status'] ?? '', array( 'creator', 'administrator' ), true ), time() + 600 );
	}
	return $cache[ $id ][0];
}

function tg_user_name( array $user ): string {
	return trim( ( $user['first_name'] ?? '' ) . ' ' . ( $user['last_name'] ?? '' ) ) ?: ( $user['username'] ?? (string) $user['id'] );
}

/**
 * Post the cover + card under the original post. A card too long for a photo
 * caption goes as a text reply to the photo.
 * Returns ['message_id' => card message, 'caption' => is it the photo caption, 'photo_id' => photo message].
 */
function post_card( array $info, string $photo, string $card, ?array $keyboard ): array {
	$chat = (int) $info['telegram']['chat_id'];
	$msg  = (int) $info['telegram']['message_id'];
	if ( mb_strlen( $card ) <= 900 ) {
		$id = tg_send_photo( $chat, $photo, $card, $msg, $keyboard );
		return array( 'message_id' => $id, 'caption' => true, 'photo_id' => $id );
	}
	$photo_id = tg_send_photo( $chat, $photo, strtok( $card, "\n" ), $msg );
	$p        = array(
		'chat_id'          => $chat,
		'text'             => mb_substr( $card, 0, 4000 ),
		'reply_parameters' => array( 'message_id' => $photo_id, 'allow_sending_without_reply' => true ),
	);
	if ( $keyboard ) {
		$p['reply_markup'] = array( 'inline_keyboard' => $keyboard );
	}
	return array( 'message_id' => (int) tg_api( 'sendMessage', $p )['message_id'], 'caption' => false, 'photo_id' => $photo_id );
}

/** Rewrite the card message (new text; buttons replaced, none by default). */
function update_card( array $info, string $card, array $keyboard = array() ): void {
	$c = $info['telegram']['card'] ?? null;
	if ( ! $c ) {
		return;
	}
	$p = array( 'chat_id' => (int) $info['telegram']['chat_id'], 'message_id' => (int) $c['message_id'], 'reply_markup' => array( 'inline_keyboard' => $keyboard ) );
	if ( $c['caption'] ) {
		tg_api( 'editMessageCaption', $p + array( 'caption' => mb_substr( $card, 0, 1024 ) ) );
	} else {
		tg_api( 'editMessageText', $p + array( 'text' => mb_substr( $card, 0, 4000 ) ) );
	}
}

/** Remember a bot message as belonging to a product, so a reply to it finds the product. */
function product_link_message( array &$info, int $message_id ): void {
	$info['telegram']['msgs']   = $info['telegram']['msgs'] ?? array();
	$info['telegram']['msgs'][] = $message_id;
}

function tg_answer( string $id, string $text, bool $alert = false ): void {
	try {
		tg_api( 'answerCallbackQuery', array( 'callback_query_id' => $id, 'text' => $text, 'show_alert' => $alert ) );
	} catch ( Throwable $e ) {
		// Old queries can no longer be answered; the card edit is the real feedback.
	}
}

/** Card buttons: only a human admin of the inbox group may press them. */
function handle_callback( array $q ): void {
	$data = (string) ( $q['data'] ?? '' );
	$fix  = str_starts_with( $data, FIX_PREFIX );
	if ( ! $fix && ! str_starts_with( $data, APPROVE_PREFIX ) ) {
		tg_answer( $q['id'], '' );
		return;
	}
	$sku  = substr( $data, strlen( $fix ? FIX_PREFIX : APPROVE_PREFIX ) );
	$chat = (int) ( $q['message']['chat']['id'] ?? 0 );
	$user = $q['from'];
	$who  = tg_user_name( $user );

	if ( $chat !== (int) agent_need( 'TELEGRAM_INBOX_CHAT_ID' ) || ! tg_is_admin( $user ) ) {
		tg_answer( $q['id'], 'فقط مدیران گروه می‌توانند این دکمه را بزنند.', true );
		echo date( 'H:i:s' ) . " $sku: button refused for non-admin $who\n";
		return;
	}
	$dir = product_dir( $sku );
	if ( ! $dir ) {
		tg_answer( $q['id'], "محصول $sku پیدا نشد.", true );
		return;
	}
	$info = json_decode( (string) file_get_contents( "$dir/info.json" ), true );
	if ( 'published' === $info['status'] ) {
		tg_answer( $q['id'], 'این محصول قبلاً منتشر شده است.' );
		return;
	}
	if ( ! in_array( $info['status'], array( 'awaiting_approval', 'needs_edit' ), true ) ) {
		tg_answer( $q['id'], 'این محصول هنوز آماده‌ی انتشار نیست.', true );
		return;
	}
	if ( $fix ) {
		$info['status']           = 'needs_edit';
		$info['fix_requested_by'] = array( 'id' => $user['id'], 'name' => $who, 'at' => date( 'c' ) );
		tg_answer( $q['id'], 'اصلاح را روی کارت ریپلای کنید.' );
		$ask = tg_reply(
			$chat,
			"✏️ {$who}، چه چیزی اصلاح شود؟ روی همین پیام یا کارت محصول ریپلای کنید، مثلاً:\n• قیمت ۲.۵ میلیون\n• قیمت سایز L بشود ۵ میلیون و ۹۰۰ هزار\n• ابعاد: طول ۴۰ / عرض ۲۵\n• اسم: سینی گردو مستطیل\n• دسته: سینی\n• توضیح کوتاه: چوب گردو · مناسب سرو عصرانه",
			(int) $info['telegram']['card']['message_id']
		);
		product_link_message( $info, $ask );
		product_save( $dir, $info );
		refresh_card( $info );
		echo date( 'H:i:s' ) . " $sku: fix requested by $who\n";
		return;
	}
	if ( ! wc_ready() ) {
		tg_answer( $q['id'], 'دسترسی API سایت هنوز تنظیم نشده؛ انتشار ممکن نیست.', true );
		return;
	}
	if ( '' === short_description( $info ) ) {
		tg_answer( $q['id'], 'توضیح کوتاه خالی است. با «✏️ اصلاح» جنس، ابعاد یا «توضیح کوتاه: …» را بنویسید.', true );
		return;
	}
	tg_answer( $q['id'], 'در حال انتشار…' );
	if ( empty( $info['wc_id'] ) ) {
		$info['wc_id']       = wc_upload_product( $info, "$dir/{$info['sku']}-cover-final.webp", array_slice( glob( "$dir/{$info['sku']}-source-*.jpg" ), 0, 4 ) );
		$info['uploaded_at'] = date( 'c' );
		product_save( $dir, $info );
		$dir = product_done( $dir );
	}
	$url                  = wc_publish( (int) $info['wc_id'] );
	$info['status']       = 'published';
	$info['published_at'] = date( 'c' );
	$info['approved_by']  = array( 'id' => $user['id'], 'name' => $who );
	$info['url']          = $url;
	product_save( $dir, $info );
	product_done( $dir );
	refresh_card( $info );
	echo date( 'H:i:s' ) . " $sku: published by $who → $url\n";
}
