<?php
/**
 * Keeps revision meta out of memory during EMCP's own Elementor saves (#212).
 *
 * Saving a post runs wp_save_post_revision(), which lists every revision of the
 * post through get_children(). That query primes the meta cache of all of them,
 * and Elementor stores a full copy of _elementor_data in each revision, so a
 * 370 KB page with 150 revisions used over 600 MB on one save. Revision code
 * reads only the latest revision's meta, which loads on demand, so skipping the
 * priming changes nothing else.
 *
 * @package EMCP_Tools
 */

defined( 'ABSPATH' ) || exit;

/**
 * Keeps revision meta out of memory while EMCP saves Elementor data.
 */
final class EMCP_Tools_Revision_Meta_Guard {

	/** @var int[] Posts being saved, innermost last. */
	private static $posts = array();

	/**
	 * Run a save with the guard on for one post.
	 *
	 * @param int      $post_id Post being saved.
	 * @param callable $fn      The save.
	 * @return mixed What the save returns.
	 */
	public static function run( int $post_id, callable $fn ) {
		self::$posts[] = $post_id;
		if ( 1 === count( self::$posts ) && function_exists( 'add_action' ) ) {
			add_action( 'pre_get_posts', array( __CLASS__, 'filter_query' ), PHP_INT_MAX );
		}
		try {
			return $fn();
		} finally {
			array_pop( self::$posts );
			if ( ! self::$posts && function_exists( 'remove_action' ) ) {
				remove_action( 'pre_get_posts', array( __CLASS__, 'filter_query' ), PHP_INT_MAX );
			}
		}
	}

	/**
	 * pre_get_posts: a revision list of a post being saved skips meta priming.
	 *
	 * @param object $query WP_Query.
	 */
	public static function filter_query( $query ): void {
		if ( ! self::$posts || ! is_object( $query ) || ! method_exists( $query, 'get' ) ) {
			return;
		}
		$type = $query->get( 'post_type' );
		if ( 'revision' !== $type && array( 'revision' ) !== $type ) {
			return;
		}
		if ( in_array( (int) $query->get( 'post_parent' ), self::$posts, true ) ) {
			$query->set( 'update_post_meta_cache', false );
		}
	}
}
