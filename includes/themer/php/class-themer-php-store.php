<?php
/**
 * EMCP Themer PHP Template Store — source of truth + sandbox.
 *
 * A private emcp_theme_php CPT holds each template's raw PHP, region type, and
 * validation report. Modeled on EMCP_Tools_PHP_Snippet_Store but region-oriented:
 * the executable file is compiled ONLY while a Themer post references the template
 * (see class-themer-php.php + the metabox). A draft has no runnable file on disk.
 *
 * @package EMCP_Tools
 * @since   3.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @since 3.1.0
 */
class EMCP_Tools_Themer_PHP_Store {

	const POST_TYPE       = 'emcp_theme_php';
	const META_CODE       = '_emcp_theme_php_code';
	const META_TYPE       = '_emcp_theme_php_type';
	const META_VALIDATION = '_emcp_theme_php_validation';
	const META_HASH       = '_emcp_theme_php_hash';
	const META_ERROR      = '_emcp_theme_php_error';

	/** The meta keys the store owns, read straight from the database. */
	const META_KEYS = array(
		self::META_CODE,
		self::META_TYPE,
		self::META_VALIDATION,
		self::META_HASH,
		self::META_ERROR,
	);

	/** Region types a template may target. `any` = attachable to any slot type. */
	const TYPES = array( 'header', 'footer', 'single', 'archive', 'any' );

	/** Reuses the shared snippet sandbox base; own subdir. */
	const SUBDIR = 'theme-php';

	// -------------------------------------------------------------------------
	// CPT + permissions
	// -------------------------------------------------------------------------

