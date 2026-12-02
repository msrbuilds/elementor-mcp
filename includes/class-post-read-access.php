<?php
/**
 * Per-post read access for the read tools.
 *
 * The read tools were gated on `edit_posts` alone, so an author could read another
 * user's drafts, private posts, password-protected content and posts of internal
 * post types by id, and list them (security report 2026-12-02, finding 2). Every
 * read-only tool given a `post_id` now passes through can_read() first (from
 * EMCP_Tools_Schema_Compat's execute wrapper), and the post lists restrict their
 * query to what the user may read, so totals stay right.
 *
 * @package EMCP_Tools
 * @since   3.23.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post read access rules.
 */
final class EMCP_Tools_Post_Read_Access {

	/** WP_Query var that turns the restriction on for one query. */
	const QUERY_VAR = 'emcp_readable';

	/**
	 * Test seam: returns true/false for a post id, or null when the post does not exist.
	 *
	 * @var callable|null
	 */
	private static $checker = null;

	/** @var bool */
	private static $hooked = false;

	/**
	 * Replaces the access check (tests). Null restores the real one.
	 *
	 * @param callable|null $checker fn( int $post_id ): ?bool.
	 */
	public static function use_checker( ?callable $checker ): void {
		self::$checker = $checker;
	}

	/**
	 * Whether the current user may read a post through a read tool: WordPress's own
	 * `read_post`, plus `edit_post` for password-protected posts and posts of types
	 * that are not viewable (their content was never meant for readers).
	 *
	 * @param int $post_id Post id.
	 * @return bool|null Null when the post does not exist.
	 */
	public static function can_read( int $post_id ): ?bool {
		if ( null !== self::$checker ) {
			return ( self::$checker )( $post_id );
		}
		$post = get_post( $post_id );
		if ( ! $post ) {
			return null;
		}
		if ( ! current_user_can( 'read_post', $post_id ) ) {
			return false;
		}
		$viewable = function_exists( 'is_post_type_viewable' ) ? is_post_type_viewable( $post->post_type ) : true;
		if ( '' !== (string) $post->post_password || ! $viewable ) {
			return current_user_can( 'edit_post', $post_id );
		}
		return true;
	}

	/**
	 * The refusal for a read tool's input, or null.
	 *
	 * @param mixed $input Tool input.
	 */
	public static function refusal( $input ): ?WP_Error {
		if ( ! is_array( $input ) || ! isset( $input['post_id'] ) || ! is_numeric( $input['post_id'] ) ) {
			return null;
		}
		$post_id = (int) $input['post_id'];
		if ( $post_id <= 0 || false !== self::can_read( $post_id ) ) {
			return null;
		}
		return new WP_Error( 'cannot_read_post', __( 'You are not allowed to read this post.', 'emcp-tools' ), array( 'status' => 403 ) );
	}

	/**
	 * Which statuses of one post type the user sees: their own posts, and other
	 * users' posts in the listed statuses. Pure.
	 *
	 * @param bool  $viewable         Post type is viewable.
	 * @param bool  $can_edit         Has the type's edit_posts.
	 * @param bool  $can_edit_others  Has the type's edit_others_posts.
	 * @param bool  $can_read_private Has the type's read_private_posts.
	 * @param array $public_stati     Public statuses.
	 * @param array $stati            Statuses the query can return, in order.
	 * @return array{own:bool,others:array}
	 */
	public static function plan_for_type( bool $viewable, bool $can_edit, bool $can_edit_others, bool $can_read_private, array $public_stati, array $stati ): array {
		$others = array();
		foreach ( $stati as $status ) {
			$status = (string) $status;
			if ( 'private' === $status ) {
				$ok = $can_read_private && ( $viewable || ( $can_edit && $can_edit_others ) );
			} elseif ( $viewable ) {
				$ok = in_array( $status, $public_stati, true ) || $can_edit_others;
			} else {
				$ok = $can_edit && $can_edit_others;
			}
			if ( $ok ) {
				$others[] = $status;
			}
		}
		return array(
			'own'    => $viewable || $can_edit,
			'others' => $others,
		);
	}

	/**
	 * Adds the restriction to a WP_Query argument list.
	 *
	 * @param array $args Query args.
	 * @return array
	 */
	public static function restrict( array $args ): array {
		if ( ! self::$hooked && function_exists( 'add_filter' ) ) {
			add_filter( 'posts_where', array( __CLASS__, 'filter_where' ), 10, 2 );
			self::$hooked = true;
		}
		$args[ self::QUERY_VAR ] = true;
		return $args;
	}

	/**
	 * `posts_where` for queries marked by restrict().
	 *
	 * @param string   $where SQL.
	 * @param WP_Query $query Query.
	 * @return string
	 */
	public static function filter_where( $where, $query ) {
		if ( ! is_object( $query ) || ! method_exists( $query, 'get' ) || ! $query->get( self::QUERY_VAR ) ) {
			return $where;
		}
		global $wpdb;
		$types = $query->get( 'post_type' );
		if ( 'any' === $types || empty( $types ) ) {
			$types = get_post_types( array( 'exclude_from_search' => false ) );
		}
		$types   = array_values( array_unique( array_map( 'strval', (array) $types ) ) );
		$user_id = get_current_user_id();
		$public  = array_values( get_post_stati( array( 'public' => true ) ) );
		$stati   = array_values( get_post_stati() );
		$parts   = array();
		foreach ( $types as $type ) {
			$obj = get_post_type_object( $type );
			if ( ! $obj ) {
				continue;
			}
			$cap  = $obj->cap;
			$plan = self::plan_for_type(
				is_post_type_viewable( $obj ),
				current_user_can( $cap->edit_posts ),
				current_user_can( $cap->edit_others_posts ),
				current_user_can( $cap->read_private_posts ),
				$public,
				$stati
			);
			$who = array();
			if ( $plan['own'] && $user_id > 0 ) {
				$who[] = $wpdb->prepare( "{$wpdb->posts}.post_author = %d", $user_id );
			}
			if ( $plan['others'] ) {
				$in    = implode( ',', array_fill( 0, count( $plan['others'] ), '%s' ) );
				$who[] = $wpdb->prepare( "{$wpdb->posts}.post_status IN ($in)", $plan['others'] ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in holds only %s placeholders.
			}
			if ( $who ) {
				$parts[] = $wpdb->prepare( "({$wpdb->posts}.post_type = %s AND (", $type ) . implode( ' OR ', $who ) . '))';
			}
		}
		return $where . ' AND ' . ( $parts ? '(' . implode( ' OR ', $parts ) . ')' : '1=0' );
	}
}
