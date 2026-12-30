<?php
use PHPUnit\Framework\TestCase;

final class ReviewNoticeTest extends TestCase {
	private function scenario( string $mode ): void {
		$process = proc_open(
			array( PHP_BINARY, __DIR__ . '/fixtures/review-notice.php', $mode ),
			array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ),
			$pipes
		);
		$output = stream_get_contents( $pipes[1] );
		$error  = stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		$this->assertSame( 0, proc_close( $process ), $output . $error );
		$this->assertSame( 'PASS', trim( $output ), $error );
	}

	public function test_review_requires_personal_use_over_three_days_and_is_shown_only_once(): void {
		$this->scenario( 'free' );
	}

	public function test_pro_overlay_never_collects_review_state_or_prompts(): void {
		$this->scenario( 'pro' );
	}
}
