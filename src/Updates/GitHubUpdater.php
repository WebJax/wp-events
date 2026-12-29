<?php
/**
 * Update WP Events from GitHub Releases.
 *
 * @package WPEvents
 */

namespace WPEvents\Updates;

use WPEvents\Admin\Settings;

/**
 * Lets WordPress update this plugin from GitHub Releases.
 *
 * Checks happen when an admin clicks "Tjek for opdatering" on the Plugins
 * screen or on Events → Settings → Opdater plugin. The result is cached and
 * injected into WordPress' update list so the normal upgrade screen can
 * download the release zip.
 *
 * Private repositories use the API key saved under Opdater plugin.
 * The key is sent to api.github.com and to this repository's release downloads.
 */
class GitHubUpdater {

	/**
	 * Transient that stores the latest release payload.
	 *
	 * @var string
	 */
	const TRANSIENT_KEY = 'wpevents_github_release';

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	const ENDPOINT_NAMESPACE = 'wp-events/v1';

	/**
	 * REST route.
	 *
	 * @var string
	 */
	const ENDPOINT_ROUTE = '/github-release';

	/**
	 * admin-post action for the update check.
	 *
	 * @var string
	 */
	const ADMIN_ACTION = 'wpevents_github_check';

	/**
	 * GitHub owner/repo.
	 *
	 * @var string
	 */
	const GITHUB_REPO = 'WebJax/wp-events';

	/**
	 * Plugin basename, e.g. wp-events/wp-events.php.
	 *
	 * @var string
	 */
	private $plugin_basename;

	/**
	 * Plugin folder name.
	 *
	 * @var string
	 */
	private $plugin_folder;

	/**
	 * Last GitHub HTTP status from the release lookup.
	 *
	 * @var int
	 */
	private $last_github_status = 0;

	/**
	 * @param string $plugin_file Main plugin file.
	 */
	public function __construct( $plugin_file ) {
		$this->plugin_basename = plugin_basename( $plugin_file );
		$this->plugin_folder   = dirname( $this->plugin_basename );
	}

	/**
	 * Wire update hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'plugin_action_links_' . $this->plugin_basename, array( $this, 'add_action_link' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_' . self::ADMIN_ACTION, array( $this, 'handle_admin_check' ) );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'inject_update' ) );
		add_filter( 'plugins_api', array( $this, 'plugin_popup_info' ), 20, 3 );
		add_filter( 'upgrader_source_selection', array( $this, 'fix_source_folder' ), 10, 4 );
		add_filter( 'http_request_args', array( $this, 'authenticate_github_download' ), 10, 2 );
	}

	/**
	 * Register the REST check route.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::ENDPOINT_NAMESPACE,
			self::ENDPOINT_ROUTE,
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'check_for_update' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			)
		);
	}

	/**
	 * REST permission check.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function check_permissions( $request ) {
		unset( $request );

		if ( ! current_user_can( 'update_plugins' ) ) {
			return new \WP_Error(
				'rest_forbidden',
				__( 'Du har ikke tilladelse til at opdatere plugins.', 'wp-events' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Add a Plugins-screen check link.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public function add_action_link( $links ) {
		if ( ! current_user_can( 'update_plugins' ) ) {
			return $links;
		}

		$links['wpevents_github_check'] = sprintf(
			'<a href="#" class="wpevents-github-check">%s</a>',
			esc_html__( 'Tjek for opdatering', 'wp-events' )
		);

		return $links;
	}

	/**
	 * Script for the Plugins screen and the settings update tab.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		$on_plugins  = ( 'plugins.php' === $hook );
		$on_settings = ( 'event_page_' . Settings::PAGE_SLUG === $hook );

		if ( ( ! $on_plugins && ! $on_settings ) || ! current_user_can( 'update_plugins' ) ) {
			return;
		}

		$script_path = WPEVENTS_PLUGIN_DIR . 'assets/github-updater.js';
		$version     = file_exists( $script_path ) ? (string) filemtime( $script_path ) : WPEVENTS_VERSION;

		wp_enqueue_script(
			'wpevents-github-updater',
			WPEVENTS_PLUGIN_URL . 'assets/github-updater.js',
			array(),
			$version,
			true
		);

		wp_localize_script(
			'wpevents-github-updater',
			'wpeventsGitHubUpdater',
			array(
				'ajaxUrl'  => admin_url( 'admin-post.php' ),
				'action'   => self::ADMIN_ACTION,
				'nonce'    => wp_create_nonce( self::ADMIN_ACTION ),
				'checking' => __( 'Tjekker…', 'wp-events' ),
				'error'    => __( 'Der opstod en fejl under tjek af opdatering.', 'wp-events' ),
				'upToDate' => __( 'Du har den nyeste version (%old%).', 'wp-events' ),
				'confirm'  => __( 'Version %new% er tilgængelig (du har %old%). Vil du opdatere nu?', 'wp-events' ),
			)
		);
	}

	/**
	 * Plugins screen and settings check. Uses the wp-admin auth cookie.
	 *
	 * @return void
	 */
	public function handle_admin_check() {
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';

		if ( ! current_user_can( 'update_plugins' ) || ! wp_verify_nonce( $nonce, self::ADMIN_ACTION ) ) {
			wp_send_json(
				array(
					'message' => __( 'Du har ikke tilladelse til at opdatere plugins.', 'wp-events' ),
				),
				403
			);
		}

		$result = $this->check_for_update( new \WP_REST_Request( 'POST' ) );

		if ( $result instanceof \WP_Error ) {
			$data   = $result->get_error_data();
			$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 500;

			wp_send_json(
				array(
					'message' => $result->get_error_message(),
				),
				$status
			);
		}

		wp_send_json( $result->get_data() );
	}

