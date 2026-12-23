<?php
use PHPUnit\Framework\TestCase;
require_once dirname( __DIR__ ) . '/includes/class-revision-meta-guard.php';

/** Minimal WP_Query stand-in: query vars only. */
final class Emcp_Revision_Guard_Query {
	public $vars;
	public function __construct( array $vars ) { $this->vars = $vars; }
	public function get( $key ) { return $this->vars[ $key ] ?? ''; }
	public function set( $key, $value ) { $this->vars[ $key ] = $value; }
}

/**
 * #212: an Elementor save on a page with many revisions ran out of memory, because
 * WordPress's wp_save_post_revision() lists every revision with its meta, and each
 * revision holds a full copy of _elementor_data.
 */
final class RevisionMetaGuardTest extends TestCase {
	public function test_revision_list_of_the_saved_page_skips_meta_while_saving(): void {
		$seen = null;
		EMCP_Tools_Revision_Meta_Guard::run( 42, static function () use ( &$seen ) {
			$q = new Emcp_Revision_Guard_Query( array( 'post_type' => 'revision', 'post_parent' => 42 ) );
			EMCP_Tools_Revision_Meta_Guard::filter_query( $q );
			$seen = $q->vars;
		} );
		$this->assertFalse( $seen['update_post_meta_cache'] );
	}

	public function test_other_queries_are_untouched(): void {
		$vars = array();
		EMCP_Tools_Revision_Meta_Guard::run( 42, static function () use ( &$vars ) {
			foreach ( array( array( 'post_type' => 'revision', 'post_parent' => 7 ), array( 'post_type' => 'page', 'post_parent' => 42 ) ) as $v ) {
				$q = new Emcp_Revision_Guard_Query( $v );
				EMCP_Tools_Revision_Meta_Guard::filter_query( $q );
				$vars[] = $q->vars;
			}
		} );
		foreach ( $vars as $v ) { $this->assertArrayNotHasKey( 'update_post_meta_cache', $v ); }
	}

	public function test_outside_a_save_nothing_changes(): void {
		$q = new Emcp_Revision_Guard_Query( array( 'post_type' => 'revision', 'post_parent' => 42 ) );
		EMCP_Tools_Revision_Meta_Guard::filter_query( $q );
		$this->assertArrayNotHasKey( 'update_post_meta_cache', $q->vars );
	}

	public function test_guard_ends_when_the_save_throws_and_returns_the_result(): void {
		try {
			EMCP_Tools_Revision_Meta_Guard::run( 42, static function () { throw new RuntimeException( 'boom' ); } );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'boom', $e->getMessage() );
		}
		$q = new Emcp_Revision_Guard_Query( array( 'post_type' => 'revision', 'post_parent' => 42 ) );
		EMCP_Tools_Revision_Meta_Guard::filter_query( $q );
		$this->assertArrayNotHasKey( 'update_post_meta_cache', $q->vars );
		$this->assertSame( 'ok', EMCP_Tools_Revision_Meta_Guard::run( 42, static function () { return 'ok'; } ) );
	}

	public function test_save_page_data_and_settings_run_inside_the_guard(): void {
		$src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-elementor-data.php' );
		$this->assertSame( 2, preg_match_all( '/EMCP_Tools_Revision_Meta_Guard::run\(\s*\$post_id/', $src ) );
	}
}
