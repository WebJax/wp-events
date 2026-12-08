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

/**
 * Schedule markup for an event: start, and end when it differs.
 *
 * Same-day events show only the end time. Multi-day events show the full end date.
 *
 * @param int $post_id Event ID. Defaults to the current post.
 * @return string
 */
function wpevents_get_schedule( $post_id = 0 ) {
	$post_id = $post_id ? (int) $post_id : (int) get_the_ID();

	if ( ! $post_id || 'event' !== get_post_type( $post_id ) ) {
		return '';
	}

	$start_date = get_post_meta( $post_id, 'event_start', true );
	$end_date   = get_post_meta( $post_id, 'event_end', true );

	if ( ! is_string( $start_date ) || '' === $start_date ) {
		return '';
	}

	$start_timestamp = strtotime( $start_date );
	if ( ! $start_timestamp ) {
		return '';
	}

	$formatted_start = wp_date( 'j. F Y \k\l. H:i', $start_timestamp );
	$formatted_end   = '';

	if ( is_string( $end_date ) && '' !== $end_date ) {
		$end_timestamp = strtotime( $end_date );
		if ( $end_timestamp ) {
			$same_day      = wp_date( 'Y-m-d', $start_timestamp ) === wp_date( 'Y-m-d', $end_timestamp );
			$formatted_end = wp_date( $same_day ? 'H:i' : 'j. F Y \k\l. H:i', $end_timestamp );
		}
	}

	$label = esc_html( $formatted_start );
	if ( '' !== $formatted_end && $formatted_end !== $formatted_start ) {
		$label .= ' - ' . esc_html( $formatted_end );
	}

	return sprintf(
		'<time datetime="%1$s">%2$s</time>',
		esc_attr( $start_date ),
		$label
	);
}

/**
 * Print the event schedule.
 *
 * @param int $post_id Event ID. Defaults to the current post.
 * @return void
 */
function wpevents_the_schedule( $post_id = 0 ) {
	echo wp_kses(
		wpevents_get_schedule( $post_id ),
		array(
			'time' => array(
				'datetime' => true,
			),
		)
	);
}

/**
 * Venue post linked to an event.
 *
 * @param int $post_id Event ID. Defaults to the current post.
 * @return WP_Post|null
 */
function wpevents_get_event_venue( $post_id = 0 ) {
	$post_id = $post_id ? (int) $post_id : (int) get_the_ID();

	if ( ! $post_id || 'event' !== get_post_type( $post_id ) ) {
		return null;
	}

	$venue_id = (int) get_post_meta( $post_id, 'event_venue', true );
	if ( ! $venue_id ) {
		return null;
	}

	$venue = get_post( $venue_id );

	return ( $venue instanceof WP_Post ) ? $venue : null;
}

/**
 * Venue details markup for an event, or an empty string when none is set.
 *
 * @param int $post_id Event ID. Defaults to the current post.
 * @return string
 */
function wpevents_get_venue( $post_id = 0 ) {
	$venue = wpevents_get_event_venue( $post_id );
	if ( ! $venue ) {
		return '';
	}

	$venue_id = $venue->ID;

	$address        = get_post_meta( $venue_id, 'venue_address', true );
	$city           = get_post_meta( $venue_id, 'venue_city', true );
	$postal_code    = get_post_meta( $venue_id, 'venue_postal_code', true );
	$country        = get_post_meta( $venue_id, 'venue_country', true );
	$phone          = get_post_meta( $venue_id, 'venue_phone', true );
	$email          = get_post_meta( $venue_id, 'venue_email', true );
	$directions_url = \WPEvents\Venue::get_directions_url( $venue_id );

	ob_start();
	?>
	<div class="event-venue-details">
		<div class="venue-info">
			<h3><?php echo esc_html( $venue->post_title ); ?></h3>

			<?php if ( $address || $city || $postal_code || $country ) : ?>
				<div class="venue-address">
					<?php if ( $address ) : ?>
						<div><?php echo esc_html( $address ); ?></div>
					<?php endif; ?>
					<?php if ( $postal_code || $city ) : ?>
						<div><?php echo esc_html( trim( $postal_code . ' ' . $city ) ); ?></div>
					<?php endif; ?>
					<?php if ( $country && 'Danmark' !== $country ) : ?>
						<div><?php echo esc_html( $country ); ?></div>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php if ( $phone || $email ) : ?>
				<div class="venue-contact">
					<?php if ( $phone ) : ?>
						<div><strong><?php esc_html_e( 'Telefon:', 'wp-events' ); ?></strong> <?php echo esc_html( $phone ); ?></div>
					<?php endif; ?>
					<?php if ( $email ) : ?>
						<div><strong><?php esc_html_e( 'Email:', 'wp-events' ); ?></strong> <a href="mailto:<?php echo esc_attr( $email ); ?>"><?php echo esc_html( $email ); ?></a></div>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php if ( $directions_url ) : ?>
				<div class="venue-directions wp-block-button is-style-outline">
					<a href="<?php echo esc_url( $directions_url ); ?>" target="_blank" rel="noopener noreferrer" class="wp-block-button__link wp-element-button">
						<span class="icon-location"></span><?php esc_html_e( 'Get directions', 'wp-events' ); ?>
					</a>
				</div>
			<?php endif; ?>
		</div>
	</div>
	<?php
	return (string) ob_get_clean();
}

