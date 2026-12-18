<?php
/**
 * Module 2: Community feed shortcodes with Transient cache and graceful fallback.
 *
 * @package CyberforumsConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fetches and renders public Discourse topic lists safely.
 */
class Cyberforums_Connect_Feed {

	/**
	 * Hard-blocked private category IDs (Manager, VM, Shenshou, Templates).
	 *
	 * @var array
	 */
	const PRIVATE_CATEGORY_IDS = array( 3, 23, 56, 64 );

	/**
	 * Allowed order values.
	 *
	 * @var array
	 */
	const ALLOWED_ORDERS = array( 'latest', 'top', 'votes' );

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
	 * Register shortcodes when module is enabled.
	 *
	 * @return void
	 */
	public function init() {
		add_shortcode( 'cyberforums_feed', array( $this, 'handle_shortcode' ) );
		add_shortcode( 'cyberforums_embed', array( $this, 'handle_shortcode' ) );
	}

	/**
	 * Shortcode callback for [cyberforums_feed] and [cyberforums_embed].
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function handle_shortcode( $atts = array() ) {
		if ( ! $this->settings->get( 'feed_enabled', true ) ) {
			return '';
		}

		$atts = is_array( $atts ) ? $atts : array();
		return $this->render_feed( $atts );
	}

	/**
	 * Normalize query arguments.
	 *
	 * @param array $raw Raw attributes.
	 * @return array
	 */
	public function normalize_args( array $raw ) {
		$default_cat = (string) $this->settings->get( 'feed_default_category', '' );
		$category    = isset( $raw['category'] ) ? (string) $raw['category'] : $default_cat;
		$category    = trim( preg_replace( '/[^a-zA-Z0-9\/_-]/', '', $category ), '/' );

		$tag = isset( $raw['tag'] ) ? (string) $raw['tag'] : '';
		$tag = strtolower( preg_replace( '/[^a-zA-Z0-9_-]/', '', trim( $tag ) ) );

		$order = isset( $raw['order'] ) ? strtolower( sanitize_key( (string) $raw['order'] ) ) : 'latest';
		if ( ! in_array( $order, self::ALLOWED_ORDERS, true ) ) {
			$order = 'latest';
		}

		$limit = isset( $raw['limit'] ) ? absint( $raw['limit'] ) : 6;
		if ( $limit < 1 ) {
			$limit = 6;
		} elseif ( $limit > 20 ) {
			$limit = 20;
		}

		$title = isset( $raw['title'] ) ? sanitize_text_field( (string) $raw['title'] ) : '';

		return array(
			'category' => $category,
			'tag'      => $tag,
			'order'    => $order,
			'limit'    => $limit,
			'title'    => $title,
		);
	}

	/**
	 * Build public Discourse JSON endpoint URL.
	 *
	 * @param string $forum_url Validated forum base URL.
	 * @param array  $args      Normalized feed args.
	 * @return string
	 */
	public function build_feed_url( $forum_url, array $args ) {
		$base = Cyberforums_Connect_Settings::validate_public_https_url( $forum_url, '' );
		if ( '' === $base ) {
			return '';
		}

		$has_category = ! empty( $args['category'] );
		$has_tag      = ! empty( $args['tag'] );
		$is_top       = 'top' === $args['order'];

		if ( $has_category && $has_tag ) {
			$segments = array_map( 'rawurlencode', explode( '/', $args['category'] ) );
			$path     = '/tags/c/' . implode( '/', $segments ) . '/' . rawurlencode( $args['tag'] ) . ( $is_top ? '/l/top.json' : '.json' );
		} elseif ( $has_tag ) {
			$path = '/tag/' . rawurlencode( $args['tag'] ) . ( $is_top ? '/l/top.json' : '.json' );
		} elseif ( $has_category ) {
			$segments = array_map( 'rawurlencode', explode( '/', $args['category'] ) );
			$path     = '/c/' . implode( '/', $segments ) . ( $is_top ? '/l/top.json' : '.json' );
		} elseif ( $is_top ) {
			$path = '/top.json';
		} else {
			$path = '/latest.json';
		}

		$url = $base . $path;
		if ( 'votes' === $args['order'] ) {
			$url .= '?order=votes';
		}

		return $url;
	}

