<?php
/**
 * Captures the cart once the shopper has typed a phone number on the checkout, so Zanoo
 * can send a WhatsApp reminder if they leave without ordering.
 *
 * The browser only tells us the contact details (wc-ajax=zanoo_capture_cart, nonce
 * checked); the cart itself is read from the WooCommerce session on the server.
 *
 * @package ZanooForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cart capture.
 */
final class Zanoo_Cart_Capture {

	const AJAX_ACTION = 'zanoo_capture_cart';
	const NONCE       = 'zanoo-capture-cart';
	const RATE_LIMIT  = 30; // Requests per session per 10 minutes.

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wc_ajax_' . self::AJAX_ACTION, array( __CLASS__, 'ajax_capture' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'woocommerce_cart_updated', array( __CLASS__, 'cart_changed' ) );
	}

	/**
	 * Whether capture runs at all.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return Zanoo_Connection::is_connected() && (bool) Zanoo_Settings::get( 'cart_capture' );
	}

	/**
	 * Loads the small capture script on the checkout page only.
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( ! self::enabled() || ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() ) {
			return;
		}
		wp_enqueue_script( 'zanoo-checkout', ZANOO_WC_URL . 'assets/js/zanoo-checkout.js', array(), ZANOO_WC_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_add_inline_script(
			'zanoo-checkout',
			'window.zanooCheckout = ' . wp_json_encode(
				array(
					'url'   => WC_AJAX::get_endpoint( self::AJAX_ACTION ),
					'nonce' => wp_create_nonce( self::NONCE ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Ajax: saves contact details with the current cart.
	 *
	 * @return void
	 */
	public static function ajax_capture() {
		if ( ! self::enabled() ) {
			wp_send_json( array( 'ok' => false, 'reason' => 'disabled' ), 200 );
		}
		if ( ! check_ajax_referer( self::NONCE, 'security', false ) ) {
			wp_send_json( array( 'ok' => false, 'reason' => 'nonce' ), 403 );
		}
		if ( ! WC()->session || ! WC()->cart || WC()->cart->is_empty() ) {
			wp_send_json( array( 'ok' => false, 'reason' => 'empty_cart' ), 200 );
		}
		if ( self::rate_limited() ) {
			wp_send_json( array( 'ok' => false, 'reason' => 'rate_limited' ), 429 );
		}

		$phone_raw = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
		if ( ! Zanoo_Util::is_valid_phone( $phone_raw ) ) {
			wp_send_json( array( 'ok' => false, 'reason' => 'phone' ), 200 );
		}
		$consent = ! empty( $_POST['consent'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['consent'] ) );
		if ( ! $consent && ! Zanoo_Settings::get( 'cart_before_consent' ) ) {
			wp_send_json( array( 'ok' => false, 'reason' => 'no_consent' ), 200 );
		}

		$email   = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$country = isset( $_POST['country'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['country'] ) ) ) : '';
		$data    = array(
			'phone'      => Zanoo_Util::clean_phone( $phone_raw ),
			'email'      => is_email( $email ) ? $email : '',
			'first_name' => isset( $_POST['first_name'] ) ? Zanoo_Util::truncate( sanitize_text_field( wp_unslash( $_POST['first_name'] ) ), 100 ) : '',
			'last_name'  => isset( $_POST['last_name'] ) ? Zanoo_Util::truncate( sanitize_text_field( wp_unslash( $_POST['last_name'] ) ), 100 ) : '',
			'country'    => preg_match( '/^[A-Z]{2}$/', $country ) ? $country : '',
			'consent'    => $consent ? 1 : 0,
			'zr'         => Zanoo_Attribution::current_zr(),
		);
		$token = self::session_token( true );
		Zanoo_Cart_Store::upsert( $token, array_merge( $data, self::cart_snapshot() ) );
		Zanoo_Events::queue_cart( $token, 5 );

		wp_send_json( array( 'ok' => true ), 200 );
	}

	/**
	 * Keeps the stored cart in step when items change after the phone was captured.
	 *
	 * @return void
	 */
	public static function cart_changed() {
		if ( ! self::enabled() || ! WC()->cart || WC()->cart->is_empty() ) {
			return;
		}
		$token = self::session_token( false );
		if ( '' === $token ) {
			return;
		}
		$row = Zanoo_Cart_Store::get( $token );
		if ( ! $row || '' === $row['phone'] || ! empty( $row['order_id'] ) ) {
			return;
		}
		$snapshot = self::cart_snapshot();
		if ( wp_json_encode( $snapshot['contents'] ) === wp_json_encode( $row['contents'] ) && (float) $snapshot['total'] === (float) $row['total'] ) {
			return;
		}
		Zanoo_Cart_Store::upsert( $token, $snapshot );
		Zanoo_Events::queue_cart( $token, 30 );
	}

	/**
	 * The session's cart token, created on demand.
	 *
	 * @param bool $create Create when missing.
	 * @return string
	 */
	public static function session_token( $create ) {
		$token = Zanoo_Attribution::current_cart_token();
		if ( '' === $token && $create && WC()->session ) {
			$token = Zanoo_Util::new_token();
			WC()->session->set( Zanoo_Attribution::SESSION_TOKEN, $token );
		}
		return $token;
	}

	/**
	 * The current cart as stored (and later sent as `cart.items`).
	 *
	 * @return array contents, currency, subtotal, total
	 */
	public static function cart_snapshot() {
		$contents = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			$product = isset( $item['data'] ) ? $item['data'] : null;
			if ( ! $product instanceof WC_Product ) {
				continue;
			}
			$image_id = $product->get_image_id();
			$image    = $image_id ? wp_get_attachment_image_url( $image_id, 'woocommerce_thumbnail' ) : '';
			$variant  = '';
			if ( ! empty( $item['variation'] ) && is_array( $item['variation'] ) ) {
				$variant = wc_get_formatted_variation( $item['variation'], true, false, true );
			}
			$contents[] = array(
				'product_id'   => (int) $item['product_id'],
				'variation_id' => (int) $item['variation_id'],
				'variation'    => isset( $item['variation'] ) && is_array( $item['variation'] ) ? array_map( 'strval', $item['variation'] ) : array(),
				'quantity'     => (int) $item['quantity'],
				'title'        => wp_strip_all_tags( $product->get_name() ),
				'variant'      => wp_strip_all_tags( (string) $variant ),
				'price'        => (float) wc_get_price_to_display( $product ),
				'sku'          => (string) $product->get_sku(),
				'imageUrl'     => $image ? (string) $image : '',
				'productUrl'   => (string) $product->get_permalink(),
			);
		}
		$totals = WC()->cart->get_totals();
		return array(
			'contents' => $contents,
			'currency' => get_woocommerce_currency(),
			'subtotal' => isset( $totals['subtotal'] ) ? (float) $totals['subtotal'] : 0.0,
			'total'    => isset( $totals['total'] ) ? (float) $totals['total'] : 0.0,
		);
	}

	/**
	 * Simple per-session limit against scripted abuse.
	 *
	 * @return bool
	 */
	private static function rate_limited() {
		$window = (int) floor( time() / 600 );
		$state  = WC()->session->get( 'zanoo_capture_rate' );
		$count  = ( is_array( $state ) && isset( $state['w'], $state['n'] ) && (int) $state['w'] === $window ) ? (int) $state['n'] : 0;
		WC()->session->set( 'zanoo_capture_rate', array( 'w' => $window, 'n' => $count + 1 ) );
		return $count >= self::RATE_LIMIT;
	}
}
