<?php
/**
 * Runs the Free/Pro guard at the top of emcp-tools.php and prints what it did as JSON.
 * Arguments: the plugin file, then JSON { site: [active plugins], network: [network-active plugins], multisite, old }.
 */

define( 'ABSPATH', __DIR__ . '/' );
$state = json_decode( (string) file_get_contents( $argv[2] ), true );
$log   = array( 'deactivated' => array(), 'notices' => '' );
$hooks = array();

// phpcs:disable
function add_action( $hook, $callback, ...$rest ) { global $hooks; $hooks[ $hook ][] = $callback; return true; }
function get_option( $name, $default = false ) { global $state; return 'active_plugins' === $name ? $state['site'] : $default; }
function get_site_option( $name, $default = false ) { global $state; return 'active_sitewide_plugins' === $name ? array_fill_keys( $state['network'], 1 ) : $default; }
function is_multisite() { global $state; return $state['multisite']; }
function current_user_can( $cap ) { return true; }
function is_plugin_active_for_network( $file ) { global $state; return $state['multisite'] && in_array( $file, $state['network'], true ); }
function is_plugin_active( $file ) { global $state; return in_array( $file, $state['site'], true ) || is_plugin_active_for_network( $file ); }
function deactivate_plugins( $file ) { global $log; $log['deactivated'][] = $file; }
function set_transient( ...$args ) { return true; }
function get_transient( $name ) { return false; }
function wp_kses( $text, $allowed ) { return $text; }
function __( $text, $domain = '' ) { return $text; }
// phpcs:enable

if ( $state['old'] ) {
	// A Free copy up to 3.23.3 loads first and defines its own version of the old helper.
	function emcp_tools_retire_sibling( $basename ) {
		add_action( 'admin_init', static function () use ( $basename ) {
			deactivate_plugins( $basename );
		} );
	}
}
if ( is_file( dirname( $argv[1] ) . '/.emcp-pro' ) ) {
	define( 'EMCP_TOOLS_VERSION', 'another copy booted first' ); // The guard returns before it loads anything.
}
require $argv[1];

foreach ( $hooks['admin_init'] ?? array() as $callback ) {
	$callback();
}
ob_start();
foreach ( $hooks['admin_notices'] ?? array() as $callback ) {
	$callback();
}
$log['notices'] = ob_get_clean();
echo json_encode( $log );
