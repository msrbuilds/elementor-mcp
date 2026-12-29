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
	 * Keeps the tools the adapter leaves out. Everything else stays silent, like
	 * the adapter's default: its messages can carry session ids.
	 */
	class EMCP_Tools_MCP_Error_Handler implements \WP\MCP\Infrastructure\ErrorHandling\Contracts\McpErrorHandlerInterface {

		/**
		 * @param string $message Message.
		 * @param array  $context Context.
		 * @param string $type    Severity label.
		 */
		public function log( string $message, array $context = array(), string $type = 'error' ): void {
			EMCP_Tools_MCP_Registration_Monitor::record( $message, $context );
		}
	}
}
