<?php
/**
 * Content mirror — export Elementor page/template content to git-trackable JSON
 * files under uploads/emcp-content-mirror-{20 hex}/, so an external VCS (the user's git/CI) can version and
 * diff page designs. The plugin never runs git itself.
 *
 * Complements AI-safe transactions: transactions are an in-DB recent-change
 * ledger + rollback; the mirror is durable, diffable, file-based history.
 *
 * @package EMCP_Tools
 * @since   3.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Writes/reads/restores the content mirror.
 *
 * @since 3.3.0
 */
class EMCP_Tools_Content_Mirror {

	const OPTION_ENABLED = 'emcp_tools_content_mirror_enabled';

	/**
	 * The folder is uploads/emcp-content-mirror-{20 hex}, a name from the auth
	 * salt (3.23.4, GHSA-c2mj-7378-vwp3 follow-up). The fixed uploads/emcp-content-mirror
	 * used before could be read on nginx and Caddy by guessing page-12-about.json;
	 * it moves over on the first wp-admin visit or write.
	 */
	const PREFIX     = 'emcp-content-mirror-';
	const LEGACY_DIR = 'emcp-content-mirror';
	const MARKER     = '.emcp-content-mirror';

	/** Files EMCP writes into the folder; anything else belongs to the owner (their .git included). */
	const OWN_FILES = array( self::MARKER, '.htaccess', 'web.config', 'index.php', 'index.html', 'README.txt' );

	/**
	 * Whether the on-save auto-export is enabled.
	 *
	 * @return bool
	 */
	public static function enabled(): bool {
		return '1' === (string) get_option( self::OPTION_ENABLED, '' );
	}

	/**
	 * Wire the on-save / on-delete hooks.
	 */
	public static function init(): void {
		add_action( 'save_post', array( __CLASS__, 'on_save_post' ), 40, 2 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete_post' ), 10, 1 );
	}

	/**
	 * Pure: the folder name for a salt.
	 *
	 * @param string $salt Auth salt.
	 */
	public static function folder_name( string $salt ): string {
		return self::PREFIX . substr( hash_hmac( 'sha256', 'emcp-content-mirror', $salt ), 0, 20 );
	}

	/** This site's uploads folder, '' when unavailable. */
	private static function uploads_base(): string {
		$up = wp_upload_dir( null, false );
		return empty( $up['basedir'] ) ? '' : rtrim( wp_normalize_path( (string) $up['basedir'] ), '/' );
	}

	/** Where the folder is or would be. Creates nothing. */
	private static function target_dir(): string {
		$base = self::uploads_base();
		if ( '' === $base ) {
			return '';
		}
		$dir = $base . '/' . self::folder_name( (string) wp_salt( 'auth' ) );
		if ( ! is_dir( $dir ) ) {
			// After a salt change, or a mirror deployed from another site: adopt the marked folder.
			foreach ( (array) glob( $base . '/' . self::PREFIX . '*', GLOB_ONLYDIR ) as $found ) {
				if ( is_file( $found . '/' . self::MARKER ) ) {
					return wp_normalize_path( (string) $found );
				}
			}
		}
		return $dir;
	}

	/** The old fixed folder, '' when uploads are unavailable. */
	public static function legacy_dir(): string {
		$base = self::uploads_base();
		return '' === $base ? '' : $base . '/' . self::LEGACY_DIR;
	}

	/**
	 * The mirror folder, created and protected. Only a write calls this; '' when it cannot be made.
	 */
	public static function dir(): string {
		self::migrate_legacy();
		$dir = self::target_dir();
		if ( '' === $dir || ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) ) {
			return '';
		}
		self::protect_dir( $dir );
		return $dir;
	}

	/**
	 * The folder reads use: the salted one, else the old one until it moves. Never creates it.
	 */
	public static function existing_dir(): string {
		$dir = self::target_dir();
		if ( '' !== $dir && is_dir( $dir ) ) {
			return $dir;
		}
		$legacy = self::legacy_dir();
		return '' !== $legacy && is_dir( $legacy ) ? $legacy : '';
	}

