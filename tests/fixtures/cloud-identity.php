<?php
define( 'ABSPATH', __DIR__ );
$options = array();
$base = 'https://source.test/site';
$local_revoked = false;
function get_option( $key, $default = false ) { return $GLOBALS['options'][ $key ] ?? $default; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['options'][ $key ] = $value; }
function delete_option( $key ) { unset( $GLOBALS['options'][ $key ] ); }
function home_url() { return $GLOBALS['base']; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function wp_unslash( $value ) { return $value; }
function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
function wp_generate_uuid4() { return bin2hex( random_bytes( 16 ) ); }
function wp_cache_delete( $key, $group = '' ) { $GLOBALS['forgotten'][] = $key; return true; }
function delete_transient( $key ) { unset( $GLOBALS['options'][ $key ] ); }
function apply_filters( $hook, $value ) { return $value; }
function current_user_can( $cap ) { return $GLOBALS['allowed'] ?? true; }
function check_admin_referer( $action ) { if ( ! ( $GLOBALS['nonce_valid'] ?? true ) ) { throw new RuntimeException( 'Invalid nonce' ); } }
function esc_html__( $text, $domain ) { return $text; }
function wp_die( $message, $title = '', $args = array() ) { throw new RuntimeException( $message ); }
class EMCP_Tools_OAuth_Store {
	public static function find_client_by_registration( $name, $uris ) { return array( 'client_id' => 'copied-gateway' ); }
	public static function revoke_client( $id ) { $GLOBALS['local_revoked'] = 'copied-gateway' === $id; }
	public static function acquire_client_registration_lock( $name, $uris ) { return true; }
	public static function release_client_registration_lock( $name, $uris ) {}
	public static function acquire_client_token_lock( $id ) { return true; }
	public static function release_client_token_lock( $id ) {}
	public static function revoke_client_locked( $id ) { $GLOBALS['local_revoked'] = 'copied-gateway' === $id; return 1; }
}
class EMCP_Tools_Cloud_Client {
	public static function delete_gateway_credential() { throw new RuntimeException( 'Must not revoke the source remotely' ); }
}
require dirname( __DIR__, 2 ) . '/includes/class-secret.php';
require dirname( __DIR__, 2 ) . '/includes/cloud/class-cloud.php';
require dirname( __DIR__, 2 ) . '/includes/cloud/class-cloud-connect.php';
require dirname( __DIR__, 2 ) . '/includes/cloud/class-gateway-credential.php';
function check( $ok, $message ) { if ( ! $ok ) { throw new RuntimeException( $message ); } }
$uuid = EMCP_Tools_Cloud::site_uuid();
EMCP_Tools_Cloud::save_connection( array( 'access_token' => 'source-token', 'refresh_token' => 'source-refresh' ) );
check( ! EMCP_Tools_Cloud::identity_conflict(), 'Source must remain connected' );
check( EMCP_Tools_Cloud::is_connected(), 'Source credentials must be readable' );
$source_options = $options;
foreach ( array( 'permission', 'nonce', 'method', 'confirmation' ) as $case ) {
	$GLOBALS['allowed'] = 'permission' !== $case;
	$GLOBALS['nonce_valid'] = 'nonce' !== $case;
	$_SERVER['REQUEST_METHOD'] = 'method' === $case ? 'GET' : 'POST';
	$_POST['confirm_separate'] = 'confirmation' === $case ? '0' : '1';
	$rejected = false;
	try { EMCP_Tools_Cloud_Connect::handle_separate(); } catch ( RuntimeException $error ) { $rejected = true; }
	check( $rejected, 'Invalid separation must be rejected: ' . $case );
	check( $options === $source_options, 'Rejected separation must not change identity' );
}
$base = 'https://source.test/clone';
check( EMCP_Tools_Cloud::identity_conflict(), 'A different subdirectory must be detected' );
check( array() === EMCP_Tools_Cloud::get_connection(), 'Clone must not expose copied credentials' );
check( ! EMCP_Tools_Cloud_Connect::refresh(), 'Clone must not refresh copied credentials' );
EMCP_Tools_Cloud::separate_identity();
check( $local_revoked, 'Copied local Gateway tokens must be revoked' );
check( $uuid !== EMCP_Tools_Cloud::site_uuid(), 'Clone needs a new identity' );
check( ! EMCP_Tools_Cloud::identity_conflict(), 'New identity must belong to clone' );
check( ! EMCP_Tools_Cloud::is_connected(), 'Clone must reconnect explicitly' );
$options = $source_options;
$base = 'https://source.test/site/';
check( EMCP_Tools_Cloud::is_connected(), 'Source copy must remain connected' );
check( $uuid === EMCP_Tools_Cloud::site_uuid(), 'Source identity must survive' );

// Ticket 210: a staging tool rewrites the address in every option it can read, the
// plain marker included, so the copy looked like the original and used its connection.
$copy = function ( array $options ) {
	$options[ EMCP_Tools_Cloud::OPTION_IDENTITY_BASE ] = 'https://staging.test';
	return $options;
};
$base    = 'https://staging.test';
$options = $copy( $source_options );
check( EMCP_Tools_Cloud::identity_conflict(), 'A copy with a rewritten marker must be detected' );
check( ! EMCP_Tools_Cloud::is_connected(), 'Such a copy must not use the original connection' );

// Other salts: the copied connection cannot be read, yet the identity is still the original's.
$options[ EMCP_Tools_Cloud::OPTION_CONNECTION ] = 'emcps1:s:unreadable';
check( EMCP_Tools_Cloud::identity_conflict(), 'A copy with other salts must be detected' );

// A connection saved before this release has no fingerprint: the address inside it tells.
$options = $copy( $source_options );
unset( $options[ EMCP_Tools_Cloud::OPTION_IDENTITY_HASH ] );
check( EMCP_Tools_Cloud::identity_conflict(), 'The address inside an older connection must tell a copy' );

$forgotten = array();
EMCP_Tools_Cloud::reload_connection();
check( array() === array_diff( array( 'notoptions', EMCP_Tools_Cloud::OPTION_CONNECTION, EMCP_Tools_Cloud::OPTION_IDENTITY_BASE, EMCP_Tools_Cloud::OPTION_IDENTITY_HASH ), $forgotten ), 'A reload must read the database, not this process' );

EMCP_Tools_Cloud::separate_identity();
check( ! EMCP_Tools_Cloud::identity_conflict(), 'A separated copy is its own site' );
EMCP_Tools_Cloud::save_connection( array( 'access_token' => 'own', 'refresh_token' => 'own' ) );
check( EMCP_Tools_Cloud::is_connected(), 'A separated copy can connect' );

// An older site with no fingerprint gets one as soon as it proves to be the original.
$base    = 'https://source.test/site';
$options = $source_options;
unset( $options[ EMCP_Tools_Cloud::OPTION_IDENTITY_HASH ] );
check( EMCP_Tools_Cloud::is_connected(), 'An older connection stays connected' );
check( '' !== get_option( EMCP_Tools_Cloud::OPTION_IDENTITY_HASH, '' ), 'The original gets its fingerprint on the first read, before anybody copies it' );
check( false === strpos( get_option( EMCP_Tools_Cloud::OPTION_IDENTITY_HASH ), 'source.test' ), 'A search and replace must not find the address in it' );
// A copy never vouches for itself: neither with an address from elsewhere, nor with a
// connection it cannot read.
$base = 'https://staging.test';
foreach ( array( $source_options[ EMCP_Tools_Cloud::OPTION_CONNECTION ], 'emcps1:s:unreadable', '' ) as $stored ) {
	$options = $copy( $source_options );
	unset( $options[ EMCP_Tools_Cloud::OPTION_IDENTITY_HASH ] );
	$options[ EMCP_Tools_Cloud::OPTION_CONNECTION ] = $stored;
	EMCP_Tools_Cloud::identity_conflict();
	check( ! isset( $options[ EMCP_Tools_Cloud::OPTION_IDENTITY_HASH ] ), 'A copy must not get a fingerprint of its own' );
}
echo "PASS\n";
