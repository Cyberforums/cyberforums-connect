<?php
/**
 * Module 3: Lightweight feedback entry with redacted prefill and white-label guard.
 *
 * @package CyberforumsConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders sanitized forum feedback links and optional post footer entry.
 */
class Cyberforums_Connect_Feedback {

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
	 * Register shortcode and optional post footer filter.
	 *
	 * @return void
	 */
	public function init() {
		add_shortcode( 'cyberforums_feedback', array( $this, 'handle_shortcode' ) );
		add_filter( 'the_content', array( $this, 'maybe_append_feedback' ), 25 );
	}

	/**
	 * Redact sensitive patterns (emails, IPs, tokens, wp-admin paths) from prefill text.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	public static function redact_text( $text ) {
		if ( ! is_string( $text ) || '' === $text ) {
			return '';
		}

		// Strip email addresses.
		$text = preg_replace( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[已脱敏]', $text );

		// Strip /wp-admin paths and query parameters.
		$text = preg_replace( '#https?://[^\s]*/wp-admin[^\s]*#i', '[已脱敏]', $text );
		$text = preg_replace( '#/wp-admin[^\s]*#i', '[已脱敏]', $text );

		// Strip common secret / token patterns.
		$text = preg_replace( '/\b(sk-[A-Za-z0-9_\-]{12,}|ghp_[A-Za-z0-9]{16,}|Bearer\s+[A-Za-z0-9._\-]{12,})\b/i', '[已脱敏]', $text );
		$text = preg_replace( '/([?&](?:token|key|secret|nonce|password|auth|api_key)=)[^&\s]+/i', '$1[已脱敏]', $text );

		// Strip IPv4 addresses.
		$text = preg_replace( '/\b(?:\d{1,3}\.){3}\d{1,3}\b/', '[已脱敏]', $text );

