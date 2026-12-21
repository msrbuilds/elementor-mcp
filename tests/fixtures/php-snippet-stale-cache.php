<?php
/**
 * Standalone harness for #182: a persistent object cache that keeps serving an
 * empty meta array for a new snippet post, no matter how often the store asks
 * for it to be dropped (W3 Total Cache on Valkey). The database holds the right
 * values; the snippet store must read them from there, not from the cache.
 *
 * Runs in its own process because it defines its own WordPress stubs and a
 * small `wpdb` double that answers the store's meta query from the rows.
 *
 * @package EMCP_Tools\Tests
 */

define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
define( 'WP_CONTENT_DIR', sys_get_temp_dir() . '/emcp-snippet-stale-' . getmypid() );
define( 'OBJECT', 'OBJECT' );
define( 'ARRAY_A', 'ARRAY_A' );

$GLOBALS['_posts']   = array();  // post_id => post object.
$GLOBALS['_rows']    = array();  // The database: list of [meta_id, post_id, meta_key, meta_value].
$GLOBALS['_cache']   = array();  // The stale object cache: post_id => key => values.
$GLOBALS['_next_id'] = 900;
$GLOBALS['_meta_id'] = 0;
$GLOBALS['_queries'] = 0;
$GLOBALS['_cleaned'] = array();

class WP_Error {
	public function __construct( private string $code = '', private string $message = '', private $data = null ) {}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}
class WP_Post {
	public $ID; public $post_type; public $post_status; public $post_title; public $post_modified = '2026-11-13 10:00:00';
}
class WP_Query {
	public $posts = array();
	public function __construct( array $args ) {
		foreach ( $GLOBALS['_posts'] as $post ) {
			if ( $post->post_type !== $args['post_type'] ) {
				continue;
			}
			if ( 'any' !== $args['post_status'] && $post->post_status !== $args['post_status'] ) {
				continue;
			}
			$this->posts[] = ( isset( $args['fields'] ) && 'ids' === $args['fields'] ) ? $post->ID : $post;
		}
	}
}

/** Answers the store's meta query from $GLOBALS['_rows']. */
class wpdb {
	public $postmeta = 'wp_postmeta';
	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		return 'FAKE:' . json_encode( array( 'q' => $query, 'a' => $args ) );
	}
	public function get_results( $prepared, $output = OBJECT ) {
		$GLOBALS['_queries']++;
		check( ! isset( $GLOBALS['_seen'][ $prepared ] ), 'the same SQL text was sent twice: a query cache would answer the second one' );
		$GLOBALS['_seen'][ $prepared ] = true;
		$req = json_decode( substr( $prepared, 5 ), true );
		check( false !== strpos( $req['q'], 'wp_postmeta' ), 'query does not name the postmeta table' );
		check( false !== stripos( $req['q'], 'ORDER BY meta_id' ), 'query is not ordered by meta_id' );
		$ids  = array_values( array_filter( $req['a'], 'is_int' ) );
		$keys = array_values( array_filter( $req['a'], 'is_string' ) );
		$out  = array();
		foreach ( $GLOBALS['_rows'] as $row ) {
			if ( in_array( $row[1], $ids, true ) && in_array( $row[2], $keys, true ) ) {
				$r   = array( 'meta_id' => (string) $row[0], 'post_id' => (string) $row[1], 'meta_key' => $row[2], 'meta_value' => $row[3] );
				$out[] = ARRAY_A === $output ? $r : (object) $r;
			}
		}
		return $out;
	}
	public function update( $table, $data, $where ) {
		if ( ! empty( $GLOBALS['_db_refuses'] ) ) {
			return false;
		}
		foreach ( $GLOBALS['_rows'] as $i => $row ) {
			if ( $row[0] === (int) $where['meta_id'] ) {
				$GLOBALS['_rows'][ $i ][3] = (string) $data['meta_value'];
			}
		}
		return 1;
	}
	public function delete( $table, $where ) {
		foreach ( $GLOBALS['_rows'] as $i => $row ) {
			if ( $row[0] === (int) $where['meta_id'] ) {
				unset( $GLOBALS['_rows'][ $i ] );
			}
		}
		return 1;
	}
}
$GLOBALS['wpdb'] = new wpdb();

