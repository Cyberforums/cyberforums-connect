<?php
/**
 * WenPai L0 suite baseline contracts for Cyberforums Connect.
 *
 * Implements:
 * 1. `wenpai_plugin_display` white-label brand, external link hiding, and promotion suppression.
 * 2. `wenpai_site_diagnostics` (and `wenpai_admin_ui_site_diagnostics`) zero-HTTP,
 *    zero-PII runtime summary keyed by `cyberforums-connect`.
 *
 * @package CyberforumsConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ecosystem integration bridge for WenPai L0 contracts.
 */
class Cyberforums_Connect_Ecosystem {

	/**
	 * Canonical plugin slug.
	 *
	 * @var string
	 */
	const SLUG = 'cyberforums-connect';

	/**
	 * Default display brand name.
	 *
	 * @var string
	 */
	const DEFAULT_BRAND = '赛博论坛连接';

	/**
	 * Default formal plugin name.
	 *
	 * @var string
	 */
	const DEFAULT_PLUGIN_NAME = 'Cyberforums Connect';

	/**
	 * Default homepage URL.
	 *
	 * @var string
	 */
	const DEFAULT_HOMEPAGE_URL = 'https://meta.cyberforums.com/';

	/**
	 * Default documentation / forum category URL.
	 *
	 * @var string
	 */
	const DEFAULT_DOCS_URL = 'https://meta.cyberforums.com/c/cyberforums/14';

	/**
	 * Official upstream domain suffixes stripped when white-label link hiding is active.
	 *
	 * @var array
	 */
	const OFFICIAL_DOMAIN_SUFFIXES = array(
		'cyberforums.com',
		'wpcy.com',
		'wenpai.net',
		'wenpai.cn',
		'feicode.com',
	);

	/**
	 * Settings service.
	 *
	 * @var Cyberforums_Connect_Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Cyberforums_Connect_Settings $settings Settings service.
	 */
	public function __construct( Cyberforums_Connect_Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Register WenPai L0 ecosystem filter hooks.
	 *
	 * @return void
	 */
	public function init() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai L0 display contract.
		add_filter( 'wenpai_plugin_display', array( $this, 'filter_whitelabel_links' ), 99, 2 );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai L0 diagnostics contract (D-54).
		add_filter( 'wenpai_site_diagnostics', array( $this, 'filter_site_diagnostics' ), 10, 1 );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai L0 diagnostics alias.
		add_filter( 'wenpai_admin_ui_site_diagnostics', array( $this, 'filter_site_diagnostics' ), 10, 1 );
	}

