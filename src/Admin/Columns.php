<?php
/**
 * Admin list columns for events.
 *
 * @package WPEvents
 */

namespace WPEvents\Admin;

/**
 * Event admin columns and sorting.
 */
class Columns {

	/**
	 * Register column hooks.
	 */
	public static function register() {
		add_filter( 'manage_event_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_event_posts_custom_column', array( __CLASS__, 'column_content' ), 10, 2 );
		add_filter( 'manage_edit-event_sortable_columns', array( __CLASS__, 'sortable_columns' ) );
		add_action( 'load-edit.php', array( __CLASS__, 'default_admin_sort' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'sort_by_meta' ) );
	}

	/**
	 * Open the event list sorted by start date, furthest ahead first.
	 *
	 * @return void
	 */
	public static function default_admin_sort() {
		if ( ! isset( $_GET['post_type'] ) || 'event' !== $_GET['post_type'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admin list display.
			return;
		}
		if ( isset( $_GET['orderby'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admin list display.
			return;
		}

		$args = array();
		foreach ( wp_unslash( $_GET ) as $key => $value ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admin list display.
			if ( ! is_string( $value ) ) {
				continue;
			}
			$args[ sanitize_key( $key ) ] = sanitize_text_field( $value );
		}
		$args['post_type'] = 'event';
		$args['orderby']   = 'event_start';
		$args['order']     = 'desc';

		wp_safe_redirect( add_query_arg( $args, admin_url( 'edit.php' ) ) );
		exit;
	}

	/**
	 * Add custom columns after title.
	 *
	 * @param array $cols Existing columns.
	 * @return array
	 */
	public static function columns( $cols ) {
		$new = array();
		foreach ( $cols as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['event_start']     = __( 'Event Start', 'wp-events' );
				$new['event_venue']     = __( 'Venue', 'wp-events' );
				$new['event_organizer'] = __( 'Organizer', 'wp-events' );
			}
		}
		return $new;
	}

	/**
	 * Render custom column content.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public static function column_content( $column, $post_id ) {
		if ( 'event_start' === $column ) {
			$start = get_post_meta( $post_id, 'event_start', true );
			if ( $start ) {
				$time_format = get_option( 'time_format' );
				$date_format = get_option( 'date_format' );
				echo esc_html( wp_date( "$date_format $time_format", strtotime( $start ) ) );
			}
		}
		if ( 'event_venue' === $column ) {
			$venue_id = (int) get_post_meta( $post_id, 'event_venue', true );
			if ( $venue_id ) {
				echo '<a href="' . esc_url( get_edit_post_link( $venue_id ) ) . '">' . esc_html( get_the_title( $venue_id ) ) . '</a>';
			}
		}
		if ( 'event_organizer' === $column ) {
			$org_ids = (array) get_post_meta( $post_id, 'event_organizer', true );
			$names   = array_filter( array_map( 'get_the_title', array_map( 'intval', $org_ids ) ) );
			if ( $names ) {
				echo esc_html( implode( ', ', $names ) );
			}
		}
	}

	/**
	 * Mark sortable columns.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function sortable_columns( $cols ) {
		$cols['event_start'] = array( 'event_start', true );
		return $cols;
	}

	/**
	 * Sort by event_start meta.
	 *
	 * @param \WP_Query $query Query.
	 */
	public static function sort_by_meta( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}
		if ( $query->get( 'post_type' ) !== 'event' ) {
			return;
		}
		$orderby = $query->get( 'orderby' );
		if ( ! $orderby ) {
			$orderby = 'event_start';
			$query->set( 'order', 'DESC' );
		}

		if ( 'event_start' === $orderby ) {
			$order      = $query->get( 'order' ) ? $query->get( 'order' ) : 'DESC';
			$meta_query = $query->get( 'meta_query' );
			if ( ! is_array( $meta_query ) ) {
				$meta_query = array();
			}

			// Include events without a start date, such as new drafts.
			$start_sort = array(
				'relation'                    => 'OR',
				'wpevents_event_start_exists' => array(
					'key'     => 'event_start',
					'compare' => 'EXISTS',
					'type'    => 'CHAR',
				),
				array(
					'key'     => 'event_start',
					'compare' => 'NOT EXISTS',
				),
			);

			if ( empty( $meta_query ) ) {
				$query->set( 'meta_query', $start_sort );
			} else {
				$query->set(
					'meta_query',
					array(
						'relation' => 'AND',
						$meta_query,
						$start_sort,
					)
				);
			}

			$query->set( 'orderby', array( 'wpevents_event_start_exists' => $order ) );
		}
	}
}
