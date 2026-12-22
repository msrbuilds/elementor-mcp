<?php
/** #227: tools the MCP Adapter leaves out, or another plugin removes from the list. */

use PHPUnit\Framework\TestCase;

final class McpRegistrationMonitorTest extends TestCase {

	/** Each scenario runs in its own process, because the public suite has no WordPress stubs. */
	private function run_scenario( string $name ): array {
		$out = shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/fixtures/mcp-registration-monitor.php' ) . ' ' . escapeshellarg( $name ) );
		$got = json_decode( (string) $out, true );
		$this->assertIsArray( $got, (string) $out );
		return $got;
	}

	public function test_both_message_formats_of_the_adapter_count_once_per_tool(): void {
		$got = $this->run_scenario( 'broken' );
		$this->assertSame( array( 'count' => 3, 'items' => array( 'emcp-tools/a' => 'bad name', 'x/gone' => 'no ability', 'emcp-tools-b' => 'bad schema' ) ), $got['stored'] );
		$this->assertStringStartsWith( '3 tools may be missing', $got['item']['title'] );
		$this->assertStringContainsString( 'First reason: bad name', $got['item']['body'] );
	}

	public function test_a_clean_run_removes_the_note_and_writes_nothing_twice(): void {
		$got = $this->run_scenario( 'recovered' );
		$this->assertSame( array(), $got['stored'] );
		$this->assertFalse( $got['applies'] );
		$this->assertSame( 2, $got['writes'], 'one write and one delete' );
	}

	public function test_a_wp_cli_command_leaves_the_note_alone(): void {
		$got = $this->run_scenario( 'cli-keeps' );
		$this->assertSame( array( 1, 0 ), array( $got['stored']['count'], $got['writes'] ) );
	}

	public function test_an_emptied_list_is_noted_for_administrators_only(): void {
		$got = $this->run_scenario( 'emptied' );
		$this->assertSame( array( 'emptied' => true ), $got['stored'] );
		$this->assertStringContainsString( 'empty tool list', $got['item']['title'] );
		$this->assertSame( array(), $this->run_scenario( 'emptied-other-user' )['stored'] );
		$this->assertSame( array(), $this->run_scenario( 'emptied-other-server' )['stored'] );
		$this->assertSame( array(), $this->run_scenario( 'refilled' )['stored'] );
	}
}
