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
	 * Sanitize a list of Y-m-d dates.
	 *
	 * Empty values are dropped. Duplicates are removed and the list is sorted
	 * so occurrence matching stays stable.
	 *
	 * @param mixed $value Raw value.
	 * @return string[]
	 */
	public static function sanitize_dates_array( $value ) {
		if ( is_string( $value ) ) {
			$maybe = json_decode( $value, true );
			if ( is_array( $maybe ) ) {
				$value = $maybe;
			}
		}
		if ( ! is_array( $value ) ) {
			return array();
		}

		$dates = array();
		foreach ( $value as $item ) {
			$date = self::sanitize_date( $item );
			if ( '' !== $date ) {
				$dates[ $date ] = $date;
			}
		}

		$dates = array_values( $dates );
		sort( $dates );

		return array_slice( $dates, 0, 200 );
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
	 * Sanitize event status. An empty value stays empty so a REST save does not
	 * invent "scheduled" for an event that has no stored status.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_event_status( $value ) {
		$allowed = array( 'scheduled', 'cancelled', 'postponed', 'rescheduled', 'sold_out', 'completed' );
		$v       = sanitize_key( (string) $value );
		if ( '' === $v ) {
			return '';
		}
		return in_array( $v, $allowed, true ) ? $v : 'scheduled';
	}

	/**
	 * Store a checkbox as the strings the frontend compares with '1'.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_checkbox_flag( $value ) {
		if ( true === $value || 1 === $value || '1' === (string) $value ) {
			return '1';
		}
		return '0';
	}

	/**
	 * Store a registration deadline as Y-m-d H:i:s without shifting the clock.
	 *
	 * The classic editor saved the typed clock time with date(), which is UTC
	 * in WordPress, and the frontend compares it with strtotime(). Converting
	 * to the site timezone would move existing deadlines.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_deadline( $value ) {
		$v = trim( str_replace( 'T', ' ', (string) $value ) );
		if ( '' === $v ) {
			return '';
		}
		if ( preg_match( '/^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2})(?::(\d{2}))?$/', $v, $m ) ) {
			$seconds = ( isset( $m[3] ) && '' !== $m[3] ) ? $m[3] : '00';
			return $m[1] . ' ' . $m[2] . ':' . $seconds;
		}
		return '';
	}

	/**
	 * Store member prices as product ID => amount.
	 *
	 * REST sends a list of {product_id, price} because an empty JSON object
	 * and numeric keys do not round-trip through the meta schema. Classic
	 * saves and existing rows are still the associative map.
	 *
	 * @param mixed $value Raw value.
	 * @return array<int,string>
	 */
	public static function sanitize_member_prices( $value ) {
		if ( is_string( $value ) ) {
			$decoded = json_decode( $value, true );
			if ( is_array( $decoded ) ) {
				$value = $decoded;
			}
		}
		if ( is_object( $value ) ) {
			$value = (array) $value;
		}
		if ( ! is_array( $value ) ) {
			return array();
		}

		$prices = array();
		if ( array_is_list( $value ) ) {
			foreach ( $value as $row ) {
				if ( is_object( $row ) ) {
					$row = (array) $row;
				}
				if ( ! is_array( $row ) ) {
					continue;
				}
				$product_id = isset( $row['product_id'] ) ? absint( $row['product_id'] ) : 0;
				$amount     = isset( $row['price'] ) ? $row['price'] : '';
				$formatted  = self::format_member_price( $amount );
				if ( $product_id > 0 && null !== $formatted ) {
					$prices[ $product_id ] = $formatted;
				}
			}
			return $prices;
		}

		foreach ( $value as $product_id => $amount ) {
			$product_id = absint( $product_id );
			$formatted  = self::format_member_price( $amount );
			if ( $product_id > 0 && null !== $formatted ) {
				$prices[ $product_id ] = $formatted;
			}
		}
		return $prices;
	}

	/**
	 * Expose stored member prices as a REST list.
	 *
	 * @param mixed            $value   Stored map or empty value.
	 * @param \WP_REST_Request $request Request object.
	 * @param array            $args    Field args.
	 * @return array<int,array{product_id:int,price:string}>
	 */
	public static function prepare_member_prices( $value, $request, $args ) {
		unset( $request, $args );
		if ( is_object( $value ) ) {
			$value = (array) $value;
		}
		if ( ! is_array( $value ) ) {
			return array();
		}

		$rows = array();
		if ( array_is_list( $value ) ) {
			foreach ( $value as $row ) {
				if ( is_object( $row ) ) {
					$row = (array) $row;
				}
				if ( ! is_array( $row ) ) {
					continue;
				}
				$product_id = isset( $row['product_id'] ) ? absint( $row['product_id'] ) : 0;
				$amount     = isset( $row['price'] ) ? $row['price'] : '';
				if ( $product_id > 0 && is_numeric( $amount ) ) {
					$rows[] = array(
						'product_id' => $product_id,
						'price'      => (string) $amount,
					);
				}
			}
			return $rows;
		}

		foreach ( $value as $product_id => $amount ) {
			$product_id = absint( $product_id );
			if ( $product_id <= 0 || ! is_numeric( $amount ) ) {
				continue;
			}
			$rows[] = array(
				'product_id' => $product_id,
				'price'      => (string) $amount,
			);
		}
		return $rows;
	}

	/**
	 * Format a member price. Zero is a valid free member ticket.
	 *
	 * @param mixed $amount Raw amount.
	 * @return string|null
	 */
	private static function format_member_price( $amount ) {
		if ( is_bool( $amount ) || ! is_numeric( $amount ) ) {
			return null;
		}
		if ( function_exists( 'wc_format_decimal' ) ) {
			$formatted = wc_format_decimal( $amount );
			if ( ! is_numeric( $formatted ) ) {
				return null;
			}
			return (string) $formatted;
		}
		return (string) (float) $amount;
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
