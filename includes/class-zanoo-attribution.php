<?php
/**
 * Remembers the `zr` id from a Zanoo WhatsApp link and writes it on the order, so Zanoo
 * can credit a recovered order to the reminder that brought the shopper back.
 *
 * Order meta written (all visible in the WooCommerce REST API `meta_data`):
 * - zanoo_zr:              recipe run id from the link (`zr`), when present
 * - zanoo_cart_token:      the captured cart this order came from
 * - zanoo_whatsapp_optin:  'yes' / 'no' (see Zanoo_Checkout_Optin)
 *
 * @package ZanooForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Attribution.
 */
final class Zanoo_Attribution {

	const SESSION_ZR    = 'zanoo_zr';
	const SESSION_TOKEN = 'zanoo_cart_token';
	const COOKIE        = 'zanoo_zr';
	const COOKIE_DAYS   = 7;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_loaded', array( __CLASS__, 'capture_from_url' ), 5 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'write_order_meta' ), 10, 1 );
		add_action( 'woocommerce_store_api_checkout_update_order_meta', array( __CLASS__, 'write_order_meta' ), 10, 1 );
	}

	/**
	 * Stores `zr` from the landing URL in the WooCommerce session and a first-party cookie.
	 *
	 * @return void
	 */
	public static function capture_from_url() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only attribution id from a link; validated by pattern.
		$zr = isset( $_GET['zr'] ) ? Zanoo_Util::sanitize_zr( sanitize_text_field( wp_unslash( $_GET['zr'] ) ) ) : '';
		if ( '' === $zr ) {
			return;
		}
		self::remember( $zr );
	}

	/**
	 * Saves a zr for this visitor.
	 *
	 * @param string $zr Attribution id.
	 * @return void
	 */
	public static function remember( $zr ) {
		if ( function_exists( 'WC' ) && WC()->session ) {
			if ( ! WC()->session->has_session() ) {
				WC()->session->set_customer_session_cookie( true );
			}
			WC()->session->set( self::SESSION_ZR, $zr );
		}
		if ( ! headers_sent() ) {
			setcookie(
				self::COOKIE,
				$zr,
				array(
					'expires'  => time() + self::COOKIE_DAYS * DAY_IN_SECONDS,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => COOKIE_DOMAIN,
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
	}

	/**
	 * The visitor's zr ('' when none).
	 *
	 * @return string
	 */
	public static function current_zr() {
		if ( function_exists( 'WC' ) && WC()->session ) {
			$zr = Zanoo_Util::sanitize_zr( WC()->session->get( self::SESSION_ZR ) );
			if ( '' !== $zr ) {
				return $zr;
			}
		}
		return isset( $_COOKIE[ self::COOKIE ] ) ? Zanoo_Util::sanitize_zr( sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) ) : '';
	}

	/**
	 * The visitor's captured cart token ('' when none).
	 *
	 * @return string
	 */
	public static function current_cart_token() {
		if ( function_exists( 'WC' ) && WC()->session ) {
			$token = WC()->session->get( self::SESSION_TOKEN );
			return Zanoo_Util::is_cart_token( $token ) ? $token : '';
		}
		return '';
	}

	/**
	 * Writes zr and the cart token on a new order (classic and block checkout).
	 *
	 * @param WC_Order $order Order being created.
	 * @return void
	 */
	public static function write_order_meta( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$zr = self::current_zr();
		if ( '' !== $zr ) {
			$order->update_meta_data( 'zanoo_zr', $zr );
		}
		$token = self::current_cart_token();
		if ( '' !== $token ) {
			$order->update_meta_data( 'zanoo_cart_token', $token );
		}
	}

	/**
	 * Forgets attribution after an order so the next order isn't credited too.
	 *
	 * @return void
	 */
	public static function forget() {
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( self::SESSION_ZR, null );
			WC()->session->set( self::SESSION_TOKEN, null );
		}
		if ( isset( $_COOKIE[ self::COOKIE ] ) && ! headers_sent() ) {
			setcookie( self::COOKIE, '', time() - HOUR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN );
		}
	}
}
