<?php
/**
 * Rebuilds a captured cart from the WhatsApp reminder link and sends the shopper to the
 * checkout: https://store.example/?zanoo_cart=<token>&zr=<run id>&utm_source=zanoo…
 *
 * @package ZanooForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cart restore.
 */
final class Zanoo_Cart_Restore {

	const QUERY_VAR = 'zanoo_cart';

	/**
	 * Hooks (after Zanoo_Attribution::capture_from_url, which runs at priority 5).
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_loaded', array( __CLASS__, 'maybe_restore' ), 20 );
	}

	/**
	 * Handles ?zanoo_cart=<token>.
	 *
	 * @return void
	 */
	public static function maybe_restore() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Link from a WhatsApp message; the 128-bit token is the credential.
		if ( is_admin() || wp_doing_ajax() || ! isset( $_GET[ self::QUERY_VAR ] ) ) {
			return;
		}
		$token = sanitize_text_field( wp_unslash( $_GET[ self::QUERY_VAR ] ) );
		$keep  = self::kept_query_args( $_GET );
		// phpcs:enable

		if ( ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->session ) {
			return;
		}
		nocache_headers();

		$row = Zanoo_Util::is_cart_token( $token ) ? Zanoo_Cart_Store::get( $token ) : null;
		if ( ! $row ) {
			wc_add_notice( __( 'This cart link has expired. Your cart is shown below.', 'zanoo-for-woocommerce' ), 'notice' );
			self::redirect( wc_get_cart_url(), $keep );
		}
		if ( ! empty( $row['order_id'] ) ) {
			wc_add_notice( __( 'This cart has already been ordered. Thank you!', 'zanoo-for-woocommerce' ), 'notice' );
			self::redirect( wc_get_page_permalink( 'shop' ), $keep );
		}

		if ( ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}

		$missing = self::rebuild_cart( (array) $row['contents'] );
		WC()->session->set( Zanoo_Attribution::SESSION_TOKEN, $token );
		self::prefill_customer( $row );

		if ( $missing > 0 ) {
			wc_add_notice( __( 'Some items in your cart are no longer available and were removed.', 'zanoo-for-woocommerce' ), 'notice' );
		}
		self::redirect( WC()->cart->is_empty() ? wc_get_cart_url() : wc_get_checkout_url(), $keep );
	}

	/**
	 * Empties the cart and adds the saved items back.
	 *
	 * @param array $contents Saved items.
	 * @return int Items that could not be added.
	 */
	private static function rebuild_cart( array $contents ) {
		WC()->cart->empty_cart( false );
		$missing = 0;
		foreach ( $contents as $item ) {
			$product_id = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
			$quantity   = isset( $item['quantity'] ) ? max( 1, absint( $item['quantity'] ) ) : 1;
			$variation  = isset( $item['variation_id'] ) ? absint( $item['variation_id'] ) : 0;
			$attributes = isset( $item['variation'] ) && is_array( $item['variation'] ) ? array_map( 'sanitize_text_field', $item['variation'] ) : array();
			$product    = $product_id ? wc_get_product( $variation ? $variation : $product_id ) : null;
			if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
				++$missing;
				continue;
			}
			try {
				if ( false === WC()->cart->add_to_cart( $product_id, $quantity, $variation, $attributes ) ) {
					++$missing;
				}
			} catch ( Exception $e ) {
				++$missing;
			}
		}
		// add_to_cart() adds its own "added to cart" notices; the shopper only needs ours.
		wc_clear_notices();
		return $missing;
	}

	/**
	 * Fills empty checkout contact fields from the captured cart.
	 *
	 * @param array $row Cart row.
	 * @return void
	 */
	private static function prefill_customer( array $row ) {
		$customer = WC()->customer;
		if ( ! $customer ) {
			return;
		}
		if ( '' === $customer->get_billing_email() && '' !== $row['email'] ) {
			$customer->set_billing_email( $row['email'] );
		}
		if ( '' === $customer->get_billing_phone() && '' !== $row['phone'] ) {
			$customer->set_billing_phone( $row['phone'] );
		}
		if ( '' === $customer->get_billing_first_name() && '' !== $row['first_name'] ) {
			$customer->set_billing_first_name( $row['first_name'] );
		}
		if ( '' === $customer->get_billing_last_name() && '' !== $row['last_name'] ) {
			$customer->set_billing_last_name( $row['last_name'] );
		}
		$customer->save();
	}

	/**
	 * Campaign parameters carried over to the checkout URL (zr and utm_*).
	 *
	 * @param array $query $_GET.
	 * @return array
	 */
	public static function kept_query_args( array $query ) {
		$keep = array();
		foreach ( array( 'zr', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term' ) as $key ) {
			if ( isset( $query[ $key ] ) && is_string( $query[ $key ] ) ) {
				$value = 'zr' === $key ? Zanoo_Util::sanitize_zr( wp_unslash( $query[ $key ] ) ) : sanitize_text_field( wp_unslash( $query[ $key ] ) );
				if ( '' !== $value ) {
					$keep[ $key ] = rawurlencode( Zanoo_Util::truncate( $value, 100 ) );
				}
			}
		}
		return $keep;
	}

	/**
	 * Redirects and stops.
	 *
	 * @param string $url  Target.
	 * @param array  $args Query args to keep.
	 * @return void
	 */
	private static function redirect( $url, array $args ) {
		wp_safe_redirect( add_query_arg( $args, $url ) );
		exit;
	}
}
