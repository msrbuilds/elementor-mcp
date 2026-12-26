<?php
/**
 * tests/support/run-parallel.php must never report a pass it did not see.
 */
final class ParallelRunnerTest extends \PHPUnit\Framework\TestCase {
	private $dir;

	protected function setUp(): void {
		$this->dir = sys_get_temp_dir() . '/emcp-runner-' . bin2hex( random_bytes( 4 ) );
		mkdir( $this->dir );
		file_put_contents( $this->dir . '/phpunit.xml', '<phpunit><testsuites><testsuite name="t"><directory>.</directory></testsuite></testsuites></phpunit>' );
		$this->add( 'One', '$this->assertTrue( true );' );
	}

	protected function tearDown(): void {
		array_map( 'unlink', glob( $this->dir . '/*' ) );
		rmdir( $this->dir );
	}

	private function add( string $name, string $body ): void {
		file_put_contents( "{$this->dir}/{$name}Test.php", "<?php final class {$name}Test extends \\PHPUnit\\Framework\\TestCase { public function test_it(): void { $body } }" );
	}

	/** @return array{0:int,1:string} Exit code and output. */
	private function run_runner(): array {
		$env = array_merge( getenv(), array( 'EMCP_PHPUNIT' => dirname( ( new ReflectionClass( \PHPUnit\Framework\TestCase::class ) )->getFileName(), 3 ) . '/phpunit' ) );
		$out = $this->dir . '/out.txt';
		$p   = proc_open( array( PHP_BINARY, __DIR__ . '/support/run-parallel.php', '--jobs=2', $this->dir . '/phpunit.xml' ), array( 1 => array( 'file', $out, 'w' ), 2 => array( 'file', $out, 'a' ) ), $pipes, null, $env );
		$code = proc_close( $p );
		return array( $code, (string) file_get_contents( $out ) );
	}

	public function test_a_passing_suite_passes_with_its_counts(): void {
		$this->add( 'Two', '$this->markTestSkipped();' );
		list( $code, $out ) = $this->run_runner();
		$this->assertSame( 0, $code, $out );
		$this->assertStringContainsString( 'Tests: 2, Assertions: 1, Skipped: 1.', $out );
	}

	/** @dataProvider broken */
	public function test_a_broken_test_fails_the_run( string $body, string $message ): void {
		$this->add( 'Two', $body );
		list( $code, $out ) = $this->run_runner();
		$this->assertSame( 1, $code, $out );
		$this->assertStringContainsString( $message, $out );
	}

	public static function broken(): array {
		return array(
			'failure'               => array( '$this->fail( "told you" );', 'told you' ),
			'process ends with 0'   => array( 'exit( 0 );', 'PHPUnit lists 2 tests but the chunks ran 1.' ),
			'fatal error'           => array( 'eval( "class ParallelRunnerFatal implements Nowhere {}" );', 'Nowhere' ),
		);
	}
}
