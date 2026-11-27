<?php
/**
 * Module 2B: Native Gutenberg dynamic block (cyberforums/feed).
 *
 * @package CyberforumsConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the zero-build cyberforums/feed dynamic block.
 */
class Cyberforums_Connect_Blocks {

	/**
	 * Settings instance.
	 *
	 * @var Cyberforums_Connect_Settings
	 */
	private $settings;

	/**
	 * Feed renderer instance.
	 *
	 * @var Cyberforums_Connect_Feed
	 */
	private $feed;

	/**
	 * Constructor.
	 *
	 * @param Cyberforums_Connect_Settings $settings Settings instance.
	 * @param Cyberforums_Connect_Feed     $feed     Feed instance.
	 */
	public function __construct( Cyberforums_Connect_Settings $settings, Cyberforums_Connect_Feed $feed ) {
		$this->settings = $settings;
		$this->feed     = $feed;
	}

	/**
	 * Register block initialization hook.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'init', array( $this, 'register_blocks' ) );
	}

	/**
	 * Register Gutenberg dynamic block cyberforums/feed.
	 *
	 * @return void
	 */
	public function register_blocks() {
		if ( ! $this->settings->get( 'feed_enabled', true ) ) {
			return;
		}

		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		wp_register_script(
			'cf-connect-blocks',
			CF_CONNECT_URL . 'assets/js/cyberforums-connect-blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components' ),
			CF_CONNECT_VERSION,
			true
		);

		wp_register_style(
			'cf-connect-frontend',
			CF_CONNECT_URL . 'assets/css/cyberforums-connect.css',
			array(),
			CF_CONNECT_VERSION
		);

		register_block_type(
			'cyberforums/feed',
			array(
				'api_version'     => 2,
				'editor_script'   => 'cf-connect-blocks',
				'style'           => 'cf-connect-frontend',
				'render_callback' => array( $this, 'render_feed_block' ),
				'attributes'      => array(
					'title'    => array(
						'type'    => 'string',
						'default' => '',
					),
					'category' => array(
						'type'    => 'string',
						'default' => '',
					),
					'tag'      => array(
						'type'    => 'string',
						'default' => '',
					),
					'order'    => array(
						'type'    => 'string',
						'default' => 'latest',
					),
					'limit'    => array(
						'type'    => 'number',
						'default' => 6,
					),
				),
			)
		);
	}

	/**
	 * Server-side render callback for cyberforums/feed block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public function render_feed_block( $attributes ) {
		$attributes = is_array( $attributes ) ? $attributes : array();
		return $this->feed->render_feed( $attributes );
	}
}