	/**
	 * Fetch the latest GitHub release and tell the admin whether to upgrade.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function check_for_update( $request ) {
		unset( $request );

		$release = $this->fetch_latest_release();

		if ( null === $release ) {
			$message = __( 'Kunne ikke hente seneste release fra GitHub.', 'wp-events' );

			if ( '' === $this->github_token() ) {
				$message = __( 'Der mangler en GitHub API-nøgle. Gem en nøgle under Events → Indstillinger → Opdater plugin.', 'wp-events' );
			} elseif ( 401 === $this->last_github_status ) {
				$message = __( 'GitHub afviste API-nøglen. Gem en ny nøgle under Events → Indstillinger → Opdater plugin.', 'wp-events' );
			}

			return new \WP_Error(
				'wpevents_github_release',
				$message,
				array( 'status' => 502 )
			);
		}

		set_transient( self::TRANSIENT_KEY, $release, WEEK_IN_SECONDS );
		$this->refresh_update_transient();

		if ( version_compare( WPEVENTS_VERSION, $release['version'], '<' ) ) {
			$upgrade_url = add_query_arg(
				array(
					'action'   => 'upgrade-plugin',
					'plugin'   => $this->plugin_basename,
					'_wpnonce' => wp_create_nonce( 'upgrade-plugin_' . $this->plugin_basename ),
				),
				self_admin_url( 'update.php' )
			);

			return new \WP_REST_Response(
				array(
					'update'      => true,
					'version'     => $release['version'],
					'current'     => WPEVENTS_VERSION,
					'upgrade_url' => $upgrade_url,
				)
			);
		}

		return new \WP_REST_Response(
			array(
				'update'  => false,
				'current' => WPEVENTS_VERSION,
			)
		);
	}

	/**
	 * Add or remove this plugin in WordPress' update list from the cached release.
	 *
	 * @param mixed $transient Update transient.
	 * @return mixed
	 */
	public function inject_update( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}

