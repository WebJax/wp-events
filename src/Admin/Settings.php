<?php
/**
 * Plugin settings page.
 *
 * @package WPEvents
 */

namespace WPEvents\Admin;

use WPEvents\Reset;

/**
 * Registers and renders the Events settings screen.
 */
class Settings {

	/**
	 * Option name in wp_options.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'wpevents_settings';

	/**
	 * Separate option for the GitHub API key. Never echoed back to the form.
	 *
	 * @var string
	 */
	const GITHUB_TOKEN_OPTION = 'wpevents_github_token';

	/**
	 * Settings page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'wpevents-settings';

	/**
	 * Option flag set when permalink slugs need a rewrite flush.
	 *
	 * @var string
	 */
	const FLUSH_OPTION = 'wpevents_flush_rewrites';

	/**
	 * Sample post name shown in the single-event URL preview.
	 *
	 * @var string
	 */
	const SINGLE_PREVIEW_SAMPLE = 'single-post-name';

	/**
	 * Query arg for the active settings tab.
	 *
	 * @var string
	 */
	const TAB_QUERY_ARG = 'tab';

	/**
	 * Whether custom color CSS was already output.
	 *
	 * @var bool
	 */
	private static $color_tokens_printed = false;

	/**
	 * Wire admin hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'print_color_tokens' ), 30 );
		add_action( 'wp_head', array( __CLASS__, 'print_color_tokens_fallback' ), 5 );
		add_action( 'update_option_' . self::OPTION_KEY, array( __CLASS__, 'queue_rewrite_flush' ), 10, 2 );
		add_action( 'add_option_' . self::OPTION_KEY, array( __CLASS__, 'queue_rewrite_flush_on_add' ), 10, 2 );
		add_filter( 'document_title_parts', array( __CLASS__, 'filter_document_title_parts' ) );
		add_filter( 'pre_get_document_title', array( __CLASS__, 'filter_pre_document_title' ), 20 );
		add_filter( 'wpseo_title', array( __CLASS__, 'filter_seo_title' ), 20 );
		add_filter( 'wpseo_opengraph_title', array( __CLASS__, 'filter_seo_title' ), 20 );
		add_filter( 'post_type_archive_title', array( __CLASS__, 'filter_post_type_archive_title' ), 10, 2 );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'auto_trash_enabled' => true,
			'auto_trash_days'     => 30,
			'color_mode'          => 'theme',
			'color_primary'       => '#007cba',
			'color_accent'        => '#005a87',
			'archive_slug'        => 'events',
			'single_slug'         => 'events',
			'archive_title'       => '',
			'membership_url'      => '',
		);
	}

	/**
	 * Get merged settings.
	 *
	 * @return array
	 */
	public static function get() {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return array_merge( self::defaults(), $stored );
	}

	/**
	 * Get a single setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback if key missing after merge.
	 * @return mixed
	 */
	public static function get_setting( $key, $default = null ) {
		$settings = self::get();

		if ( array_key_exists( $key, $settings ) ) {
			return $settings[ $key ];
		}

		return $default;
	}

	/**
	 * Archive slug used in the event overview URL.
	 *
	 * @return string
	 */
	public static function archive_slug() {
		return self::sanitize_slug( (string) self::get_setting( 'archive_slug', 'events' ), 'events' );
	}

	/**
	 * Slug used in front of a single event name.
	 *
	 * @return string
	 */
	public static function single_slug() {
		return self::sanitize_slug( (string) self::get_setting( 'single_slug', 'events' ), 'events' );
	}

	/**
	 * Custom title for the event overview page.
	 *
	 * Empty until an editor saves a title under Events → Settings → Links.
	 *
	 * @return string
	 */
	public static function archive_title() {
		$title = self::get_setting( 'archive_title', '' );
		if ( ! is_string( $title ) ) {
			return '';
		}

		return trim( $title );
	}

	/**
	 * Page where a visitor can become a member.
	 *
	 * Empty until an editor saves a link under Events → Settings.
	 *
	 * @return string
	 */
	public static function membership_url() {
		$url = self::get_setting( 'membership_url', '' );
		if ( ! is_string( $url ) || '' === $url ) {
			return '';
		}

		return esc_url_raw( $url );
	}

	/**
	 * Stored GitHub API key.
	 *
	 * @return string
	 */
	public static function get_github_token() {
		$token = get_option( self::GITHUB_TOKEN_OPTION, '' );

		return is_string( $token ) ? $token : '';
	}

	/**
	 * Settings tabs.
	 *
	 * @return array<string,string>
	 */
	public static function tabs() {
		return array(
			'oprydning' => __( 'Oprydning', 'wp-events' ),
			'udseende'  => __( 'Udseende', 'wp-events' ),
			'links'     => __( 'Links', 'wp-events' ),
			'nulstil'   => __( 'Nulstil plugin', 'wp-events' ),
			'opdater'   => __( 'Opdater plugin', 'wp-events' ),
		);
	}

