<?php
/**
 * Plugin bootstrap.
 *
 * @package WPEvents
 */

namespace WPEvents;

use WPEvents\Admin\Ajax;
use WPEvents\Admin\Columns;
use WPEvents\Admin\EditorPanel;
use WPEvents\Admin\MetaBoxes;
use WPEvents\Admin\Settings;
use WPEvents\Import\Tribe;
use WPEvents\Import\TribeCLI;
use WPEvents\Updates\GitHubUpdater;

/**
 * Main plugin orchestrator — named callbacks only (no closures for hooks).
 */
class Plugin {

	/**
	 * Wire all hooks.
	 */
	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'load_textdomain' ) );
		add_action( 'plugins_loaded', array( __CLASS__, 'register_updater' ), 5 );
		add_action( 'init', array( __CLASS__, 'register_post_types' ) );
		add_action( 'init', array( __CLASS__, 'repair_shifted_event_times' ), 20 );
		add_action( 'init', array( Settings::class, 'maybe_flush_rewrites' ), 99 );
		add_action( 'init', array( __CLASS__, 'register_shortcodes' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_admin_columns' ) );
		add_action( 'save_post_event', array( __CLASS__, 'maybe_generate_recurrences' ), 20, 3 );
		add_action( 'wp_head', array( __CLASS__, 'print_json_ld' ), 99 );
		add_action( 'plugins_loaded', array( __CLASS__, 'init_features' ) );
	}

	/**
	 * Register GitHub updates before other feature modules.
	 *
	 * @return void
	 */
	public static function register_updater() {
		$updater = new GitHubUpdater( WPEVENTS_PLUGIN_FILE );
		$updater->register();
	}

	/**
	 * Load plugin textdomain.
	 */
	public static function load_textdomain() {
		load_plugin_textdomain( 'wp-events', false, dirname( plugin_basename( WPEVENTS_PLUGIN_FILE ) ) . '/languages/' );
	}

	/**
	 * Register CPTs, taxonomies, meta, meta boxes, and AJAX.
	 */
	public static function register_post_types() {
		Taxonomies::register();
		PostTypes::register();
		Meta::register();
		MetaBoxes::register();
		Ajax::register();
		self::ensure_thumbnails();
	}

	/**
	 * Register shortcodes.
	 */
	public static function register_shortcodes() {
		Shortcodes::register();
	}

	/**
	 * Register admin list columns.
	 */
	public static function register_admin_columns() {
		Columns::register();
	}

	/**
	 * Generate recurrence occurrences on event save.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @param bool     $update  Whether this is an update.
	 */
	public static function maybe_generate_recurrences( $post_id, $post, $update ) {
		// REST stores meta after save_post. Recurrence::init() regenerates then.
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}

		Recurrence::maybe_generate_recurrences( $post_id, $post, $update );
	}

	/**
	 * Print JSON-LD in head.
	 */
	public static function print_json_ld() {
		Schema::print_json_ld();
	}

	/**
	 * Initialize feature modules.
	 */
	public static function init_features() {
		Blocks::init();
		TemplateLoader::init();
		ICal::init();
		WooCommerce::init();
		OrganizerCapabilities::init();
		AdditionalFeatures::init();
		EditorPanel::register();
		QueryFilters::init();
		Sticky::init();
		Recurrence::init();
		Settings::init();
		Cleanup::init();
		Reset::init();
		Tribe::register();

		if ( defined( 'WP_CLI' ) && class_exists( 'WP_CLI' ) ) {
			TribeCLI::register();
			Reset::register_cli();
		}
	}

	/**
	 * Ensure thumbnail support for plugin post types.
	 */
	public static function ensure_thumbnails() {
		if ( ! current_theme_supports( 'post-thumbnails' ) ) {
			add_theme_support( 'post-thumbnails', array( 'event', 'venue', 'organizer' ) );
		} else {
			add_post_type_support( 'event', 'thumbnail' );
			add_post_type_support( 'venue', 'thumbnail' );
			add_post_type_support( 'organizer', 'thumbnail' );
		}
	}

	/**
	 * Move historical event times back onto the wall clock the editor showed.
	 *
	 * Saves used to read a local datetime as UTC and then add the site offset,
	 * so public pages and the admin list ran one or two hours late. The UTC
	 * clock time of each stored instant is the time organizers entered.
	 *
	 * @return void
	 */
	public static function repair_shifted_event_times() {
		if ( get_option( 'wpevents_time_offset_repair' ) ) {
			return;
		}

		global $wpdb;

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s",
				'event'
			)
		);

		foreach ( $ids as $post_id ) {
			$post_id = (int) $post_id;
			$backup  = get_post_meta( $post_id, '_wpevents_time_offset_backup', true );
			if ( ! is_array( $backup ) ) {
				$backup = array(
					'event_start' => get_post_meta( $post_id, 'event_start', true ),
					'event_end'   => get_post_meta( $post_id, 'event_end', true ),
				);
				update_post_meta( $post_id, '_wpevents_time_offset_backup', $backup );
			}

			foreach ( array( 'event_start', 'event_end' ) as $key ) {
				$original = isset( $backup[ $key ] ) ? $backup[ $key ] : '';
				if ( ! is_string( $original ) || '' === $original ) {
					continue;
				}

				$fixed = Sanitizer::local_iso_from_utc_wallclock( $original );
				if ( '' === $fixed || $fixed === get_post_meta( $post_id, $key, true ) ) {
					continue;
				}

				update_post_meta( $post_id, $key, $fixed );
			}
		}

		$wpdb->delete(
			$wpdb->postmeta,
			array( 'meta_key' => '_wpevents_time_offset_backup' )
		);
		update_option( 'wpevents_time_offset_repair', WPEVENTS_VERSION );
	}

	/**
	 * Activation callback.
	 */
	public static function activate() {
		Taxonomies::register();
		PostTypes::register();
		OrganizerCapabilities::add_organizer_role();
		Cleanup::schedule();
		flush_rewrite_rules();
	}

	/**
	 * Deactivation callback.
	 */
	public static function deactivate() {
		Cleanup::clear_schedule();
		flush_rewrite_rules();
	}
}
