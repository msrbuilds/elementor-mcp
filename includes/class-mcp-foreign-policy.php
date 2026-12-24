<?php
/**
 * Keeps another plugin's rules for its own MCP tools off EMCP's server (#227).
 *
 * GetWPF's shared AI library (Mail Mint, WPFunnels) hooks the MCP Adapter for every
 * server on the site, not only its own. It treats tools it does not know as switched
 * off, so EMCP's list arrived empty, marks the rest as destructive, and counts calls
 * against its own limit. Its callbacks step aside while EMCP's server runs one of these
 * hooks and are back for every other server. Filters by other code are left alone.
 *
 * @package EMCP_Tools
 * @since   3.24.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Takes named callbacks off the MCP Adapter's hooks for EMCP's own server.
 */
final class EMCP_Tools_MCP_Foreign_Policy {

	/** Hook => argument that holds the server (counted from 0). */
	const HOOKS = array(
		'mcp_adapter_tools_list'    => 1,
		'mcp_adapter_pre_tool_call' => 3,
	);

	/** Every class of the library that hooks the adapter lives below this namespace. */
	const LIBRARY = 'GetWPF\\AICore\\Mcp\\';

	/** @var array<string,array<int,array{0:callable,1:int,2:int}>> Hook => callbacks taken off. */
	private static $held = array();

	/** Hook in, once. */
	public static function register(): void {
		foreach ( array_keys( self::HOOKS ) as $hook ) {
			add_filter( $hook, array( __CLASS__, 'hold' ), PHP_INT_MIN, 4 );
			// Before the registration monitor's look at the finished list.
			add_filter( $hook, array( __CLASS__, 'release' ), PHP_INT_MAX - 1 );
		}
	}

	/**
	 * First on the hook: take the library's callbacks off when the server is EMCP's.
	 *
	 * @param mixed $value   Filtered value.
	 * @param mixed ...$args The hook's other arguments.
	 * @return mixed Unchanged.
	 */
	public static function hold( $value, ...$args ) {
		$hook = current_filter();
		self::put_back( $hook ); // Left over when a callback threw.
		$server = $args[ ( self::HOOKS[ $hook ] ?? 1 ) - 1 ] ?? null;
		if ( ! is_object( $server ) || ! is_callable( array( $server, 'get_server_id' ) ) || 'emcp-tools-server' !== $server->get_server_id() ) {
			return $value;
		}
		foreach ( $GLOBALS['wp_filter'][ $hook ]->callbacks ?? array() as $priority => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$function = $callback['function'];
				$class    = is_array( $function ) ? ( is_object( $function[0] ) ? get_class( $function[0] ) : ltrim( (string) $function[0], '\\' ) ) : '';
				if ( 0 === stripos( $class, self::LIBRARY ) ) {
					self::$held[ $hook ][] = array( $function, (int) $priority, (int) $callback['accepted_args'] );
				}
			}
		}
		foreach ( self::$held[ $hook ] ?? array() as list( $function, $priority ) ) {
			remove_filter( $hook, $function, $priority );
		}
		return $value;
	}

	/**
	 * Near the end of the hook: put them back for the other servers.
	 *
	 * @param mixed $value Filtered value.
	 * @return mixed Unchanged.
	 */
	public static function release( $value ) {
		self::put_back( current_filter() );
		return $value;
	}

	/** @param string $hook Hook name. */
	private static function put_back( string $hook ): void {
		$held = self::$held[ $hook ] ?? array();
		unset( self::$held[ $hook ] );
		foreach ( $held as list( $function, $priority, $accepted ) ) {
			add_filter( $hook, $function, $priority, $accepted );
		}
	}
}
