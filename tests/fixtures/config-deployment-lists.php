<?php
/** What a managed deployment writes for the disabled tools list, against a stand-in for the options table. */
define( 'ABSPATH', __DIR__ );
define( 'DB_USER', '' ); define( 'DB_PASSWORD', '' ); define( 'DB_NAME', 'x' ); define( 'DB_HOST', '' ); define( 'ARRAY_A', 'ARRAY_A' );
$rows = array();
class wpdb {
	public $options = 'wp_options';
	public $last_error = '';
	public function suppress_errors( $on ) {}
	public function close() {}
	public function prepare( $sql, ...$args ) { return (object) array( 'sql' => $sql, 'args' => $args ); }
	public function get_var( $q ) {
		$sql = is_object( $q ) ? $q->sql : $q;
		if ( str_contains( $sql, 'ENGINE' ) ) { return 'InnoDB'; }
		if ( str_contains( $sql, '_LOCK' ) ) { return '1'; }
		if ( str_contains( $sql, 'COUNT' ) ) { return '0'; }
		return $GLOBALS['rows'][ $q->args[0] ] ?? null;
	}
	public function get_results( $q, $format ) {
		$out = array();
		foreach ( $q->args as $name ) { if ( isset( $GLOBALS['rows'][ $name ] ) ) { $out[] = array( 'option_name' => $name, 'option_value' => $GLOBALS['rows'][ $name ] ); } }
		return $out;
	}
	public function query( $q ) {
		if ( is_object( $q ) ) {
			if ( str_starts_with( $q->sql, 'DELETE' ) ) { unset( $GLOBALS['rows'][ $q->args[0] ] ); } else { $GLOBALS['rows'][ $q->args[0] ] = $q->args[1]; }
		}
		return 1;
	}
}
$wpdb = new wpdb();
class WP_Error { public function __construct( public $code, $m = '' ) {} public function get_error_code() { return $this->code; } }
class EMCP_Tools_Cloud { const OPTION_SITE_UUID = 'uuid'; public static function identity_conflict() { return false; } }
function __( $text, $domain = 'default' ) { return $text; }
function current_user_can( $c ) { return true; }
function get_option( $k, $default = false ) { return 'uuid' === $k ? 'site' : $default; }
function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
function wp_cache_delete( $k, $g ) {}
function untrailingslashit( $s ) { return rtrim( $s, '/' ); }
function maybe_unserialize( $v ) { $r = @unserialize( $v, array( 'allowed_classes' => false ) ); return false === $r ? $v : $r; }
require __DIR__ . '/../../includes/admin/trait-admin-settings.php';
class EMCP_Tools_Admin {
	use EMCP_Tools_Admin_Settings_Trait;
	const OPTION_DISABLED_TOOLS = 'emcp_tools_disabled_tools';
	const DEFAULTS_VERSION = 83;
	public static function cloud_tool_slugs() { return array(); }
	public function get_all_tool_slugs() { return array( 'emcp-tools/write-file', 'emcp-tools/get-post', 'emcp-tools/cloud-config-push' ); }
	/** create-variable ships off, but this site's catalog does not list it. */
	public function default_disabled_changes( int $v ): array { return array( 'strip' => array(), 'add' => array( 'emcp-tools/write-file', 'emcp-tools/create-variable', 'emcp-tools/cloud-config-push' ) ); }
}
require __DIR__ . '/../../includes/cloud/class-settings-sync.php';
require __DIR__ . '/../../includes/cloud/class-config-deployment.php';
function check( $ok, $why ) { if ( ! $ok ) { fwrite( STDERR, $why . "\n" ); exit( 1 ); } }
function stored(): array { return maybe_unserialize( $GLOBALS['rows']['emcp_tools_disabled_tools'] ); }
function deploy( array $now, array $wanted, int $n ) {
	$GLOBALS['rows'] = array( 'uuid' => 'site', 'emcp_tools_disabled_tools' => serialize( $now ) );
	return EMCP_Tools_Config_Deployment::execute( request( $now, $wanted, $n ) );
}
function request( array $now, array $wanted, int $n ): array {
	return array( 'action' => 'apply', 'operation_id' => sprintf( '11111111-1111-4111-8111-%012d', $n ), 'site_uuid' => 'site', 'confirm' => true,
		'expected' => EMCP_Tools_Config_Deployment::fingerprint( array( 'emcp_tools_disabled_tools' => $now ) ), 'settings' => array( 'emcp_tools_disabled_tools' => $wanted ) );
}
function undo( int $n ) { return EMCP_Tools_Config_Deployment::execute( array( 'action' => 'rollback', 'operation_id' => sprintf( '11111111-1111-4111-8111-%012d', $n ), 'site_uuid' => 'site', 'confirm' => true ) ); }
$three = array( 'emcp-tools/cloud-config-push', 'emcp-tools/cloud-config-read', 'emcp-tools/cloud-settings-apply' );

// A tool wp-admin can switch on is refused, as before.
$r = deploy( array( 'emcp-tools/write-file' ), array(), 1 );
check( $r instanceof WP_Error && 'enable_requires_admin' === $r->code && array( 'emcp-tools/write-file' ) === stored(), 'A listed tool that ships off is refused' );

// A tool nobody can switch on here must not block the deployment, and stays off.
$now    = array( 'emcp-tools/create-variable', 'emcp-tools/write-file' );
$wanted = array( 'emcp-tools/get-post', 'emcp-tools/write-file' );
$r      = deploy( $now, $wanted, 2 );
check( ! $r instanceof WP_Error, 'A tool the catalog does not list must not refuse the profile' );
check( array( 'emcp-tools/create-variable', 'emcp-tools/get-post', 'emcp-tools/write-file' ) === stored(), 'It stays off' );
// Cloud compares the receipt with the settings it asked for, and calls anything else unknown.
check( EMCP_Tools_Config_Deployment::fingerprint( array( 'emcp_tools_disabled_tools' => $wanted ) ) === $r['after_fingerprint'], 'The receipt answers for the settings asked for' );
check( $r === EMCP_Tools_Config_Deployment::execute( request( $now, $wanted, 2 ) ), 'A repeated request gets the same receipt' );
$r = undo( 2 );
check( ! $r instanceof WP_Error && 'rolled_back' === $r['status'] && $now === stored(), 'Undo restores the list' );

// A profile captured before the split names the old Cloud tool: all three stay off.
$r = deploy( $three, array( 'emcp-tools/cloud-config-sync' ), 3 );
check( ! $r instanceof WP_Error && $three === stored(), 'The old Cloud tool stands for the three new ones' );

// Undoing a deployment from before the update brings back a list with the old tool.
deploy( array(), array( 'emcp-tools/get-post' ), 4 );
$journal = json_decode( $rows['emcp_config_operation_11111111-1111-4111-8111-000000000004'], true );
$journal['before']['emcp_tools_disabled_tools'] = serialize( array( 'emcp-tools/cloud-config-sync' ) );
$rows['emcp_config_operation_11111111-1111-4111-8111-000000000004'] = json_encode( $journal );
$r = undo( 4 );
$now = stored(); sort( $now );
check( ! $r instanceof WP_Error && $three === $now, 'An older list is restored under the new names' );
echo "PASS\n";
