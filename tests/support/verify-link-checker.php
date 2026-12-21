<?php
/**
 * Live check of find-broken-links. Disposable sites only: it adds a mu-plugin,
 * posts, terms and a file, and removes them again.
 *
 *   wp eval-file tests/support/verify-link-checker.php setup --user=1
 *   wp eval-file tests/support/verify-link-checker.php check --user=1
 *   wp eval-file tests/support/verify-link-checker.php cleanup --user=1
 */

$phase = $args[0] ?? '';
$mu    = WPMU_PLUGIN_DIR . '/emcp-link-smoke.php';

if ( 'setup' === $phase ) {
	wp_mkdir_p( WPMU_PLUGIN_DIR );
	file_put_contents( $mu, <<<'PHP'
<?php
add_action( 'init', function () {
	register_taxonomy( 'smoke_zone', 'smoke_service', array( 'public' => true, 'rewrite' => array( 'slug' => 'zona' ) ) );
	register_post_type( 'smoke_service', array( 'public' => true, 'has_archive' => true, 'rewrite' => array( 'slug' => 'servicio-contratado' ) ) );
	add_rewrite_rule( '^catalogo/([^/]+)/?$', 'index.php?smoke_item=$matches[1]', 'top' );
	register_post_type( 'smoke_plain', array( 'public' => true, 'query_var' => false, 'rewrite' => array( 'slug' => 'plano' ) ) );
} );
add_filter( 'query_vars', function ( $vars ) { $vars[] = 'smoke_item'; return $vars; } );
add_action( 'template_redirect', function () {
	$item = get_query_var( 'smoke_item' );
	if ( '' !== $item && 'real' !== $item ) { global $wp_query; $wp_query->set_404(); status_header( 404 ); }
} );
add_filter( 'wp_is_application_passwords_available', '__return_true' );
// What a language or permalink plugin does: an address WordPress has no rule for.
add_filter( 'do_parse_request', function ( $go, $wp ) {
	if ( 0 === strpos( $_SERVER['REQUEST_URI'], '/en/' ) ) { status_header( 200 ); exit; }
	if ( 0 === strpos( $_SERVER['REQUEST_URI'], '/miembros' ) ) { wp_redirect( home_url( '/wp-login.php' ) ); exit; }
	return $go;
}, 10, 2 );
PHP
	);
	return;
}

$ids = get_posts( array( 'post_type' => array( 'post', 'page', 'smoke_service', 'smoke_plain' ), 'post_status' => array( 'any', 'trash' ), 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => '_emcp_link_smoke' ) );
$up  = wp_upload_dir();
$img = $up['path'] . '/Foto-Smoke.JPG';

if ( 'cleanup' === $phase || 'check' === $phase ) {
	array_map( static function ( $id ) { wp_delete_post( $id, true ); }, $ids );
	foreach ( get_terms( array( 'taxonomy' => array( 'category', 'post_tag', 'smoke_zone' ), 'hide_empty' => false, 'search' => 'linksmoke' ) ) as $t ) {
		wp_delete_term( $t->term_id, $t->taxonomy );
	}
	if ( is_file( $img ) ) { unlink( $img ); }
}
if ( 'cleanup' === $phase ) {
	if ( is_file( $mu ) ) { unlink( $mu ); }
	delete_option( 'rewrite_rules' ); // Rebuilt without the smoke rules on the next request.
	return;
}
if ( 'check' !== $phase ) { WP_CLI::error( 'phase: setup, check or cleanup' ); }

if ( '' === (string) get_option( 'permalink_structure' ) ) { WP_CLI::error( 'The site needs pretty permalinks.' ); }
flush_rewrite_rules( false );
$make = static function ( array $post ) {
	$id = wp_insert_post( $post + array( 'post_status' => 'publish', 'post_title' => $post['post_name'] ?? 'x' ), true );
	update_post_meta( $id, '_emcp_link_smoke', 1 );
	return $id;
};
file_put_contents( $img, 'x' );
$cat     = wp_insert_term( 'linksmoke cat', 'category' )['term_id'];
$tag     = wp_insert_term( 'linksmoke tag', 'post_tag' )['term_id'];
$zone    = wp_insert_term( 'linksmoke zona', 'smoke_zone' )['term_id'];
$service = $make( array( 'post_type' => 'smoke_service', 'post_name' => 'linksmoke-servicio' ) );
$plain   = $make( array( 'post_type' => 'smoke_plain', 'post_name' => 'linksmoke-plano' ) );
$greek   = $make( array( 'post_type' => 'post', 'post_title' => 'Υπηρεσία', 'post_name' => 'υπηρεσία' ) );
$draft   = $make( array( 'post_type' => 'post', 'post_name' => 'linksmoke-draft', 'post_status' => 'draft' ) );
$trash   = $make( array( 'post_type' => 'post', 'post_name' => 'linksmoke-trash' ) );
$gone    = get_permalink( $trash );
wp_trash_post( $trash );
$old = $make( array( 'post_type' => 'post', 'post_name' => 'linksmoke-old' ) );
$was = get_permalink( $old );
wp_update_post( array( 'ID' => $old, 'post_name' => 'linksmoke-new' ) );

