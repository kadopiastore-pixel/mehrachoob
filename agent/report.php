<?php
/**
 * End-of-day report in the inbox group, 18:00: products uploaded to the site,
 * waiting for an admin's approval, waiting for a cover, rejected covers, and
 * posts the agent could not code.
 *
 * Usage: php agent/report.php [--dry]   (--dry: print, do not send)
 */

declare( strict_types=1 );
require __DIR__ . '/lib.php';
require __DIR__ . '/catalog.php';

$dry   = in_array( '--dry', $argv, true );
$today = date( 'Y-m-d' );
$is_today = static fn( ?string $ts ): bool => $ts && str_starts_with( date( 'Y-m-d', strtotime( $ts ) ), $today );

$c = array( 'uploaded' => 0, 'uploaded_today' => 0, 'published_today' => 0, 'awaiting_approval' => array(), 'needs_edit' => array(), 'waiting_cover' => array(), 'cover_rejected' => array() );
foreach ( product_info_files() as $f ) {
	$i = json_decode( (string) file_get_contents( $f ), true );
	if ( ! empty( $i['wc_id'] ) ) {
		++$c['uploaded'];
		$c['uploaded_today'] += $is_today( $i['uploaded_at'] ?? null ) ? 1 : 0;
	}
	$c['published_today'] += $is_today( $i['published_at'] ?? null ) ? 1 : 0;
	if ( isset( $c[ $i['status'] ] ) && is_array( $c[ $i['status'] ] ) ) {
		$c[ $i['status'] ][] = $i['sku'];
	}
}
$issues_file = AGENT_DATA . '/issues.json';
$issues      = is_file( $issues_file ) ? json_decode( (string) file_get_contents( $issues_file ), true ) : array();
$open        = array_values( array_filter( $issues, static fn( $x ) => empty( $x['reported'] ) ) );

$fmt  = new IntlDateFormatter( 'fa_IR@calendar=persian', IntlDateFormatter::FULL, IntlDateFormatter::NONE, 'Asia/Tehran', IntlDateFormatter::TRADITIONAL );
$n    = static fn( int $x ): string => to_fa( (string) $x );
$list = static fn( array $skus ): string => $skus ? "\n   " . implode( '، ', array_slice( $skus, 0, 15 ) ) . ( count( $skus ) > 15 ? ' …' : '' ) : '';

$text = '📊 گزارش پایان کار — ' . $fmt->format( time() ) . "\n\n"
	. '📤 بارگذاری‌شده در سایت: امروز ' . $n( $c['uploaded_today'] ) . ' — کل ' . $n( $c['uploaded'] ) . "\n"
	. '🟢 منتشرشده امروز: ' . $n( $c['published_today'] ) . "\n"
	. '⏳ در انتظار تأیید مدیر: ' . $n( count( $c['awaiting_approval'] ) ) . $list( $c['awaiting_approval'] ) . "\n"
	. '✏️ در انتظار اصلاح: ' . $n( count( $c['needs_edit'] ) ) . $list( $c['needs_edit'] ) . "
"
	. '🖼 در انتظار عکس کاور: ' . $n( count( $c['waiting_cover'] ) ) . $list( $c['waiting_cover'] ) . "\n"
	. '❌ ریجکت‌شده (منتظر کاور جدید): ' . $n( count( $c['cover_rejected'] ) ) . $list( $c['cover_rejected'] );
if ( $open ) {
	$text .= "\n\n⚠️ پست‌هایی که کد نخوردند (" . $n( count( $open ) ) . '):';
	foreach ( array_slice( $open, 0, 10 ) as $x ) {
		$text .= "\n• {$x['text']} " . tg_link( (int) $x['chat_id'], (int) $x['message_id'] );
	}
}

if ( $dry ) {
	echo "[DRY RUN]\n$text\n";
	exit( 0 );
}
tg_api( 'sendMessage', array( 'chat_id' => (int) agent_need( 'TELEGRAM_INBOX_CHAT_ID' ), 'text' => $text, 'link_preview_options' => array( 'is_disabled' => true ) ) );
foreach ( $issues as &$x ) {
	$x['reported'] = true;
}
unset( $x );
file_put_contents( $issues_file, json_encode( $issues, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) );
echo "Report sent.\n";
