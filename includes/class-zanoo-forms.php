<?php
/**
 * Sends website form submissions that include a phone number to Zanoo as leads
 * (Contact Form 7, Elementor Pro Forms, WPForms).
 *
 * A submission counts as a WhatsApp opt-in only when the form has a ticked checkbox
 * whose label mentions WhatsApp (e.g. "Send me updates on WhatsApp").
 *
 * @package ZanooForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Form capture.
 */
final class Zanoo_Forms {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wpcf7_submit', array( __CLASS__, 'from_cf7' ), 20, 2 );
		add_action( 'elementor_pro/forms/new_record', array( __CLASS__, 'from_elementor' ), 20, 1 );
		add_action( 'wpforms_process_complete', array( __CLASS__, 'from_wpforms' ), 20, 3 );
	}

	/**
	 * Which form plugins are installed and switched on here.
	 *
	 * @return array{cf7: bool, elementor: bool, wpforms: bool}
	 */
	public static function active_sources() {
		$settings = Zanoo_Settings::all();
		return array(
			'cf7'       => defined( 'WPCF7_VERSION' ) && (bool) $settings['forms_cf7'],
			'elementor' => defined( 'ELEMENTOR_PRO_VERSION' ) && (bool) $settings['forms_elementor'],
			'wpforms'   => function_exists( 'wpforms' ) && (bool) $settings['forms_wpforms'],
		);
	}

	/**
	 * Contact Form 7.
	 *
	 * @param WPCF7_ContactForm $form   Form.
	 * @param array             $result Submission result.
	 * @return void
	 */
	public static function from_cf7( $form, $result ) {
		if ( ! Zanoo_Settings::get( 'forms_cf7' ) || ! is_object( $form ) || ! class_exists( 'WPCF7_Submission' ) ) {
			return;
		}
		$status = is_array( $result ) && isset( $result['status'] ) ? $result['status'] : '';
		if ( ! in_array( $status, array( 'mail_sent', 'mail_failed' ), true ) ) {
			return; // Spam, validation errors and aborted submissions are ignored.
		}
		$submission = WPCF7_Submission::get_instance();
		if ( ! $submission ) {
			return;
		}
		$posted = (array) $submission->get_posted_data();
		$fields = array();
		foreach ( $form->scan_form_tags() as $tag ) {
			if ( empty( $tag->name ) || ! array_key_exists( $tag->name, $posted ) ) {
				continue;
			}
			$label    = ( 'acceptance' === $tag->basetype && ! empty( $tag->content ) ) ? $tag->content : $tag->name;
			$fields[] = array(
				'name'  => $tag->name,
				'label' => $label,
				'type'  => $tag->basetype,
				'value' => $posted[ $tag->name ],
			);
		}
		self::submit( 'cf7', (string) $form->id(), (string) $form->title(), $fields );
	}

	/**
	 * Elementor Pro Forms.
	 *
	 * @param object $record Elementor form record.
	 * @return void
	 */
	public static function from_elementor( $record ) {
		if ( ! Zanoo_Settings::get( 'forms_elementor' ) || ! is_object( $record ) || ! method_exists( $record, 'get' ) ) {
			return;
		}
		$fields = array();
		foreach ( (array) $record->get( 'fields' ) as $id => $field ) {
			$fields[] = array(
				'name'  => isset( $field['id'] ) ? (string) $field['id'] : (string) $id,
				'label' => isset( $field['title'] ) ? (string) $field['title'] : '',
				'type'  => isset( $field['type'] ) ? (string) $field['type'] : '',
				'value' => isset( $field['raw_value'] ) && '' !== $field['raw_value'] ? $field['raw_value'] : ( isset( $field['value'] ) ? $field['value'] : '' ),
			);
		}
		$form_id = method_exists( $record, 'get_form_settings' ) ? (string) $record->get_form_settings( 'id' ) : '';
		$name    = method_exists( $record, 'get_form_settings' ) ? (string) $record->get_form_settings( 'form_name' ) : '';
		self::submit( 'elementor', $form_id, $name, $fields );
	}

	/**
	 * WPForms.
	 *
	 * @param array $wp_fields Processed fields.
	 * @param array $entry     Raw entry.
	 * @param array $form_data Form settings.
	 * @return void
	 */
	public static function from_wpforms( $wp_fields, $entry, $form_data ) {
		if ( ! Zanoo_Settings::get( 'forms_wpforms' ) || ! is_array( $wp_fields ) ) {
			return;
		}
		$fields = array();
		foreach ( $wp_fields as $id => $field ) {
			$fields[] = array(
				'name'  => isset( $field['id'] ) ? (string) $field['id'] : (string) $id,
				'label' => isset( $field['name'] ) ? (string) $field['name'] : '',
				'type'  => isset( $field['type'] ) ? (string) $field['type'] : '',
				'value' => isset( $field['value'] ) ? $field['value'] : '',
			);
		}
		$form_id = is_array( $form_data ) && isset( $form_data['id'] ) ? (string) $form_data['id'] : '';
		$name    = is_array( $form_data ) && isset( $form_data['settings']['form_title'] ) ? (string) $form_data['settings']['form_title'] : '';
		self::submit( 'wpforms', $form_id, $name, $fields );
	}

	/**
	 * Whether a form is in scope ("Only these forms" setting).
	 *
	 * @param string $form_id Form id.
	 * @return bool
	 */
	public static function form_allowed( $form_id ) {
		$only = trim( (string) Zanoo_Settings::get( 'forms_only_ids' ) );
		if ( '' === $only ) {
			return true;
		}
		$ids = array_filter( array_map( 'trim', explode( ',', $only ) ) );
		return in_array( (string) $form_id, $ids, true );
	}

	/**
	 * Body for POST …/storefront/{publicId}/opt-in from a website form.
	 *
	 * @param string $provider 'cf7' | 'elementor' | 'wpforms'.
	 * @param string $form_id  Form id.
	 * @param string $name     Form title.
	 * @param array  $fields   Normalised fields.
	 * @param string $country  Store country.
	 * @param string $home     Store URL.
	 * @param string $page_url Page the form was on, or ''.
	 * @return array|null Null when the form has no phone number.
	 */
	public static function payload( $provider, $form_id, $name, array $fields, $country, $home, $page_url ) {
		$phone = Zanoo_Util::find_phone( $fields );
		if ( '' === $phone ) {
			return null;
		}
		$consent  = Zanoo_Util::has_whatsapp_consent( $fields );
		$customer = array_filter(
			array(
				'email' => Zanoo_Util::find_email( $fields ),
				'name'  => Zanoo_Util::find_name( $fields ),
			),
			'strlen'
		);
		$payload  = array(
			'phone'     => $phone,
			'consent'   => $consent,
			'marketing' => $consent,
			'source'    => 'woo_form',
			'hp'        => '',
			'country'   => (string) $country,
			'store'     => $home,
			'form'      => array(
				'name'     => '' !== trim( $name ) ? Zanoo_Util::truncate( $name, 120 ) : ucfirst( $provider ) . ' form ' . $form_id,
				'provider' => $provider,
				'id'       => (string) $form_id,
				'fields'   => (object) Zanoo_Util::form_fields_for_payload( $fields ),
			),
		);
		if ( $customer ) {
			$payload['customer'] = $customer;
		}
		if ( '' !== $page_url ) {
			$payload['pageUrl'] = $page_url;
		}
		return $payload;
	}

	/**
	 * Queues the lead.
	 *
	 * @param string $provider Provider.
	 * @param string $form_id  Form id.
	 * @param string $name     Form title.
	 * @param array  $fields   Fields.
	 * @return void
	 */
	private static function submit( $provider, $form_id, $name, array $fields ) {
		if ( ! Zanoo_Connection::is_connected() || ! self::form_allowed( $form_id ) ) {
			return;
		}
		$payload = self::payload( $provider, $form_id, $name, $fields, Zanoo_Events::store_country(), home_url( '/' ), self::referer() );
		if ( null !== $payload ) {
			Zanoo_Events::queue_optin( $payload );
		}
	}

	/**
	 * The page the form was submitted from, if it is on this site.
	 *
	 * @return string
	 */
	private static function referer() {
		$referer = wp_get_referer();
		if ( ! $referer ) {
			return '';
		}
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return wp_parse_url( $referer, PHP_URL_HOST ) === $host ? esc_url_raw( strtok( $referer, '?#' ) ) : '';
	}
}
