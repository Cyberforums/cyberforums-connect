<?php
/**
 * Module 4: Optional DeerLogin OIDC identity bridge (disabled by default).
 *
 * @package CyberforumsConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides optional identity helper URLs and filters for DeerLogin OIDC.
 */
class Cyberforums_Connect_OIDC {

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
	 * Initialize hooks.
	 *
	 * @return void
	 */
	public function init() {
		// Reserved for future optional WordPress login / topic-sync hooks when enabled.
	}

	/**
	 * Check whether the OIDC bridge module is active.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		$enabled = (bool) $this->settings->get( 'oidc_bridge_enabled', false );
		return (bool) apply_filters( 'cf_connect_oidc_enabled', $enabled );
	}

	/**
	 * Build DeerLogin OIDC login URL when bridge is enabled.
	 *
	 * @param string $redirect Optional redirect target URL.
	 * @return string
	 */
	public function login_url( $redirect = '' ) {
		$settings = $this->settings->get_all();

		if ( ! $this->is_enabled() ) {
			return (string) apply_filters( 'cf_connect_oidc_login_url', '', $redirect, $settings );
		}

		$sso_base = Cyberforums_Connect_Settings::validate_public_https_url(
			(string) $this->settings->get( 'deerlogin_sso_url', Cyberforums_Connect_Settings::DEFAULT_DEERLOGIN_SSO_URL ),
			''
		);
		if ( '' === $sso_base ) {
			return '';
		}

		$url = $sso_base . '/oauth2/authorize';

		$safe_redirect = Cyberforums_Connect_Settings::validate_public_https_url( (string) $redirect, '' );
		if ( '' !== $safe_redirect ) {
			$url .= '?' . http_build_query(
				array( 'redirect_uri' => $safe_redirect ),
				'',
				'&',
				PHP_QUERY_RFC3986
			);
		}

		return (string) apply_filters( 'cf_connect_oidc_login_url', $url, $redirect, $settings );
	}

	/**
	 * Build Discourse user profile URL.
	 *
	 * @param string $username Forum username.
	 * @return string
	 */
	public function profile_url( $username = '' ) {
		$settings = $this->settings->get_all();

		if ( ! $this->is_enabled() ) {
			return (string) apply_filters( 'cf_connect_oidc_profile_url', '', $username, $settings );
		}

		$clean_user = is_string( $username ) ? trim( $username ) : '';
		if ( '' === $clean_user || ! preg_match( '/^[A-Za-z0-9._-]{2,60}$/', $clean_user ) ) {
			return (string) apply_filters( 'cf_connect_oidc_profile_url', '', $username, $settings );
		}

		$forum_url = Cyberforums_Connect_Settings::validate_public_https_url(
			(string) $this->settings->get( 'forum_url', Cyberforums_Connect_Settings::DEFAULT_FORUM_URL ),
			''
		);
		if ( '' === $forum_url ) {
			return '';
		}

		$url = $forum_url . '/u/' . rawurlencode( $clean_user );

		return (string) apply_filters( 'cf_connect_oidc_profile_url', $url, $username, $settings );
	}
}
