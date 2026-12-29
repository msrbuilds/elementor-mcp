<?php
/**
 * Decides whether a link found in the site's content still works.
 *
 * url_to_postid() only knows single posts and pages, so on its own it calls
 * every archive, category, author, feed and uploaded file a dead link. This
 * class asks in this order: a managed redirect, a file on disk, WordPress's own
 * rewrite rules and query (the rules of WP::handle_404()), and only for what is
 * left a HEAD request to the site itself, because other plugins answer
 * addresses WordPress knows nothing about (language folders, virtual pages).
 * A link is "dead" only when one of these says so. Anything else that could
 * not be settled is "unverified".
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks whether a link found in site content still resolves.
 */
class EMCP_Tools_Link_Checker {

	/** Longest wait for one request, in seconds. */
	const REQUEST_SECONDS = 4;

	/** Requests in a row that may fail before the site counts as unreachable. */
	const MAX_FAILURES = 2;

	/** @var array<string,true> Paths that have a managed redirect. */
	private $sources;

	/** @var float Time after which nothing is requested any more. */
	private $deadline;

	/** @var array<string,string>|null URL of a folder => its path on disk. */
	private $folders;

	/** @var array<string,array{status:int,location:string}|null> Answers by address. */
	private $answers = array();

	/** @var int Requests in a row that failed. */
	private $failures = 0;

	/** @var bool Whether a link stayed unverified because the time was up. */
	private $out_of_time = false;

	/**
	 * @param string[]                  $sources  Normalized source paths of enabled redirects.
	 * @param float|null                $deadline microtime( true ) after which nothing is requested.
	 * @param array<string,string>|null $folders  URL => folder map; null reads WordPress's own.
	 */
	public function __construct( array $sources = array(), ?float $deadline = null, ?array $folders = null ) {
		$this->sources  = array_fill_keys( $sources, true );
		$this->deadline = null === $deadline ? microtime( true ) + 10 : $deadline;
		$this->folders  = $folders;
	}

	/** Whether links stayed unverified because the time was up. */
	public function out_of_time(): bool {
		return $this->out_of_time;
	}

	/**
	 * The full verdict on one link.
	 *
	 * @param string $href Raw href.
	 * @return array{kind:string,suggestion:string} kind is external, ok, dead, redirected or unverified.
	 */
	public function check( string $href ): array {
		$found = $this->look_up( $href );
		return '' === $found['request'] ? self::verdict( $found['kind'], $found['suggestion'] ) : $this->confirm( $found['request'] );
	}

