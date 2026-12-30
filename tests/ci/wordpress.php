<?php
/** Run with wp eval-file as the administrator of a disposable installation. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

$ability = wp_get_ability( 'emcp-tools/list-post-types' );
if ( ! $ability ) {
	WP_CLI::error( 'Missing post type ability.' );
}
$result = $ability->execute( array() );
if ( is_wp_error( $result ) ) {
	WP_CLI::error( $result->get_error_message() );
}
$json = wp_json_encode( $result );
if ( ! $json || ! str_contains( $json, '"post"' ) || ! str_contains( $json, '"page"' ) ) {
	WP_CLI::error( 'The post type query did not return posts and pages.' );
}
$routes = rest_get_server()->get_routes();
if ( ! isset( $routes['/mcp/emcp-tools-server'] ) ) {
	WP_CLI::error( 'Missing MCP server route.' );
}
WP_CLI::success( 'WordPress registered the MCP route and returned post and page types.' );
