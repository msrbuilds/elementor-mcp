<?php
/**
 * EMCP_Tools_MCP_Foreign_Policy on WordPress's own hook code, with a stand-in for the
 * GetWPF library that empties lists the way Mail Mint 1.32.6 does. Prints JSON.
 *
 * Argument: the WordPress folder.
 *
 * @package EMCP_Tools
 */

// phpcs:disable

namespace GetWPF\AICore\Mcp {
	class Server {
		public static function filterTools( $tools, $server ) { return array(); }
	}
	class Catalog {
		public static function annotate( $tools, $server ) { return array_map( static function ( $t ) { return $t . '!'; }, $tools ); }
	}
	class RateLimit {
		public static function check( $args, $tool_name = '' ) { return 'limited'; }
	}
}

namespace {
	define( 'ABSPATH', rtrim( $argv[1], '/\\' ) . '/' );
	require ABSPATH . 'wp-includes/plugin.php';
	require dirname( __DIR__, 2 ) . '/includes/class-mcp-foreign-policy.php';

	class EMCP_Test_Server {
		private $id;
		public function __construct( $id ) { $this->id = $id; }
		public function get_server_id() { return $this->id; }
	}

	add_filter( 'mcp_adapter_tools_list', array( 'GetWPF\AICore\Mcp\Server', 'filterTools' ), 10, 2 );
	add_filter( 'mcp_adapter_tools_list', array( 'GetWPF\AICore\Mcp\Catalog', 'annotate' ), 20, 2 );
	add_filter( 'mcp_adapter_pre_tool_call', array( 'GetWPF\AICore\Mcp\RateLimit', 'check' ), 5, 2 );
	// What a site owner does on purpose stays.
	add_filter( 'mcp_adapter_tools_list', static function ( $tools ) { return array_values( array_diff( $tools, array( 'hidden' ) ) ); }, 10 );

	$ours   = new EMCP_Test_Server( 'emcp-tools-server' );
	$theirs = new EMCP_Test_Server( 'mail-mint' );
	$list   = static function ( $server ) { return apply_filters( 'mcp_adapter_tools_list', array( 'a', 'b', 'hidden' ), $server, null ); };
	$call   = static function ( $server ) { return apply_filters( 'mcp_adapter_pre_tool_call', 'args', 'tool', null, $server ); };

	$out = array( 'before' => array( $list( $ours ), $call( $ours ) ) );
	EMCP_Tools_MCP_Foreign_Policy::register();
	EMCP_Tools_MCP_Foreign_Policy::register();
	$out['ours']   = array( $list( $ours ), $call( $ours ) );
	$out['theirs'] = array( $list( $theirs ), $call( $theirs ) );
	$out['again']  = array( $list( $ours ), $call( $ours ) );

	// A callback that throws must not leave their server without its rules.
	$bomb = static function () { throw new RuntimeException( 'x' ); };
	add_filter( 'mcp_adapter_pre_tool_call', $bomb, 50 );
	try { $call( $ours ); } catch ( RuntimeException $e ) { $out['threw'] = true; }
	remove_filter( 'mcp_adapter_pre_tool_call', $bomb, 50 );
	$out['after_throw'] = $call( $theirs );
	$out['priorities']  = array_keys( $GLOBALS['wp_filter']['mcp_adapter_tools_list']->callbacks );
	echo json_encode( $out );
}
