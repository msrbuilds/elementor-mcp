<?php
/**
 * get-option and patch-option (GitHub #233): read one option as JSON, change keys inside a
 * serialized array option by path.
 *
 * A confirm runs in one History transaction with the option row locked (SELECT ... FOR
 * UPDATE) from the MD5 check to the History record, so a plugin or an administrator saving the
 * same option waits instead of being overwritten. The write goes through update_option(), as a
 * settings screen does; autoload is put back as it was; the row is read back; and the History
 * entry (type option-bytes) is recorded before commit, so a write never lands without it. Undo
 * puts the exact stored bytes and autoload back under the same lock.
 *
 * @package EMCP_Tools
 * @since   3.23.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @since 3.23.4 */
final class EMCP_Tools_Option_Editor {

	const TYPE = 'option-bytes';

	/** Most paths named in a History summary. */
	const SUMMARY_PATHS = 3;

	/** Most differing paths reported in stored_differs. */
	const MAX_DIFFS = 50;

	/** @var EMCP_Tools_Lease|null */
	private static $lease = null;

	/** Use a lease (tests); null returns to the options table. */
	public static function use_lease( ?EMCP_Tools_Lease $lease ): void {
		self::$lease = $lease;
	}

	/** Lease name for one option: short and plain whatever bytes the name holds. */
	public static function lease_key( string $stored ): string {
		return 'option-' . md5( $stored );
	}

