<?php
/**
 * Standalone plugin updater for updates.wenpai.net.
 *
 * Thin adapter delegating runtime update checks, plugin modal metadata, and
 * package integrity verification to `\WenPai\PluginCore\Updater\UpdaterClient`
 * while preserving the `Cyberforums_Connect_Updater` class signature, render
 * context guard, and offline test compatibility.
 *
 * @package CyberforumsConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thin adapter wrapping `WenPai\PluginCore\Updater\UpdaterClient`.
 */
class Cyberforums_Connect_Updater {

	const SLUG               = 'cyberforums-connect';
	const API_URL            = 'https://updates.wenpai.net/api/v1';
	const HOME_URL           = 'https://meta.cyberforums.com/';
	const METADATA_URL       = 'https://updates.wenpai.net/api/v1/plugins/cyberforums-connect/info';
	const TRANSIENT_KEY      = 'cf_connect_update_metadata';
	const HTTP_TIMEOUT       = 5;
	const NEGATIVE_CACHE_TTL = 900;

	/**
	 * Allowed package download hosts.
	 *
	 * @var array<int, string>
	 */
	const ALLOWED_PACKAGE_HOSTS = array(
		'downloads.feicode.com',
		'updates.wenpai.net',
	);

	/** @var string */
	private $plugin_file;

	/** @var string */
	private $basename;

	/** @var string */
	private $version;

	/** @var \WenPai\PluginCore\Updater\UpdaterClient|null */
	private $client = null;

	/** @var bool */
	private $hooks_registered = false;

	/**
	 * Constructor.
	 *
	 * @param string $plugin_file Main plugin file path.
	 * @param string $version     Current plugin version.
	 */
	public function __construct( $plugin_file, $version ) {
		$this->plugin_file = $plugin_file;
		$this->basename    = plugin_basename( $plugin_file );
		$this->version     = $version;

		$this->ensure_core_loaded();
		$this->client = $this->build_core_client();
	}

	/**
	 * Return the underlying PluginCore UpdaterClient when booted.
	 *
	 * @return \WenPai\PluginCore\Updater\UpdaterClient|null
	 */
	public function get_client() {
		if ( null === $this->client ) {
			$this->client = $this->build_core_client();
		}
		return $this->client;
	}

	/**
	 * Whether standalone update filters are registered.
	 *
	 * @return bool
	 */
	public function is_registered() {
		return $this->hooks_registered;
	}

	/**
	 * Check whether centralized updater takeover is active.
	 *
	 * @return bool
	 */
	public function is_overridden() {
		if ( ! function_exists( 'apply_filters' ) ) {
			return false;
		}
		if ( (bool) apply_filters( 'cf_connect_updater_override', false, self::SLUG, $this->basename ) ) {
			return true;
		}
		if ( (bool) apply_filters( 'cyberforums_connect_updater_override', false, self::SLUG, $this->basename ) ) {
			return true;
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai updater takeover hook.
		return (bool) apply_filters( 'wenpai_updater_override', false, self::SLUG, $this->basename );
	}

	/**
	 * Detect whether execution is currently inside `admin_init` or ordinary page rendering,
	 * where synchronous outbound HTTP requests are strictly forbidden.
	 *
	 * @return bool
	 */
	public function is_blocking_render_context() {
		$doing_cron = function_exists( 'wp_doing_cron' ) && wp_doing_cron();
		if ( $doing_cron ) {
			return false;
		}
		if ( function_exists( 'doing_action' ) ) {
			foreach ( array( 'admin_init', 'admin_menu', 'admin_notices', 'admin_head', 'wp_head', 'template_redirect', 'the_content' ) as $hook ) {
				if ( doing_action( $hook ) ) {
					return true;
				}
			}
		}
		if ( function_exists( 'did_action' ) && did_action( 'template_redirect' ) > 0 ) {
			return true;
		}
		return false;
	}

	/**
	 * Register WordPress standard passive update filter hooks (never `admin_init`).
	 *
	 * @return void
	 */
	public function init() {
		if ( $this->is_overridden() ) {
			$this->hooks_registered = false;
			return;
		}
		add_filter( 'update_plugins_updates.wenpai.net', array( $this, 'check_update' ), 10, 4 );
		add_filter( 'plugins_api', array( $this, 'plugin_info' ), 20, 3 );

		$client = $this->get_client();
		if ( null !== $client ) {
			$guard = $client->get_integrity_guard();
			add_filter( 'upgrader_pre_download', array( $guard, 'enforce_pre_download' ), 1, 4 );
			add_filter( 'upgrader_pre_download', array( $guard, 'verify_final_download' ), PHP_INT_MAX, 4 );
			if ( function_exists( 'add_action' ) ) {
				add_action( 'upgrader_process_complete', array( $client, 'on_upgrader_complete' ), 10, 2 );
			}
		}

		$this->hooks_registered = true;
	}

	/**
	 * Validate package download URL against strict HTTPS host allowlist.
	 *
	 * @param string $url Package URL.
	 * @return bool
	 */
	public static function is_allowed_package_url( $url ) {
		if ( ! is_string( $url ) ) {
			return false;
		}
		$url = trim( $url );
		if ( '' === $url ) {
			return false;
		}

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) ) {
			return false;
		}

