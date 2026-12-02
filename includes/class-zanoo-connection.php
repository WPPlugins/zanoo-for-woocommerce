<?php
/**
 * The link to a Zanoo workspace: publicId, signing secret, and the one-time state
 * used while connecting.
 *
 * @package ZanooForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Connection storage (options `zanoo_connection` and `zanoo_connect_state`, not autoloaded).
 */
final class Zanoo_Connection {

	const OPTION       = 'zanoo_connection';
	const STATE_OPTION = 'zanoo_connect_state';
	const STATE_TTL    = 3600;

	/**
	 * Stored connection.
	 *
	 * @return array
	 */
	public static function get() {
		$value = get_option( self::OPTION, array() );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Whether the store is connected.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		$c = self::get();
		return ! empty( $c['public_id'] ) && ! empty( $c['signing_secret'] );
	}

	/**
	 * The connection's publicId ('' when not connected).
	 *
	 * @return string
	 */
	public static function public_id() {
		$c = self::get();
		return isset( $c['public_id'] ) ? (string) $c['public_id'] : '';
	}

	/**
	 * The signing secret ('' when not connected). Never shown or returned by any API.
	 *
	 * @return string
	 */
	public static function signing_secret() {
		$c = self::get();
		return isset( $c['signing_secret'] ) ? (string) $c['signing_secret'] : '';
	}

	/**
	 * Saves the connection sent by Zanoo.
	 *
	 * @param array $data public_id, signing_secret, workspace_name, whatsapp_number.
	 * @return void
	 */
	public static function save( array $data ) {
		$current = self::get();
		$record  = array(
			'public_id'       => (string) $data['public_id'],
			'signing_secret'  => (string) $data['signing_secret'],
			'workspace_name'  => isset( $data['workspace_name'] ) ? (string) $data['workspace_name'] : '',
			'whatsapp_number' => isset( $data['whatsapp_number'] ) ? (string) $data['whatsapp_number'] : '',
			'connected_at'    => ( ! empty( $current['connected_at'] ) && isset( $current['public_id'] ) && $current['public_id'] === $data['public_id'] ) ? (int) $current['connected_at'] : time(),
			'updated_at'      => time(),
		);
		update_option( self::OPTION, $record, false );
	}

	/**
	 * Forgets the connection (disconnect from either side).
	 *
	 * @return void
	 */
	public static function clear() {
		delete_option( self::OPTION );
		delete_option( self::STATE_OPTION );
	}

	/**
	 * Starts a connect attempt: a random one-time state, stored only as a hash.
	 *
	 * @param int $user_id Admin who pressed Connect.
	 * @return string The raw state (64 hex characters) to put in the dashboard URL.
	 */
	public static function create_state( $user_id ) {
		$state = bin2hex( random_bytes( 32 ) );
		update_option(
			self::STATE_OPTION,
			array(
				'hash'    => hash( 'sha256', $state ),
				'expires' => time() + self::STATE_TTL,
				'user_id' => (int) $user_id,
			),
			false
		);
		return $state;
	}

	/**
	 * Whether a connect attempt started here is still waiting for Zanoo.
	 *
	 * @return bool
	 */
	public static function has_pending_state() {
		$pending = get_option( self::STATE_OPTION, array() );
		return is_array( $pending ) && ! empty( $pending['hash'] ) && (int) $pending['expires'] >= time();
	}

	/**
	 * Checks a state sent back by Zanoo (constant time, unexpired).
	 *
	 * @param string $state Raw state.
	 * @return bool
	 */
	public static function verify_state( $state ) {
		$pending = get_option( self::STATE_OPTION, array() );
		if ( ! is_array( $pending ) || empty( $pending['hash'] ) || ! is_string( $state ) || '' === $state ) {
			return false;
		}
		if ( (int) $pending['expires'] < time() ) {
			return false;
		}
		return hash_equals( (string) $pending['hash'], hash( 'sha256', $state ) );
	}

	/**
	 * Ends the connect attempt.
	 *
	 * @return void
	 */
	public static function clear_state() {
		delete_option( self::STATE_OPTION );
	}

	/**
	 * The Zanoo dashboard page that starts WooCommerce's key approval (wc-auth) for this store.
	 *
	 * @param string $state      Raw state from create_state().
	 * @param string $return_url Plugin settings page.
	 * @return string
	 */
	public static function dashboard_connect_url( $state, $return_url ) {
		return add_query_arg(
			array(
				'store'          => rawurlencode( home_url( '/' ) ),
				'state'          => rawurlencode( $state ),
				'return'         => rawurlencode( $return_url ),
				'plugin_version' => rawurlencode( ZANOO_WC_VERSION ),
			),
			trailingslashit( ZANOO_APP_URL ) . 'settings/integrations/woocommerce'
		);
	}
}
