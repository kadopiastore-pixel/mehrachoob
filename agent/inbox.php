<?php
/**
 * Telegram inbox plumbing shared by bot.php, ingest.php and nightly.php:
 *  - tg_collect(): the only place that calls getUpdates. New posts in the inbox
 *    group are queued in agent/data/queue/ for the 08:00 ingest; button presses
 *    (callback queries) are handled at once.
 *  - The product card (cover + extracted data + «approve» button) and the
 *    approval: a human admin of the group (creator/administrator, not a bot)
 *    presses the button → the draft product is published on the site.
 */

declare( strict_types=1 );

const APPROVE_PREFIX = 'pub:';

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
	$d = AGENT_PRODUCTS . '/' . basename( $sku );
	return is_file( "$d/info.json" ) ? $d : null;
}

function approve_keyboard( string $sku ): array {
	return array( array( array( 'text' => '✅ تأیید و انتشار در سایت', 'callback_data' => APPROVE_PREFIX . $sku ) ) );
}

/**
 * Post the cover + card under the original post. A card too long for a photo
 * caption goes as a text reply to the photo. Returns [message_id, is_photo_caption].
 */
function post_card( array $info, string $photo, string $card, ?array $keyboard ): array {
	$chat = (int) $info['telegram']['chat_id'];
	$msg  = (int) $info['telegram']['message_id'];
	if ( mb_strlen( $card ) <= 900 ) {
		return array( tg_send_photo( $chat, $photo, $card, $msg, $keyboard ), true );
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
	return array( (int) tg_api( 'sendMessage', $p )['message_id'], false );
}

/** Rewrite the card message (new header, button removed). */
function update_card( array $info, string $card ): void {
	$c = $info['telegram']['card'] ?? null;
	if ( ! $c ) {
		return;
	}
	$p = array( 'chat_id' => (int) $info['telegram']['chat_id'], 'message_id' => (int) $c['message_id'], 'reply_markup' => array( 'inline_keyboard' => array() ) );
	if ( $c['caption'] ) {
		tg_api( 'editMessageCaption', $p + array( 'caption' => mb_substr( $card, 0, 1024 ) ) );
	} else {
		tg_api( 'editMessageText', $p + array( 'text' => mb_substr( $card, 0, 4000 ) ) );
	}
}

function tg_answer( string $id, string $text, bool $alert = false ): void {
	try {
		tg_api( 'answerCallbackQuery', array( 'callback_query_id' => $id, 'text' => $text, 'show_alert' => $alert ) );
	} catch ( Throwable $e ) {
		// Old queries can no longer be answered; the card edit is the real feedback.
	}
}

/** «Approve» button: only a human admin of the inbox group may publish. */
function handle_callback( array $q ): void {
	$data = (string) ( $q['data'] ?? '' );
	if ( ! str_starts_with( $data, APPROVE_PREFIX ) ) {
		tg_answer( $q['id'], '' );
		return;
	}
	$sku  = substr( $data, strlen( APPROVE_PREFIX ) );
	$chat = (int) ( $q['message']['chat']['id'] ?? 0 );
	$user = $q['from'];
	$who  = trim( ( $user['first_name'] ?? '' ) . ' ' . ( $user['last_name'] ?? '' ) ) ?: ( $user['username'] ?? (string) $user['id'] );

	if ( ! empty( $user['is_bot'] ) || $chat !== (int) agent_need( 'TELEGRAM_INBOX_CHAT_ID' ) ) {
		tg_answer( $q['id'], 'اجازه‌ی تأیید ندارید.', true );
		return;
	}
	$member = tg_api( 'getChatMember', array( 'chat_id' => $chat, 'user_id' => $user['id'] ) );
	if ( ! in_array( $member['status'] ?? '', array( 'creator', 'administrator' ), true ) ) {
		tg_answer( $q['id'], 'فقط مدیران گروه می‌توانند محصول را منتشر کنند.', true );
		echo date( 'H:i:s' ) . " $sku: approval refused for non-admin $who\n";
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
	if ( 'awaiting_approval' !== $info['status'] ) {
		tg_answer( $q['id'], 'این محصول هنوز آماده‌ی انتشار نیست.', true );
		return;
	}
	if ( ! wc_ready() ) {
		tg_answer( $q['id'], 'دسترسی API سایت هنوز تنظیم نشده؛ انتشار ممکن نیست.', true );
		return;
	}
	tg_answer( $q['id'], 'در حال انتشار…' );
	if ( empty( $info['wc_id'] ) ) {
		$info['wc_id']       = wc_upload_product( $info, "$dir/{$info['sku']}-cover-final.webp", array_slice( glob( "$dir/{$info['sku']}-source-*.jpg" ), 0, 4 ) );
		$info['uploaded_at'] = date( 'c' );
		product_save( $dir, $info );
	}
	$url                  = wc_publish( (int) $info['wc_id'] );
	$info['status']       = 'published';
	$info['published_at'] = date( 'c' );
	$info['approved_by']  = array( 'id' => $user['id'], 'name' => $who );
	$info['url']          = $url;
	product_save( $dir, $info );
	update_card( $info, product_card( $info, "🟢 منتشر شد — تأیید: $who\n🔗 $url", $info['qa']['issues'] ?? array() ) );
	echo date( 'H:i:s' ) . " $sku: published by $who → $url\n";
}
