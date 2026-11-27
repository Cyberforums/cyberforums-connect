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

		$output = $defaults;

		$output['forum_url'] = self::validate_public_https_url(
			isset( $input['forum_url'] ) ? (string) $input['forum_url'] : '',
			$defaults['forum_url']
		);

		$output['comments_enabled']    = ! empty( $input['comments_enabled'] );
		$output['feed_enabled']        = ! empty( $input['feed_enabled'] );
		$output['feedback_enabled']    = ! empty( $input['feedback_enabled'] );
		$output['oidc_bridge_enabled'] = ! empty( $input['oidc_bridge_enabled'] );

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
		wp_enqueue_style(
			'cf-connect-admin',
			CF_CONNECT_URL . 'assets/css/cyberforums-connect-admin.css',
			array(),
			CF_CONNECT_VERSION
		);
	}

	/**
	 * Render settings page HTML.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$s          = $this->get_all();
		$post_types = function_exists( 'get_post_types' )
			? get_post_types( array( 'public' => true ), 'objects' )
			: array();
		?>
		<div class="wrap cf-connect-admin">
			<header class="cf-connect-admin-header">
				<h1 class="cf-connect-admin-title">赛博论坛连接</h1>
				<p class="cf-connect-admin-subtitle">按需开启评论挂载、社区帖子聚合、轻反馈入口与可选身份桥接，各模块彼此独立、默认不侵入既有插件。</p>
			</header>

			<form method="post" action="options.php" class="cf-connect-admin-form">
				<?php settings_fields( 'cf_connect_settings_group' ); ?>

				<section class="cf-connect-admin-card">
					<h2 class="cf-connect-admin-section-title">基础连接</h2>
					<div class="cf-connect-admin-field">
						<label for="cf_connect_forum_url">论坛主站地址</label>
						<input
							id="cf_connect_forum_url"
							type="url"
							name="<?php echo esc_attr( self::OPTION_KEY ); ?>[forum_url]"
							value="<?php echo esc_attr( $s['forum_url'] ); ?>"
							class="regular-text"
							placeholder="https://meta.cyberforums.com"
						/>
						<p class="description">仅允许公网 HTTPS 地址，自动拦截本机与内网地址。</p>
					</div>
				</section>

				<section class="cf-connect-admin-card">
					<h2 class="cf-connect-admin-section-title">功能模块开关</h2>
					<div class="cf-connect-admin-toggles">
						<label class="cf-connect-admin-toggle">
							<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[comments_enabled]" value="1" <?php checked( ! empty( $s['comments_enabled'] ) ); ?> />
							<span>文章与产品页评论挂载（若已启用独立评论插件会自动避让）</span>
						</label>
						<label class="cf-connect-admin-toggle">
							<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[feed_enabled]" value="1" <?php checked( ! empty( $s['feed_enabled'] ) ); ?> />
							<span>社区帖子聚合短代码与区块</span>
						</label>
						<label class="cf-connect-admin-toggle">
							<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[feedback_enabled]" value="1" <?php checked( ! empty( $s['feedback_enabled'] ) ); ?> />
							<span>全站轻反馈入口</span>
						</label>
						<label class="cf-connect-admin-toggle">
							<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[oidc_bridge_enabled]" value="1" <?php checked( ! empty( $s['oidc_bridge_enabled'] ) ); ?> />
							<span>身份桥接接口（可选，默认关闭）</span>
						</label>
					</div>
				</section>

				<section class="cf-connect-admin-card">
					<h2 class="cf-connect-admin-section-title">评论挂载设置</h2>
					<div class="cf-connect-admin-field">
						<label for="cf_connect_comments_mode">挂载模式</label>
						<select id="cf_connect_comments_mode" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[comments_mode]">
							<option value="product_comments" <?php selected( $s['comments_mode'], 'product_comments' ); ?>>产品评论挂件（兼容 product-comments）</option>
							<option value="discourse_embed" <?php selected( $s['comments_mode'], 'discourse_embed' ); ?>>Discourse 原生嵌入</option>
						</select>
					</div>
					<div class="cf-connect-admin-field">
						<label for="cf_connect_comments_service_url">评论挂件服务地址</label>
						<input
							id="cf_connect_comments_service_url"
							type="url"
							name="<?php echo esc_attr( self::OPTION_KEY ); ?>[comments_service_url]"
							value="<?php echo esc_attr( $s['comments_service_url'] ); ?>"
							class="regular-text"
							placeholder="https://comments.cyberforums.com"
						/>
						<p class="description">仅在「产品评论挂件」模式下使用，需为公网 HTTPS 地址。</p>
					</div>
					<div class="cf-connect-admin-field">
						<span class="cf-connect-admin-label">启用的内容类型</span>
						<div class="cf-connect-admin-checks">
							<?php foreach ( $post_types as $pt_obj ) : ?>
								<?php
								if ( 'attachment' === $pt_obj->name ) {
									continue;
								}
								?>
								<label class="cf-connect-admin-check">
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
					<div class="cf-connect-admin-field">
						<label for="cf_connect_comments_category_map">产品或分类映射表</label>
						<textarea
							id="cf_connect_comments_category_map"
							name="<?php echo esc_attr( self::OPTION_KEY ); ?>[comments_category_map]"
							rows="4"
							class="large-text code"
							placeholder="wordpress=15&#10;wpsss=15"
						><?php echo esc_textarea( $s['comments_category_map'] ); ?></textarea>
						<p class="description">支持每行一条 <code>slug=板块ID</code>，或标准 JSON 对象。</p>
					</div>
				</section>

				<section class="cf-connect-admin-card">
					<h2 class="cf-connect-admin-section-title">社区聚合设置</h2>
					<div class="cf-connect-admin-field">
						<label for="cf_connect_feed_default_category">默认板块标识</label>
						<input
							id="cf_connect_feed_default_category"
							type="text"
							name="<?php echo esc_attr( self::OPTION_KEY ); ?>[feed_default_category]"
							value="<?php echo esc_attr( $s['feed_default_category'] ); ?>"
							class="regular-text"
							placeholder="wordpress"
						/>
						<p class="description">留空则默认拉取全站最新公开帖子，可在短代码或区块中单独覆盖。</p>
					</div>
					<div class="cf-connect-admin-field">
						<label for="cf_connect_feed_cache_ttl">缓存时长（秒）</label>
						<input
							id="cf_connect_feed_cache_ttl"
							type="number"
							min="60"
							max="86400"
							name="<?php echo esc_attr( self::OPTION_KEY ); ?>[feed_cache_ttl]"
							value="<?php echo esc_attr( (string) $s['feed_cache_ttl'] ); ?>"
							class="small-text"
						/>
						<p class="description">范围 60 至 86400 秒，默认 600 秒（10 分钟）。</p>
					</div>
				</section>

				<section class="cf-connect-admin-card">
					<h2 class="cf-connect-admin-section-title">轻反馈入口设置</h2>
					<div class="cf-connect-admin-field">
						<label for="cf_connect_feedback_category_id">默认反馈板块 ID</label>
						<input
							id="cf_connect_feedback_category_id"
							type="number"
							min="1"
							name="<?php echo esc_attr( self::OPTION_KEY ); ?>[feedback_category_id]"
							value="<?php echo esc_attr( (string) $s['feedback_category_id'] ); ?>"
							class="small-text"
						/>
					</div>
					<div class="cf-connect-admin-field">
						<label for="cf_connect_feedback_tags">默认标签</label>
						<input
							id="cf_connect_feedback_tags"
							type="text"
							name="<?php echo esc_attr( self::OPTION_KEY ); ?>[feedback_tags]"
							value="<?php echo esc_attr( $s['feedback_tags'] ); ?>"
							class="regular-text"
							placeholder="question"
						/>
						<p class="description">多个标签用英文逗号分隔，例如 <code>bug,wordpress</code>。</p>
					</div>
					<div class="cf-connect-admin-field">
						<label for="cf_connect_feedback_label">按钮文案</label>
						<input
							id="cf_connect_feedback_label"
							type="text"
							name="<?php echo esc_attr( self::OPTION_KEY ); ?>[feedback_label]"
							value="<?php echo esc_attr( $s['feedback_label'] ); ?>"
							class="regular-text"
						/>
					</div>
					<div class="cf-connect-admin-field">
						<label class="cf-connect-admin-toggle">
							<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[feedback_auto_append]" value="1" <?php checked( ! empty( $s['feedback_auto_append'] ) ); ?> />
							<span>在文章正文底部自动显示轻反馈入口</span>
						</label>
					</div>
					<div class="cf-connect-admin-field">
						<label class="cf-connect-admin-toggle">
							<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[whitelabel]" value="1" <?php checked( ! empty( $s['whitelabel'] ) ); ?> />
							<span>启用白标模式（未填写自定义反馈地址时自动隐藏反馈入口）</span>
						</label>
					</div>
					<div class="cf-connect-admin-field">
						<label for="cf_connect_whitelabel_feedback_url">白标自定义反馈地址（可选）</label>
						<input
							id="cf_connect_whitelabel_feedback_url"
							type="url"
							name="<?php echo esc_attr( self::OPTION_KEY ); ?>[whitelabel_feedback_url]"
							value="<?php echo esc_attr( $s['whitelabel_feedback_url'] ); ?>"
							class="regular-text"
							placeholder="https://support.example.com/feedback"
						/>
					</div>
				</section>

				<section class="cf-connect-admin-card">
					<h2 class="cf-connect-admin-section-title">身份桥接设置</h2>
					<div class="cf-connect-admin-field">
						<label for="cf_connect_deerlogin_sso_url">DeerLogin 统一登录地址</label>
						<input
							id="cf_connect_deerlogin_sso_url"
							type="url"
							name="<?php echo esc_attr( self::OPTION_KEY ); ?>[deerlogin_sso_url]"
							value="<?php echo esc_attr( $s['deerlogin_sso_url'] ); ?>"
							class="regular-text"
							placeholder="https://sso.deerlogin.com"
						/>
						<p class="description">仅在开启「身份桥接接口」后供主题或扩展调用 <code>cf_connect_login_url()</code>。</p>
					</div>
				</section>

				<div class="cf-connect-admin-actions">
					<?php submit_button( '保存设置', 'primary', 'submit', false ); ?>
				</div>
			</form>
		</div>
		<?php
	}
}