	/**
	 * Move the old fixed folder to the salted one. The whole folder is renamed when
	 * the new one does not exist yet, so an owner's .git moves with it; otherwise
	 * only exports the new folder lacks move, and the old folder goes once only
	 * EMCP's own files are left. A linked folder moves as the link; the files behind
	 * it belong to the owner, so nothing there is deleted.
	 */
	public static function migrate_legacy(): void {
		$legacy = self::legacy_dir();
		if ( '' === $legacy || ! is_dir( $legacy ) ) {
			return;
		}
		$target = self::target_dir();
		if ( '' === $target ) {
			return;
		}
		if ( ! file_exists( $target ) ) {
			if ( @rename( $legacy, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
				self::protect_dir( $target );
			}
			return;
		}
		if ( ! is_dir( $target ) ) {
			return;
		}
		foreach ( (array) glob( $legacy . '/*.json' ) as $file ) {
			$dest = $target . '/' . basename( (string) $file );
			if ( is_file( (string) $file ) && ! file_exists( $dest ) ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
				is_link( $legacy ) ? @copy( (string) $file, $dest ) : @rename( (string) $file, $dest );
			}
		}
		if ( is_link( $legacy ) ) {
			return;
		}
		$left = array_diff( (array) scandir( $legacy ), array( '.', '..' ), self::OWN_FILES );
		if ( empty( $left ) ) {
			foreach ( self::OWN_FILES as $own ) {
				if ( is_file( $legacy . '/' . $own ) ) {
					@unlink( $legacy . '/' . $own ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
				}
			}
			@rmdir( $legacy ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		}
	}

	/** wp-admin: move the old folder over. One is_dir() check when there is none. */
	public static function maybe_migrate(): void {
		$legacy = self::legacy_dir();
		if ( '' !== $legacy && is_dir( $legacy ) ) {
			self::migrate_legacy();
		}
	}

	/**
	 * For EMCP_Tools_Folder_Web_Check: the old fixed folder while it holds exports
	 * and reads no longer use it (the new folder exists beside it), else ''.
	 */
	public static function web_check_legacy_dir(): string {
		$legacy = self::legacy_dir();
		if ( '' === $legacy || ! is_dir( $legacy ) || wp_normalize_path( $legacy ) === wp_normalize_path( self::existing_dir() ) ) {
			return '';
		}
		return ! empty( glob( $legacy . '/*.json' ) ) ? $legacy : '';
	}

	/**
	 * For EMCP_Tools_Folder_Web_Check: the folder while it holds exports, else ''.
	 */
	public static function web_check_dir(): string {
		$dir = self::existing_dir();
		return '' !== $dir && ! empty( glob( $dir . '/*.json' ) ) ? $dir : '';
	}

	/**
	 * Pure: build the export payload for a post.
	 *
	 * @param array $post     { id, type, slug, title }.
	 * @param array $elements Elementor elements array.
	 * @return array
	 */
	public static function build_export( array $post, array $elements ): array {
		return array(
			'id'             => (int) ( $post['id'] ?? 0 ),
			'type'           => (string) ( $post['type'] ?? '' ),
			'slug'           => (string) ( $post['slug'] ?? '' ),
			'title'          => (string) ( $post['title'] ?? '' ),
			'elementor_data' => $elements,
			'exported_at'    => time(),
		);
	}

	/**
	 * Pure: a deterministic mirror filename.
	 *
	 * @param string $type Object type.
	 * @param int    $id   Post ID.
	 * @param string $slug Human slug (sanitized).
	 * @return string
	 */
	public static function file_name( string $type, int $id, string $slug ): string {
		$slug = strtolower( (string) preg_replace( '/[^A-Za-z0-9]+/', '-', $slug ) );
		$slug = trim( $slug, '-' );
		$base = $type . '-' . $id . ( '' !== $slug ? '-' . $slug : '' );
		return $base . '.json';
	}

	/**
	 * Keeps web servers that read these files from serving the mirror: it can hold
	 * private and draft pages (security report GHSA-8rqg). nginx ignores both files,
	 * so the folder stays reachable there by its predictable path.
	 *
	 * @since 3.23.1
	 *
	 * @param string $dir Mirror folder.
	 */
	public static function protect_dir( string $dir ): void {
		if ( ! class_exists( 'EMCP_Tools_File_Quarantine' ) && defined( 'EMCP_TOOLS_DIR' ) ) {
			require_once EMCP_TOOLS_DIR . 'includes/class-file-quarantine.php'; // Its deny rules.
		}
		$files = array(
			self::MARKER => "EMCP Tools content mirror.\n",
			'.htaccess'  => EMCP_Tools_File_Quarantine::htaccess_rules(),
			'web.config' => EMCP_Tools_File_Quarantine::web_config_rules(),
			'index.php'  => "<?php\n// Silence is golden.\n",
			'index.html' => '',
		);
		foreach ( $files as $name => $body ) {
			if ( ! is_file( $dir . '/' . $name ) ) {
				@file_put_contents( $dir . '/' . $name, $body ); // phpcs:ignore
			}
		}
	}

	/**
	 * The Elementor elements stored for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null Null when the stored data is damaged.
	 */
	private static function stored_elements( int $post_id ): ?array {
		$raw = get_post_meta( $post_id, '_elementor_data', true );
		if ( empty( $raw ) ) {
			return array();
		}
		$elements = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		return is_array( $elements ) ? $elements : null;
	}

	/**
	 * Whether a post holds an Elementor design: a template, a page in builder mode
	 * (even an empty one), or a page that still has its Elementor data. Elementor
	 * leaves an empty list on a page that was opened in it and switched back.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	private static function is_elementor_post( $post ): bool {
		return 'elementor_library' === $post->post_type
			|| 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true )
			|| array() !== self::stored_elements( (int) $post->ID );
	}

	/**
	 * Export one post to the mirror.
	 *
	 * Refuses a post without an Elementor design, and one whose data can't be read:
	 * an empty file would look like a backup and replace the good one.
	 *
	 * @param int $post_id Post ID.
	 * @return string|WP_Error Absolute file path, or error.
	 */
	public static function export_post( int $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'not_found', __( 'Post not found.', 'emcp-tools' ) );
		}
		if ( ! self::is_elementor_post( $post ) ) {
			return new WP_Error( 'not_elementor', __( 'This post is not built with Elementor, so there is no Elementor content to export.', 'emcp-tools' ) );
		}
		$type = ( 'elementor_library' === $post->post_type ) ? 'template' : 'page';

		if ( ! class_exists( 'EMCP_Tools_Data' ) ) {
			return new WP_Error( 'no_data_layer', __( 'The Elementor data layer is unavailable.', 'emcp-tools' ) );
		}
		try {
			$data     = new EMCP_Tools_Data();
			$elements = $data->get_page_data( $post_id );
			if ( array() === $elements && null === self::stored_elements( $post_id ) ) {
				$elements = new WP_Error( 'read_failed', __( 'The Elementor content of this post could not be read.', 'emcp-tools' ) ); // Damaged data reads as empty.
			}
		} catch ( \Throwable $ex ) {
			$elements = new WP_Error( 'read_failed', __( 'The Elementor content of this post could not be read.', 'emcp-tools' ) );
		}
		if ( is_wp_error( $elements ) ) {
			return $elements;
		}

		$payload = self::build_export(
			array(
				'id'    => $post_id,
				'type'  => $type,
				'slug'  => $post->post_name,
				'title' => get_the_title( $post_id ),
			),
			$elements
		);

		$dir = self::dir();
		if ( '' === $dir ) {
			return new WP_Error( 'mkdir_failed', __( 'Could not create the mirror directory.', 'emcp-tools' ) );
		}
		if ( ! is_file( $dir . '/.gitignore' ) ) {
			// Do NOT ignore json — this dir is meant to be committed. Keep a README hint.
			@file_put_contents( $dir . '/README.txt', "EMCP content mirror, commit the .json files to version your page designs.\n" ); // phpcs:ignore
		}

		$path  = $dir . '/' . self::file_name( $type, $post_id, (string) $post->post_name );
		$bytes = file_put_contents( $path, wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		if ( false === $bytes ) {
			return new WP_Error( 'write_failed', __( 'Could not write the mirror file.', 'emcp-tools' ) );
		}
		return $path;
	}

	/**
	 * Restore a post's Elementor content from its mirror file.
	 *
	 * @param int $post_id Post ID.
	 * @return true|WP_Error
	 */
	public static function restore_post( int $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'not_found', __( 'Post not found.', 'emcp-tools' ) );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'cannot_edit_post', __( 'You do not have permission to restore this post.', 'emcp-tools' ) );
		}
		$type = ( 'elementor_library' === $post->post_type ) ? 'template' : 'page';
		$dir  = self::existing_dir();
		$path = $dir . '/' . self::file_name( $type, $post_id, (string) $post->post_name );
		if ( '' === $dir || ! is_file( $path ) ) {
			return new WP_Error( 'no_export', __( 'No mirror file exists for this post.', 'emcp-tools' ) );
		}
		$decoded = json_decode( (string) file_get_contents( $path ), true );
		if ( ! is_array( $decoded ) || ! isset( $decoded['elementor_data'] ) || ! is_array( $decoded['elementor_data'] ) ) {
			return new WP_Error( 'bad_export', __( 'The mirror file is invalid.', 'emcp-tools' ) );
		}
		if ( ! class_exists( 'EMCP_Tools_Data' ) ) {
			return new WP_Error( 'no_data_layer', __( 'The Elementor data layer is unavailable.', 'emcp-tools' ) );
		}
		$data = new EMCP_Tools_Data();
		$res  = $data->save_page_data( $post_id, $decoded['elementor_data'] );
		return is_wp_error( $res ) ? $res : true;
	}

	/**
	 * Export all Elementor pages + templates.
	 *
	 * @return array{pages:int,templates:int}
	 */
	public static function export_all(): array {
		$counts = array( 'pages' => 0, 'templates' => 0 );

		$pages = new WP_Query( array(
			'post_type'      => array( 'page', 'post' ),
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array( array( 'key' => '_elementor_edit_mode', 'value' => 'builder' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
		) );
		foreach ( (array) $pages->posts as $id ) {
			if ( ! is_wp_error( self::export_post( (int) $id ) ) ) {
				++$counts['pages'];
			}
		}

		$templates = new WP_Query( array(
			'post_type'      => 'elementor_library',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		) );
		foreach ( (array) $templates->posts as $id ) {
			if ( ! is_wp_error( self::export_post( (int) $id ) ) ) {
				++$counts['templates'];
			}
		}

		return $counts;
	}

	/**
	 * save_post handler: auto-export when enabled.
	 *
	 * @param int          $post_id Post ID.
	 * @param WP_Post|null $post    Post.
	 */
	public static function on_save_post( $post_id, $post = null ): void {
		if ( ! self::enabled() ) {
			return;
		}
		$post_id = (int) $post_id;
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post_id ) ) {
			return;
		}
		$ptype = $post && isset( $post->post_type ) ? $post->post_type : ( function_exists( 'get_post_type' ) ? get_post_type( $post_id ) : '' );
		if ( 'elementor_library' === $ptype ) {
			self::export_post( $post_id );
		} elseif ( in_array( $ptype, array( 'page', 'post' ), true ) && 'builder' === get_post_meta( $post_id, '_elementor_edit_mode', true ) ) {
			self::export_post( $post_id );
		}
	}

	/**
	 * before_delete_post handler: remove the mirror file.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function on_delete_post( $post_id ): void {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return;
		}
		$type = ( 'elementor_library' === $post->post_type ) ? 'template' : 'page';
		$dir  = self::existing_dir();
		$path = $dir . '/' . self::file_name( $type, (int) $post_id, (string) $post->post_name );
		if ( '' !== $dir && is_file( $path ) ) {
			wp_delete_file( $path );
		}
	}
}
