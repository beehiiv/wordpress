<?php
/**
 * OAuth URLs and shared configuration.
 *
 * @package beehiiv
 */

namespace Beehiiv\OAuth;

defined( 'ABSPATH' ) || exit;

/**
 * OAuth endpoints and scopes for beehiiv.
 *
 * @since 1.0.0
 */
final class Config {

	/**
	 * Admin page slug for the OAuth callback.
	 *
	 * @since 1.0.0
	 */
	public const CALLBACK_PAGE = 'beehiiv-oauth-callback';

	/**
	 * OAuth scopes for WordPress clients.
	 *
	 * @since 1.0.0
	 */
	public const SCOPES = 'identify:read publications:read posts:read posts:write ad_network:read';

	/**
	 * Built-in registration token; replaced at plugin release build time.
	 *
	 * @since 1.0.0
	 */
	private const REGISTRATION_TOKEN = 'BEEHIIV_REGISTRATION_TOKEN_PLACEHOLDER';

	/**
	 * Constant WordPress VIP defines before the plugin loads, holding a config array.
	 *
	 * Derived from the integration slug in `vip-manifest.yaml`. Supported key:
	 * `api_base_url` (optional URL; empty or invalid values are ignored).
	 *
	 * @since 1.1.0
	 */
	public const CONSTANT_NAME = 'VIP_BEEHIIV_CONFIG';

	/**
	 * WP-config.php constant for registration token override.
	 *
	 * @since 1.0.0
	 */
	private const REGISTRATION_TOKEN_CONST = 'BEEHIIV_REGISTRATION_TOKEN';

	/**
	 * WP-config.php constant for OAuth app base URL override (local / staging).
	 *
	 * @since 1.0.0
	 */
	private const OAUTH_BASE_URL_CONST = 'BEEHIIV_OAUTH_BASE_URL';

	/**
	 * WP-config.php constant for public API base URL override (local / staging).
	 *
	 * @since 1.0.0
	 */
	private const API_BASE_URL_CONST = 'BEEHIIV_API_BASE_URL';

	/**
	 * WP-config.php constant to toggle TLS certificate verification.
	 *
	 * @since 1.0.0
	 */
	private const SSLVERIFY_CONST = 'BEEHIIV_SSLVERIFY';

	/**
	 * Production OAuth app base URL.
	 *
	 * @since 1.0.0
	 */
	private const DEFAULT_OAUTH_BASE_URL = 'https://app.beehiiv.com';

	/**
	 * Production public API base URL.
	 *
	 * @since 1.0.0
	 */
	private const DEFAULT_API_BASE_URL = 'https://api.beehiiv.com/v2';

	/**
	 * Seconds before access token expiry to refresh proactively.
	 *
	 * @since 1.0.0
	 */
	public const REFRESH_BUFFER_SECONDS = 300;

	/**
	 * PKCE/state transient TTL in seconds.
	 *
	 * @since 1.0.0
	 */
	public const PKCE_TRANSIENT_TTL = 600;

