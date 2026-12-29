<?php
/**
 * Live check of the three stored-settings tools. Disposable site only, never connected to EMCP Cloud:
 *
 *   wp --user=1 eval-file tests/support/smoke-cloud-config-tools.php connect
 *   wp --user=1 eval-file tests/support/smoke-cloud-config-tools.php
 *
 * EMCP Cloud itself is a stand-in: no request leaves the site.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit; }
$check = static function ( bool $ok, string $what ): void {
	if ( ! $ok ) { WP_CLI::error( $what ); }
	WP_CLI::log( 'ok  ' . $what );
};
$off = static fn(): array => (array) get_option( 'emcp_tools_disabled_tools', array() );
$new = array( 'emcp-tools/cloud-config-read', 'emcp-tools/cloud-config-push', 'emcp-tools/cloud-settings-apply' );
$bundle = array( 'access_token' => 'smoke', 'refresh_token' => 'smoke', 'client_id' => 'smoke', 'access_expires_at' => time() + 3600 );

if ( 'connect' === ( $args[0] ?? '' ) ) {
	if ( EMCP_Tools_Cloud::is_connected() ) { WP_CLI::error( 'This site is connected to EMCP Cloud: use a disposable site.' ); }
	$check( array( $new[1], $new[2] ) === array_values( array_intersect( $new, $off() ) ), 'a new site starts with push and apply off, read on' );
	EMCP_Tools_Bootstrap::require_admin_classes();
	$admin = new EMCP_Tools_Admin();
	$admin->register_settings();
	update_option( 'emcp_tools_disabled_tools', array_merge( $off(), array( 'emcp-tools/list-posts' ) ) );
	$check( array( $new[1], $new[2] ) === array_values( array_intersect( $new, $off() ) ), 'a settings save before the site is connected keeps them off' );
	EMCP_Tools_Cloud::save_connection( $bundle );
	update_option( 'emcp_tools_active_modules', array_values( array_unique( array_merge( (array) get_option( 'emcp_tools_active_modules', array() ), array( 'cloud' ) ) ) ) );
	return;
}

$connection = EMCP_Tools_Cloud::get_connection();
$check( 'smoke' === ( $connection['access_token'] ?? '' ), 'the connection is this script\'s own' );
$cloud = array();
EMCP_Tools_Cloud_Http::set_transport( static function ( $url, $request ) use ( &$cloud ) {
	if ( str_contains( $url, '/me' ) ) { return array( 'code' => 200, 'json' => array( 'limits' => array( 'syncSettings' => true ) ) ); }
	if ( ! preg_match( '#/config/([a-z_]+)#', $url, $m ) ) { return array( 'code' => 500, 'json' => array() ); }
	if ( 'PUT' === $request['method'] ) {
		$cloud[ $m[1] ] = json_decode( $request['body'], true )['data'];
		return array( 'code' => 200, 'json' => array( 'ok' => true ) );
	}
	return isset( $cloud[ $m[1] ] ) ? array( 'code' => 200, 'json' => array( 'type' => $m[1], 'data' => $cloud[ $m[1] ], 'version' => 1 ) ) : array( 'code' => 404, 'json' => array( 'error' => 'not_found' ) );
} );
$run = static function ( string $tool, array $input = array() ) {
	$ability = wp_get_ability( 'emcp-tools/' . $tool );
	if ( ! $ability ) { WP_CLI::error( "$tool is not registered" ); }
	return $ability->execute( $input );
};
$code = static fn( $r ): string => is_wp_error( $r ) ? $r->get_error_code() : 'no error: ' . wp_json_encode( $r );

$check( null === wp_get_ability( 'emcp-tools/cloud-config-sync' ), 'the mixed tool is gone' );
$check( 'nothing_pushed' === $code( $run( 'cloud-config-read', array( 'type' => 'settings' ) ) ), 'read explains an empty Cloud' );
$check( is_wp_error( $run( 'cloud-config-push', array( 'type' => 'settings' ) ) ) && is_wp_error( $run( 'cloud-settings-apply' ) ) && array() === $cloud, 'push and apply do not run while switched off' );
update_option( 'emcp_tools_disabled_tools', array_values( array_diff( $off(), $new ) ) ); // The owner switches them on.
$check( 'data_not_accepted' === $code( $run( 'cloud-config-push', array( 'type' => 'settings', 'data' => array( 'a' => 1 ) ) ) ), 'push refuses data for settings' );
$check( 'data_required' === $code( $run( 'cloud-config-push', array( 'type' => 'brand_kit', 'data' => null ) ) ), 'push refuses a missing brand kit' );
$check( is_wp_error( $run( 'cloud-config-push', array( 'type' => 'other' ) ) ), 'push refuses an unknown type' );
$check( ! is_wp_error( $run( 'cloud-config-push', array( 'type' => 'brand_kit', 'data' => array( 'slug' => 'x' ) ) ) ), 'push stores a brand kit' );
$pushed = $run( 'cloud-config-push', array( 'type' => 'settings' ) );
$check( ! is_wp_error( $pushed ) && $pushed['pushed'] > 0, 'push stores the settings: ' . $code( $pushed ) );
$read = $run( 'cloud-config-read', array( 'type' => 'settings' ) );
$check( ! is_wp_error( $read ) && $off() === json_decode( $read['data'], true )['emcp_tools_disabled_tools'], 'read returns them' );

// The stored settings of a site that has everything on.
$before = $off();
$cloud['settings'] = wp_json_encode( array( 'emcp_tools_disabled_tools' => array( 'emcp-tools/get-post' ), 'emcp_tools_auto_enable_new_tools' => '1', '_meta' => array( 'site' => 'https://a.example', 'defaults_version' => 83 ) ) );
$pulls   = static fn(): array => array_values( array_filter( EMCP_Tools_Change_Log::all(), static fn( $e ) => 'settings-pull' === ( $e['action'] ?? '' ) ) );
$known   = count( $pulls() );
$applied = $run( 'cloud-settings-apply' );
$check( ! is_wp_error( $applied ), 'apply works without arguments' . ( is_wp_error( $applied ) ? ': ' . $applied->get_error_message() : '' ) );
$defaults = ( new EMCP_Tools_Admin() )->default_disabled_tool_slugs();
$check( array() === array_diff( array_intersect( $before, $defaults ), $off() ) && in_array( 'emcp-tools/write-file', $off(), true ), 'the ' . $applied['kept_off_count'] . ' things that ship off stay off' );
$check( ! in_array( 'emcp-tools/list-posts', $off(), true ) && in_array( 'emcp-tools/get-post', $off(), true ), 'an ordinary tool follows the stored list' );
$check( '1' !== (string) get_option( 'emcp_tools_auto_enable_new_tools', '0' ), 'new tools after updates stay off' );
$check( count( $pulls() ) === $known + 1, 'History has one new entry' );
$entry = $pulls()[ $known ];
$undo  = EMCP_Tools_Change_Log::rollback( (string) ( $entry['id'] ?? '' ) );
$check( ! is_wp_error( $undo ) && $before === $off(), 'History undoes it' );
$listed = ( new EMCP_Tools_Admin() )->get_all_tools();
$shown  = array_merge( array_keys( $listed['cloud']['tools'] ), array_keys( $listed['marketplace']['tools'] ) );
$slugs  = EMCP_Tools_Admin::cloud_tool_slugs();
sort( $shown ); sort( $slugs );
$check( $slugs === $shown, 'the Tools screen lists every Cloud tool' );
WP_CLI::success( 'All checks passed.' );
