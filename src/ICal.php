<?php
/**
 * iCal export and feed handling.
 *
 * @package WPEvents
 */

namespace WPEvents;

/**
 * iCalendar (.ics) generation and REST feed.
 */
class ICal {

	/**
	 * Initialize iCal export functionality
	 */
	public static function init() {
		// Add download query var.
		add_filter( 'query_vars', array( __CLASS__, 'add_query_vars' ) );

		// Handle iCal download requests.
		add_action( 'template_redirect', array( __CLASS__, 'handle_ical_download' ) );

		// Register REST endpoint for feed.
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
	}

	/**
	 * Add custom query vars
	 * @param array $vars
	 */
	public static function add_query_vars( $vars ) {
		$vars[] = 'ical_download';
		$vars[] = 'event_id';
		return $vars;
	}

	/**
	 * Handle iCal download requests
	 */
	public static function handle_ical_download() {
		if ( get_query_var( 'ical_download' ) !== '1' ) {
			return;
		}

		$event_id = get_query_var( 'event_id' );
		if ( ! $event_id ) {
			return;
		}

		$event = get_post( $event_id );
		if ( ! $event || 'event' !== $event->post_type ) {
			return;
		}

		// Ensure the event is publicly viewable or the current user can read it.
		$is_published          = ( 'publish' === $event->post_status );
		$is_password_protected = post_password_required( $event );
		$can_read              = current_user_can( 'read_post', $event_id );

		if ( ( ! $is_published || $is_password_protected ) && ! $can_read ) {
			status_header( 404 );
			nocache_headers();
			wp_die(
				esc_html__( 'Event not found.', 'wp-events' ),
				esc_html__( 'Event not found', 'wp-events' ),
				array( 'response' => 404 )
			);
		}

		self::send_ical_file( $event_id );
		exit;
	}

	/**
	 * Generate and send iCal file for an event
	 * @param int $event_id
	 */
	public static function send_ical_file( $event_id ) {
		$ical_content = self::generate_ical( $event_id );

		if ( ! $ical_content ) {
			wp_die(
				esc_html__( 'Event not found.', 'wp-events' ),
				esc_html__( 'Event not found', 'wp-events' ),
				array( 'response' => 404 )
			);
		}

		$filename = sanitize_title( get_the_title( $event_id ) ) . '.ics';

		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Cache-Control: no-cache, must-revalidate' );
		header( 'Expires: Sat, 26 Jul 1997 05:00:00 GMT' );

		echo $ical_content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCal download is not HTML.
	}

	/**
	 * Generate iCal content for an event
	 * @param int $event_id
	 */
	public static function generate_ical( $event_id ) {
		$event = get_post( $event_id );
		if ( ! $event || 'event' !== $event->post_type ) {
			return false;
		}

		$start    = get_post_meta( $event_id, 'event_start', true );
		$end      = get_post_meta( $event_id, 'event_end', true );
		$venue_id = get_post_meta( $event_id, 'event_venue', true );

		if ( ! $start ) {
			return false;
		}

		// Format dates for iCal (YYYYMMDDTHHMMSSZ)
		$dtstart = self::format_ical_date( $start );
		$dtend   = $end ? self::format_ical_date( $end ) : $dtstart;

		// Get venue information.
		$location = '';
		if ( $venue_id ) {
			$venue_name    = get_the_title( $venue_id );
			$venue_address = get_post_meta( $venue_id, 'venue_address', true );
			$venue_city    = get_post_meta( $venue_id, 'venue_city', true );
			$venue_country = get_post_meta( $venue_id, 'venue_country', true );

			$location_parts = array_filter( array( $venue_name, $venue_address, $venue_city, $venue_country ) );
			$location       = implode( ', ', $location_parts );
		}

		// Generate unique ID.
		$uid = $event_id . '@' . parse_url( get_site_url(), PHP_URL_HOST );

		// Get event URL.
		$url = get_permalink( $event_id );

		// Get description.
		$description = $event->post_excerpt ?: wp_strip_all_tags( $event->post_content );
		$description = self::escape_ical_text( $description );

		// Get organizer info.
		$organizer_ids  = get_post_meta( $event_id, 'event_organizer', true );
		$organizer_line = '';
		if ( $organizer_ids && is_array( $organizer_ids ) && ! empty( $organizer_ids ) ) {
			$organizer_id    = $organizer_ids[0];
			$organizer_name  = get_the_title( $organizer_id );
			$organizer_email = get_post_meta( $organizer_id, 'organizer_email', true );

			if ( $organizer_email ) {
				$organizer_line = 'ORGANIZER;CN=' . self::escape_ical_text( $organizer_name ) . ':mailto:' . $organizer_email . "\r\n";
			}
		}

		// Build iCal content.
		$ical  = "BEGIN:VCALENDAR\r\n";
		$ical .= "VERSION:2.0\r\n";
		$ical .= "PRODID:-//WP Events//NONSGML v1.0//EN\r\n";
		$ical .= "CALSCALE:GREGORIAN\r\n";
		$ical .= "METHOD:PUBLISH\r\n";
		$ical .= "BEGIN:VEVENT\r\n";
		$ical .= 'UID:' . $uid . "\r\n";
		$ical .= 'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ) . "\r\n";
		$ical .= 'DTSTART:' . $dtstart . "\r\n";
		$ical .= 'DTEND:' . $dtend . "\r\n";
		$ical .= 'SUMMARY:' . self::escape_ical_text( get_the_title( $event_id ) ) . "\r\n";

		if ( $description ) {
			$ical .= 'DESCRIPTION:' . $description . "\r\n";
		}

		if ( $location ) {
			$ical .= 'LOCATION:' . self::escape_ical_text( $location ) . "\r\n";
		}

		if ( $url ) {
			$ical .= 'URL:' . $url . "\r\n";
		}

		if ( $organizer_line ) {
			$ical .= $organizer_line;
		}

		$ical .= "STATUS:CONFIRMED\r\n";
		$ical .= "END:VEVENT\r\n";
		$ical .= "END:VCALENDAR\r\n";

		return $ical;
	}