function check( $condition, $message ) { if ( ! $condition ) { fwrite( STDERR, $message . "\n" ); exit( 1 ); } }
function __( $s, $domain = '' ) { return $s; }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_slash( $v ) { return is_array( $v ) ? array_map( 'wp_slash', $v ) : addslashes( (string) $v ); }
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : stripslashes( (string) $v ); }
function maybe_unserialize( $v ) { return is_string( $v ) && ( 'b:0;' === $v || false !== @unserialize( $v ) ) ? unserialize( $v ) : $v; }
function is_serialized( $v ) { return is_string( $v ) && ( 'b:0;' === $v || false !== @unserialize( $v, array( 'allowed_classes' => false ) ) ); }
// Like core: a text that already looks serialized is serialized once more.
function maybe_serialize( $v ) { return is_array( $v ) || is_object( $v ) || is_serialized( $v ) ? serialize( $v ) : $v; }
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function current_user_can( $cap ) { return true; }
function get_current_user_id() { return 1; }
function wp_mkdir_p( $dir ) { return is_dir( $dir ) || mkdir( $dir, 0777, true ); }
function apply_filters( $hook, $value, ...$rest ) { return $value; }
function add_filter( ...$a ) { return true; }
function wp_list_pluck( $list, $field ) { return array_map( static fn( $o ) => is_object( $o ) ? $o->$field : $o[ $field ], $list ); }

function wp_insert_post( array $data, $wp_error = false ) {
	$id                  = $GLOBALS['_next_id']++;
	$post                = new WP_Post();
	$post->ID            = $id;
	$post->post_type     = $data['post_type'];
	$post->post_status   = $data['post_status'];
	$post->post_title    = $data['post_title'];
	$GLOBALS['_posts'][ $id ] = $post;
	// The reporter's cache: primed empty right after the insert, and it stays.
	$GLOBALS['_cache'][ $id ] = array();
	return $id;
}
function wp_update_post( array $data ) {
	$post = $GLOBALS['_posts'][ $data['ID'] ] ?? null;
	if ( $post ) {
		foreach ( $data as $k => $v ) {
			if ( 'ID' !== $k ) {
				$post->$k = $v;
			}
		}
	}
	return $data['ID'];
}
function get_post( $id ) { return $GLOBALS['_posts'][ (int) $id ] ?? null; }
function get_post_status( $id ) { return isset( $GLOBALS['_posts'][ $id ] ) ? $GLOBALS['_posts'][ $id ]->post_status : false; }
function wp_delete_post( $id, $force = false ) { unset( $GLOBALS['_posts'][ $id ] ); return true; }
function clean_post_cache( $id ) { $GLOBALS['_cleaned'][] = is_object( $id ) ? (int) $id->ID : (int) $id; }

// Writes reach the database. The cache is never refreshed by them.
function update_post_meta( $post_id, $key, $value ) {
	$value = maybe_serialize( wp_unslash( $value ) );
	if ( ! empty( $GLOBALS['_db_refuses'] ) ) {
		return false;
	}
	foreach ( empty( $GLOBALS['_lookup_empty'] ) ? $GLOBALS['_rows'] : array() as $i => $row ) {
		if ( $row[1] === $post_id && $row[2] === $key ) {
			$GLOBALS['_rows'][ $i ][3] = (string) $value;
			return true;
		}
	}
	$GLOBALS['_rows'][] = array( ++$GLOBALS['_meta_id'], $post_id, $key, (string) $value );
	return true;
}
function add_post_meta( $post_id, $key, $value ) {
	if ( ! empty( $GLOBALS['_db_refuses'] ) ) {
		return false;
	}
	$GLOBALS['_rows'][] = array( ++$GLOBALS['_meta_id'], $post_id, $key, (string) maybe_serialize( wp_unslash( $value ) ) );
	return $GLOBALS['_meta_id'];
}
function stored_rows( $post_id, $key ) {
	return array_values( array_column( array_filter( $GLOBALS['_rows'], static fn( $r ) => $r[1] === $post_id && $r[2] === $key ), 3 ) );
}
function delete_post_meta( $post_id, $key ) {
	foreach ( empty( $GLOBALS['_lookup_empty'] ) ? $GLOBALS['_rows'] : array() as $i => $row ) {
		if ( $row[1] === $post_id && $row[2] === $key ) {
			unset( $GLOBALS['_rows'][ $i ] );
		}
	}
	return true;
}
// Reads come from the cache when it holds the post, as WordPress does.
function get_post_meta( $post_id, $key = '', $single = false ) {
	if ( array_key_exists( $post_id, $GLOBALS['_cache'] ) ) {
		$values = $GLOBALS['_cache'][ $post_id ][ $key ] ?? array();
	} else {
		$values = array();
		foreach ( $GLOBALS['_rows'] as $row ) {
			if ( $row[1] === $post_id && $row[2] === $key ) {
				$values[] = $row[3];
			}
		}
	}
	if ( $single ) {
		return $values ? maybe_unserialize( $values[0] ) : '';
	}
	return array_map( 'maybe_unserialize', $values );
}
// Deletes never reach the persistent cache.
function wp_cache_delete( ...$a ) { return true; }
function update_meta_cache( ...$a ) { return array(); }