	/**
	 * Check whether a URL points to an official WenPai / Cyberforums host.
	 *
	 * @param string $url Candidate URL.
	 * @return bool
	 */
	public static function is_official_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return false;
		}
		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return false;
		}
		$host = rtrim( strtolower( (string) $parts['host'] ), '.' );
		foreach ( self::OFFICIAL_DOMAIN_SUFFIXES as $suffix ) {
			if ( $host === $suffix || substr( $host, -strlen( '.' . $suffix ) ) === '.' . $suffix ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Priority-99 filter stripping official links when white-label or hide_links is active.
	 *
	 * @param mixed  $display Display metadata array.
	 * @param string $slug    Target plugin slug.
	 * @return mixed
	 */
	public function filter_whitelabel_links( $display, $slug = '' ) {
		if ( self::SLUG !== (string) $slug || ! is_array( $display ) ) {
			return $display;
		}
		$hide = ! empty( $display['hide_links'] )
			|| ! empty( $display['whitelabel'] )
			|| ( defined( 'WPCY_WHITELABEL_HIDE_LINKS' ) && (bool) constant( 'WPCY_WHITELABEL_HIDE_LINKS' ) );
		if ( ! $hide ) {
			return $display;
		}
		foreach ( array( 'homepage_url', 'help_url', 'docs_url', 'feedback_url' ) as $key ) {
			if ( isset( $display[ $key ] ) && self::is_official_url( (string) $display[ $key ] ) ) {
				$display[ $key ] = '';
			}
		}
		return $display;
	}

	/**
	 * Build default feedback URL via Wenpai_Admin_Shell when booted, falling back to forum category URL.
	 *
	 * @return string
	 */
	public static function default_feedback_url() {
		$version = defined( 'CF_CONNECT_VERSION' ) ? (string) CF_CONNECT_VERSION : '1.1.1';
		if ( class_exists( 'Wenpai_Admin_Shell', false ) && method_exists( 'Wenpai_Admin_Shell', 'feedback_url' ) ) {
			$built = Wenpai_Admin_Shell::feedback_url(
				array(
					'category_id'    => 14,
					'tags'           => array( 'cyberforums', 'bug' ),
					'plugin_slug'    => self::SLUG,
					'plugin_version' => $version,
				)
			);
			if ( is_string( $built ) && '' !== $built ) {
				return $built;
			}
		}
		return self::DEFAULT_DOCS_URL;
	}

	/**
	 * Resolve white-label-aware display metadata via `wenpai_plugin_display`.
	 *
	 * @param Cyberforums_Connect_Settings|null $settings Optional settings instance.
	 * @return array{brand:string,plugin_name:string,homepage_url:string,help_url:string,docs_url:string,feedback_url:string,hide_links:bool,whitelabel:bool,show_promotions:bool}
	 */
	public static function display_meta( $settings = null ) {
		$local_whitelabel = ( $settings instanceof Cyberforums_Connect_Settings )
			? (bool) $settings->get( 'whitelabel', false )
			: false;
		$local_fb_url     = ( $settings instanceof Cyberforums_Connect_Settings )
			? Cyberforums_Connect_Settings::validate_public_https_url( (string) $settings->get( 'whitelabel_feedback_url', '' ), '' )
			: '';

		$defaults = array(
			'brand'        => self::DEFAULT_BRAND,
			'plugin_name'  => self::DEFAULT_PLUGIN_NAME,
			'homepage_url' => self::DEFAULT_HOMEPAGE_URL,
			'help_url'     => self::DEFAULT_DOCS_URL,
			'docs_url'     => self::DEFAULT_DOCS_URL,
			'feedback_url' => '' !== $local_fb_url ? $local_fb_url : self::default_feedback_url(),
			'hide_links'   => $local_whitelabel,
			'whitelabel'   => $local_whitelabel,
		);

		$filtered = function_exists( 'apply_filters' )
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai L0 display contract.
			? apply_filters( 'wenpai_plugin_display', $defaults, 'cyberforums-connect' )
			: $defaults;
		if ( ! is_array( $filtered ) ) {
			$filtered = $defaults;
		}
		$merged = array_merge( $defaults, $filtered );

		$hide_links = ! empty( $merged['hide_links'] )
			|| ( defined( 'WPCY_WHITELABEL_HIDE_LINKS' ) && (bool) constant( 'WPCY_WHITELABEL_HIDE_LINKS' ) );
		$whitelabel = ! empty( $merged['whitelabel'] ) || $hide_links || $local_whitelabel;

		$brand       = is_scalar( $merged['brand'] ) && '' !== trim( (string) $merged['brand'] )
			? trim( (string) $merged['brand'] )
			: self::DEFAULT_BRAND;
		$plugin_name = is_scalar( $merged['plugin_name'] ) && '' !== trim( (string) $merged['plugin_name'] )
			? trim( (string) $merged['plugin_name'] )
			: self::DEFAULT_PLUGIN_NAME;

		$urls = array();
		foreach ( array( 'homepage_url', 'help_url', 'docs_url', 'feedback_url' ) as $key ) {
			$raw_val      = isset( $merged[ $key ] ) && is_scalar( $merged[ $key ] ) ? trim( (string) $merged[ $key ] ) : '';
			$urls[ $key ] = '' !== $raw_val ? Cyberforums_Connect_Settings::validate_public_https_url( $raw_val, '' ) : '';
			if ( ( $whitelabel || $hide_links ) && self::is_official_url( $urls[ $key ] ) ) {
				$urls[ $key ] = '';
			}
		}

		if ( '' === $urls['feedback_url'] && '' !== $local_fb_url && ( ! ( $whitelabel || $hide_links ) || ! self::is_official_url( $local_fb_url ) ) ) {
			$urls['feedback_url'] = $local_fb_url;
		}

		return array(
			'brand'           => $brand,
			'plugin_name'     => $plugin_name,
			'homepage_url'    => $urls['homepage_url'],
			'help_url'        => $urls['help_url'],
			'docs_url'        => $urls['docs_url'],
			'feedback_url'    => $urls['feedback_url'],
			'hide_links'      => $hide_links,
			'whitelabel'      => $whitelabel,
			'show_promotions' => ! $whitelabel && ! $hide_links,
		);
	}

	/**
	 * Build white-label-aware Wenpai_Admin_Shell configuration array.
	 *
	 * @param Cyberforums_Connect_Settings $settings Settings service.
	 * @param string                       $tab      Active tab key.
	 * @param string                       $home_url Home tab URL.
	 * @param array                        $tabs     Tab definitions.
	 * @param callable                     $svg      Icon SVG resolver.
	 * @return array
	 */
	public static function build_shell_config( Cyberforums_Connect_Settings $settings, $tab, $home_url, array $tabs, callable $svg ) {
		$display     = self::display_meta( $settings );
		$shell_links = ( '' !== $display['docs_url'] )
			? array( array( 'url' => $display['docs_url'], 'label' => '赛博论坛' ) )
			: array();

		$shell = array(
			'slug'          => self::SLUG,
			'name'          => $display['brand'],
			'mark_html'     => $svg( 'chat' ),
			'current'       => $tab,
			'home_url'      => $home_url,
			'tabs'          => $tabs,
			'version'       => $display['plugin_name'] . ' v' . CF_CONNECT_VERSION,
			'whitelabel'    => ! empty( $display['whitelabel'] ),
			'links'         => $shell_links,
			'new_tab_label' => '（在新标签页打开）',
		);

		if ( '' !== $display['feedback_url'] ) {
			$shell['feedback_url']       = $display['feedback_url'];
			$shell['feedback_label']     = '问题反馈';
			$shell['feedback_icon_html'] = $svg( 'feedback' );
			$shell['feedback']           = ! empty( $display['whitelabel'] )
				? $display['feedback_url']
				: array(
					'category_id'    => 14,
					'tags'           => array( 'cyberforums', 'bug' ),
					'plugin_slug'    => self::SLUG,
					'plugin_version' => CF_CONNECT_VERSION,
					'label'          => '问题反馈',
				);
		}
		return $shell;
	}

	/**
	 * Report redacted runtime summary to `wenpai_site_diagnostics` keyed by `cyberforums-connect`.
	 *
	 * @param mixed $entries Existing diagnostic entries.
	 * @return array
	 */
	public function filter_site_diagnostics( $entries ) {
		if ( ! is_array( $entries ) ) {
			$entries = array();
		}

		$display = self::display_meta( $this->settings );
		$version = defined( 'CF_CONNECT_VERSION' ) ? (string) CF_CONNECT_VERSION : '1.1.1';

		$entries[ self::SLUG ] = array(
			'slug'        => self::SLUG,
			'label'       => $display['brand'],
			'plugin_name' => $display['plugin_name'],
			'version'     => $version,
			'summary'     => $this->build_diagnostics_summary( $display ),
		);

		return $entries;
	}

	/**
	 * Build a zero-HTTP, zero-PII connection summary (strictly no API keys, tokens, IPs, or emails).
	 *
	 * @param array|null $display Optional pre-resolved display metadata.
	 * @return string
	 */
	public function build_diagnostics_summary( $display = null ) {
		$s       = $this->settings->get_all();
		$display = is_array( $display ) ? $display : self::display_meta( $this->settings );

		$clean_forum = Cyberforums_Connect_Settings::validate_public_https_url(
			isset( $s['forum_url'] ) ? (string) $s['forum_url'] : '',
			''
		);
		$forum_host  = '';
		if ( '' !== $clean_forum ) {
			$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $clean_forum ) : parse_url( $clean_forum ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
			if ( is_array( $parts ) && ! empty( $parts['host'] ) ) {
				$forum_host = rtrim( strtolower( (string) $parts['host'] ), '.' );
			}
		}

		$modules = array();
		if ( ! empty( $s['comments_enabled'] ) ) {
			$modules[] = '评论挂载';
		}
		if ( ! empty( $s['feed_enabled'] ) ) {
			$modules[] = '帖子聚合';
		}
		if ( ! empty( $s['feedback_enabled'] ) ) {
			$modules[] = '轻反馈';
		}
		if ( ! empty( $s['oidc_bridge_enabled'] ) ) {
			$modules[] = '身份桥接';
		}

		$parts = array();
		if ( ! empty( $display['whitelabel'] ) ) {
			$parts[] = '白标模式已启用';
		} elseif ( '' !== $forum_host ) {
			$parts[] = '社区域名 ' . $forum_host;
		} else {
			$parts[] = '社区地址未就绪';
		}

		$parts[] = ! empty( $modules )
			? '启用模块：' . implode( '、', $modules )
			: '未启用前台模块';

		$summary = implode( ' · ', $parts );
		if ( class_exists( 'Cyberforums_Connect_Feedback', false ) ) {
			$summary = Cyberforums_Connect_Feedback::redact_text( $summary );
		}
		return $summary;
	}
}
