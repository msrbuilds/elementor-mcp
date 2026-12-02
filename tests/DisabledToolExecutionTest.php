<?php
/**
 * A tool switched off on the Tools screen must not run by any route (security report
 * 2026-12-02, finding 3): the core Abilities REST endpoint ran a disabled tool because
 * only the MCP tool list and call-tool read the disabled list.
 *
 * @package EMCP_Tools\Tests
 */

namespace EMCP_Tools\Tests;

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/class-schema-compat.php';

/** Exposes the protected wrapper for the test. */
final class Disabled_Tool_Compat extends \EMCP_Tools_Schema_Compat {
	public static function wrap( callable $cb, string $name, bool $readonly ): callable {
		return self::wrap_execute_callback( $cb, $name, $readonly, null );
	}
}

final class DisabledToolExecutionTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['emcp_test']['options']['emcp_tools_disabled_tools'] = array();
	}

	protected function tearDown(): void {
		unset( $GLOBALS['emcp_test']['options']['emcp_tools_disabled_tools'] );
	}

	private static function tool( string $name, bool $readonly, int &$ran ): callable {
		return Disabled_Tool_Compat::wrap(
			static function () use ( &$ran ) {
				++$ran;
				return array( 'ok' => true );
			},
			$name,
			$readonly
		);
	}

	public function test_an_enabled_tool_runs(): void {
		$ran = 0;
		$fn  = self::tool( 'emcp-tools/write-file', false, $ran );
		$this->assertSame( array( 'ok' => true ), $fn( array() ) );
		$this->assertSame( 1, $ran );
	}

	public function test_a_disabled_write_tool_is_refused_without_running(): void {
		$GLOBALS['emcp_test']['options']['emcp_tools_disabled_tools'] = array( 'emcp-tools/write-file' );
		$ran = 0;
		$res = self::tool( 'emcp-tools/write-file', false, $ran )( array() );
		$this->assertInstanceOf( \WP_Error::class, $res );
		$this->assertSame( 'tool_disabled', $res->get_error_code() );
		$this->assertSame( 0, $ran );
	}

	public function test_a_disabled_read_tool_is_refused_too(): void {
		$GLOBALS['emcp_test']['options']['emcp_tools_disabled_tools'] = array( 'emcp-tools/search-access-log' );
		$ran = 0;
		$res = self::tool( 'emcp-tools/search-access-log', true, $ran )( array() );
		$this->assertInstanceOf( \WP_Error::class, $res );
		$this->assertSame( 0, $ran );
	}

	public function test_a_malformed_disabled_option_disables_nothing(): void {
		$GLOBALS['emcp_test']['options']['emcp_tools_disabled_tools'] = 'emcp-tools/write-file';
		$ran = 0;
		self::tool( 'emcp-tools/write-file', false, $ran )( array() );
		$this->assertSame( 1, $ran );
	}
}
