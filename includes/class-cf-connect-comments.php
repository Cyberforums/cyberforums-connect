<?php
/**
 * Module 1: Post / product comments mounting with conflict guard.
 *
 * @package CyberforumsConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mounts product-comments widget or Discourse embed container safely.
 */
class Cyberforums_Connect_Comments {

	/**
	 * Settings instance.
	 *
	 * @var Cyberforums_Connect_Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Cyberforums_Connect_Settings $settings Settings instance.
	 */
	public function __construct( Cyberforums_Connect_Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Register module hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_filter( 'the_content', array( $this, 'append_comments_container' ), 20 );
	}

	/**
	 * Detect whether standalone product-comments or forum-embed is active.
	 *
	 * @param object|null $post Optional post object.
	 * @return bool
	 */
	public function has_conflict( $post = null ) {
		$conflict = false;

		if (
			defined( 'PRODUCT_COMMENTS_VERSION' ) ||
			defined( 'WP_PRODUCT_COMMENTS_VERSION' ) ||
			defined( 'FORUM_EMBED_VERSION' ) ||
			defined( 'CF_FORUM_EMBED_VERSION' ) ||
			function_exists( 'product_comments_render' ) ||
			function_exists( 'forum_embed_render' ) ||
			class_exists( 'Product_Comments' ) ||
			class_exists( 'Forum_Embed' )
		) {
			$conflict = true;
		}

		if ( ! $conflict && function_exists( 'is_plugin_active' ) ) {
			if (
				is_plugin_active( 'product-comments/product-comments.php' ) ||
				is_plugin_active( 'forum-embed/forum-embed.php' )
			) {
				$conflict = true;
			}
		}

		return (bool) apply_filters( 'cf_connect_comments_conflict', $conflict, $post );
	}

	/**
	 * Resolve Discourse category ID for a given post using the mapping table.
	 *
	 * @param object $post Post object.
	 * @return int
	 */
	public function resolve_category_id( $post ) {
		$map = Cyberforums_Connect_Settings::parse_category_map(
			(string) $this->settings->get( 'comments_category_map', '' )
		);

		$category_id = 0;

		if ( ! empty( $map ) && is_object( $post ) ) {
			if ( ! empty( $post->post_name ) ) {
				$slug = sanitize_key( (string) $post->post_name );
				if ( isset( $map[ $slug ] ) ) {
					$category_id = (int) $map[ $slug ];
				}
			}

			if ( 0 === $category_id && ! empty( $post->ID ) && function_exists( 'wp_get_post_terms' ) ) {
				$terms = wp_get_post_terms( (int) $post->ID, array( 'category', 'product_cat' ) );
				if ( is_array( $terms ) ) {
					foreach ( $terms as $term ) {
						if ( is_object( $term ) && ! empty( $term->slug ) ) {
							$term_slug = sanitize_key( (string) $term->slug );
							if ( isset( $map[ $term_slug ] ) ) {
								$category_id = (int) $map[ $term_slug ];
								break;
							}
						}
					}
				}
			}
		}

		return absint( apply_filters( 'cf_connect_comments_category_id', $category_id, $post, $map ) );
	}

