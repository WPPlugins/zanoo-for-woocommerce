<?php
/**
 * Floating "Chat on WhatsApp" button (a wa.me link; no JavaScript).
 *
 * @package ZanooForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Chat button.
 */
final class Zanoo_Chat_Button {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render' ) );
	}

	/**
	 * Number to chat with: the setting, else the number connected in Zanoo.
	 *
	 * @return string Digits only, '' when none.
	 */
	public static function number() {
		$number = (string) Zanoo_Settings::get( 'chat_number' );
		if ( '' === $number ) {
			$connection = Zanoo_Connection::get();
			$number     = isset( $connection['whatsapp_number'] ) ? (string) $connection['whatsapp_number'] : '';
		}
		return preg_replace( '/\D+/', '', $number );
	}

	/**
	 * Whether the button shows on this page.
	 *
	 * @return bool
	 */
	public static function visible() {
		if ( ! Zanoo_Settings::get( 'chat_enabled' ) || '' === self::number() || is_admin() ) {
			return false;
		}
		$pages = (string) Zanoo_Settings::get( 'chat_pages' );
		if ( 'not_checkout' === $pages && function_exists( 'is_checkout' ) && ( is_checkout() || is_cart() ) ) {
			return false;
		}
		if ( 'shop' === $pages && function_exists( 'is_woocommerce' ) && ! is_woocommerce() ) {
			return false;
		}
		return true;
	}

	/**
	 * Styles, only where the button shows.
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( self::visible() ) {
			wp_enqueue_style( 'zanoo-chat', ZANOO_WC_URL . 'assets/css/zanoo-chat.css', array(), ZANOO_WC_VERSION );
		}
	}

	/**
	 * wa.me link with the pre-filled message.
	 *
	 * @param string $number   Digits.
	 * @param string $greeting Message.
	 * @param string $page_url Page link to add, or ''.
	 * @return string
	 */
	public static function link( $number, $greeting, $page_url ) {
		$text = trim( $greeting . ( '' !== $page_url ? ' ' . $page_url : '' ) );
		$url  = 'https://wa.me/' . rawurlencode( $number );
		return '' === $text ? $url : $url . '?text=' . rawurlencode( $text );
	}

	/**
	 * Link of the page the shopper is on, so the team sees which product they mean.
	 *
	 * @return string
	 */
	private static function page_url() {
		if ( is_singular() ) {
			return (string) get_permalink();
		}
		if ( function_exists( 'is_shop' ) && is_shop() ) {
			return (string) wc_get_page_permalink( 'shop' );
		}
		if ( is_category() || is_tag() || is_tax() ) {
			$link = get_term_link( get_queried_object() );
			return is_wp_error( $link ) ? '' : (string) $link;
		}
		return '';
	}

	/**
	 * Prints the button.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! self::visible() ) {
			return;
		}
		$settings = Zanoo_Settings::all();
		$greeting = '' !== $settings['chat_greeting'] ? $settings['chat_greeting'] : __( 'Hi! I have a question.', 'zanoo-for-woocommerce' );
		$label    = '' !== $settings['chat_label'] ? $settings['chat_label'] : __( 'Chat with us', 'zanoo-for-woocommerce' );
		$page_url = $settings['chat_include_page'] ? self::page_url() : '';
		$classes = array( 'zanoo-chat', 'zanoo-chat--' . ( 'left' === $settings['chat_position'] ? 'left' : 'right' ) );
		if ( $settings['chat_show_label'] ) {
			$classes[] = 'zanoo-chat--labelled';
		}
		if ( $settings['chat_hide_mobile'] ) {
			$classes[] = 'zanoo-chat--hide-mobile';
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped below; the icon is a fixed string.
		printf(
			'<a class="%1$s" href="%2$s" target="_blank" rel="noopener" aria-label="%3$s" style="--zanoo-chat-bg:%4$s">%5$s%6$s</a>',
			esc_attr( implode( ' ', $classes ) ),
			esc_url( self::link( self::number(), $greeting, $page_url ) ),
			/* translators: %s: button text, e.g. "Chat with us". */
			esc_attr( sprintf( __( '%s (opens WhatsApp)', 'zanoo-for-woocommerce' ), $label ) ),
			esc_attr( $settings['chat_color'] ),
			'<svg class="zanoo-chat__icon" viewBox="0 0 32 32" width="28" height="28" aria-hidden="true" focusable="false"><path fill="currentColor" d="M16 3C8.8 3 3 8.7 3 15.8c0 2.5.7 4.9 2 6.9L3.3 29l6.5-1.7c1.9 1 4 1.6 6.2 1.6 7.2 0 13-5.7 13-12.8S23.2 3 16 3zm0 23.5c-2 0-3.9-.5-5.6-1.5l-.4-.2-3.9 1 1-3.8-.3-.4c-1.1-1.7-1.7-3.7-1.7-5.8C5.1 9.9 10 5.2 16 5.2s10.9 4.7 10.9 10.6S22 26.5 16 26.5zm6-7.9c-.3-.2-1.9-.9-2.2-1-.3-.1-.5-.2-.7.2-.2.3-.8 1-1 1.2-.2.2-.4.2-.7.1-.3-.2-1.4-.5-2.6-1.6-1-.9-1.6-1.9-1.8-2.2-.2-.3 0-.5.1-.7l.5-.6c.2-.2.2-.3.3-.6.1-.2 0-.4 0-.6l-1-2.4c-.3-.6-.5-.5-.7-.5h-.6c-.2 0-.6.1-.9.4-.3.3-1.1 1.1-1.1 2.7s1.2 3.1 1.3 3.3c.2.2 2.3 3.5 5.6 4.9.8.3 1.4.5 1.9.7.8.2 1.5.2 2.1.1.6-.1 1.9-.8 2.2-1.5.3-.7.3-1.4.2-1.5-.1-.2-.3-.2-.6-.4z"/></svg>',
			$settings['chat_show_label'] ? '<span class="zanoo-chat__label">' . esc_html( $label ) . '</span>' : ''
		);
	}
}
