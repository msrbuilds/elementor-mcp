<?php
/**
 * Boots the plugin once with stubbed WordPress functions and prints, as JSON, the
 * hooks it registered and the plugin files it loaded.
 *
 * Arguments: the request (page, rest, admin), then "eager" to switch the
 * on-demand class loading off, then "undo" to also fire an undo hook, "classes" to
 * list the plugin's classes (a file as fifth argument: which of those names exist), or
 * "free" to boot without a licence. init does not run here. EMCP_BOOT_DIR in the
 * environment names another copy of the plugin to boot.
 *
 * @package EMCP_Tools
 */

// phpcs:disable

list( , $request, $mode, $run, $names ) = array_pad( $argv, 5, '' );

define( 'ABSPATH', sys_get_temp_dir() . '/emcp-visitor-boot/' );
define( 'WP_CONTENT_DIR', ABSPATH . 'wp-content' );
define( 'WP_PLUGIN_DIR', WP_CONTENT_DIR . '/plugins' );
define( 'EMCP_TOOLS_DIR', rtrim( str_replace( '\\', '/', getenv( 'EMCP_BOOT_DIR' ) ?: dirname( __DIR__, 2 ) ), '/' ) . '/' );
define( 'EMCP_TOOLS_URL', 'https://example.test/wp-content/plugins/emcp-tools/' );
define( 'EMCP_TOOLS_BASENAME', 'emcp-tools/emcp-tools.php' );
define( 'EMCP_TOOLS_VERSION', '0.0.0' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'MB_IN_BYTES', 1048576 );
define( 'KB_IN_BYTES', 1024 );
if ( 'eager' === $mode ) {
	define( 'EMCP_TOOLS_EAGER_BOOT', true );
}
if ( 'rest' === $request ) {
	$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/types/page';
}

$GLOBALS['hooks'] = array();
$GLOBALS['fired'] = array();

function emcp_boot_name( $cb ): string {
	if ( is_string( $cb ) ) {
		return $cb;
	}
	if ( is_array( $cb ) ) {
		return is_object( $cb[0] ) ? get_class( $cb[0] ) . '->' . $cb[1] : $cb[0] . '::' . $cb[1];
	}
	if ( ! $cb instanceof Closure ) {
		return get_class( $cb );
	}
	$r = new ReflectionFunction( $cb );
	return 'closure ' . substr( str_replace( '\\', '/', (string) $r->getFileName() ), strlen( EMCP_TOOLS_DIR ) ) . ':' . $r->getStartLine();
}
function add_filter( $tag, $cb, $priority = 10, $args = 1 ) {
	$GLOBALS['hooks'][ $tag ][ $priority ][ emcp_boot_name( $cb ) ] = array( $cb, $args );
	return true;
}
function add_action( $tag, $cb, $priority = 10, $args = 1 ) { return add_filter( $tag, $cb, $priority, $args ); }
function remove_filter( $tag, $cb, $priority = 10 ) {
	$had = isset( $GLOBALS['hooks'][ $tag ][ $priority ][ emcp_boot_name( $cb ) ] );
	unset( $GLOBALS['hooks'][ $tag ][ $priority ][ emcp_boot_name( $cb ) ] );
	$GLOBALS['hooks'][ $tag ] = array_filter( $GLOBALS['hooks'][ $tag ] ?? array() );
	if ( ! $GLOBALS['hooks'][ $tag ] ) {
		// WordPress drops the hook object here, and a run in progress ends with it.
		$GLOBALS['dropped'][ $tag ] = 1 + ( $GLOBALS['dropped'][ $tag ] ?? 0 );
	}
	$GLOBALS['hooks']         = array_filter( $GLOBALS['hooks'] );
	return $had;
}
function remove_action( $tag, $cb, $priority = 10 ) { return remove_filter( $tag, $cb, $priority ); }
function has_filter( $tag, $cb = false ) {
	foreach ( $GLOBALS['hooks'][ $tag ] ?? array() as $priority => $list ) {
		if ( false === $cb ) {
			return true;
		}
		if ( isset( $list[ emcp_boot_name( $cb ) ] ) ) {
			return $priority;
		}
	}
	return false;
}
function has_action( $tag, $cb = false ) { return has_filter( $tag, $cb ); }
/** Runs callbacks by priority, including those a callback adds at a later priority, as WP_Hook does. */
function apply_filters( $tag, $value = null, ...$more ) {
	$GLOBALS['fired'][ $tag ] = 1 + ( $GLOBALS['fired'][ $tag ] ?? 0 );
	$done    = array();
	$dropped = $GLOBALS['dropped'][ $tag ] ?? 0;
	while ( true ) {
		if ( $dropped !== ( $GLOBALS['dropped'][ $tag ] ?? 0 ) ) {
			return $value;
		}
		$left = array_diff( array_keys( $GLOBALS['hooks'][ $tag ] ?? array() ), $done );
		if ( ! $left ) {
			return $value;
		}
		$priority = min( $left );
		$done[]   = $priority;
		foreach ( $GLOBALS['hooks'][ $tag ][ $priority ] as $entry ) {
			$value = call_user_func_array( $entry[0], array_slice( array_merge( array( $value ), $more ), 0, $entry[1] ) );
		}
	}
}
function do_action( $tag, ...$args ) { apply_filters( $tag, ...( $args ?: array( '' ) ) ); }
function wp_prime_option_caches() {}
function wp_register_ability() { return null; }
function add_shortcode() { return null; }
function did_action( $tag ) { return $GLOBALS['fired'][ $tag ] ?? 0; }
function doing_action( $tag = null ) { return false; }
function current_filter() { return ''; }

