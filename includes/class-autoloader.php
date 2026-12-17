<?php
/**
 * Loads the runtime classes when something uses them, on requests that use few of
 * them.
 *
 * @package EMCP_Tools
 * @since   3.23.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * On a visitor's page view, or another plugin's REST call, the runtime files are not
 * required one by one: a class map (includes/class-map.php, and class-map-pro.php in
 * Pro) names exactly the classes those files declare, and a class loads on first
 * use. class_exists() therefore answers as it does after a full load. Without
 * OPcache, or with a full one, PHP compiles every file again on every request, and
 * compiling all of them took longer than everything EMCP does on a page view.
 *
 * Admin, MCP, WP-CLI and cron requests keep loading every file up front.
 */
final class EMCP_Tools_Autoloader {

	/** @var array<string,string> Lower-case class name => absolute file path. */
	private static $map = array();

	/** @var bool|null Whether this request loads classes on demand. */
	private static $on_demand = null;

	/**
	 * Whether this request loads classes on demand. Decided once, so everything
	 * booted in a request agrees. `define( 'EMCP_TOOLS_EAGER_BOOT', true )` in
	 * wp-config.php turns it off.
	 */
	public static function on_demand(): bool {
		if ( null === self::$on_demand ) {
			self::$on_demand = ! ( defined( 'EMCP_TOOLS_EAGER_BOOT' ) && EMCP_TOOLS_EAGER_BOOT )
				&& ! EMCP_Tools_Bootstrap::needs_mcp_surface();
		}
		return self::$on_demand;
	}

	/**
	 * Adds a class map.
	 *
	 * @param string $file The map file: lower-case class name => file, relative to $root.
	 * @param string $root Folder the files are in, with a trailing slash.
	 * @return bool False when the map cannot be read; the caller then requires the files.
	 */
	public static function add_map( string $file, string $root ): bool {
		$map = is_readable( $file ) ? include $file : null;
		if ( ! is_array( $map ) ) {
			return false;
		}
		if ( ! self::$map ) {
			spl_autoload_register( array( __CLASS__, 'load' ) );
		}
		foreach ( $map as $class => $rel ) {
			self::$map[ $class ] = $root . $rel;
		}
		return true;
	}

	/** Whether classes load on demand in this request: it was decided so and a map is in use. */
	public static function active(): bool {
		return array() !== self::$map;
	}

	/**
	 * Whether a class is available, without loading it.
	 *
	 * @param string $class Class name.
	 */
	public static function has( string $class ): bool {
		return isset( self::$map[ strtolower( $class ) ] ) || class_exists( $class );
	}

	/**
	 * Autoload callback.
	 *
	 * @param string $class Class, interface or trait name.
	 */
	public static function load( $class ): void {
		$path = self::$map[ strtolower( (string) $class ) ] ?? '';
		if ( '' !== $path && is_readable( $path ) ) {
			require_once $path;
		}
	}
}
