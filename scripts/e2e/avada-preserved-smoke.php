<?php
/**
 * Live check: Avada pages with elements EMCP cannot author stay editable around them.
 *
 * Run: wp eval-file scripts/e2e/avada-preserved-smoke.php --user=<administrator>
 * Works on a complete Avada site. Without Avada Builder it uses small stand-ins
 * for the builder functions and says so. Creates one draft and deletes it.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once ABSPATH . 'wp-admin/includes/post.php';
$real = defined( 'FUSION_BUILDER_VERSION' );
if ( ! $real ) {
	define( 'FUSION_BUILDER_VERSION', '3.17.3' );
	eval( 'class FusionBuilder { static function allowed_post_types() { return array( "page" ); } }
	if ( ! class_exists( "Avada" ) ) { class Avada {} }
	if ( ! function_exists( "awb_get_fusion_settings" ) ) { function awb_get_fusion_settings() { return new class { function reset_all_options() {} function get( $k ) { return ""; } }; } }
	function awb_maybe_init_element_maps() {
		$f = static fn( ...$names ) => array_map( static fn( $n ) => array( "type" => "textfield", "param_name" => $n, "default" => "" ), $names );
		foreach ( array( "fusion_builder_container" => $f( "type" ), "fusion_builder_row" => array(), "fusion_builder_column" => $f( "type" ), "fusion_title" => $f( "size" ), "fusion_text" => array(), "fusion_code" => array() ) as $t => $p ) { $GLOBALS["all_fusion_builder_elements"][ $t ] = array( "name" => $t, "params" => $p ); }
	}' );
}
$pick = static fn( $v ) => 'avada';
add_filter( 'pre_option_emcp_tools_page_builder', $pick );
add_filter( 'pre_option_emcp_tools_disabled_tools', static fn() => array() );
$fails = 0;
$check = static function ( string $label, bool $ok ) use ( &$fails ) { $fails += $ok ? 0 : 1; echo $ok ? 'ok   ' : 'FAIL ', $label, "\n"; };
$avada = new EMCP_Tools_Avada_Integration();
if ( ! EMCP_Tools_Page_Builders::enabled( 'avada' ) ) { echo "Select Avada as the page builder first.\n"; exit( 1 ); }
$code    = '[fusion_code]' . 'PGI+eDwvYj4=' . '[/fusion_code]';
$page    = static fn( $title ) => '[fusion_builder_container type="flex" old_setting="a\\b"][fusion_builder_row][fusion_builder_column type="1_1" type="1_1"][fusion_title size="1" dynamic_params="e30="]' . $title . "[/fusion_title]\n" . '[fusion_global id="1059"][fusion_text]See [gallery ids="1"][/fusion_text]' . $code . '[/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
$id = wp_insert_post( wp_slash( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'EMCP Avada smoke', 'post_content' => $page( 'Old' ), 'meta_input' => array( 'fusion_builder_status' => 'active' ) ) ) );
try {
	$content = static function () use ( $id ) { clean_post_cache( $id ); return get_post_field( 'post_content', $id, 'raw' ); };
	$run     = static function ( $slug, $args ) use ( $avada, $id ) { $now = $avada->execute( 'get-page', array( 'post_id' => $id ) ); return $avada->execute( $slug, $args + array( 'post_id' => $id, 'expected_hash' => is_wp_error( $now ) ? '' : $now['content_hash'] ) ); };
	$state = $avada->execute( 'get-page', array( 'post_id' => $id ) );
	if ( is_wp_error( $state ) ) { echo 'FAIL get-page: ', $state->get_error_message(), "\n"; exit( 1 ); }
	$check( 'page with unsupported elements has a tree', is_array( $state['tree'] ) );
	$r = $run( 'update-element', array( 'element_id' => 5, 'properties' => array( 'content' => 'New' ) ) );
	$check( 'heading changed' . ( is_wp_error( $r ) ? ': ' . $r->get_error_message() : '' ), ! is_wp_error( $r ) );
	$check( 'nothing else changed', $content() === $page( 'New' ) );
	$r = $run( 'update-element', array( 'element_id' => 5, 'properties' => array( 'content' => '<script>x</script>' ) ) );
	$check( 'script refused', is_wp_error( $r ) && 'invalid_content' === $r->get_error_code() );
	$r = $run( 'update-element', array( 'element_id' => 5, 'properties' => array( 'attributes' => array( 'dynamic_params' => 'eA==' ) ) ) );
	$check( 'new dynamic data refused', is_wp_error( $r ) && 'invalid_attribute' === $r->get_error_code() );
	$r = $run( 'update-element', array( 'element_id' => 6, 'properties' => array( 'content' => 'x' ) ) );
	$check( 'preserved element cannot be edited', is_wp_error( $r ) && 'preserved_element' === $r->get_error_code() );
	$tree = $avada->execute( 'get-page', array( 'post_id' => $id ) )['tree'];
	array_splice( $tree['root']['children'][0]['children'][0]['children'][0]['children'], 1, 1 );
	$r = $run( 'set-page-tree', array( 'tree' => $tree ) );
	$check( 'a tree that drops one is refused', is_wp_error( $r ) && 'preserved_elements_missing' === $r->get_error_code() );
	$check( 'refusals changed nothing', $content() === $page( 'New' ) );
	$r = $run( 'add-element', array( 'type' => 'fusion_text', 'parent_id' => 4, 'position' => 0, 'properties' => array( 'content' => '<p>Added</p>' ) ) );
	$check( 'element added', ! is_wp_error( $r ) && $content() === str_replace( '[fusion_title', '[fusion_text]<p>Added</p>[/fusion_text][fusion_title', $page( 'New' ) ) );
	$last = end( $r['tree']['root']['children'][0]['children'][0]['children'][0]['children'] );
	$r = $run( 'remove-element', array( 'element_id' => $last['id'] ) );
	$check( 'preserved element removed on request', ! is_wp_error( $r ) && ! str_contains( $content(), 'fusion_code' ) );
	$before = $content();
	$no_html = static function ( $caps, $cap ) { return 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps; };
	wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => str_replace( '[fusion_global', '<script>1</script>[fusion_global', $before ) ) ) );
	$before = $content();
	add_filter( 'map_meta_cap', $no_html, 10, 2 );
	$r = $run( 'remove-element', array( 'element_id' => 5 ) );
	remove_filter( 'map_meta_cap', $no_html, 10 );
	$check( 'an account WordPress filters cannot strip the page', is_wp_error( $r ) && 'avada_forbidden' === $r->get_error_code() && $content() === $before );
} finally {
	wp_delete_post( $id, true );
}
echo $real ? 'Avada Builder ' . FUSION_BUILDER_VERSION : 'Avada Builder stand-ins (builder not installed)', ': ', $fails ? "$fails failed\n" : "all passed\n";
exit( $fails ? 1 : 0 );
