<?php
/**
 * SSRF-safe URL validation, category/tag parsing, and settings sanitization.
 *
 * @package CyberforumsConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validation and sanitization helpers for Cyberforums_Connect_Settings.
 */
trait Cyberforums_Connect_Settings_Validation_Trait {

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

		$host = isset( $parts['host'] ) ? rtrim( strtolower( trim( (string) $parts['host'] ) ), '.' ) : '';
		if ( '' === $host ) {
			return $fallback;
		}

		$host_unbracketed = rtrim( trim( $host, '[]' ), '.' );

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
		$host = rtrim( strtolower( trim( (string) $host ) ), '.' );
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
	 * Check whether WP-China-Yes is active for S2 unlock gate server-side guards.
	 *
	 * @return bool
	 */
	public static function is_wpcy_active() {
		if ( class_exists( 'Wenpai_Admin_UI', false ) && method_exists( 'Wenpai_Admin_UI', 'is_required_plugin_active' ) ) {
			return (bool) Wenpai_Admin_UI::is_required_plugin_active( 'wp-china-yes' );
		}
		$active = false;
		if ( function_exists( 'apply_filters' ) ) {
			$active = (bool) apply_filters( 'wenpai_is_wp-china-yes_active', $active, 'wp-china-yes', array() );
			$active = (bool) apply_filters( 'wenpai_is_wp_china_yes_active', $active, 'wp-china-yes', array() );
		}
		return $active;
	}

	/**
	 * Unified settings sanitizer.
	 *
	 * @param mixed $input Raw option input.
	 * @return array
	 */
	public function sanitize( $input, $as_network = false ) {
		$defaults = self::defaults();
		if ( ! is_array( $input ) ) {
			return $defaults;
		}

		$prev        = $this->get_all( (bool) $as_network );
		$wpcy_active = self::is_wpcy_active();
		$active_tab  = isset( $input['_active_tab'] ) ? sanitize_key( (string) $input['_active_tab'] ) : '';
		$is_tabbed   = in_array( $active_tab, array( 'general', 'content', 'feedback' ), true );
		$output      = $is_tabbed ? $prev : $defaults;

		if ( ! $is_tabbed || 'general' === $active_tab ) {
			$output['forum_url'] = self::validate_public_https_url(
				isset( $input['forum_url'] ) ? (string) $input['forum_url'] : '',
				$defaults['forum_url']
			);

			$output['comments_enabled']    = ! empty( $input['comments_enabled'] );
			$output['feed_enabled']        = ! empty( $input['feed_enabled'] );
			$output['feedback_enabled']    = ! empty( $input['feedback_enabled'] );
			$output['oidc_bridge_enabled'] = $wpcy_active
				? ! empty( $input['oidc_bridge_enabled'] )
				: ! empty( $prev['oidc_bridge_enabled'] );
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

			$output['feedback_auto_append']     = ! empty( $input['feedback_auto_append'] );
			$output['delete_data_on_uninstall'] = ! empty( $input['delete_data_on_uninstall'] );

			if ( $wpcy_active ) {
				$output['whitelabel']              = ! empty( $input['whitelabel'] );
				$raw_wl_url                        = isset( $input['whitelabel_feedback_url'] ) ? trim( (string) $input['whitelabel_feedback_url'] ) : '';
				$output['whitelabel_feedback_url'] = '' !== $raw_wl_url
					? self::validate_public_https_url( $raw_wl_url, '' )
					: '';
				$output['deerlogin_sso_url']       = self::validate_public_https_url(
					isset( $input['deerlogin_sso_url'] ) ? (string) $input['deerlogin_sso_url'] : '',
					$defaults['deerlogin_sso_url']
				);
			} else {
				$output['whitelabel']              = ! empty( $prev['whitelabel'] );
				$output['whitelabel_feedback_url'] = isset( $prev['whitelabel_feedback_url'] ) ? (string) $prev['whitelabel_feedback_url'] : '';
				$output['deerlogin_sso_url']       = isset( $prev['deerlogin_sso_url'] ) ? (string) $prev['deerlogin_sso_url'] : $defaults['deerlogin_sso_url'];
			}
		}

		if ( ! $as_network && class_exists( 'Cyberforums_Connect_Multisite_Store', false ) ) {
			$output = Cyberforums_Connect_Multisite_Store::enforce_subsite_save( $output, Cyberforums_Connect_Multisite_Store::read_site_raw() );
		}

		return $output;
	}
}
