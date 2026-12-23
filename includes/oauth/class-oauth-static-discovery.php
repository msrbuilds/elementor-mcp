<?php
/**
 * Static OAuth discovery files for hosts that answer `/.well-known/` before
 * WordPress runs (emcp-lite#1, SiteGround's nginx).
 *
 * Clients build the discovery URLs by inserting `/.well-known/<name>` between
 * the origin and the issuer or resource path (RFC 8414, RFC 9728). When the host
 * answers those paths itself, EMCP's own handler never runs. An admin can write
 * the two documents as plain files at exactly those paths; the host then serves
 * them.
 *
 * Files are written only on an explicit admin action, never over a file EMCP did
 * not write (ownership is the SHA-256 of the bytes written), refreshed when the
 * site address or issuer changes, and removed on uninstall. Single sites only:
 * one web root serves every subsite of a network.
 *
 * @package EMCP_Tools
 */

defined( 'ABSPATH' ) || exit;

final class EMCP_Tools_OAuth_Static_Discovery {

	const OPTION = 'emcp_tools_static_discovery';

	/** @var bool|null Test seam for is_multisite(). */
	private static $multisite = null;

	public static function init(): void {
		foreach ( array( 'update_option_home', 'update_option_siteurl', 'update_option_permalink_structure' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'refresh_quietly' ) );
		}
		add_action( 'upgrader_process_complete', array( __CLASS__, 'refresh_quietly' ) );
		add_action( 'admin_init', array( __CLASS__, 'refresh_if_stale' ) );
	}

	/** @param bool|null $multisite Test seam; null restores is_multisite(). */
	public static function use_multisite( ?bool $multisite ): void {
		self::$multisite = $multisite;
	}

	/**
	 * The documents to write, from the live OAuth metadata unless given.
	 *
	 * @param array|null $source { issuer, resource, as, pr }.
	 * @return array<string,array> Relative path => document.
	 */
	public static function targets( ?array $source = null ): array {
		$source = $source ?? self::live_source();
		$issuer = (string) wp_parse_url( (string) $source['issuer'], PHP_URL_PATH );
		$res    = (string) wp_parse_url( (string) $source['resource'], PHP_URL_PATH );
		return array(
			'.well-known/oauth-authorization-server' . rtrim( $issuer, '/' ) => (array) $source['as'],
			'.well-known/oauth-protected-resource' . rtrim( $res, '/' )      => (array) $source['pr'],
		);
	}

	/**
	 * Paths and the live URL each file copies, for the Connection screen.
	 *
	 * @return array<int,array{path:string,source:string}>
	 */
	public static function describe(): array {
		if ( ! class_exists( 'EMCP_Tools_OAuth_Metadata' ) ) {
			return array();
		}
		$paths = array_keys( self::targets() );
		return array(
			array(
				'path'   => $paths[0],
				'source' => EMCP_Tools_OAuth_Metadata::authorization_server_url(),
			),
			array(
				'path'   => $paths[1],
				'source' => EMCP_Tools_OAuth_Metadata::protected_resource_url(),
			),
		);
	}

	/**
	 * Write both files. Nothing is written when any target is refused.
	 *
	 * @param string     $root   Web root (ABSPATH).
	 * @param array|null $source Documents (tests).
	 * @return string[]|WP_Error Relative paths written.
	 */
	public static function write( string $root = '', ?array $source = null ) {
		if ( self::multisite() ) {
			return new WP_Error( 'multisite_unsupported', __( 'Discovery files are available on single sites only.', 'emcp-tools' ) );
		}
		$root    = self::root( $root );
		$source  = $source ?? self::live_source();
		$refused = self::source_refusal( $source );
		if ( $refused ) {
			return $refused;
		}
		if ( '' === $root ) {
			return new WP_Error( 'home_root_unknown', __( 'EMCP could not work out which folder your home address serves, so nothing was written. Ask the host to pass /.well-known/ requests to WordPress instead.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$targets = self::targets( $source );
		$owned   = self::owned();
		$refused = array();
		foreach ( array_keys( $targets ) as $rel ) {
			$reason = self::refusal( $root, $rel, $owned );
			if ( '' !== $reason ) {
				$refused[ $rel ] = $reason;
			}
		}
		if ( $refused ) {
			return new WP_Error(
				'path_exists',
				__( 'A file or folder EMCP did not create is already at one of the discovery paths, so nothing was written.', 'emcp-tools' ),
				array(
					'status' => 409,
					'paths'  => $refused,
				)
			);
		}
		// Files written for an earlier issuer stay tracked, so remove() still finds them.
		$files = array();
		foreach ( $owned as $rel => $sha ) {
			if ( self::safe_rel( $rel ) && ! isset( $targets[ $rel ] ) && is_file( $root . '/' . $rel ) ) {
				$files[ $rel ] = $sha;
			}
		}
		foreach ( $targets as $rel => $doc ) {
			$abs   = $root . '/' . $rel;
			$bytes = (string) wp_json_encode( $doc, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
			if ( ! wp_mkdir_p( dirname( $abs ) ) || false === file_put_contents( $abs, $bytes, LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				self::save( (string) $source['issuer'], $files + $owned );
				return new WP_Error(
					'write_failed',
					__( 'The discovery files could not be written. Check that the web root is writable.', 'emcp-tools' ),
					array(
						'status' => 500,
						'path'   => $rel,
					)
				);
			}
			$files[ $rel ] = hash( 'sha256', $bytes );
		}
		self::save( (string) $source['issuer'], $files );
		return array_keys( $files );
	}

	/**
	 * Rewrite the files EMCP owns from the current documents. Edited files are left alone.
	 *
	 * @param string     $root   Web root.
	 * @param array|null $source Documents (tests).
	 * @return int Files written.
	 */
	public static function refresh( string $root = '', ?array $source = null ): int {
		$owned = self::owned();
		if ( ! $owned || self::multisite() ) {
			return 0;
		}
		$root   = self::root( $root );
		$source = $source ?? self::live_source();
		if ( '' === $root ) {
			return 0;
		}
		// A source write() would refuse (plain permalinks, a subfolder home) takes the files away
		// instead of putting them at the shared bare paths (ticket 156).
		if ( self::source_refusal( $source ) ) {
			self::remove( $root );
			return 0;
		}
		$files    = array();
		$replaced = array();
		foreach ( $owned as $rel => $sha ) {
			if ( ! self::safe_rel( $rel ) ) {
				continue;
			}
			$abs = $root . '/' . $rel;
			if ( is_file( $abs ) && ! is_link( $abs ) && hash_equals( $sha, (string) hash_file( 'sha256', $abs ) ) ) {
				unlink( $abs ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				self::prune_dirs( $root, dirname( $rel ) );
				$replaced[ self::kind( $rel ) ] = true;
			} elseif ( is_file( $abs ) ) {
				$files[ $rel ] = $sha; // Edited by hand: tracked, never touched again.
			}
			// A file the admin deleted is not written again.
		}
		$n = 0;
		foreach ( self::targets( $source ) as $rel => $doc ) {
			if ( empty( $replaced[ self::kind( $rel ) ] ) || isset( $files[ $rel ] ) || '' !== self::refusal( $root, $rel, array() ) ) {
				continue;
			}
			$abs   = $root . '/' . $rel;
			$bytes = (string) wp_json_encode( $doc, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
			if ( wp_mkdir_p( dirname( $abs ) ) && false !== file_put_contents( $abs, $bytes, LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				$files[ $rel ] = hash( 'sha256', $bytes );
				++$n;
			}
		}
		self::save( (string) $source['issuer'], $files );
		return $n;
	}

	/** Why these documents may not be written as files, or null. */
	private static function source_refusal( array $source ): ?WP_Error {
		// Clients look for the files at the origin root; a WordPress that lives
		// in a subfolder has no place to put them (#review, Lite #1).
		if ( '' !== trim( (string) wp_parse_url( (string) ( $source['home'] ?? '' ), PHP_URL_PATH ), '/' ) ) {
			return new WP_Error( 'home_in_subfolder', __( 'This site lives in a subfolder of its domain, so discovery files would have to go in the folder above WordPress. Ask the host to pass /.well-known/ requests to WordPress instead.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		// Plain permalinks put the issuer at the bare origin, so the files would
		// take the shared paths other OAuth plugins answer (ticket 156).
		if ( '' === trim( (string) wp_parse_url( (string) ( $source['issuer'] ?? '' ), PHP_URL_PATH ), '/' ) ) {
			return new WP_Error( 'plain_permalinks', __( 'Discovery files need pretty permalinks. Choose any structure other than Plain under Settings, Permalinks.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		return null;
	}

	/** Which document a relative path holds: the first part after .well-known/. */
	private static function kind( string $rel ): string {
		$parts = explode( '/', $rel );
		return (string) ( $parts[1] ?? '' );
	}

	/** Whether a stored relative path stays inside the root (the option is data, not trusted). */
	private static function safe_rel( string $rel ): bool {
		if ( 0 !== strpos( $rel, '.well-known/' ) ) {
			return false;
		}
		foreach ( explode( '/', $rel ) as $part ) {
			if ( '' === $part || '.' === $part || '..' === $part || false !== strpos( $part, '\\' ) || false !== strpos( $part, ':' ) ) {
				return false;
			}
		}
		return true;
	}

	/** refresh() for hooks: never throws, never prints. */
	public static function refresh_quietly(): void {
		try {
			self::refresh();
		} catch ( \Throwable $e ) {
			unset( $e );
		}
	}

	/**
	 * admin_init also runs for signed-out admin-ajax requests, so only an administrator's own
	 * page load refreshes the files (security review 2026-12-01).
	 */
	public static function may_refresh_on_load(): bool {
		return current_user_can( 'manage_options' ) && ! ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() );
	}

	/** Admin load: refresh when the stored issuer no longer matches (a cloned site, a constant). */
	public static function refresh_if_stale(): void {
		if ( self::may_refresh_on_load() && self::owned() && class_exists( 'EMCP_Tools_OAuth_Metadata' ) && self::stale() ) {
			self::refresh_quietly();
		}
	}

	/**
	 * Whether the files were written for another issuer.
	 *
	 * @param array|null $source Documents (tests).
	 */
	public static function stale( ?array $source = null ): bool {
		$state = get_option( self::OPTION, array() );
		$was   = is_array( $state ) ? (string) ( $state['issuer'] ?? '' ) : '';
		$now   = (string) ( ( $source ?? self::live_source() )['issuer'] ?? '' );
		// The scheme follows is_ssl() on an http home URL, which a forwarded header can flip.
		return '' !== $was && self::without_scheme( $was ) !== self::without_scheme( $now );
	}

	private static function without_scheme( string $url ): string {
		return (string) preg_replace( '#^https?://#i', '', $url );
	}

	/**
	 * Delete the files EMCP wrote and still match, and the folders that leaves empty.
	 *
	 * @param string $root Web root.
	 * @return int Entries handled (deleted, or left because they were edited).
	 */
	public static function remove( string $root = '' ): int {
		$owned = self::owned();
		$root  = self::root( $root );
		if ( '' === $root || ! is_dir( $root ) ) {
			return 0; // Unknown root: keep the record so a later run can still find the files.
		}
		$n = 0;
		foreach ( $owned as $rel => $sha ) {
			if ( ! self::safe_rel( $rel ) ) {
				continue;
			}
			$abs = $root . '/' . $rel;
			if ( is_file( $abs ) && ! is_link( $abs ) && hash_equals( $sha, (string) hash_file( 'sha256', $abs ) ) ) {
				unlink( $abs ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				self::prune_dirs( $root, dirname( $rel ) );
				++$n;
			}
		}
		delete_option( self::OPTION );
		return $n;
	}

	/** Whether EMCP currently owns written files. */
	public static function written(): bool {
		return (bool) self::owned();
	}

	/**
	 * Why a target cannot be written, or '' when it can.
	 *
	 * @param string $root  Web root.
	 * @param string $rel   Relative path.
	 * @param array  $owned Owned files.
	 */
	private static function refusal( string $root, string $rel, array $owned ): string {
		$path = $root;
		foreach ( explode( '/', $rel ) as $part ) {
			if ( '' === $part || '.' === $part || '..' === $part ) {
				return 'invalid_path';
			}
			$path .= '/' . $part;
			if ( is_link( $path ) ) {
				return 'symlink';
			}
		}
		$abs = $root . '/' . $rel;
		if ( is_dir( $abs ) ) {
			return 'folder_exists';
		}
		if ( file_exists( $abs ) ) {
			$sha = $owned[ $rel ] ?? '';
			return '' !== $sha && hash_equals( $sha, (string) hash_file( 'sha256', $abs ) ) ? '' : 'file_exists';
		}
		$parent = dirname( $abs );
		while ( ! file_exists( $parent ) && strlen( $parent ) > strlen( $root ) ) {
			$parent = dirname( $parent );
		}
		$real = realpath( $parent );
		$base = realpath( $root );
		if ( false === $real || false === $base || ( $real !== $base && 0 !== strpos( wp_normalize_path( $real ) . '/', wp_normalize_path( $base ) . '/' ) ) ) {
			return 'outside_root';
		}
		return is_file( $parent ) ? 'file_exists' : '';
	}

	/** Remove empty folders from $rel up to the web root. */
	private static function prune_dirs( string $root, string $rel ): void {
		while ( '' !== $rel && '.' !== $rel ) {
			$dir = $root . '/' . $rel;
			if ( ! is_dir( $dir ) || is_link( $dir ) || array( '.', '..' ) !== array_values( (array) scandir( $dir ) ) ) {
				return;
			}
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			$rel = dirname( $rel );
		}
	}

	private static function owned(): array {
		$state = get_option( self::OPTION, array() );
		$files = is_array( $state ) && is_array( $state['files'] ?? null ) ? $state['files'] : array();
		return array_filter( $files, 'is_string' );
	}

	private static function save( string $issuer, array $files ): void {
		if ( ! $files ) {
			delete_option( self::OPTION );
			return;
		}
		update_option(
			self::OPTION,
			array(
				'issuer' => $issuer,
				'files'  => $files,
			),
			false
		);
	}

	/**
	 * The folder the home URL serves, from ABSPATH and the two site addresses.
	 *
	 * get_home_path() reads SCRIPT_FILENAME, which is only right on wp-admin
	 * requests; REST and WP-CLI calls got '/' when WordPress has its own folder.
	 *
	 * @param string $abspath ABSPATH.
	 * @param string $home    Home URL.
	 * @param string $siteurl Site URL.
	 * @return string Root without a trailing slash, or '' when it cannot be known.
	 */
	public static function home_root( string $abspath, string $home, string $siteurl ): string {
		$abs  = rtrim( wp_normalize_path( $abspath ), '/' );
		$bare = static fn( string $u ): string => strtolower( rtrim( (string) preg_replace( '#^[a-z][a-z0-9+.-]*://#i', '', $u ), '/' ) );
		$h    = $bare( $home );
		$s    = $bare( $siteurl );
		if ( '' === $abs || $h === $s ) {
			return $abs;
		}
		if ( '' === $h || 0 !== strpos( $s, $h . '/' ) ) {
			return '';
		}
		$suffix = substr( $s, strlen( $h ) );
		if ( strlen( $abs ) <= strlen( $suffix ) || strtolower( substr( $abs, -strlen( $suffix ) ) ) !== $suffix ) {
			return '';
		}
		return substr( $abs, 0, -strlen( $suffix ) );
	}

	/** The folder the site's home URL serves (differs from ABSPATH when WordPress has its own directory). */
	private static function root( string $root ): string {
		if ( '' === $root ) {
			return self::home_root( ABSPATH, (string) get_option( 'home' ), (string) get_option( 'siteurl' ) );
		}
		return rtrim( wp_normalize_path( $root ), '/' );
	}

	private static function multisite(): bool {
		return null !== self::$multisite ? self::$multisite : ( function_exists( 'is_multisite' ) && is_multisite() );
	}

	private static function live_source(): array {
		return array(
			'home'     => home_url( '/' ),
			'issuer'   => EMCP_Tools_OAuth_Metadata::issuer(),
			'resource' => EMCP_Tools_OAuth_Metadata::resource(),
			'as'       => EMCP_Tools_OAuth_Metadata::authorization_server_document(),
			'pr'       => EMCP_Tools_OAuth_Metadata::protected_resource_document(),
		);
	}
}