	public static function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'public'              => false,
				'publicly_queryable'  => false,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'capability_type'     => 'page',
				'map_meta_cap'        => true,
				'supports'            => array( 'title', 'author' ),
				'labels'              => array( 'name' => __( 'EMCP Theme PHP Templates', 'emcp-tools' ) ),
			)
		);
	}

	public static function can_edit(): bool {
		return current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' );
	}

	public static function can_read(): bool {
		return current_user_can( 'manage_options' );
	}

	private static function sanitize_type( $type ): string {
		$type = is_string( $type ) ? $type : '';
		return in_array( $type, self::TYPES, true ) ? $type : 'any';
	}

	/**
	 * The stored meta of one template, by key.
	 *
	 * @param int $id Template id.
	 */
	private static function stored_meta( int $id ): array {
		return EMCP_Tools_Own_Meta::read( array( $id ), self::META_KEYS )[ $id ] ?? array();
	}

	/**
	 * One stored value as a string ('' when the row is missing).
	 *
	 * @param array  $meta Meta by key, from stored_meta().
	 * @param string $key  Meta key.
	 */
	private static function meta( array $meta, string $key ): string {
		$value = $meta[ $key ] ?? '';
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Store values, each checked in the database.
	 *
	 * @param int                  $id     Template id.
	 * @param array<string,string> $values Values by meta key.
	 * @return true|WP_Error
	 */
	private static function persist_meta( int $id, array $values ) {
		foreach ( $values as $key => $value ) {
			if ( ! EMCP_Tools_Own_Meta::write( $id, $key, $value ) ) {
				return new WP_Error( 'not_saved', __( 'The database did not store the change. Read the template again before you use it.', 'emcp-tools' ) );
			}
		}
		return true;
	}

	// -------------------------------------------------------------------------
	// Sandbox paths
	// -------------------------------------------------------------------------

	public static function dir(): string {
		return EMCP_Tools_PHP_Snippet_Store::sandbox_dir() . '/' . self::SUBDIR;
	}

	public static function relative_php_path( int $id ): string {
		return self::SUBDIR . '/' . $id . '.php';
	}

	public static function php_path( int $id ): string {
		return EMCP_Tools_PHP_Snippet_Store::sandbox_dir() . '/' . self::relative_php_path( $id );
	}

	public static function manifest_path(): string {
		return EMCP_Tools_PHP_Snippet_Store::sandbox_dir() . '/theme-php-manifest.json';
	}

	public static function func_name( int $id ): string {
		return 'emcp_theme_php_' . $id;
	}

	// -------------------------------------------------------------------------
	// CRUD
	// -------------------------------------------------------------------------

	/**
	 * Create a DRAFT template. Validates; refuses parse errors + CRITICAL findings.
	 *
	 * @param array $args { title, code, type }.
	 * @return array|WP_Error Summary+code on success.
	 */
	public static function create_draft( array $args ) {
		if ( ! self::can_edit() ) {
			return new WP_Error( 'forbidden', __( 'You do not have permission to create PHP templates.', 'emcp-tools' ) );
		}
		$code       = isset( $args['code'] ) ? (string) $args['code'] : '';
		$validation = EMCP_Tools_PHP_Snippet_Validator::validate( $code );
		if ( ! $validation['valid'] ) {
			return new WP_Error( 'invalid_php', sprintf( /* translators: %s: parse error */ __( 'The template is not valid PHP: %s', 'emcp-tools' ), $validation['parse_error'] ), array( 'validation' => $validation ) );
		}
		if ( ! $validation['safe'] ) {
			return new WP_Error( 'unsafe_php', __( 'The template was blocked by the security validator (critical finding).', 'emcp-tools' ), array( 'validation' => $validation ) );
		}

		$title = isset( $args['title'] ) && '' !== trim( (string) $args['title'] )
			? sanitize_text_field( (string) $args['title'] )
			: __( 'PHP Template', 'emcp-tools' );

		$post_id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'draft',
				'post_title'  => $title,
				'post_author' => get_current_user_id(),
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		$saved = self::persist_meta(
			(int) $post_id,
			array(
				self::META_CODE       => $code,
				self::META_TYPE       => self::sanitize_type( $args['type'] ?? 'any' ),
				self::META_VALIDATION => (string) wp_json_encode( $validation ),
			)
		);
		if ( is_wp_error( $saved ) ) {
			wp_delete_post( (int) $post_id, true );
			return $saved;
		}

		return self::get( (int) $post_id );
	}

	/**
	 * Update a template's title/code/type; re-validates. If currently compiled,
	 * recompiles from the new code.
	 *
	 * @param int   $id   Template id.
	 * @param array $args Partial { title, code, type }.
	 * @return array|WP_Error
	 */
	public static function update( int $id, array $args ) {
		if ( ! self::can_edit() ) {
			return new WP_Error( 'forbidden', __( 'You do not have permission to update PHP templates.', 'emcp-tools' ) );
		}
		$post = get_post( $id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return new WP_Error( 'not_found', __( 'Template not found.', 'emcp-tools' ) );
		}

		$code       = array_key_exists( 'code', $args ) ? (string) $args['code'] : self::meta( self::stored_meta( $id ), self::META_CODE );
		$validation = EMCP_Tools_PHP_Snippet_Validator::validate( $code );
		if ( ! $validation['valid'] ) {
			return new WP_Error( 'invalid_php', sprintf( /* translators: %s: parse error */ __( 'The template is not valid PHP: %s', 'emcp-tools' ), $validation['parse_error'] ), array( 'validation' => $validation ) );
		}
		if ( ! $validation['safe'] ) {
			return new WP_Error( 'unsafe_php', __( 'The template was blocked by the security validator (critical finding).', 'emcp-tools' ), array( 'validation' => $validation ) );
		}

		if ( isset( $args['title'] ) && '' !== trim( (string) $args['title'] ) ) {
			wp_update_post(
				array(
					'ID'         => $id,
					'post_title' => sanitize_text_field( (string) $args['title'] ),
				)
			);
		}
		$values = array();
		if ( array_key_exists( 'code', $args ) ) {
			$values[ self::META_CODE ] = $code;
		}
		if ( array_key_exists( 'type', $args ) ) {
			$values[ self::META_TYPE ] = self::sanitize_type( $args['type'] );
		}
		$values[ self::META_VALIDATION ] = (string) wp_json_encode( $validation );
		$saved                           = self::persist_meta( $id, $values );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		EMCP_Tools_Own_Meta::delete( $id, self::META_ERROR );

		// Recompile in place if this template is currently compiled.
		if ( '' !== self::meta( self::stored_meta( $id ), self::META_HASH ) ) {
			self::ensure_compiled( $id );
		}

		return self::get( $id );
	}

	// -------------------------------------------------------------------------
	// Read
	// -------------------------------------------------------------------------

	/**
	 * Full record (summary + code + validation).
	 *
	 * @param int $id Template id.
	 * @return array|WP_Error
	 */
	public static function get( int $id ) {
		$meta    = self::stored_meta( $id );
		$summary = self::summary( $id, $meta );
		if ( is_wp_error( $summary ) ) {
			return $summary;
		}
		$summary['code']       = self::meta( $meta, self::META_CODE );
		$summary['validation'] = self::validation_from( $meta );
		return $summary;
	}

	/**
	 * Compact summary (no code body).
	 *
	 * @param int        $id   Template id.
	 * @param array|null $meta Its stored meta, or null to read it here.
	 * @return array|WP_Error
	 */
	public static function summary( int $id, ?array $meta = null ) {
		$post = get_post( $id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return new WP_Error( 'not_found', __( 'Template not found.', 'emcp-tools' ) );
		}
		if ( null === $meta ) {
			$meta = self::stored_meta( $id );
		}
		$type = self::meta( $meta, self::META_TYPE );
		return array(
			'template_id' => (int) $id,
			'title'       => (string) $post->post_title,
			'type'        => '' !== $type ? $type : 'any',
			'status'      => 'draft',
			'compiled'    => '' !== self::meta( $meta, self::META_HASH ),
			'last_error'  => self::meta( $meta, self::META_ERROR ),
			'updated'     => (string) $post->post_modified,
		);
	}

	public static function get_validation( int $id ): array {
		return self::validation_from( self::stored_meta( $id ) );
	}

	/**
	 * The validation report in a template's stored meta.
	 *
	 * @param array $meta Meta by key, from stored_meta().
	 */
	private static function validation_from( array $meta ): array {
		$raw = $meta[ self::META_VALIDATION ] ?? '';
		if ( empty( $raw ) ) {
			return array(
				'valid'       => true,
				'safe'        => true,
				'parse_error' => '',
				'findings'    => array(),
			);
		}
		$data = json_decode( (string) $raw, true );
		return is_array( $data ) ? $data : array(
			'valid'       => true,
			'safe'        => true,
			'parse_error' => '',
			'findings'    => array(),
		);
	}

	/**
	 * List templates, optionally filtered to a type (plus `any`).
	 *
	 * @param string $type '' | header | footer | single | archive | any.
	 * @return array<int,array>
	 */
	public static function list_templates( string $type = '' ): array {
		$query = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'draft',
				'posts_per_page' => 200,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
		$all   = EMCP_Tools_Own_Meta::read( wp_list_pluck( $query->posts, 'ID' ), self::META_KEYS );
		$out   = array();
		foreach ( $query->posts as $post ) {
			$summary = self::summary( (int) $post->ID, $all[ (int) $post->ID ] ?? array() );
			if ( is_wp_error( $summary ) ) {
				continue;
			}
			if ( '' !== $type && $summary['type'] !== $type && 'any' !== $summary['type'] ) {
				continue;
			}
			$out[] = $summary;
		}
		return $out;
	}

	/**
	 * Delete a template: decompile + remove the CPT post.
	 *
	 * @param int $id Template id.
	 * @return array|WP_Error
	 */
	public static function delete( int $id ) {
		if ( ! self::can_edit() ) {
			return new WP_Error( 'forbidden', __( 'You do not have permission to delete PHP templates.', 'emcp-tools' ) );
		}
		$post = get_post( $id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return new WP_Error( 'not_found', __( 'Template not found.', 'emcp-tools' ) );
		}
		self::decompile( $id );
		wp_delete_post( $id, true );
		return array(
			'success'     => true,
			'template_id' => $id,
		);
	}

	// -------------------------------------------------------------------------
	// Compile / manifest
	// -------------------------------------------------------------------------

	/**
	 * Ensure the sandbox subdir exists (reuses the snippet sandbox guards).
	 *
	 * @return true|WP_Error
	 */
	private static function ensure_dir() {
		$ensured = EMCP_Tools_PHP_Snippet_Store::ensure_sandbox();
		if ( is_wp_error( $ensured ) ) {
			return $ensured;
		}
		$dir = self::dir();
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'sandbox_unwritable', __( 'Could not create the PHP-template sandbox directory.', 'emcp-tools' ) );
		}
		self::write_file( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
		return true;
	}

	private static function write_file( string $path, string $contents ): bool {
		wp_mkdir_p( dirname( $path ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$ok = false !== file_put_contents( $path, $contents );
		if ( $ok && function_exists( 'opcache_invalidate' ) && '.php' === substr( $path, -4 ) ) {
			opcache_invalidate( $path, true );
		}
		return $ok;
	}

	private static function delete_file( string $path ): void {
		if ( file_exists( $path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			@unlink( $path );
			if ( function_exists( 'opcache_invalidate' ) ) {
				opcache_invalidate( $path, true );
			}
		}
	}

	/**
	 * Re-validate + wrap the code in a named function + write it, recording the hash.
	 *
	 * @param int $id Template id.
	 * @return true|WP_Error
	 */
	public static function ensure_compiled( int $id ) {
		$post = get_post( $id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return new WP_Error( 'not_found', __( 'Template not found.', 'emcp-tools' ) );
		}
		$code       = self::meta( self::stored_meta( $id ), self::META_CODE );
		$validation = EMCP_Tools_PHP_Snippet_Validator::validate( $code );
		if ( ! $validation['valid'] || ! $validation['safe'] ) {
			EMCP_Tools_Own_Meta::write( $id, self::META_VALIDATION, (string) wp_json_encode( $validation ) );
			return new WP_Error( 'compile_blocked', __( 'Cannot compile, the template fails validation.', 'emcp-tools' ), array( 'validation' => $validation ) );
		}

		$ensured = self::ensure_dir();
		if ( is_wp_error( $ensured ) ) {
			return $ensured;
		}

		$body = EMCP_Tools_PHP_Snippet_Validator::strip_tags( $code );
		$func = self::func_name( $id );
		$php  = "<?php\n"
			. EMCP_Tools_PHP_Snippet_Store::GUARD
			. "// EMCP Theme PHP Template {$id}, generated; edits fail the integrity check.\n"
			. "if ( ! function_exists( '{$func}' ) ) {\n"
			. "\tfunction {$func}() {\n"
			. $body . "\n"
			. "\t}\n"
			. "}\n";

		try {
			token_get_all( $php, TOKEN_PARSE );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'compile_failed', $e->getMessage() );
		}

		$path = self::php_path( $id );
		if ( ! self::write_file( $path, $php ) ) {
			return new WP_Error( 'write_failed', __( 'Could not write the template file to the sandbox.', 'emcp-tools' ) );
		}
		if ( ! EMCP_Tools_Own_Meta::write( $id, self::META_HASH, hash( 'sha256', $php ) ) ) {
			self::delete_file( $path );
			return new WP_Error( 'not_saved', __( 'The database did not store the template file\'s checksum, so the template cannot run.', 'emcp-tools' ) );
		}
		self::rebuild_manifest();
		return true;
	}

	/**
	 * Remove the compiled file + hash, and refresh the manifest.
	 *
	 * @param int $id Template id.
	 */
	public static function decompile( int $id ): void {
		self::delete_file( self::php_path( $id ) );
		EMCP_Tools_Own_Meta::delete( $id, self::META_HASH );
		self::rebuild_manifest();
	}

	/**
	 * How many Themer posts currently reference this template.
	 *
	 * @param int $id Template id.
	 * @return int
	 */
	public static function reference_count( int $id ): int {
		$q = new WP_Query(
			array(
				'post_type'      => EMCP_Tools_Themer_CPT::POST_TYPE,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => '_emcp_themer_php_template',
				'meta_value'     => (string) $id,
			)
		);
		return count( (array) $q->posts );
	}

	/**
	 * Compile when referenced by >=1 Themer post, else decompile. Idempotent.
	 *
	 * @param int $id Template id.
	 * @return true|WP_Error
	 */
	public static function sync_reference( int $id ) {
		if ( self::reference_count( $id ) > 0 ) {
			return self::ensure_compiled( $id );
		}
		self::decompile( $id );
		return true;
	}

	/**
	 * Rebuild the manifest: one entry per compiled (hash-present) template.
	 */
	public static function rebuild_manifest(): void {
		$query   = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'draft',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		$all     = EMCP_Tools_Own_Meta::read( $query->posts, array( self::META_HASH, self::META_TYPE ) );
		$entries = array();
		foreach ( $query->posts as $pid ) {
			$pid  = (int) $pid;
			$meta = $all[ $pid ] ?? array();
			$hash = self::meta( $meta, self::META_HASH );
			$type = self::meta( $meta, self::META_TYPE );
			if ( '' === $hash ) {
				continue;
			}
			$entries[] = array(
				'post_id'  => $pid,
				'func'     => self::func_name( $pid ),
				'php_path' => self::relative_php_path( $pid ),
				'hash'     => $hash,
				'type'     => '' !== $type ? $type : 'any',
			);
		}
		$ensured = self::ensure_dir();
		if ( ! is_wp_error( $ensured ) ) {
			self::write_file( self::manifest_path(), (string) wp_json_encode( $entries ) );
		}
	}

	/**
	 * Read the manifest.
	 *
	 * @return array<int,array>
	 */
	public static function read_manifest(): array {
		$path = self::manifest_path();
		if ( ! file_exists( $path ) ) {
			return array();
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$data = json_decode( (string) file_get_contents( $path ), true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Fatal-recovery target: record the error + decompile so the next request
	 * falls back to builder content.
	 *
	 * @param int    $id    Template id.
	 * @param string $error Captured error.
	 */
	public static function mark_error( int $id, string $error ): void {
		EMCP_Tools_Own_Meta::write( $id, self::META_ERROR, sanitize_text_field( $error ) );
		self::decompile( $id );
	}
}
