<?php
/**
 * EMCP_Tools_Link_Checker: which internal links find-broken-links reports.
 * WordPress's rewrite rules and queries are covered by the live smoke
 * (tests/support/verify-link-checker.php); here they answer through resolve().
 *
 * @package EMCP_Tools
 */

/** Checker with scripted answers instead of WordPress queries and requests. */
class EMCP_Test_Link_Checker extends EMCP_Tools_Link_Checker {
	/** @var array<string,string> path => ok|unpublished */
	public $resolved = array();
	/** @var array<string,array{status:int,location:string}|null> url => answer */
	public $answers = array();
	/** @var string[] */
	public $requests = array();

	protected function resolve( string $path, array $query ): string {
		return $this->resolved[ $path ] ?? '';
	}

	protected function request( string $url, float $timeout ): ?array {
		$this->requests[] = $url;
		return array_key_exists( $url, $this->answers ) ? $this->answers[ $url ] : array( 'status' => 404, 'location' => '' );
	}
}

class LinkCheckerTest extends \PHPUnit\Framework\TestCase {

	/** @var string */
	private $dir;

	protected function setUp(): void {
		emcp_test_reset();
		$this->dir = sys_get_temp_dir() . '/emcp-links-' . bin2hex( random_bytes( 4 ) );
		mkdir( $this->dir . '/2026/12', 0777, true );
		file_put_contents( $this->dir . '/2026/12/Foto Één.jpg', 'x' );
	}

	protected function tearDown(): void {
		unlink( $this->dir . '/2026/12/Foto Één.jpg' );
		rmdir( $this->dir . '/2026/12' );
		rmdir( $this->dir . '/2026' );
		rmdir( $this->dir );
	}

	private function checker( array $sources = array(), ?float $deadline = null ): EMCP_Test_Link_Checker {
		return new EMCP_Test_Link_Checker(
			$sources,
			$deadline,
			array( 'http://example.test/wp-content/uploads' => $this->dir )
		);
	}

	private function kind( EMCP_Test_Link_Checker $c, string $href ): string {
		return $c->check( $href )['kind'];
	}

	public function test_links_that_are_not_pages_of_this_site_are_left_alone() {
		$c = $this->checker();
		foreach ( array( '', '#top', '?tab=2', 'mailto:a@b.c', 'tel:+123', 'javascript:void(0)', 'whatsapp://send?text=x', 'https://other.example/x', '//cdn.example/x.js' ) as $href ) {
			$this->assertSame( 'external', $this->kind( $c, $href ), $href );
		}
		$this->assertSame( array(), $c->requests );
	}

	public function test_a_path_outside_the_home_folder_belongs_to_another_site() {
		$GLOBALS['emcp_test']['home_url'] = 'http://example.test/blog';
		$c = $this->checker();
		$c->resolved['/hello'] = 'ok';
		$this->assertSame( 'external', $this->kind( $c, 'http://example.test/shop/cart' ) );
		$this->assertSame( 'external', $this->kind( $c, '/blogger/x' ) );
		$this->assertSame( 'ok', $this->kind( $c, '/blog/hello' ) );
	}

	public function test_the_bare_host_is_the_home_page() {
		$c = $this->checker();
		$this->assertSame( 'ok', $this->kind( $c, 'http://example.test' ) );
		$this->assertSame( 'ok', $this->kind( $c, 'http://example.test/' ) );
		$this->assertSame( array(), $c->requests );
	}

	public function test_an_uploaded_file_is_found_with_its_own_spelling() {
		$c = $this->checker();
		$this->assertSame( 'ok', $this->kind( $c, 'http://example.test/wp-content/uploads/2026/12/Foto%20%C3%89%C3%A9n.jpg' ) );
		$this->assertSame( array(), $c->requests );
		$this->assertSame( 'dead', $this->kind( $c, '/wp-content/uploads/2026/12/missing.jpg' ) );
	}

	public function test_a_path_that_climbs_out_of_uploads_is_not_looked_up_on_disk() {
		$c = $this->checker();
		$this->assertSame( 'dead', $this->kind( $c, '/wp-content/uploads/2026/../2026/12/Foto%20%C3%89%C3%A9n.jpg' ) );
	}

