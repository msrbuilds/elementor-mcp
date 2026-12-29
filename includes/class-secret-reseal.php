<?php
/**
 * Encrypts stored secrets again on sites without security keys in wp-config.php (3.24.1):
 * until 3.24.0 their key could be built from public text or lay in the database.
 *
 * @package EMCP_Tools
 * @since   3.24.1
 */

defined( 'ABSPATH' ) || exit;

/**
 * Re-encrypts stored secrets on sites without security keys in wp-config.php.
 */
final class EMCP_Tools_Secret_Reseal {

	/** Parts that are done: options, targets, ai. */
	public const DONE = 'emcp_tools_secrets_resealed';

	private const RETRY = 'emcp_tools_secrets_reseal_wait';

	/** On admin_init. Costs two constants on a site with keys of its own. */
	public static function maybe_run(): void {
		if ( EMCP_Tools_Secret::has_private_constants() || wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$done = (array) get_option( self::DONE, array() );
		$todo = array_diff( array( 'options', 'targets' ), $done );
		if ( class_exists( 'EMCP_Tools_Key_Crypto' ) && ! in_array( 'ai', $done, true ) ) {
			$todo[] = 'ai';
		}
		if ( ! $todo || get_transient( self::RETRY ) ) {
			return;
		}
		if ( ! EMCP_Tools_Secret::has_private_key() ) {
			set_transient( self::RETRY, 1, DAY_IN_SECONDS ); // The key file cannot be written.
			return;
		}
		foreach ( $todo as $part ) {
			if ( self::{$part}() ) {
				$done[] = $part;
			}
		}
		update_option( self::DONE, array_values( array_unique( $done ) ), true );
	}

	/** Each value only while it is still the one that was read: another process may refresh a token now. */
	private static function options(): bool {
		global $wpdb;
		$names = array( 'emcp_tools_unsplash_access_key', 'emcp_tools_pexels_api_key', 'emcp_tools_pixabay_api_key', 'emcp_tools_cloud_connection' );
		foreach ( array_keys( EMCP_Tools_Remote_Keys::providers() ) as $slug ) {
			$names[] = EMCP_Tools_Remote_Keys::option( $slug );
		}
		$ok = true;
		foreach ( $names as $name ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- compare and swap on the stored bytes.
			$old = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
			$new = is_string( $old ) ? EMCP_Tools_Secret::reseal( $old ) : null;
			if ( null !== $new ) {
				$ok = 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $new, $name, $old ) ) && $ok;
				wp_cache_delete( $name, 'options' );
			}
			// phpcs:enable
		}
		wp_cache_delete( 'alloptions', 'options' );
		return $ok;
	}

	/** Connector secrets of paired sites (Backup & Migrate). */
	private static function targets(): bool {
		global $wpdb;
		$table = $wpdb->prefix . 'emcp_migrate_targets';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed plugin table.
		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			return true;
		}
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table name; values are prepared.
		foreach ( (array) $wpdb->get_results( "SELECT id, secret_enc FROM `{$table}`" ) as $row ) {
			$new = EMCP_Tools_Secret::reseal( (string) $row->secret_enc );
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table name; values are prepared.
			if ( null !== $new && 1 !== $wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET secret_enc = %s WHERE id = %d AND secret_enc = %s", $new, $row->id, $row->secret_enc ) ) ) {
				return false;
			}
		}
		// phpcs:enable
		return true;
	}

	/** AI Chat keys, one map per user. */
	private static function ai(): bool {
		global $wpdb;
		$ok = true;
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s", 'emcp_tools_ai_keys' ) ) as $user ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$old = get_user_meta( (int) $user, 'emcp_tools_ai_keys', true );
			$new = $old;
			foreach ( is_array( $old ) ? $old : array() as $provider => $key ) {
				$new[ $provider ] = is_string( $key ) ? ( EMCP_Tools_Key_Crypto::reseal( $key ) ?? $key ) : $key;
			}
			if ( $new !== $old ) {
				$ok = (bool) update_user_meta( (int) $user, 'emcp_tools_ai_keys', $new, $old ) && $ok;
			}
		}
		if ( $ok && ! is_multisite() ) {
			delete_option( EMCP_Tools_Key_Crypto::FALLBACK_OPT );
		}
		return $ok;
	}
}
