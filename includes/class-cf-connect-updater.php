<?php
/**
 * Standalone plugin updater for updates.wenpai.net.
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
	 * Update metadata endpoint.
	 *
	 * @var string
	 */
	const METADATA_URL = 'https://updates.wenpai.net/v1/plugins/cyberforums-connect.json';

	/**
	 * Transient cache key.
	 *
	 * @var string
	 */
	const TRANSIENT_KEY = 'cf_connect_update_metadata';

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
	 * Register WordPress update hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_filter( 'update_plugins_updates.wenpai.net', array( $this, 'check_update' ), 10, 4 );
		add_filter( 'plugins_api', array( $this, 'plugin_info' ), 10, 3 );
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

		$host = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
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
	 * Fetch and cache remote update metadata.
	 *
	 * @param bool $force_refresh Bypass cache when true.
	 * @return array|null
	 */
	public function get_remote_metadata( $force_refresh = false ) {
		if ( ! $force_refresh ) {
			$cached = get_transient( self::TRANSIENT_KEY );
			if ( is_array( $cached ) ) {
				return ! empty( $cached['_error'] ) ? null : $cached;
			}
		}

		$endpoint = apply_filters( 'cf_connect_updater_endpoint', self::METADATA_URL );
		$endpoint = Cyberforums_Connect_Settings::validate_public_https_url( (string) $endpoint, '' );
		if ( '' === $endpoint ) {
			return null;
		}

		$response = wp_safe_remote_get(
			$endpoint,
			array(
				'timeout'     => 5,
				'redirection' => 0,
				'headers'     => array(
					'Accept' => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			set_transient( self::TRANSIENT_KEY, array( '_error' => true ), 900 );
			return null;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status ) {
			set_transient( self::TRANSIENT_KEY, array( '_error' => true ), 900 );
			return null;
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( (string) $body, true );
		if ( ! is_array( $data ) || empty( $data['version'] ) || empty( $data['package'] ) ) {
			set_transient( self::TRANSIENT_KEY, array( '_error' => true ), 900 );
			return null;
		}

		if ( ! self::is_allowed_package_url( (string) $data['package'] ) ) {
			set_transient( self::TRANSIENT_KEY, array( '_error' => true ), 900 );
			return null;
		}

		set_transient( self::TRANSIENT_KEY, $data, 6 * HOUR_IN_SECONDS );
		return $data;
	}

	/**
	 * Respond to WordPress `update_plugins_updates.wenpai.net` filter.
	 *
	 * @param array|false $update      Existing update data.
	 * @param array       $plugin_data Plugin headers.
	 * @param string      $plugin_file Plugin basename.
	 * @param array       $locales     Installed locales.
	 * @return array|false
	 */
	public function check_update( $update, $plugin_data, $plugin_file, $locales = array() ) {
		if ( $plugin_file !== $this->basename ) {
			return $update;
		}

		$remote = $this->get_remote_metadata();
		if ( ! is_array( $remote ) ) {
			return $update;
		}

		$remote_version = sanitize_text_field( (string) $remote['version'] );
		$package_url    = (string) $remote['package'];

		if ( ! self::is_allowed_package_url( $package_url ) ) {
			return $update;
		}

		if ( ! version_compare( $remote_version, $this->version, '>' ) ) {
			return $update;
		}

		return array(
			'slug'    => self::SLUG,
			'version' => $remote_version,
			'url'     => isset( $remote['url'] ) ? esc_url_raw( (string) $remote['url'] ) : 'https://meta.cyberforums.com/',
			'package' => esc_url_raw( $package_url ),
			'tested'  => isset( $remote['tested'] ) ? sanitize_text_field( (string) $remote['tested'] ) : '',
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

		$remote = $this->get_remote_metadata();
		if ( ! is_array( $remote ) ) {
			return $result;
		}

		$package_url = (string) $remote['package'];
		if ( ! self::is_allowed_package_url( $package_url ) ) {
			return $result;
		}

		$info                = new stdClass();
		$info->name          = 'Cyberforums Connect';
		$info->slug          = self::SLUG;
		$info->version       = sanitize_text_field( (string) $remote['version'] );
		$info->author        = 'WenPai / Cyberforums';
		$info->homepage      = isset( $remote['url'] ) ? esc_url_raw( (string) $remote['url'] ) : 'https://meta.cyberforums.com/';
		$info->requires      = isset( $remote['requires'] ) ? sanitize_text_field( (string) $remote['requires'] ) : '6.0';
		$info->tested        = isset( $remote['tested'] ) ? sanitize_text_field( (string) $remote['tested'] ) : '';
		$info->requires_php  = isset( $remote['requires_php'] ) ? sanitize_text_field( (string) $remote['requires_php'] ) : '7.4';
		$info->download_link = esc_url_raw( $package_url );
		$info->sections      = array(
			'description' => isset( $remote['description'] ) ? wp_kses_post( (string) $remote['description'] ) : '将 WordPress 站点与赛博论坛（Discourse）标准化对接。',
			'changelog'   => isset( $remote['changelog'] ) ? wp_kses_post( (string) $remote['changelog'] ) : '',
		);

		return $info;
	}
}