		return trim( $text );
	}

	/**
	 * Build redacted prefill feedback URL with white-label protection.
	 *
	 * @param array $args Optional overrides (category_id, tags, title, body, page_url).
	 * @return string Empty string when hidden by white-label or invalid config.
	 */
	public function build_feedback_url( array $args = array() ) {
		if ( ! $this->settings->get( 'feedback_enabled', true ) ) {
			return '';
		}

		$display    = class_exists( 'Cyberforums_Connect_Ecosystem', false )
			? Cyberforums_Connect_Ecosystem::display_meta( $this->settings )
			: array(
				'whitelabel'   => (bool) $this->settings->get( 'whitelabel', false ),
				'hide_links'   => false,
				'feedback_url' => '',
			);
		$whitelabel = (bool) $this->settings->get( 'whitelabel', false )
			|| ! empty( $display['whitelabel'] )
			|| ! empty( $display['hide_links'] );

		if ( $whitelabel ) {
			$override = Cyberforums_Connect_Settings::validate_public_https_url(
				(string) $this->settings->get( 'whitelabel_feedback_url', '' ),
				''
			);
			if ( '' !== $override ) {
				return $override;
			}
			return ! empty( $display['feedback_url'] ) ? (string) $display['feedback_url'] : '';
		}

		$forum_url = Cyberforums_Connect_Settings::validate_public_https_url(
			(string) $this->settings->get( 'forum_url', Cyberforums_Connect_Settings::DEFAULT_FORUM_URL ),
			''
		);
		if ( '' === $forum_url ) {
			return '';
		}

		$category_id = isset( $args['category_id'] )
			? absint( $args['category_id'] )
			: absint( $this->settings->get( 'feedback_category_id', 14 ) );
		if ( $category_id <= 0 ) {
			$category_id = 14;
		}

		$tags = isset( $args['tags'] )
			? Cyberforums_Connect_Settings::sanitize_tags( (string) $args['tags'] )
			: Cyberforums_Connect_Settings::sanitize_tags( (string) $this->settings->get( 'feedback_tags', 'question' ) );

		$query = array(
			'category_id' => $category_id,
		);

		if ( '' !== $tags ) {
			$query['tags'] = $tags;
		}

		if ( ! empty( $args['title'] ) ) {
			$clean_title = self::redact_text( sanitize_text_field( (string) $args['title'] ) );
			if ( '' !== $clean_title ) {
				$query['title'] = function_exists( 'mb_substr' )
					? mb_substr( $clean_title, 0, 120 )
					: substr( $clean_title, 0, 120 );
			}
		}

		$body_lines = array();
		if ( ! empty( $args['body'] ) ) {
			$clean_body = self::redact_text( wp_strip_all_tags( (string) $args['body'] ) );
			if ( '' !== $clean_body ) {
				$body_lines[] = $clean_body;
			}
		}

		if ( ! empty( $args['page_url'] ) ) {
			$safe_page_url = Cyberforums_Connect_Settings::validate_public_https_url( (string) $args['page_url'], '' );
			if ( '' !== $safe_page_url && false === stripos( $safe_page_url, '/wp-admin' ) ) {
				// Strip query string from source page URL to avoid leaking tokens/nonces.
				$qpos          = strpos( $safe_page_url, '?' );
				$safe_page_url = false !== $qpos ? substr( $safe_page_url, 0, $qpos ) : $safe_page_url;
				$body_lines[]  = '来源页面：' . $safe_page_url;
			}
		}

		if ( ! empty( $body_lines ) ) {
			$query['body'] = implode( "\n", $body_lines );
		}

		return $forum_url . '/new-topic?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * Shortcode handler for [cyberforums_feedback].
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function handle_shortcode( $atts = array() ) {
		if ( ! $this->settings->get( 'feedback_enabled', true ) ) {
			return '';
		}

		$atts = is_array( $atts ) ? $atts : array();

		$args = array();
		if ( isset( $atts['category_id'] ) ) {
			$args['category_id'] = absint( $atts['category_id'] );
		}
		if ( isset( $atts['tags'] ) ) {
			$args['tags'] = (string) $atts['tags'];
		}
		if ( isset( $atts['title'] ) ) {
			$args['title'] = (string) $atts['title'];
		}
		if ( isset( $atts['body'] ) ) {
			$args['body'] = (string) $atts['body'];
		}

		$include_page = ! isset( $atts['include_page'] ) || ! in_array( (string) $atts['include_page'], array( '0', 'false', 'no' ), true );
		if ( $include_page && function_exists( 'get_permalink' ) && function_exists( 'get_the_ID' ) ) {
			$post_id = get_the_ID();
			if ( $post_id ) {
				$args['page_url'] = (string) get_permalink( $post_id );
			}
		}

		$label = isset( $atts['label'] ) ? sanitize_text_field( (string) $atts['label'] ) : '';
		if ( '' === $label ) {
			$label = (string) $this->settings->get( 'feedback_label', '去赛博论坛讨论' );
		}

		return $this->render_button( $args, $label );
	}

	/**
	 * Optionally append feedback bar to singular post content.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function maybe_append_feedback( $content ) {
		if ( ! $this->settings->get( 'feedback_enabled', true ) ) {
			return $content;
		}

		if ( ! $this->settings->get( 'feedback_auto_append', false ) ) {
			return $content;
		}

		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$post = get_post();
		$args = array();
		if ( is_object( $post ) && ! empty( $post->ID ) ) {
			if ( ! empty( $post->post_title ) ) {
				$args['title'] = (string) $post->post_title;
			}
			if ( function_exists( 'get_permalink' ) ) {
				$args['page_url'] = (string) get_permalink( (int) $post->ID );
			}
		}

		$label  = (string) $this->settings->get( 'feedback_label', '去赛博论坛讨论' );
		$button = $this->render_button( $args, $label );

		return '' !== $button ? $content . $button : $content;
	}

	/**
	 * Render feedback link markup.
	 *
	 * @param array  $args  URL builder args.
	 * @param string $label Button text.
	 * @return string
	 */
	public function render_button( array $args, $label ) {
		$url = $this->build_feedback_url( $args );
		if ( '' === $url ) {
			return '';
		}

		wp_enqueue_style( 'cf-connect-frontend' );

		return '<div class="cf-connect-feedback">'
			. '<a class="cf-connect-feedback-link" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">'
			. esc_html( $label )
			. '</a>'
			. '</div>';
	}
}
