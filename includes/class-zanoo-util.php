<?php
/**
 * Small pure helpers (no WordPress calls), unit tested.
 *
 * @package ZanooForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Phone, token and form helpers.
 */
final class Zanoo_Util {

	const MIN_PHONE_DIGITS = 7;
	const MAX_PHONE_DIGITS = 15;
	const MAX_FORM_FIELDS  = 30;
	const MAX_FIELD_LENGTH = 1000;

	/**
	 * Keeps a leading "+" (a leading "00" becomes "+") and drops everything but digits.
	 * The integration service normalises to E.164 with the store's country as the default.
	 *
	 * @param mixed $raw Number as typed.
	 * @return string
	 */
	public static function clean_phone( $raw ) {
		$text   = trim( (string) $raw );
		$digits = preg_replace( '/\D+/', '', $text );
		if ( '' === $digits ) {
			return '';
		}
		if ( '+' === substr( $text, 0, 1 ) ) {
			return '+' . $digits;
		}
		if ( '00' === substr( $digits, 0, 2 ) && strlen( $digits ) > 2 ) {
			return '+' . substr( $digits, 2 );
		}
		return $digits;
	}

	/**
	 * Whether a typed value looks like a phone number.
	 *
	 * @param mixed $raw Number as typed.
	 * @return bool
	 */
	public static function is_valid_phone( $raw ) {
		$text = trim( (string) $raw );
		if ( '' === $text || ! preg_match( '/^[+\d\s().\-]+$/', $text ) ) {
			return false;
		}
		$count = strlen( preg_replace( '/\D+/', '', self::clean_phone( $text ) ) );
		return $count >= self::MIN_PHONE_DIGITS && $count <= self::MAX_PHONE_DIGITS;
	}