require ABSPATH . 'includes/sandbox/class-sandbox-paths.php';
require ABSPATH . 'includes/class-php-snippet-validator.php';
if ( is_file( ABSPATH . 'includes/class-own-meta.php' ) ) {
	require ABSPATH . 'includes/class-own-meta.php';
}
require ABSPATH . 'includes/class-php-snippet-store.php';
require ABSPATH . 'includes/themer/php/class-themer-php-store.php';

// An older snippet, cached correctly long ago.
$old = wp_insert_post( array( 'post_type' => 'emcp_php_snippet', 'post_status' => 'draft', 'post_title' => 'Old' ) );
update_post_meta( $old, '_emcp_snippet_code', 'return;' );
update_post_meta( $old, '_emcp_snippet_context', 'hook' );
update_post_meta( $old, '_emcp_snippet_hook', 'wp_footer' );
update_post_meta( $old, '_emcp_snippet_priority', 5 );
$GLOBALS['_cache'][ $old ] = array(
	'_emcp_snippet_code'     => array( 'return;' ),
	'_emcp_snippet_context'  => array( 'hook' ),
	'_emcp_snippet_hook'     => array( 'wp_footer' ),
	'_emcp_snippet_priority' => array( '5' ),
);

// 1. Create answers the stored values.
$created = EMCP_Tools_PHP_Snippet_Store::create_draft(
	array( 'title' => 'New', 'code' => "return 'a\\\\b';", 'context' => 'hook', 'hook' => 'init', 'priority' => 10 )
);
check( is_array( $created ), 'create failed: ' . ( is_wp_error( $created ) ? $created->get_error_message() : '' ) );
$id = $created['snippet_id'];
check( 'hook' === $created['context'], 'create context: ' . $created['context'] );
check( 'init' === $created['hook'], 'create hook: ' . $created['hook'] );
check( 10 === $created['priority'], 'create priority: ' . var_export( $created['priority'], true ) );
check( "return 'a\\\\b';" === $created['code'], 'create code: ' . $created['code'] );
check( true === $created['validation']['valid'] && isset( $created['validation']['findings'] ), 'create validation: ' . json_encode( $created['validation'] ) );
check( in_array( $id, $GLOBALS['_cleaned'], true ), 'clean_post_cache was not called after the write' );

// 2. An update with only the priority keeps the stored code.
$updated = EMCP_Tools_PHP_Snippet_Store::update( $id, array( 'priority' => 20 ) );
check( is_array( $updated ), 'priority-only update failed: ' . ( is_wp_error( $updated ) ? $updated->get_error_message() : '' ) );
check( 20 === $updated['priority'], 'update priority: ' . var_export( $updated['priority'], true ) );
check( "return 'a\\\\b';" === $updated['code'], 'update lost the code: ' . $updated['code'] );
check( 'init' === $updated['hook'] && 'hook' === $updated['context'], 'update context/hook' );