	/**
	 * get-option.
	 *
	 * @param array $input name, path?.
	 * @return array|WP_Error
	 */
	public static function get( array $input ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return self::forbidden();
		}
		$found = self::resolve( (string) ( $input['name'] ?? '' ) );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		if ( EMCP_Tools_Option_Value::read_denied( $found ) ) {
			return self::protected_option();
		}
		$row = self::rows()->read( $found );
		if ( null === $row ) {
			return self::not_found();
		}
		$out     = array(
			'name'     => $found,
			'autoload' => $row['autoload'],
			'md5'      => md5( $row['value'] ),
			'bytes'    => strlen( $row['value'] ),
		);
		$decoded = EMCP_Tools_Option_Value::decode( $row['value'] );
		if ( is_wp_error( $decoded ) ) {
			$plain = 'not_an_array' === $decoded->get_error_code() ? maybe_unserialize( $row['value'] ) : null;
			if ( 'not_an_array' === $decoded->get_error_code() && ! is_object( $plain ) && ! is_array( $plain ) ) {
				$out['type']  = EMCP_Tools_Option_Value::type_of( $plain );
				$out['value'] = $plain;
			}
			$out['editable'] = false;
			$out['refusal']  = $decoded->get_error_code();
			return $out;
		}
		$value = $decoded['value'];
		if ( isset( $input['path'] ) && is_array( $input['path'] ) && array() !== $input['path'] ) {
			list( $exists, $value ) = EMCP_Tools_Option_Value::at( $value, $input['path'] );
			if ( ! $exists ) {
				return new WP_Error( 'path_not_found', __( 'Nothing exists at that path.', 'emcp-tools' ), array( 'status' => 404 ) );
			}
		}
		$out['type']     = EMCP_Tools_Option_Value::type_of( $value );
		$out['value']    = $value;
		$out['editable'] = ! EMCP_Tools_Option_Value::write_denied( $found, self::roles_option() );
		if ( ! $out['editable'] ) {
			$out['refusal'] = 'protected_option';
		}
		return $out;
	}

	/**
	 * patch-option: a dry run, or with confirm the write.
	 *
	 * @param array $input name, changes, confirm?, if_md5?.
	 * @return array|WP_Error
	 */
	public static function patch( array $input ) {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'unfiltered_html' ) ) {
			return self::forbidden();
		}
		$confirm = ! empty( $input['confirm'] );
		$if_md5  = strtolower( (string) ( $input['if_md5'] ?? '' ) );
		if ( $confirm && ! preg_match( '/^[0-9a-f]{32}$/', $if_md5 ) ) {
			return new WP_Error( 'invalid_changes', __( 'confirm needs if_md5: the md5 that get-option or the dry run gave.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$found = self::resolve( (string) ( $input['name'] ?? '' ) );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		if ( EMCP_Tools_Option_Value::write_denied( $found, self::roles_option() ) ) {
			return self::protected_option();
		}
		$changes = is_array( $input['changes'] ?? null ) ? $input['changes'] : array();
		if ( ! $confirm ) {
			return self::dry_run( $found, $changes );
		}
		return self::confirm( $found, $changes, $if_md5 );
	}

	/** @return array|WP_Error */
	private static function dry_run( string $name, array $changes ) {
		$row = self::rows()->read( $name );
		if ( null === $row ) {
			return self::not_found();
		}
		$plan = self::plan( $row, $changes );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		return array(
			'name'         => $name,
			'dry_run'      => true,
			'md5'          => md5( $row['value'] ),
			'autoload'     => $row['autoload'],
			'would_change' => $plan['value'] !== $plan['current'],
			'changes'      => $plan['changes'],
		);
	}

	/** @return array|WP_Error */
	private static function confirm( string $name, array $changes, string $if_md5 ) {
		$rows = self::rows();
		if ( ! $rows->transactional() ) {
			return self::not_transactional();
		}
		$lease = self::lease();
		$key   = self::lease_key( $name );
		$owner = 'option-editor-' . wp_generate_uuid4();
		if ( ! $lease->acquire( $key, $owner, 120 ) ) {
			return new WP_Error( 'option_busy', __( 'Another EMCP call is changing this option. Try again in a moment.', 'emcp-tools' ), array( 'status' => 409 ) );
		}
		$boundary = new EMCP_Tools_Option_Boundary();
		$state    = array(
			'before'   => null,
			'saved'    => false,
			'intended' => null,
			'plan'     => null,
		);
		try {
			$out = EMCP_Tools_Change_Log::transaction(
				static function () use ( $rows, $name, $changes, $if_md5, $boundary, &$state ) {
					return self::confirm_locked( $rows, $name, $changes, $if_md5, $boundary, $state );
				}
			);
			if ( null !== $boundary->seen() && null !== $state['before'] ) {
				$out = self::after_foreign_commit( $name, $state );
			}
		} finally {
			$lease->release( $key, $owner );
			$rows->forget( $name );
		}
		if ( is_wp_error( $out ) && 'transaction_failed' === $out->get_error_code() ) {
			$out = new WP_Error( 'write_failed', $out->get_error_message(), array( 'status' => 500 ) );
		}
		if ( is_wp_error( $out ) && $state['saved'] && 'partial_write' !== $out->get_error_code() ) {
			// update_option() ran and was rolled back: anything its hooks did outside the database stays.
			$data                               = (array) $out->get_error_data();
			$data['hook_side_effects_possible'] = true;
			$out                                = new WP_Error( $out->get_error_code(), $out->get_error_message(), $data );
		}
		return $out;
	}

	/** The confirm's work inside the transaction. @return array|WP_Error */
	private static function confirm_locked( object $rows, string $name, array $changes, string $if_md5, EMCP_Tools_Option_Boundary $boundary, array &$state ) {
		$row = $rows->lock( $name );
		if ( null === $row ) {
			return self::not_found();
		}
		if ( md5( $row['value'] ) !== $if_md5 ) {
			return new WP_Error(
				'value_changed',
				__( 'The option changed since you read it, so nothing was written. Read it again and send the new md5.', 'emcp-tools' ),
				array(
					'status' => 409,
					'md5'    => md5( $row['value'] ),
				)
			);
		}
		$plan = self::plan( $row, $changes );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		if ( $plan['value'] === $plan['current'] ) {
			return array(
				'name'      => $name,
				'written'   => false,
				'no_change' => true,
				'md5'       => md5( $row['value'] ),
				'autoload'  => $row['autoload'],
				'changes'   => $plan['changes'],
			);
		}
		$state['before']   = $row;
		$state['intended'] = $plan['value'];
		$state['plan']     = $plan;

		$rows->forget( $name );
		$state['saved'] = true;
		$boundary->start();
		try {
			$rows->save( $name, $plan['value'] );
		} catch ( \Throwable $e ) {
			return new WP_Error(
				'write_failed',
				__( 'A plugin hook failed while the option was being saved, so the change was rolled back and the option is as it was.', 'emcp-tools' ),
				array(
					'status'                     => 500,
					'hook_class'                 => get_class( $e ),
					'hook_message'               => substr( $e->getMessage(), 0, 300 ),
					'hook_side_effects_possible' => true,
				)
			);
		} finally {
			$boundary->stop();
		}
		if ( null !== $boundary->seen() ) {
			return new WP_Error( 'transaction_ended', 'A hook ended the transaction.' );
		}

		$after = $rows->lock( $name );
		if ( null === $after || $after['value'] === $row['value'] ) {
			return new WP_Error(
				'write_failed',
				__( 'WordPress stored nothing for this change, so nothing was written.', 'emcp-tools' ),
				array(
					'status'                     => 500,
					'hook_side_effects_possible' => true,
				)
			);
		}
		if ( $after['autoload'] !== $row['autoload'] ) {
			$rows->set_autoload( $name, $row['autoload'] );
			$after['autoload'] = $row['autoload'];
		}
		$report = self::report( $plan, $after['value'] );
		$id     = self::record( $name, $row, $after, $plan );
		if ( '' === $id ) {
			return new WP_Error( 'history_unavailable', __( 'History could not record this change, so it was rolled back and nothing changed. Try again.', 'emcp-tools' ), array( 'status' => 503 ) );
		}
		$out = array(
			'name'      => $name,
			'written'   => true,
			'md5'       => md5( $after['value'] ),
			'autoload'  => $after['autoload'],
			'changes'   => $report['changes'],
			'change_id' => $id,
		);
		if ( $report['differs'] ) {
			$out['stored_differs'] = $report['differs'];
		}
		return $out;
	}

	/**
	 * A plugin hook ended EMCP's transaction from inside update_option(): what is in the row
	 * now stays as the database has it. Record it, or put the before bytes back.
	 *
	 * @return WP_Error partial_write.
	 */
	private static function after_foreign_commit( string $name, array $state ): WP_Error {
		$rows   = self::rows();
		$before = $state['before'];
		$now    = $rows->read( $name );
		if ( null === $now || $now['value'] === $before['value'] ) {
			return new WP_Error(
				'write_failed',
				__( 'A plugin hook ended the save early and the option is as it was.', 'emcp-tools' ),
				array(
					'status'                     => 500,
					'hook_side_effects_possible' => true,
				)
			);
		}
		if ( $now['autoload'] !== $before['autoload'] ) {
			$rows->set_autoload( $name, $before['autoload'] );
			$now['autoload'] = $before['autoload'];
		}
		$id = self::record( $name, $before, $now, $state['plan'] );
		if ( '' !== $id ) {
			return new WP_Error(
				'partial_write',
				__( 'A plugin hook ended the database transaction while the option was saved. The change is stored and recorded in History, where it can be undone.', 'emcp-tools' ),
				array(
					'status'    => 500,
					'change_id' => $id,
					'md5'       => md5( $now['value'] ),
				)
			);
		}
		$back = $rows->put( $name, $before['value'], $before['autoload'] );
		$rows->forget( $name );
		$read = $rows->read( $name );
		$ok   = $back && null !== $read && $read['value'] === $before['value'] && $read['autoload'] === $before['autoload'];
		return new WP_Error(
			'partial_write',
			$ok
				? __( 'A plugin hook ended the database transaction while the option was saved, and History could not record it, so the option was put back as it was.', 'emcp-tools' )
				: __( 'A plugin hook ended the database transaction while the option was saved, History could not record it, and putting it back failed. before_md5 names the value to restore.', 'emcp-tools' ),
			array(
				'status'     => 500,
				'recovered'  => $ok,
				'before_md5' => md5( $before['value'] ),
			)
		);
	}

	/** Record the History entry. @return string Change id, '' when not recorded. */
	private static function record( string $name, array $before, array $after, array $plan ): string {
		$rb    = array(
			'type'           => self::TYPE,
			'transactional'  => true,
			'option'         => $name,
			'after_md5'      => md5( $after['value'] ),
			'after_autoload' => $after['autoload'],
		);
		$heavy = array(
			'before_value'    => $before['value'],
			'before_autoload' => $before['autoload'],
		);
		$rb    = class_exists( 'EMCP_Tools_Change_Recorder' ) ? EMCP_Tools_Change_Recorder::attach_before( $rb, $heavy ) : array_merge( $rb, $heavy );
		$paths = array();
		foreach ( array_slice( $plan['changes'], 0, self::SUMMARY_PATHS ) as $c ) {
			$paths[] = implode( ' > ', array_map( 'strval', $c['path'] ) );
		}
		if ( count( $plan['changes'] ) > self::SUMMARY_PATHS ) {
			$paths[] = '...';
		}
		return (string) EMCP_Tools_Change_Log::record(
			array(
				'domain'   => 'database',
				'action'   => 'patch-option',
				'target'   => 'option ' . $name,
				/* translators: 1: changed paths, 2: option name. */
				'summary'  => sprintf( __( 'Changed %1$s in option %2$s', 'emcp-tools' ), implode( ', ', $paths ), $name ),
				'rollback' => $rb,
			)
		);
	}

	/**
	 * Hook the undo lease. Safe to call more than once.
	 */
	public static function boot(): void {
		if ( function_exists( 'has_filter' ) && false === has_filter( 'emcp_tools_change_rollback_leases', array( __CLASS__, 'leases_for_rollback' ) ) ) {
			add_filter( 'emcp_tools_change_rollback_leases', array( __CLASS__, 'leases_for_rollback' ), 10, 2 );
		}
	}

	/**
	 * The option's lease for an undo of an option-bytes entry, so an undo and a confirm of the
	 * same option never run at once.
	 *
	 * @param array $keys  Lease names so far.
	 * @param array $entry History entry.
	 * @return array
	 */
	public static function leases_for_rollback( $keys, $entry ): array {
		$keys = (array) $keys;
		$rb   = is_array( $entry ) && isset( $entry['rollback'] ) && is_array( $entry['rollback'] ) ? $entry['rollback'] : array();
		if ( self::TYPE === ( $rb['type'] ?? '' ) && isset( $rb['option'] ) ) {
			$keys[] = self::lease_key( (string) $rb['option'] );
		}
		return $keys;
	}

	/**
	 * Undo of patch-option: put the exact stored bytes and autoload back. Runs inside the change
	 * log's transaction (the entry is transactional) and writes the row directly, so no plugin
	 * hook runs. Without force, the row must still hold what the write left.
	 *
	 * @param array $rb    Rollback payload with the before-image merged in.
	 * @param bool  $force Overwrite a row that changed since.
	 * @return true|WP_Error
	 */
	public static function rollback( array $rb, bool $force ) {
		global $wpdb;
		if ( class_exists( 'EMCP_Tools_Database_Guard' ) && isset( $wpdb->options ) && EMCP_Tools_Database_Guard::is_protected( (string) $wpdb->options ) ) {
			return new WP_Error( 'protected_table', __( 'This site has protected its options table from EMCP database tools.', 'emcp-tools' ), array( 'status' => 403 ) );
		}
		$name = (string) ( $rb['option'] ?? '' );
		if ( '' === $name || ! isset( $rb['before_value'], $rb['before_autoload'] ) || ! is_string( $rb['before_value'] ) ) {
			return new WP_Error( 'rollback_failed', __( 'The before-image of this option change is missing.', 'emcp-tools' ) );
		}
		$before   = (string) $rb['before_value'];
		$autoload = (string) $rb['before_autoload'];
		$rows     = self::rows();
		EMCP_Tools_Change_Log::after_exit(
			static function ( $result ) use ( $rows, $name ) {
				$rows->forget( $name );
				return $result;
			}
		);
		$row = $rows->lock( $name );
		if ( null === $row ) {
			return self::not_found();
		}
		if ( ! $force && ( ! hash_equals( (string) ( $rb['after_md5'] ?? '' ), md5( $row['value'] ) ) || (string) ( $rb['after_autoload'] ?? '' ) !== $row['autoload'] ) ) {
			return new WP_Error( 'conflict', __( 'This option has changed since the recorded change. Roll back anyway with force to overwrite the newer value.', 'emcp-tools' ), array( 'status' => 409 ) );
		}
		if ( $row['value'] === $before && $row['autoload'] === $autoload ) {
			return true;
		}
		if ( ! $rows->put( $name, $before, $autoload ) ) {
			return new WP_Error( 'rollback_failed', __( 'The option could not be written back.', 'emcp-tools' ) );
		}
		$check = $rows->lock( $name );
		if ( null === $check || $check['value'] !== $before || $check['autoload'] !== $autoload ) {
			return new WP_Error( 'rollback_failed', __( 'The option did not read back as it was before the change, so the undo was cancelled.', 'emcp-tools' ) );
		}
		return true;
	}

	/** Decode and apply. @return array{current: array, value: array, changes: array}|WP_Error */
	private static function plan( array $row, array $changes ) {
		$decoded = EMCP_Tools_Option_Value::decode( $row['value'] );
		if ( is_wp_error( $decoded ) ) {
			return $decoded;
		}
		$applied = EMCP_Tools_Option_Value::apply( $decoded['value'], $changes );
		if ( is_wp_error( $applied ) ) {
			return $applied;
		}
		return array(
			'current' => $decoded['value'],
			'value'   => $applied['value'],
			'changes' => $applied['changes'],
		);
	}

	/** Per-change results against what was stored, and the paths where stored differs from intended. */
	private static function report( array $plan, string $stored_raw ): array {
		$stored  = EMCP_Tools_Option_Value::decode( $stored_raw );
		$stored  = is_wp_error( $stored ) ? null : $stored['value'];
		$changes = $plan['changes'];
		foreach ( $changes as $i => $c ) {
			if ( null === $stored ) {
				$changes[ $i ]['warnings'][] = 'change_not_stored';
				continue;
			}
			// Judged against the whole planned value, so a list delete (later items move up) and
			// several changes to one path are not reported as lost.
			$kept = EMCP_Tools_Option_Value::at( $stored, $c['path'] ) === EMCP_Tools_Option_Value::at( $plan['value'], $c['path'] );
			if ( ! $kept ) {
				$changes[ $i ]['warnings'][] = 'change_not_stored';
			}
		}
		$differs = array();
		if ( null === $stored ) {
			$differs[] = array();
		} elseif ( $stored !== $plan['value'] ) {
			self::diff( $plan['value'], $stored, array(), $differs );
		}
		return array(
			'changes' => $changes,
			'differs' => $differs,
		);
	}

	/** Paths where two values differ, leaves first, at most MAX_DIFFS. */
	private static function diff( $want, $got, array $path, array &$out ): void {
		if ( count( $out ) >= self::MAX_DIFFS || $want === $got ) {
			return;
		}
		if ( ! is_array( $want ) || ! is_array( $got ) ) {
			$out[] = $path;
			return;
		}
		foreach ( array_unique( array_merge( array_keys( $want ), array_keys( $got ) ) ) as $k ) {
			if ( ! array_key_exists( $k, $want ) || ! array_key_exists( $k, $got ) ) {
				if ( count( $out ) < self::MAX_DIFFS ) {
					$out[] = array_merge( $path, array( $k ) );
				}
				continue;
			}
			self::diff( $want[ $k ], $got[ $k ], array_merge( $path, array( $k ) ), $out );
		}
	}

	/** The stored name for a requested one, or why it is refused. @return string|WP_Error */
	private static function resolve( string $name ) {
		global $wpdb;
		if ( class_exists( 'EMCP_Tools_Database_Guard' ) && isset( $wpdb->options ) && EMCP_Tools_Database_Guard::is_protected( (string) $wpdb->options ) ) {
			return new WP_Error( 'protected_table', __( 'This site has protected its options table from EMCP database tools.', 'emcp-tools' ), array( 'status' => 403 ) );
		}
		$refusal = EMCP_Tools_Option_Value::name_refusal( $name );
		if ( null !== $refusal ) {
			return $refusal;
		}
		$names = self::rows()->names( $name );
		if ( array() === $names ) {
			return self::not_found();
		}
		if ( 1 !== count( $names ) || $names[0] !== $name ) {
			return new WP_Error(
				'option_name_mismatch',
				__( 'The option is stored under a different spelling. Repeat the call with stored_name.', 'emcp-tools' ),
				array(
					'status'      => 400,
					'stored_name' => (string) $names[0],
				)
			);
		}
		return $names[0];
	}

	private static function roles_option(): string {
		global $wpdb;
		return (string) ( $wpdb->prefix ?? 'wp_' ) . 'user_roles';
	}

	private static function rows(): object {
		return EMCP_Tools_Option_Rows::driver();
	}

	private static function lease(): EMCP_Tools_Lease {
		if ( null === self::$lease ) {
			self::$lease = new EMCP_Tools_Lease();
		}
		return self::$lease;
	}

	private static function forbidden(): WP_Error {
		return new WP_Error( 'forbidden', __( 'Changing options needs the manage_options and unfiltered_html capabilities.', 'emcp-tools' ), array( 'status' => 403 ) );
	}

	private static function protected_option(): WP_Error {
		return new WP_Error( 'protected_option', __( 'EMCP does not read or change this option: WordPress core settings, salts, licence data and EMCP\'s own settings are protected.', 'emcp-tools' ), array( 'status' => 403 ) );
	}

	private static function not_found(): WP_Error {
		return new WP_Error( 'option_not_found', __( 'No option with that name exists. This tool does not create options.', 'emcp-tools' ), array( 'status' => 404 ) );
	}

	private static function not_transactional(): WP_Error {
		return new WP_Error( 'not_transactional', __( 'The options table or History cannot run this change in a database transaction (InnoDB is needed), so nothing was written.', 'emcp-tools' ), array( 'status' => 503 ) );
	}
}

