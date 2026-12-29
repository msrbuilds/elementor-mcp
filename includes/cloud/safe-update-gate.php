<?php
/** Loaded at the start of wp-config.php during an explicitly approved update window. */
// Only the copy inside a job folder runs; the plugin's own copy refuses direct requests.
if ( 0 !== strpos( basename( __DIR__ ), '.emcp-update-' ) ) { exit; }
if ( defined( 'EMCP_UPDATE_INTERNAL' ) && EMCP_UPDATE_INTERNAL ) { return; }
try {
	// A failed require is a fatal, not an exception, so check the file first.
	if ( ! is_file( __DIR__ . '/runtime.php' ) ) { throw new RuntimeException( 'runtime_missing' ); }
	require_once __DIR__ . '/runtime.php';
	// Past the deadline, a window that changed nothing reopens the site by itself.
	$emcp_update_state = EMCP_Update_Runtime::expire( __DIR__ );
	if ( in_array( $emcp_update_state['phase'], EMCP_Update_Runtime::TERMINAL, true ) ) { return; }
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Runs without WordPress loaded, so wp_unslash() is unavailable.
	$emcp_update_auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Runs without WordPress loaded, so wp_unslash() is unavailable.
	$emcp_update_path = parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH );
	$emcp_update_paths = array_map( static fn( $path ) => $emcp_update_state['base_path'] . $path, $emcp_update_state['paths'] );
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Runs without WordPress loaded, so wp_unslash() is unavailable.
	$emcp_update_probe = $_SERVER['HTTP_X_EMCP_UPDATE_PROBE'] ?? '';
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Runs without WordPress loaded, so wp_unslash() is unavailable.
	if ( 'GET' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && in_array( $emcp_update_path, $emcp_update_paths, true ) && preg_match( '/^[a-f0-9-]{36}$/D', $emcp_update_probe ) && preg_match( '/^Bearer ([a-f0-9]{64})$/D', $emcp_update_auth, $emcp_update_match ) && hash_equals( $emcp_update_state['token_hash'], hash( 'sha256', $emcp_update_match[1] ) ) ) {
		// Cloud checks "/" and follows no redirect. With the default language in a folder,
		// "/" only redirects there, so answer with the page visitors land on.
		if ( ! empty( $emcp_update_state['home_path'] ) && $emcp_update_state['base_path'] . '/' === $emcp_update_path ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Runs without WordPress loaded, so wp_unslash() is unavailable.
			$_SERVER['REQUEST_URI'] = $emcp_update_state['home_path'] . strstr( $_SERVER['REQUEST_URI'], '?' );
		}
		if ( ! defined( 'DISABLE_WP_CRON' ) ) { define( 'DISABLE_WP_CRON', true ); }
		if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
		if ( ! defined( 'DONOTCACHEDB' ) ) { define( 'DONOTCACHEDB', true ); }
		if ( ! defined( 'DONOTCACHEOBJECT' ) ) { define( 'DONOTCACHEOBJECT', true ); }
		ob_start();
		register_shutdown_function( static function () use ( $emcp_update_probe ) {
			$error = error_get_last();
			// A cache can exit before WordPress loads and serve a healthy-looking
			// stale page. Only acknowledge a probe that reached a full bootstrap.
			if ( function_exists( 'did_action' ) && did_action( 'wp_loaded' ) && ( ! $error || ! in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR ), true ) ) ) {
				header( 'X-EMCP-Update-Probe-Result: ' . $emcp_update_probe );
				header( 'Cache-Control: no-store' );
			}
		} );
		return;
	}
} catch ( Throwable $error ) { /* An unreadable recovery journal must not reopen writes. */ }
http_response_code( 503 );
header( 'Retry-After: 120' );
header( 'Cache-Control: no-store' );
header( 'Content-Type: text/html; charset=utf-8' );
echo '<!doctype html><html lang="en"><title>Maintenance</title><h1>Scheduled maintenance</h1><p>This website is installing verified updates. Please try again shortly.</p></html>';
exit;
