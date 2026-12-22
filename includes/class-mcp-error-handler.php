<?php
/**
 * Error handler EMCP gives the MCP Adapter in place of its silent default.
 *
 * Loaded only where the adapter's interface exists.
 *
 * @package EMCP_Tools
 * @since   3.24.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( interface_exists( '\WP\MCP\Infrastructure\ErrorHandling\Contracts\McpErrorHandlerInterface' ) && ! class_exists( 'EMCP_Tools_MCP_Error_Handler', false ) ) {

	/**
	 * Keeps tool registration failures and mirrors the adapter's messages to
	 * the debug log while WP_DEBUG_LOG is on. Stays silent otherwise, like the
	 * adapter's default.
	 */
	class EMCP_Tools_MCP_Error_Handler implements \WP\MCP\Infrastructure\ErrorHandling\Contracts\McpErrorHandlerInterface {

		/**
		 * @param string $message Message.
		 * @param array  $context Context.
		 * @param string $type    Severity label.
		 */
		public function log( string $message, array $context = array(), string $type = 'error' ): void {
			EMCP_Tools_MCP_Registration_Monitor::record( $message, $context );

			if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( sprintf( '[EMCP MCP %s] %s | %s', strtoupper( $type ), $message, wp_json_encode( $context ) ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}
	}
}
