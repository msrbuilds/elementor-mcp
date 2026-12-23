<?php
/**
 * Version gate for plugin integrations (#211).
 *
 * An adapter accepts the release it was tested against and every later release
 * in the same major series. A new major version changes too much to trust
 * untested, so it still needs qualification. Adapters keep their own
 * structural checks (classes and functions they call) next to this gate.
 *
 * @package EMCP_Tools
 */

defined( 'ABSPATH' ) || exit;

/**
 * Accepts an integration's tested version and later releases of the same major.
 */
final class EMCP_Tools_Version_Gate {

	/**
	 * Whether a plugin version is the tested one or a later release with the same major number.
	 *
	 * @param string $version Installed version.
	 * @param string $tested  Oldest qualified version.
	 */
	public static function accepts( string $version, string $tested ): bool {
		if ( '' === trim( $version ) || ! version_compare( self::trim_zeros( $version ), self::trim_zeros( $tested ), '>=' ) ) {
			return false;
		}
		return self::major( $version ) === self::major( $tested );
	}

	/**
	 * The refusal text for a version outside the accepted range.
	 *
	 * @param string $plugin Plugin name.
	 * @param string $tested Oldest qualified version.
	 */
	public static function message( string $plugin, string $tested ): string {
		/* translators: 1: plugin name, 2: version, 3: major version number. */
		$text = function_exists( '__' ) ? __( '%1$s %2$s or a later %3$s.x release is required.', 'emcp-tools' ) : '%1$s %2$s or a later %3$s.x release is required.';
		return sprintf( $text, $plugin, $tested, (string) self::major( $tested ) );
	}

	/** 2.4.0 and 2.4 are the same release; version_compare() calls the shorter one lower. */
	private static function trim_zeros( string $version ): string {
		return (string) preg_replace( '/^(\d+(?:\.\d+)*?)(?:\.0+)+$/', '$1', trim( $version ) );
	}

	private static function major( string $version ): int {
		return preg_match( '/^\s*(\d+)/', $version, $m ) ? (int) $m[1] : -1;
	}
}
