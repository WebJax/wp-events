<?php
/**
 * Sanitize helpers for event meta.
 *
 * @package WPEvents
 */

namespace WPEvents;

/**
 * Shared sanitization callbacks.
 */
class Sanitizer {

	/**
	 * Sanitize to ISO 8601 datetime in the site timezone.
	 *
	 * datetime-local and other values without an offset are wall-clock times
	 * in the site timezone. strtotime() would read those as UTC, and wp_date()
	 * would then add the Copenhagen offset on top.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_iso8601( $value ) {
		$dt = self::parse_datetime( $value );
		if ( ! $dt ) {
			return '';
		}

		$formatted = wp_date( DATE_ATOM, $dt->getTimestamp(), wp_timezone() );
		return is_string( $formatted ) ? $formatted : '';
	}

	/**
	 * Restore a site-local ISO time that was stored one timezone-offset too late.
	 *
	 * Older saves parsed a local time as UTC, then formatted it in the site
	 * timezone. The UTC clock time of that stored instant is the time the
	 * editor showed. Only use this on those historical values.
	 *
	 * @param string $value Stored ISO 8601 datetime.
	 * @return string
	 */
	public static function local_iso_from_utc_wallclock( $value ) {
		$ts = strtotime( (string) $value );
		if ( ! $ts ) {
			return '';
		}

		try {
			$dt = new \DateTimeImmutable( gmdate( 'Y-m-d H:i:s', $ts ), wp_timezone() );
		} catch ( \Exception $e ) {
			unset( $e );
			return '';
		}

		$formatted = wp_date( DATE_ATOM, $dt->getTimestamp(), wp_timezone() );
		return is_string( $formatted ) ? $formatted : '';
	}

	/**
	 * Sanitize to Y-m-d date.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_date( $value ) {
		$dt = self::parse_datetime( $value );
		if ( ! $dt ) {
			return '';
		}

		$formatted = wp_date( 'Y-m-d', $dt->getTimestamp(), wp_timezone() );
		return is_string( $formatted ) ? $formatted : '';
	}

	/**
	 * Parse a datetime, treating offset-less values as site-local.
	 *
	 * @param mixed $value Raw value.
	 * @return \DateTimeImmutable|null
	 */
	private static function parse_datetime( $value ) {
		$v = trim( (string) $value );
		if ( '' === $v ) {
			return null;
		}

		try {
			if ( preg_match( '/(?:Z|[+-]\d{2}:?\d{2})$/i', $v ) ) {
				return new \DateTimeImmutable( $v );
			}

			return new \DateTimeImmutable( $v, wp_timezone() );
		} catch ( \Exception $e ) {
			unset( $e );
			return null;
		}
	}

	/**
	 * Sanitize phone number.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_phone( $value ) {
		$v = preg_replace( '/[^0-9+\-()\s]/', '', (string) $value );
		return trim( $v );
	}

	/**
	 * Sanitize array of IDs.
	 *
	 * @param mixed $value Raw value.
	 * @return int[]
	 */
	public static function sanitize_ids_array( $value ) {
		if ( is_string( $value ) ) {
			$maybe = json_decode( $value, true );
			if ( is_array( $maybe ) ) {
				$value = $maybe;
			}
		}
		if ( ! is_array( $value ) ) {
			return array();
		}
		return array_values( array_filter( array_map( 'absint', $value ) ) );
	}

	/**
	 * Sanitize array of URLs.
	 *
	 * @param mixed $value Raw value.
	 * @return string[]
	 */
	public static function sanitize_urls_array( $value ) {
		if ( is_string( $value ) ) {
			$maybe = json_decode( $value, true );
			if ( is_array( $maybe ) ) {
				$value = $maybe;
			}
		}
		if ( ! is_array( $value ) ) {
			return array();
		}
		return array_values( array_filter( array_map( 'esc_url_raw', $value ) ) );
	}

	/**
	 * Sanitize recurrence type against allowlist.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_recurrence_type( $value ) {
		$allowed = array( 'daily', 'weekly', 'monthly', 'yearly', 'custom', '' );
		$v       = sanitize_text_field( (string) $value );
		return in_array( $v, $allowed, true ) ? $v : '';
	}

	/**
	 * Sanitize event price.
	 *
	 * @param mixed $value Raw value.
	 * @return float|string
	 */
	public static function sanitize_price( $value ) {
		return is_numeric( $value ) ? (float) $value : '';
	}

	/**
	 * Sanitize currency code (3-letter).
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_currency( $value ) {
		$v = strtoupper( preg_replace( '/[^A-Z]/', '', (string) $value ) );
		return substr( $v, 0, 3 );
	}
}
