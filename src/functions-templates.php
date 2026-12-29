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
 * Heading for the event overview page.
 *
 * Uses the title saved under Events → Settings → Links when one is set.
 *
 * @param string $fallback Heading used when no custom title is saved.
 * @return string
 */
function wpevents_get_archive_heading( $fallback ) {
	$title = \WPEvents\Admin\Settings::archive_title();

	if ( '' !== $title ) {
		return $title;
	}

	return (string) $fallback;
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
 * Inline toolbar icon. Paths are static Material Symbols, not user input.
 *
 * @param string $name Icon key.
 * @return string
 */
function wpevents_toolbar_icon( string $name ): string {
	$paths = array(
		'search'   => 'M784-120 532-372q-30 24-69 38t-83 14q-109 0-184.5-75.5T120-580q0-109 75.5-184.5T380-840q109 0 184.5 75.5T640-580q0 44-14 83t-38 69l252 252-56 56ZM380-400q75 0 127.5-52.5T560-580q0-75-52.5-127.5T380-760q-75 0-127.5 52.5T200-580q0 75 52.5 127.5T380-400Z',
		'tag'      => 'M856-390 570-104q-12 12-27 18t-30 6q-15 0-30-6t-27-18L103-457q-11-11-17-25.5T80-513v-287q0-33 23.5-56.5T160-880h287q16 0 31 6.5t26 17.5l352 353q12 12 17.5 27t5.5 30q0 15-5.5 29.5T856-390ZM513-160l286-286-353-354H160v286l353 354ZM260-640q25 0 42.5-17.5T320-700q0-25-17.5-42.5T260-760q-25 0-42.5 17.5T200-700q0 25 17.5 42.5T260-640Z',
		'calendar' => 'M200-80q-33 0-56.5-23.5T120-160v-560q0-33 23.5-56.5T200-800h40v-80h80v80h320v-80h80v80h40q33 0 56.5 23.5T880-720v560q0 33-23.5 56.5T800-80H200Zm0-80h600v-400H200v400Zm0-480h600v-80H200v80Zm0 0v-80 80Z',
		'expand'   => 'M480-345 240-585l56-56 184 184 184-184 56 56-240 240Z',
		'filter'   => 'M400-240v-80h160v80H400ZM240-440v-80h480v80H240ZM120-640v-80h720v80H120Z',
		'refresh'  => 'M480-160q-134 0-227-93t-93-227q0-134 93-227t227-93q69 0 132 28.5T720-690v-110h80v280H520v-80h168q-32-56-87.5-88T480-720q-100 0-170 70t-70 170q0 100 70 170t170 70q77 0 139-44t87-116h84q-28 106-114 173t-196 67Z',
		'agenda'   => 'M160-160q-33 0-56.5-23.5T80-240v-480q0-33 23.5-56.5T160-800h640q33 0 56.5 23.5T880-720v480q0 33-23.5 56.5T800-160H160Zm0-320h640v-240H160v240Zm0 240h640v-160H160v160Zm0 0v-160 160Z',
		'grid'     => 'M120-520v-320h320v320H120Zm0 400v-320h320v320H120Zm400-400v-320h320v320H520Zm0 400v-320h320v320H520Z',
		'list'     => 'M160-200q-17 0-28.5-11.5T120-240q0-17 11.5-28.5T160-280h640q17 0 28.5 11.5T840-240q0 17-11.5 28.5T800-200H160Zm0-240q-17 0-28.5-11.5T120-480q0-17 11.5-28.5T160-520h640q17 0 28.5 11.5T840-480q0 17-11.5 28.5T800-440H160Zm0-240q-17 0-28.5-11.5T120-720q0-17 11.5-28.5T160-760h640q17 0 28.5 11.5T840-720q0 17-11.5 28.5T800-680H160Z',
		'compact'  => 'M160-360q-17 0-28.5-11.5T120-400q0-17 11.5-28.5T160-440h640q17 0 28.5 11.5T840-400q0 17-11.5 28.5T800-360H160Zm0-160q-17 0-28.5-11.5T120-560q0-17 11.5-28.5T160-600h640q17 0 28.5 11.5T840-560q0 17-11.5 28.5T800-520H160Zm0-160q-17 0-28.5-11.5T120-720q0-17 11.5-28.5T160-760h640q17 0 28.5 11.5T840-720q0 17-11.5 28.5T800-680H160Z',
	);

	if ( ! isset( $paths[ $name ] ) ) {
		return '';
	}

	return sprintf(
		'<svg class="wp-events-toolbar__glyph" viewBox="0 -960 960 960" aria-hidden="true" focusable="false"><path d="%s"/></svg>',
		$paths[ $name ]
	);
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
