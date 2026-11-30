<?php
/**
 * Melipayamak adapter (Q6): shared service line ("خط خدماتی اشتراکی"), pattern
 * messages through the console REST API with an API key.
 *
 *   POST https://console.melipayamak.com/api/send/shared/{API_KEY}
 *   { "bodyId": 123456, "to": "09121234567", "args": ["…", "…"] }
 *   → { "recId": 1234567890123, "status": "…" }
 *
 * The key lives only in wp-config.php: define( 'WS_MELIPAYAMAK_API_KEY', '…' ).
 *
 * @package Woodshop\Core
 */

declare(strict_types=1);

namespace Woodshop\Core\Notifications;

final class MeliPayamak implements SmsGatewayInterface {

	private const ENDPOINT = 'https://console.melipayamak.com/api/send/shared/';

	public function ready(): bool {
		return '' !== self::key();
	}

	private static function key(): string {
		return defined( 'WS_MELIPAYAMAK_API_KEY' ) ? trim( (string) constant( 'WS_MELIPAYAMAK_API_KEY' ) ) : '';
	}

	public function send_pattern( string $to, int $body_id, array $args ): SmsResult {
		if ( ! $this->ready() ) {
			return SmsResult::failed( 'no_api_key', false );
		}
		$response = wp_remote_post(
			self::ENDPOINT . rawurlencode( self::key() ),
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => (string) wp_json_encode(
					array(
						'bodyId' => $body_id,
						'to'     => $to,
						'args'   => array_values( $args ),
					)
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return SmsResult::failed( 'http: ' . $response->get_error_message(), true );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$rec  = is_array( $body ) && isset( $body['recId'] ) ? (string) $body['recId'] : '';
		// recId is a long id on success; small numbers are panel error codes.
		if ( $code >= 200 && $code < 300 && 1 === preg_match( '/^\d{5,}$/', $rec ) ) {
			return SmsResult::sent( $rec );
		}
		$status = is_array( $body ) && isset( $body['status'] ) ? (string) $body['status'] : '';
		return SmsResult::failed( substr( "http $code rec $rec $status", 0, 250 ), $code >= 500 || 429 === $code );
	}
}
