<?php
/**
 * The Connection screen's Disconnect removes the site from the Cloud account
 * (Account > Connected Sites), not only the local credentials.
 */
define( 'ABSPATH', __DIR__ );
$options = array();
$calls = array();
$site_disconnect_ok = true;
$registration_lock = true;
function get_option( $key, $default = false ) { return $GLOBALS['options'][ $key ] ?? $default; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['options'][ $key ] = $value; }
function delete_option( $key ) { unset( $GLOBALS['options'][ $key ] ); }
function home_url() { return 'https://site.test'; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function wp_generate_uuid4() { return bin2hex( random_bytes( 16 ) ); }
function delete_transient( $key ) { unset( $GLOBALS['options'][ $key ] ); }
function apply_filters( $hook, $value ) { return $value; }
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
class WP_Error {}
class EMCP_Tools_OAuth_Store {
	public static function find_client_by_registration( $name, $uris ) { return array(); }
	public static function acquire_client_registration_lock( $name, $uris ) {
		$lock = $GLOBALS['registration_lock'];
		return is_array( $lock ) ? array_shift( $GLOBALS['registration_lock'] ) : $lock;
	}
	public static function release_client_registration_lock( $name, $uris ) {}
}
class EMCP_Tools_Cloud_Client {
	public static function delete_gateway_credential() {
		$GLOBALS['calls'][] = 'gateway';
		// Another request (a refresh of the page while Cloud is slow) reads the database.
		$GLOBALS['stored_during'][] = get_option( EMCP_Tools_Cloud::OPTION_CONNECTION );
		// An expired access token is renewed on the way.
		if ( isset( $GLOBALS['renewed'] ) ) {
			EMCP_Tools_Cloud::save_connection( array( 'refresh_token' => $GLOBALS['renewed'] ) + EMCP_Tools_Cloud::get_connection() );
		}
		return true;
	}
	public static function disconnect_site() {
		$GLOBALS['calls'][] = 'site:' . ( EMCP_Tools_Cloud::is_connected() ? 'connected' : 'not-connected' );
		return $GLOBALS['site_disconnect_ok'];
	}
}
class EMCP_Tools_Cloud_Http {
	public static function post_form( $url, $body, $headers ) { $GLOBALS['calls'][] = 'revoke:' . $body['token']; return array(); }
}
require dirname( __DIR__, 2 ) . '/includes/class-secret.php';
require dirname( __DIR__, 2 ) . '/includes/cloud/class-cloud.php';
require dirname( __DIR__, 2 ) . '/includes/cloud/class-cloud-connect.php';
require dirname( __DIR__, 2 ) . '/includes/cloud/class-gateway-credential.php';
function check( $ok, $message ) { if ( ! $ok ) { throw new RuntimeException( $message ); } }

EMCP_Tools_Cloud::site_uuid();
EMCP_Tools_Cloud::save_connection( array( 'access_token' => 'at', 'refresh_token' => 'rt', 'client_id' => 'c' ) );
EMCP_Tools_Cloud_Connect::disconnect();
check(
	array( 'gateway', 'site:connected', 'revoke:rt' ) === $calls,
	'Disconnect must remove the Gateway credential and the site while the connection still works, then revoke: ' . json_encode( $calls )
);
check( ! EMCP_Tools_Cloud::is_connected(), 'Disconnect must clear the local connection' );

check( array( false ) === $stored_during, 'The site must already be disconnected while Cloud is still answering' );

// A token renewed on the way out is the one to revoke, and does not bring the connection back.
$calls = array();
$renewed = 'rt-renewed';
EMCP_Tools_Cloud::save_connection( array( 'access_token' => 'at', 'refresh_token' => 'rt', 'client_id' => 'c' ) );
EMCP_Tools_Cloud_Connect::disconnect();
check( in_array( 'revoke:rt-renewed', $calls, true ), 'The renewed token must be revoked: ' . json_encode( $calls ) );
check( ! EMCP_Tools_Cloud::is_connected() && false === get_option( EMCP_Tools_Cloud::OPTION_CONNECTION ), 'A renewal must not bring the connection back' );
unset( $renewed );

// Cloud refusing or unreachable must never keep the site connected locally.
$calls = array();
$site_disconnect_ok = false;
EMCP_Tools_Cloud::save_connection( array( 'access_token' => 'at', 'refresh_token' => 'rt2', 'client_id' => 'c' ) );
EMCP_Tools_Cloud_Connect::disconnect();
check( in_array( 'revoke:rt2', $calls, true ), 'A failed site removal must still revoke' );
check( ! EMCP_Tools_Cloud::is_connected(), 'A failed site removal must still clear the local connection' );

// A Gateway sign-in that was busy is revoked once Cloud has answered; if it is still
// busy then, the caller hears it.
update_option( EMCP_Tools_Gateway_Credential::OPTION_FLAG, 1 );
foreach ( array( array( false, true ), array( false, false ) ) as $locks ) {
	EMCP_Tools_Cloud::save_connection( array( 'access_token' => 'at', 'refresh_token' => 'rt3', 'client_id' => 'c' ) );
	update_option( EMCP_Tools_Gateway_Credential::OPTION_FLAG, 1 );
	$registration_lock = $locks;
	$revoked = EMCP_Tools_Cloud_Connect::disconnect();
	check( $locks[1] === $revoked, 'Disconnect must tell whether Gateway access is gone' );
	check( $revoked === ( false === get_option( EMCP_Tools_Gateway_Credential::OPTION_FLAG ) ), 'The switch must match the credential' );
	check( ! EMCP_Tools_Cloud::is_connected(), 'The site is disconnected either way' );
}
// Separating a copy says the same.
$registration_lock = false;
check( false === EMCP_Tools_Cloud::separate_identity(), 'Separating must tell when the copied sign-in is still there' );
check( 1 === get_option( EMCP_Tools_Gateway_Credential::OPTION_FLAG ), 'The switch must not claim it is gone' );
$registration_lock = true;
check( true === EMCP_Tools_Cloud::separate_identity(), 'Separating must confirm' );

// Switching Gateway access off must say when it did not happen.
update_option( EMCP_Tools_Gateway_Credential::OPTION_FLAG, 1 );
$registration_lock = false;
check( false === EMCP_Tools_Gateway_Credential::deprovision(), 'A busy credential must be reported' );
check( 1 === get_option( EMCP_Tools_Gateway_Credential::OPTION_FLAG ), 'A busy credential stays on' );
$registration_lock = true;
check( true === EMCP_Tools_Gateway_Credential::deprovision(), 'Switching off must be confirmed' );
check( false === get_option( EMCP_Tools_Gateway_Credential::OPTION_FLAG ), 'The switch must stay off' );

echo "PASS\n";
