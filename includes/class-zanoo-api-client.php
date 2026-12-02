<?php
/**
 * Signed requests from the store to Zanoo's storefront endpoints.
 *
 * @package ZanooForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * POST {ZANOO_API_BASE}/api/v1/integrations/webhooks/storefront/{publicId}/{cart|opt-in}
 */
final class Zanoo_Api_Client {

	const TIMEOUT = 8;

	/**
	 * Endpoint URL for a kind ('cart' or 'opt-in').
	 *
	 * @param string $public_id Connection publicId.
	 * @param string $kind      'cart' or 'opt-in'.
	 * @return string
	 */
	public static function endpoint( $public_id, $kind ) {
		return rtrim( ZANOO_API_BASE, '/' ) . '/api/v1/integrations/webhooks/storefront/' . rawurlencode( $public_id ) . '/' . ( 'cart' === $kind ? 'cart' : 'opt-in' );
	}

	/**
	 * Headers for a body: JSON, timestamp and HMAC signature.
	 *
	 * @param string $body      Exact JSON body.
	 * @param string $secret    Signing secret.
	 * @param int    $timestamp Unix seconds.
	 * @return array
	 */
	public static function headers( $body, $secret, $timestamp ) {
		return array(
			'Content-Type'      => 'application/json',
			'Accept'            => 'application/json',
			'X-Zanoo-Timestamp' => (string) (int) $timestamp,
			'X-Zanoo-Signature' => Zanoo_Util::sign( $secret, $timestamp, $body ),
			'X-Zanoo-Plugin'    => 'woocommerce/' . ZANOO_WC_VERSION,
		);
	}

	/**
	 * Sends a payload. Never throws.
	 *
	 * @param string $kind    'cart' or 'opt-in'.
	 * @param array  $payload Body.
	 * @return array{ok: bool, status: int, retry: bool}
	 */
	public static function post( $kind, array $payload ) {
		if ( ! Zanoo_Connection::is_connected() ) {
			return array( 'ok' => false, 'status' => 0, 'retry' => false );
		}

		$body     = wp_json_encode( $payload );
		$response = wp_remote_post(
			self::endpoint( Zanoo_Connection::public_id(), $kind ),
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'headers'     => self::headers( $body, Zanoo_Connection::signing_secret(), time() ),
				'body'        => $body,
				'user-agent'  => 'ZanooForWooCommerce/' . ZANOO_WC_VERSION . '; ' . home_url( '/' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array( 'ok' => false, 'status' => 0, 'retry' => true );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		return array(
			'ok'     => $status >= 200 && $status < 300,
			'status' => $status,
			// 404 = the connection was removed in Zanoo; 4xx other than 408/429 won't succeed on retry.
			'retry'  => 0 === $status || 408 === $status || 429 === $status || $status >= 500,
		);
	}
}