	public function test_a_redirect_rule_wins_whatever_the_spelling() {
		$c = $this->checker( array( '/old-page' ) );
		$this->assertSame( 'redirected', $this->kind( $c, 'http://example.test/Old-Page/?a=1' ) );
	}

	public function test_addresses_wordpress_answers_are_ok_and_never_requested() {
		$c = $this->checker();
		$c->resolved['/category/news'] = 'ok';
		$this->assertSame( 'ok', $this->kind( $c, '/category/news/' ) );
		$this->assertSame( array(), $c->requests );
	}

	public function test_unpublished_content_is_dead_without_a_request() {
		$c = $this->checker();
		$c->resolved['/draft'] = 'unpublished';
		$this->assertSame( 'dead', $this->kind( $c, '/draft' ) );
		$this->assertSame( array(), $c->requests );
	}

	public function test_what_wordpress_does_not_know_is_asked_from_the_site() {
		$c = $this->checker();
		$c->answers = array(
			'http://example.test/en/servicio/x/' => array( 'status' => 200, 'location' => '' ),
			'http://example.test/gone'           => array( 'status' => 410, 'location' => '' ),
			'http://example.test/moved'          => array( 'status' => 301, 'location' => 'http://example.test/new/' ),
			'http://example.test/slash'          => array( 'status' => 301, 'location' => 'https://example.test/slash/' ),
			'https://example.test/slash/'        => array( 'status' => 200, 'location' => '' ),
			'http://example.test/nada'           => array( 'status' => 301, 'location' => '/nada/' ),
			'http://example.test/loop'           => array( 'status' => 301, 'location' => 'http://example.test/loop/' ),
			'http://example.test/loop/'          => array( 'status' => 301, 'location' => 'http://example.test/loop' ),
			'http://example.test/members'        => array( 'status' => 302, 'location' => 'http://example.test/login' ),
			'http://example.test/blocked'        => array( 'status' => 403, 'location' => '' ),
			'http://example.test/broken'         => array( 'status' => 500, 'location' => '' ),
		);
		$this->assertSame( 'ok', $this->kind( $c, '/en/servicio/x/?utm=1' ) );
		$this->assertSame( 'dead', $this->kind( $c, '/gone' ) );
		$this->assertSame( 'dead', $this->kind( $c, '/missing' ) );
		$moved = $c->check( '/moved' );
		$this->assertSame( 'redirected', $moved['kind'] );
		$this->assertStringContainsString( 'http://example.test/new/', $moved['suggestion'] );
		$this->assertSame( 'ok', $this->kind( $c, '/slash' ) );
		$this->assertSame( 'dead', $this->kind( $c, '/nada' ), 'a server that only adds the slash' );
		$this->assertSame( 'unverified', $this->kind( $c, '/loop' ) );
		$this->assertSame( 'unverified', $this->kind( $c, '/members' ) );
		$this->assertSame( 'unverified', $this->kind( $c, '/blocked' ) );
		$this->assertSame( 'unverified', $this->kind( $c, '/broken' ) );
	}

	public function test_one_address_is_requested_once() {
		$c = $this->checker();
		$c->check( '/missing' );
		$c->check( 'http://example.test/missing#part' );
		$this->assertCount( 1, $c->requests );
	}

	public function test_a_site_that_cannot_reach_itself_is_asked_twice_and_reports_unverified() {
		$c = $this->checker();
		foreach ( array( 'a', 'b', 'c', 'd' ) as $p ) {
			$c->answers[ "http://example.test/$p" ] = null;
			$this->assertSame( 'unverified', $this->kind( $c, "/$p" ) );
		}
		$this->assertCount( 2, $c->requests );
	}

	public function test_nothing_is_requested_after_the_time_is_up() {
		$c = $this->checker( array(), microtime( true ) - 1 );
		$this->assertSame( 'unverified', $this->kind( $c, '/missing' ) );
		$this->assertSame( array(), $c->requests );
		$this->assertTrue( $c->out_of_time() );
	}

	public function test_links_that_cannot_be_read_are_unverified() {
		$c = $this->checker();
		$this->assertSame( 'unverified', $this->kind( $c, 'about-us/' ) );
		$this->assertSame( 'unverified', $this->kind( $c, '[my_url]' ) );
		$this->assertSame( 'unverified', $this->kind( $c, 'http:///x' ) );
		$this->assertSame( array(), $c->requests );
	}
}