	/**
	 * What the site itself knows about a link, without a request.
	 *
	 * @param string $href Raw href.
	 * @return array{kind:string,suggestion:string,request:string} request is the address to
	 *         pass to confirm() when only the site's own answer can settle it, else ''.
	 */
	public function look_up( string $href ): array {
		$href = trim( html_entity_decode( $href, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( '' === $href || '#' === $href[0] || '?' === $href[0] ) {
			return self::found( 'external' );
		}
		if ( preg_match( '#^([a-z][a-z0-9+.\-]*):#i', $href, $scheme ) && ! in_array( strtolower( $scheme[1] ), array( 'http', 'https' ), true ) ) {
			return self::found( 'external' );
		}
		$parts = wp_parse_url( $href );
		if ( ! is_array( $parts ) ) {
			return self::found( 'unverified', __( 'This address could not be read. Check it by hand.', 'emcp-tools' ) );
		}
		$home = wp_parse_url( home_url( '/' ) );
		if ( ! empty( $parts['host'] ) ) {
			if ( strtolower( (string) $parts['host'] ) !== strtolower( (string) ( $home['host'] ?? '' ) ) ) {
				return self::found( 'external' );
			}
		} elseif ( '/' !== $href[0] ) {
			return self::found( 'unverified', __( 'A relative address or a placeholder: where it leads depends on the page it is on. Check it by hand.', 'emcp-tools' ) );
		}

		$path = (string) ( $parts['path'] ?? '' );
		$path = '' === $path ? '/' : $path;
		if ( $this->on_disk( $path ) ) {
			return self::found( 'ok' );
		}
		$inside = self::below( $path, self::home_path() );
		if ( null === $inside ) {
			return self::found( 'external' ); // Same host, but not this WordPress.
		}
		if ( isset( $this->sources[ self::comparable( $inside ) ] ) ) {
			return self::found( 'redirected', __( 'This path already has a redirect. Link straight to the target instead.', 'emcp-tools' ) );
		}

		$query = array();
		parse_str( (string) ( $parts['query'] ?? '' ), $query );
		$known = $this->resolve( '/' . trim( rawurldecode( $inside ), '/' ), $query );
		if ( 'ok' === $known || ( '/' === $inside && ! $query ) ) {
			return self::found( 'ok' );
		}
		if ( 'unpublished' === $known ) {
			return self::found( 'dead', __( 'Points at trashed, unpublished or deleted content. Fix the link or add a redirect.', 'emcp-tools' ) );
		}
		if ( '/' === $inside ) {
			// The page depends on the query, and a query is never sent: it could do something.
			return self::found( 'unverified', __( 'WordPress finds no content for this address. Open it before you change the link.', 'emcp-tools' ) );
		}
		$origin = ( $home['scheme'] ?? 'http' ) . '://' . ( $home['host'] ?? '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
		$path   = (string) preg_replace_callback(
			'/[^\x21-\x7E]/',
			static function ( $byte ) {
				return rawurlencode( $byte[0] );
			},
			$path
		);
		return self::found( 'unverified', '', $origin . $path );
	}

	/**
	 * Ask the site for an address WordPress could not place.
	 *
	 * @param string $url    Address from look_up().
	 * @param bool   $follow Whether to follow one redirect that only changes the spelling.
	 * @return array{kind:string,suggestion:string}
	 */
	public function confirm( string $url, bool $follow = true ): array {
		if ( ! array_key_exists( $url, $this->answers ) ) {
			$left = $this->deadline - microtime( true );
			if ( $left <= 0.5 ) {
				$this->out_of_time = true;
				return self::verdict( 'unverified', __( 'Not checked: the time for this scan was up. Run it again with a higher max_seconds.', 'emcp-tools' ) );
			}
			if ( $this->failures >= self::MAX_FAILURES ) {
				$this->answers[ $url ] = null;
			} else {
				$this->answers[ $url ] = $this->request( $url, min( self::REQUEST_SECONDS, $left ) );
				$this->failures        = null === $this->answers[ $url ] ? $this->failures + 1 : 0;
			}
		}

		$answer = $this->answers[ $url ];
		if ( null === $answer ) {
			return self::verdict( 'unverified', __( 'WordPress finds no content at this address, and the site could not be asked. Open it before you change the link.', 'emcp-tools' ) );
		}
		$status = $answer['status'];
		if ( $status >= 200 && $status < 300 ) {
			return self::verdict( 'ok' );
		}
		if ( 404 === $status || 410 === $status ) {
			return self::verdict( 'dead', __( 'The site answers "not found" at this address. Fix the link or add a redirect.', 'emcp-tools' ) );
		}
		if ( $status >= 300 && $status < 400 && '' !== $answer['location'] ) {
			$same = self::same_page( $url, $answer['location'] );
			if ( $same && $follow ) {
				// Only the scheme, the slash or the spelling differs. Some servers add the
				// slash before they know whether there is a page, so ask once more.
				$next = $answer['location'];
				if ( '/' === $next[0] && 0 !== strpos( $next, '//' ) ) {
					$next = (string) preg_replace( '#^(https?://[^/]+).*$#i', '$1', $url ) . $next;
				}
				return $this->confirm( $next, false );
			}
			if ( ! $same && ( 301 === $status || 308 === $status ) ) {
				return self::verdict(
					'redirected',
					/* translators: %s: address the link is redirected to. */
					sprintf( __( 'The site already redirects this address to %s. Link straight to it instead.', 'emcp-tools' ), $answer['location'] )
				);
			}
			return self::verdict(
				'unverified',
				/* translators: %s: address the link is redirected to. */
				sprintf( __( 'The site sends visitors on to %s, for example to sign in. Open it before you change the link.', 'emcp-tools' ), $answer['location'] )
			);
		}
		return self::verdict(
			'unverified',
			/* translators: %d: HTTP status code. */
			sprintf( __( 'The site answered with status %d. Open the address before you change the link.', 'emcp-tools' ), $status )
		);
	}

	// ---------------------------------------------------------------------
	// WordPress (seams for the unit tests)
	// ---------------------------------------------------------------------

	/**
	 * What WordPress serves at a path of this site.
	 *
	 * @param string $path  Decoded path below the home page, with a leading slash.
	 * @param array  $query Parsed query string.
	 * @return string ok, unpublished, or '' when WordPress has nothing there.
	 */
	protected function resolve( string $path, array $query ): string {
		if ( ! function_exists( 'url_to_postid' ) ) {
			return '';
		}
		if ( '/' === $path ) {
			foreach ( array( 'p', 'page_id', 'attachment_id' ) as $key ) {
				if ( ! empty( $query[ $key ] ) && is_scalar( $query[ $key ] ) ) {
					return self::is_public( absint( $query[ $key ] ) ) ? 'ok' : 'unpublished';
				}
			}
		} else {
			$id = (int) url_to_postid( home_url( $path ) );
			if ( $id ) {
				return self::is_public( $id ) ? 'ok' : 'unpublished';
			}
		}
		return $this->run_query( $path, $query );
	}

	/**
	 * Match a path the way WP::parse_request() does and judge the result the
	 * way WP::handle_404() does.
	 *
	 * @param string $path  Decoded path with a leading slash.
	 * @param array  $query Parsed query string.
	 * @return string ok, unpublished or ''.
	 */
	private function run_query( string $path, array $query ): string {
		global $wp, $wp_rewrite;
		if ( ! is_object( $wp ) || ! is_object( $wp_rewrite ) || ! class_exists( 'WP_Query' ) ) {
			return '';
		}
		$request = trim( $path, '/' );
		$vars    = array();
		if ( '' !== $request ) {
			$vars = self::match_rule( $request );
			if ( null === $vars ) {
				return '';
			}
		}
		$vars = array_intersect_key( array_merge( $vars, $query ), array_flip( $wp->public_query_vars ) );
		if ( ! $vars ) {
			return '' === $request ? 'ok' : ''; // A rule only another plugin understands.
		}
		foreach ( get_post_types( array(), 'objects' ) as $name => $type ) {
			if ( $type->query_var && ! empty( $vars[ $type->query_var ] ) && is_post_type_viewable( $type ) ) {
				$vars['post_type'] = $name;
				$vars['name']      = $vars[ $type->query_var ];
			}
		}
		if ( isset( $vars['post_type'] ) && is_string( $vars['post_type'] ) ) {
			$type = get_post_type_object( $vars['post_type'] );
			if ( ! $type || ! $type->publicly_queryable ) {
				unset( $vars['post_type'] );
			}
		}
		$vars = wp_resolve_numeric_slug_conflicts( $vars );

		// These send their own status, so a matching rule proves nothing.
		if ( isset( $vars['rest_route'] ) ) {
			return '' === trim( (string) $vars['rest_route'], '/' ) ? 'ok' : '';
		}
		if ( ! empty( $vars['sitemap'] ) || ! empty( $vars['sitemap-stylesheet'] ) ) {
			return 'index' === ( $vars['sitemap'] ?? '' ) ? 'ok' : '';
		}

		$q = new WP_Query( array_merge( $vars, array( 'fields' => 'ids', 'no_found_rows' => true ) ) );
		if ( '' !== $request && $q->is_home && array_diff_key( $vars, array( 'paged' => 1, 'feed' => 1 ) ) ) {
			return ''; // WP_Query ignored the variables: another plugin decides what this address shows.
		}
		if ( $q->posts ) {
			return $q->is_singular && ! self::is_public( (int) $q->posts[0] ) ? 'unpublished' : 'ok';
		}
		if ( $q->is_feed || $q->is_robots || $q->is_favicon ) {
			return 'ok';
		}
		if ( $q->is_paged ) {
			return '';
		}
		if ( $q->is_author ) {
			$author = (int) $q->get( 'author' );
			return $author > 0 && get_userdata( $author ) ? 'ok' : '';
		}
		if ( $q->is_tag || $q->is_category || $q->is_tax || $q->is_post_type_archive ) {
			return $q->get_queried_object() ? 'ok' : '';
		}
		return $q->is_home || $q->is_search ? 'ok' : '';
	}

	/**
	 * Query variables of the first rewrite rule that takes a path.
	 *
	 * @param string $request Decoded path without slashes around it.
	 * @return array|null Null when no rule takes it.
	 */
	private static function match_rule( string $request ): ?array {
		global $wp_rewrite;
		foreach ( (array) $wp_rewrite->wp_rewrite_rules() as $match => $query ) {
			if ( ! preg_match( "#^$match#", $request, $matches ) ) {
				continue;
			}
			if ( $wp_rewrite->use_verbose_page_rules && preg_match( '/pagename=\$matches\[([0-9]+)\]/', $query, $page )
				&& ! get_page_by_path( $matches[ (int) $page[1] ] ) ) {
				continue;
			}
			$vars = array();
			parse_str( addslashes( WP_MatchesMapRegex::apply( (string) preg_replace( '!^.+\?!', '', $query ), $matches ) ), $vars );
			return $vars;
		}
		return null;
	}

	/**
	 * Ask the site for the headers of one of its own addresses.
	 *
	 * @param string $url     Address on this site.
	 * @param float  $timeout Seconds.
	 * @return array{status:int,location:string}|null Null when no answer came.
	 */
	protected function request( string $url, float $timeout ): ?array {
		$res = wp_remote_head(
			$url,
			array(
				'timeout'     => $timeout,
				'redirection' => 0,
				/** This filter is documented in wp-includes/class-wp-http-streams.php */
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false, $url ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter for requests to the site itself.
			)
		);
		if ( is_wp_error( $res ) ) {
			return null;
		}
		$location = wp_remote_retrieve_header( $res, 'location' );
		return array(
			'status'   => (int) wp_remote_retrieve_response_code( $res ),
			'location' => (string) ( is_array( $location ) ? end( $location ) : $location ),
		);
	}

	// ---------------------------------------------------------------------
	// Helpers
	// ---------------------------------------------------------------------

	/**
	 * Whether the web server has a file at a path.
	 *
	 * @param string $path Raw path of the link, with its own spelling.
	 * @return bool
	 */
	private function on_disk( string $path ): bool {
		if ( null === $this->folders ) {
			$uploads       = wp_upload_dir( null, false );
			$this->folders = array(
				(string) $uploads['baseurl'] => (string) $uploads['basedir'],
				content_url()                => WP_CONTENT_DIR,
				site_url()                   => ABSPATH,
			);
		}
		foreach ( $this->folders as $url => $dir ) {
			$rest = self::below( $path, (string) wp_parse_url( $url, PHP_URL_PATH ) );
			if ( null === $rest || '/' === $rest || '' === $dir ) {
				continue;
			}
			$rest = rawurldecode( $rest );
			if ( false !== strpos( $rest, "\0" ) || in_array( '..', explode( '/', str_replace( '\\', '/', $rest ) ), true ) ) {
				return false;
			}
			$file = rtrim( $dir, '/\\' ) . rtrim( $rest, '/' );
			if ( is_file( $file ) || is_file( $file . '/index.php' ) || is_file( $file . '/index.html' ) ) {
				return true;
			}
		}
		return false;
	}

	/** Path of the home page. The stored address, because language plugins change home_url(). */
	private static function home_path(): string {
		$home = (string) get_option( 'home', '' );
		return (string) wp_parse_url( '' === $home ? home_url( '/' ) : $home, PHP_URL_PATH );
	}

	/**
	 * The part of a path below a folder.
	 *
	 * @param string $path   Path with a leading slash.
	 * @param string $folder Folder path.
	 * @return string|null With a leading slash; null when the path is not below it.
	 */
	private static function below( string $path, string $folder ): ?string {
		$folder = rtrim( $folder, '/' );
		if ( '' === $folder ) {
			return $path;
		}
		if ( 0 !== stripos( $path . '/', $folder . '/' ) ) {
			return null;
		}
		$rest = substr( $path, strlen( $folder ) );
		return '' === $rest ? '/' : $rest;
	}

	/** The form the redirect store keeps its source paths in. */
	private static function comparable( string $path ): string {
		return '/' . trim( (string) preg_replace( '#/+#', '/', strtolower( rawurldecode( $path ) ) ), '/' );
	}

	/** Whether two addresses differ only in scheme, slash or spelling. */
	private static function same_page( string $url, string $location ): bool {
		$a    = wp_parse_url( $url );
		$b    = wp_parse_url( $location );
		$host = static function ( $parts ) {
			return (string) preg_replace( '/^www\./', '', strtolower( (string) $parts['host'] ) );
		};
		if ( ! is_array( $a ) || ! is_array( $b ) || ! empty( $b['query'] ) ) {
			return false;
		}
		return ( empty( $b['host'] ) || $host( $a ) === $host( $b ) )
			&& self::comparable( (string) ( $a['path'] ?? '/' ) ) === self::comparable( (string) ( $b['path'] ?? '/' ) );
	}

	/**
	 * The verdict on a link that holds a post ID.
	 *
	 * @param int $id Post ID.
	 * @return array{kind:string,suggestion:string} kind is ok or dead.
	 */
	public static function check_id( int $id ): array {
		if ( self::is_public( $id ) ) {
			return self::verdict( 'ok' );
		}
		$status = get_post_status( $id );
		return self::verdict(
			'dead',
			$status
				/* translators: 1: post ID, 2: post status. */
				? sprintf( __( 'This link is stored as post %1$d, and that post is not public (status: %2$s). Publish it, or choose another page in this element\'s setting. Search and replace cannot change it.', 'emcp-tools' ), $id, $status )
				/* translators: %d: post ID. */
				: sprintf( __( 'This link is stored as post %d, which no longer exists. Choose another page in this element\'s setting. Search and replace cannot change it.', 'emcp-tools' ), $id )
		);
	}

	/** Whether visitors can open a post. */
	private static function is_public( int $id ): bool {
		$status = get_post_status( $id );
		if ( in_array( $status, array( 'publish', 'inherit' ), true ) ) {
			return true;
		}
		$object = $status && function_exists( 'get_post_status_object' ) ? get_post_status_object( $status ) : null;
		return $object && $object->public;
	}

	/** @return array{kind:string,suggestion:string,request:string} */
	private static function found( string $kind, string $suggestion = '', string $request = '' ): array {
		return array( 'kind' => $kind, 'suggestion' => $suggestion, 'request' => $request );
	}

	/** @return array{kind:string,suggestion:string} */
	private static function verdict( string $kind, string $suggestion = '' ): array {
		return array( 'kind' => $kind, 'suggestion' => $suggestion );
	}
}
