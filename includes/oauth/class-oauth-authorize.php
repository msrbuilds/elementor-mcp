<?php
/**
 * The `/authorize` endpoint — validates the authorization request, gates it
 * behind a WordPress login + administrator consent, and (on approval) issues a
 * single-use, PKCE-bound authorization code before redirecting back to the
 * client.
 *
 * Client/redirect-URI validation happens before anything is echoed or
 * redirected, so a bad client can never be used as an open redirect. All other
 * errors are returned to the (validated) redirect URI per RFC 6749 §4.1.2.1.
 *
 * @package EMCP_Tools
 * @since   3.4.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Authorization endpoint + consent screen.
 *
 * @since 3.4.1
 */
class EMCP_Tools_OAuth_Authorize {

	const NONCE_ACTION = 'emcp_oauth_consent';

	/**
	 * The browser-facing authorize path. This is served as a normal front-end
	 * request (NOT a REST route) so WordPress cookie auth applies — a REST
	 * endpoint would require a nonce the client's browser navigation can't
	 * provide, and cookie sessions would never be recognized.
	 */
	const PATH = '/emcp-oauth/authorize';

	/**
	 * Wire the root-level request interception for the authorize endpoint.
	 */
	public static function init(): void {
		add_action( 'parse_request', array( __CLASS__, 'maybe_serve' ), 0 );
	}

	/**
	 * The absolute authorize endpoint URL (advertised in the AS metadata).
	 *
	 * @return string
	 */
	public static function endpoint_url(): string {
		// Reachable public base (rest_url-derived / admin-overridable), NOT
		// home_url() — see EMCP_Tools_Site_Context::public_base_url(). Keeps the
		// advertised authorize URL on the host clients can actually reach.
		if ( class_exists( 'EMCP_Tools_Site_Context' ) ) {
			return EMCP_Tools_Site_Context::public_base_url() . self::PATH;
		}
		return home_url( self::PATH );
	}