		$scheme = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		if ( 'https' !== $scheme ) {
			return false;
		}

		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}

		$host = isset( $parts['host'] ) ? rtrim( strtolower( (string) $parts['host'] ), '.' ) : '';
		if ( ! in_array( $host, self::ALLOWED_PACKAGE_HOSTS, true ) ) {
			return false;
		}

		if ( isset( $parts['port'] ) && 443 !== (int) $parts['port'] ) {
			return false;
		}

		return true;
	}

	/**
	 * Respond to WordPress update checks for `Update URI: https://updates.wenpai.net`.
	 *
	 * @param array|object|false $update      Existing update payload.
	 * @param array              $plugin_data Plugin header data.
	 * @param string             $plugin_file Plugin basename.
	 * @param array              $locales     Installed locales.
	 * @return array|object|false
	 */
	public function check_update( $update, $plugin_data, $plugin_file, $locales = array() ) {
		if ( $plugin_file !== $this->basename ) {
			return $update;
		}
		if ( is_array( $update ) || is_object( $update ) ) {
			return $update;
		}
		if ( $this->is_overridden() || $this->is_blocking_render_context() ) {
			return $update;
		}

		$client = $this->get_client();
		if ( null !== $client ) {
			$data = is_array( $plugin_data ) ? $plugin_data : array();
			if ( ! isset( $data['Version'] ) ) {
				$data['Version'] = $this->version;
			}
			$res = $client->check_update( $update, $data, (string) $plugin_file, is_array( $locales ) ? $locales : array() );
			if ( is_object( $res ) && ! empty( $res->package ) && ! self::is_allowed_package_url( (string) $res->package ) ) {
				return $update;
			}
			return $res;
		}

		$meta = $this->fetch_legacy_metadata();
		if ( empty( $meta ) || empty( $meta['version'] ) || empty( $meta['package'] ) ) {
			return $update;
		}

		if ( ! self::is_allowed_package_url( $meta['package'] ) ) {
			return $update;
		}

		if ( ! version_compare( $meta['version'], $this->version, '>' ) ) {
			return $update;
		}

		return array(
			'slug'         => self::SLUG,
			'version'      => $meta['version'],
			'url'          => ! empty( $meta['url'] ) ? $meta['url'] : self::HOME_URL,
			'package'      => $meta['package'],
			'tested'       => ! empty( $meta['tested'] ) ? $meta['tested'] : '',
			'requires_php' => ! empty( $meta['requires_php'] ) ? $meta['requires_php'] : '7.4',
		);
	}

	/**
	 * Provide plugin details modal metadata when requested via plugins_api.
	 *
	 * @param false|object|array $result Current result.
	 * @param string             $action API action.
	 * @param object             $args   Request arguments.
	 * @return false|object|array
	 */
	public function plugin_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}
		if ( is_object( $result ) || is_array( $result ) ) {
			return $result;
		}
		if ( $this->is_overridden() ) {
			return $result;
		}

		$client = $this->get_client();
		if ( null !== $client ) {
			return $client->plugin_info( $result, (string) $action, $args );
		}

		$meta = $this->fetch_legacy_metadata();
		if ( empty( $meta ) || empty( $meta['version'] ) ) {
			return $result;
		}

		$info                = new stdClass();
		$info->name          = ! empty( $meta['name'] ) ? $meta['name'] : 'Cyberforums Connect';
		$info->slug          = self::SLUG;
		$info->version       = $meta['version'];
		$info->author        = ! empty( $meta['author'] ) ? $meta['author'] : '<a href="https://meta.cyberforums.com/">WenPai / Cyberforums</a>';
		$info->homepage      = ! empty( $meta['url'] ) ? $meta['url'] : self::HOME_URL;
		$info->tested        = ! empty( $meta['tested'] ) ? $meta['tested'] : '';
		$info->requires_php  = ! empty( $meta['requires_php'] ) ? $meta['requires_php'] : '7.4';
		$info->download_link = ( ! empty( $meta['package'] ) && self::is_allowed_package_url( $meta['package'] ) ) ? $meta['package'] : '';
		$info->sections      = array(
			'description' => ! empty( $meta['description'] ) ? wp_kses_post( $meta['description'] ) : '将 WordPress 站点与赛博论坛标准化对接。',
			'changelog'   => ! empty( $meta['changelog'] ) ? wp_kses_post( $meta['changelog'] ) : '',
		);

		return $info;
	}

	private function ensure_core_loaded() {
		if ( class_exists( '\WenPai\PluginCore\Updater\UpdaterClient' ) ) {
			return;
		}
		$core_loader = dirname( __DIR__ ) . '/lib/wenpai-admin-ui/core/load.php';
		if ( is_readable( $core_loader ) ) {
			require_once $core_loader;
		}
	}

	private function build_core_client() {
		if ( ! class_exists( '\WenPai\PluginCore\Updater\UpdaterClient' ) ) {
			return null;
		}
		$options = array(
			'slug'            => self::SLUG,
			'home_url'        => self::HOME_URL,
			'api_url'         => self::API_URL,
			'override_filter' => 'cf_connect_updater_override',
		);
		if ( defined( 'CF_CONNECT_DIR' ) ) {
			$options['plugins_root'] = dirname( rtrim( (string) CF_CONNECT_DIR, '/\\' ) );
		}
		return new \WenPai\PluginCore\Updater\UpdaterClient( $this->basename, $this->version, $options );
	}

	/**
	 * Fallback metadata fetch used only when PluginCore has not booted (legacy offline tests).
	 *
	 * @return array<string, mixed>
	 */
	private function fetch_legacy_metadata() {
		$cached = get_transient( self::TRANSIENT_KEY );
		if ( is_array( $cached ) ) {
			return isset( $cached['__negative'] ) ? array() : $cached;
		}

		$response = wp_safe_remote_get(
			self::METADATA_URL,
			array(
				'timeout'            => self::HTTP_TIMEOUT,
				'redirection'        => 0,
				'reject_unsafe_urls' => true,
				'headers'            => array(
					'Accept' => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			set_transient( self::TRANSIENT_KEY, array( '__negative' => 1 ), self::NEGATIVE_CACHE_TTL );
			return array();
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			set_transient( self::TRANSIENT_KEY, array( '__negative' => 1 ), self::NEGATIVE_CACHE_TTL );
			return array();
		}

		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $decoded ) || empty( $decoded['version'] ) ) {
			set_transient( self::TRANSIENT_KEY, array( '__negative' => 1 ), self::NEGATIVE_CACHE_TTL );
			return array();
		}

		$package = ! empty( $decoded['package'] )
			? (string) $decoded['package']
			: ( ! empty( $decoded['download_link'] ) ? (string) $decoded['download_link'] : '' );

		if ( '' === $package || ! self::is_allowed_package_url( $package ) ) {
			set_transient( self::TRANSIENT_KEY, array( '__negative' => 1 ), self::NEGATIVE_CACHE_TTL );
			return array();
		}

		$url = ! empty( $decoded['url'] )
			? (string) $decoded['url']
			: ( ! empty( $decoded['homepage'] ) ? (string) $decoded['homepage'] : self::HOME_URL );

		$sections    = isset( $decoded['sections'] ) && is_array( $decoded['sections'] ) ? $decoded['sections'] : array();
		$description = ! empty( $decoded['description'] )
			? (string) $decoded['description']
			: ( ! empty( $sections['description'] ) ? (string) $sections['description'] : '' );
		$changelog   = ! empty( $decoded['changelog'] )
			? (string) $decoded['changelog']
			: ( ! empty( $sections['changelog'] ) ? (string) $sections['changelog'] : '' );

		$clean = array(
			'name'         => ! empty( $decoded['name'] ) ? sanitize_text_field( (string) $decoded['name'] ) : 'Cyberforums Connect',
			'version'      => sanitize_text_field( (string) $decoded['version'] ),
			'url'          => esc_url_raw( $url ),
			'package'      => esc_url_raw( $package ),
			'tested'       => ! empty( $decoded['tested'] ) ? sanitize_text_field( (string) $decoded['tested'] ) : '',
			'requires_php' => ! empty( $decoded['requires_php'] ) ? sanitize_text_field( (string) $decoded['requires_php'] ) : '7.4',
			'author'       => ! empty( $decoded['author'] ) ? (string) $decoded['author'] : '',
			'description'  => $description,
			'changelog'    => $changelog,
		);

		set_transient( self::TRANSIENT_KEY, $clean, 6 * HOUR_IN_SECONDS );
		return $clean;
	}
}
