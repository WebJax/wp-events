<?php
/**
 * Front-end event query filters.
 *
 * @package WPEvents
 */

namespace WPEvents;

/**
 * Apply timeframe/sort/category filters on event archives.
 */
class QueryFilters {

	/**
	 * Archive query that should list pinned events before the rest.
	 *
	 * @var \WP_Query|null
	 */
	private static $sticky_order_query = null;

	/**
	 * Hook into pre_get_posts.
	 */
	public static function init() {
		add_action( 'pre_get_posts', array( __CLASS__, 'apply' ) );
	}

	/**
	 * Current site-local time as ISO 8601 (DATE_ATOM).
	 *
	 * @return string
	 */
	public static function now_iso() {
		return wp_date( DATE_ATOM, time(), wp_timezone() );
	}

	/**
	 * ISO 8601 timestamp for a local datetime string.
	 *
	 * @param string $local_datetime Local datetime, e.g. "2026-08-16 00:00:00".
	 * @return string
	 */
	public static function local_to_iso( $local_datetime ) {
		try {
			$dt = new \DateTimeImmutable( $local_datetime, wp_timezone() );
			return $dt->format( DATE_ATOM );
		} catch ( \Exception $e ) {
			unset( $e );
			return self::now_iso();
		}
	}

	/**
	 * Merge listing constraints onto a WP_Query / get_posts args array.
	 *
	 * Hides recurrence parents that already have a same-day occurrence so the
	 * series is not listed twice.
	 *
	 * @param array $args Query args.
	 * @return array
	 */
	public static function constrain_event_listing_args( $args ) {
		$hidden = Recurrence::get_hidden_series_parent_ids();
		if ( empty( $hidden ) ) {
			return $args;
		}

		$existing = array();
		if ( isset( $args['post__not_in'] ) ) {
			$existing = array_map( 'absint', (array) $args['post__not_in'] );
		}
		$args['post__not_in'] = array_values( array_unique( array_merge( $existing, $hidden ) ) );

		return $args;
	}

	/**
	 * Local midnight today as ISO 8601.
	 *
	 * @return string
	 */
	public static function today_start_iso() {
		$today = wp_date( 'Y-m-d', time(), wp_timezone() );
		return self::local_to_iso( $today . ' 00:00:00' );
	}

	/**
	 * Upcoming meta clause: starts today or later, or is still running.
	 *
	 * A multi-day event whose start is before today stays included while event_end
	 * is today or later. Lists order by event_start, so those already-started events come first.
	 *
	 * @return array
	 */
	public static function upcoming_start_clause() {
		$today = self::today_start_iso();

		return array(
			'relation' => 'OR',
			array(
				'key'     => 'event_start',
				'value'   => $today,
				'compare' => '>=',
				'type'    => 'CHAR',
			),
			array(
				'key'     => 'event_end',
				'value'   => $today,
				'compare' => '>=',
				'type'    => 'CHAR',
			),
		);
	}

	/**
	 * Past meta clause: finished before today.
	 *
	 * Events that are still running stay out of this list. Events with no end date
	 * are past once their start is before today.
	 *
	 * @return array
	 */
	public static function past_clause() {
		$today = self::today_start_iso();

		return array(
			'relation' => 'OR',
			array(
				'relation' => 'AND',
				array(
					'key'     => 'event_end',
					'value'   => $today,
					'compare' => '<',
					'type'    => 'CHAR',
				),
				array(
					'key'     => 'event_end',
					'value'   => '',
					'compare' => '!=',
				),
			),
			array(
				'relation' => 'AND',
				array(
					'key'     => 'event_start',
					'value'   => $today,
					'compare' => '<',
					'type'    => 'CHAR',
				),
				array(
					'key'     => 'event_end',
					'compare' => 'NOT EXISTS',
				),
			),
		);
	}