	/**
	 * Serve the authorize endpoint when the request path matches; no-op
	 * otherwise. Dispatches GET (render consent) vs POST (record decision).
	 *
	 * @param WP $wp Current environment (unused).
	 */
	public static function maybe_serve( $wp = null ): void {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$path = class_exists( 'EMCP_Tools_OAuth_Metadata' )
			? EMCP_Tools_OAuth_Metadata::normalize_request_path( $path )
			: ( '/' === $path ? $path : rtrim( $path, '/' ) );
		if ( self::PATH !== $path ) {
			return;
		}
		// Consent must never be embedded, including on same-site subdomains.
		if ( ! headers_sent() ) {
			header( "Content-Security-Policy: frame-ancestors 'none'" );
			header( 'X-Frame-Options: DENY' );
		}
		if ( ! EMCP_Tools_OAuth_Server::is_enabled() ) {
			self::error_page( __( 'OAuth sign-in is not enabled on this site.', 'emcp-tools' ) );
		}

		if ( 'POST' === strtoupper( sanitize_key( wp_unslash( isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET' ) ) ) ) {
			self::handle_post();
		} else {
			self::handle_get();
		}
	}

	/**
	 * Read request params from a superglobal (unslashed, string values only).
	 * Values are validated / escaped downstream.
	 *
	 * @param array $src $_GET or $_POST.
	 * @return array<string,string>
	 */
	private static function request_params( array $src ): array {
		$out = array();
		foreach ( $src as $k => $v ) {
			if ( is_string( $v ) ) {
				$out[ (string) $k ] = (string) wp_unslash( $v );
			}
		}
		return $out;
	}

	/**
	 * The capability required to approve a connection (filterable).
	 *
	 * @return string
	 */
	public static function required_cap(): string {
		return (string) apply_filters( 'emcp_tools_oauth_authorize_cap', 'manage_options' );
	}

	// ---------------------------------------------------------------------
	// GET — validate + login-gate + render consent
	// ---------------------------------------------------------------------

	private static function handle_get(): void {
		$params       = self::request_params( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public authorization endpoint; params validated below, the only write on GET is the throttled unknown-app diagnostic (EMCP_Tools_OAuth_Events::add_untrusted).
		$client_id    = (string) ( $params['client_id'] ?? '' );
		$redirect_uri = (string) ( $params['redirect_uri'] ?? '' );
		$client       = self::lookup_client( $client_id );

		// Client + redirect must be valid before we trust redirect_uri as a target.
		// The two failures need different fixes from the person reading the page,
		// so they are reported separately. Nothing is disclosed by doing so: the
		// caller supplied both values.
		if ( '' === $client_id || null === $client ) {
			EMCP_Tools_OAuth_Events::add_untrusted( 'authorize', 'unknown_client', $client_id );
			self::error_page(
				__( 'This site does not recognise the app making this connection request.', 'emcp-tools' ),
				self::stale_client_hint( $client_id )
			);
		}
		if ( '' === $redirect_uri || ! self::redirect_registered( $client, $redirect_uri ) ) {
			self::error_page(
				__( 'The return address this app asked for does not match the one it registered.', 'emcp-tools' ),
				self::redirect_mismatch_hint( $client, $redirect_uri )
			);
		}

		$valid = self::validate_params( $params, $client );
		if ( is_wp_error( $valid ) ) {
			// Show the error here rather than redirecting: clients register themselves,
			// so redirecting before anyone has logged in would let any registered URI
			// use this site as an open redirector.
			self::error_page(
				__( 'This connection request is incomplete or uses options this site does not support.', 'emcp-tools' ),
				sprintf(
					/* translators: %s: OAuth error code, such as invalid_request. */
					__( 'Error: %s. Remove the connector in your AI app and add it again.', 'emcp-tools' ),
					$valid->get_error_code()
				)
			);
		}

		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::current_url() ) );
			exit;
		}
		if ( ! current_user_can( self::required_cap() ) ) {
			self::error_page( __( 'Only administrators can authorize an MCP connection on this site.', 'emcp-tools' ) );
		}

		echo self::render_consent( array_merge( $valid, array( 'client_name' => $client['client_name'], 'client_created' => (int) ( $client['created_at'] ?? 0 ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_consent escapes.
		exit;
	}

	// ---------------------------------------------------------------------
	// POST — record the approve/deny decision
	// ---------------------------------------------------------------------

	private static function handle_post(): void {
		if ( ! is_user_logged_in() || ! current_user_can( self::required_cap() ) ) {
			self::error_page( __( 'You are not allowed to authorize this connection.', 'emcp-tools' ) );
		}

		$p     = self::request_params( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified immediately below.
		$nonce = sanitize_text_field( $p['_emcp_oauth_nonce'] ?? '' );
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			self::error_page( __( 'Security check failed. Please start the connection again.', 'emcp-tools' ) );
		}

		$client_id    = (string) ( $p['client_id'] ?? '' );
		$redirect_uri = (string) ( $p['redirect_uri'] ?? '' );
		$client       = self::lookup_client( $client_id );
		if ( null === $client ) {
			EMCP_Tools_OAuth_Events::add_untrusted( 'authorize', 'unknown_client', $client_id );
			self::error_page(
				__( 'This site does not recognise the app making this connection request.', 'emcp-tools' ),
				self::stale_client_hint( $client_id )
			);
		}
		if ( ! self::redirect_registered( $client, $redirect_uri ) ) {
			self::error_page(
				__( 'The return address this app asked for does not match the one it registered.', 'emcp-tools' ),
				self::redirect_mismatch_hint( $client, $redirect_uri )
			);
		}

		$state = (string) ( $p['state'] ?? '' );
		if ( 'approve' !== ( $p['action'] ?? '' ) ) {
			self::redirect_error( $redirect_uri, 'access_denied', $state );
		}

		$challenge = (string) ( $p['code_challenge'] ?? '' );
		if ( '' === $challenge ) {
			self::redirect_error( $redirect_uri, 'invalid_request', $state );
		}
		$resource = (string) ( $p['resource'] ?? '' );
		if ( '' === $resource ) {
			$resource = EMCP_Tools_OAuth_Metadata::resource();
		}
		if ( ! EMCP_Tools_OAuth_Metadata::resource_matches( $resource ) ) {
			self::redirect_error( $redirect_uri, 'invalid_target', $state );
		}

		// An app approved while this user's Connection setup is open belongs to
		// that setup (spec 9.5); nothing is tagged otherwise.
		if ( class_exists( 'EMCP_Tools_Connection_Setup' ) ) {
			EMCP_Tools_Connection_Setup::tag_oauth_consent( get_current_user_id(), (string) $client['client_id'] );
		}

		$code = EMCP_Tools_OAuth_Store::issue_code(
			array(
				'client_id'      => $client['client_id'],
				'user_id'        => get_current_user_id(),
				'redirect_uri'   => $redirect_uri,
				'code_challenge' => $challenge,
				'scopes'         => (string) ( $p['scope'] ?? EMCP_Tools_OAuth_Server::SCOPE ),
				'resource'       => EMCP_Tools_OAuth_Metadata::resource(),
			)
		);

		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Client redirect URI, checked against its registered list above; it is off-site by design.
		wp_redirect( self::build_redirect( $redirect_uri, array( 'code' => $code, 'state' => $state ) ) );
		exit;
	}

	// ---------------------------------------------------------------------
	// Pure helpers (unit-tested)
	// ---------------------------------------------------------------------

	/**
	 * Validate the non-client authorization parameters.
	 *
	 * @param array      $params Request params.
	 * @param array|null $client The resolved client (null if unknown).
	 * @return array|WP_Error Normalized params, or an error whose code is a valid
	 *                        OAuth error slug (safe to return to redirect_uri).
	 */
	public static function validate_params( array $params, ?array $client ) {
		if ( 'code' !== ( $params['response_type'] ?? '' ) ) {
			return new WP_Error( 'unsupported_response_type', __( 'Only response_type=code is supported.', 'emcp-tools' ) );
		}
		if ( null === $client ) {
			return new WP_Error( 'invalid_request', __( 'Unknown client.', 'emcp-tools' ) );
		}
		if ( 'S256' !== ( $params['code_challenge_method'] ?? '' ) || '' === (string) ( $params['code_challenge'] ?? '' ) ) {
			return new WP_Error( 'invalid_request', __( 'PKCE with S256 is required.', 'emcp-tools' ) );
		}
		$resource = trim( (string) ( $params['resource'] ?? '' ) );
		if ( '' === $resource ) {
			// Compatibility for older clients on this single-resource server. New
			// MCP clients send resource explicitly; mismatches are always rejected.
			$resource = EMCP_Tools_OAuth_Metadata::resource();
		}
		if ( ! EMCP_Tools_OAuth_Metadata::resource_matches( $resource ) ) {
			return new WP_Error( 'invalid_target', __( 'The requested resource is not this MCP server.', 'emcp-tools' ) );
		}
		return array(
			'client_id'      => (string) ( $params['client_id'] ?? '' ),
			'redirect_uri'   => (string) ( $params['redirect_uri'] ?? '' ),
			'code_challenge' => (string) $params['code_challenge'],
			'state'          => (string) ( $params['state'] ?? '' ),
			'scope'          => (string) ( $params['scope'] ?? EMCP_Tools_OAuth_Server::SCOPE ),
			'resource'       => EMCP_Tools_OAuth_Metadata::resource(),
		);
	}

	/**
	 * Whether a redirect URI is registered for the client.
	 *
	 * @param array  $client       Client with a `redirect_uris` array.
	 * @param string $redirect_uri Candidate.
	 * @return bool
	 */
	public static function redirect_registered( array $client, string $redirect_uri ): bool {
		foreach ( (array) ( $client['redirect_uris'] ?? array() ) as $registered ) {
			if ( is_string( $registered ) && EMCP_Tools_OAuth_Util::redirect_uri_matches( $registered, $redirect_uri ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Append query args to a redirect URI (handles existing query strings).
	 *
	 * @param string $redirect_uri Base URI.
	 * @param array  $args         Args (empty values are dropped).
	 * @return string
	 */
	public static function build_redirect( string $redirect_uri, array $args ): string {
		$pairs = array();
		foreach ( $args as $k => $v ) {
			if ( '' !== (string) $v ) {
				$pairs[] = rawurlencode( (string) $k ) . '=' . rawurlencode( (string) $v );
			}
		}
		if ( empty( $pairs ) ) {
			return $redirect_uri;
		}
		$sep = ( false === strpos( $redirect_uri, '?' ) ) ? '?' : '&';
		return $redirect_uri . $sep . implode( '&', $pairs );
	}

	/**
	 * Render the consent screen HTML.
	 *
	 * @param array $ctx { client_id, client_name, redirect_uri, code_challenge, state, scope, resource }.
	 * @return string
	 */
	public static function render_consent( array $ctx ): string {
		$user       = wp_get_current_user();
		$site       = get_bloginfo( 'name' );
		$client     = (string) ( $ctx['client_name'] ?? 'An MCP client' );
		$nonce      = wp_create_nonce( self::NONCE_ACTION );
		$deny_label = __( 'Deny', 'emcp-tools' );

		$hidden = '';
		foreach ( array( 'client_id', 'redirect_uri', 'code_challenge', 'state', 'scope', 'resource' ) as $k ) {
			$hidden .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) ( $ctx[ $k ] ?? '' ) ) . '" />';
		}
		$hidden .= '<input type="hidden" name="_emcp_oauth_nonce" value="' . esc_attr( $nonce ) . '" />';

		$action = esc_url( self::endpoint_url() );
		wp_enqueue_style( 'emcp-oauth-consent', EMCP_TOOLS_URL . 'assets/css/oauth-consent.css', array(), EMCP_TOOLS_VERSION );
		ob_start();
		wp_print_styles( array( 'emcp-oauth-consent' ) );
		$styles = (string) ob_get_clean();

		return '<!doctype html><html><head><meta charset="utf-8" />'
			. '<meta name="viewport" content="width=device-width, initial-scale=1" />'
			. '<meta name="robots" content="noindex" />'
			. '<title>' . esc_html__( 'Authorize connection', 'emcp-tools' ) . '</title>'
			. $styles . '</head><body><div class="wrap"><div class="card">'
			. '<div class="eyebrow">' . esc_html__( 'Authorize MCP connection', 'emcp-tools' ) . '</div>'
			. '<h1>' . sprintf(
				/* translators: 1: client name, 2: site name */
				esc_html__( '%1$s wants to connect to %2$s', 'emcp-tools' ),
				'<b>' . esc_html( $client ) . '</b>',
				esc_html( $site )
			) . '</h1>'
			. '<p>' . esc_html__( 'It will connect as your WordPress account and can do anything you can through the MCP tools you have enabled.', 'emcp-tools' ) . '</p>'
			. self::render_target( (string) ( $ctx['redirect_uri'] ?? '' ), (int) ( $ctx['client_created'] ?? 0 ) )
			. '<div class="who">' . sprintf(
				/* translators: 1: display name, 2: user login */
				esc_html__( 'Signed in as %1$s (%2$s)', 'emcp-tools' ),
				'<b>' . esc_html( $user->display_name ) . '</b>',
				esc_html( $user->user_login )
			) . '</div>'
			. '<p class="warn">' . esc_html__( 'Only approve connections you started yourself. You can revoke access anytime from EMCP Tools → Connection.', 'emcp-tools' ) . '</p>'
			. '<form method="post" action="' . $action . '">' . $hidden
			. '<div class="row">'
			. '<button class="deny" type="submit" name="action" value="deny">' . esc_html( $deny_label ) . '</button>'
			. '<button class="approve" type="submit" name="action" value="approve">' . esc_html__( 'Approve', 'emcp-tools' ) . '</button>'
			. '</div></form></div></div></body></html>';
	}

	/**
	 * Where the sign-in code goes, and a warning for an app registered minutes ago
	 * (security report 2026-12-02: the app chooses its own name, so the screen names the address).
	 *
	 * @param string $redirect_uri Validated redirect URI.
	 * @param int    $created      When the app registered (unix time), 0 if unknown.
	 * @return string Escaped HTML.
	 */
	private static function render_target( string $redirect_uri, int $created ): string {
		$scheme = strtolower( (string) wp_parse_url( $redirect_uri, PHP_URL_SCHEME ) );
		$host   = strtolower( (string) wp_parse_url( $redirect_uri, PHP_URL_HOST ) );
		$port   = (int) wp_parse_url( $redirect_uri, PHP_URL_PORT );
		if ( in_array( $scheme, array( 'http', 'https' ), true ) && EMCP_Tools_OAuth_Util::is_loopback_host( $host ) ) {
			$where = sprintf(
				/* translators: %s: local address such as 127.0.0.1:33418 */
				esc_html__( 'After you approve, the sign-in code goes to an app on this computer (%s).', 'emcp-tools' ),
				'<b>' . esc_html( $host . ( $port ? ':' . $port : '' ) ) . '</b>'
			);
		} elseif ( in_array( $scheme, array( 'http', 'https' ), true ) ) {
			$where = sprintf(
				/* translators: %s: web address host */
				esc_html__( 'After you approve, the sign-in code goes to %s.', 'emcp-tools' ),
				'<b>' . esc_html( $host ) . '</b>'
			);
		} else {
			$where = sprintf(
				/* translators: %s: link scheme such as cursor:// */
				esc_html__( 'After you approve, the sign-in code goes to the app on your device that opens %s links.', 'emcp-tools' ),
				'<b>' . esc_html( $scheme . '://' ) . '</b>'
			);
		}
		$html = '<p class="target">' . $where . ' ' . esc_html__( 'The app chose its own name, so check that this address belongs to the AI client you are connecting.', 'emcp-tools' ) . '</p>';
		if ( $created > 0 && time() - $created < 15 * MINUTE_IN_SECONDS ) {
			$html .= '<p class="warn">' . esc_html__( 'This app registered a few minutes ago. If you did not just start connecting an AI client yourself, choose Deny.', 'emcp-tools' ) . '</p>';
		}
		return $html;
	}

	// ---------------------------------------------------------------------
	// Internal
	// ---------------------------------------------------------------------

	/**
	 * @param string $client_id Client id.
	 * @return array|null
	 */
	private static function lookup_client( string $client_id ): ?array {
		return '' === $client_id ? null : EMCP_Tools_OAuth_Store::get_client( $client_id );
	}

	/**
	 * Redirect back to the client with an OAuth error, then exit.
	 *
	 * @param string $redirect_uri Validated redirect URI.
	 * @param string $error        OAuth error code.
	 * @param string $state        Opaque state to echo back.
	 */
	private static function redirect_error( string $redirect_uri, string $error, string $state ): void {
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Client redirect URI, checked against its registered list above; it is off-site by design.
		wp_redirect( self::build_redirect( $redirect_uri, array( 'error' => $error, 'state' => $state ) ) );
		exit;
	}

	/**
	 * Output a minimal HTML error page (used when there is no safe redirect
	 * target), then exit.
	 *
	 * @param string $message Message.
	 */
	private static function error_page( string $message, string $hint = '' ): void {
		if ( ! headers_sent() ) {
			status_header( 400 );
			header( 'Content-Type: text/html; charset=utf-8' );
		}
		echo '<!doctype html><meta charset="utf-8" /><title>' . esc_html__( 'Connection error', 'emcp-tools' ) . '</title>'
			. '<div style="max-width:460px;margin:12vh auto;font-family:sans-serif;text-align:center;color:#0a0a14">'
			. '<h1 style="font-size:20px">' . esc_html__( 'Connection error', 'emcp-tools' ) . '</h1>'
			. '<p style="color:#3a3b52">' . esc_html( $message ) . '</p>'
			. ( '' !== $hint ? '<p style="color:#6b6c85;font-size:13px;line-height:1.5">' . esc_html( $hint ) . '</p>' : '' )
			. '</div>';
		exit;
	}

	/**
	 * The recovery hint for an unrecognised client_id / redirect_uri. These
	 * clients register themselves (dynamic client registration), so a stale
	 * cached registration cannot be repaired from this page — the client has to
	 * register again, which happens when the user removes and re-adds the
	 * connector. Without this the page was a dead end and the client just kept
	 * re-opening it.
	 *
	 * @return string
	 */
	private static function redirect_mismatch_hint( array $client, string $redirect_uri ): string {
		$registered = array_values( array_filter( (array) ( $client['redirect_uris'] ?? array() ), 'is_string' ) );
		$hint       = __( 'The app registered a different return address than the one it is now asking for. Removing this MCP connector in the app and adding it again usually clears it.', 'emcp-tools' );
		if ( ! $registered ) {
			return $hint;
		}
		// Show both sides. Whoever is debugging this needs to compare them, and
		// both values already came from the request or from this app's own
		// registration, so neither is a secret.
		return $hint . ' ' . sprintf(
			/* translators: 1: the address requested, 2: comma-separated list of registered addresses. */
			__( 'Requested: %1$s. Registered: %2$s.', 'emcp-tools' ),
			'' !== $redirect_uri ? $redirect_uri : __( '(none)', 'emcp-tools' ),
			implode( ', ', $registered )
		);
	}

	private static function stale_client_hint( string $client_id = '' ): string {
		$hint = __( 'This usually means the app is reconnecting with a registration this site no longer recognises. In your AI app, remove this MCP connector and add it again to start a fresh connection.', 'emcp-tools' );
		$code = class_exists( 'EMCP_Tools_OAuth_Events' ) ? EMCP_Tools_OAuth_Events::short( $client_id ) : '';
		if ( '' === $code ) {
			return $hint;
		}
		/* translators: %s: first characters of the app's client id. */
		return $hint . ' ' . sprintf( __( 'App code: %s. A site admin can compare it with the recent sign-in events on the Connection screen.', 'emcp-tools' ), $code );
	}

	/**
	 * The absolute URL of the current request (for the login return).
	 *
	 * @return string
	 */
	private static function current_url(): string {
		// The destination uses the configured origin, never a request Host header.
		$params = self::request_params( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Login return only; no state change.
		$params = array_intersect_key( $params, array_flip( array( 'response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'state', 'scope', 'resource' ) ) );
		return esc_url_raw( add_query_arg( $params, self::endpoint_url() ) );
	}
}
