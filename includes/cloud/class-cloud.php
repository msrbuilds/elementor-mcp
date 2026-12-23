<?php
/**
 * EMCP Cloud config + encrypted connection store.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Static helpers for the Cloud base URL, the stable per-site UUID, and the
 * encrypted OAuth token bundle. No network here.
 */
class EMCP_Tools_Cloud {
	const OPTION_CONNECTION    = 'emcp_tools_cloud_connection';
	const OPTION_BASE_URL      = 'emcp_tools_cloud_base_url';
	const OPTION_SITE_UUID     = 'emcp_tools_site_uuid';
	const OPTION_IDENTITY_BASE = 'emcp_tools_cloud_identity_base';
	// The same address as a hash: a search and replace on a copy rewrites the plain one.
	const OPTION_IDENTITY_HASH = 'emcp_tools_cloud_identity_hash';
	const DEFAULT_BASE_URL     = 'https://emcptools.com';
	// email: the Connection screen shows which account the site is linked to.
	const SCOPES = 'openid email cloud offline_access';

	/** @var array|null The connection being disconnected: it serves the last Cloud calls, and is not stored any more. */
	private static $leaving = null;

	/**
	 * The EMCP Cloud base URL. Constant overrides option overrides default;
	 * filterable for staging/self-host.
	 *
	 * @return string No trailing slash.
	 */
	public static function base_url(): string {
		if ( defined( 'EMCP_TOOLS_CLOUD_URL' ) && '' !== (string) EMCP_TOOLS_CLOUD_URL ) {
			$url = (string) EMCP_TOOLS_CLOUD_URL;
		} else {
			$stored = (string) get_option( self::OPTION_BASE_URL, '' );
			$url    = '' !== $stored ? $stored : self::DEFAULT_BASE_URL;
		}
		return rtrim( (string) apply_filters( 'emcp_tools_cloud_base_url', $url ), '/' );
	}

	/**
	 * The stable per-site UUID, minted lazily on first read.
	 *
	 * @return string
	 */
	public static function site_uuid(): string {
		$uuid = (string) get_option( self::OPTION_SITE_UUID, '' );
		if ( '' === $uuid ) {
			$uuid = wp_generate_uuid4();
			update_option( self::OPTION_SITE_UUID, $uuid, false );
			self::bind_identity( self::installation_base() );
		}
		return $uuid;
	}

	/**
	 * Persist the token bundle, encrypted at rest.
	 *
	 * @param array $bundle { access_token, refresh_token, access_expires_at, client_id, ... }.
	 * @return void
	 */
	public static function save_connection( array $bundle ): void {
		if ( null !== self::$leaving ) {
			self::$leaving = $bundle;
			return;
		}
		// Store the installation identity alongside credentials, so a copied
		// database cannot silently use the source site's Cloud authorization.
		if ( ! isset( $bundle['installation_base'] ) ) {
			$bundle['installation_base'] = self::installation_base();
		}
		self::bind_identity( (string) $bundle['installation_base'] );
		update_option( self::OPTION_CONNECTION, EMCP_Tools_Secret::encrypt( (string) wp_json_encode( $bundle ) ), false );
	}

	public static function installation_base(): string {
		return rtrim( (string) home_url(), '/' );
	}

	/** Record which installation the Cloud identity belongs to. */
	private static function bind_identity( string $base ): void {
		update_option( self::OPTION_IDENTITY_BASE, $base, false );
		update_option( self::OPTION_IDENTITY_HASH, hash( 'sha256', $base ), false );
	}

	/**
	 * Whether the stored Cloud identity belongs to another address.
	 *
	 * Staging tools rewrite the address in every option they can read, so the plain
	 * marker of a copy names the copy. The hash does not change with it; a connection
	 * from before the hash carries its address inside the encrypted bundle (ticket 210).
	 */
	public static function identity_conflict(): bool {
		$base  = self::installation_base();
		$bound = (string) get_option( self::OPTION_IDENTITY_BASE, '' );
		if ( '' !== $bound && $bound !== $base ) {
			return true;
		}
		$hash = (string) get_option( self::OPTION_IDENTITY_HASH, '' );
		if ( '' !== $hash ) {
			return ! hash_equals( $hash, hash( 'sha256', $base ) );
		}
		$made = (string) ( self::stored_connection()['installation_base'] ?? '' );
		if ( $made === $base ) {
			// Proven by the encrypted bundle: record it now, so that a copy made from
			// here is recognised even where the bundle cannot be read (other salts).
			update_option( self::OPTION_IDENTITY_HASH, hash( 'sha256', $base ), false );
		}
		return '' !== $made && $made !== $base;
	}