	/**
	 * Append comments container to singular post content when enabled and conflict-free.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function append_comments_container( $content ) {
		if ( ! $this->settings->get( 'comments_enabled', false ) ) {
			return $content;
		}

		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$post = get_post();
		if ( ! is_object( $post ) || empty( $post->ID ) ) {
			return $content;
		}

		$allowed_types = (array) $this->settings->get( 'comments_post_types', array( 'post' ) );
		if ( empty( $post->post_type ) || ! in_array( $post->post_type, $allowed_types, true ) ) {
			return $content;
		}

		if ( $this->has_conflict( $post ) ) {
			return $content;
		}

		return $content . $this->render_container( $post );
	}

	/**
	 * Render escaped comments mount container.
	 *
	 * @param object $post Post object.
	 * @return string
	 */
	public function render_container( $post ) {
		$forum_url = Cyberforums_Connect_Settings::validate_public_https_url(
			(string) $this->settings->get( 'forum_url', Cyberforums_Connect_Settings::DEFAULT_FORUM_URL ),
			''
		);
		if ( '' === $forum_url ) {
			return '';
		}

		$mode         = (string) $this->settings->get( 'comments_mode', 'product_comments' );
		$category_id  = $this->resolve_category_id( $post );
		$post_id      = (int) $post->ID;
		$post_url     = function_exists( 'get_permalink' ) ? esc_url_raw( (string) get_permalink( $post_id ) ) : '';
		$container_id = $this->generate_container_id( $post_id );

		if ( 'discourse_embed' === $mode ) {
			$this->enqueue_comments_assets(
				array(
					'containerId' => $container_id,
					'mode'        => 'discourse_embed',
					'forumUrl'    => $forum_url,
					'serviceUrl'  => '',
					'embedUrl'    => $post_url,
					'postId'      => $post_id,
					'categoryId'  => $category_id,
				)
			);

			$attrs = array(
				'id'                  => $container_id,
				'class'               => 'cf-connect-comments cf-connect-comments--discourse',
				'data-cf-mode'        => 'discourse_embed',
				'data-cf-category-id' => $category_id > 0 ? (string) $category_id : '',
			);
			return $this->build_section_html(
				$attrs,
				'<div id="discourse-comments" class="cf-connect-discourse-mount"></div>',
				$forum_url
			);
		}

		$service_url = Cyberforums_Connect_Settings::validate_public_https_url(
			(string) $this->settings->get( 'comments_service_url', Cyberforums_Connect_Settings::DEFAULT_COMMENTS_SERVICE_URL ),
			''
		);
		if ( '' === $service_url ) {
			return '';
		}

		$this->enqueue_comments_assets(
			array(
				'containerId' => $container_id,
				'mode'        => 'product_comments',
				'forumUrl'    => $forum_url,
				'serviceUrl'  => $service_url,
				'embedUrl'    => $post_url,
				'postId'      => $post_id,
				'categoryId'  => $category_id,
			)
		);

		$attrs = array(
			'id'                  => $container_id,
			'class'               => 'cf-connect-comments cf-connect-comments--widget',
			'data-cf-mode'        => 'product_comments',
			'data-cf-post-id'     => (string) $post_id,
			'data-cf-post-url'    => $post_url,
			'data-cf-category-id' => $category_id > 0 ? (string) $category_id : '',
		);

		return $this->build_section_html(
			$attrs,
			'<div class="cf-connect-comments-mount" data-cf-comments-target="1"></div>',
			$forum_url
		);
	}

	/**
	 * Generate a per-render server-issued mount container ID.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private function generate_container_id( $post_id ) {
		try {
			$token = bin2hex( random_bytes( 8 ) );
		} catch ( Exception $e ) {
			$token = substr( md5( uniqid( (string) $post_id, true ) ), 0, 16 );
		}
		return 'cf-connect-comments-' . absint( $post_id ) . '-' . $token;
	}

	/**
	 * Enqueue comments frontend assets and pass server-validated configuration.
	 *
	 * @param array $config Validated comments configuration.
	 * @return void
	 */
	private function enqueue_comments_assets( array $config ) {
		wp_enqueue_style( 'cf-connect-frontend' );
		wp_enqueue_script( 'cf-connect-comments' );

		$flags   = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
		$encoded = function_exists( 'wp_json_encode' )
			? wp_json_encode( $config, $flags )
			: json_encode( $config, $flags );

		if ( is_string( $encoded ) && '' !== $encoded && function_exists( 'wp_add_inline_script' ) ) {
			wp_add_inline_script(
				'cf-connect-comments',
				'window.cfConnectCommentsConfig = ' . $encoded . ';',
				'before'
			);
		}
	}

	/**
	 * Build section wrapper with escaped attributes and noscript fallback.
	 *
	 * @param array  $attrs      HTML attributes.
	 * @param string $inner_html Inner mount markup.
	 * @param string $forum_url  Forum base URL.
	 * @return string
	 */
	private function build_section_html( array $attrs, $inner_html, $forum_url ) {
		$attr_parts = array();
		foreach ( $attrs as $name => $value ) {
			if ( '' === $value ) {
				continue;
			}
			$attr_parts[] = esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
		}

		$fallback = '<noscript><p class="cf-connect-comments-fallback">'
			. '<a href="' . esc_url( $forum_url ) . '" target="_blank" rel="noopener noreferrer">'
			. esc_html__( '前往赛博论坛查看讨论', 'cyberforums-connect' )
			. '</a></p></noscript>';

		return '<section ' . implode( ' ', $attr_parts ) . '>'
			. '<h3 class="cf-connect-comments-heading">' . esc_html__( '社区讨论', 'cyberforums-connect' ) . '</h3>'
			. $inner_html
			. $fallback
			. '</section>';
	}
}
