<?php
/**
 * REST routes Zanoo calls on the store: the connect handshake and a status check.
 *
 * Authentication: the WooCommerce REST API keys Zanoo received through wc-auth
 * (HTTP Basic over HTTPS, or OAuth 1.0a over HTTP, exactly as for /wc/v3). The key's
 * user must be able to manage WooCommerce. On top of that, a connect started from this
 * plugin must echo the one-time `state` the plugin put in the dashboard URL.
 *
 * @package ZanooForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Routes under /wp-json/zanoo/v1.
 */
final class Zanoo_Rest {

	const NAMESPACE_V1 = 'zanoo/v1';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_filter( 'woocommerce_rest_is_request_to_rest_api', array( __CLASS__, 'allow_woocommerce_keys' ) );
	}

	/**
	 * Lets WooCommerce's API key authentication run for our namespace too.
	 *
	 * @param bool $is_wc_request What WooCommerce decided.
	 * @return bool
	 */
	public static function allow_woocommerce_keys( $is_wc_request ) {
		if ( $is_wc_request ) {
			return true;
		}
		return 0 === strpos( self::current_route(), self::NAMESPACE_V1 . '/' );
	}

	/**
	 * Route of the current REST request without the prefix, e.g. "zanoo/v1/connect".
	 *
	 * @return string
	 */
	private static function current_route() {
		global $wp;
		if ( isset( $wp ) && is_object( $wp ) && isset( $wp->query_vars['rest_route'] ) && is_string( $wp->query_vars['rest_route'] ) ) {
			return strtolower( trim( $wp->query_vars['rest_route'], '/' ) );
		}
		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return '';
		}
		$uri    = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
		$prefix = '/' . trim( rest_get_url_prefix(), '/' ) . '/';
		$pos    = strpos( $uri, $prefix );
		return false === $pos ? '' : strtolower( trim( substr( $uri, $pos + strlen( $prefix ) ), '/' ) );
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/connect',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'connect' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
					'args'                => array(
						'publicId'       => array(
							'type'     => 'string',
							'required' => true,
						),
						'signingSecret'  => array(
							'type'     => 'string',
							'required' => true,
						),
						'state'          => array( 'type' => 'string' ),
						'workspaceName'  => array( 'type' => 'string' ),
						'whatsappNumber' => array( 'type' => 'string' ),
					),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( __CLASS__, 'disconnect' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE_V1,
			'/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'status' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
	}

	/**
	 * Only users who can manage WooCommerce (the wc-auth key's user).
	 *
	 * @return bool|WP_Error
	 */
	public static function can_manage() {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}
		return new WP_Error( 'zanoo_forbidden', __( 'Sign in with WooCommerce API keys of a store manager.', 'zanoo-for-woocommerce' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * POST /zanoo/v1/connect.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function connect( $request ) {
		$result = self::handle_connect( (array) $request->get_json_params() + (array) $request->get_body_params() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( $result );
	}

	/**
	 * The connect logic, separate from WP_REST_Request for tests.
	 *
	 * @param array $params Body.
	 * @return array|WP_Error
	 */
	public static function handle_connect( array $params ) {
		$public_id = isset( $params['publicId'] ) && is_string( $params['publicId'] ) ? trim( $params['publicId'] ) : '';
		$secret    = isset( $params['signingSecret'] ) && is_string( $params['signingSecret'] ) ? trim( $params['signingSecret'] ) : '';
		$state     = isset( $params['state'] ) && is_string( $params['state'] ) ? trim( $params['state'] ) : '';

		if ( ! preg_match( '/^[A-Za-z0-9_-]{4,64}$/', $public_id ) ) {
			return new WP_Error( 'zanoo_bad_public_id', 'publicId must be 4-64 characters of A-Z, a-z, 0-9, _ or -.', array( 'status' => 400 ) );
		}
		if ( ! preg_match( '/^[A-Za-z0-9_\-+\/=]{32,256}$/', $secret ) ) {
			return new WP_Error( 'zanoo_bad_secret', 'signingSecret must be 32-256 base64url/hex characters.', array( 'status' => 400 ) );
		}
		if ( '' !== $state && ! Zanoo_Connection::verify_state( $state ) ) {
			return new WP_Error( 'zanoo_bad_state', 'The connect request does not match the one started in this store, or it expired. Start again from the plugin.', array( 'status' => 403 ) );
		}

		$number = isset( $params['whatsappNumber'] ) && is_string( $params['whatsappNumber'] ) ? preg_replace( '/\D+/', '', $params['whatsappNumber'] ) : '';
		Zanoo_Connection::save(
			array(
				'public_id'       => $public_id,
				'signing_secret'  => $secret,
				'workspace_name'  => isset( $params['workspaceName'] ) && is_string( $params['workspaceName'] ) ? sanitize_text_field( $params['workspaceName'] ) : '',
				'whatsapp_number' => ( strlen( $number ) >= 7 && strlen( $number ) <= 15 ) ? $number : '',
			)
		);
		Zanoo_Connection::clear_state();

		return array(
			'connected' => true,
			'publicId'  => $public_id,
			'store'     => self::store_info(),
		);
	}

	/**
	 * DELETE /zanoo/v1/connect: Zanoo disconnected the store.
	 *
	 * @return WP_REST_Response
	 */
	public static function disconnect() {
		Zanoo_Connection::clear();
		return rest_ensure_response( array( 'connected' => false ) );
	}

	/**
	 * GET /zanoo/v1/status: for Zanoo's "Test connection".
	 *
	 * @return WP_REST_Response
	 */
	public static function status() {
		return rest_ensure_response(
			array(
				'connected' => Zanoo_Connection::is_connected(),
				'publicId'  => Zanoo_Connection::public_id(),
				'store'     => self::store_info(),
			)
		);
	}

	/**
	 * Facts about the store Zanoo shows and uses (country = default for phone numbers).
	 *
	 * @return array
	 */
	public static function store_info() {
		global $wp_version;
		$settings = Zanoo_Settings::all();
		$hpos     = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

		return array(
			'url'           => home_url( '/' ),
			'name'          => get_bloginfo( 'name' ),
			'country'       => Zanoo_Events::store_country(),
			'currency'      => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
			'timezone'      => wp_timezone_string(),
			'locale'        => get_locale(),
			'pluginVersion' => ZANOO_WC_VERSION,
			'wpVersion'     => (string) $wp_version,
			'wcVersion'     => defined( 'WC_VERSION' ) ? WC_VERSION : '',
			'phpVersion'    => PHP_VERSION,
			'hpos'          => (bool) $hpos,
			'checkout'      => Zanoo_Checkout_Optin::uses_block_checkout() ? 'block' : 'classic',
			'features'      => array(
				'checkoutOptIn' => (bool) $settings['optin_enabled'],
				'cartCapture'   => (bool) $settings['cart_capture'],
				'chatButton'    => (bool) $settings['chat_enabled'],
				'forms'         => Zanoo_Forms::active_sources(),
			),
		);
	}
}
