<?php
/**
 * Which REST requests load EMCP's backend and tool surface, and which create
 * its MCP server. Any /wp-json/ request used to load everything: about 0.3 s
 * and 48 MB on each of the Elementor editor's ~30 REST calls (support ticket,
 * Hostinger, HTTP 508 while the editor opened).
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/class-request-scope.php';

final class RequestScopeTest extends TestCase {

	/** @dataProvider routes */
	public function test_route_from_the_request( string $uri, ?string $query, ?string $expected ): void {
		$this->assertSame( $expected, EMCP_Tools_Request_Scope::route_from( $uri, $query, 'wp-json' ) );
	}

	public static function routes(): array {
		return array(
			'pretty permalink'       => array( '/wp-json/wp/v2/types?_fields=name', null, '/wp/v2/types' ),
			'subfolder install'      => array( '/blog/wp-json/mcp/emcp-tools-server', null, '/mcp/emcp-tools-server' ),
			'index'                  => array( '/wp-json/', null, '/' ),
			'index without slash'    => array( '/wp-json', null, '/' ),
			'plain permalinks'       => array( '/index.php?rest_route=/emcp-tools/v1/admin/tools', '/emcp-tools/v1/admin/tools', '/emcp-tools/v1/admin/tools' ),
			'rest_route wins'        => array( '/wp-json/wp/v2/posts', '/mcp/emcp-tools-server', '/mcp/emcp-tools-server' ),
			'rest_route no slash'    => array( '/', 'wp-abilities/v1/abilities', '/wp-abilities/v1/abilities' ),
			'not a REST request'     => array( '/about-us/', null, null ),
			'prefix only in a query' => array( '/page/?x=/wp-json/mcp/', null, null ),
		);
	}

	public function test_a_custom_rest_prefix(): void {
		$this->assertSame( '/mcp/emcp-tools-server', EMCP_Tools_Request_Scope::route_from( '/api/mcp/emcp-tools-server', null, 'api' ) );
		$this->assertNull( EMCP_Tools_Request_Scope::route_from( '/wp-json/mcp/emcp-tools-server', null, 'api' ) );
	}

	/** @dataProvider surface */
	public function test_which_routes_load_the_surface( ?string $route, bool $surface, bool $server ): void {
		$this->assertSame( $surface, EMCP_Tools_Request_Scope::route_needs_surface( $route ), 'surface' );
		$this->assertSame( $server, EMCP_Tools_Request_Scope::route_needs_server( $route ), 'server' );
	}

	public static function surface(): array {
		return array(
			'EMCP MCP server'         => array( '/mcp/emcp-tools-server', true, true ),
			'another MCP server'      => array( '/mcp/mcp-adapter-default-server', true, true ),
			'EMCP admin screens'      => array( '/emcp-tools/v1/admin/tools', true, false ),
			'EMCP OAuth'              => array( '/emcp-tools/oauth/v1/token', true, false ),
			'Abilities API'           => array( '/wp-abilities/v1/abilities', true, false ),
			'batch requests'          => array( '/batch/v1', true, false ),
			'case and no version'     => array( '/EMCP-Tools', true, false ),
			'core posts'              => array( '/wp/v2/posts', false, false ),
			'Elementor editor'        => array( '/elementor/v1/globals', false, false ),
			'Elementor own MCP'       => array( '/elementor/mcp', false, false ),
			'a lookalike namespace'   => array( '/emcp-tools-extra/v1', false, false ),
			'a lookalike MCP prefix'  => array( '/mcpx/v1', false, false ),
			'index'                   => array( '/', false, false ),
			'unknown route: load all' => array( null, true, true ),
		);
	}

	public function test_abilities_register_on_other_routes_only_when_a_plugin_asks(): void {
		$this->assertTrue( EMCP_Tools_Request_Scope::skips_abilities_for( true, '/elementor/v1/globals', false ), 'Elementor 4.4 creates its MCP server on every REST call, which starts the registry' );
		$this->assertFalse( EMCP_Tools_Request_Scope::skips_abilities_for( true, '/elementor/v1/globals', true ), 'the emcp_tools_rest_needs_abilities filter opts a route in' );
		$this->assertFalse( EMCP_Tools_Request_Scope::skips_abilities_for( true, '/mcp/mcp-adapter-default-server', false ) );
		$this->assertFalse( EMCP_Tools_Request_Scope::skips_abilities_for( true, '/wp-abilities/v1/abilities', false ) );
		$this->assertFalse( EMCP_Tools_Request_Scope::skips_abilities_for( true, null, false ), 'unknown route: register' );
		$this->assertFalse( EMCP_Tools_Request_Scope::skips_abilities_for( false, '/elementor/v1/globals', false ), 'not a REST request: register' );
	}
}