	/**
	 * OAuth app base URL.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function get_oauth_base_url(): string {

		return self::get_url_constant( self::OAUTH_BASE_URL_CONST, self::DEFAULT_OAUTH_BASE_URL );
	}

	/**
	 * Beehiiv public API base URL.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function get_api_base_url(): string {

		$vip_url = self::sanitize_vip_url( self::get_vip_config()['api_base_url'] ?? '' );

		if ( '' !== $vip_url ) {
			return $vip_url;
		}

		return self::get_url_constant( self::API_BASE_URL_CONST, self::DEFAULT_API_BASE_URL );
	}

	/**
	 * Config array WordPress VIP defines, or an empty array when absent or invalid.
	 *
	 * Missing or malformed config is a normal state, never an error: callers
	 * fall back to the wp-config constant and then the production default.
	 *
	 * @since 1.1.0
	 *
	 * @return array<string, mixed>
	 */
	public static function get_vip_config(): array {

		if ( ! defined( self::CONSTANT_NAME ) ) {
			return [];
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Defined by the VIP platform.
		return self::parse_vip_config( constant( self::CONSTANT_NAME ) );
	}

	/**
	 * Normalize a raw VIP config value to an array.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $raw Raw value of the VIP config constant.
	 *
	 * @return array<string, mixed>
	 */
	public static function parse_vip_config( $raw ): array {

		return is_array( $raw ) ? $raw : [];
	}

	/**
	 * Return a usable http(s) URL from a VIP config value, or an empty string.
	 *
	 * A missing key, a non-string value, a blank string and a non-http(s) URL
	 * are all treated the same: unset.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $value Raw config value.
	 *
	 * @return string
	 */
	public static function sanitize_vip_url( $value ): string {

		if ( ! is_string( $value ) ) {
			return '';
		}

		$url = trim( $value );

		if ( '' === $url || ! in_array( wp_parse_url( $url, PHP_URL_SCHEME ), [ 'http', 'https' ], true ) ) {
			return '';
		}

		return untrailingslashit( $url );
	}

	/**
	 * Whether outbound HTTPS requests should verify TLS certificates.
	 *
	 * Local reverse proxies often use a private CA that PHP inside Docker
	 * does not trust. Set `BEEHIIV_SSLVERIFY` to false in wp-config for that case.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function should_verify_ssl(): bool {

		if ( ! defined( self::SSLVERIFY_CONST ) ) {
			return true;
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Consumed from wp-config.php.
		$value = constant( self::SSLVERIFY_CONST );

		if ( is_bool( $value ) ) {
			return $value;
		}

		if ( is_int( $value ) || is_float( $value ) ) {
			return (bool) $value;
		}

		if ( is_string( $value ) ) {
			return filter_var( $value, FILTER_VALIDATE_BOOLEAN );
		}

		return true;
	}

	/**
	 * Registration token for dynamic client registration.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function get_registration_token(): string {

		if ( defined( self::REGISTRATION_TOKEN_CONST ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Consumed from wp-config.php.
			$token = (string) constant( self::REGISTRATION_TOKEN_CONST );
			if ( '' !== trim( $token ) ) {
				return trim( $token );
			}
		}

		return self::REGISTRATION_TOKEN;
	}

	/**
	 * Whether the registration token is configured for connect.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function has_registration_token(): bool {

		$token = trim( self::get_registration_token() );

		return '' !== $token && 'BEEHIIV_REGISTRATION_TOKEN_PLACEHOLDER' !== $token;
	}

	/**
	 * OAuth redirect URI for this WordPress install.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function get_redirect_uri(): string {

		return admin_url( 'admin.php?page=' . self::CALLBACK_PAGE );
	}

	/**
	 * Register hooks for OAuth-related WordPress integration.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function register_hooks(): void {

		add_filter( 'allowed_redirect_hosts', [ self::class, 'add_allowed_redirect_hosts' ] );
	}

	/**
	 * Whitelist beehiiv OAuth hosts for wp_safe_redirect().
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $hosts Allowed redirect hosts.
	 *
	 * @return string[]
	 */
	public static function add_allowed_redirect_hosts( array $hosts ): array {

		return array_merge( $hosts, self::get_oauth_redirect_hosts() );
	}

	/**
	 * Known beehiiv OAuth app hostnames.
	 *
	 * Includes production plus any host from `BEEHIIV_OAUTH_BASE_URL` so local
	 * / staging authorize redirects pass `wp_safe_redirect()`.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public static function get_oauth_redirect_hosts(): array {

		$hosts = [ 'app.beehiiv.com' ];
		$host  = wp_parse_url( self::get_oauth_base_url(), PHP_URL_HOST );

		if ( is_string( $host ) && '' !== $host && ! in_array( $host, $hosts, true ) ) {
			$hosts[] = $host;
		}

		return $hosts;
	}

	/**
	 * Resolve a URL from an optional wp-config constant.
	 *
	 * @since 1.0.0
	 *
	 * @param string $constant_name Constant name (e.g. BEEHIIV_OAUTH_BASE_URL).
	 * @param string $fallback      Fallback when unset or empty.
	 *
	 * @return string
	 */
	private static function get_url_constant( string $constant_name, string $fallback ): string {

		if ( defined( $constant_name ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Consumed from wp-config.php.
			$url = trim( (string) constant( $constant_name ) );
			if ( '' !== $url ) {
				return untrailingslashit( $url );
			}
		}

		return $fallback;
	}
}
