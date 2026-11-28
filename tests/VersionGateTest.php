<?php
use PHPUnit\Framework\TestCase;
require_once dirname( __DIR__ ) . '/includes/class-version-gate.php';

/** Plugin adapters accept later releases in the tested major series (#211). */
final class VersionGateTest extends TestCase {
	public static function cases(): array {
		return array(
			array( '4.10.3', '4.10.3', true ),
			array( '4.10.4', '4.10.3', true ),
			array( '4.10.4-beta1', '4.10.3', true ),
			array( '4.99', '4.10.3', true ),
			array( '3.3.9.3', '3.3.9.2', true ),
			array( '4.10.2', '4.10.3', false ),
			array( '5.0.0', '4.10.3', false ),
			array( '5.0.0-RC1', '4.10.3', false ),
			array( '', '4.10.3', false ),
			array( '2.4', '2.4.0', true ),
			array( '2.4.0', '2.4', true ),
			array( '2.3.9', '2.4.0', false ),
		);
	}

	/** @dataProvider cases */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'cases' )]
	public function test_accepts( string $version, string $tested, bool $expected ): void {
		$this->assertSame( $expected, EMCP_Tools_Version_Gate::accepts( $version, $tested ), $version . ' vs ' . $tested );
	}

	public function test_message_names_the_series(): void {
		$this->assertSame( 'WP Mail SMTP 4.10.3 or a later 4.x release is required.', EMCP_Tools_Version_Gate::message( 'WP Mail SMTP', '4.10.3' ) );
	}
}
