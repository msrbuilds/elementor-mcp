<?php
/**
 * cloud-config-read, cloud-config-push and cloud-settings-apply, which replaced the mixed
 * cloud-config-sync tool. In a process of their own: the paid check caches its answer.
 *
 * @package EMCP_Tools
 */

use PHPUnit\Framework\TestCase;

final class CloudConfigToolsTest extends TestCase {

	/** @dataProvider plans */
	public function test_the_three_tools( string $plan ): void {
		$process = proc_open(
			array( PHP_BINARY, __DIR__ . '/fixtures/cloud-config-tools.php', $plan ),
			array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ),
			$pipes
		);
		fclose( $pipes[0] );
		$output = stream_get_contents( $pipes[1] );
		$error  = stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		$this->assertSame( 0, proc_close( $process ), $output . $error );
		$this->assertSame( "PASS\n", $output, $error );
	}

	public static function plans(): array {
		return array( 'paid' => array( 'paid' ), 'unpaid' => array( 'unpaid' ) );
	}
}
