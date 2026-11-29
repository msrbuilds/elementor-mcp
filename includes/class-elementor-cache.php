<?php
/**
 * Clears one post's Elementor caches: the post CSS file, the document element cache,
 * the page assets meta and the scoped atomic styles cache. Shared by regenerate-css,
 * find and replace, and its History undo.
 *
 * @package EMCP_Tools
 * @since   3.23.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @since 3.23.0 */
final class EMCP_Tools_Elementor_Cache {

	/**
	 * @param int $post_id Post whose caches to clear.
	 * @return true|WP_Error elementor_unavailable when Elementor is not loaded.
	 */
	public static function clear_post( int $post_id ) {
		if ( ! class_exists( '\Elementor\Plugin' ) || ! isset( \Elementor\Plugin::$instance->files_manager ) ) {
			return new WP_Error( 'elementor_unavailable', __( 'Elementor cache management is unavailable.', 'emcp-tools' ) );
		}
		\Elementor\Core\Files\CSS\Post::create( $post_id )->delete();
		delete_post_meta( $post_id, \Elementor\Core\Base\Document::CACHE_META_KEY );
		delete_post_meta( $post_id, \Elementor\Core\Base\Elements_Iteration_Actions\Assets::ASSETS_META_KEY );
		// Atomic styles have their own versioned cache. Scope the official
		// clear hook to this post (both frontend and preview), never global.
		do_action( 'elementor/atomic-widgets/styles/clear', array( 'local', $post_id ) );
		return true;
	}
}
