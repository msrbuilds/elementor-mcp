<?php
/** Scenarios for McpRegistrationMonitorTest. */
define( 'ABSPATH', __DIR__ . '/' );
$scenario = $argv[1];
$options  = array();
$writes   = 0;
function get_option( $k, $d = false ) { return $GLOBALS['options'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['options'][ $k ] = $v; ++$GLOBALS['writes']; return true; }
function delete_option( $k ) { unset( $GLOBALS['options'][ $k ] ); ++$GLOBALS['writes']; return true; }
function current_user_can( $c ) { return 'emptied-other-user' !== $GLOBALS['scenario']; }
function wp_strip_all_tags( $s ) { return trim( strip_tags( $s ) ); }
function __( $t, $d = '' ) { return $t; }
function _n( $a, $b, $n, $d = '' ) { return 1 === $n ? $a : $b; }
function admin_url( $p = '' ) { return '/wp-admin/' . $p; }
class EMCP_Tools_Admin { const PAGE_SLUG = 'emcp-tools'; }
$root = dirname( __DIR__, 2 ) . '/includes/';
require $root . 'class-mcp-registration-monitor.php';
require $root . 'attention/interface-attention-check.php';
require $root . 'attention/class-attention-checks.php';
if ( 'cli-keeps' === $scenario ) {
	$options['emcp_tools_registration_failures'] = array( 'count' => 1, 'items' => array( 'a' => 'b' ) );
	define( 'WP_CLI', true );
	EMCP_Tools_MCP_Registration_Monitor::flush();
}
$M      = 'EMCP_Tools_MCP_Registration_Monitor';
$server = new class( 'emptied-other-server' === $scenario ? 'other' : 'emcp-tools-server' ) {
	public function __construct( private string $id ) {}
	public function get_server_id() { return $this->id; }
};
if ( in_array( $scenario, array( 'broken', 'recovered' ), true ) ) {
	$M::record( 'bad <b>name</b>', array( 'McpTool::fromAbility::emcp-tools/a' ) );
	$M::record( 'no ability', array( 'RegisterAbilityAsMcpTool::x/gone' ) );
	foreach ( array( '2025-06-18', '2024-11-05' ) as $revision ) {
		$M::record( 'bad schema', array( 'component_type' => 'tool', 'component_name' => 'emcp-tools-b', 'revision' => $revision ) );
	}
	$M::record( 'Something else', array( 'session_id' => 'secret' ) );
	$M::record( 'A prompt', array( 'component_type' => 'prompt', 'component_name' => 'p' ) );
	$M::flush();
	$M::flush();
}
if ( 'recovered' === $scenario ) {
	$M::reset();
	$M::flush();
	$M::flush();
}
if ( 0 === strpos( $scenario, 'emptied' ) || 'refilled' === $scenario ) {
	$M::flush();
	$M::watch_list( array(), $server );
}
if ( 'refilled' === $scenario ) {
	$M::watch_list( array( 'tool' ), $server );
}
$check = new EMCP_Tools_Attention_Tool_Registration();
echo json_encode( array( 'stored' => $M::stored(), 'applies' => $check->applies(), 'writes' => $writes, 'item' => $check->applies() ? $check->item() : null ) );