	/** Whether this connection carries the marker that lets a copy be told from the original. */
	public static function identity_bound(): bool {
		return '' !== (string) get_option( self::OPTION_IDENTITY_BASE, '' );
	}

	/**
	 * Detach this copy locally. Never revoke the source's Cloud connection.
	 *
	 * @return bool Whether the copied Gateway sign-in is gone too.
	 */
	public static function separate_identity(): bool {
		self::clear_connection();
		$gateway_off = ! class_exists( 'EMCP_Tools_Gateway_Credential' ) || EMCP_Tools_Gateway_Credential::clear_local();
		delete_transient( EMCP_Tools_Cloud_Connect::PENDING_TRANSIENT );
		update_option( self::OPTION_SITE_UUID, wp_generate_uuid4(), false );
		self::bind_identity( self::installation_base() );
		return $gateway_off;
	}

	/**
	 * Read the decrypted token bundle (empty array when not connected).
	 *
	 * @return array
	 */
	public static function get_connection(): array {
		if ( null !== self::$leaving ) {
			return self::$leaving;
		}
		return self::identity_conflict() ? array() : self::stored_connection();
	}

	/**
	 * The connection as it is stored now. WordPress keeps an option it has read for
	 * the rest of the process, so after a wait get_connection() alone does not see
	 * what another request did: a disconnect, a reconnect or a renewal.
	 *
	 * @return array
	 */
	public static function reload_connection(): array {
		foreach ( array( 'notoptions', self::OPTION_CONNECTION, self::OPTION_IDENTITY_BASE, self::OPTION_IDENTITY_HASH ) as $key ) {
			wp_cache_delete( $key, 'options' );
		}
		return self::get_connection();
	}

	/**
	 * Forget the connection first, then run the last Cloud calls with it. Cloud can
	 * take a minute to answer: a page loaded meanwhile, or a request the host cuts
	 * off, must not find the site connected again (ticket 210).
	 *
	 * @param callable $calls Reads the connection with get_connection().
	 * @return void
	 */
	public static function leave( callable $calls ): void {
		self::$leaving = self::get_connection();
		self::clear_connection();
		try {
			$calls();
		} finally {
			self::$leaving = null;
		}
	}

	/** The stored bundle, whichever installation it belongs to. */
	private static function stored_connection(): array {
		$raw = (string) get_option( self::OPTION_CONNECTION, '' );
		if ( '' === $raw ) {
			return array();
		}
		$json = json_decode( EMCP_Tools_Secret::decrypt_if_needed( $raw ), true );
		return is_array( $json ) ? $json : array();
	}

	/**
	 * @return void
	 */
	public static function clear_connection(): void {
		delete_option( self::OPTION_CONNECTION );
		// A new connection reports the site title again (EMCP_Tools_Cloud_Site_Name).
		delete_option( 'emcp_tools_cloud_site_name_sent' );
		delete_option( 'emcp_tools_cloud_site_name_hold' );
	}

	/**
	 * @return bool
	 */
	public static function is_connected(): bool {
		$c = self::get_connection();
		return ! empty( $c['access_token'] ) || ! empty( $c['refresh_token'] );
	}

	/**
	 * The linked account's email, stored at connect time ('' when the
	 * connection predates the email scope or the Cloud did not send one).
	 *
	 * @return string
	 */
	public static function account_email(): string {
		$c = self::get_connection();
		return (string) ( $c['account_email'] ?? '' );
	}

	/**
	 * An email with most of its local part hidden (mi•••@gmail.com), for
	 * screens that only need to say which account this is.
	 *
	 * @param string $email Email address.
	 * @return string '' when it is not an email.
	 */
	public static function redact_email( string $email ): string {
		$at = strrpos( $email, '@' );
		if ( false === $at || 0 === $at || ! is_email( $email ) ) {
			return '';
		}
		$local = substr( $email, 0, $at );
		$keep  = strlen( $local ) > 2 ? 2 : 1;
		return substr( $local, 0, $keep ) . '•••' . substr( $email, $at );
	}

	/**
	 * Connection status for the admin card.
	 *
	 * @return array { connected:bool, base_url:string, expires_at:int, healthy:bool }.
	 */
	public static function status(): array {
		$c = self::get_connection();
		return array(
			'connected'  => self::is_connected(),
			'base_url'   => self::base_url(),
			'expires_at' => (int) ( $c['access_expires_at'] ?? 0 ),
			'healthy'    => empty( $c['unhealthy'] ),
		);
	}
}