// 3. A later list (separate call) shows both snippets with their stored values.
$listed = array();
foreach ( EMCP_Tools_PHP_Snippet_Store::list_snippets() as $row ) {
	$listed[ $row['snippet_id'] ] = $row;
}
check( isset( $listed[ $id ], $listed[ $old ] ), 'list is missing a snippet' );
check( 'hook' === $listed[ $id ]['context'] && 'init' === $listed[ $id ]['hook'] && 20 === $listed[ $id ]['priority'], 'list new: ' . json_encode( $listed[ $id ] ) );
check( 'wp_footer' === $listed[ $old ]['hook'] && 5 === $listed[ $old ]['priority'], 'list old: ' . json_encode( $listed[ $old ] ) );

$before = $GLOBALS['_queries'];
EMCP_Tools_PHP_Snippet_Store::list_snippets();
check( 1 === $GLOBALS['_queries'] - $before, 'list should read all snippet meta in one query, ran ' . ( $GLOBALS['_queries'] - $before ) );

// 4. get() on its own.
$got = EMCP_Tools_PHP_Snippet_Store::get( $id );
check( 20 === $got['priority'] && "return 'a\\\\b';" === $got['code'], 'get: ' . json_encode( $got ) );

// 5. A snippet whose code really is empty in the database still says so.
$empty = wp_insert_post( array( 'post_type' => 'emcp_php_snippet', 'post_status' => 'draft', 'post_title' => 'Empty' ) );
$res   = EMCP_Tools_PHP_Snippet_Store::update( $empty, array( 'priority' => 3 ) );
check( is_wp_error( $res ) && 'snippet_empty' === $res->get_error_code(), 'empty stored code: ' . ( is_wp_error( $res ) ? $res->get_error_code() : 'no error' ) );

// 6. #234: WordPress looks a row up before it updates it. When that lookup wrongly
// answers "no row", update_post_meta() adds a second one and delete_post_meta()
// deletes nothing. The store must end with one row holding the new value.
$code_key = '_emcp_snippet_code';
$dup      = EMCP_Tools_PHP_Snippet_Store::create_draft( array( 'title' => 'Dup', 'code' => "return 'v1';", 'context' => 'hook', 'hook' => 'init' ) )['snippet_id'];
$GLOBALS['_lookup_empty'] = true;
$res = EMCP_Tools_PHP_Snippet_Store::update( $dup, array( 'code' => "return 'v2\\\\n';", 'hook' => 'wp_head' ) );
check( is_array( $res ) && "return 'v2\\\\n';" === $res['code'] && 'wp_head' === $res['hook'], 'update answered the old values: ' . json_encode( $res ) );
check( array( "return 'v2\\\\n';" ) === stored_rows( $dup, $code_key ), 'rows after update: ' . json_encode( stored_rows( $dup, $code_key ) ) );
check( 1 === count( stored_rows( $dup, '_emcp_snippet_validation' ) ), 'validation rows were duplicated' );

// 7. A snippet that already holds two rows reads its latest code, and activates it.
$GLOBALS['_rows'][] = array( ++$GLOBALS['_meta_id'], $dup, $code_key, "return 'v3';" );
check( "return 'v3';" === EMCP_Tools_PHP_Snippet_Store::get( $dup )['code'], 'get should answer the latest row' );
$res = EMCP_Tools_PHP_Snippet_Store::set_status( $dup, 'active' );
check( is_array( $res ) && 'active' === $res['status'], 'activate' );
check( false !== strpos( (string) file_get_contents( EMCP_Tools_PHP_Snippet_Store::php_path( $dup ) ), "return 'v3';" ), 'activation compiled the old code' );
$res = EMCP_Tools_PHP_Snippet_Store::update( $dup, array( 'code' => "return 'v4';" ) );
check( array( "return 'v4';" ) === stored_rows( $dup, $code_key ), 'an update should leave one row' );
$hash = stored_rows( $dup, '_emcp_snippet_hash' );
check( array( hash( 'sha256', (string) file_get_contents( EMCP_Tools_PHP_Snippet_Store::php_path( $dup ) ) ) ) === $hash, 'recorded hash does not match the compiled file: ' . json_encode( $hash ) );
EMCP_Tools_PHP_Snippet_Store::set_status( $dup, 'draft' );
check( array() === stored_rows( $dup, '_emcp_snippet_hash' ), 'deactivation left the hash behind' );

