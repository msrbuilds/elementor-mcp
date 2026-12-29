<?php
/**
 * Keeps EMCP's public OAuth routes reachable when another plugin restricts the
 * REST API to logged-in users (#210).
 *
 * Hardening plugins block every REST request from a visitor who is not logged
 * in: Patchstack through `rest_pre_dispatch` (priority 10, replacing any result
 * that is not an error), others through `rest_authentication_errors`. An AI
 * client registering or exchanging a code is not logged in by design, so the
 * sign-in failed. These routes are public on purpose and are protected by the
 * consent screen, single-use codes, PKCE and token checks.
 *
 * Only the OAuth namespace's own public routes are exempt for signed-out
 * requests. On the MCP route a block is cleared only for a request carrying a
 * valid EMCP access token for this resource: EMCP checks that token in the
 * route's permission callback, after these plugins have already refused the
 * request. A request without credentials there keeps the block (it answers 401
 * with EMCP's challenge either way). Errors EMCP returns itself are kept.
 * Sites can turn the exemption off with the `emcp_tools_oauth_rest_exemption` filter.
 *
 * @package EMCP_Tools
 */

defined( 'ABSPATH' ) || exit;

/**
 * Keeps EMCP's public OAuth routes reachable when the REST API is restricted.
 */
final class EMCP_Tools_OAuth_Rest_Exemption {

	/** Routes under EMCP_Tools_OAuth_Server::REST_NAMESPACE that a signed-out client must reach. */
	const PUBLIC_ROUTES = array( 'register', 'token', 'revoke', 'authorization-server', 'protected-resource', '.well-known/oauth-authorization-server', '.well-known/openid-configuration' );

	/** @var callable|null Test seam: decides whether a Bearer token is a valid access token. */
	private static $token_check = null;

