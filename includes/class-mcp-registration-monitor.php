<?php
/**
 * Remembers why a connected client gets fewer tools than EMCP offers (#227).
 *
 * The adapter leaves out a tool it cannot use (an invalid name, a definition
 * another plugin broke) and, with its default error handler, says nothing. A
 * plugin can also empty the finished list through `mcp_adapter_tools_list`.
 * The client then sees a connected server with no tools.
 *
 * @package EMCP_Tools
 * @since   3.24.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Remembers why a client receives fewer tools than EMCP offers.
 */
final class EMCP_Tools_MCP_Registration_Monitor {

	const OPTION = 'emcp_tools_registration_failures';

	/** Tool names kept in the option. */
	const MAX_KEPT = 20;

	/** @var array<string,string> Tool or ability name => first reason. */
	private static $failures = array();

	/**
	 * Record a failure when the adapter's log context names a tool.
	 *
	 * @param string $message Adapter message.
	 * @param array  $context Either [ "McpTool::fromAbility::{ability}" ], or component_type,
	 *                        component_name and revision for a definition that does not fit one
	 *                        protocol version (clients on that version do not get the tool).
	 */
	public static function record( string $message, array $context ): void {
		if ( 'tool' === ( $context['component_type'] ?? '' ) && is_string( $context['component_name'] ?? null ) ) {
			$name = $context['component_name'];
		} elseif ( is_string( $context[0] ?? null ) && preg_match( '/^(?:McpTool::fromAbility|RegisterAbilityAsMcpTool)::(.+)$/', $context[0], $m ) ) {
			$name = $m[1];
		} else {
			return;
		}
		self::$failures += array( $name => mb_substr( wp_strip_all_tags( $message ), 0, 200 ) );
	}

	/** @return array<string,string> Failures seen in this request. */
	public static function pending(): array {
		return self::$failures;
	}

	/** Store this request's failures, only when they differ from what is stored. */
	public static function flush(): void {
		self::save(
			array(
				'count' => count( self::$failures ),
				'items' => array_slice( self::$failures, 0, self::MAX_KEPT, true ),
			)
		);
	}

	/**
	 * Last on `mcp_adapter_tools_list`: note a list another plugin emptied. Only for an
	 * administrator, because hiding tools from other users can be intended.
	 *
	 * @param mixed  $tools  The list the client gets.
	 * @param object $server MCP server.
	 * @return mixed Unchanged.
	 */
	public static function watch_list( $tools, $server = null ) {
		if ( is_object( $server ) && is_callable( array( $server, 'get_server_id' ) ) && 'emcp-tools-server' === $server->get_server_id() && is_array( $tools ) && current_user_can( 'manage_options' ) ) {
			self::save( array( 'emptied' => ! $tools && 0 === (int) ( self::stored()['count'] ?? 0 ) ) );
		}
		return $tools;
	}

	/** @return array{count?:int,items?:array<string,string>,emptied?:bool} Empty when all is well. */
	public static function stored(): array {
		$value = get_option( self::OPTION, array() );
		return is_array( $value ) ? $value : array();
	}

	private static function save( array $part ): void {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return; // Every WP-CLI command builds the server, and other plugins can behave differently there.
		}
		$old = self::stored();
		$new = array_filter( array_merge( $old, $part ) );
		if ( $new === $old ) {
			return;
		}
		if ( ! $new ) {
			delete_option( self::OPTION );
			return;
		}
		update_option( self::OPTION, $new, false );
		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			foreach ( $new['items'] ?? array() as $name => $why ) {
				error_log( "[EMCP] Tool left out: {$name}: {$why}" ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}
	}

	/** Forget this request's failures. */
	public static function reset(): void {
		self::$failures = array();
	}
}
