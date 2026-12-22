<?php
/**
 * Synthetic Chinese-station fixture catalog for Cyberforums Connect (DEMO-STD-2026-21).
 *
 * Strictly zero PII, zero real SSO secrets or API tokens, and zero outbound HTTP.
 *
 * @package CyberforumsConnect
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( 'Cyberforums_Connect_Demo_Catalog', false ) ) {

	/**
	 * Deterministic fixture definitions for empty, demo, error, and multisite states.
	 */
	final class Cyberforums_Connect_Demo_Catalog {

		/**
		 * Tracked single-site options captured before seeding.
		 *
		 * @return string[]
		 */
		public static function tracked_site_options(): array {
			return array(
				Cyberforums_Connect_Settings::OPTION_KEY,
				Cyberforums_Connect_Telemetry::OPT_IN_OPTION,
			);
		}

		/**
		 * Tracked Multisite network options captured before seeding.
		 *
		 * @return string[]
		 */
		public static function tracked_network_options(): array {
			return array(
				Cyberforums_Connect_Settings::OPTION_KEY,
				Cyberforums_Connect_Multisite_Store::NETWORK_ENABLED_OPTION,
				'wenpai_core_hide_subsite_menu_cyberforums-connect',
			);
		}

		/**
		 * Build fixture payload for a target state.
		 *
		 * @param string $state Target state: empty|demo|error|multisite.
		 * @return array<string, mixed>
		 */
		public static function fixture_for_state( string $state ): array {
			$base = Cyberforums_Connect_Settings::defaults();

			if ( 'empty' === $state ) {
				$empty = array_merge(
					$base,
					array(
						'comments_enabled'    => false,
						'feed_enabled'        => false,
						'feedback_enabled'    => false,
						'oidc_bridge_enabled' => false,
					)
				);
				return array(
					'settings' => $empty,
					'stats'    => array(
						'cached_topics' => 0,
						'notice_level'  => '',
						'notice_text'   => '',
					),
				);
			}

			if ( 'error' === $state ) {
				$err = array_merge(
					$base,
					array(
						'forum_url'           => Cyberforums_Connect_Settings::DEFAULT_FORUM_URL,
						'comments_enabled'    => true,
						'feed_enabled'        => true,
						'feedback_enabled'    => true,
						'oidc_bridge_enabled' => false,
						'feed_cache_ttl'      => 300,
					)
				);
				return array(
					'settings' => $err,
					'stats'    => array(
						'cached_topics' => 0,
						'degraded'      => true,
						'notice_level'  => 'warn',
						'notice_text'   => '演示异常态：远端社区聚合接口暂不可达，已自动回退本地缓存快照，前台页面渲染不受影响。',
					),
				);
			}

			$rich = array_merge(
				$base,
				array(
					'forum_url'                => Cyberforums_Connect_Settings::DEFAULT_FORUM_URL,
					'comments_enabled'         => true,
					'feed_enabled'             => true,
					'feedback_enabled'         => true,
					'oidc_bridge_enabled'      => true,
					'comments_mode'            => 'product_comments',
					'comments_service_url'     => Cyberforums_Connect_Settings::DEFAULT_COMMENTS_SERVICE_URL,
					'comments_post_types'      => array( 'post', 'page' ),
					'comments_category_map'    => "wordpress=15\nwpsss=18\nwpbee=21",
					'feed_default_category'    => 'wordpress',
					'feed_cache_ttl'           => 900,
					'feedback_category_id'     => 14,
					'feedback_tags'            => 'question,wordpress',
					'feedback_label'           => '前往文派社区交流',
					'feedback_auto_append'     => true,
					'whitelabel'               => false,
					'whitelabel_feedback_url'  => '',
					'deerlogin_sso_url'        => Cyberforums_Connect_Settings::DEFAULT_DEERLOGIN_SSO_URL,
					'delete_data_on_uninstall' => false,
				)
			);

			if ( 'multisite' === $state ) {
				return array(
					'settings'        => $rich,
					'network'         => $rich,
					'locked'          => array( 'forum_url', 'deerlogin_sso_url', 'whitelabel' ),
					'blog_2_override' => array(
						'feed_cache_ttl' => 1800,
						'feedback_label' => '前往子站产品社区讨论',
					),
					'stats'           => array(
						'cached_topics' => 24,
						'site_count'    => 2,
						'notice_level'  => '',
						'notice_text'   => '',
					),
				);
			}

			return array(
				'settings' => $rich,
				'stats'    => array(
					'cached_topics' => 12,
					'notice_level'  => '',
					'notice_text'   => '',
				),
			);
		}
	}
}