/**
 * Print the event venue details.
 *
 * @param int $post_id Event ID. Defaults to the current post.
 * @return void
 */
function wpevents_the_venue( $post_id = 0 ) {
	echo wp_kses_post( wpevents_get_venue( $post_id ) );
}

/**
 * Venue title and address for an event, or an empty string when none is set.
 *
 * Street, postal code and city stay on one line under the title. Country is included when it is not Danmark.
 *
 * @param int $post_id Event ID. Defaults to the current post.
 * @return string
 */
function wpevents_get_venue_address( $post_id = 0 ) {
	$venue = wpevents_get_event_venue( $post_id );
	if ( ! $venue ) {
		return '';
	}

	$address     = get_post_meta( $venue->ID, 'venue_address', true );
	$city        = get_post_meta( $venue->ID, 'venue_city', true );
	$postal_code = get_post_meta( $venue->ID, 'venue_postal_code', true );
	$country     = get_post_meta( $venue->ID, 'venue_country', true );

	$city_line = trim(
		( is_string( $postal_code ) ? $postal_code : '' ) . ' ' . ( is_string( $city ) ? $city : '' )
	);

	$address_parts = array();
	if ( is_string( $address ) && '' !== $address ) {
		$address_parts[] = '<span class="venue-address">' . esc_html( $address ) . '</span>';
	}
	if ( '' !== $city_line ) {
		$address_parts[] = '<span class="venue-city">' . esc_html( $city_line ) . '</span>';
	}
	if ( is_string( $country ) && '' !== $country && 'Danmark' !== $country ) {
		$address_parts[] = '<span class="venue-country">' . esc_html( $country ) . '</span>';
	}

	$label = '<span class="venue-title">' . esc_html( $venue->post_title ) . '</span>';
	if ( $address_parts ) {
		$label .= '<br>' . implode( ', ', $address_parts );
	}

	return $label;
}

/**
 * Whether an event is pinned to the top of event listings.
 *
 * @param int $post_id Event ID. Defaults to the current post.
 * @return bool
 */
function wpevents_is_sticky( $post_id = 0 ) {
	$post_id = $post_id ? (int) $post_id : (int) get_the_ID();

	return \WPEvents\Sticky::is_sticky( $post_id );
}

/**
 * Put pinned events first in a WP_Query.
 *
 * @param \WP_Query $query Query, usually an event listing.
 * @param string    $mode  first, only, or ignore. Default first.
 * @return void
 */
function wpevents_prioritize_sticky( $query, $mode = 'first' ) {
	\WPEvents\Sticky::prioritize( $query, is_string( $mode ) ? $mode : 'first' );
}

/**
 * Print the event venue title and address.
 *
 * @param int $post_id Event ID. Defaults to the current post.
 * @return void
 */
function wpevents_the_venue_address( $post_id = 0 ) {
	echo wp_kses(
		wpevents_get_venue_address( $post_id ),
		array(
			'br'   => array(),
			'span' => array(
				'class' => true,
			),
		)
	);
}
