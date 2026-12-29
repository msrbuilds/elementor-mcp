<?php
/** Isolated lazy-registry fixture for the real plugin orchestrator. */
define( 'ABSPATH', __DIR__ . '/' );
define( 'EMCP_TOOLS_VERSION', 'test' );
$scenario = $argv[1];
$lookups = 0;
$initialized = false;
$names = 'empty' === $scenario ? array() : array( 'emcp-tools/list-pages' );
function get_option( $key, $default = false ) {
	global $scenario;
	if ( 'emcp_tools_server_enabled' === $key && 'disabled' === $scenario ) {
		return '0';
	}
	if ( 'emcp_tools_dispatcher_mode' === $key && 'compact' === $scenario ) {
		return '1';
	}
	if ( 'emcp_tools_mcp_passthrough' === $key && 0 === strpos( $scenario, 'passthrough' ) ) {
		return '1';
	}
	if ( 'emcp_tools_disabled_tools' === $key && 'passthrough-disabled' === $scenario ) {
		return array( 'fluent-cart/list-orders' );
	}
	return $default;
}
function __( $text, $domain = '' ) { return $text; }
function wp_unslash( $v ) { return $v; }
function add_filter( ...$a ) { return true; }
function rest_get_url_prefix() { return 'wp-json'; }
if ( in_array( $scenario, array( 'other-route', 'mcp-route' ), true ) ) {
	define( 'REST_REQUEST', true );
	$_SERVER['REQUEST_URI'] = 'other-route' === $scenario ? '/wp-json/wp/v2/types?_fields=name' : '/wp-json/mcp/emcp-tools-server';
}
require dirname( __DIR__, 2 ) . '/includes/class-request-scope.php';
function wp_get_ability( $name ) {
	global $lookups, $initialized, $plugin, $names;
	++$lookups;
	if ( ! $initialized ) {
		$initialized = true;
		$property = new ReflectionProperty( EMCP_Tools_Plugin::class, 'ability_names' );
		$property->setValue( $plugin, $names );
	}
	return null;
}
function wp_get_abilities() {
	$make = static function ( string $name, array $meta ) {
		return new class( $name, $meta ) {
			public function __construct( private string $name, private array $meta ) {}
			public function get_name() { return $this->name; }
			public function get_meta() { return $this->meta; }
		};
	};
	return array(
		$make( 'emcp-tools/list-pages', array( 'mcp' => array( 'public' => true ) ) ),
		$make( 'fluent-cart/list-orders', array( 'mcp' => array( 'public' => true ) ) ),
		$make( 'fluent-cart/get-order', array( 'mcp' => array( 'public' => true ) ) ),
		$make( 'other/private', array() ),
	);
}
class EMCP_Tools_Site_Context {
	public static function server_instructions() { return 'Fixture'; }
}
class EMCP_Tools_MCP_Log_Recorder {
	public static function observability_class() { return null; }
}
class EMCP_Tools_Dispatcher_Abilities {
	const NAMES = array( 'emcp-tools/list-tools', 'emcp-tools/get-tool-schema', 'emcp-tools/call-tool' );
}
require dirname( __DIR__, 2 ) . '/includes/class-plugin.php';
$plugin = ( new ReflectionClass( EMCP_Tools_Plugin::class ) )->newInstanceWithoutConstructor();
if ( 'preloaded' === $scenario ) {
	$initialized = true;
	( new ReflectionProperty( EMCP_Tools_Plugin::class, 'ability_names' ) )->setValue( $plugin, $names );
}
$adapter = new class {
	public array $servers = array();
	public function create_server( ...$args ) { $this->servers[] = array( 'id' => $args[0], 'tools' => $args[9] ); }
};
$plugin->register_mcp_server( $adapter );
echo json_encode( array( 'lookups' => $lookups, 'initialized' => $initialized, 'servers' => $adapter->servers ) );
