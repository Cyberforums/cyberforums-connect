<?php
/**
 * Admin menu registration, asset enqueueing, and settings page rendering.
 *
 * @package CyberforumsConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin UI rendering and registration helpers for Cyberforums_Connect_Settings.
 */
trait Cyberforums_Connect_Settings_Admin_UI_Trait {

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
	 * Register admin settings page via Wenpai_Admin_Menu (L0 suite grouping + standalone fallback).
	 *
	 * @return void
	 */
	public function register_menu() {
		if ( function_exists( 'is_multisite' ) && is_multisite() && class_exists( 'Cyberforums_Connect_Multisite_Store', false ) && Cyberforums_Connect_Multisite_Store::should_hide_subsite_menu() ) {
			return;
		}
		$display = class_exists( 'Cyberforums_Connect_Ecosystem', false )
			? Cyberforums_Connect_Ecosystem::display_meta( $this )
			: array( 'brand' => '赛博论坛连接' );

		if ( class_exists( 'Wenpai_Admin_Menu', false ) ) {
			Wenpai_Admin_Menu::register(
				array(
					'slug'       => self::PAGE_SLUG,
					'label'      => '赛博论坛连接',
					'title'      => $display['brand'],
					'capability' => 'manage_options',
					'render'     => array( $this, 'render_page' ),
				)
			);
			return;
		}

		add_options_page(
			$display['brand'],
			'赛博论坛连接',
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueue admin stylesheet only on plugin settings screen (standalone or WPCY grouped).
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook_suffix ) {
		if ( function_exists( 'wenpai_admin_ui_boot' ) ) {
			wenpai_admin_ui_boot();
		}
		$is_own_page = ( 'settings_page_' . self::PAGE_SLUG === $hook_suffix );
		if ( ! $is_own_page && class_exists( 'Wenpai_Admin_Menu', false ) ) {
			$kit_hook = Wenpai_Admin_Menu::hook( self::PAGE_SLUG );
			if ( '' !== $kit_hook && $kit_hook === (string) $hook_suffix ) {
				$is_own_page = true;
			} elseif ( isset( $_GET['page'] ) && Wenpai_Admin_Menu::owns_page( sanitize_key( (string) $_GET['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$is_own_page = true;
			}
		}
		if ( ! $is_own_page ) {
			return;
		}
		if ( class_exists( 'Wenpai_Admin_Loader', false ) ) {
			Wenpai_Admin_Loader::enqueue(
				array(
					'full' => true,
					'body' => 'cf-connect-admin',
				)
			);
		}
	}

	/**
	 * Build canonical tab URL for the settings page.
	 *
	 * @param string $tab Tab key.
	 * @return string
	 */
	private function tab_url( $tab, $is_network = false ) {
		$clean_tab = ( $is_network && 'network' === $tab ) ? 'network' : self::normalize_tab( $tab );
		if ( $is_network && class_exists( 'Cyberforums_Connect_Multisite_UI', false ) ) {
			return Cyberforums_Connect_Multisite_UI::network_settings_url( array( 'tab' => $clean_tab ) );
		}
		if ( class_exists( 'Wenpai_Admin_Menu', false ) ) {
			return Wenpai_Admin_Menu::url( self::PAGE_SLUG, array( 'tab' => $clean_tab ) );
		}
		return admin_url( 'options-general.php?' . http_build_query( array( 'page' => self::PAGE_SLUG, 'tab' => $clean_tab ) ) );
	}

	/**
	 * Render settings page using Tier-A wenpai-admin-ui 4.0 shell.
	 *
	 * @param bool $is_network Optional Network Admin flag.
	 * @return void
	 */
	public function render_page( $is_network = false ) {
		$is_net = (bool) $is_network || ( function_exists( 'is_network_admin' ) && is_network_admin() );
		if ( ! current_user_can( $is_net ? 'manage_network_options' : 'manage_options' ) ) {
			return;
		}
		if ( function_exists( 'wenpai_admin_ui_boot' ) ) {
			wenpai_admin_ui_boot();
		}
		$s          = $this->get_all( $is_net );
		$raw_tab    = isset( $_GET['tab'] ) ? sanitize_key( (string) $_GET['tab'] ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab        = ( $is_net && 'network' === $raw_tab ) ? 'network' : self::normalize_tab( $raw_tab );
		$post_types = function_exists( 'get_post_types' ) ? get_post_types( array( 'public' => true ), 'objects' ) : array();
		$svg        = static function ( $name ) {
			return class_exists( 'Wenpai_Admin_Icons', false ) ? Wenpai_Admin_Icons::svg( $name ) : '';
		};

		$tabs = array(
			array( 'id' => 'general', 'label' => '基础与开关', 'url' => $this->tab_url( 'general', $is_net ), 'icon_html' => $svg( 'home' ) ),
			array( 'id' => 'content', 'label' => '评论与聚合', 'url' => $this->tab_url( 'content', $is_net ), 'icon_html' => $svg( 'equalizer' ) ),
			array( 'id' => 'feedback', 'label' => '反馈与身份', 'url' => $this->tab_url( 'feedback', $is_net ), 'icon_html' => $svg( 'feedback' ) ),
		);
		if ( $is_net ) {
			$tabs[] = array( 'id' => 'network', 'label' => '文派多站点', 'url' => $this->tab_url( 'network', true ), 'icon_html' => $svg( 'server' ) );
		}
		$tabs[]    = array( 'id' => 'help', 'label' => '帮助与生态', 'url' => $this->tab_url( 'help', $is_net ), 'icon_html' => $svg( 'help' ) );
		$shell     = Cyberforums_Connect_Ecosystem::build_shell_config( $this, $tab, $this->tab_url( 'general', $is_net ), $tabs, $svg );
		$has_shell = class_exists( 'Wenpai_Admin_Shell', false );
		echo $has_shell ? '' : '<div class="wrap wenpai-app">';
		if ( $has_shell ) {
			Wenpai_Admin_Shell::open( $shell );
		}
		$tab_titles = array(
			'general'  => array( '基础与开关', '配置赛博论坛主站地址，并按需开启各独立功能模块。' ),
			'content'  => array( '评论与聚合', '设置文章/产品页评论挂载规则与社区帖子聚合缓存。' ),
			'feedback' => array( '反馈与身份', '配置全站轻反馈入口、白标隐藏策略与可选统一登录接口。' ),
			'network'  => array( '文派多站点策略', '统一管理多站点全网默认社区连接参数、字段锁定与子站菜单策略。' ),
			'help'     => array( '帮助与生态', '查看赛博论坛对接指南、环境诊断摘要与已互联的文派生态插件。' ),
		);
		if ( $has_shell ) {
			Wenpai_Admin_Shell::page_head( $tab_titles[ $tab ][0], $tab_titles[ $tab ][1] );
		}
		if ( function_exists( 'settings_errors' ) ) {
			settings_errors();
		}
		if ( 'help' === $tab ) {
			Cyberforums_Connect_Ecosystem::render_help_tab( $this, $is_net );
			if ( $has_shell ) {
				Wenpai_Admin_Shell::close( $shell );
			} else {
				echo '</div>';
			}
			return;
		}
		$ms_meta = static function ( string $key ) use ( $is_net ): string {
			return class_exists( 'Cyberforums_Connect_Multisite_UI', false ) ? Cyberforums_Connect_Multisite_UI::field_meta_html( $key, $is_net ) : '';
		};
		$ms_ro   = static function ( string $key ) use ( $is_net ): string {
			return ( class_exists( 'Cyberforums_Connect_Multisite_UI', false ) && Cyberforums_Connect_Multisite_UI::is_field_readonly( $key, $is_net ) ) ? ' disabled="disabled"' : '';
		};
		$wpcy_ok = self::is_wpcy_active();
		$wpcy_ro = $wpcy_ok ? '' : ' disabled="disabled"';
		$wl_hide = ! empty( $shell['whitelabel'] );
		if ( class_exists( 'Cyberforums_Connect_Multisite_UI', false ) ) {
			Cyberforums_Connect_Multisite_UI::render_scope_banner( $is_net, Cyberforums_Connect_Multisite_Store::tab_keys( $tab ), $tab );
		}
		$form_action = $is_net ? 'edit.php?action=' . Cyberforums_Connect_Multisite_UI::NETWORK_SAVE_ACTION : 'options.php';
		?>
		<form method="post" action="<?php echo esc_attr( $form_action ); ?>" class="wenpai-stack">
			<?php $is_net ? ( function_exists( 'wp_nonce_field' ) && wp_nonce_field( Cyberforums_Connect_Multisite_UI::NONCE_ACTION ) ) : settings_fields( 'cf_connect_settings_group' ); ?>
			<input type="hidden" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[_active_tab]" value="<?php echo esc_attr( $tab ); ?>" />
			<?php if ( 'network' === $tab && $is_net ) : ?>
				<?php Cyberforums_Connect_Multisite_UI::render_network_tab(); ?>
			<?php elseif ( 'general' === $tab ) : ?>
				<section class="card">
					<div class="card-head">
						<div class="card-head-text">
							<h2>基础连接</h2>
							<p>填写公开赛博论坛地址，所有接口均自动拦截本机与内网地址。</p>
						</div>
					</div>
					<div class="field">
						<label for="cf_connect_forum_url">论坛主站地址<?php echo $ms_meta( 'forum_url' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
						<input
							id="cf_connect_forum_url"
							type="url"
							name="<?php echo esc_attr( self::OPTION_KEY ); ?>[forum_url]"
							value="<?php echo esc_attr( $s['forum_url'] ); ?>"
							placeholder="https://meta.cyberforums.com"<?php echo $ms_ro( 'forum_url' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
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
							<label for="cf_connect_comments_enabled">文章与产品页评论挂载<?php echo $ms_meta( 'comments_enabled' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
							<p class="d">开启后按规则挂载评论区；若站点已启用独立评论插件会自动避让。</p>
						</div>
						<label class="switch">
							<input id="cf_connect_comments_enabled" type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[comments_enabled]" value="1" <?php checked( ! empty( $s['comments_enabled'] ) ); ?> />
							<span></span>
						</label>
					</div>
					<div class="simple-row">
						<div class="simple-row-text">
							<label for="cf_connect_feed_enabled">社区帖子聚合短代码与区块<?php echo $ms_meta( 'feed_enabled' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
							<p class="d">提供 <code>[cyberforums_feed]</code> 短代码与 Gutenberg 区块，带缓存与故障降级。</p>
						</div>
						<label class="switch">
							<input id="cf_connect_feed_enabled" type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[feed_enabled]" value="1" <?php checked( ! empty( $s['feed_enabled'] ) ); ?> />
							<span></span>
						</label>
					</div>
					<div class="simple-row">
						<div class="simple-row-text">
							<label for="cf_connect_feedback_enabled">全站轻反馈入口<?php echo $ms_meta( 'feedback_enabled' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
							<p class="d">提供 <code>[cyberforums_feedback]</code> 预填发帖按钮，自动脱敏且支持白标隐藏。</p>
						</div>
						<label class="switch">
							<input id="cf_connect_feedback_enabled" type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[feedback_enabled]" value="1" <?php checked( ! empty( $s['feedback_enabled'] ) ); ?> />
							<span></span>
						</label>
					</div>
					<div class="simple-row<?php echo $wpcy_ok ? '' : ' is-disabled'; ?>" data-wenpai-requires-plugin="wp-china-yes" data-wenpai-plugin-locked="<?php echo $wpcy_ok ? '0' : '1'; ?>">
						<div class="simple-row-text">
							<label for="cf_connect_oidc_bridge_enabled">身份桥接接口（可选）<?php echo $ms_meta( 'oidc_bridge_enabled' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
							<p class="d">默认关闭；开启后协同文派通行证向主题与扩展提供 <code>cf_connect_login_url()</code> 跨站统一登录接口。</p>
						</div>
						<label class="switch">
							<input id="cf_connect_oidc_bridge_enabled" type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[oidc_bridge_enabled]" value="1" <?php checked( ! empty( $s['oidc_bridge_enabled'] ) ); ?><?php echo $wpcy_ro; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> />
							<span></span>
						</label>
					</div>
					<?php if ( class_exists( 'Wenpai_Admin_UI', false ) ) { Wenpai_Admin_UI::unlock_gate( array( 'requires_plugin' => 'wp-china-yes', 'feature_title' => '文派通行证跨站统一登录协同', 'feature_desc' => '启用文派叶子后解锁跨站统一登录与全套白标继承；公开社区评论、帖子聚合与常规反馈始终免费。', 'inline' => true, 'whitelabel' => $wl_hide ) ); } ?>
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
						<label for="cf_connect_comments_mode">挂载模式<?php echo $ms_meta( 'comments_mode' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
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
						<label for="cf_connect_feed_cache_ttl">缓存时长（秒）<?php echo $ms_meta( 'feed_cache_ttl' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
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
						<label for="cf_connect_feedback_label">按钮文案<?php echo $ms_meta( 'feedback_label' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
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
					<div class="simple-row<?php echo $wpcy_ok ? '' : ' is-disabled'; ?>" data-wenpai-requires-plugin="wp-china-yes" data-wenpai-plugin-locked="<?php echo $wpcy_ok ? '0' : '1'; ?>">
						<div class="simple-row-text">
							<label for="cf_connect_whitelabel">启用白标模式<?php echo $ms_meta( 'whitelabel' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
							<p class="d">开启且未填写自定义反馈地址时，自动隐藏赛博论坛反馈链接。</p>
						</div>
						<label class="switch">
							<input id="cf_connect_whitelabel" type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[whitelabel]" value="1" <?php checked( ! empty( $s['whitelabel'] ) ); ?><?php echo $wpcy_ro; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> />
							<span></span>
						</label>
					</div>
					<div class="field<?php echo $wpcy_ok ? '' : ' is-disabled'; ?>" data-wenpai-requires-plugin="wp-china-yes" data-wenpai-plugin-locked="<?php echo $wpcy_ok ? '0' : '1'; ?>">
						<label for="cf_connect_whitelabel_feedback_url">白标自定义反馈地址（可选）</label>
						<input id="cf_connect_whitelabel_feedback_url" type="url" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[whitelabel_feedback_url]" value="<?php echo esc_attr( $s['whitelabel_feedback_url'] ); ?>" placeholder="https://support.example.com/feedback"<?php echo $wpcy_ro; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> />
					</div>
					<?php if ( class_exists( 'Wenpai_Admin_UI', false ) ) { Wenpai_Admin_UI::unlock_gate( array( 'requires_plugin' => 'wp-china-yes', 'feature_title' => '全套白标继承与自定义反馈入口', 'feature_desc' => '启用文派叶子后解锁白标隐藏与自定义反馈入口配置；常规社区反馈按钮始终免费。', 'inline' => true, 'whitelabel' => $wl_hide ) ); } ?>
				</section>

				<section class="card">
					<div class="card-head">
						<div class="card-head-text">
							<h2>身份桥接设置</h2>
							<p>协同文派通行证与 DeerLogin OIDC 统一登录地址，供主题或扩展按需调用。</p>
						</div>
					</div>
					<div class="field<?php echo $wpcy_ok ? '' : ' is-disabled'; ?>" data-wenpai-requires-plugin="wp-china-yes" data-wenpai-plugin-locked="<?php echo $wpcy_ok ? '0' : '1'; ?>">
						<label for="cf_connect_deerlogin_sso_url">DeerLogin 统一登录地址<?php echo $ms_meta( 'deerlogin_sso_url' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
						<input id="cf_connect_deerlogin_sso_url" type="url" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[deerlogin_sso_url]" value="<?php echo esc_attr( $s['deerlogin_sso_url'] ); ?>" placeholder="https://sso.deerlogin.com"<?php echo $wpcy_ro; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> />
						<?php if ( class_exists( 'Wenpai_Admin_UI', false ) ) { Wenpai_Admin_UI::unlock_gate( array( 'requires_plugin' => 'wp-china-yes', 'feature_title' => '文派通行证跨站统一登录协同', 'feature_desc' => '启用文派叶子后解锁跨站统一登录地址定制与白标协同。', 'inline' => true, 'whitelabel' => $wl_hide ) ); } ?>
						<p class="d">仅在开启「身份桥接接口」后供主题或扩展调用 <code>cf_connect_login_url()</code>。</p>
					</div>
					<div class="simple-row">
						<div class="simple-row-text">
							<label for="cf_connect_delete_data_on_uninstall">卸载插件时清除配置数据</label>
							<p class="d">默认关闭，卸载时仅清理缓存与计划任务；开启后将在删除插件时一并移除已保存设置。</p>
						</div>
						<label class="switch">
							<input id="cf_connect_delete_data_on_uninstall" type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[delete_data_on_uninstall]" value="1" <?php checked( ! empty( $s['delete_data_on_uninstall'] ) ); ?> />
							<span></span>
						</label>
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
