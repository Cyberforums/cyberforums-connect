<?php
/**
 * Multisite M1 Network Admin page and Wenpai_Admin_UI v0.16.2 helpers for Cyberforums Connect.
 *
 * Uses multisite_scope_banner, field_provenance_badge, network_lock_toggle,
 * and network_hide_subsite_menu_row with 文派多站点 terminology.
 *
 * @package CyberforumsConnect
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( 'Cyberforums_Connect_Multisite_UI', false ) ) {

	/**
	 * Renders Network Admin settings workbench and subsite provenance/scope controls.
	 */
	final class Cyberforums_Connect_Multisite_UI {

		const NETWORK_PAGE_SLUG   = 'cyberforums-connect-network';
		const NETWORK_SAVE_ACTION = 'cf_connect_save_network';
		const NONCE_ACTION        = 'cf_connect_network_settings';

		/**
		 * Register Network Admin menu, save endpoint, and stylesheet loader.
		 *
		 * @param Cyberforums_Connect_Settings $settings Settings service.
		 * @return void
		 */
		public static function init( Cyberforums_Connect_Settings $settings ): void {
			if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				return;
			}
			Cyberforums_Connect_Multisite_Store::register_cleanup_hook();

			if ( ! function_exists( 'add_action' ) ) {
				return;
			}
			add_action(
				'network_admin_menu',
				static function () use ( $settings ): void {
					self::register_network_menu( $settings );
				}
			);
			add_action(
				'network_admin_edit_' . self::NETWORK_SAVE_ACTION,
				static function () use ( $settings ): void {
					self::handle_network_save( $settings );
				}
			);
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_network_assets' ) );
		}

		/**
		 * Register Network Admin submenu under Network Settings (`settings.php`).
		 *
		 * @param Cyberforums_Connect_Settings $settings Settings service.
		 * @return void
		 */
		public static function register_network_menu( Cyberforums_Connect_Settings $settings ): void {
			if ( ! function_exists( 'add_submenu_page' ) ) {
				return;
			}
			$display = class_exists( 'Cyberforums_Connect_Ecosystem', false )
				? Cyberforums_Connect_Ecosystem::display_meta( $settings )
				: array( 'brand' => '赛博论坛连接' );

			add_submenu_page(
				'settings.php',
				$display['brand'] . ' · 文派多站点',
				'赛博论坛连接',
				'manage_network_options',
				self::NETWORK_PAGE_SLUG,
				static function () use ( $settings ): void {
					$settings->render_page( true );
				}
			);
		}

		/**
		 * Enqueue Wenpai_Admin_UI assets on the Network Admin page.
		 *
		 * @param string $hook_suffix Current admin hook suffix.
		 * @return void
		 */
		public static function enqueue_network_assets( $hook_suffix ): void {
			$page = isset( $_GET['page'] ) ? sanitize_key( (string) $_GET['page'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( 'settings_page_' . self::NETWORK_PAGE_SLUG !== (string) $hook_suffix && self::NETWORK_PAGE_SLUG !== $page ) {
				return;
			}
			if ( function_exists( 'wenpai_admin_ui_boot' ) ) {
				wenpai_admin_ui_boot();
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
		 * Build canonical Network Admin settings URL.
		 *
		 * @param array<string, string> $args Optional query args.
		 * @return string
		 */
		public static function network_settings_url( array $args = array() ): string {
			$query = array_merge( array( 'page' => self::NETWORK_PAGE_SLUG ), $args );
			if ( function_exists( 'network_admin_url' ) && function_exists( 'add_query_arg' ) ) {
				return (string) add_query_arg( $query, network_admin_url( 'settings.php' ) );
			}
			return 'settings.php?' . http_build_query( $query );
		}

		/**
		 * Lockable field catalog for Network Admin governance view.
		 *
		 * @return array<string, array{label: string, meta: string}>
		 */
		public static function lock_catalog(): array {
			return array(
				'forum_url'                => array( 'label' => '论坛主站地址', 'meta' => '基础与开关' ),
				'comments_enabled'         => array( 'label' => '文章与产品页评论挂载', 'meta' => '基础与开关' ),
				'feed_enabled'             => array( 'label' => '社区帖子聚合短代码与区块', 'meta' => '基础与开关' ),
				'feedback_enabled'         => array( 'label' => '全站轻反馈入口', 'meta' => '基础与开关' ),
				'oidc_bridge_enabled'      => array( 'label' => '身份桥接接口', 'meta' => '基础与开关' ),
				'comments_mode'            => array( 'label' => '挂载模式', 'meta' => '评论与聚合' ),
				'comments_service_url'     => array( 'label' => '评论挂件服务地址', 'meta' => '评论与聚合' ),
				'comments_post_types'      => array( 'label' => '启用的内容类型', 'meta' => '评论与聚合' ),
				'comments_category_map'    => array( 'label' => '产品或分类映射表', 'meta' => '评论与聚合' ),
				'feed_default_category'    => array( 'label' => '默认板块标识', 'meta' => '评论与聚合' ),
				'feed_cache_ttl'           => array( 'label' => '缓存时长', 'meta' => '评论与聚合' ),
				'feedback_category_id'     => array( 'label' => '默认反馈板块 ID', 'meta' => '反馈与身份' ),
				'feedback_tags'            => array( 'label' => '默认标签', 'meta' => '反馈与身份' ),
				'feedback_label'           => array( 'label' => '按钮文案', 'meta' => '反馈与身份' ),
				'feedback_auto_append'     => array( 'label' => '正文底部自动显示轻反馈入口', 'meta' => '反馈与身份' ),
				'whitelabel'               => array( 'label' => '启用白标模式', 'meta' => '反馈与身份' ),
				'whitelabel_feedback_url'  => array( 'label' => '白标自定义反馈地址', 'meta' => '反馈与身份' ),
				'deerlogin_sso_url'        => array( 'label' => 'DeerLogin 统一登录地址', 'meta' => '反馈与身份' ),
				'delete_data_on_uninstall' => array( 'label' => '卸载插件时清除配置数据', 'meta' => '反馈与身份' ),
			);
		}

		/**
		 * Resolve subsite field provenance ('constant'|'network_locked'|'site_override'|'network_default').
		 *
		 * @param string $key Field key.
		 * @return string
		 */
		public static function field_provenance( string $key ): string {
			$consts = Cyberforums_Connect_Multisite_Store::constant_map();
			if ( isset( $consts[ $key ] ) && defined( $consts[ $key ] ) ) {
				return 'constant';
			}
			if ( Cyberforums_Connect_Multisite_Store::is_key_locked( $key ) ) {
				return 'network_locked';
			}
			$site_raw = Cyberforums_Connect_Multisite_Store::read_site_raw();
			if ( array_key_exists( $key, $site_raw ) ) {
				$net_all = Cyberforums_Connect_Multisite_Store::get_all( true );
				if ( ! array_key_exists( $key, $net_all ) || $site_raw[ $key ] !== $net_all[ $key ] ) {
					return 'site_override';
				}
			}
			return 'network_default';
		}

		/**
		 * Summarize locked, inherited, and overridden counts for a set of keys.
		 *
		 * @param string[] $keys Field keys.
		 * @return array{locked: int, inherited: int, overridden: int}
		 */
		public static function provenance_summary( array $keys ): array {
			$counts = array(
				'locked'     => 0,
				'inherited'  => 0,
				'overridden' => 0,
			);
			foreach ( $keys as $key ) {
				$src = self::field_provenance( (string) $key );
				if ( 'constant' === $src || 'network_locked' === $src ) {
					++$counts['locked'];
				} elseif ( 'site_override' === $src ) {
					++$counts['overridden'];
				} else {
					++$counts['inherited'];
				}
			}
			return $counts;
		}

		/**
		 * Render Wenpai_Admin_UI multisite_scope_banner and optional demo notice.
		 *
		 * @param bool     $is_network True when rendering Network Admin.
		 * @param string[] $keys       Keys displayed on the current tab.
		 * @param string   $tab        Current tab slug.
		 * @return void
		 */
		public static function render_scope_banner( bool $is_network, array $keys = array(), string $tab = 'general' ): void {
			if ( class_exists( 'Cyberforums_Connect_Demo_Fixtures', false ) ) {
				$notice = Cyberforums_Connect_Demo_Fixtures::active_notice();
				if ( is_array( $notice ) && class_exists( 'Wenpai_Admin_UI', false ) && method_exists( 'Wenpai_Admin_UI', 'notice' ) ) {
					Wenpai_Admin_UI::notice( $notice );
				}
			}
			if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				return;
			}
			if ( ! class_exists( 'Wenpai_Admin_UI', false ) || ! method_exists( 'Wenpai_Admin_UI', 'multisite_scope_banner' ) ) {
				return;
			}
			if ( $is_network ) {
				Wenpai_Admin_UI::multisite_scope_banner( array( 'scope' => 'network' ) );
				return;
			}
			if ( ! Cyberforums_Connect_Multisite_Store::is_network_enabled() ) {
				return;
			}
			$target_keys = array() !== $keys ? $keys : array_keys( Cyberforums_Connect_Multisite_Store::defaults() );
			$summary     = self::provenance_summary( $target_keys );
			Wenpai_Admin_UI::multisite_scope_banner(
				array(
					'scope'           => 'site',
					'locked_count'    => $summary['locked'],
					'inherited_count' => $summary['inherited'],
					'network_url'     => self::network_settings_url( array( 'tab' => $tab ) ),
				)
			);
		}

		/**
		 * Return inline provenance pill (subsite) or lock toggle (Network Admin) HTML.
		 *
		 * @param string $key        Field key.
		 * @param bool   $is_network Whether currently rendering Network Admin.
		 * @return string
		 */
		public static function field_meta_html( string $key, bool $is_network ): string {
			if ( '' === $key || ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				return '';
			}
			if ( $is_network ) {
				if ( ! class_exists( 'Wenpai_Admin_UI', false ) || ! method_exists( 'Wenpai_Admin_UI', 'network_lock_toggle_html' ) ) {
					return '';
				}
				$consts   = Cyberforums_Connect_Multisite_Store::constant_map();
				$disabled = isset( $consts[ $key ] ) && defined( $consts[ $key ] );
				$locked   = in_array( $key, Cyberforums_Connect_Multisite_Store::get_locked_keys(), true );
				return ' ' . Wenpai_Admin_UI::network_lock_toggle_html(
					$key,
					$locked,
					'_wenpai_locked_keys[]',
					array( 'disabled' => $disabled )
				);
			}
			if ( ! Cyberforums_Connect_Multisite_Store::is_network_enabled() ) {
				return '';
			}
			if ( ! class_exists( 'Wenpai_Admin_UI', false ) || ! method_exists( 'Wenpai_Admin_UI', 'field_provenance_badge_html' ) ) {
				return '';
			}
			$source = self::field_provenance( $key );
			$labels = array(
				'constant'        => '由 wp-config.php 锁定',
				'network_locked'  => '全网锁定',
				'network_default' => '继承全网',
				'site_override'   => '子站自定义',
			);
			return ' ' . Wenpai_Admin_UI::field_provenance_badge_html(
				$source,
				array(
					'label'     => isset( $labels[ $source ] ) ? $labels[ $source ] : '',
					'field_key' => $key,
				)
			);
		}

		/**
		 * Check whether a field control must be rendered disabled/read-only.
		 *
		 * @param string $key        Field key.
		 * @param bool   $is_network Whether in Network Admin.
		 * @return bool
		 */
		public static function is_field_readonly( string $key, bool $is_network ): bool {
			$consts = Cyberforums_Connect_Multisite_Store::constant_map();
			if ( isset( $consts[ $key ] ) && defined( $consts[ $key ] ) ) {
				return true;
			}
			if ( ! $is_network && Cyberforums_Connect_Multisite_Store::is_network_enabled() ) {
				return Cyberforums_Connect_Multisite_Store::is_key_locked( $key );
			}
			return false;
		}

		/**
		 * Render the dedicated `network` governance tab in Network Admin.
		 *
		 * @return void
		 */
		public static function render_network_tab(): void {
			$net_enabled = Cyberforums_Connect_Multisite_Store::is_network_enabled();
			$locked_keys = Cyberforums_Connect_Multisite_Store::get_locked_keys();
			$catalog     = self::lock_catalog();
			$has_ui      = class_exists( 'Wenpai_Admin_UI', false );

			if ( $has_ui ) {
				Wenpai_Admin_UI::card_open(
					array(
						'title' => '文派多站点默认策略与子站菜单',
						'desc'  => '集中设置全网默认社区连接参数，按字段锁定关键安全项，并控制子站管理员菜单可见性。',
						'icon'  => 'server',
					)
				);
				$switch_ctl = class_exists( 'Wenpai_Admin_Settings', false )
					? Wenpai_Admin_Settings::switch_html(
						array(
							'id'      => 'cf_connect_network_enabled',
							'name'    => 'cf_connect_network_enabled',
							'checked' => $net_enabled,
						)
					)
					: '<input id="cf_connect_network_enabled" type="checkbox" name="cf_connect_network_enabled" value="1"' . checked( $net_enabled, true, false ) . ' />';
				$net_tip = method_exists( 'Wenpai_Admin_UI', 'tip_html' )
					? Wenpai_Admin_UI::tip_html(
						array(
							'text'  => '开启后各子站自动继承网络后台默认配置；未锁定的字段仍允许子站管理员按需覆盖。',
							'label' => '查看「启用文派多站点统一默认配置」说明',
						)
					)
					: '';
				echo '<div class="wenpai-field wenpai-field--toggle field wenpai-field--row wenpai-field--center">'
					. '<div class="field-label"><label class="wenpai-field__label" for="cf_connect_network_enabled">启用文派多站点统一默认配置</label>' . $net_tip . '</div>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside kit helper.
					. '<div class="field-ctl">' . $switch_ctl . '</div>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside kit helper.
					. '</div>';
				if ( method_exists( 'Wenpai_Admin_UI', 'network_hide_subsite_menu_row' ) ) {
					Wenpai_Admin_UI::network_hide_subsite_menu_row(
						array(
							'checked' => Cyberforums_Connect_Multisite_Store::is_subsite_menu_hidden(),
						)
					);
				}
			}

			if ( $has_ui && method_exists( 'Wenpai_Admin_UI', 'multisite_lock_picker_html' ) ) {
				$picker_items = array();
				foreach ( $catalog as $opt_key => $meta ) {
					$picker_items[ $opt_key ] = array(
						'label' => $meta['label'],
						'group' => $meta['meta'],
					);
				}
				$picker_html = Wenpai_Admin_UI::multisite_lock_picker_html(
					array(
						'id'                 => 'cf-connect-lock-picker',
						'name'               => '_wenpai_locked_keys[]',
						'items'              => $picker_items,
						'selected'           => $locked_keys,
						'search_placeholder' => '筛选配置项名称或分组',
						'columns'            => 2,
					)
				);
				echo '<div class="wenpai-field field wenpai-field--row">'
					. '<div class="field-label"><label class="wenpai-field__label" for="cf-connect-lock-picker-search">全网锁定字段清单</label></div>'
					. '<div class="field-ctl">' . $picker_html . '</div>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside kit helper.
					. '</div>';
			} else {
				echo '<div class="field"><div class="field-label">全网锁定字段清单</div><div class="field-ctl">';
				foreach ( $catalog as $opt_key => $meta ) {
					$is_checked = in_array( $opt_key, $locked_keys, true );
					echo '<label class="chk"><input type="checkbox" name="_wenpai_locked_keys[]" value="' . esc_attr( $opt_key ) . '" ' . checked( $is_checked, true, false ) . ' /><span>' . esc_html( $meta['label'] ) . '</span></label>';
				}
				echo '</div></div>';
			}
			if ( $has_ui ) {
				Wenpai_Admin_UI::card_foot(
					array(
						'start'   => true,
						'actions' => array(
							array(
								'label'   => '保存网络设置',
								'variant' => 'primary',
								'type'    => 'submit',
							),
						),
					)
				);
				Wenpai_Admin_UI::card_close();
			}
		}

		/**
		 * Handle Network Admin POST submission (`edit.php?action=cf_connect_save_network`).
		 *
		 * @param Cyberforums_Connect_Settings $settings Settings service.
		 * @return void
		 */
		public static function handle_network_save( Cyberforums_Connect_Settings $settings ): void {
			if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_network_options' ) ) {
				wp_die( esc_html__( '权限不足，需要多站点网络超级管理员权限。', 'cyberforums-connect' ) );
				return;
			}
			check_admin_referer( self::NONCE_ACTION );

			$raw_input  = isset( $_POST[ Cyberforums_Connect_Settings::OPTION_KEY ] ) && is_array( $_POST[ Cyberforums_Connect_Settings::OPTION_KEY ] )
				? wp_unslash( $_POST[ Cyberforums_Connect_Settings::OPTION_KEY ] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				: array();
			$active_tab = isset( $raw_input['_active_tab'] ) ? sanitize_key( (string) $raw_input['_active_tab'] ) : 'general';

			$submitted_locks = array();
			if ( isset( $_POST['_wenpai_locked_keys'] ) && is_array( $_POST['_wenpai_locked_keys'] ) ) {
				foreach ( wp_unslash( $_POST['_wenpai_locked_keys'] ) as $lk ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
					$submitted_locks[] = sanitize_key( (string) $lk );
				}
			}

			if ( 'network' === $active_tab ) {
				$net_enabled = ! empty( $_POST['cf_connect_network_enabled'] ) ? 1 : 0;
				if ( function_exists( 'update_site_option' ) ) {
					update_site_option( Cyberforums_Connect_Multisite_Store::NETWORK_ENABLED_OPTION, $net_enabled );
				}
				$hide_menu = ! empty( $_POST['_wenpai_hide_subsite_menu'] );
				Cyberforums_Connect_Multisite_Store::set_subsite_menu_hidden( $hide_menu );
				Cyberforums_Connect_Multisite_Store::set_locked_keys( $submitted_locks );
			} else {
				$base_net                 = Cyberforums_Connect_Multisite_Store::get_all( true );
				$merged_in                = array_merge( $base_net, $raw_input );
				$merged_in['_active_tab'] = $active_tab;
				$sanitized                = $settings->sanitize( $merged_in, true );
				Cyberforums_Connect_Multisite_Store::save_network_values( $sanitized );

				$tab_keys = Cyberforums_Connect_Multisite_Store::tab_keys( $active_tab );
				$scoped   = array_values( array_intersect( $tab_keys, $submitted_locks ) );
				$others   = array_values( array_diff( Cyberforums_Connect_Multisite_Store::get_locked_keys(), $tab_keys ) );
				Cyberforums_Connect_Multisite_Store::set_locked_keys( array_merge( $others, $scoped ) );
			}

			wp_safe_redirect(
				self::network_settings_url(
					array(
						'tab'     => $active_tab,
						'updated' => 'true',
					)
				)
			);
			exit;
		}
	}
}
