<?php
/**
 * Other plugins' MCP abilities on EMCP's server (issue #224): which ones qualify.
 */

use PHPUnit\Framework\TestCase;

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once dirname( __DIR__ ) . '/includes/class-mcp-passthrough.php';

final class McpPassthroughTest extends TestCase {

	/** @dataProvider exposure */
	public function test_follows_the_adapter_exposure_rule( array $meta, bool $expected ): void {
		$this->assertSame( $expected, EMCP_Tools_MCP_Passthrough::is_public( $meta ) );
	}

	public static function exposure(): array {
		return array(
			'mcp.public true'                  => array( array( 'mcp' => array( 'public' => true ) ), true ),
			'mcp.public false'                 => array( array( 'mcp' => array( 'public' => false ) ), false ),
			'mcp.public wins over meta.public' => array( array( 'public' => true, 'mcp' => array( 'public' => false ) ), false ),
			'meta.public true alone'           => array( array( 'public' => true ), true ),
			'meta.public truthy string'        => array( array( 'public' => '1' ), false ),
			'nothing set'                      => array( array(), false ),
			'malformed mcp'                    => array( array( 'public' => true, 'mcp' => 'yes' ), false ),
			'mcp.public null inherits'         => array( array( 'public' => true, 'mcp' => array( 'public' => null ) ), true ),
		);
	}

	public function test_selects_flagged_abilities_of_other_plugins(): void {
		$public = array( 'mcp' => array( 'public' => true ) );
		$picked = EMCP_Tools_MCP_Passthrough::select(
			array(
				'fluent-cart/list-orders'        => $public,
				'fluent-cart/internal'           => array(),
				'emcp-tools/list-pages'          => $public,
				'mcp-adapter/execute-ability'    => $public,
				'elementor/enable-elementor'     => array( 'mcp' => array( 'public' => false ) ),
				'elementor/get-page-structure'   => $public,
				'uichemy/import'                 => array( 'public' => true ),
				'core/get-site-info'             => $public,
				'Bad Name/x'                     => $public,
				'no-namespace'                   => $public,
			),
			array( 'emcp-tools/list-pages', 'core/get-site-info' )
		);
		$this->assertSame( array( 'fluent-cart/list-orders', 'uichemy/import' ), $picked );
	}

	public function test_never_two_tools_with_the_same_mcp_name(): void {
		$public = array( 'mcp' => array( 'public' => true ) );
		$picked = EMCP_Tools_MCP_Passthrough::select(
			array(
				'shop/list-orders' => $public,
				'shop-list/orders' => $public,
				'emcp/tools-x'     => $public,
			),
			array( 'emcp-tools/x' )
		);
		$this->assertSame( array( 'shop/list-orders' ), $picked, 'shop-list/orders and emcp/tools-x clash with a tool name already taken' );
	}

	public function test_names_are_empty_while_the_setting_is_off(): void {
		$this->assertSame( array(), EMCP_Tools_MCP_Passthrough::names_for( false, array( 'a/b' ), array() ) );
		$this->assertSame( array( 'a/b' ), EMCP_Tools_MCP_Passthrough::names_for( true, array( 'a/b', 'a/c' ), array( 'a/c' ) ), 'switched-off abilities stay off' );
	}

	public function test_only_names_emcp_cloud_settings_accept(): void {
		$public = array( 'mcp' => array( 'public' => true ) );
		$long   = 'acme/' . str_repeat( 'a', 120 );
		$picked = EMCP_Tools_MCP_Passthrough::select(
			array(
				'acme/2fa-status' => $public,
				'3d/models'       => $public,
				$long             => $public,
				'acme/ok-1'       => $public,
			),
			array()
		);
		$this->assertSame( array( 'acme/ok-1' ), $picked, 'a switched-off name outside the Cloud settings pattern would make Cloud refuse the whole tool list' );
		$this->assertSame( array( 'acme/ok-1' ), EMCP_Tools_MCP_Passthrough::foreign_names( array( 'acme/ok-1', 'acme/2fa-status', $long, 'emcp-tools/x', 7 ) ) );
	}

	public function test_only_abilities_the_adapter_treats_as_tools(): void {
		$picked = EMCP_Tools_MCP_Passthrough::select(
			array(
				'acme/guide'  => array( 'mcp' => array( 'public' => true, 'type' => 'resource', 'uri' => 'acme://guide' ) ),
				'acme/prompt' => array( 'mcp' => array( 'public' => true, 'type' => 'prompt' ) ),
				'acme/tool'   => array( 'mcp' => array( 'public' => true, 'type' => 'tool' ) ),
				'acme/plain'  => array( 'mcp' => array( 'public' => true ) ),
				'acme/odd'    => array( 'mcp' => array( 'public' => true, 'type' => array( 'tool' ) ) ),
			),
			array()
		);
		$this->assertSame( array( 'acme/tool', 'acme/plain' ), $picked, 'resources and prompts are not tools' );
	}
}
