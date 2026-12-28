<?php
/** The split of cloud-config-sync into read, push and apply. Runs alone: entitled() caches per process. */
define( 'ABSPATH', __DIR__ );
define( 'EMCP_TOOLS_VERSION', '9.9.9' );
$options  = array();
$writes   = array();
$paid     = 'unpaid' !== ( $argv[1] ?? '' );
$calls    = array();
$stored   = null;
$history  = array();
$abilities = array();
class WP_Error {
	public function __construct( public $code, public $message = '' ) {}
	public function get_error_code() { return $this->code; }
}
class EMCP_Tools_Cloud {
	public static function is_connected() { return true; }
}
class EMCP_Tools_Cloud_Sync {
	public static function status() { return array( 'limits' => array( 'syncSettings' => $GLOBALS['paid'] ) ); }
	public static function push_config( $type, $data ) { $GLOBALS['calls'][] = array( 'push', $type, $data ); return array( 'ok' => true ); }
	public static function pull_config( $type ) { $GLOBALS['calls'][] = array( 'pull', $type ); return $GLOBALS['stored'] ?? new WP_Error( 'cloud_http_404', 'not_found' ); }
}
class EMCP_Tools_Change_Recorder {
	public static function record_options( $before, $summary, $target, $domain, $action ) { $GLOBALS['history'][] = $before; }
}
class EMCP_Tools_Admin {
	const DEFAULTS_VERSION = 83;
	public static $broken = false;
	public function shipped_off_slugs(): array {
		if ( self::$broken ) { throw new Exception( 'no list' ); }
		return array( 'emcp-tools/write-file', 'emcp-tools/run-wp-cli', 'emcp-tools/cloud-config-push' );
	}
	public function default_disabled_changes( $applied ) { return array( 'add' => array(), 'strip' => array() ); }
	public static function split_cloud_config_sync( array $list ): array { return $list; }
}
function __( $text, $domain = 'default' ) { return $text; }
function _n( $one, $many, $n, $domain = 'default' ) { return 1 === $n ? $one : $many; }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function current_user_can( $cap ) { return true; }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $k ) ); }
function sanitize_text_field( $s ) { return trim( strip_tags( $s ) ); }
function esc_url_raw( $s ) { return $s; }
function home_url() { return 'https://this.example'; }
function apply_filters( $hook, $value ) { return $value; }
function get_option( $key, $default = false ) { return array_key_exists( $key, $GLOBALS['options'] ) ? $GLOBALS['options'][ $key ] : $default; }
function update_option( $key, $value ) { $GLOBALS['writes'][] = $key; $GLOBALS['options'][ $key ] = $value; return true; }
function emcp_tools_register_ability( $name, $args ) { $GLOBALS['abilities'][ $name ] = $args; }
require __DIR__ . '/../../includes/cloud/class-settings-sync.php';
require __DIR__ . '/../../includes/abilities/class-cloud-abilities.php';

function check( $value, $why ) { if ( ! $value ) { fwrite( STDERR, $why . "\n" ); exit( 1 ); } }
function run( $tool, $input = null ) {
	$name = 'emcp-tools/' . $tool;
	check( isset( $GLOBALS['abilities'][ $name ] ), "$tool is not registered" );
	return call_user_func( $GLOBALS['abilities'][ $name ]['execute_callback'], $input );
}
function blob( array $data ) { return array( 'type' => 'settings', 'data' => json_encode( $data ), 'version' => 1 ); }

$tools = new EMCP_Tools_Cloud_Abilities();
$tools->register();

if ( ! $paid ) {
	foreach ( array( array( 'cloud-config-read', array( 'type' => 'settings' ) ), array( 'cloud-config-push', array( 'type' => 'settings' ) ), array( 'cloud-settings-apply', array() ) ) as list( $tool, $input ) ) {
		$r = run( $tool, $input );
		check( is_wp_error( $r ) && 'not_entitled' === $r->code, "$tool must need the paid plan for settings" );
	}
	check( array() === $calls && array() === $writes, 'A refused call must reach neither Cloud nor the options' );
	echo "PASS\n";
	exit;
}

