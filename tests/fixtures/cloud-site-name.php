<?php
define( 'ABSPATH', __DIR__ );
$GLOBALS['options']   = array();
// WordPress stores the title HTML-escaped (esc_html), UTF-8 characters as they are.
$GLOBALS['blogname']  = 'Ramoneur à Bergerac &amp; Co';
$GLOBALS['scheduled'] = array();
function is_wp_error( $value ) { return $value instanceof WP_Error; }
class WP_Error {
	private $data;
	public function __construct( $data = null ) { $this->data = $data; }
	public function get_error_data() { return $this->data; }
}
function get_option( $name, $default = false ) { return $GLOBALS['options'][ $name ] ?? $default; }
function update_option( $name, $value, $autoload = null ) { $GLOBALS['options'][ $name ] = $value; $GLOBALS['autoload'][ $name ] = $autoload; return true; }
function delete_option( $name ) { unset( $GLOBALS['options'][ $name ] ); return true; }
function get_bloginfo( $show ) { return 'name' === $show ? $GLOBALS['blogname'] : ''; }
// Core's wp_specialchars_decode() decodes only &amp; &lt; &gt; &quot; and &#039;, like this.
function wp_specialchars_decode( $text, $quotes ) { return htmlspecialchars_decode( $text, $quotes ); }
function add_action( $hook, $callback ) { $GLOBALS['actions'][ $hook ] = $callback; }
function wp_next_scheduled( $hook ) { return $GLOBALS['scheduled'][ $hook ] ?? false; }
function wp_schedule_single_event( $time, $hook ) { $GLOBALS['scheduled'][ $hook ] = $time; return true; }
class EMCP_Tools_Cloud {
	public static $connection = array();
	public static $bound = true;
	public static $uuid = 'uuid-1';
	public static function get_connection() { return self::$connection; }
	public static function is_connected() { return ! empty( self::$connection['refresh_token'] ); }
	public static function identity_bound() { return self::$bound; }
	public static function installation_base() { return 'https://allo-volet-33.fr'; }
	public static function site_uuid() { return self::$uuid; }
}
class EMCP_Tools_Cloud_Connect {
	public static function public_base() { return 'https://www.allo-volet-33.fr'; }
}
class EMCP_Tools_Cloud_Client {
	public static $calls = array();
	public static $answer = array( 'ok' => true );
	public static function post( $path, $body ) { self::$calls[] = array( $path, $body ); return self::$answer; }
}
require dirname( __DIR__, 2 ) . '/includes/cloud/class-cloud-site-name.php';
function check( $ok, $message ) { if ( ! $ok ) { throw new RuntimeException( $message ); } }
function bundle( array $extra = array() ) {
	return array_merge( array( 'refresh_token' => 'rt', 'installation_base' => 'https://allo-volet-33.fr' ), $extra );
}
function calls() { return count( EMCP_Tools_Cloud_Client::$calls ); }
function last_body() { return EMCP_Tools_Cloud_Client::$calls[ calls() - 1 ][1]; }
function expire_hold() {
	$hold = get_option( EMCP_Tools_Cloud_Site_Name::OPTION_HOLD );
	$hold['until'] = time() - 1;
	update_option( EMCP_Tools_Cloud_Site_Name::OPTION_HOLD, $hold, false );
}

// A connected site that never reported its title sends it, readable, with both addresses.
EMCP_Tools_Cloud::$connection = bundle();
check( 'sent' === EMCP_Tools_Cloud_Site_Name::sync(), 'The first report must be sent' );
check( '/api/cloud/v1/site/profile' === EMCP_Tools_Cloud_Client::$calls[0][0], 'The report goes to the site profile route' );
check( 'Ramoneur à Bergerac & Co' === last_body()['name'], 'The title is sent as people read it, not HTML-escaped' );
check( 'https://www.allo-volet-33.fr' === last_body()['base'] && 'https://allo-volet-33.fr' === last_body()['home'], 'The report carries both addresses' );
check( false === $GLOBALS['autoload'][ EMCP_Tools_Cloud_Site_Name::OPTION_SENT ], 'The record is not autoloaded' );

// Nothing changed: no request.
check( 'unchanged' === EMCP_Tools_Cloud_Site_Name::sync() && 1 === calls(), 'An unchanged title must not be sent again' );

// The owner renames the site in WordPress: the new title goes out.
$GLOBALS['blogname'] = 'Allo Volet 33';
check( 'sent' === EMCP_Tools_Cloud_Site_Name::sync() && 2 === calls(), 'A new title must be sent' );
check( 'Allo Volet 33' === last_body()['name'], 'The new title is the one sent' );

// A new identity (Connect as separate website) reports again, even with the same title.
EMCP_Tools_Cloud::$uuid = 'uuid-2';
check( 'sent' === EMCP_Tools_Cloud_Site_Name::sync() && 3 === calls(), 'A new site identity reports its title again' );

