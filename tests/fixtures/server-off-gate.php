<?php
/**
 * Isolated fixture: the core Abilities REST gate and the early tool defaults
 * (security report GHSA-x539). Prints JSON.
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'EMCP_TOOLS_VERSION', '9.9.9' );
$scenario = $argv[1];
$options  = array(
	'emcp_tools_server_enabled'   => 'off' === $scenario ? '0' : '1',
	'emcp_tools_defaults_checked' => 'checked' === $scenario ? '9.9.9' : '9.9.8',
);
function get_option( $key, $default = false ) {
	global $options;
	return array_key_exists( $key, $options ) ? $options[ $key ] : $default;
}
function update_option( $key, $value, $autoload = null ) {
	global $options;
	$options[ $key ] = $value;
	return true;
}
function __( $text, $domain = '' ) { return $text; }
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
class WP_Error {
	public function __construct( public string $code = '', public string $message = '', public $data = null ) {}
	public function get_error_code() { return $this->code; }
}
/** Stands in for the admin class: records that the defaults ran. */
class EMCP_Tools_Admin {
	public static int $applied = 0;
	public function maybe_apply_default_disabled_tools(): void { ++self::$applied; }
}
require dirname( __DIR__, 2 ) . '/includes/class-plugin.php';

$request = static function ( string $route, string $name ) {
	return new class( $route, $name ) {
		public function __construct( private string $route, private string $name ) {}
		public function get_route() { return $this->route; }
		public function get_param( $key ) { return 'name' === $key ? $this->name : null; }
	};
};
$verdict = static function ( $request ) {
	$res = EMCP_Tools_Plugin::refuse_core_route_when_off( null, null, $request );
	return $res instanceof WP_Error ? $res->get_error_code() : 'allowed';
};

EMCP_Tools_Plugin::ensure_tool_defaults();
EMCP_Tools_Plugin::ensure_tool_defaults(); // Once per request.

echo json_encode(
	array(
		'run'        => $verdict( $request( '/wp-abilities/v1/abilities/emcp-tools/write-file/run', 'emcp-tools/write-file' ) ),
		'upper'      => $verdict( $request( '/WP-ABILITIES/v1/abilities/EMCP-TOOLS/write-file/run', 'EMCP-TOOLS/write-file' ) ),
		'encoded'    => $verdict( $request( '/wp-abilities/v1/abilities/emcp-tools%2Fwrite-file/run', '' ) ),
		'core'       => $verdict( $request( '/wp-abilities/v1/abilities/core/get-site-info/run', 'core/get-site-info' ) ),
		'other'      => $verdict( $request( '/wp/v2/posts', '' ) ),
		'defaults'   => EMCP_Tools_Admin::$applied,
		'checked'    => get_option( 'emcp_tools_defaults_checked' ),
	)
);
