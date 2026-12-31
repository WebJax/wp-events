<?php
/**
 * Admin meta boxes and saves.
 *
 * @package WPEvents
 */

namespace WPEvents\Admin;

use WPEvents\Sanitizer;

/**
 * Event, venue, and organizer meta boxes.
 */
class MetaBoxes {

	/**
	 * Register meta box and save hooks.
	 */
	public static function register() {
		add_action( 'add_meta_boxes_event', array( __CLASS__, 'add_event_meta_box' ) );
		add_action( 'save_post_event', array( __CLASS__, 'save_event_times' ) );
		add_action( 'add_meta_boxes_event', array( __CLASS__, 'add_recurrence_meta_box' ) );
		add_action( 'save_post_event', array( __CLASS__, 'save_recurrence_meta' ) );
		add_action( 'add_meta_boxes_event', array( __CLASS__, 'add_event_venue_organizer_box' ) );
		add_action( 'save_post_event', array( __CLASS__, 'save_event_venue_organizer' ) );
		add_action( 'add_meta_boxes_event', array( __CLASS__, 'add_event_price_box' ) );
		add_action( 'save_post_event', array( __CLASS__, 'save_event_price' ) );
		add_action( 'add_meta_boxes_venue', array( __CLASS__, 'add_venue_meta_box' ) );
		add_action( 'save_post_venue', array( __CLASS__, 'save_venue_meta' ) );
		add_action( 'add_meta_boxes_organizer', array( __CLASS__, 'add_organizer_meta_box' ) );
		add_action( 'save_post_organizer', array( __CLASS__, 'save_organizer_meta' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_scripts' ) );
	}

	public static function add_event_meta_box( $post ) {
		if ( EditorPanel::uses_block_editor( $post ) ) {
			return;
		}
		add_meta_box(
			'wpevents_event_times',
			__( 'Event Time', 'wp-events' ),
			array( __CLASS__, 'render_event_times_box' ),
			'event',
			'side',
			'default'
		);
	}

	public static function render_event_times_box( $post ) {
		wp_nonce_field( 'wpevents_event_times_nonce', 'wpevents_event_times_nonce' );
		$start = get_post_meta( $post->ID, 'event_start', true );
		$end   = get_post_meta( $post->ID, 'event_end', true );
		echo '<label>' . esc_html__( 'Start', 'wp-events' ) . '</label><br />';
		echo '<input type="datetime-local" name="event_start" value="' . esc_attr( self::local_datetime( $start ) ) . '" style="width:100%" /><br />';
		echo '<label>' . esc_html__( 'End', 'wp-events' ) . '</label><br />';
		echo '<input type="datetime-local" name="event_end" value="' . esc_attr( self::local_datetime( $end ) ) . '" style="width:100%" />';
	}

	public static function save_event_times( $post_id ) {
		if ( EditorPanel::is_rest_request() ) {
			return;
		}
		if ( ! isset( $_POST['wpevents_event_times_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpevents_event_times_nonce'] ) ), 'wpevents_event_times_nonce' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( isset( $_POST['event_start'] ) ) {
			update_post_meta( $post_id, 'event_start', Sanitizer::sanitize_iso8601( sanitize_text_field( wp_unslash( $_POST['event_start'] ) ) ) );
		}
		if ( isset( $_POST['event_end'] ) ) {
			update_post_meta( $post_id, 'event_end', Sanitizer::sanitize_iso8601( sanitize_text_field( wp_unslash( $_POST['event_end'] ) ) ) );
		}
	}

	/**
	 * Format a stored ISO time for a datetime-local input.
	 *
	 * date() follows PHP's UTC timezone, so it showed the event an hour or two
	 * earlier than the stored site-local time. wp_date() uses the site timezone.
	 *
	 * @param mixed $iso Stored ISO 8601 datetime.
	 * @return string
	 */
	protected static function local_datetime( $iso ) {
		if ( ! is_string( $iso ) || '' === $iso ) {
			return '';
		}
		$ts = strtotime( $iso );
		if ( ! $ts ) {
			return '';
		}
		$formatted = wp_date( 'Y-m-d\TH:i', $ts );
		return is_string( $formatted ) ? $formatted : '';
	}

	public static function add_recurrence_meta_box( $post ) {
		if ( EditorPanel::uses_block_editor( $post ) ) {
			return;
		}
		add_meta_box(
			'wpevents_event_recurrence',
			__( 'Event Recurrence', 'wp-events' ),
			array( __CLASS__, 'render_recurrence_box' ),
			'event',
			'side',
			'default'
		);
	}

	public static function render_recurrence_box( $post ) {
		wp_nonce_field( 'wpevents_recurrence_nonce', 'wpevents_recurrence_nonce' );
		$type      = get_post_meta( $post->ID, 'recurrence_type', true );
		$interval  = get_post_meta( $post->ID, 'recurrence_interval', true );
		$end       = get_post_meta( $post->ID, 'recurrence_end', true );
		$dates     = Sanitizer::sanitize_dates_array( get_post_meta( $post->ID, 'recurrence_dates', true ) );
		$is_custom = ( 'custom' === $type );
		$show_rule = ( '' !== $type && ! $is_custom );

		echo '<label for="wpevents-recurrence-type">' . esc_html__( 'Type', 'wp-events' ) . '</label><br />';
		echo '<select id="wpevents-recurrence-type" name="recurrence_type" style="width:85%">';
		$types = array(
			''        => __( 'None', 'wp-events' ),
			'daily'   => __( 'Daily', 'wp-events' ),
			'weekly'  => __( 'Weekly', 'wp-events' ),
			'monthly' => __( 'Monthly', 'wp-events' ),
			'yearly'  => __( 'Yearly', 'wp-events' ),
			'custom'  => __( 'Custom', 'wp-events' ),
		);
		foreach ( $types as $val => $label ) {
			echo '<option value="' . esc_attr( $val ) . '"' . selected( $type, $val, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><br />';

		echo '<div class="wpevents-recurrence-rule"' . ( $show_rule ? '' : ' hidden' ) . '>';
		echo '<label for="wpevents-recurrence-interval">' . esc_html__( 'Interval', 'wp-events' ) . '</label><br />';
		echo '<input type="number" id="wpevents-recurrence-interval" name="recurrence_interval" value="' . esc_attr( $interval ) . '" min="1" style="width:100%" /><br />';
		echo '<label for="wpevents-recurrence-end">' . esc_html__( 'End date', 'wp-events' ) . '</label><br />';
		echo '<input type="date" id="wpevents-recurrence-end" name="recurrence_end" value="' . esc_attr( $end ) . '" style="width:100%" />';
		echo '</div>';

		echo '<div class="wpevents-recurrence-dates"' . ( $is_custom ? '' : ' hidden' ) . '>';
		echo '<p>' . esc_html__( 'Add one date at a time. Each date uses the event start and end time.', 'wp-events' ) . '</p>';
		echo '<div id="wpevents-recurrence-date-list">';
		if ( empty( $dates ) ) {
			$dates = array( '' );
		}
		foreach ( $dates as $index => $date ) {
			self::render_recurrence_date_row( $date, (int) $index );
		}
		echo '</div>';
		echo '<p><button type="button" class="button wpevents-recurrence-date-add">' . esc_html__( 'Add date', 'wp-events' ) . '</button></p>';
		echo '</div>';
	}

	/**
	 * One custom recurrence date field with a remove button.
	 *
	 * @param string $date  Y-m-d date or empty.
	 * @param int    $index Row index for the input id.
	 */
	private static function render_recurrence_date_row( $date, $index ) {
		$input_id = 'wpevents-recurrence-date-' . $index;
		echo '<p class="wpevents-recurrence-date-row">';
		echo '<label class="screen-reader-text" for="' . esc_attr( $input_id ) . '">' . esc_html__( 'Date', 'wp-events' ) . '</label>';
		echo '<input type="date" id="' . esc_attr( $input_id ) . '" name="recurrence_dates[]" value="' . esc_attr( $date ) . '" />';
		echo ' <button type="button" class="button-link wpevents-recurrence-date-remove">' . esc_html__( 'Remove date', 'wp-events' ) . '</button>';
		echo '</p>';
	}

	public static function save_recurrence_meta( $post_id ) {
		if ( EditorPanel::is_rest_request() ) {
			return;
		}
		if ( ! isset( $_POST['wpevents_recurrence_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpevents_recurrence_nonce'] ) ), 'wpevents_recurrence_nonce' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( isset( $_POST['recurrence_type'] ) ) {
			update_post_meta( $post_id, 'recurrence_type', Sanitizer::sanitize_recurrence_type( sanitize_text_field( wp_unslash( $_POST['recurrence_type'] ) ) ) );
		}
		if ( isset( $_POST['recurrence_interval'] ) ) {
			update_post_meta( $post_id, 'recurrence_interval', absint( $_POST['recurrence_interval'] ) );
		}
		if ( isset( $_POST['recurrence_end'] ) ) {
			update_post_meta( $post_id, 'recurrence_end', sanitize_text_field( wp_unslash( $_POST['recurrence_end'] ) ) );
		}

		$raw_dates = array();
		if ( isset( $_POST['recurrence_dates'] ) && is_array( $_POST['recurrence_dates'] ) ) {
			$raw_dates = array_map( 'sanitize_text_field', wp_unslash( $_POST['recurrence_dates'] ) );
		}
		$dates = Sanitizer::sanitize_dates_array( $raw_dates );
		if ( empty( $dates ) ) {
			delete_post_meta( $post_id, 'recurrence_dates' );
		} else {
			update_post_meta( $post_id, 'recurrence_dates', $dates );
		}
	}

	public static function add_event_venue_organizer_box( $post ) {
		if ( EditorPanel::uses_block_editor( $post ) ) {
			return;
		}
		add_meta_box(
			'wpevents_event_venue_organizer',
			__( 'Event Venue & Organizers', 'wp-events' ),
			array( __CLASS__, 'render_event_venue_organizer_box' ),
			'event',
			'side',
			'default'
		);
	}

	public static function render_event_venue_organizer_box( $post ) {
		wp_nonce_field( 'wpevents_venue_organizer_nonce', 'wpevents_venue_organizer_nonce' );

		$selected_venue      = (int) get_post_meta( $post->ID, 'event_venue', true );
		$selected_organizers = get_post_meta( $post->ID, 'event_organizer', true );
		if ( ! is_array( $selected_organizers ) ) {
			$selected_organizers = ( '' === $selected_organizers || false === $selected_organizers ) ? array() : array( $selected_organizers );
		}
		$selected_organizers = array_map( 'absint', $selected_organizers );

		$venues = get_posts(
			array(
				'post_type'   => 'venue',
				'numberposts' => -1,
				'post_status' => 'publish',
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);

		echo '<div class="wpevents-related" data-target="venue">';
		echo '<h4>' . esc_html__( 'Venue', 'wp-events' ) . '</h4>';
		echo '<label class="screen-reader-text" for="wpevents-event-venue">' . esc_html__( 'Venue', 'wp-events' ) . '</label>';
		echo '<select id="wpevents-event-venue" name="event_venue" style="width:100%">';
		echo '<option value="">' . esc_html__( 'Select a venue...', 'wp-events' ) . '</option>';
		foreach ( $venues as $venue ) {
			echo '<option value="' . esc_attr( (string) $venue->ID ) . '"' . selected( $selected_venue, $venue->ID, false ) . '>' . esc_html( $venue->post_title ) . '</option>';
		}
		echo '</select>';
		echo '<p class="wpevents-related-message" role="status"></p>';
		self::render_related_create_form(
			'venue',
			__( 'Create venue', 'wp-events' ),
			__( 'Create and select', 'wp-events' ),
			array(
				'address'     => __( 'Street Address', 'wp-events' ),
				'postal_code' => __( 'Postal Code', 'wp-events' ),
				'city'        => __( 'City', 'wp-events' ),
			),
			empty( $venues )
		);
		echo '</div>';

		$organizers = get_posts(
			array(
				'post_type'   => 'organizer',
				'numberposts' => -1,
				'post_status' => 'publish',
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);

		echo '<div class="wpevents-related" data-target="organizer">';
		echo '<h4>' . esc_html__( 'Organizers', 'wp-events' ) . '</h4>';
		echo '<div id="wpevents-organizer-list" style="max-height:150px;overflow-y:auto;border:1px solid #ddd;padding:5px;">';
		foreach ( $organizers as $organizer ) {
			echo '<label style="display:block;margin:5px 0;">';
			echo '<input type="checkbox" name="event_organizer[]" value="' . esc_attr( (string) $organizer->ID ) . '" ' . checked( in_array( (int) $organizer->ID, $selected_organizers, true ), true, false ) . '> ';
			echo esc_html( $organizer->post_title );
			echo '</label>';
		}
		echo '</div>';
		echo '<p class="wpevents-related-message" role="status"></p>';
		self::render_related_create_form(
			'organizer',
			__( 'Create organizer', 'wp-events' ),
			__( 'Create and select', 'wp-events' ),
			array(
				'email' => __( 'Email', 'wp-events' ),
				'phone' => __( 'Phone', 'wp-events' ),
			),
			empty( $organizers )
		);
		echo '</div>';
	}

	/**
	 * Inline form for creating a venue or organizer without leaving the event.
	 *
	 * @param string               $target       venue|organizer.
	 * @param string               $toggle_label Button that reveals the form.
	 * @param string               $create_label Button that saves the new post.
	 * @param array<string,string> $fields       Extra fields keyed by meta suffix.
	 * @param bool                 $start_open   Whether the form is visible immediately.
	 */
	private static function render_related_create_form( $target, $toggle_label, $create_label, array $fields, $start_open ) {
		if ( ! current_user_can( 'edit_events' ) && ! current_user_can( 'publish_posts' ) ) {
			return;
		}

		$title_id = 'wpevents-new-' . $target . '-title';
		echo '<p><button type="button" class="button wpevents-related-toggle" aria-expanded="' . ( $start_open ? 'true' : 'false' ) . '" aria-controls="wpevents-new-' . esc_attr( $target ) . '">' . esc_html( $toggle_label ) . '</button></p>';
		echo '<div id="wpevents-new-' . esc_attr( $target ) . '" class="wpevents-related-form"' . ( $start_open ? '' : ' hidden' ) . '>';
		echo '<p><label for="' . esc_attr( $title_id ) . '">' . esc_html__( 'Name', 'wp-events' ) . '</label><br>';
		echo '<input type="text" id="' . esc_attr( $title_id ) . '" class="wpevents-related-title" style="width:100%" /></p>';

		foreach ( $fields as $key => $label ) {
			$field_id = 'wpevents-new-' . $target . '-' . $key;
			$type     = 'email' === $key ? 'email' : 'text';
			echo '<p><label for="' . esc_attr( $field_id ) . '">' . esc_html( $label ) . '</label><br>';
			echo '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $field_id ) . '" data-field="' . esc_attr( $key ) . '" style="width:100%" /></p>';
		}

		echo '<p><button type="button" class="button button-primary wpevents-related-create">' . esc_html( $create_label ) . '</button></p>';
		echo '</div>';
	}

	public static function save_event_venue_organizer( $post_id ) {
		if ( EditorPanel::is_rest_request() ) {
			return;
		}
		// Check nonce.
		if ( ! isset( $_POST['wpevents_venue_organizer_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpevents_venue_organizer_nonce'] ) ), 'wpevents_venue_organizer_nonce' ) ) {
			return;
		}

		// Check if user has permission to edit.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Save venue.
		if ( isset( $_POST['event_venue'] ) ) {
			$venue_id = (int) $_POST['event_venue'];
			if ( $venue_id > 0 ) {
				update_post_meta( $post_id, 'event_venue', $venue_id );
			} else {
				delete_post_meta( $post_id, 'event_venue' );
			}
		}

		// Save organizers.
		if ( isset( $_POST['event_organizer'] ) && is_array( $_POST['event_organizer'] ) ) {
			$organizer_ids = array_map( 'absint', $_POST['event_organizer'] );
			$organizer_ids = array_filter( $organizer_ids ); // Remove empty values
			if ( ! empty( $organizer_ids ) ) {
				update_post_meta( $post_id, 'event_organizer', $organizer_ids );
			} else {
				delete_post_meta( $post_id, 'event_organizer' );
			}
		} else {
			delete_post_meta( $post_id, 'event_organizer' );
		}
	}

	public static function add_event_price_box( $post ) {
		if ( EditorPanel::uses_block_editor( $post ) ) {
			return;
		}
		add_meta_box(
			'wpevents_event_price',
			__( 'Event Price', 'wp-events' ),
			array( __CLASS__, 'render_event_price_box' ),
			'event',
			'side',
			'default'
		);
	}

	public static function render_event_price_box( $post ) {
		wp_nonce_field( 'wpevents_price_nonce', 'wpevents_price_nonce' );

		$price    = get_post_meta( $post->ID, 'event_price', true );
		$currency = get_post_meta( $post->ID, 'event_currency', true );

		// Default currency.
		if ( empty( $currency ) ) {
			$currency = 'DKK';
		}

		echo '<p>';
		echo '<label for="event_price">' . esc_html__( 'Price', 'wp-events' ) . '</label><br>';
		echo '<input type="number" id="event_price" name="event_price" value="' . esc_attr( $price ) . '" min="0" step="0.01" style="width:100%" placeholder="0.00" />';
		echo '</p>';

		echo '<p>';
		echo '<label for="event_currency">' . esc_html__( 'Currency', 'wp-events' ) . '</label><br>';
		echo '<select id="event_currency" name="event_currency" style="width:85%">';

		$currencies = array(
			'DKK' => 'DKK - Danish Krone',
			'EUR' => 'EUR - Euro',
			'USD' => 'USD - US Dollar',
			'GBP' => 'GBP - British Pound',
			'NOK' => 'NOK - Norwegian Krone',
			'SEK' => 'SEK - Swedish Krona',
		);

		foreach ( $currencies as $code => $label ) {
			echo '<option value="' . esc_attr( $code ) . '"' . selected( $currency, $code, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '</p>';

		echo '<p><small>' . esc_html__( 'Leave price empty if the event is free', 'wp-events' ) . '</small></p>';
	}

	public static function save_event_price( $post_id ) {
		if ( EditorPanel::is_rest_request() ) {
			return;
		}
		// Check nonce.
		if ( ! isset( $_POST['wpevents_price_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpevents_price_nonce'] ) ), 'wpevents_price_nonce' ) ) {
			return;
		}

		// Check if user has permission to edit.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Save price.
		if ( isset( $_POST['event_price'] ) ) {
			$price = sanitize_text_field( wp_unslash( $_POST['event_price'] ) );
			if ( is_numeric( $price ) && $price > 0 ) {
				update_post_meta( $post_id, 'event_price', (float) $price );
			} else {
				delete_post_meta( $post_id, 'event_price' );
			}
		}

		// Save currency.
		if ( isset( $_POST['event_currency'] ) ) {
			$currency           = strtoupper( sanitize_text_field( wp_unslash( $_POST['event_currency'] ) ) );
			$allowed_currencies = array( 'DKK', 'EUR', 'USD', 'GBP', 'NOK', 'SEK' );
			if ( in_array( $currency, $allowed_currencies, true ) ) {
				update_post_meta( $post_id, 'event_currency', $currency );
			}
		}
	}

	public static function add_venue_meta_box() {
		add_meta_box(
			'wpevents_venue_details',
			__( 'Venue Details', 'wp-events' ),
			array( __CLASS__, 'render_venue_box' ),
			'venue',
			'normal',
			'default'
		);
	}

	public static function render_venue_box( $post ) {
		wp_nonce_field( 'wpevents_venue_meta_nonce', 'wpevents_venue_meta_nonce' );
		// Featured Image section.
		echo '<div style="margin-bottom: 20px;">';
		echo '<h4>' . esc_html__( 'Featured Image', 'wp-events' ) . '</h4>';
		$featured_image = get_the_post_thumbnail( $post->ID, 'medium' );
		if ( $featured_image ) {
			echo '<div style="margin-bottom: 10px;">' . wp_kses_post( $featured_image ) . '</div>';
		}
		echo '<p>';
		echo '<input type="button" id="venue_featured_image_button" class="button" value="' . esc_attr__( 'Set Featured Image', 'wp-events' ) . '" />';
		if ( $featured_image ) {
			echo ' <input type="button" id="venue_remove_image_button" class="button" value="' . esc_attr__( 'Remove Image', 'wp-events' ) . '" />';
		}
		echo '</p>';
		echo '</div>';

		$fields = array(
			'venue_address'     => __( 'Street Address', 'wp-events' ),
			'venue_city'        => __( 'City', 'wp-events' ),
			'venue_postal_code' => __( 'Postal Code', 'wp-events' ),
			'venue_country'     => __( 'Country', 'wp-events' ),
			'venue_phone'       => __( 'Phone', 'wp-events' ),
			'venue_email'       => __( 'Email', 'wp-events' ),
			'venue_website'     => __( 'Website', 'wp-events' ),
			'venue_facebook'    => __( 'Facebook URL', 'wp-events' ),
			'venue_instagram'   => __( 'Instagram URL', 'wp-events' ),
		);

		foreach ( $fields as $key => $label ) {
			$value = get_post_meta( $post->ID, $key, true );
			$type  = ( 'venue_email' === $key ) ? 'email' : ( strpos( $key, 'facebook' ) !== false || strpos( $key, 'instagram' ) !== false || strpos( $key, 'website' ) !== false ? 'url' : 'text' );
			echo '<p><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><br>';
			echo '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" style="width:100%" /></p>';
		}

		// Google Maps settings.
		echo '<h4>' . esc_html__( 'Google Maps', 'wp-events' ) . '</h4>';
		$show_directions = get_post_meta( $post->ID, 'venue_show_directions', true );
		echo '<p><label>';
		echo '<input type="checkbox" name="venue_show_directions" value="1"' . checked( $show_directions, 1, false ) . '>';
		echo ' ' . esc_html__( 'Show "Get Directions" link', 'wp-events' );
		echo '</label></p>';

		// Custom Google Maps URL (optional override)
		$custom_maps_url = get_post_meta( $post->ID, 'venue_custom_maps_url', true );
		echo '<p><label for="venue_custom_maps_url">' . esc_html__( 'Custom Google Maps URL (optional)', 'wp-events' ) . '</label><br>';
		echo '<input type="url" id="venue_custom_maps_url" name="venue_custom_maps_url" value="' . esc_attr( $custom_maps_url ) . '" style="width:100%" placeholder="https://maps.google.com/..." /></p>';
		echo '<small>' . esc_html__( 'Leave empty to auto-generate from address fields', 'wp-events' ) . '</small>';

		// Other social media (array)
		$other_social = get_post_meta( $post->ID, 'venue_other_social', true );
		if ( ! is_array( $other_social ) ) {
			$other_social = array();
		}
		echo '<p><label>' . esc_html__( 'Other Social Media URLs', 'wp-events' ) . '</label><br>';
		echo '<textarea name="venue_other_social" rows="3" style="width:100%" placeholder="' . esc_attr__( 'One URL per line', 'wp-events' ) . '">' . esc_textarea( implode( "\n", $other_social ) ) . '</textarea></p>';
	}

	public static function save_venue_meta( $post_id ) {
		if ( ! isset( $_POST['wpevents_venue_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpevents_venue_meta_nonce'] ) ), 'wpevents_venue_meta_nonce' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$fields = array( 'venue_address', 'venue_city', 'venue_postal_code', 'venue_country', 'venue_phone', 'venue_email', 'venue_website', 'venue_facebook', 'venue_instagram', 'venue_custom_maps_url' );
		foreach ( $fields as $field ) {
			if ( isset( $_POST[ $field ] ) ) {
				$value = sanitize_text_field( wp_unslash( $_POST[ $field ] ) );
				if ( in_array( $field, array( 'venue_email' ), true ) ) {
					$value = sanitize_email( $value );
				} elseif ( in_array( $field, array( 'venue_website', 'venue_facebook', 'venue_instagram', 'venue_custom_maps_url' ), true ) ) {
					$value = esc_url_raw( wp_unslash( $_POST[ $field ] ) );
				}
				update_post_meta( $post_id, $field, $value );
			}
		}

		// Handle checkbox for directions.
		if ( isset( $_POST['venue_show_directions'] ) ) {
			update_post_meta( $post_id, 'venue_show_directions', 1 );
		} else {
			delete_post_meta( $post_id, 'venue_show_directions' );
		}

		if ( isset( $_POST['venue_other_social'] ) ) {
			$urls = array_filter( array_map( 'trim', explode( "\n", sanitize_textarea_field( wp_unslash( $_POST['venue_other_social'] ) ) ) ) );
			$urls = array_map( 'esc_url_raw', $urls );
			update_post_meta( $post_id, 'venue_other_social', $urls );
		}
	}

	public static function add_organizer_meta_box() {
		add_meta_box(
			'wpevents_organizer_details',
			__( 'Organizer Details', 'wp-events' ),
			array( __CLASS__, 'render_organizer_box' ),
			'organizer',
			'normal',
			'default'
		);
	}

	public static function render_organizer_box( $post ) {
		wp_nonce_field( 'wpevents_organizer_meta_nonce', 'wpevents_organizer_meta_nonce' );
		$fields = array(
			'organizer_phone'   => __( 'Phone', 'wp-events' ),
			'organizer_email'   => __( 'Email', 'wp-events' ),
			'organizer_website' => __( 'Website', 'wp-events' ),
		);

		foreach ( $fields as $key => $label ) {
			$value = get_post_meta( $post->ID, $key, true );
			$type  = ( 'organizer_email' === $key ) ? 'email' : ( strpos( $key, 'website' ) !== false ? 'url' : 'text' );
			echo '<p><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><br>';
			echo '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" style="width:100%" /></p>';
		}
	}

	public static function save_organizer_meta( $post_id ) {
		if ( ! isset( $_POST['wpevents_organizer_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpevents_organizer_meta_nonce'] ) ), 'wpevents_organizer_meta_nonce' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$fields = array( 'organizer_phone', 'organizer_email', 'organizer_website' );
		foreach ( $fields as $field ) {
			if ( isset( $_POST[ $field ] ) ) {
				$value = sanitize_text_field( wp_unslash( $_POST[ $field ] ) );
				if ( 'organizer_email' === $field ) {
					$value = sanitize_email( $value );
				} elseif ( 'organizer_website' === $field ) {
					$value = esc_url_raw( wp_unslash( $_POST[ $field ] ) );
				}
				update_post_meta( $post_id, $field, $value );
			}
		}
	}

	public static function enqueue_admin_scripts( $hook_suffix ) {
		global $post_type;

		if ( in_array( $post_type, array( 'event', 'venue', 'organizer' ), true ) ) {
			wp_enqueue_media();
			wp_enqueue_script(
				'wp-events-admin',
				WPEVENTS_PLUGIN_URL . 'assets/admin.js',
				array( 'jquery', 'media-upload', 'media-views' ),
				WPEVENTS_VERSION,
				true
			);

			wp_localize_script(
				'wp-events-admin',
				'wp_events_admin',
				array(
					'nonce'    => wp_create_nonce( 'wp_events_admin_nonce' ),
					'ajax_url' => admin_url( 'admin-ajax.php' ),
					'i18n'     => array(
						'saving'           => __( 'Saving…', 'wp-events' ),
						'nameRequired'     => __( 'Enter a name.', 'wp-events' ),
						'venueCreated'     => __( 'Venue created.', 'wp-events' ),
						'organizerCreated' => __( 'Organizer created.', 'wp-events' ),
						'createFailed'     => __( 'Could not save. Try again.', 'wp-events' ),
						'editDetails'      => __( 'Edit details', 'wp-events' ),
						'date'             => __( 'Date', 'wp-events' ),
						'removeDate'       => __( 'Remove date', 'wp-events' ),
					),
				)
			);

			wp_register_style( 'wp-events-admin', false, array(), WPEVENTS_VERSION );
			wp_enqueue_style( 'wp-events-admin' );
			wp_add_inline_style(
				'wp-events-admin',
				'.wpevents-related-form[hidden]{display:none !important}.wpevents-related-message{margin:8px 0}.wpevents-recurrence-rule[hidden],.wpevents-recurrence-dates[hidden]{display:none !important}.wpevents-recurrence-date-row{display:flex;gap:6px;align-items:center}.wpevents-recurrence-date-row input{flex:1;min-width:0}'
			);
		}
	}

}
