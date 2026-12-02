<?php
/**
 * Read tools checked only edit_posts, so an author could read another user's drafts,
 * private posts and protected content by post id (security report 2026-12-02, finding 2).
 *
 * @package EMCP_Tools\Tests
 */

namespace EMCP_Tools\Tests;

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/class-schema-compat.php';

/** Exposes the protected wrapper for the test. */
final class Post_Read_Compat extends \EMCP_Tools_Schema_Compat {
	public static function wrap( callable $cb, string $name, bool $readonly ): callable {
		return self::wrap_execute_callback( $cb, $name, $readonly, null );
	}
}

final class PostReadAccessTest extends TestCase {

	/** @var array<int,bool> */
	private array $readable = array();

	protected function setUp(): void {
		$this->readable = array();
		\EMCP_Tools_Post_Read_Access::use_checker(
			function ( int $id ): ?bool {
				return $this->readable[ $id ] ?? null;
			}
		);
	}

	protected function tearDown(): void {
		\EMCP_Tools_Post_Read_Access::use_checker( null );
	}

	private static function tool( bool $readonly, int &$ran ): callable {
		return Post_Read_Compat::wrap(
			static function () use ( &$ran ) {
				++$ran;
				return array( 'ok' => true );
			},
			'emcp-tools/get-post',
			$readonly
		);
	}

	public function test_a_post_the_user_cannot_read_is_refused_before_the_tool_runs(): void {
		$this->readable[42] = false;
		$ran                = 0;
		$res                = self::tool( true, $ran )( array( 'post_id' => 42 ) );
		$this->assertInstanceOf( \WP_Error::class, $res );
		$this->assertSame( 'cannot_read_post', $res->get_error_code() );
		$this->assertSame( 0, $ran );
	}

	public function test_a_readable_post_runs(): void {
		$this->readable[42] = true;
		$ran                = 0;
		$this->assertSame( array( 'ok' => true ), self::tool( true, $ran )( array( 'post_id' => 42 ) ) );
		$this->assertSame( 1, $ran );
	}

	public function test_a_missing_post_is_left_to_the_tool(): void {
		$ran = 0;
		self::tool( true, $ran )( array( 'post_id' => 999 ) );
		$this->assertSame( 1, $ran );
	}

	public function test_input_without_a_post_id_runs(): void {
		$ran = 0;
		self::tool( true, $ran )( array( 'search' => 'x' ) );
		$this->assertSame( 1, $ran );
	}

	public function test_plan_lets_others_see_public_statuses_only_without_extra_caps(): void {
		$plan = \EMCP_Tools_Post_Read_Access::plan_for_type( true, false, false, false, array( 'publish' ), array( 'publish', 'future', 'draft', 'pending', 'private' ) );
		$this->assertTrue( $plan['own'] );
		$this->assertSame( array( 'publish' ), $plan['others'] );
	}

	public function test_plan_adds_private_with_read_private_and_drafts_with_edit_others(): void {
		$plan = \EMCP_Tools_Post_Read_Access::plan_for_type( true, true, true, true, array( 'publish' ), array( 'publish', 'future', 'draft', 'pending', 'private' ) );
		$this->assertSame( array( 'publish', 'future', 'draft', 'pending', 'private' ), $plan['others'] );
	}

	public function test_plan_hides_a_non_viewable_type_without_its_edit_cap(): void {
		$plan = \EMCP_Tools_Post_Read_Access::plan_for_type( false, false, false, false, array( 'publish' ), array( 'publish', 'draft', 'private' ) );
		$this->assertFalse( $plan['own'] );
		$this->assertSame( array(), $plan['others'] );
	}

	public function test_plan_for_a_non_viewable_type_needs_edit_others_for_other_users_posts(): void {
		$plan = \EMCP_Tools_Post_Read_Access::plan_for_type( false, true, false, false, array( 'publish' ), array( 'publish', 'draft', 'private' ) );
		$this->assertTrue( $plan['own'] );
		$this->assertSame( array(), $plan['others'] );
		$plan = \EMCP_Tools_Post_Read_Access::plan_for_type( false, true, true, false, array( 'publish' ), array( 'publish', 'draft', 'private' ) );
		$this->assertSame( array( 'publish', 'draft' ), $plan['others'] );
	}
}
