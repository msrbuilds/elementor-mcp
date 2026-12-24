<?php
/** #227: Mail Mint's rules for its own tools must not reach EMCP's server. */

use PHPUnit\Framework\TestCase;

final class McpForeignPolicyTest extends TestCase {

	public function test_the_library_steps_aside_for_emcp_only(): void {
		$root = getenv( 'EMCP_WP_ROOT' ) ?: dirname( __DIR__, 4 );
		if ( ! is_file( $root . '/wp-includes/plugin.php' ) ) {
			$this->markTestSkipped( 'Needs a WordPress folder (EMCP_WP_ROOT).' );
		}
		$out = shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/fixtures/mcp-foreign-policy.php' ) . ' ' . escapeshellarg( $root ) );
		$got = json_decode( (string) $out, true );
		$this->assertIsArray( $got, (string) $out );

		$this->assertSame( array( array(), 'limited' ), $got['before'], 'the bug' );
		$this->assertSame( array( array( 'a', 'b' ), 'args' ), $got['ours'], 'no foreign rule, and the owner\'s own filter still works' );
		$this->assertSame( array( array(), 'limited' ), $got['theirs'], 'their server keeps its rules' );
		$this->assertSame( $got['ours'], $got['again'] );
		$this->assertTrue( $got['threw'] );
		$this->assertSame( 'limited', $got['after_throw'] );
		$this->assertContains( 10, $got['priorities'] );
		$this->assertContains( 20, $got['priorities'] );
	}
}
