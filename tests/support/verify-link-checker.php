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
	register_post_type( 'smoke_plain', array( 'public' => true, 'query_var' => false, 'rewrite' => array( 'slug' => 'plano' ) ) );
} );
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
	home_url( '/linksmoke-nada/' )                      => 'dead',
	home_url( '/servicio-contratado/linksmoke-nada/' )  => 'dead',
	home_url( '/category/linksmoke-nada/' )             => 'dead',
	home_url( '/author/linksmoke-nada/' )               => 'dead',
	$up['url'] . '/linksmoke-nada.jpg'                  => 'dead',
	get_permalink( $draft )                             => 'dead',
	home_url( '/?p=99999999' )                          => 'dead',
	$gone                                               => 'dead',
);

$html = '';
foreach ( $want as $url => $kind ) { $html .= '<a href="' . esc_attr( $url ) . '">x</a> '; }
$page = $make( array( 'post_type' => 'post', 'post_name' => 'linksmoke-links', 'post_content' => $html ) );

$start = microtime( true );
$r     = ( new EMCP_Tools_Redirect_Abilities() )->execute_find_broken_links( array( 'max_posts' => 2000, 'max_seconds' => 30 ) );
$got   = array();
foreach ( array_merge( $r['findings'], $r['unverified'] ) as $f ) {
	if ( $page === $f['post_id'] ) { $got[ html_entity_decode( $f['href'] ) ] = $f; }
}
$bad = 0;
foreach ( $want as $url => $kind ) {
	$is = $got[ $url ]['kind'] ?? 'ok';
	if ( $is !== $kind ) { ++$bad; }
	printf( "%s %-11s %s%s\n", $is === $kind ? 'PASS' : 'FAIL', $is, $url, $is === $kind ? '' : "  (expected $kind)" );
}
printf( "%d checks, %d failed, scanned %d, %.1f s, partial %s, %d database queries\n", count( $want ), $bad, $r['scanned'], microtime( true ) - $start, wp_json_encode( $r['partial'] ), get_num_queries() );
