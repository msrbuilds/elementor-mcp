<?php
/** Isolated WordPress user-meta store, including conditional writes from a stale worker. */
define( 'ABSPATH', __DIR__ . '/' );
define( 'EMCP_TOOLS_DIR', __DIR__ . '/' );
require dirname( __DIR__, 2 ) . '/includes/class-activity-stats.php';

use EMCP_Tools_Activity_Stats as Stats;

function wp_cache_delete( $key, $group ) {}
function get_option( $key, $default ) { return $default; }
function update_option( $key, $value, $autoload ) {}
function get_current_user_id() { return $GLOBALS['actor']; }
function get_current_blog_id() { return $GLOBALS['site']; }
function get_user_meta( $user, $key, $single ) {
	return $GLOBALS['stale'] ?? $GLOBALS['meta'][ $user ][ $key ] ?? '';
}
function add_user_meta( $user, $key, $value, $unique ) {
	if ( $unique && isset( $GLOBALS['meta'][ $user ][ $key ] ) ) {
		return false;
	}
	$GLOBALS['meta'][ $user ][ $key ] = (string) $value;
	return true;
}
function update_user_meta( $user, $key, $value, $previous = '' ) {
	if ( '' !== $previous && $previous !== $GLOBALS['meta'][ $user ][ $key ] ) {
		return false;
	}
	return add_user_meta( $user, $key, $value, false );
}
function check_review( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

final class EMCP_Tools_Pro_Loader {
	public static function is_present(): bool {
		return 'pro' === $GLOBALS['argv'][1];
	}
}

$meta  = array();
$actor = 0;
$site  = 1;
$start = 1700000000;
$limit = $start + 3 * 86400;
$tool  = 'emcp-tools-list-post-types';
Stats::record( $tool, false, $start );
$actor = 3;
Stats::record( '', false, $start );
Stats::record( $tool, true, $start );
check_review( ! $meta, 'Anonymous, discovery and error requests must not count.' );
Stats::record( $tool, false, $start );
Stats::record( $tool, false, $limit - 1 );
Stats::record( $tool, false, $limit );
Stats::record( $tool, true, $limit + 1 );
Stats::record( '', false, $limit + 1 );
check_review( ! Stats::claim_review_notice( 'dashboard' ), 'Too soon or no second success.' );
Stats::record( $tool, false, $limit + 1 );

if ( 'pro' === $argv[1] ) {
	check_review( ! $meta, 'Pro must not record usage for reviews.' );
	$meta[3]['emcp_tools_review_1'] = 'ready';
	check_review( ! Stats::claim_review_notice( 'dashboard' ), 'Pro must ignore existing Free state.' );
	exit( 'PASS' );
}

$actor = 4;
check_review( ! Stats::claim_review_notice( 'dashboard' ), 'Another user.' );
$actor = 3;
$site  = 2;
check_review( ! Stats::claim_review_notice( 'dashboard' ), 'Another site.' );
$site = 1;
check_review( ! Stats::claim_review_notice( 'tools' ), 'Wrong tab.' );
check_review( Stats::claim_review_notice( 'dashboard' ), 'Expected the review prompt.' );
$stale = 'ready';
check_review( ! Stats::claim_review_notice( 'dashboard' ), 'Concurrent tab.' );
$stale = (string) $start;
Stats::record( $tool, false, $limit + 2 );
unset( $stale );
check_review( ! Stats::claim_review_notice( 'dashboard' ), 'A stale MCP process must not rearm the prompt.' );
echo 'PASS';