// An outage or an older Cloud (404) waits a week, because each try may rotate the token.
$GLOBALS['blogname'] = 'Allo Volet 33 bis';
EMCP_Tools_Cloud_Client::$answer = new WP_Error( array( 'status' => 404 ) );
check( 'failed' === EMCP_Tools_Cloud_Site_Name::sync() && 4 === calls(), 'A failed report is reported as failed' );
$hold = get_option( EMCP_Tools_Cloud_Site_Name::OPTION_HOLD );
check( $hold['until'] >= time() + 604800 - 5 && $hold['until'] <= time() + 604800, 'A failure waits as long as the keepalive' );
check( 'waiting' === EMCP_Tools_Cloud_Site_Name::sync() && 4 === calls(), 'The next daily tick must not try again' );
EMCP_Tools_Cloud_Client::$answer = array( 'ok' => true );
expire_hold();
check( 'sent' === EMCP_Tools_Cloud_Site_Name::sync() && 5 === calls(), 'After the wait the report is retried' );
check( false === get_option( EMCP_Tools_Cloud_Site_Name::OPTION_HOLD ), 'A sent report clears the wait' );

// A refusal that will not change for this title (409: another installation) waits for a new title.
$GLOBALS['blogname'] = 'Refused title';
EMCP_Tools_Cloud_Client::$answer = new WP_Error( array( 'status' => 409 ) );
check( 'failed' === EMCP_Tools_Cloud_Site_Name::sync() && 6 === calls(), 'The refused report was tried once' );
check( PHP_INT_MAX === get_option( EMCP_Tools_Cloud_Site_Name::OPTION_HOLD )['until'], 'A final refusal is not retried for that title' );
check( 'waiting' === EMCP_Tools_Cloud_Site_Name::sync() && 6 === calls(), 'A final refusal stays quiet' );
EMCP_Tools_Cloud_Client::$answer = array( 'ok' => true );
$GLOBALS['blogname'] = 'Another title';
check( 'sent' === EMCP_Tools_Cloud_Site_Name::sync() && 7 === calls(), 'A new title is tried again' );

// A network error carries no status: it waits a week too.
$GLOBALS['blogname'] = 'Offline title';
EMCP_Tools_Cloud_Client::$answer = new WP_Error( 'timeout' );
check( 'failed' === EMCP_Tools_Cloud_Site_Name::sync(), 'A network error fails' );
check( get_option( EMCP_Tools_Cloud_Site_Name::OPTION_HOLD )['until'] < PHP_INT_MAX, 'A network error is retried later' );
EMCP_Tools_Cloud_Client::$answer = array( 'ok' => true );
$before = calls();

// Never from a connection that may belong to another site.
foreach ( array(
	'no connection'         => array( array(), true ),
	'unhealthy'             => array( bundle( array( 'unhealthy' => true ) ), true ),
	'no identity marker'    => array( bundle(), false ),
	'copied to another URL' => array( bundle( array( 'installation_base' => 'https://ramoneur-bergerac.fr' ) ), true ),
) as $case => $setup ) {
	EMCP_Tools_Cloud::$connection = $setup[0];
	EMCP_Tools_Cloud::$bound      = $setup[1];
	check( 'skipped' === EMCP_Tools_Cloud_Site_Name::sync() && $before === calls(), "No report when: $case" );
}
EMCP_Tools_Cloud::$bound = true;

// An empty title is not sent.
EMCP_Tools_Cloud::$connection = bundle();
$GLOBALS['blogname'] = '   ';
check( 'skipped' === EMCP_Tools_Cloud_Site_Name::sync() && $before === calls(), 'An empty title is not sent' );

// A title change schedules one report a minute later, and only while connected.
EMCP_Tools_Cloud_Site_Name::schedule();
$at = $GLOBALS['scheduled'][ EMCP_Tools_Cloud_Site_Name::HOOK ] ?? 0;
check( $at >= time() + 55, 'A title change schedules a report about a minute later' );
EMCP_Tools_Cloud_Site_Name::schedule();
check( $at === $GLOBALS['scheduled'][ EMCP_Tools_Cloud_Site_Name::HOOK ], 'A second change does not add another event' );
$GLOBALS['scheduled'] = array();
EMCP_Tools_Cloud::$connection = array();
EMCP_Tools_Cloud_Site_Name::schedule();
check( empty( $GLOBALS['scheduled'] ), 'A disconnected site schedules nothing' );

// forget() makes the next connection report again.
EMCP_Tools_Cloud_Site_Name::forget();
check( '' === get_option( EMCP_Tools_Cloud_Site_Name::OPTION_SENT, '' ) && false === get_option( EMCP_Tools_Cloud_Site_Name::OPTION_HOLD ), 'forget() drops both records' );
echo "PASS\n";
