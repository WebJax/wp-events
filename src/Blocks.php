<?php
/**
 * Gutenberg blocks.
 *
 * @package WPEvents
 */

namespace WPEvents;

/**
 * Block registration and render callbacks.
 */
class Blocks {

	public static function init() {
		// Add block category
		add_filter( 'block_categories_all', array( __CLASS__, 'add_block_category' ), 10, 2 );

		// Register blocks on init
		add_action( 'init', array( __CLASS__, 'register_all_blocks' ), 20 );

		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );

		// Enqueue scripts for editor
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_editor_scripts' ) );

		// Enqueue frontend assets
		add_action( 'enqueue_block_assets', array( __CLASS__, 'enqueue_frontend_assets' ) );

	}

	/**
	 * Add WP Events block category
	 */
	public static function add_block_category( $categories, $post ) {
		return array_merge(
			$categories,
			array(
				array(
					'slug'  => 'wp-events',
					'title' => 'WP Events',
					'icon'  => 'calendar-alt',
				),
			)
		);
	}

	/**
	 * Register all blocks
	 */
	public static function register_all_blocks() {
		register_block_type(
			'wp-events/venue',
			array(
				'render_callback' => array( __CLASS__, 'render_venue_block' ),
				'supports'        => array(
					'align'      => array( 'left', 'center', 'right' ),
					'anchor'     => true,
					'className'  => true,
					'color'      => array(
						'gradients'                     => true,
						'link'                          => true,
						'__experimentalDefaultControls' => array(
							'background' => true,
							'text'       => true,
						),
					),
					'spacing'    => array(
						'margin'                        => true,
						'padding'                       => true,
						'__experimentalDefaultControls' => array(
							'margin'  => false,
							'padding' => false,
						),
					),
					'typography' => array(
						'fontSize'                      => true,
						'fontFamily'                    => true,
						'fontStyle'                     => true,
						'fontWeight'                    => true,
						'letterSpacing'                 => true,
						'lineHeight'                    => true,
						'textDecoration'                => true,
						'textTransform'                 => true,
						'__experimentalDefaultControls' => array(
							'fontSize' => true,
						),
					),
				),
				'attributes'      => array(
					'showAddress'    => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'showContact'    => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'showDirections' => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'linkToVenue'    => array(
						'type'    => 'boolean',
						'default' => true,
					),
				),
			)
		);

				register_block_type(
					'wp-events/organizer',
					array(
						'render_callback' => array( __CLASS__, 'render_organizer_block' ),
						'supports'        => array(
							'anchor'     => true,
							'className'  => true,
							'color'      => array(
								'gradients' => true,
								'link'      => true,
								'__experimentalDefaultControls' => array(
									'background' => true,
									'text'       => true,
								),
							),
							'spacing'    => array(
								'margin'  => true,
								'padding' => true,
								'__experimentalDefaultControls' => array(
									'margin'  => false,
									'padding' => false,
								),
							),
							'typography' => array(
								'fontSize'       => true,
								'fontFamily'     => true,
								'fontStyle'      => true,
								'fontWeight'     => true,
								'letterSpacing'  => true,
								'lineHeight'     => true,
								'textDecoration' => true,
								'textTransform'  => true,
								'__experimentalDefaultControls' => array(
									'fontSize' => true,
								),
							),
						),
						'attributes'      => array(
							'textAlign' => array(
								'type' => 'string',
							),
						),
					)
				);

		register_block_type(
			'wp-events/event-schedule',
			array(
				'render_callback' => array( __CLASS__, 'render_event_schedule_block' ),
				'supports'        => array(
					'align'      => array( 'left', 'center', 'right' ),
					'anchor'     => true,
					'className'  => true,
					'color'      => array(
						'gradients'                     => true,
						'link'                          => true,
						'__experimentalDefaultControls' => array(
							'background' => true,
							'text'       => true,
						),
					),
					'spacing'    => array(
						'margin'                        => true,
						'padding'                       => true,
						'__experimentalDefaultControls' => array(
							'margin'  => false,
							'padding' => false,
						),
					),
					'typography' => array(
						'fontSize'                      => true,
						'fontFamily'                    => true,
						'fontStyle'                     => true,
						'fontWeight'                    => true,
						'letterSpacing'                 => true,
						'lineHeight'                    => true,
						'textDecoration'                => true,
						'textTransform'                 => true,
						'__experimentalDefaultControls' => array(
							'fontSize' => true,
						),
					),
				),
				'attributes'      => array(
					'displayMode'   => array(
						'type'    => 'string',
						'default' => 'combined',
					),
					'timeSeparator' => array(
						'type'    => 'string',
						'default' => '–',
					),
					'dateFormat'    => array(
						'type'    => 'string',
						'default' => 'j. F Y',
					),
					'timeFormat'    => array(
						'type'    => 'string',
						'default' => 'H:i',
					),
					'showLabel'     => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'customLabel'   => array(
						'type'    => 'string',
						'default' => '',
					),
					'labelBold'     => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'labelItalic'   => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);

				register_block_type(
					'wp-events/events-list',
					array(
						'render_callback' => array( __CLASS__, 'render_events_list_block' ),
						'supports'        => array(
							'align'      => array( 'left', 'center', 'right', 'wide', 'full' ),
							'anchor'     => true,
							'className'  => true,
							'color'      => array(
								'gradients' => true,
								'link'      => true,
								'__experimentalDefaultControls' => array(
									'background' => true,
									'text'       => true,
								),
							),
							'spacing'    => array(
								'margin'  => true,
								'padding' => true,
								'__experimentalDefaultControls' => array(
									'margin'  => false,
									'padding' => false,
								),
							),
							'typography' => array(
								'fontSize'       => true,
								'fontFamily'     => true,
								'fontStyle'      => true,
								'fontWeight'     => true,
								'letterSpacing'  => true,
								'lineHeight'     => true,
								'textDecoration' => true,
								'textTransform'  => true,
								'__experimentalDefaultControls' => array(
									'fontSize' => true,
								),
							),
						),
						'attributes'      => array(
							'numberOfEvents' => array(
								'type'    => 'number',
								'default' => 5,
							),
							'showVenue'      => array(
								'type'    => 'boolean',
								'default' => true,
							),
							'showDate'       => array(
								'type'    => 'boolean',
								'default' => true,
							),
							'showExcerpt'    => array(
								'type'    => 'boolean',
								'default' => false,
							),
						),
					)
				);

		register_block_type(
			'wp-events/events-carousel',
			array(
				'render_callback' => array( __CLASS__, 'render_events_carousel_block' ),
				'supports'        => array(
					'align'      => array( 'left', 'center', 'right', 'wide', 'full' ),
					'anchor'     => true,
					'className'  => true,
					'color'      => array(
						'gradients'                     => true,
						'link'                          => true,
						'__experimentalDefaultControls' => array(
							'background' => true,
							'text'       => true,
						),
					),
					'spacing'    => array(
						'margin'                        => true,
						'padding'                       => true,
						'__experimentalDefaultControls' => array(
							'margin'  => false,
							'padding' => false,
						),
					),
					'typography' => array(
						'fontSize'                      => true,
						'fontFamily'                    => true,
						'fontStyle'                     => true,
						'fontWeight'                    => true,
						'letterSpacing'                 => true,
						'lineHeight'                    => true,
						'textDecoration'                => true,
						'textTransform'                 => true,
						'__experimentalDefaultControls' => array(
							'fontSize' => true,
						),
					),
				),
				'attributes'      => array(
					'numberOfEvents' => array(
						'type'    => 'number',
						'default' => 3,
					),
					'autoplay'       => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'showDots'       => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'showArrows'     => array(
						'type'    => 'boolean',
						'default' => true,
					),
				),
			)
		);

		// Event Price Block
		register_block_type(
			'wp-events/event-price',
			array(
				'render_callback' => array( __CLASS__, 'render_event_price_block' ),
				'supports'        => array(
					'anchor'     => true,
					'className'  => true,
					'color'      => array(
						'gradients'                     => true,
						'link'                          => true,
						'__experimentalDefaultControls' => array(
							'background' => true,
							'text'       => true,
						),
					),
					'spacing'    => array(
						'margin'                        => true,
						'padding'                       => true,
						'__experimentalDefaultControls' => array(
							'margin'  => false,
							'padding' => false,
						),
					),
					'typography' => array(
						'fontSize'                      => true,
						'fontFamily'                    => true,
						'fontStyle'                     => true,
						'fontWeight'                    => true,
						'letterSpacing'                 => true,
						'lineHeight'                    => true,
						'textDecoration'                => true,
						'textTransform'                 => true,
						'__experimentalDefaultControls' => array(
							'fontSize' => true,
						),
					),
				),
				'attributes'      => array(
					'textAlign'    => array(
						'type' => 'string',
					),
					'showLabel'    => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'customLabel'  => array(
						'type'    => 'string',
						'default' => 'Pris:',
					),
					'labelBold'    => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'labelItalic'  => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'showCurrency' => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'priceFormat'  => array(
						'type'    => 'string',
						'default' => 'after',
					),
				),
			)
		);

		register_block_type(
			'wp-events/single-event',
			array(
				'render_callback' => array( __CLASS__, 'render_single_event_block' ),
				'supports'        => array(
					'align'     => array( 'left', 'center', 'right', 'wide' ),
					'anchor'    => true,
					'className' => true,
				),
				'attributes'      => array(
					'eventId' => array(
						'type'    => 'number',
						'default' => 0,
					),
				),
			)
		);
	}

	/**
	 * Register editor search for the single event block.
	 *
	 * @return void
	 */
	public static function register_rest_routes() {
		register_rest_route(
			'wp-events/v1',
			'/event-search',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_search_events' ),
				'permission_callback' => array( __CLASS__, 'can_search_events' ),
				'args'                => array(
					'search' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Editors who can work with events may search titles.
	 *
	 * @return bool
	 */
	public static function can_search_events() {
		return current_user_can( 'edit_events' ) || current_user_can( 'edit_posts' );
	}

	/**
	 * Search events by title for the single event block.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function rest_search_events( $request ) {
		$search = trim( (string) $request->get_param( 'search' ) );
		if ( strlen( $search ) < 2 ) {
			return rest_ensure_response( array() );
		}

		$statuses = array( 'publish' );
		if ( current_user_can( 'edit_events' ) ) {
			$statuses = array( 'publish', 'future', 'draft', 'pending', 'private' );
		}

		$events  = get_posts(
			array(
				'post_type'      => 'event',
				'post_status'    => $statuses,
				's'              => $search,
				'posts_per_page' => 30,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$results = array();

		foreach ( $events as $event ) {
			if ( false === stripos( $event->post_title, $search ) ) {
				continue;
			}
			if ( ! current_user_can( 'read_post', (int) $event->ID ) ) {
				continue;
			}

			$results[] = array(
				'id'     => (int) $event->ID,
				'title'  => html_entity_decode( get_the_title( $event ), ENT_QUOTES, get_bloginfo( 'charset' ) ),
				'status' => $event->post_status,
			);

			if ( count( $results ) >= 10 ) {
				break;
			}
		}

		return rest_ensure_response( $results );
	}

	/**
	 * Enqueue editor scripts
	 */
	public static function enqueue_editor_scripts() {
		// Enqueue main blocks script
		wp_enqueue_script(
			'wp-events-blocks',
			WPEVENTS_PLUGIN_URL . 'assets/blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-block-editor', 'wp-components', 'wp-api-fetch', 'wp-i18n' ),
			WPEVENTS_VERSION,
			true
		);

		wp_set_script_translations(
			'wp-events-blocks',
			'wp-events',
			WPEVENTS_PLUGIN_DIR . 'languages'
		);

		// Enqueue blocks CSS
		wp_enqueue_style(
			'wp-events-blocks-style',
			WPEVENTS_PLUGIN_URL . 'assets/wp-events.css',
			array(),
			WPEVENTS_VERSION
		);

		// Localize script for translations
		wp_localize_script(
			'wp-events-blocks',
			'wpEventsBlocks',
			array(
				'category' => 'wp-events',
			)
		);
	}

	/**
	 * Enqueue frontend assets
	 */
	public static function enqueue_frontend_assets() {
		// Enqueue frontend CSS - only loads when blocks are present on the page
		wp_enqueue_style(
			'wp-events-frontend',
			WPEVENTS_PLUGIN_URL . 'assets/wp-events-frontend.css',
			array(),
			WPEVENTS_VERSION
		);

		Admin\Settings::print_color_tokens();

		// Enqueue Swiper for carousel block
		if ( has_block( 'wp-events/events-carousel' ) ) {
			wp_enqueue_style( 'swiper', 'https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css', array(), '11.0.0' );
			wp_enqueue_script( 'swiper', 'https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js', array(), '11.0.0', true );

			wp_enqueue_script(
				'wp-events-frontend-js',
				WPEVENTS_PLUGIN_URL . 'assets/wp-events-frontend.js',
				array( 'swiper' ),
				WPEVENTS_VERSION,
				true
			);
		}
	}

	/**
	 * Render venue block
	 */
	public static function render_venue_block( $attributes ) {
		$post_id = get_the_ID();
		if ( ! $post_id || get_post_type( $post_id ) !== 'event' ) {
			return '<p>' . esc_html__( 'Venue block can only be used in event posts.', 'wp-events' ) . '</p>';
		}

		$venue_id = get_post_meta( $post_id, 'event_venue', true );
		if ( ! $venue_id ) {
			return '<p>' . esc_html__( 'No venue assigned to this event.', 'wp-events' ) . '</p>';
		}

		$venue = get_post( $venue_id );
		if ( ! $venue ) {
			return '<p>' . esc_html__( 'Venue not found.', 'wp-events' ) . '</p>';
		}

		$wrapper_attributes = get_block_wrapper_attributes(
			array(
				'class' => 'wp-events-venue',
			)
		);

		$output = '<div ' . $wrapper_attributes . '>';

		$venue_title = esc_html( $venue->post_title );
		if ( ! empty( $attributes['linkToVenue'] ) ) {
			$venue_title = '<a href="' . esc_url( get_permalink( $venue_id ) ) . '">' . $venue_title . '</a>';
		}
		$output .= '<h3>' . $venue_title . '</h3>';

		if ( ! empty( $attributes['showAddress'] ) ) {
			$address     = get_post_meta( $venue_id, 'venue_address', true );
			$city        = get_post_meta( $venue_id, 'venue_city', true );
			$postal_code = get_post_meta( $venue_id, 'venue_postal_code', true );
			$country     = get_post_meta( $venue_id, 'venue_country', true );

			$full_address = array_filter( array( $address, trim( $postal_code . ' ' . $city ), $country ) );

			if ( ! empty( $full_address ) ) {
				$output .= '<div class="venue-address">';
				foreach ( $full_address as $line ) {
					$output .= '<div>' . esc_html( trim( $line ) ) . '</div>';
				}
				$output .= '</div>';
			}
		}

		if ( ! empty( $attributes['showContact'] ) ) {
			$phone = get_post_meta( $venue_id, 'venue_phone', true );
			$email = get_post_meta( $venue_id, 'venue_email', true );

			if ( $phone ) {
				$output .= '<p class="venue-phone">' . esc_html__( 'Phone:', 'wp-events' ) . ' ' . esc_html( $phone ) . '</p>';
			}
			if ( $email ) {
				$output .= '<p class="venue-email">' . esc_html__( 'Email:', 'wp-events' ) . ' <a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a></p>';
			}
		}

		// Show directions link if enabled
		if ( ! empty( $attributes['showDirections'] ) ) {
			$show_directions = get_post_meta( $venue_id, 'venue_show_directions', true );
			if ( $show_directions ) {
				$directions_url = \WPEvents\Venue::get_directions_url( $venue_id );
				if ( $directions_url ) {
					$output .= '<p class="venue-directions">';
					$output .= '<a href="' . esc_url( $directions_url ) . '" target="_blank" rel="noopener">';
					$output .= '<span class="icon-location"></span> ';
					$output .= esc_html__( 'Get directions', 'wp-events' );
					$output .= '</a>';
					$output .= '</p>';
				}
			}
		}

		$output .= '</div>';
		return $output;
	}

	/**
	 * Render organizer block
	 */
	public static function render_organizer_block( $attributes ) {
		$post_id = get_the_ID();
		if ( ! $post_id || get_post_type( $post_id ) !== 'event' ) {
			return '<p>' . esc_html__( 'Organizer block can only be used in event posts.', 'wp-events' ) . '</p>';
		}

		$organizer_ids = get_post_meta( $post_id, 'event_organizer', true );
		if ( ! is_array( $organizer_ids ) || empty( $organizer_ids ) ) {
			return '<p>' . esc_html__( 'No organizer assigned to this event.', 'wp-events' ) . '</p>';
		}

		// Build CSS classes including text alignment
		$classes = array( 'wp-events-organizer-heading' );
		if ( ! empty( $attributes['textAlign'] ) ) {
			$classes[] = 'has-text-align-' . sanitize_html_class( $attributes['textAlign'] );
		}

		$wrapper_attributes = get_block_wrapper_attributes(
			array(
				'class' => implode( ' ', $classes ),
			)
		);

		// Get first organizer only for heading
		$organizer = get_post( $organizer_ids[0] );
		if ( ! $organizer ) {
			return '<p>' . esc_html__( 'Organizer not found.', 'wp-events' ) . '</p>';
		}

		$organizer_title = esc_html( $organizer->post_title );

		return '<h2 ' . $wrapper_attributes . '>' . $organizer_title . '</h2>';
	}

	/**
	 * Render schedule block.
	 */
	public static function render_event_schedule_block( $attributes ) {
		$post_id = get_the_ID();
		if ( ! $post_id || get_post_type( $post_id ) !== 'event' ) {
			return '<p>' . esc_html__( 'Schedule block can only be used in event posts.', 'wp-events' ) . '</p>';
		}

		$start_date = get_post_meta( $post_id, 'event_start', true );
		if ( ! $start_date ) {
			return '<p>' . esc_html__( 'No start date set for this event.', 'wp-events' ) . '</p>';
		}

		$start_ts = strtotime( $start_date );
		if ( ! $start_ts ) {
			return '<p>' . esc_html__( 'Invalid start date format.', 'wp-events' ) . '</p>';
		}

		$end_date = get_post_meta( $post_id, 'event_end', true );
		$end_ts   = $end_date ? strtotime( $end_date ) : false;

		$date_format     = ! empty( $attributes['dateFormat'] ) ? $attributes['dateFormat'] : 'j. F Y';
		$time_format     = ! empty( $attributes['timeFormat'] ) ? $attributes['timeFormat'] : 'H:i';
		$time_separator  = ! empty( $attributes['timeSeparator'] ) ? $attributes['timeSeparator'] : '–';
		$display_mode    = ! empty( $attributes['displayMode'] ) ? $attributes['displayMode'] : 'combined';
		$same_day_dates  = $end_ts && wp_date( 'Y-m-d', $start_ts ) === wp_date( 'Y-m-d', $end_ts );
		$show_end_as_set = $end_ts && 'start-only' !== $display_mode;

		if ( ! $end_ts ) {
			$display_mode = 'start-only';
		}

		$wrapper_attributes = get_block_wrapper_attributes(
			array(
				'class' => 'wp-events-schedule',
			)
		);

		$output = '<div ' . $wrapper_attributes . '>';
		if ( ! empty( $attributes['showLabel'] ) && ! empty( $attributes['customLabel'] ) ) {
			$output .= self::render_schedule_label( $attributes );
		}

		if ( 'end-only' === $display_mode && $show_end_as_set ) {
			$output .= '<time datetime="' . esc_attr( $end_date ) . '">' . esc_html( wp_date( $date_format . ', ' . $time_format, $end_ts ) ) . '</time>';
			$output .= '</div>';
			return $output;
		}

		if ( 'start-only' === $display_mode ) {
			$output .= '<time datetime="' . esc_attr( $start_date ) . '">' . esc_html( wp_date( $date_format . ', ' . $time_format, $start_ts ) ) . '</time>';
			$output .= '</div>';
			return $output;
		}

		if ( $show_end_as_set && ! $same_day_dates ) {
			$output .= '<time datetime="' . esc_attr( $start_date ) . '">' . esc_html( wp_date( $date_format . ', ' . $time_format, $start_ts ) ) . '</time>';
			$output .= ' ' . esc_html( $time_separator ) . ' ';
			$output .= '<time datetime="' . esc_attr( $end_date ) . '">' . esc_html( wp_date( $date_format . ', ' . $time_format, $end_ts ) ) . '</time>';
			$output .= '</div>';
			return $output;
		}

		$output .= '<time datetime="' . esc_attr( $start_date ) . '">' . esc_html( wp_date( $date_format, $start_ts ) ) . '</time>';
		$output .= ' · ';
		$output .= '<time datetime="' . esc_attr( $start_date ) . '">' . esc_html( wp_date( $time_format, $start_ts ) ) . '</time>';
		if ( $show_end_as_set ) {
			$output .= ' ' . esc_html( $time_separator ) . ' ';
			$output .= '<time datetime="' . esc_attr( $end_date ) . '">' . esc_html( wp_date( $time_format, $end_ts ) ) . '</time>';
		}
		$output .= '</div>';

		return $output;
	}

	/**
	 * Render optional label for schedule block.
	 */
	private static function render_schedule_label( $attributes ) {
		$label_styles = array();
		if ( ! empty( $attributes['labelBold'] ) ) {
			$label_styles[] = 'font-weight: bold';
		}
		if ( ! empty( $attributes['labelItalic'] ) ) {
			$label_styles[] = 'font-style: italic';
		}

		$label_style_attr = ! empty( $label_styles ) ? ' style="' . esc_attr( implode( '; ', $label_styles ) ) . '"' : '';
		return '<span class="label"' . $label_style_attr . '>' . esc_html( $attributes['customLabel'] ) . ' </span>';
	}

	public static function render_events_list_block( $attributes ) {
		$limit = isset( $attributes['numberOfEvents'] ) ? intval( $attributes['numberOfEvents'] ) : 5;

		$args = QueryFilters::constrain_event_listing_args(
			array(
				'post_type'      => 'event',
				'posts_per_page' => $limit,
				'post_status'    => 'publish',
				'meta_query'     => array(
					QueryFilters::upcoming_start_clause(),
				),
				'meta_key'       => 'event_start',
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
			)
		);

		$events = get_posts( $args );

		$wrapper_attributes = get_block_wrapper_attributes(
			array(
				'class' => 'wp-events-list',
			)
		);

		if ( empty( $events ) ) {
			return '<div ' . $wrapper_attributes . '>' . esc_html__( 'No upcoming events found.', 'wp-events' ) . '</div>';
		}

		$output = '<div ' . $wrapper_attributes . '>';
		foreach ( $events as $event ) {
			$start_date = get_post_meta( $event->ID, 'event_start', true );
			$venue_id   = get_post_meta( $event->ID, 'event_venue', true );
			$venue      = $venue_id ? get_the_title( $venue_id ) : '';

			$output .= '<div class="event-item">';
			$output .= '<h3><a href="' . esc_url( get_permalink( $event->ID ) ) . '">' . esc_html( get_the_title( $event->ID ) ) . '</a></h3>';
			if ( $start_date ) {
				$output .= '<div class="event-date">' . esc_html( wp_date( get_option( 'date_format' ), strtotime( $start_date ) ) ) . '</div>';
			}
			if ( $venue ) {
				$output .= '<div class="event-venue">' . esc_html( $venue ) . '</div>';
			}
			$output .= '</div>';
		}
		$output .= '</div>';

		return $output;
	}

	public static function render_events_carousel_block( $attributes ) {
		$limit = isset( $attributes['numberOfEvents'] ) ? intval( $attributes['numberOfEvents'] ) : 3;

		$args = QueryFilters::constrain_event_listing_args(
			array(
				'post_type'      => 'event',
				'posts_per_page' => $limit,
				'post_status'    => 'publish',
				'meta_query'     => array(
					QueryFilters::upcoming_start_clause(),
				),
				'meta_key'       => 'event_start',
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
			)
		);

		$events = get_posts( $args );

		$wrapper_attributes = get_block_wrapper_attributes(
			array(
				'class' => 'wp-events-carousel swiper',
			)
		);

		if ( empty( $events ) ) {
			return '<div ' . $wrapper_attributes . '>' . esc_html__( 'No upcoming events found.', 'wp-events' ) . '</div>';
		}

		$output  = '<div ' . $wrapper_attributes . '>';
		$output .= '<div class="swiper-wrapper">';
		foreach ( $events as $event ) {
			$start_date     = get_post_meta( $event->ID, 'event_start', true );
			$venue_id       = get_post_meta( $event->ID, 'event_venue', true );
			$venue          = $venue_id ? get_the_title( $venue_id ) : '';
			$featured_image = get_the_post_thumbnail( $event->ID, 'medium' );

			$output .= '<div class="swiper-slide">';
			$output .= '<div class="event-card">';
			if ( $featured_image ) {
				$output .= '<div class="event-image">' . $featured_image . '</div>';
			}
			$output .= '<div class="event-content">';
			$output .= '<h3><a href="' . esc_url( get_permalink( $event->ID ) ) . '">' . esc_html( get_the_title( $event->ID ) ) . '</a></h3>';
			if ( $start_date ) {
				$output .= '<div class="event-date">' . esc_html( wp_date( get_option( 'date_format' ), strtotime( $start_date ) ) ) . '</div>';
			}
			if ( $venue ) {
				$output .= '<div class="event-venue">' . esc_html( $venue ) . '</div>';
			}
			$output .= '</div>';
			$output .= '</div>';
			$output .= '</div>';
		}
		$output .= '</div>'; // .swiper-wrapper

		if ( ! empty( $attributes['showDots'] ) ) {
			$output .= '<div class="swiper-pagination"></div>';
		}
		if ( ! empty( $attributes['showArrows'] ) ) {
			$output .= '<div class="swiper-button-next"></div>';
			$output .= '<div class="swiper-button-prev"></div>';
		}

		$output .= '</div>'; // .swiper

		return $output;
	}

	// Event Price Block
	public static function render_event_price_block( $attributes, $content, $block ) {
		$post_id = get_the_ID();
		if ( ! $post_id || get_post_type( $post_id ) !== 'event' ) {
			return '<p>' . esc_html__( 'Price block can only be used in event posts.', 'wp-events' ) . '</p>';
		}

		$price    = get_post_meta( $post_id, 'event_price', true );
		$currency = get_post_meta( $post_id, 'event_currency', true );

		if ( empty( $price ) || ! is_numeric( $price ) || (float) $price <= 0 ) {
			return '';
		}

		// Get attributes
		$text_align    = isset( $attributes['textAlign'] ) ? $attributes['textAlign'] : '';
		$show_label    = isset( $attributes['showLabel'] ) ? $attributes['showLabel'] : true;
		$custom_label  = isset( $attributes['customLabel'] ) ? $attributes['customLabel'] : __( 'Price', 'wp-events' );
		$label_bold    = isset( $attributes['labelBold'] ) ? $attributes['labelBold'] : false;
		$label_italic  = isset( $attributes['labelItalic'] ) ? $attributes['labelItalic'] : false;
		$show_currency = isset( $attributes['showCurrency'] ) ? $attributes['showCurrency'] : true;
		$price_format  = isset( $attributes['priceFormat'] ) ? $attributes['priceFormat'] : 'after';

		// Build wrapper classes
		$classes = array( 'wp-events-price' );
		if ( ! empty( $text_align ) ) {
			$classes[] = 'has-text-align-' . $text_align;
		}

		$wrapper_attributes = get_block_wrapper_attributes(
			array(
				'class' => implode( ' ', $classes ),
			)
		);

		// Format currency
		$currency_code = ! empty( $currency ) ? strtoupper( $currency ) : 'DKK';

		// Common currency symbols
		$currency_symbols = array(
			'DKK' => 'kr',
			'EUR' => '€',
			'USD' => '$',
			'GBP' => '£',
			'NOK' => 'kr',
			'SEK' => 'kr',
		);

		$currency_symbol = isset( $currency_symbols[ $currency_code ] ) ? $currency_symbols[ $currency_code ] : $currency_code;

		// Format price with currency
		$formatted_price = number_format_i18n( floatval( $price ), 0 );

		if ( $show_currency ) {
			if ( 'before' === $price_format ) {
				$price_display = $currency_symbol . ' ' . $formatted_price;
			} else {
				$price_display = $formatted_price . ' ' . $currency_symbol;
			}
		} else {
			$price_display = $formatted_price;
		}

		// Build label HTML
		$label_html = '';
		if ( $show_label && ! empty( $custom_label ) ) {
			$label_classes = array();
			if ( $label_bold ) {
				$label_classes[] = 'label-bold';
			}
			if ( $label_italic ) {
				$label_classes[] = 'label-italic';
			}

			$label_class_attr = ! empty( $label_classes ) ? ' class="' . implode( ' ', $label_classes ) . '"' : '';
			$label_html       = '<span' . $label_class_attr . '>' . esc_html( $custom_label ) . ':</span> ';
		}

		// Build output with schema markup
		$output  = '<div ' . $wrapper_attributes . '>';
		$output .= '<div class="price-container" itemscope itemtype="https://schema.org/Offer">';
		$output .= $label_html;
		$output .= '<span class="price-amount" itemprop="price" content="' . esc_attr( $price ) . '">';
		$output .= $price_display;
		$output .= '</span>';
		if ( $show_currency ) {
			$output .= '<meta itemprop="priceCurrency" content="' . esc_attr( $currency_code ) . '">';
		}
		$output .= '</div>';
		$output .= '</div>';

		return $output;
	}

	/**
	 * Render one selected event as a compact card.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_single_event_block( $attributes ) {
		$event_id = isset( $attributes['eventId'] ) ? absint( $attributes['eventId'] ) : 0;
		$wrapper  = get_block_wrapper_attributes(
			array(
				'class' => 'wp-events-single-event',
			)
		);

		if ( ! $event_id ) {
			return '<div ' . $wrapper . '><p>' . esc_html__( 'Search for an event by title.', 'wp-events' ) . '</p></div>';
		}

		$event = get_post( $event_id );
		if ( ! $event || 'event' !== $event->post_type || ! current_user_can( 'read_post', $event_id ) ) {
			return '<div ' . $wrapper . '><p>' . esc_html__( 'Event not found.', 'wp-events' ) . '</p></div>';
		}

		if ( 'publish' !== $event->post_status && ! current_user_can( 'edit_post', $event_id ) ) {
			return '<div ' . $wrapper . '><p>' . esc_html__( 'Event not found.', 'wp-events' ) . '</p></div>';
		}

		$start_date = get_post_meta( $event_id, 'event_start', true );
		$end_date   = get_post_meta( $event_id, 'event_end', true );
		$venue_id   = (int) get_post_meta( $event_id, 'event_venue', true );
		$venue_name = $venue_id ? get_the_title( $venue_id ) : '';
		$when       = self::format_event_when( $start_date, $end_date );
		$date_parts = self::event_date_parts( $start_date );
		$image      = get_the_post_thumbnail(
			$event_id,
			'medium',
			array(
				'alt' => get_the_title( $event_id ),
			)
		);

		$output  = '<div ' . $wrapper . '>';
		$output .= '<article class="event-card event-card-compact">';
		$output .= '<a href="' . esc_url( get_permalink( $event_id ) ) . '" class="event-card-link">';

		if ( $date_parts ) {
			$output .= '<div class="event-date-badge">';
			$output .= '<span class="day">' . esc_html( $date_parts['day'] ) . '</span>';
			$output .= '<span class="month">' . esc_html( $date_parts['month'] ) . '</span>';
			$output .= '</div>';
		}

		if ( $image ) {
			$output .= '<div class="event-image">' . wp_kses_post( $image ) . '</div>';
		}

		$output .= '<div class="event-content">';
		$output .= '<h3 class="event-title">' . esc_html( get_the_title( $event_id ) ) . '</h3>';
		$output .= '<div class="event-meta">';

		if ( $when ) {
			$output .= '<span class="event-time"><span class="icon-calendar"></span>' . esc_html( $when ) . '</span>';
		}

		if ( $venue_name ) {
			$output .= '<span class="event-venue"><span class="icon-location"></span>' . esc_html( $venue_name ) . '</span>';
		}

		$output .= '</div></div>';
		$output .= '<span class="event-arrow icon-right-dir"></span>';
		$output .= '</a></article></div>';

		return $output;
	}

	/**
	 * Date badge parts for a start datetime.
	 *
	 * @param string $start_date Event start.
	 * @return array{day:string,month:string}|array{}
	 */
	private static function event_date_parts( $start_date ) {
		$start_ts = $start_date ? strtotime( $start_date ) : false;
		if ( ! $start_ts ) {
			return array();
		}

		return array(
			'day'   => wp_date( 'j', $start_ts ),
			'month' => wp_date( 'M', $start_ts ),
		);
	}

	/**
	 * Format event start and end for the compact card.
	 *
	 * @param string $start_date Event start.
	 * @param string $end_date   Event end.
	 * @return string
	 */
	private static function format_event_when( $start_date, $end_date ) {
		$start_ts = $start_date ? strtotime( $start_date ) : false;
		if ( ! $start_ts ) {
			return '';
		}

		$end_ts = $end_date ? strtotime( $end_date ) : false;
		if ( ! $end_ts ) {
			return wp_date( 'j. M Y, H:i', $start_ts );
		}

		if ( wp_date( 'Y-m-d', $start_ts ) === wp_date( 'Y-m-d', $end_ts ) ) {
			return wp_date( 'j. M Y, H:i', $start_ts ) . ' – ' . wp_date( 'H:i', $end_ts );
		}

		return wp_date( 'j. M Y, H:i', $start_ts ) . ' – ' . wp_date( 'j. M Y, H:i', $end_ts );
	}

}
