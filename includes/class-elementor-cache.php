<?php
/**
 * One post's Elementor caches: the stylesheet post-{id}.css, the document element cache, the
 * page assets meta and the scoped atomic styles cache. Shared by the page saves,
 * regenerate-css, find and replace, and its History undo.
 *
 * Elementor builds the stylesheet again on the next page view while its marker, the meta
 * `_elementor_css`, is missing. So EMCP removes the marker and leaves the file: copies of the page
 * in a page cache or CDN still link to it (#223).
 *
 * @package EMCP_Tools
 * @since   3.23.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @since 3.23.0 */
final class EMCP_Tools_Elementor_Cache {

	/** Elementor's record of a built stylesheet. */
	const CSS_MARKER = '_elementor_css';

	/** write_post(): the stylesheet matches the stored page. */
	const CSS_WRITTEN = 'written';

	/** write_post(): not built here, the next page view builds it. */
	const CSS_DEFERRED = 'deferred';

	/** write_post(): Elementor threw or the file could not be stored; the next page view tries again. */
	const CSS_FAILED = 'failed';

	/**
	 * @param int $post_id Post whose caches to clear.
	 * @return true|WP_Error elementor_unavailable when Elementor is not loaded.
	 */
	public static function clear_post( int $post_id ) {
		if ( ! class_exists( '\Elementor\Plugin' ) || ! isset( \Elementor\Plugin::$instance->files_manager ) ) {
			return new WP_Error( 'elementor_unavailable', __( 'Elementor cache management is unavailable.', 'emcp-tools' ) );
		}
		delete_post_meta( $post_id, self::CSS_MARKER );
		delete_post_meta( $post_id, \Elementor\Core\Base\Document::CACHE_META_KEY );
		delete_post_meta( $post_id, \Elementor\Core\Base\Elements_Iteration_Actions\Assets::ASSETS_META_KEY );
		// Atomic styles have their own versioned cache. Scope the official
		// clear hook to this post (both frontend and preview), never global.
		do_action( 'elementor/atomic-widgets/styles/clear', array( 'local', $post_id ) );
		return true;
	}

