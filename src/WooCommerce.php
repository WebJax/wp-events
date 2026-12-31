<?php
/**
 * WooCommerce integration for event tickets.
 *
 * @package WPEvents
 */

namespace WPEvents;

/**
 * Ticket sales through WooCommerce.
 */
class WooCommerce {

	/**
	 * Meta key used when event capacity forces a product out of stock.
	 *
	 * @var string
	 */
	const CAPACITY_BLOCK_META = '_wpevents_capacity_blocked';

	/**
	 * Event meta map of ticket product ID => member price.
	 *
	 * @var string
	 */
	const MEMBER_PRICES_META = 'ticket_member_prices';

	/**
	 * Hidden order-item meta holding the ticket short description.
	 *
	 * Snapshotted at purchase so later edits to the product do not rewrite
	 * older orders. A leading underscore keeps WooCommerce from printing it
	 * as a visible meta row.
	 *
	 * @var string
	 */
	const SHORT_DESCRIPTION_META = '_wpevents_short_description';

	/**
	 * Whether this request should print the member-price login dialog.
	 *
	 * @var bool
	 */
	protected static $login_dialog_needed = false;

	/**
	 * True while a plain-text order email is rendering its line items.
	 *
	 * @var bool
	 */
	protected static $rendering_plain_email = false;

	/**
	 * True while any order email is rendering its line items.
	 *
	 * @var bool
	 */
	protected static $rendering_email = false;

	/**
	 * Event-ticket email rows whose product image has already been placed.
	 *
	 * Values are "open" when this plugin opened the side-by-side table, or
	 * "external" when another plugin already prints the image in its own cell.
	 *
	 * @var array<string, string>
	 */
	protected static $event_ticket_email_layout = array();