	/**
	 * Active settings tab.
	 *
	 * @return string
	 */
	public static function current_tab() {
		$tabs = self::tabs();
		$tab  = 'oprydning';

		if ( isset( $_GET[ self::TAB_QUERY_ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only tab switch.
			$tab = sanitize_key( wp_unslash( $_GET[ self::TAB_QUERY_ARG ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only tab switch.
		}

		return isset( $tabs[ $tab ] ) ? $tab : 'oprydning';
	}

	/**
	 * Settings screen URL, optionally with a tab.
	 *
	 * @param string $tab Tab slug.
	 * @return string
	 */
	public static function page_url( $tab = '' ) {
		$args = array(
			'post_type' => 'event',
			'page'      => self::PAGE_SLUG,
		);

		if ( '' !== $tab ) {
			$args[ self::TAB_QUERY_ARG ] = $tab;
		}

		return add_query_arg( $args, admin_url( 'edit.php' ) );
	}

	/**
	 * Replace the document title on the event overview when a custom title is saved.
	 *
	 * @param array $parts Document title parts.
	 * @return array
	 */
	public static function filter_document_title_parts( $parts ) {
		if ( ! is_post_type_archive( 'event' ) ) {
			return $parts;
		}

		$title = self::archive_title();
		if ( '' === $title ) {
			return $parts;
		}

		$parts['title'] = $title;

		return $parts;
	}

	/**
	 * Override a fully built document title on the event overview.
	 *
	 * @param string $title Current document title.
	 * @return string
	 */
	public static function filter_pre_document_title( $title ) {
		$custom = self::overview_document_title();

		return '' !== $custom ? $custom : $title;
	}

	/**
	 * Override Yoast SEO titles on the event overview.
	 *
	 * @param string $title Current SEO title.
	 * @return string
	 */
	public static function filter_seo_title( $title ) {
		$custom = self::overview_document_title();

		return '' !== $custom ? $custom : $title;
	}

	/**
	 * Custom overview title with the site name, or empty when unset.
	 *
	 * @return string
	 */
	private static function overview_document_title() {
		if ( ! is_post_type_archive( 'event' ) ) {
			return '';
		}

		$title = self::archive_title();
		if ( '' === $title ) {
			return '';
		}

		$site = get_bloginfo( 'name', 'display' );
		if ( ! is_string( $site ) || '' === $site ) {
			return $title;
		}

		return $title . ' - ' . $site;
	}

	/**
	 * Replace the post type archive title when a custom title is saved.
	 *
	 * @param string $title     Archive title.
	 * @param string $post_type Post type name.
	 * @return string
	 */
	public static function filter_post_type_archive_title( $title, $post_type ) {
		if ( 'event' !== $post_type ) {
			return $title;
		}

		$custom = self::archive_title();

		return '' !== $custom ? $custom : $title;
	}

	/**
	 * Flush rewrite rules once after a slug change.
	 *
	 * Call only after post types have been registered with the saved slugs.
	 *
	 * @return void
	 */
	public static function maybe_flush_rewrites() {
		if ( '1' !== get_option( self::FLUSH_OPTION ) ) {
			return;
		}

		flush_rewrite_rules();
		update_option( self::FLUSH_OPTION, '0', true );
	}

	/**
	 * Queue a rewrite flush when permalink slugs change.
	 *
	 * @param mixed $old_value Previous settings.
	 * @param mixed $value     Saved settings.
	 * @return void
	 */
	public static function queue_rewrite_flush( $old_value, $value ) {
		$old_archive = self::slug_from_settings( $old_value, 'archive_slug' );
		$old_single  = self::slug_from_settings( $old_value, 'single_slug' );
		$new_archive = self::slug_from_settings( $value, 'archive_slug' );
		$new_single  = self::slug_from_settings( $value, 'single_slug' );

		if ( $old_archive === $new_archive && $old_single === $new_single ) {
			return;
		}

		update_option( self::FLUSH_OPTION, '1', true );
	}

	/**
	 * Queue a rewrite flush when settings are stored for the first time.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Saved settings.
	 * @return void
	 */
	public static function queue_rewrite_flush_on_add( $option, $value ) {
		if ( self::OPTION_KEY !== $option ) {
			return;
		}

		self::queue_rewrite_flush( array(), $value );
	}

	/**
	 * Add submenu under Events.
	 *
	 * @return void
	 */
	public static function add_menu_page() {
		add_submenu_page(
			'edit.php?post_type=event',
			__( 'Events Settings', 'wp-events' ),
			__( 'Settings', 'wp-events' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Register Settings API fields.
	 *
	 * @return void
	 */
	public static function register_settings() {
		register_setting(
			'wpevents_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);

		register_setting(
			'wpevents_update_group',
			self::GITHUB_TOKEN_OPTION,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_github_token' ),
				'default'           => '',
				'show_in_rest'      => false,
			)
		);

		add_settings_section(
			'wpevents_cleanup',
			'',
			array( __CLASS__, 'render_cleanup_section' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			'auto_trash_enabled',
			__( 'Auto-trash finished events', 'wp-events' ),
			array( __CLASS__, 'render_auto_trash_enabled_field' ),
			self::PAGE_SLUG,
			'wpevents_cleanup'
		);

		add_settings_field(
			'auto_trash_days',
			__( 'Days after end date', 'wp-events' ),
			array( __CLASS__, 'render_auto_trash_days_field' ),
			self::PAGE_SLUG,
			'wpevents_cleanup'
		);

		add_settings_section(
			'wpevents_appearance',
			'',
			array( __CLASS__, 'render_appearance_section' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			'theme_plugin_colors',
			__( 'Farver i tema og plugin', 'wp-events' ),
			array( __CLASS__, 'render_color_compare_field' ),
			self::PAGE_SLUG,
			'wpevents_appearance'
		);

		add_settings_field(
			'color_mode',
			__( 'Color mode', 'wp-events' ),
			array( __CLASS__, 'render_color_mode_field' ),
			self::PAGE_SLUG,
			'wpevents_appearance'
		);

		add_settings_field(
			'color_primary',
			__( 'Primary color', 'wp-events' ),
			array( __CLASS__, 'render_color_primary_field' ),
			self::PAGE_SLUG,
			'wpevents_appearance'
		);

		add_settings_field(
			'color_accent',
			__( 'Accent color', 'wp-events' ),
			array( __CLASS__, 'render_color_accent_field' ),
			self::PAGE_SLUG,
			'wpevents_appearance'
		);

		add_settings_section(
			'wpevents_permalinks',
			'',
			array( __CLASS__, 'render_permalinks_section' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			'archive_title',
			__( 'Titel på oversigtssiden', 'wp-events' ),
			array( __CLASS__, 'render_archive_title_field' ),
			self::PAGE_SLUG,
			'wpevents_permalinks'
		);

		add_settings_field(
			'archive_slug',
			__( 'URL-sti til oversigtssiden', 'wp-events' ),
			array( __CLASS__, 'render_archive_slug_field' ),
			self::PAGE_SLUG,
			'wpevents_permalinks'
		);

		add_settings_field(
			'single_slug',
			__( 'URL-sti til enkelt begivenhed', 'wp-events' ),
			array( __CLASS__, 'render_single_slug_field' ),
			self::PAGE_SLUG,
			'wpevents_permalinks'
		);

		add_settings_field(
			'membership_url',
			__( 'Become a member link', 'wp-events' ),
			array( __CLASS__, 'render_membership_url_field' ),
			self::PAGE_SLUG,
			'wpevents_permalinks'
		);
	}

	/**
	 * Sanitize settings on save.
	 *
	 * Starts from the stored values so a tabbed form cannot wipe fields
	 * that were not part of the submitted payload.
	 *
	 * @param array $input Raw submitted values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$defaults = self::defaults();
		$output   = self::get();

		if ( ! is_array( $input ) ) {
			return $output;
		}

		$output['auto_trash_enabled'] = ! empty( $input['auto_trash_enabled'] );

		$days = isset( $input['auto_trash_days'] ) ? absint( $input['auto_trash_days'] ) : $output['auto_trash_days'];
		if ( $days < 1 ) {
			$days = 1;
		}
		if ( $days > 3650 ) {
			$days = 3650;
		}
		$output['auto_trash_days'] = $days;

		$mode = isset( $input['color_mode'] ) ? sanitize_key( $input['color_mode'] ) : $output['color_mode'];
		$output['color_mode'] = in_array( $mode, array( 'theme', 'custom' ), true ) ? $mode : 'theme';

		$primary = isset( $input['color_primary'] ) ? sanitize_hex_color( $input['color_primary'] ) : '';
		$output['color_primary'] = $primary ? $primary : $defaults['color_primary'];

		$accent = isset( $input['color_accent'] ) ? sanitize_hex_color( $input['color_accent'] ) : '';
		$output['color_accent'] = $accent ? $accent : $defaults['color_accent'];

		$output['archive_slug'] = self::sanitize_slug(
			isset( $input['archive_slug'] ) ? $input['archive_slug'] : $output['archive_slug'],
			$defaults['archive_slug']
		);
		$output['single_slug'] = self::sanitize_slug(
			isset( $input['single_slug'] ) ? $input['single_slug'] : $output['single_slug'],
			$defaults['single_slug']
		);

		$archive_title           = isset( $input['archive_title'] ) ? sanitize_text_field( (string) $input['archive_title'] ) : $output['archive_title'];
		$output['archive_title'] = $archive_title;

		$membership_url           = isset( $input['membership_url'] ) ? esc_url_raw( trim( (string) $input['membership_url'] ) ) : $output['membership_url'];
		$output['membership_url'] = $membership_url;

		return $output;
	}

	/**
	 * Keep the stored GitHub API key when the field is left empty.
	 *
	 * @param mixed $input Raw submitted value.
	 * @return string
	 */
	public static function sanitize_github_token( $input ) {
		$token = is_string( $input ) ? sanitize_text_field( trim( $input ) ) : '';

		if ( '' === $token ) {
			return self::get_github_token();
		}

		return $token;
	}

	/**
	 * Enqueue color picker, tabs, and permalink preview on the settings screen.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( 'event_page_' . self::PAGE_SLUG !== $hook_suffix ) {
			return;
		}

		$css_path = WPEVENTS_PLUGIN_DIR . 'assets/settings.css';
		$js_path  = WPEVENTS_PLUGIN_DIR . 'assets/settings.js';

		wp_enqueue_style(
			'wpevents-settings',
			WPEVENTS_PLUGIN_URL . 'assets/settings.css',
			array(),
			file_exists( $css_path ) ? (string) filemtime( $css_path ) : WPEVENTS_VERSION
		);

		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );
		wp_enqueue_script(
			'wpevents-settings',
			WPEVENTS_PLUGIN_URL . 'assets/settings.js',
			array(),
			file_exists( $js_path ) ? (string) filemtime( $js_path ) : WPEVENTS_VERSION,
			true
		);

		wp_add_inline_script(
			'wp-color-picker',
			'var wpeventsPermalinkPreview = ' . wp_json_encode(
				array(
					'home'            => untrailingslashit( home_url() ),
					'front'           => self::permalink_front(),
					'trailingSlash'   => self::uses_trailing_slashes(),
					'archiveFallback' => self::defaults()['archive_slug'],
					'singleFallback'  => self::defaults()['single_slug'],
					'singleSample'    => self::SINGLE_PREVIEW_SAMPLE,
				)
			) . ';',
			'before'
		);

		$script = <<<'JS'
(function ($) {
	function toggleColorFields() {
		var isCustom = $('input[name="wpevents_settings[color_mode]"]:checked').val() === 'custom';
		$('.wpevents-color-field-row').closest('tr').toggle(isCustom);
	}

	function sanitizeSlug(value) {
		return String(value || '')
			.toLowerCase()
			.trim()
			.replace(/æ/g, 'ae')
			.replace(/ø/g, 'o')
			.replace(/å/g, 'a')
			.replace(/\s+/g, '-')
			.replace(/[^a-z0-9-]/g, '')
			.replace(/-+/g, '-')
			.replace(/^-+|-+$/g, '');
	}

	function previewUrl(slug, sample) {
		var config = window.wpeventsPermalinkPreview || {};
		var clean = sanitizeSlug(slug);

		if (!clean) {
			clean = sample ? config.singleFallback : config.archiveFallback;
		}

		var path = String(config.front || '') + clean;
		if (sample) {
			path += '/' + sample;
		}

		var url = String(config.home || '').replace(/\/+$/, '') + '/' + path.replace(/^\/+/, '');
		url = url.replace(/\/+$/, '');

		if (config.trailingSlash) {
			url += '/';
		}

		return url;
	}

	function bindPermalinkPreview(inputId, previewId, sample) {
		var input = document.getElementById(inputId);
		var preview = document.getElementById(previewId);

		if (!input || !preview) {
			return;
		}

		var update = function () {
			preview.textContent = previewUrl(input.value, sample || '');
		};

		input.addEventListener('input', update);
		update();
	}

	$(function () {
		$('.wpevents-color-field').wpColorPicker();
		$('input[name="wpevents_settings[color_mode]"]').on('change', toggleColorFields);
		toggleColorFields();
		bindPermalinkPreview('wpevents_archive_slug', 'wpevents-archive-preview', '');
		bindPermalinkPreview(
			'wpevents_single_slug',
			'wpevents-single-preview',
			(window.wpeventsPermalinkPreview || {}).singleSample || 'single-post-name'
		);
	});
})(jQuery);
JS;

		wp_add_inline_script( 'wp-color-picker', $script );
	}

	/**
	 * Build custom color token CSS.
	 *
	 * @return string
	 */
	private static function get_color_token_css() {
		$settings = self::get();

		return sprintf(
			':root{--wpevents-color-primary:%1$s;--wpevents-color-accent:%2$s;--primary-color:%1$s;}',
			esc_attr( $settings['color_primary'] ),
			esc_attr( $settings['color_accent'] )
		);
	}

	/**
	 * Attach CSS color tokens to enqueued frontend styles.
	 *
	 * @return void
	 */
	public static function print_color_tokens() {
		$settings = self::get();

		if ( 'custom' !== $settings['color_mode'] || self::$color_tokens_printed ) {
			return;
		}

		$css = self::get_color_token_css();

		if ( wp_style_is( 'wp-events-frontend', 'enqueued' ) || wp_style_is( 'wp-events-frontend', 'registered' ) ) {
			wp_add_inline_style( 'wp-events-frontend', $css );
			self::$color_tokens_printed = true;
		}

		if ( wp_style_is( 'wpevents-frontend-styles', 'enqueued' ) || wp_style_is( 'wpevents-frontend-styles', 'registered' ) ) {
			wp_add_inline_style( 'wpevents-frontend-styles', $css );
			self::$color_tokens_printed = true;
		}
	}

	/**
	 * Fallback: print tokens in head if no style handle was available yet.
	 *
	 * @return void
	 */
	public static function print_color_tokens_fallback() {
		$settings = self::get();

		if ( 'custom' !== $settings['color_mode'] || self::$color_tokens_printed ) {
			return;
		}

		printf(
			'<style id="wpevents-color-tokens">%s</style>' . "\n",
			self::get_color_token_css() // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- values sanitized as hex.
		);
		self::$color_tokens_printed = true;
	}

	/**
	 * Render settings page.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tab              = self::current_tab();
		$settings_tabs    = array( 'oprydning', 'udseende', 'links' );
		$show_settings    = in_array( $tab, $settings_tabs, true );
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<nav class="nav-tab-wrapper wpevents-settings-tabs" aria-label="<?php echo esc_attr__( 'Indstillingsfaner', 'wp-events' ); ?>">
				<?php foreach ( self::tabs() as $slug => $label ) : ?>
					<a
						href="<?php echo esc_url( self::page_url( $slug ) ); ?>"
						class="nav-tab<?php echo $tab === $slug ? ' nav-tab-active' : ''; ?>"
						data-tab="<?php echo esc_attr( $slug ); ?>"
						role="tab"
						aria-selected="<?php echo $tab === $slug ? 'true' : 'false'; ?>"
					>
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<form action="options.php" method="post" id="wpevents-settings-form" <?php echo $show_settings ? '' : 'hidden'; ?>>
				<?php settings_fields( 'wpevents_settings_group' ); ?>
				<div class="wpevents-settings-panel" data-tab="oprydning" <?php echo 'oprydning' === $tab ? '' : 'hidden'; ?>>
					<?php self::render_cleanup_section(); ?>
					<table class="form-table" role="presentation">
						<?php do_settings_fields( self::PAGE_SLUG, 'wpevents_cleanup' ); ?>
					</table>
				</div>
				<div class="wpevents-settings-panel" data-tab="udseende" <?php echo 'udseende' === $tab ? '' : 'hidden'; ?>>
					<?php self::render_appearance_section(); ?>
					<table class="form-table" role="presentation">
						<?php do_settings_fields( self::PAGE_SLUG, 'wpevents_appearance' ); ?>
					</table>
				</div>
				<div class="wpevents-settings-panel" data-tab="links" <?php echo 'links' === $tab ? '' : 'hidden'; ?>>
					<?php self::render_permalinks_section(); ?>
					<table class="form-table" role="presentation">
						<?php do_settings_fields( self::PAGE_SLUG, 'wpevents_permalinks' ); ?>
					</table>
				</div>
				<?php submit_button(); ?>
			</form>

			<div class="wpevents-settings-panel" data-tab="nulstil" <?php echo 'nulstil' === $tab ? '' : 'hidden'; ?>>
				<?php Reset::render_section(); ?>
			</div>
			<div class="wpevents-settings-panel" data-tab="opdater" <?php echo 'opdater' === $tab ? '' : 'hidden'; ?>>
				<?php self::render_update_panel(); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * GitHub update settings and check button.
	 *
	 * @return void
	 */
	private static function render_update_panel() {
		$token_saved = '' !== self::get_github_token();
		?>
		<div class="wpevents-update-panel">
			<p>
				<?php esc_html_e( 'Pluginet kan hente nye versioner fra GitHub Releases. Til et privat repository skal du gemme en GitHub API-nøgle.', 'wp-events' ); ?>
			</p>
			<p>
				<?php
				printf(
					/* translators: %s: installed plugin version */
					esc_html__( 'Installeret version: %s', 'wp-events' ),
					esc_html( WPEVENTS_VERSION )
				);
				?>
			</p>
			<form action="options.php" method="post">
				<?php settings_fields( 'wpevents_update_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="wpevents_github_token"><?php esc_html_e( 'GitHub API-nøgle', 'wp-events' ); ?></label>
						</th>
						<td>
							<input
								type="password"
								id="wpevents_github_token"
								name="<?php echo esc_attr( self::GITHUB_TOKEN_OPTION ); ?>"
								value=""
								class="regular-text"
								autocomplete="new-password"
								placeholder="<?php echo esc_attr__( 'Indtast ny nøgle for at opdatere…', 'wp-events' ); ?>"
							/>
							<p class="description">
								<?php
								if ( $token_saved ) {
									esc_html_e( 'En API-nøgle er gemt. Lad feltet stå tomt for at beholde den. Nøglen vises aldrig i klartekst.', 'wp-events' );
								} else {
									esc_html_e( 'Ingen API-nøgle er gemt endnu. Nøglen vises aldrig i klartekst.', 'wp-events' );
								}
								?>
							</p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<div class="wpevents-update-actions">
				<button type="button" class="button wpevents-github-check">
					<?php esc_html_e( 'Tjek for opdatering', 'wp-events' ); ?>
				</button>
			</div>
		</div>
		<?php
	}

	/**
	 * Cleanup section description.
	 *
	 * @return void
	 */
	public static function render_cleanup_section() {
		echo '<p>' . esc_html__( 'Events are moved to Trash a set number of days after their end date.', 'wp-events' ) . '</p>';
	}

	/**
	 * Appearance section description.
	 *
	 * @return void
	 */
	public static function render_appearance_section() {
		echo '<p>' . esc_html__( 'Choose whether event UI colors follow the theme or use plugin tokens.', 'wp-events' ) . '</p>';
	}

	/**
	 * Permalink section description.
	 *
	 * @return void
	 */
	public static function render_permalinks_section() {
		echo '<p>' . esc_html__( 'Vælg titlen og adressen til oversigtssiden og til den enkelte begivenhed. De nye links gælder, når du gemmer.', 'wp-events' ) . '</p>';
	}

	/**
	 * Render auto-trash enable checkbox.
	 *
	 * @return void
	 */
	public static function render_auto_trash_enabled_field() {
		$settings = self::get();
		?>
		<label for="wpevents_auto_trash_enabled">
			<input
				type="checkbox"
				id="wpevents_auto_trash_enabled"
				name="<?php echo esc_attr( self::OPTION_KEY ); ?>[auto_trash_enabled]"
				value="1"
				<?php checked( ! empty( $settings['auto_trash_enabled'] ) ); ?>
			/>
			<?php esc_html_e( 'Automatically move finished events to Trash', 'wp-events' ); ?>
		</label>
		<?php
	}

	/**
	 * Render days field.
	 *
	 * @return void
	 */
	public static function render_auto_trash_days_field() {
		$settings = self::get();
		?>
		<input
			type="number"
			id="wpevents_auto_trash_days"
			name="<?php echo esc_attr( self::OPTION_KEY ); ?>[auto_trash_days]"
			value="<?php echo esc_attr( (string) $settings['auto_trash_days'] ); ?>"
			min="1"
			max="3650"
			step="1"
			class="small-text"
		/>
		<p class="description">
			<?php esc_html_e( 'Number of days after event_end (or event_start if end is missing) before trashing. Default: 30.', 'wp-events' ); ?>
		</p>
		<?php
	}

	/**
	 * Show theme and plugin Primary/Accent colors side by side.
	 *
	 * @return void
	 */
	public static function render_color_compare_field() {
		$settings       = self::get();
		$theme_primary  = ThemeColors::primary();
		$theme_accent   = ThemeColors::accent();
		$plugin_primary = isset( $settings['color_primary'] ) ? (string) $settings['color_primary'] : '';
		$plugin_accent  = isset( $settings['color_accent'] ) ? (string) $settings['color_accent'] : '';
		?>
		<div class="wpevents-color-compare">
			<div class="wpevents-color-compare__card">
				<h3><?php esc_html_e( 'Tema', 'wp-events' ); ?></h3>
				<?php self::render_color_compare_row( __( 'Primary', 'wp-events' ), $theme_primary, '', '', true ); ?>
				<?php self::render_color_compare_row( __( 'Accent', 'wp-events' ), $theme_accent, '', '', true ); ?>
			</div>
			<div class="wpevents-color-compare__card">
				<h3><?php esc_html_e( 'Plugin', 'wp-events' ); ?></h3>
				<?php self::render_color_compare_row( __( 'Primary', 'wp-events' ), $plugin_primary, 'wpevents-plugin-primary-swatch', 'wpevents-plugin-primary-value', false ); ?>
				<?php self::render_color_compare_row( __( 'Accent', 'wp-events' ), $plugin_accent, 'wpevents-plugin-accent-swatch', 'wpevents-plugin-accent-value', false ); ?>
			</div>
		</div>
		<p class="description">
			<?php esc_html_e( 'Temaets farver vises, når de kan findes i temaet. Plugin-farverne er dem, der bruges, når farvetilstanden er sat til egen palet.', 'wp-events' ); ?>
		</p>
		<?php
	}

	/**
	 * One color comparison row.
	 *
	 * @param string $label      Color label.
	 * @param string $color      Hex color or empty.
	 * @param string $swatch_id  Optional swatch element id.
	 * @param string $value_id   Optional value element id.
	 * @param bool   $from_theme Whether a missing color should say it was not found in the theme.
	 * @return void
	 */
	private static function render_color_compare_row( $label, $color, $swatch_id = '', $value_id = '', $from_theme = false ) {
		$has_color = is_string( $color ) && '' !== $color;
		$swatch    = $has_color ? $color : '';
		$missing   = $from_theme ? __( 'Ikke fundet i temaet', 'wp-events' ) : '—';
		?>
		<div class="wpevents-color-compare__row">
			<span
				class="wpevents-color-swatch<?php echo $has_color ? '' : ' wpevents-color-swatch--empty'; ?>"
				<?php echo $swatch_id ? 'id="' . esc_attr( $swatch_id ) . '"' : ''; ?>
				<?php echo $has_color ? 'style="background-color:' . esc_attr( $swatch ) . ';"' : ''; ?>
				aria-hidden="true"
			></span>
			<span class="wpevents-color-compare__meta">
				<span class="wpevents-color-compare__label"><?php echo esc_html( $label ); ?></span>
				<span class="wpevents-color-compare__value" <?php echo $value_id ? 'id="' . esc_attr( $value_id ) . '"' : ''; ?>>
					<?php echo $has_color ? esc_html( $color ) : esc_html( $missing ); ?>
				</span>
			</span>
		</div>
		<?php
	}

	/**
	 * Render color mode radios.
	 *
	 * @return void
	 */
	public static function render_color_mode_field() {
		$settings = self::get();
		$mode     = $settings['color_mode'];
		?>
		<fieldset>
			<label>
				<input
					type="radio"
					name="<?php echo esc_attr( self::OPTION_KEY ); ?>[color_mode]"
					value="theme"
					<?php checked( $mode, 'theme' ); ?>
				/>
				<?php esc_html_e( 'Follow theme', 'wp-events' ); ?>
			</label>
			<br />
			<label>
				<input
					type="radio"
					name="<?php echo esc_attr( self::OPTION_KEY ); ?>[color_mode]"
					value="custom"
					<?php checked( $mode, 'custom' ); ?>
				/>
				<?php esc_html_e( 'Custom palette', 'wp-events' ); ?>
			</label>
		</fieldset>
		<?php
	}

	/**
	 * Render primary color field.
	 *
	 * @return void
	 */
	public static function render_color_primary_field() {
		$settings = self::get();
		?>
		<div class="wpevents-color-field-row">
			<input
				type="text"
				class="wpevents-color-field"
				id="wpevents_color_primary"
				name="<?php echo esc_attr( self::OPTION_KEY ); ?>[color_primary]"
				value="<?php echo esc_attr( $settings['color_primary'] ); ?>"
				data-default-color="#007cba"
			/>
		</div>
		<?php
	}

	/**
	 * Render accent color field.
	 *
	 * @return void
	 */
	public static function render_color_accent_field() {
		$settings = self::get();
		?>
		<div class="wpevents-color-field-row">
			<input
				type="text"
				class="wpevents-color-field"
				id="wpevents_color_accent"
				name="<?php echo esc_attr( self::OPTION_KEY ); ?>[color_accent]"
				value="<?php echo esc_attr( $settings['color_accent'] ); ?>"
				data-default-color="#005a87"
			/>
		</div>
		<?php
	}

	/**
	 * Render the archive title field.
	 *
	 * @return void
	 */
	public static function render_archive_title_field() {
		$title = self::archive_title();
		?>
		<input
			type="text"
			id="wpevents_archive_title"
			name="<?php echo esc_attr( self::OPTION_KEY ); ?>[archive_title]"
			value="<?php echo esc_attr( $title ); ?>"
			class="regular-text"
			placeholder="<?php echo esc_attr__( 'Arrangementer', 'wp-events' ); ?>"
		/>
		<p class="description">
			<?php esc_html_e( 'Vises som overskrift og i browserfanen på oversigtssiden. Tomt felt beholder den nuværende titel.', 'wp-events' ); ?>
		</p>
		<?php
	}

	/**
	 * Render the archive slug field and its URL preview.
	 *
	 * @return void
	 */
	public static function render_archive_slug_field() {
		$slug = self::archive_slug();
		?>
		<input
			type="text"
			id="wpevents_archive_slug"
			name="<?php echo esc_attr( self::OPTION_KEY ); ?>[archive_slug]"
			value="<?php echo esc_attr( $slug ); ?>"
			class="regular-text"
			placeholder="arrangementerne"
			spellcheck="false"
			autocapitalize="off"
			autocomplete="off"
		/>
		<p class="description">
			<code id="wpevents-archive-preview" aria-live="polite"><?php echo esc_html( self::preview_url( $slug ) ); ?></code>
		</p>
		<?php
	}

	/**
	 * Render the single event slug field and its URL preview.
	 *
	 * @return void
	 */
	public static function render_single_slug_field() {
		$slug = self::single_slug();
		?>
		<input
			type="text"
			id="wpevents_single_slug"
			name="<?php echo esc_attr( self::OPTION_KEY ); ?>[single_slug]"
			value="<?php echo esc_attr( $slug ); ?>"
			class="regular-text"
			placeholder="arrangement"
			spellcheck="false"
			autocapitalize="off"
			autocomplete="off"
		/>
		<p class="description">
			<code id="wpevents-single-preview" aria-live="polite"><?php echo esc_html( self::preview_url( $slug, self::SINGLE_PREVIEW_SAMPLE ) ); ?></code>
		</p>
		<?php
	}

	/**
	 * Render the membership page URL field.
	 *
	 * @return void
	 */
	public static function render_membership_url_field() {
		$url = self::membership_url();
		?>
		<input
			type="url"
			id="wpevents_membership_url"
			name="<?php echo esc_attr( self::OPTION_KEY ); ?>[membership_url]"
			value="<?php echo esc_attr( $url ); ?>"
			class="regular-text"
			placeholder="https://"
			inputmode="url"
			autocomplete="off"
		/>
		<p class="description">
			<?php esc_html_e( 'Page for the Become a member button. Guests see it next to login. Logged-in visitors who are not members see it instead of login.', 'wp-events' ); ?>
		</p>
		<?php
	}

	/**
	 * Normalize a public URL slug.
	 *
	 * @param mixed  $value    Raw slug.
	 * @param string $fallback Slug used when the value is empty.
	 * @return string
	 */
	private static function sanitize_slug( $value, $fallback ) {
		$slug = sanitize_title( (string) $value );

		if ( '' === $slug ) {
			return $fallback;
		}

		return $slug;
	}

	/**
	 * Read one slug from a settings payload.
	 *
	 * @param mixed  $settings Settings array.
	 * @param string $key      archive_slug or single_slug.
	 * @return string
	 */
	private static function slug_from_settings( $settings, $key ) {
		$fallback = self::defaults()[ $key ];

		if ( ! is_array( $settings ) || ! isset( $settings[ $key ] ) ) {
			return $fallback;
		}

		return self::sanitize_slug( $settings[ $key ], $fallback );
	}

	/**
	 * Permalink front path, such as "blog/", without a leading slash.
	 *
	 * @return string
	 */
	private static function permalink_front() {
		global $wp_rewrite;

		if ( ! isset( $wp_rewrite ) || ! $wp_rewrite instanceof \WP_Rewrite ) {
			return '';
		}

		return ltrim( (string) $wp_rewrite->front, '/' );
	}

	/**
	 * Whether the site permalink structure uses a trailing slash.
	 *
	 * @return bool
	 */
	private static function uses_trailing_slashes() {
		global $wp_rewrite;

		if ( ! isset( $wp_rewrite ) || ! $wp_rewrite instanceof \WP_Rewrite ) {
			return true;
		}

		return (bool) $wp_rewrite->use_trailing_slashes;
	}

	/**
	 * Build the preview URL for a slug.
	 *
	 * @param string $slug   Public slug.
	 * @param string $sample Optional path segment after the slug.
	 * @return string
	 */
	private static function preview_url( $slug, $sample = '' ) {
		$slug = self::sanitize_slug( $slug, '' );

		if ( '' === $slug ) {
			$slug = '' === $sample ? self::defaults()['archive_slug'] : self::defaults()['single_slug'];
		}

		$path = self::permalink_front() . $slug . '/';

		if ( '' !== $sample ) {
			$path .= trim( $sample, '/' ) . '/';
		}

		$url = home_url( $path );

		if ( ! self::uses_trailing_slashes() ) {
			return untrailingslashit( $url );
		}

		return user_trailingslashit( $url );
	}
}