$want = array(
	home_url()                                          => 'ok',
	home_url( '/?utm_source=x' )                        => 'ok',
	home_url( '/?s=x' )                                 => 'ok',
	get_permalink( $service )                           => 'ok',
	home_url( '/?smoke_service=linksmoke-servicio' )    => 'ok',
	get_permalink( $plain )                             => 'ok',
	get_post_type_archive_link( 'smoke_service' )       => 'ok',
	urldecode( get_permalink( $greek ) )                => 'ok',
	get_permalink( $greek )                             => 'ok',
	get_term_link( $cat )                               => 'ok',
	get_term_link( $tag )                               => 'ok',
	get_term_link( $zone )                              => 'ok',
	get_author_posts_url( 1 )                           => 'ok',
	get_feed_link()                                     => 'ok',
	get_post_comments_feed_link( $service )             => 'ok',
	get_year_link( (int) current_time( 'Y' ) )          => 'ok',
	$up['url'] . '/Foto-Smoke.JPG'                      => 'ok',
	home_url( '/wp-login.php' )                         => 'ok',
	admin_url()                                         => 'ok',
	rest_url()                                          => 'ok',
	home_url( '/wp-sitemap.xml' )                       => 'ok',
	home_url( '/en/servicio/x/' )                       => 'ok',
	$was                                                => 'redirected',
	home_url( '/miembros/' )                            => 'unverified',
	'relativo/pagina'                                   => 'unverified',
	home_url( '/catalogo/real/' )                       => 'ok',
	home_url( '/catalogo/nada/' )                       => 'dead',
	home_url( '/wp-json/linksmoke-nada' )               => 'dead',
	home_url( '/wp-sitemap-posts-nada-1.xml' )          => 'dead',
	home_url( '/page/999/' )                            => 'dead',
	home_url( '/linksmoke-nada/' )                      => 'dead',
	home_url( '/servicio-contratado/linksmoke-nada/' )  => 'dead',
	home_url( '/category/linksmoke-nada/' )             => 'dead',
	home_url( '/author/linksmoke-nada/' )               => 'dead',
	$up['url'] . '/linksmoke-nada.jpg'                  => 'dead',
	get_permalink( $draft )                             => 'dead',
	home_url( '/?p=99999999' )                          => 'dead',
	$gone                                               => 'dead',
);

if ( ! wp_sitemaps_get_server()->sitemaps_enabled() ) { // An SEO plugin serves its own and redirects these.
	unset( $want[ home_url( '/wp-sitemap.xml' ) ], $want[ home_url( '/wp-sitemap-posts-nada-1.xml' ) ] );
}

$html = '';
foreach ( $want as $url => $kind ) { $html .= '<a href="' . esc_attr( $url ) . '">x</a> '; }
$page = $make( array( 'post_type' => 'post', 'post_name' => 'linksmoke-links', 'post_content' => $html ) );

$opts  = array( 'max_posts' => 2000, 'max_seconds' => 30 );
$judge = static function ( string $how, array $r, float $seconds ) use ( $want, $page ) {
	$got = array();
	foreach ( array_merge( $r['findings'], $r['unverified'] ) as $f ) {
		if ( $page === (int) $f['post_id'] ) { $got[ html_entity_decode( $f['href'] ) ] = $f; }
	}
	$bad = 0;
	foreach ( $want as $url => $kind ) {
		$is = $got[ $url ]['kind'] ?? 'ok';
		if ( $is !== $kind ) { ++$bad; }
		printf( "%s %-4s %-11s %s%s\n", $is === $kind ? 'PASS' : 'FAIL', $how, $is, $url, $is === $kind ? '' : "  (expected $kind)" );
	}
	printf( "%s: %d checks, %d failed, scanned %d, %.1f s, partial %s\n", $how, count( $want ), $bad, $r['scanned'], $seconds, wp_json_encode( $r['partial'] ) );
};

$start = microtime( true );
$judge( 'cli', ( new EMCP_Tools_Redirect_Abilities() )->execute_find_broken_links( $opts ), microtime( true ) - $start );

// The same scan over MCP, inside a web request.
list( $password, $item ) = WP_Application_Passwords::create_new_application_password( 1, array( 'name' => 'emcp link smoke' ) );
$session = '';
$call    = static function ( string $method, array $params, ?int $id ) use ( &$session, $password ) {
	$headers = array( 'Authorization' => 'Basic ' . base64_encode( get_userdata( 1 )->user_login . ':' . $password ), 'Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream' );
	if ( $session ) { $headers += array( 'Mcp-Session-Id' => $session, 'MCP-Protocol-Version' => '2025-06-18' ); }
	$body = array( 'jsonrpc' => '2.0', 'method' => $method, 'params' => (object) $params ) + ( null === $id ? array() : array( 'id' => $id ) );
	$res  = wp_remote_post( rest_url( 'mcp/' . ( defined( 'EMCP_LINK_SMOKE_SERVER' ) ? EMCP_LINK_SMOKE_SERVER : 'emcp-tools-server' ) ), array( 'timeout' => 60, 'headers' => $headers, 'body' => wp_json_encode( $body ) ) );
	$session = (string) ( wp_remote_retrieve_header( $res, 'mcp-session-id' ) ?: $session );
	return array( wp_remote_retrieve_response_code( $res ), json_decode( wp_remote_retrieve_body( $res ), true ) );
};
$call( 'initialize', array( 'protocolVersion' => '2025-06-18', 'capabilities' => (object) array(), 'clientInfo' => array( 'name' => 'smoke', 'version' => '1' ) ), 1 );
$call( 'notifications/initialized', array(), null );
$start          = microtime( true );
list( $code, $answer ) = $call( 'tools/call', array( 'name' => 'emcp-tools-find-broken-links', 'arguments' => $opts ), 2 );
WP_Application_Passwords::delete_application_password( 1, $item['uuid'] );
$result = $answer['result']['structuredContent'] ?? null;
if ( $result ) {
	$judge( 'http', $result, microtime( true ) - $start );
} else {
	echo "FAIL http $code ", substr( (string) wp_json_encode( $answer ), 0, 400 ), "\n";
}