function is_admin() { return 'admin' === $GLOBALS['request']; }
function wp_doing_cron() { return false; }
function wp_doing_ajax() { return false; }
function is_multisite() { return false; }
function get_option( $name, $default = false ) { return $GLOBALS['options'][ $name ] ?? $default; }
function update_option( $name, $value ) { $GLOBALS['options'][ $name ] = $value; return true; }
function add_option( $name, $value = '' ) { return update_option( $name, $value ); }
function delete_option( $name ) { unset( $GLOBALS['options'][ $name ] ); return true; }
function get_site_option( $name, $default = false ) { return $default; }
function get_transient( $name ) { return false; }
function set_transient() { return true; }
function get_template() { return 'twentytwentyfive'; }
function get_stylesheet() { return 'twentytwentyfive'; }
function wp_next_scheduled() { return 1; }
function wp_schedule_event() { return true; }
function sanitize_key( $v ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $v ) ); }
function sanitize_text_field( $v ) { return trim( (string) $v ); }
function esc_url_raw( $v ) { return $v; }
function wp_unslash( $v ) { return $v; }
function trailingslashit( $v ) { return rtrim( $v, '/' ) . '/'; }
function untrailingslashit( $v ) { return rtrim( $v, '/' ); }
function plugin_basename( $v ) { return basename( dirname( $v ) ) . '/' . basename( $v ); }
function rest_get_url_prefix() { return 'wp-json'; }
function wp_parse_args( $a, $b = array() ) { return array_merge( $b, (array) $a ); }
function absint( $v ) { return abs( (int) $v ); }
function current_user_can() { return false; }
function get_current_user_id() { return 0; }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function site_url( $p = '' ) { return 'https://example.test' . $p; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function __( $t ) { return $t; }
function esc_html__( $t ) { return $t; }
function wp_normalize_path( $p ) { return str_replace( '\\', '/', $p ); }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
class WP_Error {
	public $code;
	public function __construct( $code = '' ) { $this->code = $code; }
	public function get_error_code() { return $this->code; }
}
if ( 'free' !== $run ) {
	/** A licence, so Pro classes wire what a paying site gets. */
	function emcp_tools_fs() {
		return new class() {
			public function can_use_premium_code() { return true; }
			public function is_premium() { return true; }
		};
	}
}

require EMCP_TOOLS_DIR . 'includes/class-migration.php';
require EMCP_TOOLS_DIR . 'includes/class-bootstrap.php';
$GLOBALS['options'] = array( 'active_plugins' => array() );

// Stand-ins for the MCP Adapter: it boots as before and is not measured here.
eval( 'namespace WP\\MCP\\Core; class McpAdapter {}' );
eval( 'namespace WP\\MCP; class Plugin { public static function instance() {} }' );

EMCP_Tools_Bootstrap::boot();

$report = static function (): array {
	$hooks = array();
	foreach ( $GLOBALS['hooks'] as $tag => $by ) {
		ksort( $by );
		foreach ( $by as $priority => $list ) {
			foreach ( $list as $name => $entry ) {
				$hooks[ $tag ][] = $priority . ' ' . $name . ' ' . $entry[1];
			}
		}
	}
	ksort( $hooks );
	$files = array();
	foreach ( get_included_files() as $f ) {
		$f = str_replace( '\\', '/', $f );
		if ( 0 === strpos( $f, EMCP_TOOLS_DIR ) && ! preg_match( '#^(tests|vendor)/#', substr( $f, strlen( EMCP_TOOLS_DIR ) ) ) ) {
			$files[ substr( $f, strlen( EMCP_TOOLS_DIR ) ) ] = filesize( $f );
		}
	}
	return array( 'hooks' => $hooks, 'files' => $files );
};
$out = $report();
if ( 'undo' === $run ) {
	// The first hook of an undo must already reach its handlers.
	$out['value'] = apply_filters( 'emcp_tools_change_rollback_leases', array(), array( 'rollback' => array( 'type' => 'code-snippets-snippet', 'snippet_id' => 7 ) ) );
	$out['after'] = $report();
}
$out['not_callable'] = array();
foreach ( $GLOBALS['hooks'] as $tag => $by ) {
	foreach ( $by as $list ) {
		foreach ( $list as $name => $entry ) {
			if ( ! is_callable( $entry[0] ) ) {
				$out['not_callable'][] = "$tag $name";
			}
		}
	}
}
if ( 'classes' === $run ) {
	$mine = static function ( string $name ): bool { return 0 === strpos( $name, 'EMCP_Tools_' ); };
	if ( '' !== $names ) {
		// Asked of the maps, not with class_exists(): loading one class may declare the next.
		$map            = ( new ReflectionProperty( 'EMCP_Tools_Autoloader', 'map' ) )->getValue();
		$loaded         = array_merge( get_declared_classes(), get_declared_interfaces(), get_declared_traits() );
		$out['missing'] = array_values( array_filter( (array) json_decode( (string) file_get_contents( $names ), true ), static function ( $name ) use ( $map, $loaded ) {
			return ! isset( $map[ strtolower( $name ) ] ) && ! in_array( $name, $loaded, true );
		} ) );
	} else {
		$out['classes'] = array_values( array_filter( array_merge( get_declared_classes(), get_declared_interfaces(), get_declared_traits() ), $mine ) );
	}
}
echo json_encode( $out );
