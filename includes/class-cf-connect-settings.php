<?php
/**
 * Settings management, SSRF-safe URL validation, and admin page.
 *
 * @package CyberforumsConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages plugin options and settings UI.
 */
class Cyberforums_Connect_Settings {

	/**
	 * Single WordPress option key.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'cf_connect_settings';

	/**
	 * Admin page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'cyberforums-connect';

	/**
	 * Default forum base URL.
	 *
	 * @var string
	 */
	const DEFAULT_FORUM_URL = 'https://meta.cyberforums.com';

	/**
	 * Default product comments service URL.
	 *
	 * @var string
	 */
	const DEFAULT_COMMENTS_SERVICE_URL = 'https://comments.cyberforums.com';

	/**
	 * Default DeerLogin SSO URL.
	 *
	 * @var string
	 */
	const DEFAULT_DEERLOGIN_SSO_URL = 'https://sso.deerlogin.com';

	/**
	 * Register settings hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_filter( 'wp_redirect', array( $this, 'preserve_tab_on_redirect' ) );
	}

	/**
	 * Keep active settings tab after options.php save redirect.
	 *
	 * @param string $location Redirect destination URL.
	 * @return string
	 */
	public function preserve_tab_on_redirect( $location ) {
		if (
			isset( $_POST['option_page'] ) && // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by options.php.
			'cf_connect_settings_group' === $_POST['option_page'] && // phpcs:ignore WordPress.Security.NonceVerification.Missing
			isset( $_POST[ self::OPTION_KEY ]['_active_tab'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
		) {
			$tab = self::normalize_tab( (string) $_POST[ self::OPTION_KEY ]['_active_tab'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			return add_query_arg( 'tab', $tab, $location );
		}
		return $location;
	}

	/**
	 * Normalize admin tab key.
	 *
	 * @param string $raw Raw tab query or hidden input.
	 * @return string
	 */
	public static function normalize_tab( $raw ) {
		$tab = sanitize_key( (string) $raw );
		return in_array( $tab, array( 'general', 'content', 'feedback' ), true ) ? $tab : 'general';
	}

	/**
	 * Default settings values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'forum_url'               => self::DEFAULT_FORUM_URL,
			'comments_enabled'        => false,
			'feed_enabled'            => true,
			'feedback_enabled'        => true,
			'oidc_bridge_enabled'     => false,
			'comments_mode'           => 'product_comments',
			'comments_service_url'    => self::DEFAULT_COMMENTS_SERVICE_URL,
			'comments_post_types'     => array( 'post' ),
			'comments_category_map'   => '',
			'feed_default_category'   => '',
			'feed_cache_ttl'          => 600,
			'feedback_category_id'    => 14,
			'feedback_tags'           => 'question',
			'feedback_label'          => '去赛博论坛讨论',
			'feedback_auto_append'    => false,
			'whitelabel'              => false,
			'whitelabel_feedback_url' => '',
			'deerlogin_sso_url'       => self::DEFAULT_DEERLOGIN_SSO_URL,
		);
	}

	/**
	 * Retrieve merged settings array.
	 *
	 * @return array
	 */
	public function get_all() {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return array_merge( self::defaults(), $stored );
	}

	/**
	 * Retrieve a single setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback value.
	 * @return mixed
	 */
	public function get( $key, $default = null ) {
		$all = $this->get_all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		return $default;
	}

	/**
	 * Validate that a URL is a public HTTPS origin/URL (SSRF protection).
	 *
	 * Rejects non-HTTPS, credentials in URL, localhost, local TLDs, single-label
	 * hostnames, and private/reserved IPv4 or IPv6 literals.
	 *
	 * @param string $url      Candidate URL.
	 * @param string $fallback Fallback URL if invalid.
	 * @return string
	 */
	public static function validate_public_https_url( $url, $fallback = '' ) {
		if ( ! is_string( $url ) ) {
			return $fallback;
		}

		$url = trim( $url );
		if ( '' === $url ) {
			return $fallback;
		}

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) ) {
			return $fallback;
		}

		$scheme = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		if ( 'https' !== $scheme ) {
			return $fallback;
		}

		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return $fallback;
		}

		$host = isset( $parts['host'] ) ? strtolower( trim( (string) $parts['host'] ) ) : '';
		if ( '' === $host ) {
			return $fallback;
		}

		$host_unbracketed = trim( $host, '[]' );

		if ( self::is_disallowed_host( $host_unbracketed ) ) {
			return $fallback;
		}

		$normalized = 'https://' . $host;
		if ( isset( $parts['port'] ) ) {
			$port = (int) $parts['port'];
			if ( $port < 1 || $port > 65535 ) {
				return $fallback;
			}
			if ( 443 !== $port ) {
				$normalized .= ':' . $port;
			}
		}

		if ( isset( $parts['path'] ) && '' !== $parts['path'] ) {
			$path = rtrim( (string) $parts['path'], '/' );
			if ( '' !== $path ) {
				$normalized .= $path;
			}
		}

		if ( isset( $parts['query'] ) && '' !== $parts['query'] ) {
			$normalized .= '?' . $parts['query'];
		}

		return $normalized;
	}

	/**
	 * Check whether a hostname or IP literal is local, private, or reserved.
	 *
	 * @param string $host Lowercase host without IPv6 brackets.
	 * @return bool
	 */
	public static function is_disallowed_host( $host ) {
		if ( '' === $host ) {
			return true;
		}

		$blocked_exact = array(
			'localhost',
			'localhost.localdomain',
			'ip6-localhost',
			'ip6-loopback',
			'broadcasthost',
			'metadata.google.internal',
		);

		if ( in_array( $host, $blocked_exact, true ) ) {
			return true;
		}

		$blocked_suffixes = array(
			'.localhost',
			'.local',
			'.localdomain',
			'.internal',
			'.lan',
			'.home.arpa',
		);

		foreach ( $blocked_suffixes as $suffix ) {
			$len = strlen( $suffix );
			if ( strlen( $host ) >= $len && substr( $host, -$len ) === $suffix ) {
				return true;
			}
		}

		// IP literal check (IPv4 or IPv6).
		if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
			$public_ip = filter_var(
				$host,
				FILTER_VALIDATE_IP,
				FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
			);
			return false === $public_ip;
		}

		// Reject numeric-only or malformed single-label hostnames.
		if ( false === strpos( $host, '.' ) ) {
			return true;
		}

		if ( ! preg_match( '/^[a-z0-9.-]+$/', $host ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Parse category mapping from JSON or newline "slug=category_id" format.
	 *
	 * @param string $raw Raw mapping string.
	 * @return array<string, int>
	 */
	public static function parse_category_map( $raw ) {
		if ( ! is_string( $raw ) ) {
			return array();
		}

		$raw = trim( $raw );
		if ( '' === $raw ) {
			return array();
		}

		$map = array();

		if ( '{' === substr( $raw, 0, 1 ) ) {
			$decoded = json_decode( $raw, true );
			if ( is_array( $decoded ) ) {
				foreach ( $decoded as $key => $val ) {
					$slug = sanitize_key( (string) $key );
					$cid  = absint( $val );
					if ( '' !== $slug && $cid > 0 ) {
						$map[ $slug ] = $cid;
					}
				}
				return $map;
			}
		}

		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		if ( ! is_array( $lines ) ) {
			return array();
		}

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line || '#' === substr( $line, 0, 1 ) ) {
				continue;
			}
			$pos = strpos( $line, '=' );
			if ( false === $pos ) {
				continue;
			}
			$slug = sanitize_key( trim( substr( $line, 0, $pos ) ) );
			$cid  = absint( trim( substr( $line, $pos + 1 ) ) );
			if ( '' !== $slug && $cid > 0 ) {
				$map[ $slug ] = $cid;
			}
		}

		return $map;
	}

	/**
	 * Sanitize comma-separated Discourse tag slugs.
	 *
	 * @param string $raw Raw tag list.
	 * @return string
	 */
	public static function sanitize_tags( $raw ) {
		if ( ! is_string( $raw ) ) {
			return '';
		}
		$parts = explode( ',', $raw );
		$clean = array();
		foreach ( $parts as $part ) {
			$tag = strtolower( trim( $part ) );
			$tag = preg_replace( '/[^a-z0-9_-]/', '', $tag );
			if ( '' !== $tag ) {
				$clean[] = $tag;
			}
		}
		$clean = array_values( array_unique( $clean ) );
		return implode( ',', array_slice( $clean, 0, 5 ) );
	}

	/**
	 * Unified settings sanitizer.
	 *
	 * @param mixed $input Raw option input.
	 * @return array
	 */
	public function sanitize( $input ) {
		$defaults = self::defaults();
		if ( ! is_array( $input ) ) {
			return $defaults;
		}

		$active_tab = isset( $input['_active_tab'] ) ? sanitize_key( (string) $input['_active_tab'] ) : '';
		$is_tabbed  = in_array( $active_tab, array( 'general', 'content', 'feedback' ), true );
		$output     = $is_tabbed ? $this->get_all() : $defaults;

		if ( ! $is_tabbed || 'general' === $active_tab ) {
			$output['forum_url'] = self::validate_public_https_url(
				isset( $input['forum_url'] ) ? (string) $input['forum_url'] : '',
				$defaults['forum_url']
			);

			$output['comments_enabled']    = ! empty( $input['comments_enabled'] );
			$output['feed_enabled']        = ! empty( $input['feed_enabled'] );
			$output['feedback_enabled']    = ! empty( $input['feedback_enabled'] );
			$output['oidc_bridge_enabled'] = ! empty( $input['oidc_bridge_enabled'] );
		}

		if ( ! $is_tabbed || 'content' === $active_tab ) {
			$mode                    = isset( $input['comments_mode'] ) ? sanitize_key( (string) $input['comments_mode'] ) : $defaults['comments_mode'];
			$output['comments_mode'] = in_array( $mode, array( 'product_comments', 'discourse_embed' ), true )
				? $mode
				: $defaults['comments_mode'];

			$output['comments_service_url'] = self::validate_public_https_url(
				isset( $input['comments_service_url'] ) ? (string) $input['comments_service_url'] : '',
				$defaults['comments_service_url']
			);

			$post_types = array();
			if ( isset( $input['comments_post_types'] ) ) {
				$raw_types = is_array( $input['comments_post_types'] )
					? $input['comments_post_types']
					: explode( ',', (string) $input['comments_post_types'] );
				foreach ( $raw_types as $pt ) {
					$clean_pt = sanitize_key( (string) $pt );
					if ( '' !== $clean_pt ) {
						$post_types[] = $clean_pt;
					}
				}
			}
			$post_types                    = array_values( array_unique( $post_types ) );
			$output['comments_post_types'] = ! empty( $post_types ) ? $post_types : $defaults['comments_post_types'];

			$raw_map                         = isset( $input['comments_category_map'] ) ? trim( (string) $input['comments_category_map'] ) : '';
			$output['comments_category_map'] = wp_strip_all_tags( $raw_map );

			$feed_cat                        = isset( $input['feed_default_category'] ) ? (string) $input['feed_default_category'] : '';
			$output['feed_default_category'] = preg_replace( '/[^a-zA-Z0-9\/_-]/', '', trim( $feed_cat ) );

			$ttl = isset( $input['feed_cache_ttl'] ) ? absint( $input['feed_cache_ttl'] ) : $defaults['feed_cache_ttl'];
			if ( $ttl < 60 ) {
				$ttl = 60;
			} elseif ( $ttl > 86400 ) {
				$ttl = 86400;
			}
			$output['feed_cache_ttl'] = $ttl;
		}

		if ( ! $is_tabbed || 'feedback' === $active_tab ) {
			$cat_id                         = isset( $input['feedback_category_id'] ) ? absint( $input['feedback_category_id'] ) : $defaults['feedback_category_id'];
			$output['feedback_category_id'] = $cat_id > 0 ? $cat_id : $defaults['feedback_category_id'];

			$output['feedback_tags'] = self::sanitize_tags(
				isset( $input['feedback_tags'] ) ? (string) $input['feedback_tags'] : $defaults['feedback_tags']
			);

			$label                    = isset( $input['feedback_label'] ) ? sanitize_text_field( (string) $input['feedback_label'] ) : '';
			$output['feedback_label'] = '' !== $label ? $label : $defaults['feedback_label'];

			$output['feedback_auto_append'] = ! empty( $input['feedback_auto_append'] );
			$output['whitelabel']           = ! empty( $input['whitelabel'] );

			$raw_wl_url                        = isset( $input['whitelabel_feedback_url'] ) ? trim( (string) $input['whitelabel_feedback_url'] ) : '';
			$output['whitelabel_feedback_url'] = '' !== $raw_wl_url
				? self::validate_public_https_url( $raw_wl_url, '' )
				: '';

			$output['deerlogin_sso_url'] = self::validate_public_https_url(
				isset( $input['deerlogin_sso_url'] ) ? (string) $input['deerlogin_sso_url'] : '',
				$defaults['deerlogin_sso_url']
			);
		}

		return $output;
	}

	/**
	 * Register option in WordPress Settings API.
	 *
	 * @return void
	 */
	public function register_setting() {
		register_setting(
			'cf_connect_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Register admin settings page under Settings menu.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_options_page(
			'赛博论坛连接',
			'赛博论坛连接',
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueue admin stylesheet only on plugin settings screen.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook_suffix ) {
		if ( 'settings_page_' . self::PAGE_SLUG !== $hook_suffix ) {
			return;
		}
		if ( function_exists( 'wenpai_admin_ui_boot' ) ) {
			wenpai_admin_ui_boot();
		}
		if ( class_exists( 'Wenpai_Admin_Loader', false ) ) {
			Wenpai_Admin_Loader::enqueue( array( 'body' => 'cf-connect-admin' ) );
		}
	}

	/**
	 * Build tab URL for the settings page.
	 *
	 * @param string $tab Tab key.
	 * @return string
	 */
	private function tab_url( $tab ) {
		return admin_url(
			'options-general.php?' . http_build_query(
				array(
					'page' => self::PAGE_SLUG,
					'tab'  => self::normalize_tab( $tab ),
				)
			)
		);
	}

	/**
	 * Render settings page using Tier-A wenpai-admin-ui 4.0 shell.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( function_exists( 'wenpai_admin_ui_boot' ) ) {
			wenpai_admin_ui_boot();
		}

		$s          = $this->get_all();
		$tab        = isset( $_GET['tab'] ) ? self::normalize_tab( (string) $_GET['tab'] ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post_types = function_exists( 'get_post_types' )
			? get_post_types( array( 'public' => true ), 'objects' )
			: array();

		$svg = static function ( $name ) {
			return class_exists( 'Wenpai_Admin_Icons', false ) ? Wenpai_Admin_Icons::svg( $name ) : '';
		};

		$shell = array(
			'slug'               => self::PAGE_SLUG,
			'name'               => '赛博论坛连接',
			'mark_html'          => $svg( 'chat' ),
			'current'            => $tab,
			'home_url'           => $this->tab_url( 'general' ),
			'tabs'               => array(
				array(
					'id'        => 'general',
					'label'     => '基础与开关',
					'url'       => $this->tab_url( 'general' ),
					'icon_html' => $svg( 'home' ),
				),
				array(
					'id'        => 'content',
					'label'     => '评论与聚合',
					'url'       => $this->tab_url( 'content' ),
					'icon_html' => $svg( 'equalizer' ),
				),
				array(
					'id'        => 'feedback',
					'label'     => '反馈与身份',
					'url'       => $this->tab_url( 'feedback' ),
					'icon_html' => $svg( 'feedback' ),
				),
			),
			'version'            => 'Cyberforums Connect v' . CF_CONNECT_VERSION,
			'whitelabel'         => ! empty( $s['whitelabel'] ),
			'links'              => array(
				array(
					'url'   => 'https://meta.cyberforums.com/c/cyberforums/14',
					'label' => '赛博论坛',
				),
			),
			'feedback'           => array(
				'category_id'    => 14,
				'tags'           => array( 'cyberforums', 'bug' ),
				'plugin_slug'    => 'cyberforums-connect',
				'plugin_version' => CF_CONNECT_VERSION,
				'label'          => '问题反馈',
			),
			'new_tab_label'      => '（在新标签页打开）',
		);

		$has_shell = class_exists( 'Wenpai_Admin_Shell', false );
		if ( $has_shell ) {
			Wenpai_Admin_Shell::open( $shell );
		} else {
			echo '<div class="wrap">';
		}

		$tab_titles = array(
			'general'  => array( '基础与开关', '配置赛博论坛主站地址，并按需开启各独立功能模块。' ),
			'content'  => array( '评论与聚合', '设置文章/产品页评论挂载规则与社区帖子聚合缓存。' ),
			'feedback' => array( '反馈与身份', '配置全站轻反馈入口、白标隐藏策略与可选统一登录接口。' ),
		);
		if ( $has_shell ) {
			Wenpai_Admin_Shell::page_head( $tab_titles[ $tab ][0], $tab_titles[ $tab ][1] );
		}
		if ( function_exists( 'settings_errors' ) ) {
			settings_errors();
		}
		?>
		<form method="post" action="options.php" class="wenpai-stack">
			<?php settings_fields( 'cf_connect_settings_group' ); ?>
			<input type="hidden" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[_active_tab]" value="<?php echo esc_attr( $tab ); ?>" />

			<?php if ( 'general' === $tab ) : ?>
				<section class="card">
					<div class="card-head">
						<div class="card-head-text">
							<h2>基础连接</h2>
							<p>填写公开赛博论坛地址，所有接口均自动拦截本机与内网地址。</p>
						</div>
					</div>
					<div class="field">
						<label for="cf_connect_forum_url">论坛主站地址</label>
						<input
							id="cf_connect_forum_url"
							type="url"
							name="<?php echo esc_attr( self::OPTION_KEY ); ?>[forum_url]"
							value="<?php echo esc_attr( $s['forum_url'] ); ?>"
							placeholder="https://meta.cyberforums.com"
						/>
						<p class="d">仅允许公网 HTTPS 地址，默认指向 <code>https://meta.cyberforums.com</code>。</p>
					</div>
				</section>

				<section class="card">
					<div class="card-head">
						<div class="card-head-text">
							<h2>功能模块开关</h2>
							<p>各模块彼此独立，未开启的模块不会向前台加载脚本或请求接口。</p>
						</div>
					</div>
					<div class="simple-row">
						<div class="simple-row-text">
							<label for="cf_connect_comments_enabled">文章与产品页评论挂载</label>
							<p class="d">开启后按规则挂载评论区；若站点已启用独立评论插件会自动避让。</p>
						</div>
						<label class="switch">
							<input id="cf_connect_comments_enabled" type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[comments_enabled]" value="1" <?php checked( ! empty( $s['comments_enabled'] ) ); ?> />
							<span></span>
						</label>
					</div>
					<div class="simple-row">
						<div class="simple-row-text">
							<label for="cf_connect_feed_enabled">社区帖子聚合短代码与区块</label>
							<p class="d">提供 <code>[cyberforums_feed]</code> 短代码与 Gutenberg 区块，带缓存与故障降级。</p>
						</div>
						<label class="switch">
							<input id="cf_connect_feed_enabled" type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[feed_enabled]" value="1" <?php checked( ! empty( $s['feed_enabled'] ) ); ?> />
							<span></span>
						</label>
					</div>
					<div class="simple-row">
						<div class="simple-row-text">
							<label for="cf_connect_feedback_enabled">全站轻反馈入口</label>
							<p class="d">提供 <code>[cyberforums_feedback]</code> 预填发帖按钮，自动脱敏且支持白标隐藏。</p>
						</div>
						<label class="switch">
							<input id="cf_connect_feedback_enabled" type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[feedback_enabled]" value="1" <?php checked( ! empty( $s['feedback_enabled'] ) ); ?> />
							<span></span>
						</label>
					</div>
					<div class="simple-row">
						<div class="simple-row-text">
							<label for="cf_connect_oidc_bridge_enabled">身份桥接接口（可选）</label>
							<p class="d">默认关闭；开启后向主题与扩展提供 <code>cf_connect_login_url()</code> 辅助函数。</p>
						</div>
						<label class="switch">
							<input id="cf_connect_oidc_bridge_enabled" type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[oidc_bridge_enabled]" value="1" <?php checked( ! empty( $s['oidc_bridge_enabled'] ) ); ?> />
							<span></span>
						</label>
					</div>
					<div class="card-foot start">
						<button type="submit" class="btn btn-primary">保存设置</button>
					</div>
				</section>

			<?php elseif ( 'content' === $tab ) : ?>
				<section class="card">
					<div class="card-head">
						<div class="card-head-text">
							<h2>评论挂载设置</h2>
							<p>兼容现有产品评论挂件与 Discourse 原生嵌入两种模式。</p>
						</div>
					</div>
					<div class="field">
						<label for="cf_connect_comments_mode">挂载模式</label>
						<select id="cf_connect_comments_mode" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[comments_mode]">
							<option value="product_comments" <?php selected( $s['comments_mode'], 'product_comments' ); ?>>产品评论挂件（兼容 product-comments）</option>
							<option value="discourse_embed" <?php selected( $s['comments_mode'], 'discourse_embed' ); ?>>Discourse 原生嵌入</option>
						</select>
					</div>
					<div class="field">
						<label for="cf_connect_comments_service_url">评论挂件服务地址</label>
						<input
							id="cf_connect_comments_service_url"
							type="url"
							name="<?php echo esc_attr( self::OPTION_KEY ); ?>[comments_service_url]"
							value="<?php echo esc_attr( $s['comments_service_url'] ); ?>"
							placeholder="https://comments.cyberforums.com"
						/>
						<p class="d">仅在「产品评论挂件」模式下使用，需为公网 HTTPS 地址。</p>
					</div>
					<div class="field">
						<label>启用的内容类型</label>
						<div class="chk-grid">
							<?php foreach ( $post_types as $pt_obj ) : ?>
								<?php
								if ( 'attachment' === $pt_obj->name ) {
									continue;
								}
								?>
								<label>
									<input
										type="checkbox"
										name="<?php echo esc_attr( self::OPTION_KEY ); ?>[comments_post_types][]"
										value="<?php echo esc_attr( $pt_obj->name ); ?>"
										<?php checked( in_array( $pt_obj->name, (array) $s['comments_post_types'], true ) ); ?>
									/>
									<span><?php echo esc_html( $pt_obj->labels->singular_name ); ?></span>
								</label>
							<?php endforeach; ?>
						</div>
					</div>
					<div class="field">
						<label for="cf_connect_comments_category_map">产品或分类映射表</label>
						<textarea
							id="cf_connect_comments_category_map"
							name="<?php echo esc_attr( self::OPTION_KEY ); ?>[comments_category_map]"
							rows="4"
							placeholder="wordpress=15&#10;wpsss=15"
						><?php echo esc_textarea( $s['comments_category_map'] ); ?></textarea>
						<p class="d">支持每行一条 <code>slug=板块ID</code>，或标准 JSON 对象。</p>
					</div>
				</section>

				<section class="card">
					<div class="card-head">
						<div class="card-head-text">
							<h2>社区聚合设置</h2>
							<p>控制短代码与 Gutenberg 区块的默认拉取板块与本地缓存时间。</p>
						</div>
					</div>
					<div class="field">
						<label for="cf_connect_feed_default_category">默认板块标识</label>
						<input
							id="cf_connect_feed_default_category"
							type="text"
							name="<?php echo esc_attr( self::OPTION_KEY ); ?>[feed_default_category]"
							value="<?php echo esc_attr( $s['feed_default_category'] ); ?>"
							placeholder="wordpress"
						/>
						<p class="d">留空则拉取全站最新公开帖子，可在短代码或区块属性中单独覆盖。</p>
					</div>
					<div class="field">
						<label for="cf_connect_feed_cache_ttl">缓存时长（秒）</label>
						<input
							id="cf_connect_feed_cache_ttl"
							type="number"
							min="60"
							max="86400"
							name="<?php echo esc_attr( self::OPTION_KEY ); ?>[feed_cache_ttl]"
							value="<?php echo esc_attr( (string) $s['feed_cache_ttl'] ); ?>"
						/>
						<p class="d">范围 60 至 86400 秒，默认 600 秒（10 分钟）。</p>
					</div>
					<div class="card-foot start">
						<button type="submit" class="btn btn-primary">保存设置</button>
					</div>
				</section>

			<?php else : ?>
				<section class="card">
					<div class="card-head">
						<div class="card-head-text">
							<h2>轻反馈入口设置</h2>
							<p>引导用户一键跳转赛博论坛对应板块发帖，自动移除邮箱、IP 与密钥。</p>
						</div>
					</div>
					<div class="field">
						<label for="cf_connect_feedback_category_id">默认反馈板块 ID</label>
						<input
							id="cf_connect_feedback_category_id"
							type="number"
							min="1"
							name="<?php echo esc_attr( self::OPTION_KEY ); ?>[feedback_category_id]"
							value="<?php echo esc_attr( (string) $s['feedback_category_id'] ); ?>"
						/>
					</div>
					<div class="field">
						<label for="cf_connect_feedback_tags">默认标签</label>
						<input
							id="cf_connect_feedback_tags"
							type="text"
							name="<?php echo esc_attr( self::OPTION_KEY ); ?>[feedback_tags]"
							value="<?php echo esc_attr( $s['feedback_tags'] ); ?>"
							placeholder="question"
						/>
						<p class="d">多个标签用英文逗号分隔，例如 <code>bug,wordpress</code>。</p>
					</div>
					<div class="field">
						<label for="cf_connect_feedback_label">按钮文案</label>
						<input
							id="cf_connect_feedback_label"
							type="text"
							name="<?php echo esc_attr( self::OPTION_KEY ); ?>[feedback_label]"
							value="<?php echo esc_attr( $s['feedback_label'] ); ?>"
						/>
					</div>
					<div class="simple-row">
						<div class="simple-row-text">
							<label for="cf_connect_feedback_auto_append">正文底部自动显示轻反馈入口</label>
							<p class="d">关闭时仅通过 <code>[cyberforums_feedback]</code> 短代码按需输出。</p>
						</div>
						<label class="switch">
							<input id="cf_connect_feedback_auto_append" type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[feedback_auto_append]" value="1" <?php checked( ! empty( $s['feedback_auto_append'] ) ); ?> />
							<span></span>
						</label>
					</div>
					<div class="simple-row">
						<div class="simple-row-text">
							<label for="cf_connect_whitelabel">启用白标模式</label>
							<p class="d">开启且未填写自定义反馈地址时，自动隐藏赛博论坛反馈链接。</p>
						</div>
						<label class="switch">
							<input id="cf_connect_whitelabel" type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[whitelabel]" value="1" <?php checked( ! empty( $s['whitelabel'] ) ); ?> />
							<span></span>
						</label>
					</div>
					<div class="field">
						<label for="cf_connect_whitelabel_feedback_url">白标自定义反馈地址（可选）</label>
						<input
							id="cf_connect_whitelabel_feedback_url"
							type="url"
							name="<?php echo esc_attr( self::OPTION_KEY ); ?>[whitelabel_feedback_url]"
							value="<?php echo esc_attr( $s['whitelabel_feedback_url'] ); ?>"
							placeholder="https://support.example.com/feedback"
						/>
					</div>
				</section>

				<section class="card">
					<div class="card-head">
						<div class="card-head-text">
							<h2>身份桥接设置</h2>
							<p>预留 DeerLogin OIDC 统一登录地址，供主题或扩展按需调用。</p>
						</div>
					</div>
					<div class="field">
						<label for="cf_connect_deerlogin_sso_url">DeerLogin 统一登录地址</label>
						<input
							id="cf_connect_deerlogin_sso_url"
							type="url"
							name="<?php echo esc_attr( self::OPTION_KEY ); ?>[deerlogin_sso_url]"
							value="<?php echo esc_attr( $s['deerlogin_sso_url'] ); ?>"
							placeholder="https://sso.deerlogin.com"
						/>
						<p class="d">仅在开启「身份桥接接口」后供主题或扩展调用 <code>cf_connect_login_url()</code>。</p>
					</div>
					<div class="card-foot start">
						<button type="submit" class="btn btn-primary">保存设置</button>
					</div>
				</section>
			<?php endif; ?>
		</form>
		<?php
		if ( $has_shell ) {
			Wenpai_Admin_Shell::close( $shell );
		} else {
			echo '</div>';
		}
	}
}
