<?php
/** History screen read budgets and parity between the two ledger stores. */
final class HistoryReadTest extends \PHPUnit\Framework\TestCase {

	private EMCP_Tools_Change_Memory_Storage $storage;
	private EMCP_Tools_Admin_History_Data $screen;

	protected function setUp(): void {
		emcp_test_reset();
		require_once EMCP_TOOLS_DIR . 'includes/class-lease.php';
		require_once EMCP_TOOLS_DIR . 'includes/class-change-log.php';
		require_once EMCP_TOOLS_DIR . 'includes/admin/data/class-admin-history-data.php';
		require_once __DIR__ . '/support/class-change-memory-storage.php';
		$this->storage = new EMCP_Tools_Change_Memory_Storage();
		$this->screen  = new EMCP_Tools_Admin_History_Data();
		EMCP_Tools_Change_Log::use_storage( $this->storage, EMCP_Tools_Change_Memory_Storage::lease() );
	}

	protected function tearDown(): void {
		EMCP_Tools_Change_Log::use_storage( null );
		emcp_test_reset();
	}

	private function row( int $i, string $session, string $client = 'Example' ): array {
		return array(
			'id'      => sprintf( '%08x', $i ),
			'ts'      => 1000 + $i,
			'client'  => $client,
			'session' => $session,
			'summary' => "Change $i",
			'action'  => 'update-post',
			'domain'  => 'content',
		);
	}

	public function test_one_option_snapshot_per_scan_and_fresh_reads_on_the_next_request(): void {
		$rows = array();
		for ( $i = 1; $i <= 120; ++$i ) {
			$rows[] = $this->row( $i, "s$i" );
		}
		$this->storage->option_write( $rows );
		$filtered = $this->screen->payload( array( 'search' => 'absent' ) );
		$this->assertSame( array(), $filtered['sessions'] );
		// One scan plus the two counts and distinct clients.
		$this->assertLessThanOrEqual( 4, $this->storage->option_reads );

		$rows[] = $this->row( 121, '', 'Admin' );
		$rows[] = $this->row( 122, '', 'Test Client' );
		$rows[] = $this->row( 123, '', 'Test Client' );
		$this->storage->option_write( $rows );
		$before = $this->screen->payload();
		$this->assertSame( 'Change 122', $before['sessions'][0]['title'] );
		$this->assertSame( 'Change 121', $before['sessions'][1]['title'] );

		$this->storage->exists = true;
		$this->storage->table_insert_many( $rows );
		$this->storage->set_flag( 'table' );
		$this->assertSame( $before, $this->screen->payload() );
		$this->storage->table_insert( $this->row( 124, 'new' ) );
		$this->assertSame( 's:new', $this->screen->payload()['sessions'][0]['key'] );
	}

	public function test_non_matches_keep_the_scan_cursor_and_do_not_fetch_individual_rows(): void {
		$this->storage->exists = true;
		$this->storage->set_flag( 'table' );
		for ( $i = 1; $i <= 501; ++$i ) {
			$this->storage->table_insert( $this->row( $i, "s$i" ) );
		}
		$first = $this->screen->payload( array( 'search' => 'absent' ) );
		$this->assertSame( array(), $first['sessions'] );
		$this->assertSame( 2, $first['nextCursor'] );
		$this->assertSame( 5, $this->storage->table_reads, 'Only the unstamped window scan per page' );
		$this->storage->table_reads = 0;
		$this->assertCount( 20, $this->screen->payload()['sessions'] );
		$this->assertSame( 21, $this->storage->table_reads, 'One window scan and one fetch per displayed session' );
	}

	public function test_titles_use_the_first_unfiltered_change_even_beyond_the_row_cap(): void {
		$this->storage->exists = true;
		$this->storage->set_flag( 'table' );
		$first            = $this->row( 1, 'long' );
		$first['summary'] = '';
		$this->storage->table_insert( $first );
		for ( $i = 2; $i <= 205; ++$i ) {
			$this->storage->table_insert( $this->row( $i, 'long' ) );
		}
		$full = $this->screen->payload()['sessions'][0];
		$this->assertTrue( $full['more'] );
		$this->assertSame( 'update-post', $full['title'] );
		$filtered = $this->screen->payload( array( 'search' => 'Change 205' ) )['sessions'][0];
		$this->assertSame( 'update-post', $filtered['title'] );
		$this->assertSame( 205, $filtered['count'] );
		$this->assertSame( 1, $filtered['shown'] );
		$this->assertSame( 'update-post', EMCP_Tools_Change_Log::sessions( array() )['items'][0]['title'] );
	}
}
