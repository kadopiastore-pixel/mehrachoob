<?php
/**
 * Always-on bot listener: queues new inbox posts for the 08:00 ingest and
 * handles the «approve» button at once. The scheduled task restarts it every
 * 5 minutes if it is not running; each run long-polls for ~55 minutes.
 *
 * Usage: php agent/bot.php [--loop]
 */

declare( strict_types=1 );
require __DIR__ . '/lib.php';
require __DIR__ . '/catalog.php';
require __DIR__ . '/wc.php';
require __DIR__ . '/inbox.php';

$until = in_array( '--loop', $argv, true ) ? time() + 55 * 60 : 0;
do {
	try {
		tg_collect( $until ? 50 : 0 );
	} catch ( Throwable $e ) {
		echo date( 'H:i:s' ) . ' ' . $e->getMessage() . "\n";
		if ( ! $until ) {
			exit( 1 );
		}
		sleep( 20 ); // Network/VPN down: wait and retry.
	}
} while ( time() < $until );