// Registration.
check( ! isset( $abilities['emcp-tools/cloud-config-sync'] ) && ! in_array( 'emcp-tools/cloud-config-sync', $tools->get_ability_names(), true ), 'The mixed tool must be gone' );
foreach ( array( 'cloud-config-read' => array( true, false ), 'cloud-config-push' => array( false, true ), 'cloud-settings-apply' => array( false, true ) ) as $tool => list( $readonly, $destructive ) ) {
	check( in_array( 'emcp-tools/' . $tool, $tools->get_ability_names(), true ), "$tool is missing from the names" );
	$a = $abilities[ 'emcp-tools/' . $tool ] ?? array();
	check( $a, "$tool is not registered" );
	check( $readonly === $a['meta']['annotations']['readonly'] && $destructive === $a['meta']['annotations']['destructive'], "$tool has the wrong hints" );
	check( false === $a['input_schema']['additionalProperties'], "$tool must refuse unknown arguments" );
	foreach ( (array) $a['input_schema']['properties'] as $p ) { check( isset( $p['type'] ), "$tool has an argument without a type" ); }
}
check( '{}' === json_encode( $abilities['emcp-tools/cloud-settings-apply']['input_schema']['properties'] ), 'Apply takes no arguments, as an object' );

// Read.
$stored = blob( array( 'emcp_tools_dispatcher_mode' => '1' ) );
check( $stored === run( 'cloud-config-read', array( 'type' => 'settings' ) ), 'Read returns what is stored' );
check( array( array( 'pull', 'settings' ) ) === $calls && array() === $writes, 'Read must only read' );
$stored = null;
check( 'nothing_pushed' === run( 'cloud-config-read', array( 'type' => 'settings' ) )->code, 'Read explains an empty Cloud' );
check( 'cloud_http_404' === run( 'cloud-config-read', array( 'type' => 'brand_kit' ) )->code, 'Other types keep the Cloud answer' );

// Push.
$calls   = array();
$options = array( 'emcp_tools_dispatcher_mode' => '1' );
check( 'data_not_accepted' === run( 'cloud-config-push', array( 'type' => 'settings', 'data' => array( 'emcp_tools_dispatcher_mode' => '0' ) ) )->code, 'Settings refuse data' );
foreach ( array( array(), array( 'data' => null ), array( 'data' => array() ) ) as $data ) {
	check( 'data_required' === run( 'cloud-config-push', array( 'type' => 'brand_kit' ) + $data )->code, 'Other types need data' );
}
check( array() === $calls, 'A refused push must not reach Cloud' );
foreach ( array( array(), array( 'data' => null ), array( 'data' => array() ) ) as $data ) {
	check( array( 'pushed' => 1 ) === run( 'cloud-config-push', array( 'type' => 'settings' ) + $data ), 'An empty placeholder counts as no data' );
}
check( '1' === $calls[0][2]['emcp_tools_dispatcher_mode'], 'Push sends this site\'s own settings' );
run( 'cloud-config-push', array( 'type' => 'brand_kit', 'data' => array( 'slug' => 'x' ) ) );
check( array( 'push', 'brand_kit', array( 'slug' => 'x' ) ) === end( $calls ), 'Push sends the given data' );
check( array() === $writes, 'Push must not change this site' );

