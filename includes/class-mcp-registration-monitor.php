<?php
/**
 * Remembers which abilities the MCP Adapter refused to turn into tools.
 *
 * The adapter drops an ability it cannot convert (an invalid tool name, a
 * schema another plugin broke) and, with its default error handler, says
 * nothing: the client then sees a connected server with an empty or short tool
 * list (issue #227). This keeps the refusals so the Dashboard can name them.
 *
 * @package EMCP_Tools
 * @since   3.24.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Collects registration failures during one request and stores them.
 */
final class EMCP_Tools_MCP_Registration_Monitor {

	const OPTION = 'emcp_tools_registration_failures';

	/** Entries kept in the option. */
	const MAX_KEPT = 20;

	/** @var array<int,array{ability:string,message:string}> */
	private static $failures = array();

	/**
	 * Records one failure, if the adapter's log context names a registration.
	 *
	 * @param string $message Adapter message.
	 * @param array  $context Adapter context, first entry like "McpTool::fromAbility::emcp-tools/x".
	 */
	public static function record( string $message, array $context ): void {
		$where = isset( $context[0] ) && is_string( $context[0] ) ? $context[0] : '';
		if ( ! preg_match( '/^(?:McpTool::fromAbility|RegisterAbilityAsMcpTool)::(.+)$/', $where, $m ) ) {
			return;
		}
		self::$failures[] = array(
			'ability' => $m[1],
			'message' => mb_substr( wp_strip_all_tags( $message ), 0, 200 ),
		);
	}

	/**
	 * Failures seen in this request.
	 *
	 * @return array<int,array{ability:string,message:string}>
	 */
	public static function pending(): array {
		return self::$failures;
	}

	/**
	 * Writes this request's result, only when it differs from what is stored.
	 *
	 * @param int $requested Tools the server was asked to register.
	 */
	public static function flush( int $requested ): void {
		$stored = self::stored();
		if ( ! self::$failures ) {
			if ( $stored ) {
				delete_option( self::OPTION );
			}
			return;
		}
		$now = array(
			'requested' => $requested,
			'count'     => count( self::$failures ),
			'items'     => array_slice( self::$failures, 0, self::MAX_KEPT ),
		);
		if ( $now !== $stored ) {
			update_option( self::OPTION, $now, false );
		}
	}

	/**
	 * The stored result of the last server build.
	 *
	 * @return array{requested:int,count:int,items:array}|array{}
	 */
	public static function stored(): array {
		$value = get_option( self::OPTION, array() );
		return is_array( $value ) && ! empty( $value['count'] ) ? $value : array();
	}

	/** Forgets this request's failures (tests). */
	public static function reset(): void {
		self::$failures = array();
	}
}
