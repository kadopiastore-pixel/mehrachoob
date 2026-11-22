<?php
/**
 * Audit log (PRD FR-3.14): who changed what, before/after, from which IP.
 *
 * Usage: AuditLog::record( 'price.update', 'product', $id, $before, $after );
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Audit;

final class AuditLog {

	public const TABLE = 'ws_audit_log';

	/**
	 * Write one audit row.
	 *
	 * @param string                    $action      Dotted action name, e.g. "price.update".
	 * @param string                    $object_type Object kind, e.g. "product", "supplier".
	 * @param int|null                  $object_id   Object ID, if any.
	 * @param array<string, mixed>|null $before      Values before the change.
	 * @param array<string, mixed>|null $after       Values after the change.
	 * @param int|null                  $actor_id    User ID; defaults to the current user.
	 * @return int Inserted row ID, or 0 on failure.
	 */
	public static function record(
		string $action,
		string $object_type,
		?int $object_id = null,
		?array $before = null,
		?array $after = null,
		?int $actor_id = null
	): int {
		global $wpdb;

		if ( null === $actor_id ) {
			$current  = get_current_user_id();
			$actor_id = $current > 0 ? $current : null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ok = $wpdb->insert(
			$wpdb->prefix . self::TABLE,
			array(
				'actor_id'    => $actor_id,
				'action'      => substr( $action, 0, 48 ),
				'object_type' => substr( $object_type, 0, 24 ),
				'object_id'   => $object_id,
				'before_json' => null === $before ? null : wp_json_encode( $before, JSON_UNESCAPED_UNICODE ),
				'after_json'  => null === $after ? null : wp_json_encode( $after, JSON_UNESCAPED_UNICODE ),
				'ip'          => self::packed_ip(),
				'created_at'  => current_time( 'mysql', true ),
			)
		);

		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Only the keys that changed, for a compact before/after pair.
	 *
	 * @param array<string, mixed> $before
	 * @param array<string, mixed> $after
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>}
	 */
	public static function diff( array $before, array $after ): array {
		$b = array();
		$a = array();
		foreach ( array_unique( array_merge( array_keys( $before ), array_keys( $after ) ) ) as $key ) {
			$old = $before[ $key ] ?? null;
			$new = $after[ $key ] ?? null;
			if ( $old !== $new ) {
				$b[ $key ] = $old;
				$a[ $key ] = $new;
			}
		}
		return array( $b, $a );
	}

	private static function packed_ip(): ?string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( '' === $ip || false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return null;
		}
		$packed = inet_pton( $ip );
		return false === $packed ? null : $packed;
	}
}
