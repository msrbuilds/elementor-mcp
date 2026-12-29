<?php
/**
 * Post meta that EMCP owns and must be able to rely on: snippet and Theme PHP code.
 *
 * WordPress looks a meta row up before it updates or deletes it, and keeps meta in
 * the object cache. On a site where a cache answers that lookup with "no row", an
 * update adds a second row and a delete removes nothing, while both look fine to
 * the caller (#182, #234). This class reads the rows from the database itself and
 * checks every write against them.
 *
 * @package EMCP_Tools
 * @since   3.24.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads, writes and deletes single-value post meta, checked in the database.
 *
 * @since 3.24.1
 */
class EMCP_Tools_Own_Meta {

	/**
	 * The stored values of some keys for some posts, in one query. A key with more
	 * than one row gives its latest one, which is the last value written.
	 *
	 * @param int[]    $post_ids Post IDs.
	 * @param string[] $keys     Meta keys.
	 * @return array<int,array<string,mixed>> Values by post ID, then key. Missing keys are left out.
	 */
	public static function read( array $post_ids, array $keys ): array {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $post_ids ) ) ) );
		$out = array_fill_keys( $ids, array() );

		if ( self::has_database() ) {
			foreach ( self::rows( $ids, $keys ) as $row ) {
				$out[ (int) $row['post_id'] ][ (string) $row['meta_key'] ] = self::decode( (string) $row['meta_value'] );
			}
			return $out;
		}

		// Unit tests without a database.
		foreach ( $ids as $id ) {
			foreach ( $keys as $key ) {
				$value = get_post_meta( $id, $key, true );
				if ( '' !== $value && null !== $value ) {
					$out[ $id ][ $key ] = $value;
				}
			}
		}
		return $out;
	}

	/**
	 * Store one value and make sure the database holds it, in a single row.
	 *
	 * @param int        $post_id Post ID.
	 * @param string     $key     Meta key.
	 * @param string|int $value   Value, not slashed.
	 * @return bool False when the database does not hold the value afterwards.
	 */
	public static function write( int $post_id, string $key, $value ): bool {
		update_post_meta( $post_id, $key, is_string( $value ) ? wp_slash( $value ) : $value );
		if ( ! self::has_database() ) {
			return true;
		}

		$want = (string) maybe_serialize( $value ); // As WordPress stores it: a text that looks serialized is wrapped.
		$rows = self::rows( array( $post_id ), array( $key ) );
		if ( self::holds( $rows, $want ) ) {
			return true;
		}

		global $wpdb;
		if ( ! $rows ) {
			add_post_meta( $post_id, $key, is_string( $value ) ? wp_slash( $value ) : $value );
		} else {
			$keep = array_pop( $rows );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
			if ( $want !== (string) $keep['meta_value'] ) {
				$wpdb->update( $wpdb->postmeta, array( 'meta_value' => $want ), array( 'meta_id' => (int) $keep['meta_id'] ) );
			}
			// phpcs:enable
			// The older rows go only once the kept one is right, so no copy of the code is lost.
			$now = self::rows( array( $post_id ), array( $key ) );
			if ( $now && $want === (string) end( $now )['meta_value'] ) {
				self::delete_rows( $rows );
			}
		}
		wp_cache_delete( $post_id, 'post_meta' );
		return self::holds( self::rows( array( $post_id ), array( $key ) ), $want );
	}

	/**
	 * Delete every row of a key.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 */
	public static function delete( int $post_id, string $key ): void {
		delete_post_meta( $post_id, $key );
		if ( self::has_database() ) {
			$rows = self::rows( array( $post_id ), array( $key ) );
			if ( $rows ) {
				self::delete_rows( $rows );
				wp_cache_delete( $post_id, 'post_meta' );
			}
		}
	}

	/**
	 * A stored value. These keys hold text and numbers only, so no object is ever created.
	 *
	 * @param string $raw Stored bytes.
	 * @return mixed
	 */
	private static function decode( string $raw ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions, WordPress.PHP.NoSilencedErrors
		return is_serialized( $raw ) ? @unserialize( trim( $raw ), array( 'allowed_classes' => false ) ) : $raw;
	}

	/**
	 * Whether the rows are exactly one row with the value.
	 *
	 * @param array  $rows Rows from rows().
	 * @param string $want Value.
	 */
	private static function holds( array $rows, string $want ): bool {
		return 1 === count( $rows ) && $want === (string) $rows[0]['meta_value'];
	}

	/**
	 * Delete rows by their ID.
	 *
	 * @param array $rows Rows from rows().
	 */
	private static function delete_rows( array $rows ): void {
		global $wpdb;
		foreach ( $rows as $row ) {
			$wpdb->delete( $wpdb->postmeta, array( 'meta_id' => (int) $row['meta_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * The rows as the database holds them, oldest first. The comment makes every
	 * query a new text, so a plugin that caches query results (W3 Total Cache's
	 * database cache) cannot answer with an older one.
	 *
	 * @param int[]    $ids  Post IDs.
	 * @param string[] $keys Meta keys.
	 * @return array[]
	 */
	private static function rows( array $ids, array $keys ): array {
		if ( ! $ids || ! $keys ) {
			return array();
		}
		global $wpdb;
		$id_marks  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$key_marks = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$unique    = bin2hex( random_bytes( 8 ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- Core table name and generated placeholders; values are prepared.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT meta_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN ({$id_marks}) AND meta_key IN ({$key_marks}) ORDER BY meta_id ASC /* emcp {$unique} */",
				array_merge( $ids, array_values( $keys ) )
			),
			ARRAY_A
		);
		// phpcs:enable
		return is_array( $rows ) ? $rows : array();
	}

	/** Unit tests run without a real database. */
	private static function has_database(): bool {
		global $wpdb;
		return class_exists( 'wpdb', false ) && $wpdb instanceof wpdb;
	}
}