// Apply: tools that ship off and are off here stay off.
$options = array( 'emcp_tools_disabled_tools' => array( 'emcp-tools/write-file', 'emcp-tools/run-wp-cli', 'emcp-tools/list-posts' ) );
$stored  = blob( array(
	'emcp_tools_disabled_tools'        => array( 'emcp-tools/run-wp-cli', 'emcp-tools/get-post' ),
	'emcp_tools_auto_enable_new_tools' => '1',
	'emcp_tools_dispatcher_mode'       => '1',
	'_meta'                            => array( 'site' => 'https://a.example', 'defaults_version' => 83 ),
) );
$r = run( 'cloud-settings-apply' );
check( ! is_wp_error( $r ), 'Apply works without arguments' );
check( array( 'emcp-tools/run-wp-cli', 'emcp-tools/get-post', 'emcp-tools/write-file' ) === $options['emcp_tools_disabled_tools'], 'Shipped-off tools stay off, the rest follows the stored list' );
check( array( 'emcp_tools_auto_enable_new_tools', 'emcp-tools/write-file' ) === $r['kept_off'] && 2 === $r['kept_off_count'], 'The answer names what stayed off' );
check( ! isset( $options['emcp_tools_auto_enable_new_tools'] ), 'Tools of later updates must not be switched on either' );
check( 2 === $r['applied'] && '1' === $options['emcp_tools_dispatcher_mode'] && 'https://a.example' === $r['source']['site'], 'The rest is applied' );
check( 1 === count( array_keys( $writes, 'emcp_tools_disabled_tools', true ) ), 'The list is written once, in its final form' );
check( 1 === count( $history ) && array( 'emcp-tools/write-file', 'emcp-tools/run-wp-cli', 'emcp-tools/list-posts' ) === $history[0]['emcp_tools_disabled_tools'], 'One History entry holds the old values' );

// A shipped-off tool the owner switched on stays on, and an empty list applies as empty.
$options = array( 'emcp_tools_disabled_tools' => array( 'emcp-tools/list-posts' ), 'emcp_tools_auto_enable_new_tools' => '1' );
$stored  = blob( array( 'emcp_tools_disabled_tools' => array(), 'emcp_tools_auto_enable_new_tools' => '1' ) );
$r       = run( 'cloud-settings-apply', array() );
check( array() === $options['emcp_tools_disabled_tools'] && array() === $r['kept_off'] && 2 === $r['applied'], 'An empty list applies as empty' );

// A list that is not a list switches nothing on, from the tool or from the button.
foreach ( array( '', null, false, 'emcp-tools/x' ) as $broken ) {
	$options = array( 'emcp_tools_disabled_tools' => array( 'emcp-tools/write-file' ) );
	$stored  = blob( array( 'emcp_tools_disabled_tools' => $broken, 'emcp_tools_dispatcher_mode' => '1' ) );
	check( 1 === run( 'cloud-settings-apply' )['applied'] && 1 === EMCP_Tools_Settings_Sync::pull_and_apply()['applied'], 'Only the other setting is applied' );
	check( array( 'emcp-tools/write-file' ) === $options['emcp_tools_disabled_tools'], 'A malformed list is left out: ' . json_encode( $broken ) );
}

// Without the list of shipped-off tools, nothing is switched on.
EMCP_Tools_Admin::$broken = true;
$options = array( 'emcp_tools_disabled_tools' => array( 'emcp-tools/list-posts' ) );
$stored  = blob( array( 'emcp_tools_disabled_tools' => array() ) );
$r       = run( 'cloud-settings-apply' );
check( array( 'emcp-tools/list-posts' ) === $r['kept_off'] && array( 'emcp-tools/list-posts' ) === $options['emcp_tools_disabled_tools'], 'Fail closed' );

// A long list is cut in the answer, not on the site.
$many    = array_map( static fn( $n ) => 'emcp-tools/t' . $n, range( 100, 199 ) );
$options = array( 'emcp_tools_disabled_tools' => $many );
$r       = run( 'cloud-settings-apply' );
check( 50 === count( $r['kept_off'] ) && 100 === $r['kept_off_count'] && $many === $options['emcp_tools_disabled_tools'], 'A long answer is cut' );

// The Connection screen's button follows the stored list: a person pressed it.
EMCP_Tools_Admin::$broken = false;
$options = array( 'emcp_tools_disabled_tools' => array( 'emcp-tools/write-file' ) );
$r       = EMCP_Tools_Settings_Sync::pull_and_apply();
check( array() === $options['emcp_tools_disabled_tools'] && ! isset( $r['kept_off'] ), 'The button is unchanged' );
echo "PASS\n";
