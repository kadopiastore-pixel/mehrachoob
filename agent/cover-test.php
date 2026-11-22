<?php
/**
 * FR-3.17 Image Agent — pilot. Reads the photo album(s) waiting in the
 * Telegram inbox, sends them to one or more Gemini image models with the cover
 * prompt from docs/AUTOMATION-INTAKE.md, and saves 1600×1600 WebP covers next
 * to the originals for the owner to compare. Nothing is uploaded to the site.
 *
 * Usage: php agent/cover-test.php [model ...]
 */

declare( strict_types=1 );
require __DIR__ . '/lib.php';

$models = array_slice( $argv, 1 ) ?: array( 'gemini-3.1-flash-image', 'gemini-3-pro-image' );
const MAX_ALBUMS = 3; // Pilot: only the first three products.
$inbox  = (int) agent_need( 'TELEGRAM_INBOX_CHAT_ID' );
$out    = AGENT_ROOT . '/runs/' . date( 'Ymd-His' );
@mkdir( $out, 0777, true );

// Group album messages from the inbox (updates are not acknowledged, so this is read-only).
$albums = array();
foreach ( tg_api( 'getUpdates', array( 'limit' => 100, 'allowed_updates' => array( 'message', 'channel_post' ) ) ) as $u ) {
	$m = $u['message'] ?? $u['channel_post'] ?? null;
	if ( ! $m || (int) $m['chat']['id'] !== $inbox || empty( $m['photo'] ) ) {
		continue;
	}
	$key                        = $m['media_group_id'] ?? ( 'msg' . $m['message_id'] );
	$albums[ $key ]['photos'][] = $m['photo'];
	if ( ! empty( $m['caption'] ) ) {
		$albums[ $key ]['caption'] = $m['caption'];
	}
}
if ( ! $albums ) {
	exit( "No photos in the inbox (or older than 24h).\n" );
}

$albums = array_slice( $albums, 0, MAX_ALBUMS, true );
$report = array();
foreach ( $albums as $key => $album ) {
	$dir   = "$out/$key";
	$paths = array();
	foreach ( $album['photos'] as $i => $sizes ) {
		$p       = tg_download_photo( $sizes, $dir );
		$paths[] = $p;
		copy( $p, sprintf( '%s/source-%d.jpg', $dir, $i + 1 ) );
		@unlink( $p );
	}
	$paths = glob( "$dir/source-*.jpg" );
	file_put_contents( "$dir/caption.txt", $album['caption'] ?? '' );

	foreach ( $models as $model ) {
		$t0 = microtime( true );
		try {
			$res = gemini_image( $model, COVER_PROMPT, $paths );
			file_put_contents( "$dir/$model-raw.png", $res['png'] );
			cover_finalize( $res['png'], "$dir/$model-cover.webp" );
			$report[] = sprintf(
				"%s | %s | ok | %.1fs | tokens in %d out %d %s",
				$key,
				$model,
				microtime( true ) - $t0,
				$res['usage']['promptTokenCount'] ?? 0,
				$res['usage']['candidatesTokenCount'] ?? 0,
				$res['text'] ? '| note: ' . trim( $res['text'] ) : ''
			);
		} catch ( Throwable $e ) {
			$report[] = "$key | $model | FAILED | " . strtok( $e->getMessage(), "\n" );
			if ( str_contains( $e->getMessage(), 'HTTP 429' ) ) {
				// Quota/billing problem: retrying the rest would only fail the same way.
				file_put_contents( "$out/report.txt", implode( "\n", $report ) . "\n" );
				exit( "Stopped: Gemini quota exceeded (HTTP 429). Output: $out\n" . implode( "\n", $report ) . "\n" );
			}
		}
	}
}

file_put_contents( "$out/report.txt", implode( "\n", $report ) . "\n" );
echo "Output: $out\n", implode( "\n", $report ), "\n";