// 8. A database that refuses the write is an error, never a success with the old code.
$GLOBALS['_db_refuses'] = true;
$res = EMCP_Tools_PHP_Snippet_Store::update( $dup, array( 'code' => "return 'v5';" ) );
check( is_wp_error( $res ) && 'not_saved' === $res->get_error_code(), 'refused write: ' . json_encode( $res ) );
$count = count( $GLOBALS['_posts'] );
$res   = EMCP_Tools_PHP_Snippet_Store::create_draft( array( 'code' => "return 'v6';" ) );
check( is_wp_error( $res ) && 'not_saved' === $res->get_error_code(), 'refused create: ' . json_encode( $res ) );
check( count( $GLOBALS['_posts'] ) === $count, 'a refused create left an empty draft' );
$GLOBALS['_db_refuses'] = false;

// 9. Theme PHP templates are stored the same way.
$tpl = EMCP_Tools_Themer_PHP_Store::create_draft( array( 'title' => 'T', 'code' => 'echo 1;', 'type' => 'header' ) );
check( is_array( $tpl ) && 'header' === $tpl['type'] && 'echo 1;' === $tpl['code'], 'template create: ' . json_encode( $tpl ) );
$tid = $tpl['template_id'];
check( true === EMCP_Tools_Themer_PHP_Store::ensure_compiled( $tid ), 'template compile' );
$tpl = EMCP_Tools_Themer_PHP_Store::update( $tid, array( 'code' => 'echo 2;', 'type' => 'footer' ) );
check( 'echo 2;' === $tpl['code'] && 'footer' === $tpl['type'] && true === $tpl['compiled'], 'template update: ' . json_encode( $tpl ) );
check( array( 'echo 2;' ) === stored_rows( $tid, '_emcp_theme_php_code' ), 'template rows were duplicated' );
check( false !== strpos( (string) file_get_contents( EMCP_Tools_Themer_PHP_Store::php_path( $tid ) ), 'echo 2;' ), 'template compiled the old code' );
$entry = EMCP_Tools_Themer_PHP_Store::read_manifest()[0] ?? array();
check( hash( 'sha256', (string) file_get_contents( EMCP_Tools_Themer_PHP_Store::php_path( $tid ) ) ) === ( $entry['hash'] ?? '' ), 'template manifest hash' );
EMCP_Tools_Themer_PHP_Store::decompile( $tid );
check( false === EMCP_Tools_Themer_PHP_Store::summary( $tid )['compiled'] && array() === EMCP_Tools_Themer_PHP_Store::read_manifest(), 'decompile left the hash behind' );
$GLOBALS['_db_refuses'] = true;
$res = EMCP_Tools_Themer_PHP_Store::update( $tid, array( 'code' => 'echo 3;' ) );
check( is_wp_error( $res ) && 'not_saved' === $res->get_error_code(), 'refused template write: ' . json_encode( $res ) );

$GLOBALS['_db_refuses'] = false;

// 10. A text that looks like serialized PHP comes back as that text, never as an
// object, whichever way it was stored.
foreach ( array( false, true ) as $empty_lookup ) {
	$GLOBALS['_lookup_empty'] = $empty_lookup;
	foreach ( array( 'before', 'O:8:"stdClass":0:{}', 'O:8:"stdClass":0:{}', 'a:0:{}', 'after' ) as $text ) {
		check( EMCP_Tools_Own_Meta::write( 5000, '_k', $text ), 'write refused: ' . $text );
		check( $text === ( EMCP_Tools_Own_Meta::read( array( 5000 ), array( '_k' ) )[5000]['_k'] ?? null ), 'serialized-looking text changed: ' . $text );
	}
}
$GLOBALS['_rows'][] = array( ++$GLOBALS['_meta_id'], 5001, '_k', 'O:8:"stdClass":0:{}' );
check( ! ( EMCP_Tools_Own_Meta::read( array( 5001 ), array( '_k' ) )[5001]['_k'] instanceof stdClass ), 'a stored object was created' );

echo "PASS\n";