	/**
	 * Format date for iCal format
	 * @param string $date_string
	 */
	protected static function format_ical_date( $date_string ) {
		$timestamp = strtotime( $date_string );
		return gmdate( 'Ymd\THis\Z', $timestamp );
	}

	/**
	 * Escape text for iCal format
	 * @param string $text
	 */
	protected static function escape_ical_text( $text ) {
		$text = str_replace( array( "\r\n", "\n", "\r" ), ' ', $text );
		$text = str_replace( array( '\\', ';', ',' ), array( '\\\\', '\\;', '\\,' ), $text );
		return substr( $text, 0, 1000 ); // Limit length
	}

	/**
	 * Output the "Add to Calendar" button for the current event.
	 *
	 * Renders nothing when the event has no start date.
	 */
	public static function add_ical_button() {
		$event_id = get_the_ID();
		if ( ! $event_id || 'event' !== get_post_type( $event_id ) ) {
			return;
		}

		if ( ! get_post_meta( $event_id, 'event_start', true ) ) {
			return;
		}

		$ical_url = add_query_arg(
			array(
				'ical_download' => '1',
				'event_id'      => $event_id,
			),
			get_permalink( $event_id )
		);

		echo '<div class="wp-events-ical-button wp-block-button is-style-outline">';
		echo '<a href="' . esc_url( $ical_url ) . '" class="wp-events-add-to-calendar wp-block-button__link wp-element-button">';
		echo '<span class="icon-calendar-check-o" aria-hidden="true"></span>';
		echo esc_html__( 'Add to Calendar', 'wp-events' );
		echo '</a>';
		echo '</div>';
	}

	/**
	 * Register REST API routes
	 */
	public static function register_rest_routes() {
		register_rest_route(
			'wp-events/v1',
			'/ical/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_get_ical' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id' => array(
						'validate_callback' => function( $param ) {
							return is_numeric( $param );
						},
					),
				),
			)
		);

		// Feed endpoint for all upcoming events.
		register_rest_route(
			'wp-events/v1',
			'/ical/feed',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_get_feed' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * REST endpoint for single event iCal
	 * @param \WP_REST_Request $request
	 */
	public static function rest_get_ical( $request ) {
		$event_id = $request['id'];

		// Check post status and permissions.
		$event = get_post( $event_id );
		if ( ! $event || 'event' !== $event->post_type ) {
			return new \WP_Error( 'no_event', 'Event not found', array( 'status' => 404 ) );
		}

		$is_published          = ( 'publish' === $event->post_status );
		$is_password_protected = post_password_required( $event );
		$can_read              = current_user_can( 'read_post', $event_id );

		if ( ( ! $is_published || $is_password_protected ) && ! $can_read ) {
			return new \WP_Error( 'forbidden', 'Event not accessible', array( 'status' => 403 ) );
		}

		$ical = self::generate_ical( $event_id );

		if ( ! $ical ) {
			return new \WP_Error( 'no_event', 'Event not found', array( 'status' => 404 ) );
		}

		return new \WP_REST_Response(
			$ical,
			200,
			array(
				'Content-Type' => 'text/calendar; charset=utf-8',
			)
		);
	}

	/**
	 * REST endpoint for event feed
	 */
	public static function rest_get_feed( $request ) {
		$args = QueryFilters::constrain_event_listing_args(
			array(
				'post_type'      => 'event',
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'meta_key'       => 'event_start',
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
				'meta_query'     => array(
					QueryFilters::upcoming_start_clause(),
				),
				'has_password'   => false,
			)
		);

		$events = get_posts( $args );

		// Further filter to exclude password-protected events (in case has_password doesn't work)
		$events = array_filter(
			$events,
			function( $event ) {
				return ! post_password_required( $event );
			}
		);

		if ( empty( $events ) ) {
			return new \WP_Error( 'no_events', 'No upcoming events found', array( 'status' => 404 ) );
		}

		// Build combined iCal with multiple events.
		$ical  = "BEGIN:VCALENDAR\r\n";
		$ical .= "VERSION:2.0\r\n";
		$ical .= "PRODID:-//WP Events//NONSGML v1.0//EN\r\n";
		$ical .= "CALSCALE:GREGORIAN\r\n";
		$ical .= "METHOD:PUBLISH\r\n";
		$ical .= 'X-WR-CALNAME:' . get_bloginfo( 'name' ) . " Events\r\n";
		$ical .= "X-WR-TIMEZONE:UTC\r\n";

		foreach ( $events as $event ) {
			$single_ical = self::generate_ical( $event->ID );
			if ( $single_ical ) {
				// Extract just the VEVENT portion.
				preg_match( '/BEGIN:VEVENT.*?END:VEVENT/s', $single_ical, $matches );
				if ( ! empty( $matches[0] ) ) {
					$ical .= $matches[0] . "\r\n";
				}
			}
		}

		$ical .= "END:VCALENDAR\r\n";

		return new \WP_REST_Response(
			$ical,
			200,
			array(
				'Content-Type' => 'text/calendar; charset=utf-8',
			)
		);
	}
}
