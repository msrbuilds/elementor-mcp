<?php
/**
 * Other plugins' MCP abilities on EMCP's server (issue #224).
 *
 * Plugins such as FluentCart register WordPress abilities and mark them for MCP
 * clients. With the "Include other plugins' MCP tools" setting on, EMCP adds
 * those abilities to its own server, so one connection (and EMCP Cloud)
 * reaches them. Each ability keeps its own permission callback; the admin can
 * switch single ones off on the Tools screen (the usual disabled list).
 *
 * @package EMCP_Tools
 * @since   3.23.1
 */

defined( 'ABSPATH' ) || exit;

/**
 * Which registered abilities pass through to EMCP's MCP server.
 */
final class EMCP_Tools_MCP_Passthrough {

	/** Option: '1' passes other plugins' MCP abilities through. Off by default. */
	const OPTION = 'emcp_tools_mcp_passthrough';

	/**
	 * Namespaces never passed through: EMCP's own, the adapter's meta tools,
	 * and Elementor's (its 40 tools overlap EMCP's Elementor tools and skip
	 * EMCP's History and open-editor guard; Elementor's own server serves them).
	 */
	const EXCLUDED_NAMESPACES = array( 'emcp-tools', 'mcp-adapter', 'elementor' );

	/** Core context abilities EMCP's server always lists (never listed as pass-through). */
	const CORE_CONTEXT = array( 'core/get-site-info', 'core/get-user-info', 'core/get-environment-info' );

	/**
	 * Names passed through: the Abilities API grammar, narrowed to what EMCP
	 * Cloud's settings snapshot and config deploy accept in the disabled list
	 * (each segment starts with a letter, 120 characters at most). One name
	 * outside it there makes Cloud refuse the whole list.
	 */
	const NAME_PATTERN = '/^[a-z][a-z0-9-]*\/[a-z][a-z0-9-]*$/D';

	/** Longest name passed through (the Cloud settings limit). */
	const NAME_MAX = 120;

	/**
	 * Pure: whether a name may be passed through (see NAME_PATTERN).
	 *
	 * @param string $name Ability name.
	 */
	public static function valid_name( string $name ): bool {
		return strlen( $name ) <= self::NAME_MAX && 1 === preg_match( self::NAME_PATTERN, $name );
	}

	/** Whether the setting is on. */
	public static function enabled(): bool {
		return function_exists( 'get_option' ) && '1' === (string) get_option( self::OPTION, '0' );
	}

	/**
	 * Pure: whether ability metadata marks it for MCP clients. Mirrors the MCP
	 * Adapter's McpAbilityExposure::is_meta_public() (0.6+): an explicit
	 * meta.mcp.public wins, else meta.public must be true, malformed meta.mcp
	 * is not public.
	 *
	 * @param array $meta Ability metadata.
	 */
	public static function is_public( array $meta ): bool {
		$mcp = $meta['mcp'] ?? array();
		if ( ! is_array( $mcp ) ) {
			return false;
		}
		if ( isset( $mcp['public'] ) ) {
			return (bool) $mcp['public'];
		}
		return true === ( $meta['public'] ?? false );
	}

	/**
	 * Pure: whether the adapter treats the ability as a tool. It reads
	 * meta.mcp.type, 'tool' when absent; resources and prompts are not tools.
	 *
	 * @param array $meta Ability metadata.
	 */
	public static function is_tool( array $meta ): bool {
		$type = is_array( $meta['mcp'] ?? null ) ? ( $meta['mcp']['type'] ?? 'tool' ) : 'tool';
		return 'tool' === $type;
	}