/**
 * Notices a transaction-control statement another plugin sends while update_option() runs:
 * a COMMIT or START TRANSACTION there ends EMCP's transaction underneath it.
 *
 * @since 3.23.4
 */
final class EMCP_Tools_Option_Boundary {

	/** Statements that end or commit a transaction, DDL included (MySQL commits implicitly before it). */
	const PATTERN = '/^\s*(START\s+TRANSACTION|BEGIN|COMMIT|ROLLBACK|SAVEPOINT|RELEASE|SET\s+(SESSION\s+|@@(SESSION\.)?)?autocommit|LOCK\s+TABLES|UNLOCK\s+TABLES|CREATE|ALTER|DROP|RENAME|TRUNCATE)\b/i';

	/** @var string|null */
	private $seen = null;

	/** @var bool */
	private $active = false;

	public function start(): void {
		if ( ! $this->active ) {
			add_filter( 'query', array( $this, 'on_query' ), PHP_INT_MAX );
			$this->active = true;
		}
	}

	public function stop(): void {
		if ( $this->active ) {
			remove_filter( 'query', array( $this, 'on_query' ), PHP_INT_MAX );
			$this->active = false;
		}
	}

	/** @param mixed $sql */
	public function on_query( $sql ) {
		if ( $this->active && null === $this->seen && is_string( $sql ) && ! ( class_exists( 'EMCP_Tools_Change_WPDB_Transaction' ) && EMCP_Tools_Change_WPDB_Transaction::sending() ) && preg_match( self::PATTERN, $sql ) ) {
			$this->seen = substr( $sql, 0, 200 );
		}
		return $sql;
	}

	public function seen(): ?string {
		return $this->seen;
	}
}
