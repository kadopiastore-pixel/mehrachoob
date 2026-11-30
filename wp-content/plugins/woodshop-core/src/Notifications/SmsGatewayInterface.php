<?php
/**
 * SMS panel adapter (FR-3.11): pattern-based sending only.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Notifications;

interface SmsGatewayInterface {

	/** Is the adapter configured (API key present)? */
	public function ready(): bool;

	/**
	 * Send an approved pattern (template) message.
	 *
	 * @param string             $to      Mobile, 09xxxxxxxxx.
	 * @param int                $body_id Template id in the panel.
	 * @param array<int, string> $args Template arguments {0}, {1}, ….
	 */
	public function send_pattern( string $to, int $body_id, array $args ): SmsResult;
}
