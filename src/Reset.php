<?php
/**
 * Factory reset of plugin data.
 *
 * @package WPEvents
 */

namespace WPEvents;

use WPEvents\Admin\Settings;
use WPEvents\Import\Tribe;

/**
 * Deletes plugin content and restores default settings.
 */
class Reset {

	/**
	 * Confirmation token typed in admin (not translated).
	 *
	 * @var string
	 */
	const CONFIRM_TEXT = 'RESET';

	/**
	 * Query arg used on the settings redirect.
	 *
	 * @var string
	 */
	const NOTICE_QUERY_ARG = 'wpevents_reset';

	/**
	 * Transient that holds counts for the admin notice.
	 *
	 * @var string
	 */
	const NOTICE_TRANSIENT = 'wpevents_reset_notice';

	/**
	 * Posts deleted per query batch.
	 *
	 * @var int
	 */
	const DELETE_BATCH = 100;

	/**
	 * Wire admin and CLI hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_wpevents_reset_plugin', array( __CLASS__, 'handle_admin_reset' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_admin_notice' ) );
	}

	/**
	 * Register WP-CLI command when WP_CLI is available.
	 *
	 * @return void
	 */
	public static function register_cli() {
		if ( ! defined( 'WP_CLI' ) || ! class_exists( 'WP_CLI' ) ) {
			return;
		}

		/** @disregard P1009 Undefined type */
		\WP_CLI::add_command( 'wpevents reset', array( __CLASS__, 'cli_command' ) );
	}

	/**
	 * Permanently delete plugin content and restore defaults.
	 *
	 * WooCommerce products, orders, media files, and WordPress users are kept.
	 *
	 * @return array{events:int,venues:int,organizers:int,terms:int,import_markers:int}
	 */
	public static function run() {
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}

		wp_defer_term_counting( true );
		wp_suspend_cache_invalidation( true );

		$events     = self::delete_posts( 'event' );
		$venues     = self::delete_posts( 'venue' );
		$organizers = self::delete_posts( 'organizer' );
		$terms      = self::delete_terms(
			array(
				'event_category',
				'event_tag',
				'venue_category',
				'organizer_category',
			)
		);

		wp_suspend_cache_invalidation( false );
		wp_defer_term_counting( false );

		$import_markers = Tribe::reset_import_stats();

		delete_metadata( 'user', 0, 'organizer_post_id', '', true );
		self::delete_registration_transients();

		update_option( Settings::OPTION_KEY, Settings::defaults() );

		Cleanup::clear_schedule();
		Cleanup::schedule();
		flush_rewrite_rules();
		wp_cache_flush();

