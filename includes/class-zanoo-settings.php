<?php
/**
 * Plugin settings (one option, `zanoo_settings`).
 *
 * @package ZanooForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads, defaults and sanitises the settings.
 */
final class Zanoo_Settings {

	const OPTION = 'zanoo_settings';

	/**
	 * Defaults. Text defaults are empty: the translated default is used at render time,
	 * so the shopper sees their language unless the owner wrote their own text.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'optin_enabled'        => true,
			'optin_label'          => '',
			'optin_marketing'      => true,
			'cart_capture'         => true,
			'cart_before_consent'  => true,
			'chat_enabled'         => false,
			'chat_number'          => '',
			'chat_greeting'        => '',
			'chat_include_page'    => true,
			'chat_label'           => '',
			'chat_show_label'      => false,
			'chat_position'        => 'right',
			'chat_color'           => '#25D366',
			'chat_pages'           => 'all',
			'chat_hide_mobile'     => false,
			'forms_cf7'            => true,
			'forms_elementor'      => true,
			'forms_wpforms'        => true,
			'forms_only_ids'       => '',
		);
	}

	/**
	 * All settings merged over the defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : null;
	}

	/**
	 * Text of the checkout checkbox.
	 *
	 * @return string
	 */
	public static function optin_label() {
		$label = trim( (string) self::get( 'optin_label' ) );
		if ( '' !== $label ) {
			return $label;
		}
		return self::get( 'optin_marketing' )
			? __( 'Send me order updates and offers on WhatsApp', 'zanoo-for-woocommerce' )
			: __( 'Send me order updates on WhatsApp', 'zanoo-for-woocommerce' );
	}

	/**
	 * Sanitises the settings form (register_setting callback).
	 *
	 * @param mixed $input Posted values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$out      = array();

		foreach ( array( 'optin_enabled', 'optin_marketing', 'cart_capture', 'cart_before_consent', 'chat_enabled', 'chat_include_page', 'chat_show_label', 'chat_hide_mobile', 'forms_cf7', 'forms_elementor', 'forms_wpforms' ) as $key ) {
			$out[ $key ] = ! empty( $input[ $key ] );
		}

		$out['optin_label']   = isset( $input['optin_label'] ) ? sanitize_text_field( wp_unslash( $input['optin_label'] ) ) : '';
		$out['chat_greeting'] = isset( $input['chat_greeting'] ) ? sanitize_text_field( wp_unslash( $input['chat_greeting'] ) ) : '';
		$out['chat_label']    = isset( $input['chat_label'] ) ? sanitize_text_field( wp_unslash( $input['chat_label'] ) ) : '';

		$number             = isset( $input['chat_number'] ) ? preg_replace( '/\D+/', '', (string) wp_unslash( $input['chat_number'] ) ) : '';
		$out['chat_number'] = ( strlen( $number ) >= 7 && strlen( $number ) <= 15 ) ? $number : '';
		if ( ! empty( $input['chat_number'] ) && '' === $out['chat_number'] ) {
			add_settings_error( self::OPTION, 'zanoo_chat_number', __( 'The WhatsApp number needs the country code and 7 to 15 digits, for example 919876543210.', 'zanoo-for-woocommerce' ) );
		}

		$position            = isset( $input['chat_position'] ) ? (string) $input['chat_position'] : '';
		$out['chat_position'] = in_array( $position, array( 'left', 'right' ), true ) ? $position : $defaults['chat_position'];

		$pages             = isset( $input['chat_pages'] ) ? (string) $input['chat_pages'] : '';
		$out['chat_pages'] = in_array( $pages, array( 'all', 'not_checkout', 'shop' ), true ) ? $pages : $defaults['chat_pages'];

		$color             = isset( $input['chat_color'] ) ? sanitize_hex_color( (string) $input['chat_color'] ) : '';
		$out['chat_color'] = $color ? $color : $defaults['chat_color'];

		// Form ids: numbers for Contact Form 7 and WPForms, short codes like "a1b2c3d" for Elementor.
		$ids = isset( $input['forms_only_ids'] ) ? preg_split( '/[\s,]+/', (string) wp_unslash( $input['forms_only_ids'] ) ) : array();
		$ids = array_filter(
			(array) $ids,
			static function ( $id ) {
				return 1 === preg_match( '/^[A-Za-z0-9_-]{1,40}$/', $id );
			}
		);
		$out['forms_only_ids'] = implode( ', ', array_unique( $ids ) );

		return $out;
	}
}
