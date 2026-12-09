<?php
/**
 * Pin events to the top of event listings.
 *
 * @package WPEvents
 */

namespace WPEvents;

/**
 * Sticky flag for events, matching the post editor's Sticky control.
 */
class Sticky {

	/**
	 * Post meta key. Stored as "1" when the event is pinned.
	 */
	const META_KEY = 'event_sticky';

	/**
	 * Sticky event IDs for the current request, soonest start first.
	 *
	 * @var int[]|null
	 */
	private static $ids = null;

	/**
	 * Register editor UI and list-table state.
	 */
	public static function init() {
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_editor' ) );
		add_action( 'add_meta_boxes_event', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post_event', array( __CLASS__, 'save_meta_box' ) );
		add_filter( 'display_post_states', array( __CLASS__, 'post_states' ), 10, 2 );
		add_filter( 'is_protected_meta', array( __CLASS__, 'protect_meta_key' ), 10, 3 );
		add_filter( 'add_post_metadata', array( __CLASS__, 'guard_sticky_meta_add' ), 10, 5 );
		add_filter( 'update_post_metadata', array( __CLASS__, 'guard_sticky_meta' ), 10, 5 );
		add_filter( 'delete_post_metadata', array( __CLASS__, 'guard_sticky_meta' ), 10, 5 );
	}

	/**
	 * Hide the sticky flag from the Custom Fields meta box.
	 *
	 * That box is submitted after the block editor save. Its inputs still hold
	 * the value from when the screen loaded, so an unprotected key is written
	 * back and the checkbox clears.
	 *
	 * @param bool   $protected Whether the key is protected.
	 * @param string $meta_key  Meta key.
	 * @param string $meta_type Object type.
	 * @return bool
	 */
	public static function protect_meta_key( $protected, $meta_key, $meta_type ) {
		if ( $meta_type === 'post' && $meta_key === self::META_KEY ) {
			return true;
		}

		return $protected;
	}

	/**
	 * Whether the current user may pin events to the front of listings.
	 *
	 * Same gate as core sticky posts: edit others' items and publish.
	 *
	 * @return bool
	 */
	public static function user_can_stick() {
		return current_user_can( 'edit_others_events' ) && current_user_can( 'publish_events' );
	}

	/**
	 * Ignore sticky writes from users who cannot pin events.
	 *
	 * Returning true skips the write and reports success, so an organizer
	 * save that includes the meta field is not rejected.
	 *
	 * @param mixed  $check      Short-circuit value.
	 * @param int    $object_id  Post ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Meta value.
	 * @param bool   $unique     Whether the key must be unique.
	 * @return mixed
	 */
	public static function guard_sticky_meta_add( $check, $object_id, $meta_key, $meta_value, $unique ) {
		if ( $meta_key !== self::META_KEY || self::user_can_stick() ) {
			return $check;
		}

		return true;
	}

	/**
	 * Ignore sticky updates and deletes from users who cannot pin events.
	 *
	 * @param mixed  $check      Short-circuit value.
	 * @param int    $object_id  Post ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Meta value.
	 * @param mixed  $prev_value Previous value or delete-all flag.
	 * @return mixed
	 */
	public static function guard_sticky_meta( $check, $object_id, $meta_key, $meta_value, $prev_value ) {
		if ( $meta_key !== self::META_KEY || self::user_can_stick() ) {
			return $check;
		}

		return true;
	}

	/**
	 * Store the sticky flag as "1" or an empty value.
	 *
	 * @param mixed $value Raw meta value.
	 * @return string
	 */
	public static function sanitize_sticky( $value ) {
		$sticky = rest_sanitize_boolean( $value );

		return $sticky ? '1' : '';
	}

	/**
	 * Whether an event is pinned.
	 *
	 * @param int $post_id Event ID.
	 * @return bool
	 */
	public static function is_sticky( $post_id ) {
		$post_id = (int) $post_id;
		if ( ! $post_id || get_post_type( $post_id ) !== 'event' ) {
			return false;
		}

		return (string) get_post_meta( $post_id, self::META_KEY, true ) === '1';
	}

	/**
	 * Published sticky event IDs, soonest start date first.
	 *
	 * @return int[]
	 */
	public static function get_ids() {
		if ( self::$ids !== null ) {
			return self::$ids;
		}

		$ids = get_posts(
			array(
				'post_type'              => 'event',
				'post_status'            => 'publish',
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'meta_query'             => array(
					array(
						'key'   => self::META_KEY,
						'value' => '1',
					),
				),
			)
		);

		$ids = array_map( 'intval', $ids );
		usort( $ids, array( __CLASS__, 'sort_by_start' ) );

		self::$ids = $ids;

		return self::$ids;
	}

	/**
	 * Order event IDs by start date, soonest first.
	 *
	 * @param int $a Event ID.
	 * @param int $b Event ID.
	 * @return int
	 */
	public static function sort_by_start( $a, $b ) {
		$start_a = (string) get_post_meta( $a, 'event_start', true );
		$start_b = (string) get_post_meta( $b, 'event_start', true );

		return strcmp( $start_a, $start_b );
	}

	/**
	 * Move sticky events to the front of a query.
	 *
	 * Modes:
	 * - first: sticky events first, then the rest of the query
	 * - only: sticky events that match the query
	 * - ignore: leave the query unchanged
	 *
	 * Sticky events that match the query but fell outside posts_per_page are
	 * pulled in. The result is trimmed back to posts_per_page.
	 *
	 * @param \WP_Query $query Query to reorder.
	 * @param string    $mode  first, only, or ignore.
	 */
	public static function prioritize( $query, $mode = 'first' ) {
		if ( ! $query instanceof \WP_Query ) {
			return;
		}

		if ( $query->get( 'post_type' ) !== 'event' ) {
			return;
		}

		if ( ! in_array( $mode, array( 'first', 'only', 'ignore' ), true ) ) {
			$mode = 'first';
		}

		if ( $mode === 'ignore' ) {
			return;
		}

		$sticky_ids = self::get_ids();
		if ( empty( $sticky_ids ) ) {
			if ( $mode === 'only' ) {
				self::replace_posts( $query, array() );
			}
			return;
		}

		$present = array();
		foreach ( $query->posts as $post ) {
			if ( $post instanceof \WP_Post ) {
				$present[ $post->ID ] = $post;
			}
		}

		$missing = array();
		foreach ( $sticky_ids as $sticky_id ) {
			if ( ! isset( $present[ $sticky_id ] ) ) {
				$missing[] = $sticky_id;
			}
		}

		foreach ( self::query_missing( $query, $missing ) as $post ) {
			$present[ $post->ID ] = $post;
		}

		$sticky_posts = array();
		foreach ( $sticky_ids as $sticky_id ) {
			if ( isset( $present[ $sticky_id ] ) ) {
				$sticky_posts[] = $present[ $sticky_id ];
			}
		}

		if ( $mode === 'only' ) {
			$merged = $sticky_posts;
		} else {
			$allowed = array_fill_keys( $sticky_ids, true );
			$rest    = array();
			foreach ( $query->posts as $post ) {
				if ( $post instanceof \WP_Post && ! isset( $allowed[ $post->ID ] ) ) {
					$rest[] = $post;
				}
			}
			$merged = array_merge( $sticky_posts, $rest );
		}

		$per_page = (int) $query->get( 'posts_per_page' );
		if ( $per_page > 0 ) {
			$merged = array_slice( $merged, 0, $per_page );
		}

		self::replace_posts( $query, $merged );
	}

	/**
	 * Checkbox in the block editor summary, next to status.
	 */
	public static function enqueue_editor() {
		$screen = get_current_screen();
		if ( ! $screen || $screen->post_type !== 'event' || ! self::user_can_stick() ) {
			return;
		}

		wp_enqueue_script(
			'wpevents-sticky',
			WPEVENTS_PLUGIN_URL . 'assets/event-sticky.js',
			array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data' ),
			WPEVENTS_VERSION,
			true
		);

		wp_localize_script(
			'wpevents-sticky',
			'wpeventsSticky',
			array(
				'canStick' => true,
				'label'    => __( 'Sticky', 'wp-events' ),
				'help'     => __( 'Pin this event to the top of the blog.', 'wp-events' ),
			)
		);

		wp_register_style( 'wpevents-sticky', false, array(), WPEVENTS_VERSION );
		wp_enqueue_style( 'wpevents-sticky' );
		wp_add_inline_style(
			'wpevents-sticky',
			'.wpevents-sticky-status.components-panel__row{display:block;}'
		);
	}

	/**
	 * Classic editor checkbox. The block editor uses the summary control instead.
	 */
	public static function add_meta_box() {
		if ( use_block_editor_for_post_type( 'event' ) || ! self::user_can_stick() ) {
			return;
		}

		add_meta_box(
			'wpevents_sticky',
			__( 'Sticky', 'wp-events' ),
			array( __CLASS__, 'render_meta_box' ),
			'event',
			'side',
			'high'
		);
	}

	/**
	 * Render the classic editor checkbox.
	 *
	 * @param \WP_Post $post Event being edited.
	 */
	public static function render_meta_box( $post ) {
		wp_nonce_field( 'wpevents_sticky', 'wpevents_sticky_nonce' );
		?>
		<label for="wpevents-event-sticky">
			<input id="wpevents-event-sticky" name="event_sticky" type="checkbox" value="1" <?php checked( self::is_sticky( $post->ID ) ); ?>>
			<?php esc_html_e( 'Sticky', 'wp-events' ); ?>
		</label>
		<p class="description"><?php esc_html_e( 'Pin this event to the top of the blog.', 'wp-events' ); ?></p>
		<?php
	}

	/**
	 * Save the classic editor checkbox.
	 *
	 * Block editor saves go through the REST meta field.
	 *
	 * @param int $post_id Event ID.
	 */
	public static function save_meta_box( $post_id ) {
		self::$ids = null;

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}

		if ( ! isset( $_POST['wpevents_sticky_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpevents_sticky_nonce'] ) ), 'wpevents_sticky' ) ) {
			return;
		}

		if ( ! self::user_can_stick() || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$sticky = isset( $_POST['event_sticky'] ) && sanitize_text_field( wp_unslash( $_POST['event_sticky'] ) ) === '1';
		if ( $sticky ) {
			update_post_meta( $post_id, self::META_KEY, '1' );
			return;
		}

		delete_post_meta( $post_id, self::META_KEY );
	}

	/**
	 * Show "Fastgjort" in the events list, same as sticky posts.
	 *
	 * @param string[] $states Post states.
	 * @param \WP_Post $post   Post row.
	 * @return string[]
	 */
	public static function post_states( $states, $post ) {
		if ( $post instanceof \WP_Post && $post->post_type === 'event' && self::is_sticky( $post->ID ) ) {
			$states['event_sticky'] = __( 'Sticky', 'wp-events' );
		}

		return $states;
	}

	/**
	 * Load sticky events that match the original query but were not returned.
	 *
	 * @param \WP_Query $query   Source query.
	 * @param int[]     $missing Sticky IDs absent from the source result.
	 * @return \WP_Post[]
	 */
	private static function query_missing( $query, $missing ) {
		$missing = array_values( array_filter( array_map( 'intval', $missing ) ) );
		if ( empty( $missing ) ) {
			return array();
		}

		$args = $query->query;
		if ( ! empty( $args['post__in'] ) ) {
			$missing = array_values( array_intersect( $missing, array_map( 'intval', (array) $args['post__in'] ) ) );
			if ( empty( $missing ) ) {
				return array();
			}
		}

		$args['post_type']           = 'event';
		$args['post__in']            = $missing;
		$args['posts_per_page']      = count( $missing );
		$args['paged']               = 1;
		$args['offset']              = 0;
		$args['ignore_sticky_posts'] = true;
		$args['no_found_rows']       = true;
		unset( $args['fields'] );

		if ( empty( $args['post_status'] ) ) {
			$args['post_status'] = 'publish';
		}

		$extra = new \WP_Query( $args );

		return $extra->posts;
	}

	/**
	 * Replace a query's posts and rewind the loop.
	 *
	 * @param \WP_Query  $query Query.
	 * @param \WP_Post[] $posts Replacement posts.
	 */
	private static function replace_posts( $query, $posts ) {
		$query->posts      = $posts;
		$query->post_count = count( $posts );
		$query->rewind_posts();
	}
}
