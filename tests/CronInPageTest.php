<?php
/**
 * With ALTERNATE_WP_CRON, WordPress runs due cron events inside a visitor's
 * page view (spawn_cron() includes wp-cron.php there). A page view boots
 * without EMCP's backend, so the callbacks of its cron events (push worker,
 * scheduled backups, recovery) were missing and the events were dropped.
 * Such a page view must boot the full surface (3.23.3 pre-release review).
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/class-request-scope.php';

final class CronInPageTest extends TestCase {

	private const NOW = 1797600000;

	private function crons( int $first ): array {
		return array(
			$first          => array( 'emcp_tools_push_worker' => array( 'k' => array( 'schedule' => false, 'args' => array( 'x' ) ) ) ),
			self::NOW + 900 => array( 'wp_version_check' => array() ),
			'version'       => 2,
		);
	}

	public function test_a_due_event_with_alternate_cron_runs_in_the_page(): void {
		$this->assertTrue( EMCP_Tools_Request_Scope::cron_runs_in_page( true, false, $this->crons( self::NOW - 5 ), self::NOW, false ) );
	}

	public function test_an_event_coming_due_during_boot_counts(): void {
		$lookahead = EMCP_Tools_Request_Scope::CRON_LOOKAHEAD;
		$this->assertGreaterThanOrEqual( 20, $lookahead );
		$this->assertTrue( EMCP_Tools_Request_Scope::cron_runs_in_page( true, false, $this->crons( self::NOW + 20 ), self::NOW + $lookahead, false ) );
	}

	public function test_nothing_due_means_an_ordinary_page_view(): void {
		$this->assertFalse( EMCP_Tools_Request_Scope::cron_runs_in_page( true, false, $this->crons( self::NOW + 60 ), self::NOW, false ) );
	}

	public function test_without_alternate_cron_cron_runs_in_its_own_request(): void {
		$this->assertFalse( EMCP_Tools_Request_Scope::cron_runs_in_page( false, false, $this->crons( self::NOW - 5 ), self::NOW, false ) );
	}

	public function test_disabled_cron_never_runs_in_the_page(): void {
		$this->assertFalse( EMCP_Tools_Request_Scope::cron_runs_in_page( true, true, $this->crons( self::NOW - 5 ), self::NOW, false ) );
	}

	public function test_the_redirected_request_does_not_run_cron_again(): void {
		$this->assertFalse( EMCP_Tools_Request_Scope::cron_runs_in_page( true, false, $this->crons( self::NOW - 5 ), self::NOW, true ) );
	}

	public function test_an_empty_or_odd_cron_list_is_an_ordinary_page_view(): void {
		$this->assertFalse( EMCP_Tools_Request_Scope::cron_runs_in_page( true, false, array(), self::NOW, false ) );
		$this->assertFalse( EMCP_Tools_Request_Scope::cron_runs_in_page( true, false, array( 'version' => 2 ), self::NOW, false ) );
	}
}
