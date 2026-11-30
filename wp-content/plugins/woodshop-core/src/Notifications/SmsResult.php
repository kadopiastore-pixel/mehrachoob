<?php
/**
 * Result of one SMS send.
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Notifications;

final class SmsResult {

	public function __construct(
		public readonly bool $ok,
		public readonly string $ref = '',
		public readonly string $error = '',
		public readonly bool $retryable = false
	) {}

	public static function sent( string $ref ): self {
		return new self( true, $ref );
	}

	public static function failed( string $error, bool $retryable ): self {
		return new self( false, '', $error, $retryable );
	}
}
