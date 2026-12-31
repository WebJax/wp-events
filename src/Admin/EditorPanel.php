<?php
/**
 * Block editor sidebar for event fields.
 *
 * @package WPEvents
 */

namespace WPEvents\Admin;

use WPEvents\AdditionalFeatures;
use WPEvents\WooCommerce;

/**
 * Registers the event document panel and keeps REST saves compatible
 * with the classic meta box storage rules.
 */
class EditorPanel {

	/**
	 * Ticket product IDs stored before a REST update, or null when that
	 * request does not include the list.
	 *
	 * @var int[]|null
	 */
	private static $previous_ticket_ids = null;

	/**
	 * Meta keys the sidebar writes. Hidden from the Custom Fields box so a
	 * stale copy cannot overwrite the block editor save.
	 *
	 * @return string[]
	 */
	public static function protected_keys() {
		return array(
			'event_start',
			'event_end',
			'event_price',
			'event_currency',
			'event_venue',
			'event_organizer',
			'recurrence_type',
			'recurrence_interval',
			'recurrence_end',
			'recurrence_dates',
			'event_status',
			'enable_registration',
			'max_attendees',
			'registration_deadline',
			'require_approval',
			'enable_tickets',
			'ticket_product_ids',
			'ticket_product_id',
			'ticket_capacity',
			'ticket_member_prices',
			'assigned_organizer_users',
		);
	}

	/**
	 * Register editor hooks.
	 */
	public static function register() {
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue' ) );
		add_filter( 'is_protected_meta', array( __CLASS__, 'protect_meta_key' ), 10, 3 );
		add_filter( 'rest_pre_insert_event', array( __CLASS__, 'remember_previous_tickets' ), 10, 2 );
		add_action( 'rest_after_insert_event', array( __CLASS__, 'cleanup_rest_meta' ), 10, 3 );
	}

	/**
	 * Whether this event screen is using the block editor.
	 *
	 * @param mixed $post Post being edited.
	 * @return bool
	 */
	public static function uses_block_editor( $post ) {
		if ( ! $post instanceof \WP_Post || ! function_exists( 'use_block_editor_for_post' ) ) {
			return false;
		}
		return use_block_editor_for_post( $post );
	}

	/**
	 * Whether the current save came from the REST API.
	 *
	 * @return bool
	 */
	public static function is_rest_request() {
		return defined( 'REST_REQUEST' ) && REST_REQUEST;
	}