	public static function init(): void {
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'pre_dispatch' ), PHP_INT_MAX, 3 );
		add_filter( 'rest_authentication_errors', array( __CLASS__, 'authentication_errors' ), PHP_INT_MAX );
	}

	/**
	 * Replace the Bearer token check (tests only). Null restores the real check.
	 *
	 * @param callable|null $check fn( string $token ): bool.
	 */
	public static function use_token_check( ?callable $check ): void {
		self::$token_check = $check;
	}

	/**
	 * Whether a REST route is one of the public OAuth routes.
	 *
	 * @param string $route Route, e.g. /emcp-tools/oauth/v1/register.
	 */
	public static function is_public_route( string $route ): bool {
		$prefix = '/emcp-tools/oauth/v1/';
		if ( 0 !== strpos( $route, $prefix ) ) {
			return false;
		}
		return in_array( rtrim( substr( $route, strlen( $prefix ) ), '/' ), self::PUBLIC_ROUTES, true );
	}

	/**
	 * rest_pre_dispatch: undo a blanket block on a public OAuth route.
	 *
	 * @param mixed  $result  Earlier result.
	 * @param mixed  $server  REST server (unused).
	 * @param object $request Request.
	 * @return mixed
	 */
	public static function pre_dispatch( $result, $server, $request ) {
		if ( ! is_object( $request ) || ! method_exists( $request, 'get_route' ) ) {
			return $result;
		}
		$route = (string) $request->get_route();
		$auth  = method_exists( $request, 'get_header' ) ? (string) $request->get_header( 'authorization' ) : '';
		if ( self::is_mcp_route( $route ) ) {
			return self::blanket( $result ) && self::valid_bearer( $auth ) ? null : $result;
		}
		return self::clears( $result, $route, '' !== $auth || self::has_credentials() ) ? null : $result;
	}

	/**
	 * rest_authentication_errors: undo a blanket block on a public OAuth route.
	 *
	 * @param mixed $result Earlier result.
	 * @return mixed
	 */
	public static function authentication_errors( $result ) {
		$route = self::current_route();
		if ( self::is_mcp_route( $route ) ) {
			$header = isset( $_SERVER['HTTP_AUTHORIZATION'] ) ? (string) $_SERVER['HTTP_AUTHORIZATION'] : ( isset( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ? (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			return self::blanket( $result ) && self::valid_bearer( $header ) ? null : $result;
		}
		return self::clears( $result, $route, self::has_credentials() ) ? null : $result;
	}

	private static function is_mcp_route( string $route ): bool {
		return '/mcp/emcp-tools-server' === rtrim( $route, '/' );
	}

	/**
	 * Whether an Authorization header carries a valid EMCP access token for this resource.
	 *
	 * @param string $header Authorization header.
	 */
	private static function valid_bearer( string $header ): bool {
		$token = class_exists( 'EMCP_Tools_OAuth_Bearer' ) ? EMCP_Tools_OAuth_Bearer::parse_bearer( $header ) : '';
		if ( '' === $token ) {
			return false;
		}
		if ( null !== self::$token_check ) {
			return (bool) call_user_func( self::$token_check, $token );
		}
		if ( ! class_exists( 'EMCP_Tools_OAuth_Store' ) || ! class_exists( 'EMCP_Tools_OAuth_Metadata' ) ) {
			return false;
		}
		$row = EMCP_Tools_OAuth_Store::find_token( $token, 'access' );
		return null !== $row && EMCP_Tools_OAuth_Metadata::resource_matches( (string) ( $row['resource'] ?? EMCP_Tools_OAuth_Metadata::resource() ) );
	}

	/**
	 * Whether an earlier result is another plugin's blanket block that must not apply here.
	 *
	 * @param mixed  $result      Earlier result.
	 * @param string $route       Route of the request.
	 * @param bool   $credentials Whether the request carries credentials.
	 */
	private static function clears( $result, string $route, bool $credentials ): bool {
		if ( $credentials || ! self::is_public_route( $route ) ) {
			return false;
		}
		return self::blanket( $result );
	}

	/**
	 * Whether a result is another plugin's 401/403 block that the exemption may clear.
	 *
	 * @param mixed $result Earlier result.
	 */
	private static function blanket( $result ): bool {
		if ( ! is_wp_error( $result ) || is_user_logged_in() || ! apply_filters( 'emcp_tools_oauth_rest_exemption', true ) ) {
			return false;
		}
		$code = (string) $result->get_error_code();
		if ( 0 === strpos( $code, 'emcp' ) || 0 === strpos( $code, 'invalid_' ) || 0 === strpos( $code, 'rest_cookie_' ) ) {
			return false;
		}
		$data   = method_exists( $result, 'get_error_data' ) ? $result->get_error_data() : null;
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
		return 401 === $status || 403 === $status;
	}

	private static function has_credentials(): bool {
		foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION', 'PHP_AUTH_USER' ) as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				return true;
			}
		}
		return false;
	}

	/** The REST route of the current request, before the server has parsed it. */
	private static function current_route(): string {
		// Compare the route exactly as WordPress will dispatch it: no slash
		// normalising, so `//emcp-tools/...` never counts as a public route.
		$wp = $GLOBALS['wp'] ?? null;
		if ( is_object( $wp ) && ! empty( $wp->query_vars['rest_route'] ) ) {
			return self::slashed( (string) $wp->query_vars['rest_route'] );
		}
		// WP::parse_request() reads POST before GET.
		foreach ( array( $_POST, $_GET ) as $source ) { // phpcs:ignore WordPress.Security.NonceVerification
			if ( isset( $source['rest_route'] ) && is_string( $source['rest_route'] ) && '' !== $source['rest_route'] ) {
				return self::slashed( wp_unslash( $source['rest_route'] ) );
			}
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' === $uri ) {
			return '';
		}
		$query = (string) wp_parse_url( $uri, PHP_URL_QUERY );
		if ( '' !== $query ) {
			parse_str( $query, $vars );
			if ( ! empty( $vars['rest_route'] ) && is_string( $vars['rest_route'] ) ) {
				return self::slashed( $vars['rest_route'] );
			}
		}
		$prefix = '/' . trim( function_exists( 'rest_get_url_prefix' ) ? rest_get_url_prefix() : 'wp-json', '/' );
		$path   = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$at     = strpos( $path, $prefix . '/' );
		return false === $at ? '' : self::slashed( substr( $path, $at + strlen( $prefix ) ) );
	}

	/** A route with exactly the one leading slash WordPress adds, never more removed. */
	private static function slashed( string $route ): string {
		return '/' === substr( $route, 0, 1 ) ? $route : '/' . $route;
	}
}