		if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
			$transient->response = array();
		}

		$release = $this->get_cached_release();

		if ( $release && version_compare( WPEVENTS_VERSION, $release['version'], '<' ) ) {
			$transient->response[ $this->plugin_basename ] = (object) array(
				'slug'        => $this->plugin_folder,
				'plugin'      => $this->plugin_basename,
				'new_version' => $release['version'],
				'url'         => $release['url'],
				'package'     => $release['zip'],
			);
		} else {
			unset( $transient->response[ $this->plugin_basename ] );
		}

		return $transient;
	}

	/**
	 * Details popup for the cached release.
	 *
	 * @param mixed        $result API result.
	 * @param string       $action API action.
	 * @param object|array $args   Query args.
	 * @return mixed
	 */
	public function plugin_popup_info( $result, $action, $args ) {
		$slug = is_object( $args ) ? ( isset( $args->slug ) ? $args->slug : '' ) : ( isset( $args['slug'] ) ? $args['slug'] : '' );

		if ( 'plugin_information' !== $action || $this->plugin_folder !== $slug ) {
			return $result;
		}

		$release   = $this->get_cached_release();
		$changelog = 'Se ændringer på GitHub.';

		if ( $release && '' !== $release['changelog'] ) {
			$changelog = nl2br( esc_html( $release['changelog'] ) );
		}

		return (object) array(
			'name'          => 'WP Events',
			'slug'          => $this->plugin_folder,
			'version'       => $release ? $release['version'] : WPEVENTS_VERSION,
			'author'        => '<a href="https://dianalund.dk">Dianalund</a>',
			'homepage'      => 'https://github.com/' . self::GITHUB_REPO,
			'download_link' => $release ? $release['zip'] : '',
			'sections'      => array(
				'description' => 'Dette plugin kan opdateres fra GitHub Releases.',
				'changelog'   => $changelog,
			),
		);
	}

	/**
	 * GitHub zips extract into a folder like "WebJax-wp-events-abc123".
	 * Rename it to the installed plugin folder before WordPress copies it.
	 *
	 * @param string|\WP_Error $source        Unpacked source path.
	 * @param string           $remote_source Remote source path.
	 * @param object           $upgrader      Upgrader instance.
	 * @param array            $hook_extra    Extra hook data.
	 * @return string|\WP_Error
	 */
	public function fix_source_folder( $source, $remote_source, $upgrader, $hook_extra ) {
		unset( $upgrader );

		if ( $source instanceof \WP_Error ) {
			return $source;
		}

		if ( empty( $hook_extra['plugin'] ) || $this->plugin_basename !== $hook_extra['plugin'] ) {
			return $source;
		}

		global $wp_filesystem;

		$correct = trailingslashit( $remote_source ) . $this->plugin_folder . '/';

		if ( trailingslashit( $source ) === $correct ) {
			return $source;
		}

		if ( ! $wp_filesystem || ! $wp_filesystem->move( untrailingslashit( $source ), untrailingslashit( $correct ), true ) ) {
			return new \WP_Error(
				'wpevents_github_rename_failed',
				__( 'Kunne ikke omdøbe pluginmappen efter download.', 'wp-events' )
			);
		}

		if ( ! $wp_filesystem->exists( $correct . basename( $this->plugin_basename ) ) ) {
			return new \WP_Error(
				'wpevents_github_main_file_missing',
				__( 'Pluginets hovedfil blev ikke fundet i den downloadede ZIP.', 'wp-events' )
			);
		}

		return $correct;
	}

	/**
	 * Attach a token when WordPress downloads this private repository.
	 *
	 * GitHub answers with a redirect to a signed file URL on another host.
	 * The token must not follow that redirect, or the file host rejects it.
	 *
	 * @param array  $args Request args.
	 * @param string $url  Request URL.
	 * @return array
	 */
	public function authenticate_github_download( $args, $url ) {
		$token = $this->github_token();

		if ( '' === $token ) {
			return $args;
		}

		if ( ! isset( $args['headers'] ) || ! is_array( $args['headers'] ) ) {
			$args['headers'] = array();
		}

		if ( ! $this->is_our_github_url( $url ) ) {
			if ( ( isset( $args['headers']['Authorization'] ) ? $args['headers']['Authorization'] : '' ) === 'Bearer ' . $token ) {
				unset( $args['headers']['Authorization'] );
			}

			return $args;
		}

		$args['headers']['Authorization'] = 'Bearer ' . $token;

		if ( str_contains( $url, '/releases/assets/' ) ) {
			$args['headers']['Accept'] = 'application/octet-stream';
		}

		return $args;
	}

	/**
	 * Save WordPress' update list again so inject_update() can add or remove the row.
	 *
	 * @return void
	 */
	private function refresh_update_transient() {
		$current = get_site_transient( 'update_plugins' );

		if ( ! is_object( $current ) ) {
			$current               = new \stdClass();
			$current->last_checked = time();
			$current->checked      = array();
			$current->response     = array();
		}

		set_site_transient( 'update_plugins', $current );
	}

	/**
	 * Fetch the latest GitHub release.
	 *
	 * @return array{version:string,zip:string,url:string,changelog:string}|null
	 */
	private function fetch_latest_release() {
		$args = array(
			'timeout' => 15,
			'headers' => array(
				'Accept'     => 'application/vnd.github+json',
				'User-Agent' => 'WordPress/' . get_bloginfo( 'version' ) . '; ' . home_url( '/' ),
			),
		);

		$token = $this->github_token();

		if ( '' !== $token ) {
			$args['headers']['Authorization'] = 'Bearer ' . $token;
		}

		$response = wp_remote_get(
			'https://api.github.com/repos/' . self::GITHUB_REPO . '/releases/latest',
			$args
		);

		$this->last_github_status = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );

		if ( is_wp_error( $response ) || 200 !== $this->last_github_status ) {
			return null;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $data ) || empty( $data['tag_name'] ) || ! is_string( $data['tag_name'] ) ) {
			return null;
		}

		$version = ltrim( $data['tag_name'], 'vV' );

		if ( ! preg_match( '/^\d+\.\d+\.\d+/', $version ) ) {
			return null;
		}

		$zip = $this->release_zip_url( $data );

		if ( '' === $zip ) {
			return null;
		}

		return array(
			'version'   => $version,
			'zip'       => esc_url_raw( $zip ),
			'url'       => esc_url_raw( ( isset( $data['html_url'] ) && is_string( $data['html_url'] ) ) ? $data['html_url'] : '' ),
			'changelog' => isset( $data['body'] ) ? (string) $data['body'] : '',
		);
	}

	/**
	 * Prefer an uploaded .zip asset. Fall back to GitHub's generated zipball.
	 *
	 * Private repositories download through the asset API so the token is accepted.
	 *
	 * @param array $data Release payload.
	 * @return string
	 */
	private function release_zip_url( $data ) {
		if ( ! empty( $data['assets'] ) && is_array( $data['assets'] ) ) {
			foreach ( $data['assets'] as $asset ) {
				if ( ! is_array( $asset ) ) {
					continue;
				}

				$browser = isset( $asset['browser_download_url'] ) && is_string( $asset['browser_download_url'] ) ? $asset['browser_download_url'] : '';
				$api     = isset( $asset['url'] ) && is_string( $asset['url'] ) ? $asset['url'] : '';
				$name    = isset( $asset['name'] ) && is_string( $asset['name'] ) ? $asset['name'] : '';
				$is_zip  = str_ends_with( strtolower( $name ), '.zip' ) || str_ends_with( strtolower( $browser ), '.zip' );

				if ( ! $is_zip ) {
					continue;
				}

				if ( '' !== $this->github_token() && '' !== $api ) {
					return $api;
				}

				if ( '' !== $browser ) {
					return $browser;
				}
			}
		}

		if ( ! empty( $data['zipball_url'] ) && is_string( $data['zipball_url'] ) ) {
			return $data['zipball_url'];
		}

		return '';
	}

	/**
	 * Cached release payload.
	 *
	 * @return array{version:string,zip:string,url:string,changelog:string}|null
	 */
	private function get_cached_release() {
		$release = get_transient( self::TRANSIENT_KEY );

		if ( ! is_array( $release ) || ! isset( $release['version'], $release['zip'], $release['url'] ) ) {
			return null;
		}

		return array(
			'version'   => (string) $release['version'],
			'zip'       => (string) $release['zip'],
			'url'       => (string) $release['url'],
			'changelog' => isset( $release['changelog'] ) ? (string) $release['changelog'] : '',
		);
	}

	/**
	 * Stored GitHub API key.
	 *
	 * @return string
	 */
	private function github_token() {
		return Settings::get_github_token();
	}

	/**
	 * Whether a download URL belongs to this plugin repository.
	 *
	 * @param string $url Request URL.
	 * @return bool
	 */
	private function is_our_github_url( $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );

		if ( ! is_string( $host ) ) {
			return false;
		}

		$allowed = array( 'api.github.com', 'github.com', 'codeload.github.com' );

		if ( ! in_array( strtolower( $host ), $allowed, true ) ) {
			return false;
		}

		return str_contains( $url, self::GITHUB_REPO );
	}
}