	/**
	 * Build human-facing browse URL for the feed footer link.
	 *
	 * @param string $forum_url Validated forum base URL.
	 * @param array  $args      Normalized feed args.
	 * @return string
	 */
	public function build_browse_url( $forum_url, array $args ) {
		$base = Cyberforums_Connect_Settings::validate_public_https_url( $forum_url, '' );
		if ( '' === $base ) {
			return '';
		}

		$has_category = ! empty( $args['category'] );
		$has_tag      = ! empty( $args['tag'] );
		$is_top       = 'top' === $args['order'];

		if ( $has_category && $has_tag ) {
			$segments = array_map( 'rawurlencode', explode( '/', $args['category'] ) );
			$url      = $base . '/tags/c/' . implode( '/', $segments ) . '/' . rawurlencode( $args['tag'] ) . ( $is_top ? '/l/top' : '' );
		} elseif ( $has_tag ) {
			$url = $base . '/tag/' . rawurlencode( $args['tag'] ) . ( $is_top ? '/l/top' : '' );
		} elseif ( $has_category ) {
			$segments = array_map( 'rawurlencode', explode( '/', $args['category'] ) );
			$url      = $base . '/c/' . implode( '/', $segments ) . ( $is_top ? '/l/top' : '' );
		} else {
			$url = $is_top ? $base . '/top' : $base . '/latest';
		}

		if ( 'votes' === $args['order'] ) {
			$url .= '?order=votes';
		}

		return $url;
	}

	/**
	 * Parse Discourse JSON payload and strictly filter non-public items.
	 *
	 * @param array  $payload   Decoded JSON array.
	 * @param string $forum_url Validated forum base URL.
	 * @param int    $limit     Maximum topics to return.
	 * @return array
	 */
	public function parse_topics( array $payload, $forum_url, $limit ) {
		if ( empty( $payload['topic_list']['topics'] ) || ! is_array( $payload['topic_list']['topics'] ) ) {
			return array();
		}

		$items = array();

		foreach ( $payload['topic_list']['topics'] as $topic ) {
			if ( ! is_array( $topic ) ) {
				continue;
			}

			if ( isset( $topic['visible'] ) && false === $topic['visible'] ) {
				continue;
			}

			if ( ! empty( $topic['unlisted'] ) || ! empty( $topic['archived'] ) ) {
				continue;
			}

			if ( isset( $topic['archetype'] ) && 'regular' !== (string) $topic['archetype'] ) {
				continue;
			}

			$category_id = isset( $topic['category_id'] ) ? (int) $topic['category_id'] : 0;
			if ( in_array( $category_id, self::PRIVATE_CATEGORY_IDS, true ) ) {
				continue;
			}

			$raw_tags = isset( $topic['tags'] ) && is_array( $topic['tags'] ) ? $topic['tags'] : array();
			$tags     = array();
			$noindex  = false;
			foreach ( $raw_tags as $tag_item ) {
				$tag_name = is_array( $tag_item ) && isset( $tag_item['name'] )
					? (string) $tag_item['name']
					: ( is_string( $tag_item ) ? $tag_item : '' );
				$tag_name = trim( $tag_name );
				if ( 'ai-noindex' === strtolower( $tag_name ) ) {
					$noindex = true;
					break;
				}
				if ( '' !== $tag_name ) {
					$tags[] = $tag_name;
				}
			}

			if ( $noindex ) {
				continue;
			}

			$id    = isset( $topic['id'] ) ? absint( $topic['id'] ) : 0;
			$title = isset( $topic['title'] ) ? trim( (string) $topic['title'] ) : '';
			$slug  = isset( $topic['slug'] ) ? trim( (string) $topic['slug'] ) : 'topic';

			if ( $id <= 0 || '' === $title ) {
				continue;
			}

			$posts_count = isset( $topic['posts_count'] ) ? absint( $topic['posts_count'] ) : 1;
			$reply_count = $posts_count > 0 ? $posts_count - 1 : 0;
			$views       = isset( $topic['views'] ) ? absint( $topic['views'] ) : 0;
			$vote_count  = isset( $topic['vote_count'] ) ? absint( $topic['vote_count'] ) : 0;

			$items[] = array(
				'id'          => $id,
				'title'       => $title,
				'url'         => $forum_url . '/t/' . rawurlencode( $slug ) . '/' . $id,
				'reply_count' => $reply_count,
				'views'       => $views,
				'vote_count'  => $vote_count,
				'tags'        => array_slice( $tags, 0, 3 ),
				'bumped_at'   => isset( $topic['bumped_at'] ) ? (string) $topic['bumped_at'] : '',
			);

			if ( count( $items ) >= $limit ) {
				break;
			}
		}

		return $items;
	}

