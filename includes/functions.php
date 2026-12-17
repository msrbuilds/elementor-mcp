<?php
/**
 * Global functions other code may call on any request. The classes behind them load
 * when a function runs.
 *
 * @package EMCP_Tools
 * @since   3.23.3 (moved out of their class files)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'emcp_tools_register_ability' ) ) {
	/**
	 * Back-compat global shim: the public ability-registration entry point used
	 * by every ability class. Forwards to EMCP_Tools_Schema_Compat::register_ability().
	 *
	 * @since 1.4.3
	 *
	 * @param string $name The ability name.
	 * @param array  $args The ability arguments.
	 * @return mixed
	 */
	function emcp_tools_register_ability( string $name, array $args ) {
		return EMCP_Tools_Schema_Compat::register_ability( $name, $args );
	}
}

if ( ! function_exists( 'emcp_themer_location' ) ) {
	/**
	 * Template tag for unsupported themes to place a Themer header/footer manually.
	 *
	 * @param string $slot 'header' | 'footer'.
	 */
	function emcp_themer_location( string $slot ): void {
		$slots = EMCP_Tools_Themer_Render_Controller::slots();
		if ( ! empty( $slots[ $slot ] ) ) {
			echo EMCP_Tools_Themer_Content_Renderer::render( (int) $slots[ $slot ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}
}
