<?php
/**
 * Weekly HTTP check of EMCP's private folders.
 *
 * The content mirror and the JetReviews copies are closed by .htaccess and
 * web.config, which nginx, Caddy and FrankenPHP ignore (GHSA-c2mj-7378-vwp3
 * follow-up, reported for the copies folder on a Caddy site). While a folder
 * holds something, a random test file is written into it, fetched over HTTP and
 * removed; an exposed folder becomes a Dashboard item naming the nginx rule.
 *
 * A folder registers on `emcp_tools_web_checked_folders` as
 * id => { label, dir: callable returning the folder or '' when it holds nothing
 * to download (never creating it), suffix: the extension its files carry }.
 * The file backups folder keeps its own check (EMCP_Tools_FS_Backup_Store).
 *
 * @package EMCP_Tools
 * @since   3.23.4
 */

defined( 'ABSPATH' ) || exit;

/**
 * Probes registered folders over HTTP and keeps the results.
 */
final class EMCP_Tools_Folder_Web_Check {

	/** Results: id => { state, at, dir, url, label }. */
	const OPTION = 'emcp_tools_folder_web_checks';
	const CRON   = 'emcp_tools_folder_web_check';
	const TTL    = WEEK_IN_SECONDS;

	/** Schedule the daily run once, from wp-admin. */
	public static function maybe_schedule(): void {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/** The cron callback: a fresh result is reused for a week, an exposed folder is checked again every day. */
	public static function daily(): void {
		self::run();
	}

	/**
	 * The registered folders. The content mirror registers here itself.
	 *
	 * @return array<string,array{label:string,dir:callable,suffix:string}>
	 */
	public static function folders(): array {
		$folders = array(
			'content-mirror'     => array(
				'label'  => __( 'Content Mirror exports', 'emcp-tools' ),
				'dir'    => array( 'EMCP_Tools_Content_Mirror', 'web_check_dir' ),
				'suffix' => '.json',
			),
			// The old fixed folder while it still holds exports beside the new one, or could not move.
			'content-mirror-old' => array(
				'label'  => __( 'Old Content Mirror folder', 'emcp-tools' ),
				'dir'    => array( 'EMCP_Tools_Content_Mirror', 'web_check_legacy_dir' ),
				'suffix' => '.json',
			),
		);
		$folders = apply_filters( 'emcp_tools_web_checked_folders', $folders );
		$out     = array();
		foreach ( (array) $folders as $id => $f ) {
			if ( is_string( $id ) && is_array( $f ) && isset( $f['dir'] ) && is_callable( $f['dir'] ) ) {
				$out[ $id ] = array(
					'label'  => (string) ( $f['label'] ?? $id ),
					'dir'    => $f['dir'],
					'suffix' => 1 === preg_match( '/^\.[a-z0-9]{1,8}$/D', (string) ( $f['suffix'] ?? '' ) ) ? (string) $f['suffix'] : '.txt',
				);
			}
		}
		return $out;
	}

	/**
	 * Check every folder that holds something. Never creates a folder.
	 *
	 * @param bool          $force Check now, whatever the age of the last result.
	 * @param callable|null $fetch fn( string $url ): ?array{0: int, 1: string} (tests).
	 * @return array<string,array> The stored results.
	 */
	public static function run( bool $force = false, ?callable $fetch = null ): array {
		$stored  = get_option( self::OPTION, array() );
		$stored  = is_array( $stored ) ? $stored : array();
		$results = array();
		foreach ( self::folders() as $id => $f ) {
			try {
				$dir = (string) call_user_func( $f['dir'] );
			} catch ( \Throwable $e ) {
				$dir = '';
			}
			if ( '' === $dir || ! is_dir( $dir ) ) {
				continue; // Nothing to download: no result, no warning.
			}
			$dir  = rtrim( wp_normalize_path( $dir ), '/' );
			$prev = $stored[ $id ] ?? null;
			if ( ! $force && is_array( $prev ) && ( $prev['dir'] ?? '' ) === $dir && 'exposed' !== ( $prev['state'] ?? '' ) && (int) ( $prev['at'] ?? 0 ) > time() - self::TTL ) {
				$results[ $id ] = $prev;
				continue;
			}
			$probe          = self::probe( $dir, $f['suffix'], $fetch );
			$results[ $id ] = array(
				'state' => $probe['state'],
				'at'    => time(),
				'dir'   => $dir,
				'url'   => $probe['url'],
				'label' => $f['label'],
			);
		}
		if ( $results !== $stored ) {
			if ( empty( $results ) ) {
				delete_option( self::OPTION );
			} else {
				update_option( self::OPTION, $results, false );
			}
		}
		return $results;
	}

	/**
	 * The stored results that say a folder is served.
	 *
	 * @return array<string,array>
	 */
	public static function exposed(): array {
		$stored = get_option( self::OPTION, array() );
		$out    = array();
		foreach ( is_array( $stored ) ? $stored : array() as $id => $r ) {
			if ( is_array( $r ) && 'exposed' === ( $r['state'] ?? '' ) ) {
				$out[ (string) $id ] = $r;
			}
		}
		return $out;
	}

	/**
	 * Write a random file into the folder, fetch it, remove it.
	 *
	 * @param string        $dir    Folder.
	 * @param string        $suffix File extension.
	 * @param callable|null $fetch  Fetch override (tests).
	 * @return array{state: string, url: string}
	 */
	public static function probe( string $dir, string $suffix, ?callable $fetch = null ): array {
		$base = self::url_for( $dir );
		if ( null === $base || ! is_writable( $dir ) ) {
			return array(
				'state' => 'unknown',
				'url'   => '',
			);
		}
		$token = bin2hex( random_bytes( 16 ) );
		$name  = 'emcp-web-check-' . bin2hex( random_bytes( 6 ) ) . $suffix;
		if ( false === @file_put_contents( $dir . '/' . $name, $token ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
			return array(
				'state' => 'unknown',
				'url'   => $base . '/',
			);
		}
		try {
			$res = null !== $fetch ? $fetch( $base . '/' . $name ) : self::fetch( $base . '/' . $name );
		} finally {
			@unlink( $dir . '/' . $name ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$code = is_array( $res ) && isset( $res[0] ) ? (int) $res[0] : null;
		return array(
			'state' => self::classify( $code, is_array( $res ) ? (string) ( $res[1] ?? '' ) : '', $token ),
			'url'   => $base . '/',
		);
	}

	/**
	 * Pure: what a test fetch means. A redirect that was not followed proves nothing.
	 *
	 * @param int|null $code  HTTP status, null on a transport failure.
	 * @param string   $body  Response body.
	 * @param string   $token The test file's content.
	 * @return string closed, exposed or unknown.
	 */
	public static function classify( ?int $code, string $body, string $token ): string {
		if ( null === $code || ( $code >= 300 && $code < 400 ) ) {
			return 'unknown';
		}
		return ( 200 === $code && false !== strpos( $body, $token ) ) ? 'exposed' : 'closed';
	}

	/**
	 * The URL of a folder under uploads or wp-content, null elsewhere.
	 * Uses the stored scheme: cron run from WP-CLI would probe http:// on an https site.
	 *
	 * @param string $dir Folder.
	 */
	public static function url_for( string $dir ): ?string {
		$dir    = rtrim( wp_normalize_path( $dir ), '/' );
		$scheme = (string) wp_parse_url( (string) get_option( 'siteurl' ), PHP_URL_SCHEME );
		$roots  = array();
		if ( function_exists( 'wp_upload_dir' ) ) {
			$up = wp_upload_dir( null, false );
			if ( ! empty( $up['basedir'] ) && ! empty( $up['baseurl'] ) ) {
				$roots[] = array( (string) $up['basedir'], (string) $up['baseurl'] );
			}
		}
		$roots[] = array( WP_CONTENT_DIR, content_url() );
		foreach ( $roots as $root ) {
			$path = rtrim( wp_normalize_path( $root[0] ), '/' );
			if ( 0 !== stripos( $dir . '/', $path . '/' ) ) {
				continue;
			}
			$base = rtrim( $root[1], '/' );
			if ( 'https' === $scheme || 'http' === $scheme ) {
				$base = set_url_scheme( $base, $scheme );
			}
			return $base . substr( $dir, strlen( $path ) );
		}
		return null;
	}

	/**
	 * The nginx rule that closes a folder, '' without a URL.
	 *
	 * @param string $url The folder's URL.
	 */
	public static function nginx_rule( string $url ): string {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		return '' === trim( $path, '/' ) ? '' : 'location ^~ /' . trim( $path, '/' ) . '/ { deny all; }';
	}

	/**
	 * The Caddy (and FrankenPHP) line that closes a folder, '' without a URL.
	 * Checked on caddy:2-alpine: placed before file_server, the folder answers 403.
	 *
	 * @param string $url The folder's URL.
	 */
	public static function caddy_rule( string $url ): string {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		return '' === trim( $path, '/' ) ? '' : 'respond /' . trim( $path, '/' ) . '/* 403';
	}

	/**
	 * GET a URL on this site. Nothing from the response is trusted.
	 *
	 * @param string $url URL.
	 * @return array{0: int, 1: string}|null
	 */
	private static function fetch( string $url ): ?array {
		$res = wp_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 3,
				'sslverify'   => false,
			)
		);
		if ( is_wp_error( $res ) ) {
			return null;
		}
		return array( (int) wp_remote_retrieve_response_code( $res ), (string) wp_remote_retrieve_body( $res ) );
	}
}
