<?php
/**
 * Live check: Avada pages with elements EMCP cannot author stay editable around them.
 *
 * Run: wp eval-file scripts/e2e/avada-preserved-smoke.php --user=<administrator>
 * Needs Avada Builder. Creates temporary drafts and one unpublished layout section, and deletes them.
 * Optional: a folder with page contents (*.txt) as the last argument. Each is saved to a
 * draft, one title or text is changed through the tool, and only that may differ.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once ABSPATH . 'wp-admin/includes/post.php';
if ( ! defined( 'FUSION_BUILDER_VERSION' ) ) { echo "Avada Builder is not active.\n"; exit( 1 ); }
EMCP_Tools_Bootstrap::load_mcp_surface();
$pick = static fn( $v ) => 'avada';
add_filter( 'pre_option_emcp_tools_page_builder', $pick );
add_filter( 'pre_option_emcp_tools_disabled_tools', static fn() => array() );
$fails = 0;
$check = static function ( string $label, bool $ok ) use ( &$fails ) { $fails += $ok ? 0 : 1; echo $ok ? 'ok   ' : 'FAIL ', $label, "\n"; };
$avada = new EMCP_Tools_Avada_Integration();
if ( ! EMCP_Tools_Page_Builders::enabled( 'avada' ) ) { echo "Select Avada as the page builder first.\n"; exit( 1 ); }
$code    = '[fusion_code]sample[/fusion_code]';
$page    = static fn( $title ) => '[fusion_builder_container type="flex" old_setting="a\\b"][fusion_builder_row][fusion_builder_column type="1_1" type="1_1"][fusion_title size="1" dynamic_params="sample"]' . $title . "[/fusion_title]\n" . '[fusion_global id="1059"][fusion_text]See [gallery ids="1"][/fusion_text]' . $code . '[/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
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
	$r = $run( 'update-element', array( 'element_id' => 5, 'properties' => array( 'attributes' => array( 'dynamic_params' => 'other' ) ) ) );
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
	// An administrator who created nothing still sees everybody's templates.
	$other = wp_insert_post( array( 'post_type' => 'fusion_tb_section', 'post_status' => 'draft', 'post_title' => 'EMCP Avada smoke section', 'post_author' => 0 ) );
	$items = $avada->execute( 'list-templates', array( 'per_page' => 100 ) );
	$check( 'templates of another author are listed', ! is_wp_error( $items ) && (int) get_post_field( 'post_author', $other ) !== get_current_user_id() && in_array( $other, array_column( $items['items'], 'post_id' ), true ) );
	$done = 0;
	foreach ( empty( $args[0] ) ? array() : glob( $args[0] . '/*.txt' ) as $file ) {
		$was = file_get_contents( $file );
		wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $was ) ) );
		$was  = $content();
		$tree = EMCP_Tools_Avada_Tree::parse( $was, $source );
		$leaf = null;
		$walk = static function ( $n ) use ( &$walk, &$leaf ) { if ( ! $leaf && in_array( $n['data']['type'], array( 'fusion_title', 'fusion_text', 'fusion_button' ), true ) ) { $leaf = $n['id']; } array_map( $walk, $n['children'] ); };
		if ( ! is_wp_error( $tree ) ) { $walk( $tree['root'] ); }
		if ( ! $leaf ) { echo '     ', basename( $file ), ': ', is_wp_error( $tree ) ? $tree->get_error_message() : 'no title, text or button', "\n"; continue; }
		$r    = $run( 'update-element', array( 'element_id' => $leaf, 'properties' => array( 'content' => 'EMCP smoke' ) ) );
		$node = $source['nodes'][ $leaf ];
		// Offset of the element: everything before it, serialized by hand from the original.
		$now  = $content();
		$head = strspn( $was ^ $now, "\0" );
		$tail = strspn( strrev( $was ) ^ strrev( $now ), "\0" );
		$new  = $node['open'] . 'EMCP smoke' . $node['close'];
		$ok   = ! is_wp_error( $r ) && strlen( $now ) === strlen( $was ) - strlen( $node['content'] ) + 10 && str_contains( $now, $new ) && $head + $tail + max( strlen( $node['content'] ), 10 ) >= min( strlen( $was ), strlen( $now ) );
		$done += $ok ? 1 : 0;
		if ( ! $ok ) { $check( basename( $file ) . ( is_wp_error( $r ) ? ': ' . $r->get_error_message() : ': something else changed' ), false ); }
	}
	if ( ! empty( $args[0] ) ) { $check( "$done real pages edited, nothing else changed", $done > 0 ); }
} finally {
	if ( ! empty( $other ) ) { wp_delete_post( $other, true ); }
	wp_delete_post( $id, true );
}
echo 'Avada Builder ', FUSION_BUILDER_VERSION, ': ', $fails ? "$fails failed\n" : "all passed\n";
exit( $fails ? 1 : 0 );
