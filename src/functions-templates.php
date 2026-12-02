<?php
/**
 * Template helper functions.
 *
 * @package WPEvents
 */

/**
 * Load a WP Events template part with fallback to plugin directory.
 *
 * First tries the theme's wp-events folder, then falls back to plugin templates.
 *
 * @param string      $slug The slug name for the generic template.
 * @param string|null $name The name of the specialized template (optional).
 * @return void
 */
function wpevents_get_template_part( $slug, $name = null ) {
	$templates = array();

	if ( $name ) {
		$templates[] = "wp-events/{$slug}-{$name}.php";
	}
	$templates[] = "wp-events/{$slug}.php";

	$located = locate_template( $templates, false, false );

	if ( ! $located ) {
		if ( $name && file_exists( WPEVENTS_PLUGIN_DIR . "templates/{$slug}-{$name}.php" ) ) {
			$located = WPEVENTS_PLUGIN_DIR . "templates/{$slug}-{$name}.php";
		} elseif ( file_exists( WPEVENTS_PLUGIN_DIR . "templates/{$slug}.php" ) ) {
			$located = WPEVENTS_PLUGIN_DIR . "templates/{$slug}.php";
		}
	}

	if ( $located ) {
		load_template( $located, false );
	}
}

/**
 * Status badge markup for an event, or an empty string when none applies.
 *
 * Scheduled events have no badge.
 *
 * @param int $post_id Event ID. Defaults to the current post.
 * @return string
 */
function wpevents_get_status_badge( $post_id = 0 ) {
	$post_id = $post_id ? (int) $post_id : (int) get_the_ID();

	if ( ! $post_id || 'event' !== get_post_type( $post_id ) ) {
		return '';
	}

	$status = get_post_meta( $post_id, 'event_status', true );

	if ( ! is_string( $status ) || '' === $status || 'scheduled' === $status ) {
		return '';
	}

	$labels = array(
		'cancelled'   => __( 'CANCELLED', 'wp-events' ),
		'postponed'   => __( 'POSTPONED', 'wp-events' ),
		'rescheduled' => __( 'RESCHEDULED', 'wp-events' ),
		'sold_out'    => __( 'SOLD OUT', 'wp-events' ),
		'completed'   => __( 'COMPLETED', 'wp-events' ),
	);

	if ( ! isset( $labels[ $status ] ) ) {
		return '';
	}

	return sprintf(
		'<span class="event-badge %1$s">%2$s</span>',
		esc_attr( 'event-' . str_replace( '_', '-', $status ) ),
		esc_html( $labels[ $status ] )
	);
}

/**
 * Print the event status badge.
 *
 * @param int $post_id Event ID. Defaults to the current post.
 * @return void
 */
function wpevents_the_status_badge( $post_id = 0 ) {
	echo wp_kses_post( wpevents_get_status_badge( $post_id ) );
}