	/**
	 * Enqueue the sidebar script on the event block editor.
	 */
	public static function enqueue() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'event' !== $screen->post_type ) {
			return;
		}

		wp_enqueue_script(
			'wpevents-event-sidebar',
			WPEVENTS_PLUGIN_URL . 'assets/event-sidebar.js',
			array(
				'wp-plugins',
				'wp-editor',
				'wp-element',
				'wp-components',
				'wp-data',
				'wp-core-data',
				'wp-date',
				'wp-html-entities',
				'wp-preferences',
			),
			WPEVENTS_VERSION,
			true
		);

		wp_localize_script(
			'wpevents-event-sidebar',
			'wpeventsEditor',
			self::script_data()
		);

		wp_register_style( 'wpevents-event-sidebar', false, array(), WPEVENTS_VERSION );
		wp_enqueue_style( 'wpevents-event-sidebar' );
		wp_add_inline_style( 'wpevents-event-sidebar', self::inline_css() );
	}

	/**
	 * Hide sidebar meta from the Custom Fields box.
	 *
	 * @param bool   $protected Whether the key is protected.
	 * @param string $meta_key  Meta key.
	 * @param string $meta_type Object type.
	 * @return bool
	 */
	public static function protect_meta_key( $protected, $meta_key, $meta_type ) {
		if ( 'post' === $meta_type && in_array( $meta_key, self::protected_keys(), true ) ) {
			return true;
		}
		return $protected;
	}

	/**
	 * Remember ticket IDs from before this REST write.
	 *
	 * An empty list on an event that only has the legacy single product ID
	 * must not delete that legacy ID.
	 *
	 * @param \stdClass        $prepared Prepared post data.
	 * @param \WP_REST_Request $request  Request object.
	 * @return \stdClass
	 */
	public static function remember_previous_tickets( $prepared, $request ) {
		self::$previous_ticket_ids = null;
		if ( ! $request instanceof \WP_REST_Request ) {
			return $prepared;
		}
		$meta = $request->get_param( 'meta' );
		if ( ! is_array( $meta ) || ! array_key_exists( 'ticket_product_ids', $meta ) ) {
			return $prepared;
		}
		$post_id = (int) $request->get_param( 'id' );
		$raw     = $post_id ? get_post_meta( $post_id, 'ticket_product_ids', true ) : array();
		self::$previous_ticket_ids = is_array( $raw ) ? array_values( array_filter( array_map( 'absint', $raw ) ) ) : array();
		return $prepared;
	}

	/**
	 * Delete empty relations and keep the legacy ticket ID in sync.
	 *
	 * @param \WP_Post         $post     Saved event.
	 * @param \WP_REST_Request $request  Request object.
	 * @param bool             $creating Whether this insert created the post.
	 */
	public static function cleanup_rest_meta( $post, $request, $creating ) {
		unset( $creating );
		if ( ! $post instanceof \WP_Post || ! $request instanceof \WP_REST_Request ) {
			return;
		}
		$meta = $request->get_param( 'meta' );
		if ( ! is_array( $meta ) ) {
			return;
		}
		$post_id = (int) $post->ID;

		if ( array_key_exists( 'event_price', $meta ) ) {
			$price = get_post_meta( $post_id, 'event_price', true );
			if ( ! is_numeric( $price ) || (float) $price <= 0 ) {
				delete_post_meta( $post_id, 'event_price' );
			}
		}

		if ( array_key_exists( 'event_venue', $meta ) ) {
			if ( absint( get_post_meta( $post_id, 'event_venue', true ) ) <= 0 ) {
				delete_post_meta( $post_id, 'event_venue' );
			}
		}

		if ( array_key_exists( 'event_organizer', $meta ) ) {
			$organizers = get_post_meta( $post_id, 'event_organizer', true );
			$organizers = is_array( $organizers ) ? array_filter( array_map( 'absint', $organizers ) ) : array();
			if ( array() === $organizers ) {
				delete_post_meta( $post_id, 'event_organizer' );
			}
		}

		if ( array_key_exists( 'ticket_product_ids', $meta ) ) {
			self::sync_ticket_products( $post_id, $meta );
		}
	}

	/**
	 * Data for the sidebar script.
	 *
	 * @return array<string,mixed>
	 */
	private static function script_data() {
		global $post;
		$post_id = ( $post instanceof \WP_Post ) ? (int) $post->ID : 0;

		return array(
			'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
			'nonce'           => wp_create_nonce( 'wp_events_admin_nonce' ),
			'woo'             => class_exists( 'WooCommerce' ),
			'canCreate'       => current_user_can( 'edit_events' ) || current_user_can( 'publish_posts' ),
			'productNewUrl'   => admin_url( 'post-new.php?post_type=product' ),
			'users'           => self::assignable_users(),
			'registrations'   => $post_id ? AdditionalFeatures::editor_registrations( $post_id ) : array(),
			'statuses'        => self::options(
				array(
					'scheduled'   => __( 'Scheduled', 'wp-events' ),
					'cancelled'   => __( 'Cancelled', 'wp-events' ),
					'postponed'   => __( 'Postponed', 'wp-events' ),
					'rescheduled' => __( 'Rescheduled', 'wp-events' ),
					'sold_out'    => __( 'Sold Out', 'wp-events' ),
					'completed'   => __( 'Completed', 'wp-events' ),
				)
			),
			'currencies'      => self::options(
				array(
					'DKK' => 'DKK - Danish Krone',
					'EUR' => 'EUR - Euro',
					'USD' => 'USD - US Dollar',
					'GBP' => 'GBP - British Pound',
					'NOK' => 'NOK - Norwegian Krone',
					'SEK' => 'SEK - Swedish Krona',
				)
			),
			'recurrenceTypes' => self::options(
				array(
					''        => __( 'None', 'wp-events' ),
					'daily'   => __( 'Daily', 'wp-events' ),
					'weekly'  => __( 'Weekly', 'wp-events' ),
					'monthly' => __( 'Monthly', 'wp-events' ),
					'yearly'  => __( 'Yearly', 'wp-events' ),
					'custom'  => __( 'Custom', 'wp-events' ),
				)
			),
			'i18n'            => array(
				'panelTitle'             => __( 'Event', 'wp-events' ),
				'showFields'             => __( 'Show event fields', 'wp-events' ),
				'time'                   => __( 'Event Time', 'wp-events' ),
				'start'                  => __( 'Start', 'wp-events' ),
				'end'                    => __( 'End', 'wp-events' ),
				'recurrence'             => __( 'Event Recurrence', 'wp-events' ),
				'type'                   => __( 'Type', 'wp-events' ),
				'interval'               => __( 'Interval', 'wp-events' ),
				'endDate'                => __( 'End date', 'wp-events' ),
				'dates'                  => __( 'Dates', 'wp-events' ),
				'datesHelp'              => __( 'Add one date at a time. Each date uses the event start and end time.', 'wp-events' ),
				'addDate'                => __( 'Add date', 'wp-events' ),
				'removeDate'             => __( 'Remove date', 'wp-events' ),
				'occurrenceDate'         => __( 'Date', 'wp-events' ),
				'venue'                  => __( 'Venue', 'wp-events' ),
				'selectVenue'            => __( 'Select a venue...', 'wp-events' ),
				'organizers'             => __( 'Organizers', 'wp-events' ),
				'createVenue'            => __( 'Create venue', 'wp-events' ),
				'createOrganizer'        => __( 'Create organizer', 'wp-events' ),
				'createAndSelect'        => __( 'Create and select', 'wp-events' ),
				'name'                   => __( 'Name', 'wp-events' ),
				'address'                => __( 'Street Address', 'wp-events' ),
				'postalCode'             => __( 'Postal Code', 'wp-events' ),
				'city'                   => __( 'City', 'wp-events' ),
				'email'                  => __( 'Email', 'wp-events' ),
				'phone'                  => __( 'Phone', 'wp-events' ),
				'saving'                 => __( 'Saving…', 'wp-events' ),
				'nameRequired'           => __( 'Enter a name.', 'wp-events' ),
				'createFailed'           => __( 'Could not save. Try again.', 'wp-events' ),
				'price'                  => __( 'Event Price', 'wp-events' ),
				'priceLabel'             => __( 'Price', 'wp-events' ),
				'currency'               => __( 'Currency', 'wp-events' ),
				'priceHelp'              => __( 'Leave price empty if the event is free', 'wp-events' ),
				'status'                 => __( 'Event Status', 'wp-events' ),
				'statusHelp'             => __( 'This status will be displayed on the event page', 'wp-events' ),
				'tickets'                => __( 'Ticket Settings (WooCommerce)', 'wp-events' ),
				'enableTickets'          => __( 'Enable ticket sales', 'wp-events' ),
				'ticketProducts'         => __( 'Ticket Products:', 'wp-events' ),
				'capacity'               => __( 'Event Capacity:', 'wp-events' ),
				'capacityHelp'           => __( 'Shared maximum attendees across all ticket types (0 = unlimited). Each product also keeps its own WooCommerce stock.', 'wp-events' ),
				'createProduct'          => __( 'Create New Product', 'wp-events' ),
				'memberPrices'           => __( 'Member prices', 'wp-events' ),
				'memberPriceHelp'        => __( 'Optional price for visitors with an active membership, per ticket type. Leave empty to charge the catalog price. 0 is free for members. Save newly selected products before setting their member price.', 'wp-events' ),
				'memberPrice'            => __( 'Member price (%s)', 'wp-events' ),
				'registration'           => __( 'Registration Settings', 'wp-events' ),
				'enableRegistration'     => __( 'Enable Registration', 'wp-events' ),
				'enableRegistrationHelp' => __( 'Allow attendees to register for this event', 'wp-events' ),
				'maxAttendees'           => __( 'Maximum Attendees', 'wp-events' ),
				'unlimited'              => __( '0 = unlimited', 'wp-events' ),
				'deadline'               => __( 'Registration Deadline', 'wp-events' ),
				'deadlineHelp'           => __( 'Last date/time to register', 'wp-events' ),
				'requireApproval'        => __( 'Require Approval', 'wp-events' ),
				'requireApprovalHelp'    => __( 'Registrations require admin approval', 'wp-events' ),
				'currentRegistrations'   => __( 'Current Registrations', 'wp-events' ),
				'approve'                => __( 'Approve', 'wp-events' ),
				'reject'                 => __( 'Reject', 'wp-events' ),
				'delete'                 => __( 'Delete', 'wp-events' ),
				'deleteConfirm'          => __( 'Delete this registration?', 'wp-events' ),
				'access'                 => __( 'Assigned Organizers (Users)', 'wp-events' ),
				'accessHelp'             => __( 'Select users who can manage this event:', 'wp-events' ),
			),
		);
	}

	/**
	 * Users who can be assigned to manage an event.
	 *
	 * @return array<int,array{id:int,name:string,email:string}>
	 */
	private static function assignable_users() {
		$users = get_users(
			array(
				'role__in' => array( 'event_organizer', 'administrator', 'editor' ),
				'orderby'  => 'display_name',
				'order'    => 'ASC',
			)
		);
		$rows  = array();
		foreach ( $users as $user ) {
			if ( ! $user instanceof \WP_User ) {
				continue;
			}
			$rows[] = array(
				'id'    => (int) $user->ID,
				'name'  => $user->display_name,
				'email' => $user->user_email,
			);
		}
		return $rows;
	}

	/**
	 * Build value/label pairs for a select control.
	 *
	 * @param array<string,string> $options Options keyed by stored value.
	 * @return array<int,array{value:string,label:string}>
	 */
	private static function options( array $options ) {
		$rows = array();
		foreach ( $options as $value => $label ) {
			$rows[] = array(
				'value' => (string) $value,
				'label' => $label,
			);
		}
		return $rows;
	}

	/**
	 * Keep ticket_product_id aligned with the first selected product.
	 *
	 * @param int                  $post_id      Event ID.
	 * @param array<string,mixed>  $request_meta Meta from the REST request.
	 */
	private static function sync_ticket_products( $post_id, array $request_meta ) {
		$saved = get_post_meta( $post_id, 'ticket_product_ids', true );
		$ids   = is_array( $saved ) ? array_values( array_unique( array_filter( array_map( 'absint', $saved ) ) ) ) : array();
		$previous = is_array( self::$previous_ticket_ids ) ? self::$previous_ticket_ids : array();
		$clear    = array_key_exists( 'ticket_product_id', $request_meta ) && absint( $request_meta['ticket_product_id'] ) === 0;

		if ( array() === $ids ) {
			if ( $clear || array() !== array_filter( $previous ) ) {
				delete_post_meta( $post_id, 'ticket_product_ids' );
				delete_post_meta( $post_id, 'ticket_product_id' );
				delete_post_meta( $post_id, WooCommerce::MEMBER_PRICES_META );
				return;
			}
			$legacy  = absint( get_post_meta( $post_id, 'ticket_product_id', true ) );
			$allowed = $legacy > 0 ? array( $legacy ) : array();
		} else {
			update_post_meta( $post_id, 'ticket_product_id', $ids[0] );
			$allowed = $ids;
		}

		self::prune_member_prices( $post_id, $allowed );
	}

	/**
	 * Drop member prices for products that are no longer selected.
	 *
	 * @param int   $post_id Event ID.
	 * @param int[] $allowed Product IDs that may keep a member price.
	 */
	private static function prune_member_prices( $post_id, array $allowed ) {
		$raw = get_post_meta( $post_id, WooCommerce::MEMBER_PRICES_META, true );
		if ( ! is_array( $raw ) || array() === $raw ) {
			delete_post_meta( $post_id, WooCommerce::MEMBER_PRICES_META );
			return;
		}

		$kept = array();
		foreach ( $raw as $product_id => $amount ) {
			$product_id = absint( $product_id );
			if ( $product_id > 0 && in_array( $product_id, $allowed, true ) && is_numeric( $amount ) ) {
				$kept[ $product_id ] = $amount;
			}
		}

		if ( array() === $kept ) {
			delete_post_meta( $post_id, WooCommerce::MEMBER_PRICES_META );
			return;
		}
		update_post_meta( $post_id, WooCommerce::MEMBER_PRICES_META, $kept );
	}

	/**
	 * Sidebar layout. Kept inline, matching the sticky editor style.
	 *
	 * @return string
	 */
	private static function inline_css() {
		return '.wpevents-event-panel__toolbar{display:flex;gap:0.5rem;align-items:flex-start;justify-content:space-between}'
			. '.wpevents-event-panel__summary{margin:0;flex:1}'
			. '.wpevents-event-panel__section{margin-top:1rem}'
			. '.wpevents-event-panel__heading{margin:0 0 0.5rem;font-size:0.8125rem;font-weight:600}'
			. '.wpevents-event-panel__input{width:100%}'
			. '.wpevents-event-panel__price{display:flex;gap:0.5rem;align-items:flex-start}'
			. '.wpevents-event-panel__price-amount{flex:1;min-width:0}'
			. '.wpevents-event-panel__price-currency{flex:0 0 7.5rem;width:7.5rem}'
			. '.wpevents-event-panel__registration{margin-top:0.75rem}'
			. '.wpevents-event-panel__registration-row{display:flex;justify-content:space-between;gap:0.5rem;margin:0 0 0.5rem}'
			. '.wpevents-event-panel__registration-name{font-weight:600}'
			. '.wpevents-event-panel__actions{white-space:nowrap}'
			. '.wpevents-event-panel__error{margin:0.5rem 0}'
			. '.wpevents-event-panel__dates{display:flex;flex-direction:column;gap:0.5rem;margin:0.5rem 0}'
			. '.wpevents-event-panel__date-row{display:flex;gap:0.5rem;align-items:flex-end}'
			. '.wpevents-event-panel__date-row .components-base-control{flex:1;min-width:0}'
			. '.wpevents-event-panel__date-help{margin:0 0 0.5rem}';
	}
}
