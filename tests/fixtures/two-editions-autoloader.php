<?php
/**
 * Boots the Jetpack Autoloader of the Pro copy while a Free copy is active too.
 * Run by FreeProCoexistenceTest in its own process, because a clash is a fatal error.
 *
 * Arguments: the plugins folder, then the active plugins in load order.
 */

define( 'ABSPATH', dirname( $argv[1] ) . '/' );
define( 'WP_PLUGIN_DIR', $argv[1] );
define( 'WPMU_PLUGIN_DIR', dirname( $argv[1] ) . '/mu-plugins' );

$active = array_slice( $argv, 2 );

// phpcs:disable
function get_option( $name, $default = false ) { global $active; return 'active_plugins' === $name ? $active : $default; }
function get_site_option( $name, $default = false ) { return $default; }
function get_transient( $name ) { return false; }
function set_transient( $name, $value, $ttl = 0 ) { return true; }
function delete_transient( $name ) { return true; }
function is_multisite() { return false; }
function add_action( ...$args ) { return true; }
function add_filter( ...$args ) { return true; }
function remove_action( ...$args ) { return true; }
function did_action( $hook ) { return 0; }
function wp_normalize_path( $path ) { return str_replace( '\\', '/', $path ); }
function trailingslashit( $path ) { return rtrim( $path, '/\\' ) . '/'; }
function untrailingslashit( $path ) { return rtrim( $path, '/\\' ); }
function wp_unslash( $value ) { return $value; }
// phpcs:enable

// The Free copy yields before it loads anything, so only the Pro copy asks for its autoloader.
require WP_PLUGIN_DIR . '/emcp-pro/vendor/autoload_packages.php';

echo class_exists( 'WP\MCP\Core\McpAdapter' ) ? 'booted' : 'adapter missing';
