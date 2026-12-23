<?php
/**
 * Which REST requests need EMCP's backend and tool surface.
 *
 * Until 3.23.1 any /wp-json/ request loaded the admin REST controllers, about
 * 80 ability classes and EMCP's MCP server, which registered every ability:
 * about 0.3 s and 48 MB on each REST call of any plugin. The Elementor editor
 * sends about 30 when it opens, and on a shared host that hit the process
 * limit (HTTP 508). Now only EMCP's own namespaces, the MCP routes, the
 * Abilities API and batch requests load them, and only the MCP routes create
 * the server. A request whose route cannot be read still loads everything.
 *
 * @package EMCP_Tools
 * @since   3.23.1
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pure route reading for the boot gates.
 */
final class EMCP_Tools_Request_Scope {

	/** Namespaces (first route segment) that load the backend and tool surface. */
	const SURFACE_NAMESPACES = array( 'mcp', 'emcp-tools', 'wp-abilities', 'batch' );

	/** Namespaces whose requests may be for an MCP server. */
	const SERVER_NAMESPACES = array( 'mcp' );

	/** Seconds ahead an event counts as due for cron_in_page(). */
	const CRON_LOOKAHEAD = 30;

	/**
	 * Pure: the REST route of a request, null when it is not a REST URL.
	 *
	 * @param string      $uri         Request URI.
	 * @param string|null $query_route The rest_route query value, if any.
	 * @param string      $prefix      REST URL prefix (rest_get_url_prefix()).
	 */
	public static function route_from( string $uri, ?string $query_route, string $prefix ): ?string {
		if ( null !== $query_route && '' !== $query_route ) {
			return '/' . ltrim( (string) strtok( $query_route, '?' ), '/' );
		}
		$path   = (string) strtok( $uri, '?' );
		$needle = '/' . trim( $prefix, '/' );
		$at     = strpos( $path . '/', $needle . '/' );
		if ( '' === trim( $prefix, '/' ) || false === $at ) {
			return null;
		}
		return '/' . ltrim( (string) substr( $path, $at + strlen( $needle ) ), '/' );
	}

	/**
	 * Pure: the first segment of a route, lower case.
	 *
	 * @param string $route Route.
	 */
	public static function namespace_of( string $route ): string {
		$parts = explode( '/', trim( $route, '/' ), 2 );
		return strtolower( $parts[0] );
	}

	/**
	 * Pure: whether a route needs the backend and tool surface. Null (route
	 * unknown) does.
	 *
	 * @param string|null $route Route.
	 */
	public static function route_needs_surface( ?string $route ): bool {
		return null === $route || in_array( self::namespace_of( $route ), self::SURFACE_NAMESPACES, true );
	}

	/**
	 * Pure: whether a route may be for an MCP server. Null (route unknown) may.
	 *
	 * @param string|null $route Route.
	 */
	public static function route_needs_server( ?string $route ): bool {
		return null === $route || in_array( self::namespace_of( $route ), self::SERVER_NAMESPACES, true );
	}

	/** The current request's REST route, null when it cannot be read. */
	public static function current_route(): ?string {
		if ( isset( $GLOBALS['wp'] ) && is_object( $GLOBALS['wp'] ) && ! empty( $GLOBALS['wp']->query_vars['rest_route'] ) && is_string( $GLOBALS['wp']->query_vars['rest_route'] ) ) {
			return self::route_from( '', $GLOBALS['wp']->query_vars['rest_route'], 'wp-json' );
		}
		$query  = isset( $_GET['rest_route'] ) && is_string( $_GET['rest_route'] ) ? wp_unslash( $_GET['rest_route'] ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput
		$uri    = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$prefix = function_exists( 'rest_get_url_prefix' ) ? rest_get_url_prefix() : 'wp-json';
		$route  = self::route_from( $uri, $query, $prefix );
		if ( null === $route && 'wp-json' !== $prefix ) {
			$route = self::route_from( $uri, null, 'wp-json' );
		}
		return $route;
	}

	/**
	 * Pure: whether EMCP's abilities stay unregistered for this request.
	 *
	 * @param bool        $rest     A REST request.
	 * @param string|null $route    Its route, null when unknown.
	 * @param bool        $opted_in The emcp_tools_rest_needs_abilities filter asked for them.
	 */
	public static function skips_abilities_for( bool $rest, ?string $route, bool $opted_in ): bool {
		return $rest && ! $opted_in && ! self::route_needs_surface( $route );
	}

	/**
	 * Whether EMCP's abilities stay unregistered for this request: a REST call
	 * for another route. Elementor 4.4 creates its own MCP server on every REST
	 * request, which starts the abilities registry and so registered all of
	 * EMCP's tools on each Elementor editor call. A plugin that runs EMCP's
	 * abilities from its own REST route returns true from
	 * `emcp_tools_rest_needs_abilities` (arguments: false, the route).
	 */
	public static function skips_abilities(): bool {
		$rest = defined( 'REST_REQUEST' ) && REST_REQUEST;
		if ( ! $rest ) {
			return false;
		}
		$route = self::current_route();
		$opt   = function_exists( 'apply_filters' ) && (bool) apply_filters( 'emcp_tools_rest_needs_abilities', false, $route );
		return self::skips_abilities_for( true, $route, $opt );
	}

	/**
	 * Pure: whether WordPress will run due cron events inside this page view.
	 * With ALTERNATE_WP_CRON, spawn_cron() includes wp-cron.php in the visitor's
	 * request instead of a loopback, so EMCP's cron callbacks (push worker,
	 * scheduled backups, recovery) must be wired there or their events are
	 * dropped. The redirected request (`doing_wp_cron` in the URL) runs nothing.
	 *
	 * @param bool  $alternate   ALTERNATE_WP_CRON is on.
	 * @param bool  $disabled    DISABLE_WP_CRON is on.
	 * @param array $crons       _get_cron_array().
	 * @param int   $now         Current time.
	 * @param bool  $doing_param The request carries doing_wp_cron.
	 */
	public static function cron_runs_in_page( bool $alternate, bool $disabled, array $crons, int $now, bool $doing_param ): bool {
		if ( ! $alternate || $disabled || $doing_param ) {
			return false;
		}
		foreach ( array_keys( $crons ) as $timestamp ) {
			if ( is_int( $timestamp ) && $timestamp <= $now ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether this page view will run due cron events itself (ALTERNATE_WP_CRON).
	 */
	public static function cron_in_page(): bool {
		// Decided once per request: the boot gates ask several times, and an event
		// coming due between two of them would mix a lazy boot with a fully wired
		// module. Events due within CRON_LOOKAHEAD seconds count, for the same reason.
		static $memo = null;
		if ( null !== $memo ) {
			return $memo;
		}
		if ( ! defined( 'ALTERNATE_WP_CRON' ) || ! ALTERNATE_WP_CRON || ! function_exists( '_get_cron_array' ) ) {
			return $memo = false;
		}
		$crons       = _get_cron_array();
		return $memo = self::cron_runs_in_page(
			true,
			defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			is_array( $crons ) ? $crons : array(),
			time() + self::CRON_LOOKAHEAD,
			isset( $_GET['doing_wp_cron'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		);
	}

	/**
	 * Whether this is a REST request (REST_REQUEST is defined from
	 * rest_api_loaded on) whose route is known and needs no MCP server.
	 */
	public static function skips_mcp_server(): bool {
		if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
			return false;
		}
		return ! self::route_needs_server( self::current_route() );
	}
}