		return array(
			'events'         => $events,
			'venues'         => $venues,
			'organizers'     => $organizers,
			'terms'          => $terms,
			'import_markers' => $import_markers,
		);
	}

	/**
	 * Handle the settings-screen reset form.
	 *
	 * @return void
	 */
	public static function handle_admin_reset() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to reset this plugin.', 'wp-events' ) );
		}

		check_admin_referer( 'wpevents_reset_plugin' );

		$confirm = isset( $_POST['confirm'] ) ? sanitize_text_field( wp_unslash( $_POST['confirm'] ) ) : '';
		if ( $confirm !== self::CONFIRM_TEXT ) {
			wp_safe_redirect( self::settings_url( array( self::NOTICE_QUERY_ARG => 'confirm' ) ) );
			exit;
		}

		$result = self::run();
		set_transient( self::NOTICE_TRANSIENT, $result, MINUTE_IN_SECONDS );

		wp_safe_redirect( self::settings_url( array( self::NOTICE_QUERY_ARG => 'done' ) ) );
		exit;
	}

	/**
	 * Admin notice after a reset attempt.
	 *
	 * @return void
	 */
	public static function render_admin_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'event_page_' . Settings::PAGE_SLUG !== $screen->id ) {
			return;
		}

		$status = '';
		if ( isset( $_GET[ self::NOTICE_QUERY_ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag after redirect.
			$status = sanitize_key( wp_unslash( $_GET[ self::NOTICE_QUERY_ARG ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag after redirect.
		}

		if ( $status === '' ) {
			return;
		}

		if ( $status === 'confirm' ) {
			echo '<div class="notice notice-error is-dismissible"><p>';
			echo esc_html__( 'Reset cancelled. Type RESET in the confirmation field to continue.', 'wp-events' );
			echo '</p></div>';
			return;
		}

		if ( $status !== 'done' ) {
			return;
		}

		$result = get_transient( self::NOTICE_TRANSIENT );
		delete_transient( self::NOTICE_TRANSIENT );

		echo '<div class="notice notice-success is-dismissible"><p>';
		if ( is_array( $result ) ) {
			echo esc_html(
				sprintf(
					/* translators: 1: events deleted, 2: venues deleted, 3: organizers deleted, 4: terms deleted */
					__( 'Plugin reset complete. Deleted %1$d events, %2$d venues, %3$d organizers, and %4$d terms. Settings were restored to defaults.', 'wp-events' ),
					isset( $result['events'] ) ? absint( $result['events'] ) : 0,
					isset( $result['venues'] ) ? absint( $result['venues'] ) : 0,
					isset( $result['organizers'] ) ? absint( $result['organizers'] ) : 0,
					isset( $result['terms'] ) ? absint( $result['terms'] ) : 0
				)
			);
		} else {
			echo esc_html__( 'Plugin reset complete. Settings were restored to defaults.', 'wp-events' );
		}
		echo '</p></div>';
	}

	/**
	 * Danger-zone form on the settings screen.
	 *
	 * @return void
	 */
	public static function render_section() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wpevents-reset-section" style="max-width: 800px; margin-top: 2em; padding: 1em 1.5em; border: 1px solid #d63638; border-left-width: 4px; background: #fff;">
			<h2><?php esc_html_e( 'Reset plugin', 'wp-events' ); ?></h2>
			<p>
				<?php esc_html_e( 'Permanently delete all events, venues, organizers, categories, and tags, and restore plugin settings to defaults. Import tracking is cleared so Tribe events can be imported again.', 'wp-events' ); ?>
			</p>
			<p>
				<?php esc_html_e( 'WooCommerce products, orders, media files, and WordPress users are not deleted. This cannot be undone.', 'wp-events' ); ?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="wpevents-reset-form">
				<?php wp_nonce_field( 'wpevents_reset_plugin' ); ?>
				<input type="hidden" name="action" value="wpevents_reset_plugin" />
				<p>
					<label for="wpevents_reset_confirm">
						<?php
						printf(
							/* translators: %s: confirmation token RESET */
							esc_html__( 'Type %s to confirm.', 'wp-events' ),
							'<code>' . esc_html( self::CONFIRM_TEXT ) . '</code>'
						);
						?>
					</label>
					<br />
					<input
						type="text"
						name="confirm"
						id="wpevents_reset_confirm"
						class="regular-text"
						autocomplete="off"
						autocapitalize="off"
						spellcheck="false"
						required
					/>
				</p>
				<?php
				submit_button(
					__( 'Reset plugin', 'wp-events' ),
					'delete',
					'submit',
					true,
					array( 'id' => 'wpevents-reset-submit' )
				);
				?>
			</form>
		</div>
		<script>
		(function () {
			const form = document.getElementById('wpevents-reset-form');
			if ( ! form ) {
				return;
			}
			form.addEventListener('submit', function (event) {
				const input = document.getElementById('wpevents_reset_confirm');
				const typed = input ? String(input.value).trim() : '';
				if ( typed !== '<?php echo esc_js( self::CONFIRM_TEXT ); ?>' ) {
					event.preventDefault();
					window.alert(<?php echo wp_json_encode( __( 'Type RESET in the confirmation field to continue.', 'wp-events' ) ); ?>);
					return;
				}
				if ( ! window.confirm(<?php echo wp_json_encode( __( 'This permanently deletes all plugin events, venues, organizers, and terms. Continue?', 'wp-events' ) ); ?>) ) {
					event.preventDefault();
				}
			});
		})();
		</script>
		<?php
	}

	/**
	 * WP-CLI factory reset.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Skip the confirmation prompt.
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 * @return void
	 */
	public static function cli_command( $args, $assoc_args ) {
		$confirm = isset( $assoc_args['yes'] ) ? true : false;
		if ( ! $confirm ) {
			/** @disregard P1009 Undefined type */
			\WP_CLI::confirm( 'This will permanently delete all events, venues, organizers, categories, and tags, and restore plugin settings to defaults. Continue?' );
		}

		$result = self::run();

		/** @disregard P1009 Undefined type */
		\WP_CLI::success(
			sprintf(
				'Reset complete. Deleted %d events, %d venues, %d organizers, %d terms, and %d import markers.',
				$result['events'],
				$result['venues'],
				$result['organizers'],
				$result['terms'],
				$result['import_markers']
			)
		);
	}

	/**
	 * Settings screen URL, optionally with query args.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	private static function settings_url( $args = array() ) {
		$defaults = array(
			'post_type' => 'event',
			'page'      => Settings::PAGE_SLUG,
			'tab'       => 'nulstil',
		);

		return add_query_arg(
			array_merge( $defaults, $args ),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Force-delete every post of a type, including trash.
	 *
	 * @param string $post_type Post type name.
	 * @return int Number of posts deleted.
	 */
	private static function delete_posts( $post_type ) {
		$deleted  = 0;
		$statuses = array( 'publish', 'pending', 'draft', 'future', 'private', 'trash', 'auto-draft' );

		while ( true ) {
			$query = new \WP_Query(
				array(
					'post_type'              => $post_type,
					'post_status'            => $statuses,
					'posts_per_page'         => self::DELETE_BATCH,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'orderby'                => 'ID',
					'order'                  => 'ASC',
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);

			if ( empty( $query->posts ) ) {
				break;
			}

			$batch_deleted = 0;
			foreach ( $query->posts as $post_id ) {
				$result = wp_delete_post( (int) $post_id, true );
				if ( $result ) {
					++$deleted;
					++$batch_deleted;
				}
			}

			if ( $batch_deleted === 0 ) {
				break;
			}
		}

		return $deleted;
	}

	/**
	 * Delete all terms in the given taxonomies.
	 *
	 * @param string[] $taxonomies Taxonomy names.
	 * @return int Number of terms deleted.
	 */
	private static function delete_terms( $taxonomies ) {
		$deleted = 0;

		foreach ( $taxonomies as $taxonomy ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}

			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'fields'     => 'ids',
				)
			);

			if ( is_wp_error( $terms ) || empty( $terms ) ) {
				continue;
			}

			foreach ( $terms as $term_id ) {
				$result = wp_delete_term( (int) $term_id, $taxonomy );
				if ( $result && ! is_wp_error( $result ) ) {
					++$deleted;
				}
			}
		}

		return $deleted;
	}

	/**
	 * Drop leftover RSVP rate-limit transients.
	 *
	 * @return void
	 */
	private static function delete_registration_transients() {
		global $wpdb;

		$like_transient = $wpdb->esc_like( '_transient_wpevents_reg_' ) . '%';
		$like_timeout   = $wpdb->esc_like( '_transient_timeout_wpevents_reg_' ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- bulk delete of plugin transients.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$like_transient,
				$like_timeout
			)
		);
	}
}
