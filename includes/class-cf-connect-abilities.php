<?php
/**
 * WordPress 6.9+ Core Abilities and EcoServiceGuard bridge for Cyberforums Connect.
 *
 * Exposes a single read-only diagnostic ability (`cyberforums-connect/status`)
 * gated by `manage_options` and returning non-secret configuration flags only.
 *
 * @package CyberforumsConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read-only WP 6.9+ Ability and canonical EcoServiceGuard helper.
 */
class Cyberforums_Connect_Abilities {

	const CATEGORY       = 'cyberforums-connect';
	const ABILITY_STATUS = 'cyberforums-connect/status';
	const ECO_OPTION_KEY = 'cf_connect_eco_services';

	/**
	 * Canonical WenPai ecosystem service IDs used by Cyberforums Connect.
	 *
	 * @var array<int, string>
	 */
	const DECLARED_SERVICES = array(
		'wpbridge_updates',
		'deerlogin_sso',
	);

	/** @var Cyberforums_Connect_Settings|null */
	private $settings;

	/** @var \WenPai\PluginCore\Ecosystem\EcoServiceGuard|null */
	private static $eco_guard = null;

	/**
	 * Constructor.
	 *
	 * @param Cyberforums_Connect_Settings|null $settings Settings service.
	 */
	public function __construct( $settings = null ) {
		$this->settings = $settings;
	}

	/**
	 * Register WP 6.9+ Abilities API hooks.
	 *
	 * @return void
	 */
	public function init() {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ), 20 );
	}

	/**
	 * Return shared EcoServiceGuard instance for Cyberforums Connect canonical services.
	 *
	 * @param bool $fresh Force re-instantiation (for unit tests).
	 * @return \WenPai\PluginCore\Ecosystem\EcoServiceGuard|null
	 */
	public static function eco_service_guard( $fresh = false ) {
		if ( ! class_exists( '\WenPai\PluginCore\Ecosystem\EcoServiceGuard' ) ) {
			return null;
		}
		if ( $fresh || null === self::$eco_guard ) {
			self::$eco_guard = new \WenPai\PluginCore\Ecosystem\EcoServiceGuard(
				'cyberforums-connect',
				self::DECLARED_SERVICES,
				array(
					'option_key' => self::ECO_OPTION_KEY,
					'env_prefix' => 'CF_CONNECT',
				)
			);
		}
		return self::$eco_guard;
	}

	/**
	 * Check whether a declared canonical ecosystem service is currently enabled.
	 *
	 * @param string $service_id Canonical catalog service ID.
	 * @return bool
	 */
	public static function is_eco_service_enabled( $service_id ) {
		$guard = self::eco_service_guard();
		if ( null === $guard ) {
			return true;
		}
		return $guard->is_service_enabled( (string) $service_id );
	}

	/**
	 * Register `cyberforums-connect` ability category.
	 *
	 * @return void
	 */
	public function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		if ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( self::CATEGORY ) ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => function_exists( '__' ) ? __( '赛博论坛连接', 'cyberforums-connect' ) : '赛博论坛连接',
				'description' => function_exists( '__' ) ? __( '赛博论坛连接运行状态与安全开关只读诊断工具。', 'cyberforums-connect' ) : '赛博论坛连接运行状态与安全开关只读诊断工具。',
			)
		);
	}

	/**
	 * Register read-only `cyberforums-connect/status` ability.
	 *
	 * @return void
	 */
	public function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		if ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::ABILITY_STATUS ) ) {
			return;
		}
		wp_register_ability(
			self::ABILITY_STATUS,
			array(
				'label'               => function_exists( '__' ) ? __( '赛博论坛连接状态诊断', 'cyberforums-connect' ) : '赛博论坛连接状态诊断',
				'description'         => '返回赛博论坛连接版本号、双核套件版本、评论与聚合模块开关等非敏感状态摘要。只读，不返回任何凭据或密钥。',
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => true,
				),
				'permission_callback' => array( __CLASS__, 'check_permission' ),
				'execute_callback'    => array( $this, 'execute_status' ),
				'meta'                => array(
					'public'       => true,
					'show_in_rest' => true,
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);
	}

	/**
	 * Enforce administrator capability gate.
	 *
	 * @return bool
	 */
	public static function check_permission() {
		return function_exists( 'current_user_can' ) && current_user_can( 'manage_options' );
	}

	/**
	 * Return read-only, non-secret status summary for Cyberforums Connect.
	 *
	 * @param mixed $input Optional input (unused).
	 * @return array<string, mixed>
	 */
	public function execute_status( $input = null ) {
		unset( $input );

		$opts = array();
		if ( null !== $this->settings && method_exists( $this->settings, 'get_all' ) ) {
			$opts = $this->settings->get_all();
		} elseif ( function_exists( 'get_option' ) ) {
			$raw  = get_option( 'cf_connect_settings', array() );
			$opts = is_array( $raw ) ? $raw : array();
		}

		$forum_url  = isset( $opts['forum_url'] ) ? (string) $opts['forum_url'] : '';
		$forum_host = '' !== $forum_url && function_exists( 'wp_parse_url' )
			? (string) wp_parse_url( $forum_url, PHP_URL_HOST )
			: '';

		$kit_info  = function_exists( 'wenpai_admin_ui_info' ) ? wenpai_admin_ui_info() : array();
		$core_info = function_exists( 'wenpai_plugin_core_info' ) ? wenpai_plugin_core_info() : array();

		$eco_states = array();
		$guard      = self::eco_service_guard();
		foreach ( self::DECLARED_SERVICES as $sid ) {
			$eco_states[ $sid ] = null !== $guard ? $guard->is_service_enabled( $sid ) : true;
		}

		return array(
			'plugin'                 => 'cyberforums-connect',
			'version'                => defined( 'CF_CONNECT_VERSION' ) ? (string) CF_CONNECT_VERSION : '',
			'active'                 => true,
			'kit_version'            => isset( $kit_info['version'] ) ? (string) $kit_info['version'] : '',
			'core_version'           => isset( $core_info['version'] ) ? (string) $core_info['version'] : '',
			'updater_via_plugincore' => class_exists( '\WenPai\PluginCore\Updater\UpdaterClient' ),
			'forum_host'             => $forum_host,
			'comments_enabled'       => ! empty( $opts['comments_enabled'] ),
			'comments_mode'          => isset( $opts['comments_mode'] ) ? (string) $opts['comments_mode'] : 'product_comments',
			'feed_enabled'           => ! empty( $opts['feed_enabled'] ),
			'feedback_enabled'       => ! empty( $opts['feedback_enabled'] ),
			'oidc_bridge_enabled'    => ! empty( $opts['oidc_bridge_enabled'] ),
			'whitelabel'             => ! empty( $opts['whitelabel'] ),
			'eco_services'           => $eco_states,
		);
	}
}