	/**
	 * Initialize WooCommerce integration
	 */
	public static function init() {
		// Only load if WooCommerce is active.
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		// Add meta box for ticket settings.
		add_action( 'add_meta_boxes_event', array( __CLASS__, 'add_ticket_meta_box' ) );
		add_action( 'save_post_event', array( __CLASS__, 'save_ticket_meta' ) );

		// Display ticket purchase button on event pages.
		add_filter( 'the_content', array( __CLASS__, 'add_ticket_button' ) );

		// Add event info to cart items.
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'add_event_to_cart_item' ), 10, 3 );
		add_filter( 'woocommerce_get_cart_item_from_session', array( __CLASS__, 'get_cart_item_from_session' ), 10, 2 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'display_event_in_cart' ), 10, 2 );
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate_event_capacity_on_add_to_cart' ), 10, 3 );
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'validate_cart_event_capacity' ) );
		add_action( 'woocommerce_after_cart_item_quantity_update', array( __CLASS__, 'validate_cart_item_quantity' ), 10, 4 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'apply_member_prices_to_cart' ), 20 );

		// Add event info to order.
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'add_event_to_order_item' ), 10, 4 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'add_short_description_to_order_item' ), 10, 4 );
		add_action( 'woocommerce_new_order_item', array( __CLASS__, 'snapshot_short_description_on_new_item' ), 10, 3 );

		// Display event info in order details.
		add_filter( 'woocommerce_order_item_meta_end', array( __CLASS__, 'display_event_in_order' ), 10, 4 );
		add_filter( 'woocommerce_order_item_get_formatted_meta_data', array( __CLASS__, 'hide_plain_event_title' ), 10, 2 );
		add_filter( 'woocommerce_order_item_name', array( __CLASS__, 'append_short_description_to_order_item_name' ), 10, 3 );
		add_filter( 'woocommerce_order_item_thumbnail', array( __CLASS__, 'place_event_ticket_email_thumbnail' ), 99, 2 );
		add_action( 'woocommerce_order_item_meta_start', array( __CLASS__, 'display_short_description_plain' ), 10, 4 );
		add_action( 'woocommerce_order_item_meta_end', array( __CLASS__, 'close_event_ticket_email_layout' ), 20, 4 );
		add_filter( 'woocommerce_email_styles', array( __CLASS__, 'event_ticket_email_styles' ) );
		add_action( 'woocommerce_email_order_details', array( __CLASS__, 'note_email_format' ), 1, 4 );
		add_action( 'woocommerce_email_order_details', array( __CLASS__, 'clear_email_format' ), 999, 4 );

		// Add event ticket product type (behaves as a simple product).
		add_filter( 'product_type_selector', array( __CLASS__, 'add_event_ticket_product_type' ) );
		add_filter( 'woocommerce_product_class', array( __CLASS__, 'get_event_ticket_product_class' ), 10, 2 );
		add_filter( 'product_type_options', array( __CLASS__, 'event_ticket_product_type_options' ) );
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'event_ticket_product_tabs' ) );
		add_action( 'woocommerce_event_ticket_add_to_cart', 'woocommerce_simple_add_to_cart', 30 );
		add_action( 'admin_footer', array( __CLASS__, 'enable_event_ticket_product_js' ) );

		// Keep sold_out status in sync; do not mutate WooCommerce product stock
		// (the same product can be sold for multiple events).
		add_action( 'save_post_event', array( __CLASS__, 'sync_ticket_stock' ), 20 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'sync_capacity_on_order_status_change' ), 10, 4 );
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'sync_capacity_on_order_refunded' ) );

		add_action( 'wp_ajax_nopriv_wpevents_member_login', array( __CLASS__, 'ajax_member_login' ) );
		add_action( 'wp_ajax_wpevents_member_login', array( __CLASS__, 'ajax_member_login' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render_member_login_dialog' ), 5 );
	}

	/**
	 * Get linked ticket product IDs for an event.
	 *
	 * Falls back to legacy single `ticket_product_id` when the new meta is empty.
	 *
	 * @param int $event_id Event post ID.
	 * @return int[]
	 */
	public static function get_ticket_product_ids( $event_id ) {
		$event_id    = absint( $event_id );
		$product_ids = get_post_meta( $event_id, 'ticket_product_ids', true );

		if ( ! is_array( $product_ids ) ) {
			$product_ids = array();
		}

		$product_ids = array_values(
			array_unique(
				array_filter( array_map( 'absint', $product_ids ) )
			)
		);

		if ( empty( $product_ids ) ) {
			$legacy_id = absint( get_post_meta( $event_id, 'ticket_product_id', true ) );
			if ( $legacy_id > 0 ) {
				$product_ids = array( $legacy_id );
			}
		}

		return $product_ids;
	}

	/**
	 * Member prices keyed by ticket product ID.
	 *
	 * Empty strings are omitted. Zero is a valid free member ticket.
	 *
	 * @param int $event_id Event post ID.
	 * @return array<int,float>
	 */
	public static function get_ticket_member_prices( $event_id ) {
		$event_id = absint( $event_id );
		$raw      = get_post_meta( $event_id, self::MEMBER_PRICES_META, true );
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$prices = array();
		foreach ( $raw as $product_id => $amount ) {
			$product_id = absint( $product_id );
			if ( $product_id <= 0 || ! is_numeric( $amount ) ) {
				continue;
			}
			$prices[ $product_id ] = (float) $amount;
		}

		return $prices;
	}

	/**
	 * Catalog amount a guest pays for a product, ignoring runtime set_price().
	 *
	 * @param \WC_Product $product Product instance.
	 * @return float
	 */
	public static function get_catalog_price_amount( $product ) {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_regular_price' ) ) {
			return 0.0;
		}

		$sale = method_exists( $product, 'get_sale_price' ) ? $product->get_sale_price( 'edit' ) : '';
		if ( $sale !== '' && is_numeric( $sale ) ) {
			return (float) $sale;
		}

		$regular = $product->get_regular_price( 'edit' );
		if ( $regular !== '' && is_numeric( $regular ) ) {
			return (float) $regular;
		}

		$price = method_exists( $product, 'get_price' ) ? $product->get_price( 'edit' ) : '';
		return is_numeric( $price ) ? (float) $price : 0.0;
	}

	/**
	 * Configured member price when it is strictly lower than the catalog price.
	 *
	 * @param int   $event_id      Event post ID.
	 * @param int   $product_id    Ticket product ID.
	 * @param float $catalog_price Guest catalog price.
	 * @return float|null
	 */
	public static function get_applicable_member_price( $event_id, $product_id, $catalog_price ) {
		$prices     = self::get_ticket_member_prices( $event_id );
		$product_id = absint( $product_id );
		if ( $product_id <= 0 || ! array_key_exists( $product_id, $prices ) ) {
			return null;
		}

		$member_price = $prices[ $product_id ];
		if ( $member_price >= (float) $catalog_price ) {
			return null;
		}

		return $member_price;
	}

	/**
	 * Whether the current customer should receive the event member price.
	 *
	 * Defaults to false. Membership plugins hook
	 * `wpevents_user_qualifies_for_member_price`.
	 *
	 * @param int $user_id    WordPress user ID.
	 * @param int $event_id   Event post ID.
	 * @param int $product_id Ticket product ID.
	 * @return bool
	 */
	public static function user_qualifies_for_member_price( $user_id, $event_id, $product_id ) {
		$qualified = apply_filters(
			'wpevents_user_qualifies_for_member_price',
			false,
			(int) $user_id,
			(int) $event_id,
			(int) $product_id
		);

		return (bool) $qualified;
	}

	/**
	 * Whether an event is linked to a given WooCommerce product.
	 *
	 * @param int $event_id   Event post ID.
	 * @param int $product_id Product post ID.
	 * @return bool
	 */
	public static function event_has_ticket_product( $event_id, $product_id ) {
		$product_id = absint( $product_id );
		if ( $product_id <= 0 ) {
			return false;
		}

		return in_array( $product_id, self::get_ticket_product_ids( $event_id ), true );
	}

	/**
	 * Resolve the event ID for a product from the request or an unambiguous link.
	 *
	 * @param int $product_id Product ID.
	 * @return int Event ID or 0.
	 */
	protected static function resolve_event_id_for_product( $product_id ) {
		$product_id = absint( $product_id );
		$event_id   = 0;

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Add-to-cart request; WC handles checkout nonce separately.
		if ( isset( $_REQUEST['wpevents_event_id'] ) ) {
			$requested_event_id = absint( $_REQUEST['wpevents_event_id'] );
			if ( $requested_event_id > 0 && self::event_has_ticket_product( $requested_event_id, $product_id ) ) {
				$event_id = $requested_event_id;
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! $event_id ) {
			$event_ids = self::find_event_ids_for_product( $product_id );
			if ( count( $event_ids ) === 1 ) {
				$event_id = (int) $event_ids[0];
			}
		}

		return $event_id;
	}

	/**
	 * Find event IDs linked to a product (multi-product meta + legacy scalar).
	 *
	 * @param int $product_id Product post ID.
	 * @return int[]
	 */
	protected static function find_event_ids_for_product( $product_id ) {
		global $wpdb;

		$product_id = absint( $product_id );
		if ( $product_id <= 0 ) {
			return array();
		}

		$event_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT post_id FROM {$wpdb->postmeta}
				WHERE (
					(meta_key = 'ticket_product_id' AND meta_value = %s)
					OR (
						meta_key = 'ticket_product_ids'
						AND (meta_value LIKE %s OR meta_value LIKE %s)
					)
				)",
				(string) $product_id,
				'%i:' . $product_id . ';%',
				'%s:"' . $product_id . '";%'
			)
		);

		if ( ! is_array( $event_ids ) ) {
			return array();
		}

		$event_ids = array_values( array_unique( array_map( 'absint', $event_ids ) ) );

		// Confirm membership via helper (handles malformed serialized data).
		return array_values(
			array_filter(
				$event_ids,
				static function ( $event_id ) use ( $product_id ) {
					return self::event_has_ticket_product( $event_id, $product_id );
				}
			)
		);
	}

	/**
	 * Remaining shared event capacity, or null when unlimited / unset.
	 *
	 * @param int $event_id Event post ID.
	 * @return int|null Null when unlimited or capacity not set.
	 */
	protected static function get_event_capacity_remaining( $event_id ) {
		$capacity_raw = get_post_meta( $event_id, 'ticket_capacity', true );

		if ( '' === $capacity_raw || false === $capacity_raw ) {
			return null;
		}

		$capacity = (int) $capacity_raw;
		if ( $capacity <= 0 ) {
			return null;
		}

		return max( 0, $capacity - self::get_tickets_sold( $event_id ) );
	}

	/**
	 * Public remaining shared capacity, or null when unlimited / unset.
	 *
	 * @param int $event_id Event post ID.
	 * @return int|null
	 */
	public static function get_remaining_capacity( $event_id ) {
		return self::get_event_capacity_remaining( $event_id );
	}

	/**
	 * Add ticket settings meta box
	 */
	public static function add_ticket_meta_box( $post ) {
		if ( \WPEvents\Admin\EditorPanel::uses_block_editor( $post ) ) {
			return;
		}
		add_meta_box(
			'wpevents_ticket_settings',
			__( 'Ticket Settings (WooCommerce)', 'wp-events' ),
			array( __CLASS__, 'render_ticket_meta_box' ),
			'event',
			'side',
			'default'
		);
	}

	/**
	 * Render ticket settings meta box
	 */
	public static function render_ticket_meta_box( $post ) {
		wp_nonce_field( 'wpevents_ticket_meta', 'wpevents_ticket_nonce' );

		$enable_tickets     = get_post_meta( $post->ID, 'enable_tickets', true );
		$ticket_product_ids = self::get_ticket_product_ids( $post->ID );
		$ticket_capacity    = get_post_meta( $post->ID, 'ticket_capacity', true );
		$member_prices      = self::get_ticket_member_prices( $post->ID );

		?>
		<p>
			<label>
				<input type="checkbox" name="enable_tickets" value="1" <?php checked( $enable_tickets, '1' ); ?>>
				<?php esc_html_e( 'Enable ticket sales', 'wp-events' ); ?>
			</label>
		</p>

		<p>
			<label><?php esc_html_e( 'Ticket Products:', 'wp-events' ); ?></label>
			<select name="ticket_product_ids[]" multiple size="6" style="width: 100%;">
				<?php
				$products = get_posts(
					array(
						'post_type'      => 'product',
						'posts_per_page' => 50,
						'orderby'        => 'title',
						'order'          => 'ASC',
						'no_found_rows'  => true,
					)
				);

				if ( empty( $products ) ) {
					echo '<option value="" disabled>' . esc_html__( 'No products found', 'wp-events' ) . '</option>';
				}

				foreach ( $products as $product ) {
					printf(
						'<option value="%d" %s>%s</option>',
						(int) $product->ID,
						selected( in_array( (int) $product->ID, $ticket_product_ids, true ), true, false ),
						esc_html( $product->post_title )
					);
				}
				?>
			</select>
			<small><?php esc_html_e( 'Select one or more WooCommerce products as ticket types. Hold Ctrl/Cmd to select multiple.', 'wp-events' ); ?></small>
		</p>

		<?php if ( ! empty( $ticket_product_ids ) ) : ?>
			<h3><?php esc_html_e( 'Member prices', 'wp-events' ); ?></h3><br>
			<p>
				<small><?php esc_html_e( 'Optional price for visitors with an active membership, per ticket type. Leave empty to charge the catalog price. 0 is free for members. Save newly selected products before setting their member price.', 'wp-events' ); ?></small>
			</p>
			<?php foreach ( $ticket_product_ids as $product_id ) : ?>
				<?php
				$product_title = get_the_title( $product_id );
				$field_value   = array_key_exists( $product_id, $member_prices ) ? (string) $member_prices[ $product_id ] : '';
				?>
				<p>
					<label for="ticket_member_price_<?php echo esc_attr( (string) $product_id ); ?>">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: ticket product name */
								__( 'Member price (%s)', 'wp-events' ),
								$product_title ? $product_title : (string) $product_id
							)
						);
						?>
					</label>
					<input
						type="number"
						id="ticket_member_price_<?php echo esc_attr( (string) $product_id ); ?>"
						name="ticket_member_prices[<?php echo esc_attr( (string) $product_id ); ?>]"
						value="<?php echo esc_attr( $field_value ); ?>"
						min="0"
						step="0.01"
						style="width: 100%;"
					>
				</p>
			<?php endforeach; ?>
		<?php endif; ?>

		<p>
			<label><?php esc_html_e( 'Event Capacity:', 'wp-events' ); ?></label>
			<input type="number" name="ticket_capacity" value="<?php echo esc_attr( $ticket_capacity ); ?>" min="0" step="1" style="width: 100%;">
			<small><?php esc_html_e( 'Shared maximum attendees across all ticket types (0 = unlimited). Each product also keeps its own WooCommerce stock.', 'wp-events' ); ?></small>
		</p>

		<p>
			<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=product' ) ); ?>" class="button" target="_blank">
				<?php esc_html_e( 'Create New Product', 'wp-events' ); ?>
			</a>
		</p>
		<?php
	}

	/**
	 * Save ticket settings
	 */
	public static function save_ticket_meta( $post_id ) {
		if ( \WPEvents\Admin\EditorPanel::is_rest_request() ) {
			return;
		}
		if ( ! isset( $_POST['wpevents_ticket_nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpevents_ticket_nonce'] ) ), 'wpevents_ticket_meta' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$enable_tickets = isset( $_POST['enable_tickets'] ) ? '1' : '0';
		update_post_meta( $post_id, 'enable_tickets', $enable_tickets );

		$product_ids = array();
		if ( isset( $_POST['ticket_product_ids'] ) && is_array( $_POST['ticket_product_ids'] ) ) {
			$product_ids = array_map( 'absint', wp_unslash( $_POST['ticket_product_ids'] ) );
			$product_ids = array_values( array_unique( array_filter( $product_ids ) ) );
		}

		if ( ! empty( $product_ids ) ) {
			update_post_meta( $post_id, 'ticket_product_ids', $product_ids );
			// Keep legacy scalar in sync with the first product for older lookups.
			update_post_meta( $post_id, 'ticket_product_id', $product_ids[0] );
		} else {
			delete_post_meta( $post_id, 'ticket_product_ids' );
			delete_post_meta( $post_id, 'ticket_product_id' );
		}

		if ( isset( $_POST['ticket_capacity'] ) ) {
			$capacity = absint( $_POST['ticket_capacity'] );
			update_post_meta( $post_id, 'ticket_capacity', $capacity );
		}

		$member_prices = array();
		if ( isset( $_POST['ticket_member_prices'] ) && is_array( $_POST['ticket_member_prices'] ) ) {
			$posted_prices = map_deep( wp_unslash( $_POST['ticket_member_prices'] ), 'sanitize_text_field' );
			foreach ( $posted_prices as $product_id => $amount ) {
				$product_id = absint( $product_id );
				if ( $product_id <= 0 || ! in_array( $product_id, $product_ids, true ) ) {
					continue;
				}
				if ( ! is_scalar( $amount ) ) {
					continue;
				}
				$amount = trim( (string) $amount );
				if ( $amount === '' || ! is_numeric( $amount ) ) {
					continue;
				}
				$formatted = function_exists( 'wc_format_decimal' ) ? wc_format_decimal( $amount ) : $amount;
				if ( $formatted === '' || $formatted === false || ! is_numeric( $formatted ) ) {
					continue;
				}
				$member_prices[ $product_id ] = $formatted;
			}
		}

		if ( ! empty( $member_prices ) ) {
			update_post_meta( $post_id, self::MEMBER_PRICES_META, $member_prices );
		} else {
			delete_post_meta( $post_id, self::MEMBER_PRICES_META );
		}
	}

	/**
	 * Add ticket purchase buttons to event content
	 */
	public static function add_ticket_button( $content ) {
		if ( ! is_singular( 'event' ) ) {
			return $content;
		}

		$event_id       = get_the_ID();
		$enable_tickets = get_post_meta( $event_id, 'enable_tickets', true );
		$product_ids    = self::get_ticket_product_ids( $event_id );

		if ( '1' !== $enable_tickets || empty( $product_ids ) ) {
			return $content;
		}

		$capacity  = get_post_meta( $event_id, 'ticket_capacity', true );
		$sold      = self::get_tickets_sold( $event_id );
		$remaining = null;
		if ( '' !== $capacity && false !== $capacity && (int) $capacity > 0 ) {
			$remaining = max( 0, (int) $capacity - $sold );
		}

		self::enqueue_ticket_styles();

		$button_html = '<div class="wp-events-ticket-section">';

		if ( null !== $remaining ) {
			$button_html .= '<p class="wp-events-ticket-section__availability has-small-font-size">';
			$button_html .= sprintf(
				esc_html__( 'Available: %d / %d tickets', 'wp-events' ),
				$remaining,
				(int) $capacity
			);
			$button_html .= '</p>';

			if ( $remaining <= 0 ) {
				$button_html .= '<p class="wp-events-ticket-section__notice"><strong>' . esc_html__( 'Sorry, this event is sold out.', 'wp-events' ) . '</strong></p>';
				$button_html .= '</div>';
				return $content . $button_html;
			}
		}

		$has_purchasable = false;
		foreach ( $product_ids as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				continue;
			}

			if ( $product->is_purchasable() && $product->is_in_stock() ) {
				$has_purchasable = true;
			}

			$button_html .= self::render_ticket_price_html( $event_id, $product );
		}

		if ( ! $has_purchasable ) {
			$button_html .= '<p class="wp-events-ticket-section__notice"><strong>' . esc_html__( 'Sorry, no ticket types are currently available.', 'wp-events' ) . '</strong></p>';
		}

		$button_html .= '</div>';

		return $content . $button_html;
	}

	/**
	 * Price comparison card for one ticket type.
	 *
	 * Visitors who do not qualify see the member price beside the regular
	 * price. Qualifying members buy from the member column.
	 *
	 * @param int         $event_id Event post ID.
	 * @param \WC_Product $product  Ticket product.
	 * @return string
	 */
	protected static function render_ticket_price_html( $event_id, $product ) {
		self::enqueue_ticket_styles();

		$catalog_amount = self::get_catalog_price_amount( $product );
		$member_price   = self::get_applicable_member_price( $event_id, $product->get_id(), $catalog_amount );
		$qualified      = self::user_qualifies_for_member_price( get_current_user_id(), $event_id, $product->get_id() );
		$purchasable    = $product->is_purchasable() && $product->is_in_stock();
		$catalog_html   = self::format_ticket_amount( $product, $catalog_amount );
		$has_member     = null !== $member_price;

		$member_html = '';
		$saving_html = '';
		$discount    = 0;
		if ( $has_member ) {
			$member_amount = (float) $member_price;
			$member_html   = self::format_ticket_amount( $product, $member_amount );
			$saving_html   = self::format_ticket_amount( $product, max( 0, $catalog_amount - $member_amount ) );
			if ( $catalog_amount > 0 ) {
				$discount = (int) round( ( ( $catalog_amount - $member_amount ) / $catalog_amount ) * 100 );
			}
		}

		$buy_html = '';
		if ( $purchasable ) {
			$buy_html = self::render_buy_ticket_link( $event_id, $product );
		}

		$columns_class = 'wp-events-price-card__columns';
		if ( ! $has_member ) {
			$columns_class .= ' wp-events-price-card__columns--single';
		}

		$html  = '<article class="wp-events-price-card has-primary-bg-color-background-color has-background">';
		$html .= '<header class="wp-events-price-card__header">';
		$html .= '<h2 class="wp-events-price-card__title has-heading-font-font-family has-x-large-font-size has-primary-txt-color-color has-text-color">' . esc_html__( 'Get Tickets', 'wp-events' ) . '</h2>';
		$html .= '<span class="wp-events-price-card__name has-body-font-font-family has-normal-font-size">' . esc_html( $product->get_name() ) . '</span>';
		$html .= '</header>';
		$html .= '<div class="' . esc_attr( $columns_class ) . '">';

		if ( $has_member ) {
			$member_action = '';
			if ( $purchasable && $qualified ) {
				$member_action = $buy_html;
			} elseif ( ! $qualified ) {
				$member_action = self::render_member_price_actions();
			}

			$html .= self::render_price_column(
				array(
					'modifier' => 'member',
					'label'    => __( 'Member price', 'wp-events' ),
					'amount'   => $member_html,
					'note'     => sprintf(
						/* translators: %s: amount saved per ticket, already formatted as a price. */
						__( 'Save %s per ticket with a membership.', 'wp-events' ),
						$saving_html
					),
					'discount' => $discount,
					'action'   => $member_action,
				)
			);
		}

		$regular_action = '';
		if ( $purchasable && ( ! $has_member || ! $qualified ) ) {
			$regular_action = $buy_html;
		}

		$html .= self::render_price_column(
			array(
				'modifier' => 'regular',
				'label'    => $has_member ? __( 'Regular price', 'wp-events' ) : '',
				'amount'   => $catalog_html,
				'note'     => $has_member ? __( 'Single ticket without a membership.', 'wp-events' ) : '',
				'discount' => 0,
				'action'   => $regular_action,
			)
		);

		$html .= '</div>';

		if ( ! $purchasable ) {
			$html .= '<p class="wp-events-price-card__soldout"><em>' . esc_html__( 'This ticket type is sold out.', 'wp-events' ) . '</em></p>';
		}

		$html .= '</article>';

		return $html;
	}

	/**
	 * One column in the ticket price comparison.
	 *
	 * @param array{modifier:string,label:string,amount:string,note:string,discount:int,action:string} $column Column data.
	 * @return string
	 */
	protected static function render_price_column( $column ) {
		$is_member = 'member' === $column['modifier'];
		$classes   = 'wp-events-price-card__column wp-events-price-card__column--' . $column['modifier'];
		if ( ! $is_member ) {
			$classes .= ' has-contrast-bg-color-background-color has-background';
		}

		$label_class = 'wp-events-price-card__label has-body-font-font-family';
		if ( $is_member ) {
			$label_class .= ' has-primary-color-color has-text-color';
		}

		$html  = '<div class="' . esc_attr( $classes ) . '">';
		$html .= '<div class="wp-events-price-card__details">';
		if ( '' !== $column['label'] || $column['discount'] >= 1 ) {
			$html .= '<div class="wp-events-price-card__label-row">';
			if ( '' !== $column['label'] ) {
				$html .= '<span class="' . esc_attr( $label_class ) . '">' . esc_html( $column['label'] ) . '</span>';
			}
			if ( $column['discount'] >= 1 ) {
				$html .= '<span class="wp-events-price-card__badge has-primary-color-background-color has-background has-secondary-txt-color-color has-text-color">';
				$html .= esc_html( sprintf( '-%d%%', (int) $column['discount'] ) );
				$html .= '</span>';
			}
			$html .= '</div>';
		}
		$html .= '<p class="wp-events-price-card__amount has-heading-font-font-family has-x-large-font-size has-primary-txt-color-color has-text-color">' . wp_kses_post( $column['amount'] ) . '</p>';
		if ( '' !== $column['note'] ) {
			$html .= '<p class="wp-events-price-card__note has-body-font-font-family has-small-font-size">' . wp_kses_post( $column['note'] ) . '</p>';
		}
		$html .= '</div>';

		if ( '' !== $column['action'] ) {
			$html .= '<div class="wp-events-price-card__actions">' . $column['action'] . '</div>';
		}

		$html .= '</div>';

		return $html;
	}

	/**
	 * Format a ticket amount the way WooCommerce shows store prices.
	 *
	 * @param \WC_Product $product Product instance.
	 * @param float       $amount  Raw amount.
	 * @return string
	 */
	protected static function format_ticket_amount( $product, $amount ) {
		$amount = (float) $amount;
		if ( function_exists( 'wc_get_price_to_display' ) ) {
			$amount = (float) wc_get_price_to_display(
				$product,
				array(
					'price' => $amount,
				)
			);
		}

		if ( function_exists( 'wc_price' ) ) {
			return wc_price( $amount );
		}

		return esc_html( (string) $amount );
	}

	/**
	 * Add-to-cart link for one ticket type.
	 *
	 * @param int         $event_id Event post ID.
	 * @param \WC_Product $product  Ticket product.
	 * @return string
	 */
	protected static function render_buy_ticket_link( $event_id, $product ) {
		$url = add_query_arg(
			array(
				'add-to-cart'       => $product->get_id(),
				'wpevents_event_id' => $event_id,
			),
			wc_get_cart_url()
		);

		return '<a class="wp-events-price-card__button wp-events-price-card__button--buy wp-events-buy-ticket has-small-font-size" href="' . esc_url( $url ) . '">'
			. esc_html__( 'Buy Ticket', 'wp-events' )
			. '</a>';
	}

	/**
	 * Actions for visitors who do not currently qualify for the member price.
	 *
	 * Guests get a login dialog. Everyone who is not an active member gets a
	 * link to the membership page configured in settings.
	 *
	 * @return string
	 */
	protected static function render_member_price_actions() {
		self::enqueue_ticket_styles();

		$membership_url = Admin\Settings::membership_url();
		$html           = '';

		if ( '' !== $membership_url ) {
			$html .= '<a class="wp-events-price-card__button wp-events-price-card__button--member wp-events-become-member has-small-font-size" href="' . esc_url( $membership_url ) . '">'
				. esc_html__( 'Become a member', 'wp-events' )
				. '</a>';
		}

		if ( ! is_user_logged_in() ) {
			self::flag_member_login_dialog();
			$login_class = '' === $membership_url
				? 'wp-events-price-card__button wp-events-price-card__button--member wp-events-member-login has-small-font-size'
				: 'wp-events-price-card__login wp-events-member-login has-primary-color-color has-text-color has-small-font-size';
			$html       .= '<button class="' . esc_attr( $login_class ) . '" type="button" data-wpevents-open-login="true" aria-haspopup="dialog" aria-controls="wp-events-login-dialog">'
				. esc_html__( 'Log in to get the member price', 'wp-events' )
				. '</button>';
		} elseif ( '' === $membership_url ) {
			$html .= '<p class="wp-events-member-price-note has-small-font-size">'
				. esc_html__( 'An active membership is required for the member price.', 'wp-events' )
				. '</p>';
		}

		return $html;
	}

	/**
	 * Ensure ticket styles are available, including when they are enqueued from the content.
	 *
	 * @return void
	 */
	protected static function enqueue_ticket_styles() {
		wp_enqueue_style(
			'wp-events-frontend',
			WPEVENTS_PLUGIN_URL . 'assets/wp-events-frontend.css',
			array(),
			WPEVENTS_VERSION
		);
	}

	/**
	 * Queue the login dialog and its script once per request.
	 *
	 * @return void
	 */
	protected static function flag_member_login_dialog() {
		self::$login_dialog_needed = true;

		if ( wp_script_is( 'wpevents-member-login', 'enqueued' ) ) {
			return;
		}

		wp_enqueue_script(
			'wpevents-member-login',
			WPEVENTS_PLUGIN_URL . 'assets/member-login.js',
			array(),
			WPEVENTS_VERSION,
			true
		);

		wp_localize_script(
			'wpevents-member-login',
			'wpeventsMemberLogin',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'wpevents_member_login' ),
				'genericError' => __( 'Something went wrong. Please try again.', 'wp-events' ),
			)
		);
	}

	/**
	 * Login dialog for the member price. Printed once, in the footer.
	 *
	 * @return void
	 */
	public static function render_member_login_dialog() {
		if ( ! self::$login_dialog_needed || is_user_logged_in() ) {
			return;
		}

		$lost_url = function_exists( 'wc_lostpassword_url' ) ? wc_lostpassword_url() : '';
		?>
		<dialog id="wp-events-login-dialog" class="wp-events-login-dialog" aria-labelledby="wp-events-login-title">
			<form class="wp-events-login-dialog__form" data-wpevents-login-form>
				<div class="wp-events-login-dialog__header">
					<h2 id="wp-events-login-title" class="wp-events-login-dialog__title"><?php esc_html_e( 'Log in', 'wp-events' ); ?></h2>
					<button class="wp-events-login-dialog__close" type="button" data-wpevents-close-login>
						<?php esc_html_e( 'Close', 'wp-events' ); ?>
					</button>
				</div>
				<p class="wp-events-login-dialog__error" data-wpevents-login-error role="alert" hidden></p>
				<div class="wp-events-login-dialog__field">
					<label for="wp-events-login-user"><?php esc_html_e( 'Username or email', 'wp-events' ); ?></label>
					<input id="wp-events-login-user" name="login" type="text" autocomplete="username" required>
				</div>
				<div class="wp-events-login-dialog__field">
					<label for="wp-events-login-password"><?php esc_html_e( 'Password', 'wp-events' ); ?></label>
					<input id="wp-events-login-password" name="password" type="password" autocomplete="current-password" required>
				</div>
				<div class="wp-events-login-dialog__remember">
					<label for="wp-events-login-remember">
						<input id="wp-events-login-remember" name="remember" type="checkbox" value="1">
						<?php esc_html_e( 'Remember me', 'wp-events' ); ?>
					</label>
				</div>
				<div class="wp-events-login-dialog__actions">
					<button class="button wp-events-member-login" type="submit"><?php esc_html_e( 'Log in', 'wp-events' ); ?></button>
				</div>
				<?php if ( '' !== $lost_url ) : ?>
					<p class="wp-events-login-dialog__lost">
						<a href="<?php echo esc_url( $lost_url ); ?>"><?php esc_html_e( 'Forgot your password?', 'wp-events' ); ?></a>
					</p>
				<?php endif; ?>
			</form>
		</dialog>
		<?php
	}

	/**
	 * Log the visitor in from the member-price dialog and reload on success.
	 *
	 * @return void
	 */
	public static function ajax_member_login() {
		if ( ! check_ajax_referer( 'wpevents_member_login', 'nonce', false ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'The login form has expired. Reload the page and try again.', 'wp-events' ),
				),
				403
			);
		}

		if ( is_user_logged_in() ) {
			wp_send_json_success( array( 'reload' => true ) );
		}

		$attempt_key = self::login_attempt_key();
		$attempts    = (int) get_transient( $attempt_key );
		if ( $attempts >= 8 ) {
			wp_send_json_error(
				array(
					'message' => __( 'Too many login attempts. Please wait a few minutes and try again.', 'wp-events' ),
				),
				429
			);
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce checked above.
		$raw_login = isset( $_POST['login'] ) ? sanitize_text_field( wp_unslash( $_POST['login'] ) ) : '';
		$password  = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passwords must not be altered before wp_signon().
		$remember  = ! empty( $_POST['remember'] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( '' === $raw_login || '' === $password ) {
			wp_send_json_error(
				array(
					'message' => __( 'Enter both your username and password.', 'wp-events' ),
				),
				400
			);
		}

		if ( is_email( $raw_login ) ) {
			$user_by_email = get_user_by( 'email', $raw_login );
			$login         = $user_by_email ? $user_by_email->user_login : $raw_login;
		} else {
			$login = sanitize_user( $raw_login, true );
		}

		$user = wp_signon(
			array(
				'user_login'    => $login,
				'user_password' => $password,
				'remember'      => $remember,
			),
			is_ssl()
		);

		if ( is_wp_error( $user ) ) {
			set_transient( $attempt_key, $attempts + 1, 15 * MINUTE_IN_SECONDS );
			wp_send_json_error(
				array(
					'message' => __( 'The username or password is not correct.', 'wp-events' ),
				),
				401
			);
		}

		delete_transient( $attempt_key );
		wp_send_json_success( array( 'reload' => true ) );
	}

	/**
	 * Transient key for failed login attempts from the current IP.
	 *
	 * @return string
	 */
	protected static function login_attempt_key() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';

		return 'wpe_login_' . md5( $ip );
	}

	/**
	 * Add event ID to cart item data
	 */
	public static function add_event_to_cart_item( $cart_item_data, $product_id, $variation_id ) {
		$event_id = self::resolve_event_id_for_product( $product_id );

		if ( $event_id > 0 ) {
			$cart_item_data['event_id'] = $event_id;
		}

		return $cart_item_data;
	}

	/**
	 * Block add-to-cart when shared event capacity is exhausted.
	 *
	 * @param bool $passed     Whether validation passed.
	 * @param int  $product_id Product ID.
	 * @param int  $quantity   Quantity being added.
	 * @return bool
	 */
	public static function validate_event_capacity_on_add_to_cart( $passed, $product_id, $quantity ) {
		if ( ! $passed ) {
			return $passed;
		}

		$event_id = self::resolve_event_id_for_product( $product_id );
		if ( ! $event_id ) {
			return $passed;
		}

		$enable_tickets = get_post_meta( $event_id, 'enable_tickets', true );
		if ( '1' !== $enable_tickets ) {
			return $passed;
		}

		$remaining = self::get_event_capacity_remaining( $event_id );
		if ( null === $remaining ) {
			return $passed;
		}

		$quantity_in_cart = 0;
		if ( function_exists( 'WC' ) && WC()->cart ) {
			foreach ( WC()->cart->get_cart() as $cart_item ) {
				if ( isset( $cart_item['event_id'] ) && (int) $cart_item['event_id'] === $event_id ) {
					$quantity_in_cart += (int) $cart_item['quantity'];
				}
			}
		}

		if ( ( $quantity_in_cart + (int) $quantity ) > $remaining ) {
			wc_add_notice(
				__( 'Sorry, this event does not have enough remaining capacity for that quantity.', 'wp-events' ),
				'error'
			);
			return false;
		}

		return $passed;
	}

	/**
	 * Validate shared event capacity for all ticket lines currently in the cart.
	 *
	 * Runs on cart and checkout so quantity changes and race conditions are caught.
	 */
	public static function validate_cart_event_capacity() {
		$quantities = self::get_cart_quantities_by_event();
		if ( empty( $quantities ) ) {
			return;
		}

		foreach ( $quantities as $event_id => $quantity ) {
			$remaining = self::get_event_capacity_remaining( $event_id );
			if ( null === $remaining ) {
				continue;
			}

			if ( $quantity > $remaining ) {
				wc_add_notice(
					sprintf(
						/* translators: 1: event title, 2: remaining ticket count */
						__( 'Not enough remaining capacity for "%1$s". Only %2$d ticket(s) left.', 'wp-events' ),
						get_the_title( $event_id ),
						$remaining
					),
					'error'
				);
			}
		}
	}

	/**
	 * Revert a cart quantity increase that would exceed shared event capacity.
	 *
	 * @param string     $cart_item_key Cart item key.
	 * @param int        $quantity      New quantity.
	 * @param int        $old_quantity  Previous quantity.
	 * @param \WC_Cart   $cart          Cart object.
	 */
	public static function validate_cart_item_quantity( $cart_item_key, $quantity, $old_quantity, $cart ) {
		if ( (int) $quantity <= (int) $old_quantity ) {
			return;
		}

		$cart_item = $cart->get_cart_item( $cart_item_key );
		if ( empty( $cart_item['event_id'] ) ) {
			return;
		}

		$event_id  = absint( $cart_item['event_id'] );
		$remaining = self::get_event_capacity_remaining( $event_id );
		if ( null === $remaining ) {
			return;
		}

		$quantities = self::get_cart_quantities_by_event( $cart );
		$in_cart    = isset( $quantities[ $event_id ] ) ? (int) $quantities[ $event_id ] : (int) $quantity;

		if ( $in_cart > $remaining ) {
			$allowed = max( 0, (int) $old_quantity );
			$cart->set_quantity( $cart_item_key, $allowed, false );
			wc_add_notice(
				sprintf(
					/* translators: 1: event title, 2: remaining ticket count */
					__( 'Not enough remaining capacity for "%1$s". Only %2$d ticket(s) left.', 'wp-events' ),
					get_the_title( $event_id ),
					$remaining
				),
				'error'
			);
		}
	}

	/**
	 * Sum ticket quantities in the cart grouped by event ID.
	 *
	 * @param \WC_Cart|null $cart Optional cart. Defaults to the current cart.
	 * @return array<int,int> Event ID => quantity.
	 */
	protected static function get_cart_quantities_by_event( $cart = null ) {
		if ( ! $cart ) {
			if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
				return array();
			}
			$cart = WC()->cart;
		}

		$quantities = array();
		foreach ( $cart->get_cart() as $cart_item ) {
			if ( empty( $cart_item['event_id'] ) ) {
				continue;
			}
			$event_id = absint( $cart_item['event_id'] );
			if ( $event_id <= 0 ) {
				continue;
			}
			if ( ! isset( $quantities[ $event_id ] ) ) {
				$quantities[ $event_id ] = 0;
			}
			$quantities[ $event_id ] += (int) $cart_item['quantity'];
		}

		return $quantities;
	}

	/**
	 * Show the linked event name on cart and checkout lines.
	 *
	 * @param array $item_data Cart item data rows.
	 * @param array $cart_item Cart item.
	 * @return array
	 */
	public static function display_event_in_cart( $item_data, $cart_item ) {
		if ( empty( $cart_item['event_id'] ) ) {
			return $item_data;
		}

		$event_id = absint( $cart_item['event_id'] );
		$title    = get_the_title( $event_id );
		if ( ! $title ) {
			return $item_data;
		}

		$item_data[] = array(
			'key'   => __( 'Event', 'wp-events' ),
			'value' => $title,
		);

		$product = isset( $cart_item['data'] ) ? $cart_item['data'] : null;
		if ( is_object( $product ) && method_exists( $product, 'get_id' ) ) {
			$product_id = absint( $product->get_id() );
			$user_id    = get_current_user_id();
			if ( self::user_qualifies_for_member_price( $user_id, $event_id, $product_id ) ) {
				$member_price = self::get_applicable_member_price(
					$event_id,
					$product_id,
					self::get_catalog_price_amount( $product )
				);
				if ( null !== $member_price ) {
					$item_data[] = array(
						'key'   => __( 'Member price', 'wp-events' ),
						'value' => function_exists( 'wc_price' ) ? wp_strip_all_tags( wc_price( $member_price ) ) : (string) $member_price,
					);
				}
			}
		}

		return $item_data;
	}

	/**
	 * Replace catalog price with the event member price for qualifying users.
	 *
	 * Re-evaluates on every totals calculation so login/logout in the same
	 * session is reflected. Never trusts client-supplied cart data.
	 *
	 * @param \WC_Cart $cart Cart object.
	 */
	public static function apply_member_prices_to_cart( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		if ( ! $cart instanceof \WC_Cart ) {
			return;
		}

		$user_id = get_current_user_id();
		foreach ( $cart->get_cart() as $cart_item ) {
			if ( empty( $cart_item['event_id'] ) || empty( $cart_item['data'] ) || ! is_object( $cart_item['data'] ) ) {
				continue;
			}
			if ( ! method_exists( $cart_item['data'], 'set_price' ) || ! method_exists( $cart_item['data'], 'get_id' ) ) {
				continue;
			}

			$event_id   = absint( $cart_item['event_id'] );
			$product    = $cart_item['data'];
			$product_id = absint( $product->get_id() );
			if ( $event_id <= 0 || $product_id <= 0 ) {
				continue;
			}
			if ( ! self::user_qualifies_for_member_price( $user_id, $event_id, $product_id ) ) {
				continue;
			}

			$member_price = self::get_applicable_member_price(
				$event_id,
				$product_id,
				self::get_catalog_price_amount( $product )
			);
			if ( null === $member_price ) {
				continue;
			}

			$product->set_price( $member_price );
		}
	}

	/**
	 * Get cart item from session
	 */
	public static function get_cart_item_from_session( $cart_item, $values ) {
		if ( isset( $values['event_id'] ) ) {
			$cart_item['event_id'] = $values['event_id'];
		}
		return $cart_item;
	}

	/**
	 * Get number of tickets sold for an event
	 */
	protected static function get_tickets_sold( $event_id ) {
		global $wpdb;

		$event_id = absint( $event_id );
		if ( $event_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
			return 0;
		}

		$item_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT order_item_id FROM {$wpdb->prefix}woocommerce_order_itemmeta
				WHERE meta_key = '_event_id' AND meta_value = %s",
				(string) $event_id
			)
		);

		if ( empty( $item_ids ) ) {
			return 0;
		}

		$count         = 0;
		$counted_items = array();

		foreach ( $item_ids as $item_id ) {
			$item_id = absint( $item_id );
			if ( $item_id <= 0 || isset( $counted_items[ $item_id ] ) ) {
				continue;
			}
			$counted_items[ $item_id ] = true;

			$order_id = 0;
			if ( function_exists( 'wc_get_order_id_by_order_item_id' ) ) {
				$order_id = absint( wc_get_order_id_by_order_item_id( $item_id ) );
			}
			if ( $order_id <= 0 ) {
				continue;
			}

			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				continue;
			}

			$status = $order->get_status();
			if ( ! in_array( $status, array( 'completed', 'processing' ), true ) ) {
				continue;
			}

			$item = $order->get_item( $item_id );
			if ( $item && is_callable( array( $item, 'get_quantity' ) ) ) {
				$count += absint( $item->get_quantity() );
			} else {
				$count += absint( wc_get_order_item_meta( $item_id, '_qty', true ) );
			}
		}

		return $count;
	}

	/**
	 * Add event info to order item
	 */
	public static function add_event_to_order_item( $item, $cart_item_key, $values, $order ) {
		unset( $cart_item_key );

		// Get event_id from cart item data, not from $_GET.
		if ( isset( $values['event_id'] ) ) {
			$event_id = absint( $values['event_id'] );
			$item->add_meta_data( '_event_id', $event_id, true );
			$item->add_meta_data( __( 'Event', 'wp-events' ), get_the_title( $event_id ), true );

			// Add event date.
			$start = get_post_meta( $event_id, 'event_start', true );
			if ( $start ) {
				$item->add_meta_data(
					__( 'Event Date', 'wp-events' ),
					date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $start ) ),
					true
				);
			}

			$product_id = 0;
			if ( is_object( $item ) && method_exists( $item, 'get_variation_id' ) ) {
				$product_id = absint( $item->get_variation_id() );
			}
			if ( $product_id <= 0 && is_object( $item ) && method_exists( $item, 'get_product_id' ) ) {
				$product_id = absint( $item->get_product_id() );
			}

			$user_id = 0;
			if ( $order instanceof \WC_Order ) {
				$user_id = absint( $order->get_user_id() );
			}

			$catalog_price = 0.0;
			if ( isset( $values['data'] ) && is_object( $values['data'] ) ) {
				$catalog_price = self::get_catalog_price_amount( $values['data'] );
			}

			if ( $product_id > 0 && self::user_qualifies_for_member_price( $user_id, $event_id, $product_id ) ) {
				$member_price = self::get_applicable_member_price( $event_id, $product_id, $catalog_price );
				if ( null !== $member_price ) {
					$formatted = function_exists( 'wc_format_decimal' ) ? wc_format_decimal( $member_price ) : (string) $member_price;
					$item->add_meta_data( '_member_price_applied', $formatted, true );
					$item->add_meta_data(
						__( 'Member price', 'wp-events' ),
						function_exists( 'wc_price' ) ? wp_strip_all_tags( wc_price( $member_price ) ) : (string) $member_price,
						true
					);
				}
			}
		}
	}

	/**
	 * Display event info in order details
	 */
	public static function display_event_in_order( $item_id, $item, $order, $plain_text ) {
		$event_id = wc_get_order_item_meta( $item_id, '_event_id', true );

		if ( ! $event_id ) {
			return;
		}

		$title = get_the_title( $event_id );
		if ( $plain_text ) {
			echo "\n" . esc_html__( 'Event:', 'wp-events' ) . ' ' . esc_html( $title );
			return;
		}

		echo '<div class="wpevents-order-event" style="margin:0;"><strong>' . esc_html__( 'Event:', 'wp-events' ) . '</strong> ';
		echo '<a href="' . esc_url( get_permalink( $event_id ) ) . '">' . esc_html( $title ) . '</a></div>';
	}

	/**
	 * Drop the stored event title when the linked title is also printed.
	 *
	 * Checkout saves the title as visible item meta. Order emails and the
	 * customer order view then print it again as a link. The admin order
	 * screen has no link, so the stored title stays there.
	 *
	 * @param array                  $formatted_meta Meta prepared for display.
	 * @param \WC_Order_Item_Product $item           Order line item.
	 * @return array
	 */
	public static function hide_plain_event_title( $formatted_meta, $item ) {
		if ( ! is_array( $formatted_meta ) || ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
			return $formatted_meta;
		}

		if ( absint( $item->get_meta( '_event_id', true ) ) <= 0 ) {
			return $formatted_meta;
		}

		if ( is_admin() && ! doing_action( 'woocommerce_email_order_details' ) ) {
			return $formatted_meta;
		}

		$label = __( 'Event', 'wp-events' );
		foreach ( $formatted_meta as $meta_id => $meta ) {
			if ( ! is_object( $meta ) || ! isset( $meta->key ) ) {
				continue;
			}
			if ( $meta->key === $label || 'Event' === $meta->key ) {
				unset( $formatted_meta[ $meta_id ] );
			}
		}

		return $formatted_meta;
	}

	/**
	 * Copy the event ticket short description onto a checkout line item.
	 *
	 * Runs before the item is saved, so the snapshot is stored with the
	 * rest of the line meta.
	 *
	 * @param \WC_Order_Item_Product $item          Order line item.
	 * @param string                 $cart_item_key Cart item key.
	 * @param array                  $values        Cart item values.
	 * @param \WC_Order              $order         Order being created.
	 */
	public static function add_short_description_to_order_item( $item, $cart_item_key, $values, $order ) {
		unset( $cart_item_key, $values, $order );
		self::snapshot_short_description( $item );
	}

	/**
	 * Copy the short description onto line items created outside checkout.
	 *
	 * Admin and REST orders never hit the checkout line-item action.
	 *
	 * @param int                    $item_id  Order item ID.
	 * @param \WC_Order_Item_Product $item     Order line item.
	 * @param int                    $order_id Order ID.
	 */
	public static function snapshot_short_description_on_new_item( $item_id, $item, $order_id ) {
		unset( $item_id, $order_id );
		self::snapshot_short_description( $item );
	}

	/**
	 * Store the event ticket short description on the line item.
	 *
	 * Skips items that already have a snapshot, and only persists when the
	 * item row already exists. Checkout adds the meta before the first save.
	 *
	 * @param mixed $item Order line item.
	 */
	protected static function snapshot_short_description( $item ) {
		if ( ! $item instanceof \WC_Order_Item_Product ) {
			return;
		}

		$existing = $item->get_meta( self::SHORT_DESCRIPTION_META, true );
		if ( is_string( $existing ) && '' !== trim( wp_strip_all_tags( $existing ) ) ) {
			return;
		}

		$product = $item->get_product();
		if ( ! self::is_event_ticket_product( $product ) ) {
			return;
		}

		$short = $product->get_short_description();
		if ( ! is_string( $short ) || '' === trim( wp_strip_all_tags( $short ) ) ) {
			return;
		}

		$item->add_meta_data( self::SHORT_DESCRIPTION_META, $short, true );
		if ( $item->get_id() > 0 ) {
			$item->save_meta_data();
		}
	}

	/**
	 * Print the event ticket short description directly under the item name.
	 *
	 * Used by the admin order screen, customer order views, and order emails.
	 *
	 * @param string $item_name Product name HTML.
	 * @param mixed  $item      Order item.
	 * @param bool   $is_visible Whether the product link is visible.
	 * @return string
	 */
	public static function append_short_description_to_order_item_name( $item_name, $item, $is_visible ) {
		unset( $is_visible );

		if ( self::$rendering_plain_email || strpos( $item_name, 'wpevents-ticket-short-description' ) !== false ) {
			return $item_name;
		}

		$item_name   = self::prepend_event_ticket_email_image( $item_name, $item );
		$description = self::get_order_item_short_description( $item );
		if ( '' === $description ) {
			return $item_name;
		}

		$html = self::format_short_description_html( $description );
		if ( '' === $html ) {
			return $item_name;
		}

		return $item_name
			. '<br><span class="wpevents-ticket-short-description" style="display:block;font-weight:normal;">'
			. $html
			. '</span>';
	}

	/**
	 * Print the short description on its own line in plain-text order emails.
	 *
	 * Plain templates append quantity and price to the filtered item name, so
	 * the description is printed with the other item meta instead of inside
	 * that line. HTML order views use the item-name filter.
	 *
	 * @param int   $item_id    Order item ID.
	 * @param mixed $item       Order item.
	 * @param mixed $order      Order.
	 * @param bool  $plain_text Whether the current template is plain text.
	 */
	public static function display_short_description_plain( $item_id, $item, $order, $plain_text = false ) {
		unset( $item_id, $order );

		if ( ! $plain_text ) {
			return;
		}

		$description = self::get_order_item_short_description( $item );
		if ( '' === $description ) {
			return;
		}

		$plain = self::short_description_plain_text( $description );
		if ( '' === $plain ) {
			return;
		}

		echo "\n" . esc_html( $plain );
	}

	/**
	 * Remember whether the order email currently being rendered is plain text.
	 *
	 * Line items are printed inside this action, before the matching clear
	 * callback runs.
	 *
	 * @param \WC_Order $order         Order.
	 * @param bool      $sent_to_admin Whether the email is for the shop manager.
	 * @param bool      $plain_text    Whether the email is plain text.
	 * @param \WC_Email $email         Email object.
	 */
	public static function note_email_format( $order, $sent_to_admin, $plain_text, $email = null ) {
		unset( $order, $sent_to_admin, $email );
		self::$rendering_plain_email = (bool) $plain_text;
		self::$rendering_email       = true;
	}

	/**
	 * Clear the plain-text email flag after order details have rendered.
	 *
	 * @param \WC_Order $order         Order.
	 * @param bool      $sent_to_admin Whether the email is for the shop manager.
	 * @param bool      $plain_text    Whether the email is plain text.
	 * @param \WC_Email $email         Email object.
	 */
	public static function clear_email_format( $order, $sent_to_admin, $plain_text, $email = null ) {
		unset( $order, $sent_to_admin, $plain_text, $email );
		self::$rendering_plain_email     = false;
		self::$rendering_email           = false;
		self::$event_ticket_email_layout = array();
	}

	/**
	 * Put an event ticket image beside its text in HTML order emails.
	 *
	 * When another plugin already prints the product image, that image is
	 * reused. A second image is not added. Templates that already keep the
	 * image in its own column are left unchanged.
	 *
	 * @param string $image Image HTML from the email template.
	 * @param mixed  $item  Order line item.
	 * @return string
	 */
	public static function place_event_ticket_email_thumbnail( $image, $item ) {
		if ( ! self::should_layout_event_ticket_email( $item ) || ! self::html_contains_image( $image ) ) {
			return $image;
		}

		$key = self::event_ticket_layout_key( $item );
		if ( isset( self::$event_ticket_email_layout[ $key ] ) ) {
			return '';
		}

		if ( self::email_template_splits_thumbnail() ) {
			self::$event_ticket_email_layout[ $key ] = 'external';
			return $image;
		}

		self::$event_ticket_email_layout[ $key ] = 'open';
		return self::event_ticket_email_layout_open( $image );
	}

	/**
	 * Add one product image when the email template is not already showing one.
	 *
	 * @param string $item_name Product name HTML.
	 * @param mixed  $item      Order line item.
	 * @return string
	 */
	protected static function prepend_event_ticket_email_image( $item_name, $item ) {
		if ( ! self::should_layout_event_ticket_email( $item ) || self::name_filter_is_structured_data() ) {
			return $item_name;
		}

		$key = self::event_ticket_layout_key( $item );
		if ( isset( self::$event_ticket_email_layout[ $key ] ) ) {
			return $item_name;
		}

		$image = self::event_ticket_product_image_html( $item );
		if ( '' === $image ) {
			return $item_name;
		}

		self::$event_ticket_email_layout[ $key ] = 'open';
		return self::event_ticket_email_layout_open( $image ) . $item_name;
	}

	/**
	 * Close the event-ticket image table after the line text.
	 *
	 * @param int   $item_id    Order item ID.
	 * @param mixed $item       Order item.
	 * @param mixed $order      Order.
	 * @param bool  $plain_text Whether the current template is plain text.
	 */
	public static function close_event_ticket_email_layout( $item_id, $item, $order, $plain_text = false ) {
		unset( $item_id, $order, $plain_text );

		if ( ! is_object( $item ) ) {
			return;
		}

		$key = self::event_ticket_layout_key( $item );
		if ( ! isset( self::$event_ticket_email_layout[ $key ] ) || 'open' !== self::$event_ticket_email_layout[ $key ] ) {
			return;
		}

		unset( self::$event_ticket_email_layout[ $key ] );
		echo '</td></tr></table>';
	}

	/**
	 * Email CSS for the event-ticket image column.
	 *
	 * @param string $css Existing email CSS.
	 * @return string
	 */
	public static function event_ticket_email_styles( $css ) {
		$side = is_rtl() ? 'left' : 'right';
		$css .= "\n#body_content table.wpevents-ticket-layout{width:100%;border-collapse:collapse;}\n";
		$css .= "#body_content table.wpevents-ticket-layout td{padding:0;vertical-align:top;}\n";
		$css .= "#body_content table.wpevents-ticket-layout td.wpevents-ticket-thumb{padding-{$side}:12px;width:1%;}\n";
		$css .= "#body_content .wpevents-ticket-thumb img{display:block;float:none;padding:0;}\n";
		return $css;
	}

	/**
	 * Whether this line should use the event-ticket email image layout.
	 *
	 * @param mixed $item Order line item.
	 * @return bool
	 */
	protected static function should_layout_event_ticket_email( $item ) {
		if ( ! self::$rendering_email || self::$rendering_plain_email ) {
			return false;
		}
		if ( ! is_object( $item ) || ! method_exists( $item, 'get_product' ) ) {
			return false;
		}
		return self::is_event_ticket_product( $item->get_product() );
	}

	/**
	 * Stable key for one order line while the email renders.
	 *
	 * @param object $item Order line item.
	 * @return string
	 */
	protected static function event_ticket_layout_key( $item ) {
		if ( method_exists( $item, 'get_id' ) && $item->get_id() ) {
			return (string) $item->get_id();
		}
		return spl_object_hash( $item );
	}

	/**
	 * Whether the active email item template already gives the image its own cell.
	 *
	 * @return bool
	 */
	protected static function email_template_splits_thumbnail() {
		if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			return false;
		}
		if ( ! \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'email_improvements' ) ) {
			return false;
		}
		if ( ! function_exists( 'wc_locate_template' ) ) {
			return true;
		}
		$template = wc_locate_template( 'emails/email-order-items.php' );
		return false === strpos( (string) $template, 'kadence-woocommerce-email-designer' );
	}

	/**
	 * Whether a name-filter call is building schema markup rather than the row.
	 *
	 * @return bool
	 */
	protected static function name_filter_is_structured_data() {
		$trace = wp_debug_backtrace_summary( null, 0, false );
		return is_array( $trace ) && in_array( 'WC_Structured_Data->generate_order_data', $trace, true );
	}

	/**
	 * Whether HTML already contains a product image.
	 *
	 * @param mixed $html Image markup.
	 * @return bool
	 */
	protected static function html_contains_image( $html ) {
		return is_string( $html ) && false !== stripos( $html, '<img' );
	}

	/**
	 * Product image for an event ticket when the email template shows none.
	 *
	 * @param object $item Order line item.
	 * @return string
	 */
	protected static function event_ticket_product_image_html( $item ) {
		$product = $item->get_product();
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_image' ) ) {
			return '';
		}

		$image = $product->get_image( self::event_ticket_email_image_size(), array(), false );
		if ( ! self::html_contains_image( $image ) ) {
			return '';
		}
		return $image;
	}

	/**
	 * Image size used when this plugin supplies the event-ticket thumbnail.
	 *
	 * @return array|string
	 */
	protected static function event_ticket_email_image_size() {
		if ( ! class_exists( 'Kadence_Woomail_Customizer' ) ) {
			return array( 48, 48 );
		}

		$choice = Kadence_Woomail_Customizer::opt( 'order_items_image_size' );
		if ( '100x100' === $choice ) {
			return array( 100, 100 );
		}
		if ( '150x150' === $choice ) {
			return array( 150, 150 );
		}
		if ( '40x40' === $choice ) {
			return array( 40, 40 );
		}
		if ( '50x50' === $choice ) {
			return array( 50, 50 );
		}
		if ( 'woocommerce_thumbnail' === $choice ) {
			return 'woocommerce_thumbnail';
		}
		if ( is_string( $choice ) && '' !== $choice ) {
			return array( 100, 50 );
		}
		return array( 48, 48 );
	}

	/**
	 * Open the two-cell table that keeps ticket text beside the image.
	 *
	 * @param string $image_html Image markup, already escaped by WooCommerce.
	 * @return string
	 */
	protected static function event_ticket_email_layout_open( $image_html ) {
		$margin_side = is_rtl() ? 'left' : 'right';
		return '<table class="wpevents-ticket-layout" role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%"><tr>'
			. '<td class="wpevents-ticket-thumb" valign="top" style="padding-' . esc_attr( $margin_side ) . ':12px;">'
			. $image_html
			. '</td><td class="wpevents-ticket-copy" valign="top">';
	}

	/**
	 * Short description to show for an order line.
	 *
	 * Prefers the purchase-time snapshot. Older orders fall back to the
	 * current product text when the line is still an event ticket.
	 *
	 * @param mixed $item Order item.
	 * @return string
	 */
	protected static function get_order_item_short_description( $item ) {
		if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
			return '';
		}

		$stored = $item->get_meta( self::SHORT_DESCRIPTION_META, true );
		if ( is_string( $stored ) && '' !== trim( wp_strip_all_tags( $stored ) ) ) {
			return $stored;
		}

		if ( ! method_exists( $item, 'get_product' ) ) {
			return '';
		}

		$product = $item->get_product();
		if ( ! self::is_event_ticket_product( $product ) ) {
			return '';
		}

		$short = $product->get_short_description();
		if ( ! is_string( $short ) ) {
			return '';
		}

		return $short;
	}

	/**
	 * Whether a product is the Event Ticket type.
	 *
	 * @param mixed $product Product object.
	 * @return bool
	 */
	protected static function is_event_ticket_product( $product ) {
		return is_object( $product ) && method_exists( $product, 'get_type' ) && $product->get_type() === 'event_ticket';
	}

	/**
	 * Compact HTML for the short description under an item name.
	 *
	 * The product editor stores the excerpt in paragraphs. Those are flattened
	 * so the text sits on the next line instead of inheriting paragraph margins.
	 *
	 * @param string $description Short description HTML.
	 * @return string
	 */
	protected static function format_short_description_html( $description ) {
		$html = wp_kses_post( $description );
		if ( ! is_string( $html ) || '' === trim( wp_strip_all_tags( $html ) ) ) {
			return '';
		}

		$html = preg_replace( '#</p>\s*<p[^>]*>#i', '<br>', $html );
		if ( ! is_string( $html ) ) {
			return '';
		}

		$html = preg_replace( '#</?p[^>]*>#i', '', $html );
		if ( ! is_string( $html ) ) {
			return '';
		}

		return trim( $html );
	}

	/**
	 * Plain-text form of the short description for text emails.
	 *
	 * @param string $description Short description HTML.
	 * @return string
	 */
	protected static function short_description_plain_text( $description ) {
		$with_breaks = str_replace(
			array( '<br>', '<br/>', '<br />', '</p>', '</div>', '</li>' ),
			"\n",
			$description
		);
		$plain       = wp_strip_all_tags( $with_breaks );
		$plain       = preg_replace( "/[ \t]+\n/", "\n", $plain );
		if ( ! is_string( $plain ) ) {
			return '';
		}
		$plain = preg_replace( "/\n{3,}/", "\n\n", $plain );
		if ( ! is_string( $plain ) ) {
			return '';
		}
		return trim( $plain );
	}

	/**
	 * Add event ticket product type
	 */
	public static function add_event_ticket_product_type( $types ) {
		$types['event_ticket'] = __( 'Event Ticket', 'wp-events' );
		return $types;
	}

	/**
	 * Show Virtual and Downloadable for event tickets.
	 *
	 * WooCommerce only prints those checkboxes for simple products. The same
	 * props already save on EventTicketProduct, which extends WC_Product_Simple.
	 * Download files, limit, and expiry stay on the general tab and appear
	 * when Downloadable is checked. Shipping hides when Virtual is checked.
	 *
	 * @param array $options Product type options.
	 * @return array
	 */
	public static function event_ticket_product_type_options( $options ) {
		foreach ( array( 'virtual', 'downloadable' ) as $option ) {
			if ( ! isset( $options[ $option ]['wrapper_class'] ) || ! is_string( $options[ $option ]['wrapper_class'] ) ) {
				continue;
			}
			$options[ $option ]['wrapper_class'] .= ' show_if_event_ticket';
		}
		return $options;
	}

	/**
	 * Show the inventory tab for event tickets.
	 *
	 * The general tab stays in the markup and is revealed with the price fields.
	 *
	 * @param array $tabs Product data tabs.
	 * @return array
	 */
	public static function event_ticket_product_tabs( $tabs ) {
		if ( isset( $tabs['inventory']['class'] ) && is_array( $tabs['inventory']['class'] ) ) {
			$tabs['inventory']['class'][] = 'show_if_event_ticket';
		}
		return $tabs;
	}

	/**
	 * Map the event_ticket type to a purchasable simple-product class.
	 *
	 * @param string $classname    Product class name.
	 * @param string $product_type Product type slug.
	 * @return string
	 */
	public static function get_event_ticket_product_class( $classname, $product_type ) {
		if ( 'event_ticket' === $product_type ) {
			return EventTicketProduct::class;
		}
		return $classname;
	}

	/**
	 * Show simple-product panels when Event Ticket is selected in admin.
	 */
	public static function enable_event_ticket_product_js() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'product' !== $screen->id ) {
			return;
		}
		?>
		<script type="text/javascript">
		jQuery( function( $ ) {
			$( '#general_product_data .options_group.pricing, #general_product_data .options_group.pricing .show_if_simple, #inventory_product_data .show_if_simple, .inventory_options, ._manage_stock_field, ._sold_individually_field' )
				.addClass( 'show_if_event_ticket' );
			$( '#product-type' ).trigger( 'change' );
		} );
		</script>
		<?php
	}

	/**
	 * Keep event sold_out status in sync without mutating WooCommerce product stock.
	 *
	 * Shared ticket products must stay purchasable for other events. Capacity is
	 * enforced per event on add-to-cart, cart, and checkout.
	 */
	public static function sync_ticket_stock( $event_id ) {
		$product_ids = self::get_ticket_product_ids( $event_id );
		foreach ( $product_ids as $product_id ) {
			self::clear_capacity_block( $product_id );
		}

		if ( '1' === get_post_meta( $event_id, 'enable_tickets', true ) ) {
			self::maybe_update_sold_out_status( $event_id );
		}
	}

	/**
	 * Re-sync capacity for events on an order after status changes.
	 *
	 * @param int              $order_id   Order ID.
	 * @param string           $old_status Previous status.
	 * @param string           $new_status New status.
	 * @param \WC_Order|false  $order      Order object.
	 */
	public static function sync_capacity_on_order_status_change( $order_id, $old_status, $new_status, $order = null ) {
		unset( $old_status, $new_status );
		if ( ! $order instanceof \WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		self::sync_capacity_for_order( $order );
	}

	/**
	 * Re-sync capacity after a refund.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function sync_capacity_on_order_refunded( $order_id ) {
		self::sync_capacity_for_order( wc_get_order( $order_id ) );
	}

	/**
	 * Sync ticket stock for every event referenced on an order.
	 *
	 * @param \WC_Order|false|null $order Order object.
	 */
	protected static function sync_capacity_for_order( $order ) {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		$event_ids = array();
		foreach ( $order->get_items() as $item ) {
			$event_id = absint( $item->get_meta( '_event_id' ) );
			if ( $event_id > 0 ) {
				$event_ids[ $event_id ] = true;
			}
		}

		foreach ( array_keys( $event_ids ) as $event_id ) {
			self::sync_ticket_stock( $event_id );
		}
	}

	/**
	 * Set or clear sold_out status from remaining shared capacity.
	 *
	 * Does not override cancelled, postponed, rescheduled, or completed.
	 *
	 * @param int $event_id Event post ID.
	 */
	protected static function maybe_update_sold_out_status( $event_id ) {
		$current = get_post_meta( $event_id, 'event_status', true );
		if ( $current && ! in_array( $current, array( 'scheduled', 'sold_out' ), true ) ) {
			return;
		}

		$remaining = self::get_event_capacity_remaining( $event_id );
		if ( null === $remaining ) {
			return;
		}

		if ( $remaining <= 0 ) {
			update_post_meta( $event_id, 'event_status', 'sold_out' );
		} elseif ( 'sold_out' === $current ) {
			update_post_meta( $event_id, 'event_status', 'scheduled' );
		}
	}

	/**
	 * Force a product out of stock due to shared event capacity without changing qty.
	 *
	 * @param \WC_Product $product Product instance.
	 */
	protected static function apply_capacity_block( $product ) {
		$product_id = $product->get_id();
		$already    = get_post_meta( $product_id, self::CAPACITY_BLOCK_META, true );

		if ( '1' !== $already ) {
			update_post_meta(
				$product_id,
				self::CAPACITY_BLOCK_META,
				array(
					'previous_status' => $product->get_stock_status(),
				)
			);
		}

		if ( 'outofstock' !== $product->get_stock_status() ) {
			$product->set_stock_status( 'outofstock' );
			$product->save();
		}
	}

	/**
	 * Clear a capacity block and restore previous stock status when appropriate.
	 *
	 * @param int              $product_id Product ID.
	 * @param \WC_Product|null $product    Optional product instance.
	 */
	protected static function clear_capacity_block( $product_id, $product = null ) {
		$block = get_post_meta( $product_id, self::CAPACITY_BLOCK_META, true );
		if ( empty( $block ) ) {
			return;
		}

		if ( ! $product ) {
			$product = wc_get_product( $product_id );
		}
		if ( ! $product ) {
			delete_post_meta( $product_id, self::CAPACITY_BLOCK_META );
			return;
		}

		$previous_status = 'instock';
		if ( is_array( $block ) && ! empty( $block['previous_status'] ) ) {
			$previous_status = sanitize_text_field( $block['previous_status'] );
		}

		// Do not restore to instock if the product itself has no stock left.
		if ( $product->managing_stock() && (int) $product->get_stock_quantity() <= 0 ) {
			$previous_status = 'outofstock';
		}

		if ( $product->get_stock_status() !== $previous_status ) {
			$product->set_stock_status( $previous_status );
			$product->save();
		}

		delete_post_meta( $product_id, self::CAPACITY_BLOCK_META );
	}
}
