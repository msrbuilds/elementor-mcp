<?php
/**
 * Live check of find-broken-links for links Elementor stores as a post ID.
 *
 * Needs a disposable site with Elementor, Elementor Pro and Premium Addons:
 *   wp eval-file tests/support/verify-elementor-id-links.php setup --user=1
 *   ... then `check` (WP-CLI) and find-broken-links over MCP, then `cleanup`.
 *
 * @package EMCP_Tools
 */

// phpcs:disable

$phase = $args[0] ?? 'check';
if ( 'cleanup' === $phase ) {
	foreach ( (array) get_option( 'emcp_idlinks_ids', array() ) as $id ) { wp_delete_post( $id, true ); }
	delete_option( 'emcp_idlinks_ids' );
	delete_option( 'emcp_idlinks_page' );
	WP_CLI::success( 'cleaned' );
	return;
}
if ( 'setup' === $phase ) {
	$make    = static function ( $title, $status, $type = 'post' ) { return (int) wp_insert_post( array( 'post_title' => $title, 'post_status' => $status, 'post_type' => $type, 'post_content' => 'x' ) ); };
	$public  = $make( 'ID links public', 'publish' );
	$pending = $make( 'ID links pending', 'pending' );
	$draft   = $make( 'ID links draft', 'draft' );
	$page    = $make( 'ID links page', 'publish', 'page' );
	$gone    = $make( 'ID links gone', 'publish' );
	wp_delete_post( $gone, true );
	$tag = static function ( $id ) { return '[elementor-tag id="a1b2c3d" name="internal-url" settings="' . rawurlencode( wp_json_encode( array( 'type' => 'post', 'post_id' => (string) $id ) ) ) . '"]'; };
	$w   = static function ( $id, $type, $s ) { return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $s, 'elements' => array() ); };
	$atom = static function ( $id ) { return array( 'link' => array( '$$type' => 'link', 'value' => array( 'destination' => array( '$$type' => 'query', 'value' => array( 'id' => array( '$$type' => 'number', 'value' => $id ), 'label' => array( '$$type' => 'string', 'value' => 'x' ) ) ), 'tag' => array( '$$type' => 'string', 'value' => 'a' ) ) ) ); };
	$row = static function ( $s ) { return $s + array( '_id' => substr( md5( wp_json_encode( $s ) ), 0, 7 ), 'list_title' => 'Item', 'show_list_link' => 'yes' ); };
	$tree = array( array( 'id' => 'c0c0c0c', 'elType' => 'container', 'settings' => array(), 'elements' => array(
		$w( 'aa00001', 'premium-icon-list', array( 'list' => array(
			$row( array( 'link_select' => 'existing_page', 'existing_page' => (string) $pending ) ),
			$row( array( 'link_select' => 'existing_page', 'existing_page' => (string) $public ) ),
			$row( array( 'link_select' => 'url', 'link' => array( 'url' => 'https://example.com' ), 'existing_page' => (string) $draft ) ),
			array( '_id' => 'nolink1', 'list_title' => 'No link', 'show_list_link' => '', 'link_select' => 'existing_page', 'existing_page' => (string) $draft ),
		) ) ),
		$w( 'aa00002', 'premium-addon-button', array( 'premium_button_link_selection' => 'link', 'premium_button_existing_link' => (string) $gone ) ),
		$w( 'aa00003', 'button', array( 'text' => 'Dynamic', '__dynamic__' => array( 'link' => $tag( $draft ) ) ) ),
		$w( 'aa00004', 'button', array( 'text' => 'Fine', '__dynamic__' => array( 'link' => $tag( $public ) ) ) ),
		$w( 'aa00005', 'e-button', $atom( $pending ) ),
		$w( 'aa00006', 'e-button', $atom( $public ) ),
	) ) );
	update_post_meta( $page, '_elementor_edit_mode', 'builder' );
	update_post_meta( $page, '_elementor_template_type', 'wp-page' );
	update_post_meta( $page, '_elementor_version', ELEMENTOR_VERSION );
	update_post_meta( $page, '_elementor_data', wp_slash( wp_json_encode( $tree ) ) );
	update_option( 'emcp_idlinks_ids', array( $public, $pending, $draft, $page ) );
	update_option( 'emcp_idlinks_page', $page );
	// The repeater's own name differs between Premium Addons versions: use the one that is registered.
	$widget = \Elementor\Plugin::$instance->elements_manager->create_element_instance( $tree[0]['elements'][0] );
	$names  = array_keys( array_filter( $widget->get_controls(), static function ( $c ) { return ! empty( $c['fields'] ) && false !== strpos( wp_json_encode( $c['fields'] ), 'existing_page' ); } ) );
	if ( $names && 'list' !== $names[0] ) {
		$tree[0]['elements'][0]['settings'][ $names[0] ] = $tree[0]['elements'][0]['settings']['list'];
		unset( $tree[0]['elements'][0]['settings']['list'] );
		update_post_meta( $page, '_elementor_data', wp_slash( wp_json_encode( $tree ) ) );
	}
	WP_CLI::success( "page $page public $public pending $pending draft $draft gone $gone" );
	return;
}
wp_set_current_user( 1 );
$start = memory_get_peak_usage();
$r     = wp_get_ability( 'emcp-tools/find-broken-links' )->execute( array( 'max_posts' => 500 ) );
foreach ( $r['findings'] as $f ) {
	echo implode( ' | ', array( $f['post_id'], $f['element_id'] ?? '-', $f['widget'] ?? '-', $f['setting'] ?? '-', $f['href'], $f['kind'], $f['suggestion'] ) ), "\n";
}
echo 'scanned ', $r['scanned'], ', findings ', count( $r['findings'] ), ', unverified ', $r['unverified_count'], ', memory +', round( ( memory_get_peak_usage() - $start ) / 1048576, 1 ), " MB\n";