	/**
	 * Pure: the abilities to add, in registry order. Skips EMCP's and the
	 * adapter's namespaces, names outside the grammar, names already on the
	 * server, and any whose MCP tool name ("/" becomes "-") is already taken.
	 *
	 * @param array<string,array> $abilities Ability name => metadata.
	 * @param string[]            $taken     Ability names already on the server.
	 * @return string[]
	 */
	public static function select( array $abilities, array $taken ): array {
		$tool_names = array();
		foreach ( $taken as $name ) {
			$tool_names[ str_replace( '/', '-', (string) $name ) ] = true;
		}
		$out = array();
		foreach ( $abilities as $name => $meta ) {
			$name = (string) $name;
			if ( ! self::valid_name( $name ) ) {
				continue;
			}
			if ( in_array( strstr( $name, '/', true ), self::EXCLUDED_NAMESPACES, true ) ) {
				continue;
			}
			$tool = str_replace( '/', '-', $name );
			$meta = is_array( $meta ) ? $meta : array();
			if ( isset( $tool_names[ $tool ] ) || ! self::is_public( $meta ) || ! self::is_tool( $meta ) ) {
				continue;
			}
			$tool_names[ $tool ] = true;
			$out[]               = $name;
		}
		return $out;
	}

	/**
	 * Pure: the entries of a disabled list that name another plugin's ability.
	 * The settings sanitizer keeps them: they are never EMCP catalog slugs, and
	 * dropping them would switch a turned-off pass-through tool back on.
	 *
	 * @param array $list Stored or submitted disabled list.
	 * @return string[]
	 */
	public static function foreign_names( array $list ): array {
		$out = array();
		foreach ( $list as $name ) {
			if ( is_string( $name ) && self::valid_name( $name ) && 'emcp-tools' !== strstr( $name, '/', true ) ) {
				$out[] = $name;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Pure: the names to add given the setting and the disabled list.
	 *
	 * @param bool     $enabled    Setting on.
	 * @param string[] $candidates Selected abilities.
	 * @param string[] $disabled   Switched-off ability names.
	 * @return string[]
	 */
	public static function names_for( bool $enabled, array $candidates, array $disabled ): array {
		return $enabled ? array_values( array_diff( $candidates, $disabled ) ) : array();
	}

	/**
	 * Registered abilities that qualify, with what the Tools screen shows.
	 * Reading the registry starts it, so call this only where abilities are
	 * wanted (the MCP server, the Tools screen).
	 *
	 * @param string[] $taken Ability names already on the server.
	 * @return array<string,array{label:string,description:string,readonly:bool,destructive:bool}>
	 */
	public static function candidates( array $taken = array() ): array {
		if ( ! function_exists( 'wp_get_abilities' ) ) {
			return array();
		}
		$meta    = array();
		$objects = array();
		foreach ( (array) wp_get_abilities() as $ability ) {
			if ( ! is_object( $ability ) || ! method_exists( $ability, 'get_name' ) || ! method_exists( $ability, 'get_meta' ) ) {
				continue;
			}
			$name             = (string) $ability->get_name();
			$meta[ $name ]    = (array) $ability->get_meta();
			$objects[ $name ] = $ability;
		}
		$out = array();
		foreach ( self::select( $meta, $taken ) as $name ) {
			$ability      = $objects[ $name ];
			$annotations  = is_array( $meta[ $name ]['annotations'] ?? null ) ? $meta[ $name ]['annotations'] : array();
			$out[ $name ] = array(
				'label'       => method_exists( $ability, 'get_label' ) ? (string) $ability->get_label() : $name,
				'description' => method_exists( $ability, 'get_description' ) ? (string) $ability->get_description() : '',
				'readonly'    => ! empty( $annotations['readonly'] ),
				'destructive' => ! empty( $annotations['destructive'] ),
			);
		}
		return $out;
	}

	/**
	 * Names to add to the server: none while the setting is off.
	 *
	 * @param string[] $taken Ability names already on the server.
	 * @return string[]
	 */
	public static function names( array $taken ): array {
		if ( ! self::enabled() ) {
			return array();
		}
		$disabled = get_option( 'emcp_tools_disabled_tools', array() );
		return self::names_for( true, array_keys( self::candidates( $taken ) ), is_array( $disabled ) ? $disabled : array() );
	}
}