	/**
	 * Fetch topics using Transient cache.
	 *
	 * @param array $args Normalized feed args.
	 * @return array{ok:bool,items:array,browse_url:string}
	 */
	public function fetch_topics( array $args ) {
		$forum_url  = Cyberforums_Connect_Settings::validate_public_https_url(
			(string) $this->settings->get( 'forum_url', Cyberforums_Connect_Settings::DEFAULT_FORUM_URL ),
			''
		);
		$endpoint   = $this->build_feed_url( $forum_url, $args );
		$browse_url = $this->build_browse_url( $forum_url, $args );

		if ( '' === $endpoint ) {
			return array(
				'ok'         => false,
				'items'      => array(),
				'browse_url' => '',
			);
		}

		$cache_key = 'cf_connect_feed_' . md5( $endpoint . '|' . (int) $args['limit'] );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['ok'], $cached['items'] ) ) {
			return array(
				'ok'         => (bool) $cached['ok'],
				'items'      => is_array( $cached['items'] ) ? $cached['items'] : array(),
				'browse_url' => $browse_url,
			);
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
			set_transient(
				$cache_key,
				array(
					'ok'    => false,
					'items' => array(),
				),
				60
			);
			return array(
				'ok'         => false,
				'items'      => array(),
				'browse_url' => $browse_url,
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status ) {
			set_transient(
				$cache_key,
				array(
					'ok'    => false,
					'items' => array(),
				),
				60
			);
			return array(
				'ok'         => false,
				'items'      => array(),
				'browse_url' => $browse_url,
			);
		}

		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $decoded ) ) {
			set_transient(
				$cache_key,
				array(
					'ok'    => false,
					'items' => array(),
				),
				60
			);
			return array(
				'ok'         => false,
				'items'      => array(),
				'browse_url' => $browse_url,
			);
		}

		$items = $this->parse_topics( $decoded, $forum_url, (int) $args['limit'] );
		$ttl   = absint( $this->settings->get( 'feed_cache_ttl', 600 ) );
		if ( $ttl < 60 ) {
			$ttl = 60;
		} elseif ( $ttl > 86400 ) {
			$ttl = 86400;
		}

		set_transient(
			$cache_key,
			array(
				'ok'    => true,
				'items' => $items,
			),
			$ttl
		);

		return array(
			'ok'         => true,
			'items'      => $items,
			'browse_url' => $browse_url,
		);
	}

	/**
	 * Render community feed HTML.
	 *
	 * @param array $raw_args Raw shortcode or block attributes.
	 * @return string
	 */
	public function render_feed( array $raw_args = array() ) {
		if ( ! $this->settings->get( 'feed_enabled', true ) ) {
			return '';
		}

		wp_enqueue_style( 'cf-connect-frontend' );

		$args   = $this->normalize_args( $raw_args );
		$result = $this->fetch_topics( $args );

		$html = '<div class="cf-connect-feed">';

		if ( '' !== $args['title'] ) {
			$html .= '<div class="cf-connect-feed-header">'
				. '<h3 class="cf-connect-feed-title">' . esc_html( $args['title'] ) . '</h3>'
				. '</div>';
		}

		if ( ! $result['ok'] ) {
			$html .= '<div class="cf-connect-feed-fallback">';
			$html .= '<p class="cf-connect-feed-message">' . esc_html__( '暂时无法获取最新社区帖子，请稍后再试。', 'cyberforums-connect' ) . '</p>';
			if ( '' !== $result['browse_url'] ) {
				$html .= '<a class="cf-connect-feed-more" href="' . esc_url( $result['browse_url'] ) . '" target="_blank" rel="noopener noreferrer">'
					. esc_html__( '直接访问赛博论坛', 'cyberforums-connect' )
					. '</a>';
			}
			$html .= '</div></div>';
			return $html;
		}

		if ( empty( $result['items'] ) ) {
			$html .= '<div class="cf-connect-feed-empty">'
				. '<p class="cf-connect-feed-message">' . esc_html__( '当前条件下暂无公开帖子。', 'cyberforums-connect' ) . '</p>'
				. '</div></div>';
			return $html;
		}

		$html .= '<ul class="cf-connect-feed-list">';
		foreach ( $result['items'] as $item ) {
			$html .= '<li class="cf-connect-feed-item">';
			$html .= '<a class="cf-connect-feed-link" href="' . esc_url( $item['url'] ) . '" target="_blank" rel="noopener noreferrer">'
				. esc_html( $item['title'] )
				. '</a>';

			$meta_parts   = array();
			$meta_parts[] = sprintf( '%d 回复', (int) $item['reply_count'] );
			$meta_parts[] = sprintf( '%d 浏览', (int) $item['views'] );
			if ( (int) $item['vote_count'] > 0 ) {
				$meta_parts[] = sprintf( '%d 票', (int) $item['vote_count'] );
			}

			$html .= '<div class="cf-connect-feed-meta">';
			$html .= '<span class="cf-connect-feed-stats">' . esc_html( implode( ' · ', $meta_parts ) ) . '</span>';

			if ( ! empty( $item['tags'] ) ) {
				$html .= '<span class="cf-connect-feed-tags">';
				foreach ( $item['tags'] as $tag ) {
					$html .= '<span class="cf-connect-feed-tag">' . esc_html( $tag ) . '</span>';
				}
				$html .= '</span>';
			}

			$html .= '</div>';
			$html .= '</li>';
		}
		$html .= '</ul>';

		if ( '' !== $result['browse_url'] ) {
			$html .= '<div class="cf-connect-feed-footer">'
				. '<a class="cf-connect-feed-more" href="' . esc_url( $result['browse_url'] ) . '" target="_blank" rel="noopener noreferrer">'
				. esc_html__( '查看更多讨论', 'cyberforums-connect' )
				. '</a>'
				. '</div>';
		}

		$html .= '</div>';
		return $html;
	}
}