	/**
	 * Run a save that makes Elementor delete the page's stylesheet, and keep the file.
	 *
	 * link() never replaces a file, so one that a page view builds during the save wins. Where
	 * hard links are not available the file is gone until the next view, as in Elementor itself.
	 *
	 * @since 3.23.3
	 * @param int      $post_id Post ID.
	 * @param callable $save    The save.
	 * @return mixed What $save returns.
	 */
	public static function keep_stylesheet( int $post_id, callable $save ) {
		$path  = '';
		$spare = '';
		if ( $post_id > 0 && function_exists( 'link' ) && method_exists( '\Elementor\Core\Files\CSS\Post', 'get_path' ) ) {
			try {
				$path = ( new \Elementor\Core\Files\CSS\Post( $post_id ) )->get_path();
				clearstatcache( true, $path );
				if ( is_file( $path ) ) {
					// One folder up: saving the site kit empties the css folder.
					$prefix = dirname( $path, 2 ) . '/' . basename( $path ) . '.';
					foreach ( (array) glob( $prefix . '*.keep' ) as $left ) {
						// Left by a save that was killed. The name holds its age: a hard link shares the file's dates.
						if ( (int) substr( $left, strlen( $prefix ) ) < time() - HOUR_IN_SECONDS ) {
							@unlink( $left ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
						}
					}
					$spare = $prefix . time() . '-' . bin2hex( random_bytes( 4 ) ) . '.keep';
					$spare = @link( $path, $spare ) ? $spare : ''; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
			} catch ( \Throwable $e ) {
				$spare = ''; // Never stand in the way of the save.
			}
		}
		try {
			return $save();
		} finally {
			if ( '' !== $spare ) {
				@link( $spare, $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				@unlink( $spare ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		}
	}

	/**
	 * Build the stylesheet now, for regenerate-css. Page saves do not: it takes about as long as
	 * the save itself, and an agent makes many edits before anyone looks at the page.
	 *
	 * Whatever is not certainly right loses its marker, so the next page view builds it. Never throws.
	 *
	 * @since 3.23.3
	 * @param int $post_id Post ID.
	 * @return string One of the CSS_* constants.
	 */
	public static function write_post( int $post_id ): string {
		if ( $post_id <= 0 || ! class_exists( '\Elementor\Core\Files\CSS\Post' ) || empty( \Elementor\Plugin::$instance->documents ) ) {
			return self::CSS_DEFERRED;
		}
		$outcome     = self::CSS_FAILED;
		$breakpoints = \Elementor\Plugin::$instance->breakpoints ?? null;
		$mode        = $breakpoints ? $breakpoints->get_responsive_control_duplication_mode() : null;
		try {
			// Not create(): it returns one object per post for the whole process, and that
			// object still holds the rules of every widget it has ever parsed.
			$css    = new \Elementor\Core\Files\CSS\Post( $post_id );
			$source = self::css_source( $post_id );
			if ( ! self::can_build_css( $post_id ) ) {
				$outcome = self::CSS_DEFERRED;
			} else {
				self::forget_page_settings( $post_id );
				$css->update();
				if ( self::css_stored( $css ) ) {
					// Another request may have saved the page while this one built the file.
					$outcome = self::css_source( $post_id ) === $source ? self::CSS_WRITTEN : self::CSS_DEFERRED;
				}
			}
		} catch ( \Throwable $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'EMCP could not write the Elementor stylesheet of post ' . $post_id . ': ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		} finally {
			// Elementor leaves both switched when parsing throws.
			if ( class_exists( '\Elementor\Core\Frontend\Performance' ) ) {
				\Elementor\Core\Frontend\Performance::set_use_style_controls( false );
			}
			if ( $breakpoints ) {
				$breakpoints->set_responsive_control_duplication_mode( $mode );
			}
		}
		if ( self::CSS_WRITTEN !== $outcome ) {
			delete_post_meta( $post_id, self::CSS_MARKER );
		}
		return $outcome;
	}

	/** What the stylesheet is built from, read from the database. */
	private static function css_source( int $post_id ): array {
		wp_cache_delete( $post_id, 'post_meta' );
		return array( get_post_meta( $post_id, '_elementor_data', true ), get_post_meta( $post_id, '_elementor_page_settings', true ) );
	}

	/**
	 * Whether this process can build the whole stylesheet. Elementor skips an element whose type
	 * is not registered, and checkout widgets register on page views only (#143).
	 */
	private static function can_build_css( int $post_id ): bool {
		// Elementor Pro keeps the styles of a loop template in loop-{id}.css, under the same marker.
		if ( 'loop-item' === get_post_meta( $post_id, '_elementor_template_type', true ) ) {
			return false;
		}
		$document = \Elementor\Plugin::$instance->documents->get( $post_id );
		return $document && $document->is_built_with_elementor() && self::types_registered( (array) $document->get_elements_data() );
	}

	private static function types_registered( array $elements ): bool {
		foreach ( $elements as $element ) {
			$type = 'widget' === ( $element['elType'] ?? '' )
				? \Elementor\Plugin::$instance->widgets_manager->get_widget_types( (string) ( $element['widgetType'] ?? '' ) )
				: \Elementor\Plugin::$instance->elements_manager->get_element_types( (string) ( $element['elType'] ?? '' ) );
			if ( ! $type || ! self::types_registered( (array) ( $element['elements'] ?? array() ) ) ) {
				return false;
			}
		}
		return true;
	}

	/** Elementor does not notice a failed write, so compare what is on disk. */
	private static function css_stored( \Elementor\Core\Files\CSS\Post $css ): bool {
		$status = $css->get_meta()['status'] ?? '';
		if ( 'file' !== $status ) {
			return '' !== $status; // Printed inline, or the page has no styles.
		}
		clearstatcache( true, $css->get_path() );
		return is_file( $css->get_path() ) && file_get_contents( $css->get_path() ) === $css->get_content(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	/**
	 * Drop Elementor's page settings model of one post. Elementor keeps it for the whole process
	 * and forgets it only in its own save, so after an undo, which restores the meta directly, a
	 * long-running process would build with the old values. There is no public method for this.
	 */
	private static function forget_page_settings( int $post_id ): void {
		$class = '\Elementor\Core\Settings\Base\Manager';
		if ( ! property_exists( $class, 'models_cache' ) ) {
			return;
		}
		$manager  = \Elementor\Core\Settings\Manager::get_settings_managers( 'page' );
		$property = new \ReflectionProperty( $class, 'models_cache' );
		$models   = $property->getValue( $manager );
		unset( $models[ $post_id ] );
		$property->setValue( $manager, $models );
	}
}
