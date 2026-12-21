<?php
/**
 * Standalone plugin updater for updates.wenpai.net.
 *
 * Strictly passive: never attaches to `admin_init` or ordinary page rendering,
 * yields to `wenpai_updater_override` / upstream payloads, enforces a 5s short
 * timeout and 15-minute negative cache, and blocks synchronous outbound HTTP
 * if WordPress triggers update checks inside `admin_init` or template render.
 *
 * @package CyberforumsConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Self-contained updater without external updater libraries.
 */
class Cyberforums_Connect_Updater {

	/**
	 * Plugin slug.
	 *
	 * @var string
	 */
	const SLUG = 'cyberforums-connect';

	/**
	 * Update metadata endpoint on WenPai Cloud Bridge.
	 *
	 * @var string
	 */
	const METADATA_URL = 'https://updates.wenpai.net/api/v1/plugins/cyberforums-connect/info';

	/**
	 * Transient cache key.
	 *
	 * @var string
	 */
	const TRANSIENT_KEY = 'cf_connect_update_metadata';

	/**
	 * Outbound HTTP timeout in seconds.
	 *
	 * @var int
	 */
	const HTTP_TIMEOUT = 5;

	/**
	 * Negative cache duration in seconds (15 minutes).
	 *
	 * @var int
	 */
	const NEGATIVE_CACHE_TTL = 900;

	/**
	 * Allowed package download hosts.
	 *
	 * @var array
	 */
	const ALLOWED_PACKAGE_HOSTS = array(
		'downloads.feicode.com',
		'updates.wenpai.net',
	);

	/**
	 * Main plugin file path.
	 *
	 * @var string
	 */
	private $plugin_file;

	/**
	 * Plugin basename.
	 *
	 * @var string
	 */
	private $basename;

	/**
	 * Current installed plugin version.
	 *
	 * @var string
	 */
	private $version;

