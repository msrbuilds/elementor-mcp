<?php
/**
 * The options table, one row at a time, for the option editor (GitHub #233).
 *
 * The editor reads rows here with SQL, never through get_option(), which is cached for the
 * whole process and filtered by plugins. Tests swap the driver for an in-memory fake.
 *
 * @package EMCP_Tools
 * @since   3.23.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @since 3.23.4 */
class EMCP_Tools_Option_Rows {

	/** @var object|null */
	private static $driver = null;

	/** Use a driver (tests); null returns to the database. */
	public static function use_driver( ?object $driver ): void {
		self::$driver = $driver;
	}

	public static function driver(): object {
		if ( null === self::$driver ) {
			self::$driver = new self();
		}
		return self::$driver;
	}

	/** Stored option names equal to $name under the table's collation. @return string[] */
	public function names( string $name ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name = %s", $name ) ) );
	}

	/** The row, or null when it does not exist. @return array{value: string, autoload: string}|null */
	public function read( string $stored ): ?array {
		return $this->select( $stored, false );
	}

	/** The row, locked until the running transaction ends. Throws when the query fails. @return array{value: string, autoload: string}|null */
	public function lock( string $stored ): ?array {
		return $this->select( $stored, true );
	}

	/** Write the row's value and autoload exactly as given. */
	public function put( string $stored, string $value, string $autoload ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$done = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s, autoload = %s WHERE option_name = %s", $value, $autoload, $stored ) );
		return false !== $done && '' === (string) $wpdb->last_error;
	}

	/** Write the row's autoload exactly as given. */
	public function set_autoload( string $stored, string $autoload ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$done = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET autoload = %s WHERE option_name = %s", $autoload, $stored ) );
		return false !== $done && '' === (string) $wpdb->last_error;
	}

	/** Save through WordPress, as a settings screen does: sanitize filters and on-save actions run. */
	public function save( string $stored, array $value ): bool {
		return (bool) update_option( $stored, $value );
	}

	/** Drop this process's cached copies of the option. */
	public function forget( string $stored ): void {
		wp_cache_delete( $stored, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	/** Whether the options table can take part in a transaction (InnoDB). */
	public function transactional(): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$engine = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $wpdb->options ) );
		return 'innodb' === strtolower( $engine );
	}

	/** @return array{value: string, autoload: string}|null */
	private function select( string $stored, bool $for_update ): ?array {
		global $wpdb;
		$sql = $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $stored ) . ( $for_update ? ' FOR UPDATE' : '' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_row( $sql, ARRAY_A );
		if ( '' !== (string) $wpdb->last_error ) {
			// A failed locking read (lock wait timeout, deadlock) must never look like "no row".
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message for the caller, never printed as HTML; escaping would corrupt it.
			throw new RuntimeException( 'Reading option ' . $stored . ' failed: ' . $wpdb->last_error );
		}
		if ( ! is_array( $row ) ) {
			return null;
		}
		return array( 'value' => (string) $row['option_value'], 'autoload' => (string) $row['autoload'] );
	}
}
