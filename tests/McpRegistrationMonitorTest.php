<?php
/**
 * #227: the MCP Adapter drops an ability it cannot turn into a tool and says
 * nothing, so a client sees a connected server with no tools. EMCP now keeps
 * those refusals.
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
}

require_once dirname( __DIR__ ) . '/includes/class-mcp-registration-monitor.php';
require_once dirname( __DIR__ ) . '/includes/attention/interface-attention-check.php';
require_once dirname( __DIR__ ) . '/includes/attention/class-attention-checks.php';

final class McpRegistrationMonitorTest extends TestCase {

	protected function setUp(): void {
		EMCP_Tools_MCP_Registration_Monitor::reset();
	}

	public function test_a_failed_tool_conversion_is_recorded(): void {
		EMCP_Tools_MCP_Registration_Monitor::record( 'Filter returned invalid MCP tool name: x y', array( 'McpTool::fromAbility::emcp-tools/list-pages' ) );
		$this->assertSame(
			array( array( 'ability' => 'emcp-tools/list-pages', 'message' => 'Filter returned invalid MCP tool name: x y' ) ),
			EMCP_Tools_MCP_Registration_Monitor::pending()
		);
	}

	public function test_a_missing_ability_is_recorded(): void {
		EMCP_Tools_MCP_Registration_Monitor::record( "WordPress ability 'a/b' does not exist.", array( 'RegisterAbilityAsMcpTool::a/b' ) );
		$this->assertSame( 'a/b', EMCP_Tools_MCP_Registration_Monitor::pending()[0]['ability'] );
	}

	public function test_other_adapter_messages_are_ignored(): void {
		EMCP_Tools_MCP_Registration_Monitor::record( 'Something else', array( 'HttpTransport::handle' ) );
		EMCP_Tools_MCP_Registration_Monitor::record( 'No context', array() );
		$this->assertSame( array(), EMCP_Tools_MCP_Registration_Monitor::pending() );
	}

	public function test_the_attention_item_follows_the_stored_result(): void {
		$none = new EMCP_Tools_Attention_Tool_Registration( array() );
		$this->assertFalse( $none->applies() );

		$some = new EMCP_Tools_Attention_Tool_Registration( array( 'requested' => 190, 'count' => 190, 'items' => array() ) );
		$this->assertTrue( $some->applies() );
		$this->assertSame( '190:190', $some->state() );
	}
}