	/**
	 * Whether WordPress update filters were registered by this instance.
	 *
	 * @var bool
	 */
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
	 * Check whether centralized updater takeover (`wenpai_updater_override`) is active.
	 *
	 * @return bool
	 */
	public function is_overridden() {
		if ( ! function_exists( 'apply_filters' ) ) {
			return false;
		}
		if ( (bool) apply_filters( 'cf_connect_updater_override', false, self::SLUG ) ) {
			return true;
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai updater takeover hook.
		return (bool) apply_filters( 'wenpai_updater_override', false, self::SLUG );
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

		$path = isset( $parts['path'] ) ? trim( (string) $parts['path'] ) : '';
		if ( '' === $path || '/' === $path ) {
			return false;
		}

		return true;
	}

	/**
	 * Read cached metadata from transient without making any network request.
	 *
	 * @return array|null|false Cached array on positive hit, null on negative cache hit, false on cache miss.
	 */
	public function get_cached_metadata() {
		$cached = get_transient( self::TRANSIENT_KEY );
		if ( ! is_array( $cached ) ) {
			return false;
		}
		return ! empty( $cached['_error'] ) ? null : $cached;
	}

	/**
	 * Fetch and cache remote update metadata.
	 *
	 * @param bool $force_refresh Bypass cache when true.
	 * @return array|null
	 */
	public function get_remote_metadata( $force_refresh = false ) {
		if ( $this->is_overridden() ) {
			return null;
		}

		if ( ! $force_refresh ) {
			$cached = $this->get_cached_metadata();
			if ( false !== $cached ) {
				return $cached;
			}
		}

		if ( $this->is_blocking_render_context() ) {
			return null;
		}

		$endpoint = apply_filters( 'cf_connect_updater_endpoint', self::METADATA_URL );
		$endpoint = Cyberforums_Connect_Settings::validate_public_https_url( (string) $endpoint, '' );
		if ( '' === $endpoint ) {
			return null;
		}

		$response = wp_safe_remote_get(
			$endpoint,
			array(
				'timeout'     => self::HTTP_TIMEOUT,
				'redirection' => 0,
				'headers'     => array(
					'Accept' => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			set_transient( self::TRANSIENT_KEY, array( '_error' => true ), self::NEGATIVE_CACHE_TTL );
			return null;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status ) {
			set_transient( self::TRANSIENT_KEY, array( '_error' => true ), self::NEGATIVE_CACHE_TTL );
			return null;
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( (string) $body, true );
		if ( ! is_array( $data ) || empty( $data['version'] ) ) {
			set_transient( self::TRANSIENT_KEY, array( '_error' => true ), self::NEGATIVE_CACHE_TTL );
			return null;
		}

		$package_url = '';
		if ( ! empty( $data['package'] ) && is_string( $data['package'] ) ) {
			$package_url = $data['package'];
		} elseif ( ! empty( $data['download_link'] ) && is_string( $data['download_link'] ) ) {
			$package_url     = $data['download_link'];
			$data['package'] = $package_url;
		}

		if ( '' === $package_url || ! self::is_allowed_package_url( $package_url ) ) {
			set_transient( self::TRANSIENT_KEY, array( '_error' => true ), self::NEGATIVE_CACHE_TTL );
			return null;
		}

		$positive_ttl = 6 * ( defined( 'HOUR_IN_SECONDS' ) ? HOUR_IN_SECONDS : 3600 );
		set_transient( self::TRANSIENT_KEY, $data, $positive_ttl );
		return $data;
	}

	/**
	 * Respond to WordPress `update_plugins_updates.wenpai.net` filter.
	 *
	 * @param array|object|false $update      Existing update data.
	 * @param array              $plugin_data Plugin headers.
	 * @param string             $plugin_file Plugin basename.
	 * @param array              $locales     Installed locales.
	 * @return array|object|false
	 */
	public function check_update( $update, $plugin_data, $plugin_file, $locales = array() ) {
		unset( $plugin_data, $locales );

		if ( $plugin_file !== $this->basename ) {
			return $update;
		}

		if ( is_array( $update ) || is_object( $update ) || $this->is_overridden() ) {
			return $update;
		}

		$remote = $this->get_remote_metadata();
		if ( ! is_array( $remote ) ) {
			return $update;
		}

		$remote_version = sanitize_text_field( (string) $remote['version'] );
		$package_url    = isset( $remote['package'] ) ? (string) $remote['package'] : '';

		if ( ! self::is_allowed_package_url( $package_url ) ) {
			return $update;
		}

		if ( ! version_compare( $remote_version, $this->version, '>' ) ) {
			return $update;
		}

		$homepage = 'https://meta.cyberforums.com/';
		if ( ! empty( $remote['url'] ) ) {
			$homepage = esc_url_raw( (string) $remote['url'] );
		} elseif ( ! empty( $remote['homepage'] ) ) {
			$homepage = esc_url_raw( (string) $remote['homepage'] );
		}

		return array(
			'slug'         => self::SLUG,
			'plugin'       => $this->basename,
			'version'      => $remote_version,
			'new_version'  => $remote_version,
			'url'          => '' !== $homepage ? $homepage : 'https://meta.cyberforums.com/',
			'package'      => esc_url_raw( $package_url ),
			'tested'       => isset( $remote['tested'] ) ? sanitize_text_field( (string) $remote['tested'] ) : '',
			'requires_php' => isset( $remote['requires_php'] ) ? sanitize_text_field( (string) $remote['requires_php'] ) : '7.4',
		);
	}

	/**
	 * Provide plugin details modal data via `plugins_api`.
	 *
	 * @param false|object|array $result Existing result.
	 * @param string             $action API action.
	 * @param object             $args   Request args.
	 * @return false|object|array
	 */
	public function plugin_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action ) {
			return $result;
		}

		if ( ! is_object( $args ) || empty( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}

		if ( is_object( $result ) || is_array( $result ) || $this->is_overridden() ) {
			return $result;
		}

		$remote = $this->get_remote_metadata();
		if ( ! is_array( $remote ) ) {
			return $result;
		}

		$package_url = isset( $remote['package'] ) ? (string) $remote['package'] : '';
		if ( ! self::is_allowed_package_url( $package_url ) ) {
			return $result;
		}

		$homepage = 'https://meta.cyberforums.com/';
		if ( ! empty( $remote['url'] ) ) {
			$homepage = esc_url_raw( (string) $remote['url'] );
		} elseif ( ! empty( $remote['homepage'] ) ) {
			$homepage = esc_url_raw( (string) $remote['homepage'] );
		}

		$raw_sections = isset( $remote['sections'] ) && is_array( $remote['sections'] ) ? $remote['sections'] : array();
		$desc_raw     = isset( $raw_sections['description'] )
			? (string) $raw_sections['description']
			: ( isset( $remote['description'] ) ? (string) $remote['description'] : '将 WordPress 站点与赛博论坛（Discourse）标准化对接。' );
		$change_raw   = isset( $raw_sections['changelog'] )
			? (string) $raw_sections['changelog']
			: ( isset( $remote['changelog'] ) ? (string) $remote['changelog'] : '' );

		$info                = new stdClass();
		$info->name          = isset( $remote['name'] ) && '' !== trim( (string) $remote['name'] )
			? sanitize_text_field( (string) $remote['name'] )
			: 'Cyberforums Connect';
		$info->slug          = self::SLUG;
		$info->version       = sanitize_text_field( (string) $remote['version'] );
		$info->author        = 'WenPai / Cyberforums';
		$info->homepage      = '' !== $homepage ? $homepage : 'https://meta.cyberforums.com/';
		$info->requires      = isset( $remote['requires'] ) ? sanitize_text_field( (string) $remote['requires'] ) : '6.0';
		$info->tested        = isset( $remote['tested'] ) ? sanitize_text_field( (string) $remote['tested'] ) : '';
		$info->requires_php  = isset( $remote['requires_php'] ) ? sanitize_text_field( (string) $remote['requires_php'] ) : '7.4';
		$info->download_link = esc_url_raw( $package_url );
		$info->sections      = array(
			'description' => wp_kses_post( $desc_raw ),
			'changelog'   => wp_kses_post( $change_raw ),
		);
		$info->external      = true;

		return $info;
	}
}
