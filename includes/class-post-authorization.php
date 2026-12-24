<?php
/**
 * Post-type-aware authorization helpers for MCP writes.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves primitive capabilities from the requested post type.
 */
class EMCP_Tools_Post_Authorization {

	/** Statuses that require the post type's publish capability. */
	const PUBLISHED_STATUSES = array( 'publish', 'future', 'private' );

	/** Elementor document types that can affect sitewide visitor output. */
	const SITEWIDE_ELEMENTOR_TYPES = array( 'header', 'footer', 'single', 'single-post', 'single-page', 'archive', 'search-results', 'error-404', 'popup', 'loop-item' );

	/**
	 * Whether the current user may put terms of a taxonomy on a post: the
	 * taxonomy's own `assign_terms`, plus its `edit_terms` when a name that does
	 * not exist yet would be created in a hierarchical taxonomy. The term writes checked neither, so an
	 * author could create and assign terms in an administrator-only taxonomy
	 * (security report GHSA-qqvq).
	 *
	 * @since 3.23.1
	 *
	 * @param string $taxonomy   Taxonomy name.
	 * @param array  $terms      Requested terms: ints are ids, strings are names or slugs.
	 * @param bool   $may_create Whether a missing name would be created.
	 * @return WP_Error|null Null when allowed.
	 */
	public static function authorize_terms( string $taxonomy, array $terms, bool $may_create ): ?WP_Error {
		$tax = get_taxonomy( $taxonomy );
		if ( ! $tax ) {
			return new WP_Error( 'invalid_taxonomy', __( 'Invalid taxonomy.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		if ( ! current_user_can( $tax->cap->assign_terms ) ) {
			return new WP_Error( 'cannot_assign_terms', __( 'You are not allowed to assign terms in this taxonomy.', 'emcp-tools' ), array( 'status' => 403 ) );
		}
		// As WordPress's own terms endpoint: a new term in a hierarchical taxonomy needs
		// edit_terms, in a flat one (tags) assign_terms is enough.
		if ( ! $may_create || ! is_taxonomy_hierarchical( $taxonomy ) || current_user_can( $tax->cap->edit_terms ) ) {
			return null;
		}
		foreach ( $terms as $term ) {
			// wp_set_object_terms() treats ints as ids and creates any other name it cannot find.
			if ( is_int( $term ) ) {
				continue;
			}
			if ( ! term_exists( (string) $term, $taxonomy ) ) {
				return new WP_Error( 'cannot_create_terms', __( 'You are not allowed to create terms in this taxonomy.', 'emcp-tools' ), array( 'status' => 403 ) );
			}
		}
		return null;
	}

	/** Register central post-object capability protection. */
	public static function register(): void {
		add_filter( 'map_meta_cap', array( __CLASS__, 'protect_sitewide_elementor_template' ), 10, 4 );
	}

	/**
	 * Require theme-management authority for every edit/delete path targeting a
	 * globally rendered Elementor template. WordPress applies this to MCP tools,
	 * native admin requests, REST writes, revisions and plugin integrations.
	 *
	 * @param string[] $caps    Primitive capabilities mapped by WordPress.
	 * @param mixed    $cap     Requested meta capability; not always a string.
	 * @param int      $user_id User id.
	 * @param mixed[]  $args    Meta-capability arguments.
	 * @return string[]
	 */
	public static function protect_sitewide_elementor_template( array $caps, $cap, int $user_id, array $args ): array {
		// Core passes whatever reached current_user_can(), null included (#174).
		if ( ! is_string( $cap ) ) {
			return $caps;
		}
		if ( ! in_array( $cap, array( 'edit_post', 'delete_post', 'edit_page', 'delete_page' ), true ) ) {
			return $caps;
		}

		$post_id = absint( $args[0] ?? 0 );
		$parent  = $post_id ? wp_is_post_revision( $post_id ) : false;
		if ( $parent ) {
			$post_id = (int) $parent;
		}
		$post = $post_id ? get_post( $post_id ) : null;
		if ( ! $post || 'elementor_library' !== $post->post_type || ! self::is_sitewide_elementor_template( $post_id ) ) {
			return $caps;
		}

		$caps[] = 'edit_theme_options';
		return array_values( array_unique( $caps ) );
	}

	/**
	 * Whether an Elementor library row can affect sitewide visitor output.
	 *
	 * Conditions and popup settings remain protection signals even if a damaged
	 * or migrated row has lost its normal document type marker.
	 *
	 * @param int $post_id Elementor library post id.
	 * @return bool
	 */
	public static function is_sitewide_elementor_template( int $post_id ): bool {
		$type = sanitize_key( (string) get_post_meta( $post_id, '_elementor_template_type', true ) );
		if ( in_array( $type, self::SITEWIDE_ELEMENTOR_TYPES, true ) ) {
			return true;
		}

		return ! empty( get_post_meta( $post_id, '_elementor_conditions', true ) )
			|| ! empty( get_post_meta( $post_id, '_elementor_popup_display_settings', true ) )
			|| ! empty( get_post_meta( $post_id, '_elementor_popup_triggers', true ) )
			|| ! empty( get_post_meta( $post_id, '_elementor_popup_timing', true ) );
	}

	/**
	 * Authorize creation for a concrete post type and requested status.
	 *
	 * @param string $post_type Post type slug.
	 * @param string $status    Requested post status.
	 * @return true|WP_Error
	 */
	public static function authorize_create( string $post_type, string $status = 'draft' ) {
		$object = get_post_type_object( $post_type );
		if ( ! $object || empty( $object->cap ) ) {
			return new WP_Error( 'invalid_post_type', __( 'That post type is not registered.', 'emcp-tools' ) );
		}

		$create_cap = (string) ( $object->cap->create_posts ?? $object->cap->edit_posts ?? '' );
		if ( '' === $create_cap || ! current_user_can( $create_cap ) ) {
			return new WP_Error( 'cannot_create', __( 'You do not have permission to create that post type.', 'emcp-tools' ) );
		}

		return self::authorize_status( $post_type, $status );
	}

	/**
	 * Authorize a requested status through the post type's publish capability.
	 *
	 * @param string $post_type Post type slug.
	 * @param string $status    Requested post status.
	 * @return true|WP_Error
	 */
	public static function authorize_status( string $post_type, string $status ) {
		if ( ! in_array( $status, self::PUBLISHED_STATUSES, true ) ) {
			return true;
		}

		$object      = get_post_type_object( $post_type );
		$publish_cap = $object && ! empty( $object->cap ) ? (string) ( $object->cap->publish_posts ?? '' ) : '';
		if ( '' === $publish_cap || ! current_user_can( $publish_cap ) ) {
			return new WP_Error( 'cannot_publish', __( 'You do not have permission to publish that post type.', 'emcp-tools' ) );
		}
		return true;
	}

	/**
	 * Authorize assigning a post to another user.
	 *
	 * @param string $post_type Post type slug.
	 * @param int    $author_id Target author id.
	 * @return true|WP_Error
	 */
	public static function authorize_author( string $post_type, int $author_id ) {
		if ( $author_id <= 0 || $author_id === get_current_user_id() ) {
			return true;
		}

		$object = get_post_type_object( $post_type );
		$cap    = $object && ! empty( $object->cap ) ? (string) ( $object->cap->edit_others_posts ?? '' ) : '';
		if ( '' === $cap || ! current_user_can( $cap ) ) {
			return new WP_Error( 'cannot_set_author', __( 'You cannot assign another author for that post type.', 'emcp-tools' ) );
		}
		return true;
	}
}