	/**
	 * The `zr` attribution id from a Zanoo link (recipe run id), or '' when it isn't one.
	 *
	 * @param mixed $raw Query value.
	 * @return string
	 */
	public static function sanitize_zr( $raw ) {
		$value = is_string( $raw ) ? trim( $raw ) : '';
		return preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $value ) ? $value : '';
	}

	/**
	 * A cart token: 32 lowercase hex characters (128 random bits).
	 *
	 * @param mixed $raw Value to check.
	 * @return bool
	 */
	public static function is_cart_token( $raw ) {
		return is_string( $raw ) && 1 === preg_match( '/^[a-f0-9]{32}$/', $raw );
	}

	/**
	 * New random cart token.
	 *
	 * @return string
	 */
	public static function new_token() {
		return bin2hex( random_bytes( 16 ) );
	}

	/**
	 * Signature sent with every request to Zanoo:
	 * X-Zanoo-Signature: v1=hex(HMAC-SHA256(secret, "<timestamp>.<raw body>")).
	 *
	 * @param string $secret    Signing secret from the connect handshake.
	 * @param int    $timestamp Unix seconds, also sent as X-Zanoo-Timestamp.
	 * @param string $body      Exact JSON body.
	 * @return string
	 */
	public static function sign( $secret, $timestamp, $body ) {
		return 'v1=' . hash_hmac( 'sha256', (int) $timestamp . '.' . $body, (string) $secret );
	}

	/**
	 * UTC time in ISO 8601.
	 *
	 * @param int $timestamp Unix seconds.
	 * @return string
	 */
	public static function iso_time( $timestamp ) {
		return gmdate( 'Y-m-d\TH:i:s\Z', (int) $timestamp );
	}

	/**
	 * Cuts a string to a length, multibyte safe.
	 *
	 * @param mixed $value  Value.
	 * @param int   $length Max characters.
	 * @return string
	 */
	public static function truncate( $value, $length ) {
		$value = trim( (string) $value );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, $length );
		}
		return substr( $value, 0, $length );
	}

	/**
	 * Picks the phone number out of a submitted form.
	 *
	 * @param array $fields List of array( 'label', 'name', 'type', 'value' ).
	 * @return string Cleaned phone or ''.
	 */
	public static function find_phone( array $fields ) {
		$by_type = '';
		$by_name = '';
		foreach ( $fields as $field ) {
			$value = self::scalar_value( isset( $field['value'] ) ? $field['value'] : '' );
			if ( ! self::is_valid_phone( $value ) ) {
				continue;
			}
			$type = isset( $field['type'] ) ? strtolower( (string) $field['type'] ) : '';
			if ( '' === $by_type && in_array( $type, array( 'tel', 'phone' ), true ) ) {
				$by_type = $value;
			}
			if ( '' === $by_name && self::field_matches( $field, '/phone|mobile|whats\s*app|contact[\s_-]*(no|num)|cell|फ़ोन|फोन|मोबाइल/iu' ) ) {
				$by_name = $value;
			}
		}
		$found = '' !== $by_type ? $by_type : $by_name;
		return '' === $found ? '' : self::clean_phone( $found );
	}

	/**
	 * Picks the email address out of a submitted form.
	 *
	 * @param array $fields Fields.
	 * @return string
	 */
	public static function find_email( array $fields ) {
		foreach ( $fields as $field ) {
			$value = self::scalar_value( isset( $field['value'] ) ? $field['value'] : '' );
			if ( '' !== $value && false !== filter_var( $value, FILTER_VALIDATE_EMAIL ) ) {
				return strtolower( $value );
			}
		}
		return '';
	}

	/**
	 * Picks the person's name out of a submitted form.
	 *
	 * @param array $fields Fields.
	 * @return string
	 */
	public static function find_name( array $fields ) {
		foreach ( $fields as $field ) {
			$type = isset( $field['type'] ) ? strtolower( (string) $field['type'] ) : '';
			if ( in_array( $type, array( 'email', 'tel', 'phone', 'checkbox', 'acceptance' ), true ) ) {
				continue;
			}
			if ( self::field_matches( $field, '/(^|[\s_-])(full[\s_-]*)?name|your-name|नाम/iu' ) && ! self::field_matches( $field, '/company|business|user/i' ) ) {
				$value = self::scalar_value( isset( $field['value'] ) ? $field['value'] : '' );
				if ( '' !== $value ) {
					return self::truncate( $value, 100 );
				}
			}
		}
		return '';
	}

	/**
	 * True when the form has a ticked checkbox about WhatsApp (the shopper's opt-in).
	 *
	 * @param array $fields Fields.
	 * @return bool
	 */
	public static function has_whatsapp_consent( array $fields ) {
		foreach ( $fields as $field ) {
			$type = isset( $field['type'] ) ? strtolower( (string) $field['type'] ) : '';
			if ( ! in_array( $type, array( 'checkbox', 'acceptance', 'radio', 'gdpr-checkbox' ), true ) ) {
				continue;
			}
			$value  = isset( $field['value'] ) ? $field['value'] : '';
			$ticked = is_array( $value ) ? ! empty( array_filter( $value, 'strlen' ) ) : ! in_array( strtolower( trim( (string) $value ) ), array( '', '0', 'no', 'false', 'off' ), true );
			if ( ! $ticked ) {
				continue;
			}
			$haystack = array( $field );
			if ( is_array( $value ) ) {
				$haystack[] = array( 'label' => implode( ' ', $value ) );
			} else {
				$haystack[] = array( 'label' => (string) $value );
			}
			foreach ( $haystack as $candidate ) {
				if ( self::field_matches( $candidate, '/whats\s*app/i' ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Label => value map sent as `form.fields`. Skips files, passwords and empty values;
	 * keeps at most 30 fields of 1000 characters.
	 *
	 * @param array $fields Fields.
	 * @return array<string,string>
	 */
	public static function form_fields_for_payload( array $fields ) {
		$out = array();
		foreach ( $fields as $field ) {
			$type = isset( $field['type'] ) ? strtolower( (string) $field['type'] ) : '';
			if ( in_array( $type, array( 'file', 'upload', 'password', 'honeypot', 'recaptcha', 'captcha', 'hcaptcha', 'turnstile', 'submit', 'html', 'step', 'signature' ), true ) ) {
				continue;
			}
			$value = self::scalar_value( isset( $field['value'] ) ? $field['value'] : '' );
			if ( '' === $value ) {
				continue;
			}
			$label = '';
			foreach ( array( 'label', 'name' ) as $key ) {
				if ( '' === $label && ! empty( $field[ $key ] ) ) {
					$label = self::truncate( self::strip_tags( (string) $field[ $key ] ), 100 );
				}
			}
			if ( '' === $label ) {
				$label = 'Field ' . ( count( $out ) + 1 );
			}
			$base = $label;
			$n    = 2;
			while ( isset( $out[ $label ] ) ) {
				$label = $base . ' (' . $n . ')';
				++$n;
			}
			$out[ $label ] = self::truncate( $value, self::MAX_FIELD_LENGTH );
			if ( count( $out ) >= self::MAX_FORM_FIELDS ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Flattens a field value to a string.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function scalar_value( $value ) {
		if ( is_array( $value ) ) {
			$parts = array();
			foreach ( $value as $part ) {
				if ( is_scalar( $part ) && '' !== trim( (string) $part ) ) {
					$parts[] = trim( (string) $part );
				}
			}
			return implode( ', ', $parts );
		}
		if ( is_bool( $value ) ) {
			return $value ? 'yes' : '';
		}
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * Strips HTML tags (wp_strip_all_tags() when WordPress is loaded).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function strip_tags( $text ) {
		if ( function_exists( 'wp_strip_all_tags' ) ) {
			return wp_strip_all_tags( $text );
		}
		return trim( strip_tags( $text ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Only without WordPress (unit tests).
	}

	/**
	 * Whether a field's label or name matches a pattern.
	 *
	 * @param array  $field   Field.
	 * @param string $pattern Regex.
	 * @return bool
	 */
	private static function field_matches( array $field, $pattern ) {
		foreach ( array( 'label', 'name' ) as $key ) {
			if ( ! empty( $field[ $key ] ) && is_string( $field[ $key ] ) && preg_match( $pattern, $field[ $key ] ) ) {
				return true;
			}
		}
		return false;
	}
}