	/**
	 * Apply event filters to WP_Query.
	 *
	 * @param \WP_Query $query The WordPress query object.
	 */
	public static function apply( $query ) {
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( ! is_post_type_archive( 'event' ) && ! is_tax( 'event_category' ) && ! is_tax( 'event_tag' ) ) {
			return;
		}

		$allowed_timeframes = array( 'all', 'upcoming', 'past', 'today', 'this-week', 'this-month' );
		$timeframe          = isset( $_GET['timeframe'] ) ? sanitize_text_field( wp_unslash( $_GET['timeframe'] ) ) : 'upcoming'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public archive filter.
		if ( ! in_array( $timeframe, $allowed_timeframes, true ) ) {
			$timeframe = 'upcoming';
		}
		$category = isset( $_GET['event_category'] ) ? sanitize_title( wp_unslash( $_GET['event_category'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public archive filter.

		// Past lists read best with the most recent event first. Every other view starts at the nearest date.
		$order = ( 'past' === $timeframe ) ? 'DESC' : 'ASC';

		$query->set( 'meta_key', 'event_start' );
		$query->set( 'orderby', 'meta_value' );
		$query->set( 'order', $order );

		$hidden = Recurrence::get_hidden_series_parent_ids();
		if ( ! empty( $hidden ) ) {
			$not_in = $query->get( 'post__not_in' );
			if ( ! is_array( $not_in ) ) {
				$not_in = array();
			}
			$query->set( 'post__not_in', array_values( array_unique( array_merge( $not_in, $hidden ) ) ) );
		}

		$meta_query = array();

		switch ( $timeframe ) {
			case 'upcoming':
				$meta_query[] = self::upcoming_start_clause();
				break;

			case 'past':
				$meta_query[] = self::past_clause();
				break;

			case 'today':
				$today        = wp_date( 'Y-m-d', time(), wp_timezone() );
				$meta_query[] = array(
					'key'     => 'event_start',
					'value'   => array(
						self::local_to_iso( $today . ' 00:00:00' ),
						self::local_to_iso( $today . ' 23:59:59' ),
					),
					'compare' => 'BETWEEN',
					'type'    => 'CHAR',
				);
				break;

			case 'this-week':
				$week_start   = wp_date( 'Y-m-d', strtotime( 'monday this week', current_time( 'timestamp' ) ), wp_timezone() );
				$week_end     = wp_date( 'Y-m-d', strtotime( 'sunday this week', current_time( 'timestamp' ) ), wp_timezone() );
				$meta_query[] = array(
					'key'     => 'event_start',
					'value'   => array(
						self::local_to_iso( $week_start . ' 00:00:00' ),
						self::local_to_iso( $week_end . ' 23:59:59' ),
					),
					'compare' => 'BETWEEN',
					'type'    => 'CHAR',
				);
				break;

			case 'this-month':
				$month_start  = wp_date( 'Y-m-01', time(), wp_timezone() );
				$month_end    = wp_date( 'Y-m-t', time(), wp_timezone() );
				$meta_query[] = array(
					'key'     => 'event_start',
					'value'   => array(
						self::local_to_iso( $month_start . ' 00:00:00' ),
						self::local_to_iso( $month_end . ' 23:59:59' ),
					),
					'compare' => 'BETWEEN',
					'type'    => 'CHAR',
				);
				break;
		}

		if ( ! empty( $meta_query ) ) {
			$query->set( 'meta_query', $meta_query );
		}

		if ( ! is_tax( 'event_category' ) && ! empty( $category ) ) {
			$query->set(
				'tax_query',
				array(
					array(
						'taxonomy' => 'event_category',
						'field'    => 'slug',
						'terms'    => $category,
					),
				)
			);
		}

		$search = isset( $_GET['event_search'] ) ? sanitize_text_field( wp_unslash( $_GET['event_search'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public archive filter.
		if ( $search !== '' ) {
			$query->set( 's', $search );
		}

		// Pinned events stay inside the active timeframe and search. The
		// order is applied in SQL so a pinned event on page 1 does not push
		// another event off the page and out of the listing.
		self::$sticky_order_query = $query;
		add_filter( 'posts_clauses', array( __CLASS__, 'order_sticky_first' ), 10, 2 );
	}

	/**
	 * List pinned events before the archive's normal date order.
	 *
	 * @param string[]  $clauses Query SQL clauses.
	 * @param \WP_Query $query   Query being assembled.
	 * @return string[]
	 */
	public static function order_sticky_first( $clauses, $query ) {
		if ( self::$sticky_order_query !== $query ) {
			return $clauses;
		}

		remove_filter( 'posts_clauses', array( __CLASS__, 'order_sticky_first' ), 10 );
		self::$sticky_order_query = null;

		global $wpdb;

		// Subquery so events with no sticky key stay in the date order.
		$sticky_order = $wpdb->prepare(
			"(CASE WHEN (SELECT wpevents_sticky.meta_value FROM {$wpdb->postmeta} AS wpevents_sticky WHERE wpevents_sticky.post_id = {$wpdb->posts}.ID AND wpevents_sticky.meta_key = %s LIMIT 1) = '1' THEN 0 ELSE 1 END) ASC",
			Sticky::META_KEY
		);

		if ( ! empty( $clauses['orderby'] ) ) {
			$clauses['orderby'] = $sticky_order . ', ' . $clauses['orderby'];
		} else {
			$clauses['orderby'] = $sticky_order;
		}

		return $clauses;
	}
}
