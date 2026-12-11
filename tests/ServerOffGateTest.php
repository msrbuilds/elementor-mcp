<?php
/**
 * Switching EMCP's server off, or a tool off, did not stop the tools running through
 * WordPress's own Abilities REST route, and tools that ship switched off were only
 * switched off once an admin page loaded (security report GHSA-x539).
 *
 * @package EMCP_Tools\Tests
 */

use PHPUnit\Framework\TestCase;

final class ServerOffGateTest extends TestCase {

	private function run_fixture( string $scenario ): array {
		$command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/fixtures/server-off-gate.php' ) . ' ' . escapeshellarg( $scenario );
		exec( $command, $output, $exit );
		$this->assertSame( 0, $exit, implode( "\n", $output ) );
		$result = json_decode( implode( "\n", $output ), true );
		$this->assertIsArray( $result, implode( "\n", $output ) );
		return $result;
	}

	public function test_server_off_refuses_the_core_route_for_emcp_tools_in_any_case(): void {
		$result = $this->run_fixture( 'off' );
		$this->assertSame( 'emcp_tools_server_off', $result['run'] );
		$this->assertSame( 'emcp_tools_server_off', $result['upper'] );
		$this->assertSame( 'emcp_tools_server_off', $result['encoded'] );
		$this->assertSame( 'allowed', $result['core'] );
		$this->assertSame( 'allowed', $result['other'] );
	}

	public function test_server_on_leaves_the_core_route_alone(): void {
		$result = $this->run_fixture( 'on' );
		$this->assertSame( 'allowed', $result['run'] );
	}

	public function test_tool_defaults_apply_once_after_an_update_outside_wp_admin(): void {
		$result = $this->run_fixture( 'on' );
		$this->assertSame( 1, $result['defaults'] );
		$this->assertSame( '9.9.9', $result['checked'] );
	}

	public function test_tool_defaults_are_not_rechecked_for_the_same_version(): void {
		$result = $this->run_fixture( 'checked' );
		$this->assertSame( 0, $result['defaults'] );
	}
}
