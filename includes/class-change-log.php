<?php
/**
 * Unified change ledger + rollback dispatcher (AI-safe transactions).
 *
 * A single recorder every write site calls, storing lightweight rollback-capable
 * entries in one capped option, plus a rollback dispatcher that undoes an entry
 * via the right mechanism (re-save prior Elementor data, restore/delete a file
 * backup, or inverse a $wpdb write from a before-image).
 *
 * @package EMCP_Tools
 * @since   3.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The storage layer is loaded here, not by the bootstrap, because standalone
// fixtures load the ledger on its own.
require_once __DIR__ . '/changes/class-change-names.php';
require_once __DIR__ . '/changes/interface-change-storage.php';
require_once __DIR__ . '/changes/class-change-codec.php';
require_once __DIR__ . '/changes/class-change-memory-filter.php';
require_once __DIR__ . '/changes/class-change-wpdb-storage.php';
require_once __DIR__ . '/changes/class-change-store.php';
require_once __DIR__ . '/changes/class-change-cutover.php';
require_once __DIR__ . '/changes/class-change-notices.php';
require_once __DIR__ . '/changes/class-change-sessions.php';
require_once __DIR__ . '/changes/class-change-retention.php';
require_once __DIR__ . '/changes/class-db-rows.php';
require_once __DIR__ . '/changes/class-db-change.php';
require_once __DIR__ . '/changes/class-change-diff.php';
require_once __DIR__ . '/changes/class-change-transaction.php';

/**
 * The change ledger.
 *
 * @since 3.3.0
 */
class EMCP_Tools_Change_Log {

	const OPTION    = 'emcp_tools_changelog';
	const MAX_COUNT = 500;     // Option store only: the table has retention instead.
	const MAX_BYTES = 2097152; // Option store only.

	/**
	 * When true, record() is a no-op. Set during rollback so the rollback's own
	 * write (e.g. re-saving Elementor data) does not create a spurious entry.
	 *
	 * @var bool
	 */
	public static $suppress = false;

	/** @var EMCP_Tools_Change_Store|null */
	private static $store = null;

	/** @var object|null Transaction driver (supported, begin, commit, rollback); null is $wpdb. */
	private static $tx = null;

	/** @var bool Whether transaction() is running. */
	private static $in_tx = false;

	/** @var callable[] Work for after the running transaction commits. */
	private static $after_commit = array();

	/** @var callable[] Checks run after the transaction's work and before its COMMIT. */
	private static $before_commit = array();

	/** @var callable[] Work for after the running transaction ends, however it ends. */
	private static $after_exit = array();

	/** @var EMCP_Tools_Lease|null Lease store for rollback leases (tests); null is the options table. */
	private static $rollback_lease = null;

	/** @var string Owner of the leases the running rollback holds, '' when none. */
	private static $rollback_owner = '';

	/** @var string Id of the entry the running rollback undoes, '' when none. */
	private static $rollback_entry = '';

	/** @var WP_Error|null Why the last delete() or clear() did nothing. */
	private static $last_error = null;

	/**
	 * Use a storage (tests and the live acceptance); null returns to $wpdb.
	 *
	 * @param EMCP_Tools_Change_Storage|null $s     Storage.
	 * @param EMCP_Tools_Lease|null          $lease Lease for the migration guard.
	 */
	public static function use_storage( ?EMCP_Tools_Change_Storage $s, ?EMCP_Tools_Lease $lease = null ): void {
		self::$store = $s ? new EMCP_Tools_Change_Store( $s, $lease ) : null;
	}

	/**
	 * Use a transaction driver (tests); null returns to $wpdb.
	 *
	 * @since 3.19.0
	 * @param object|null $driver supported(): bool, begin(): bool, commit(): bool, rollback(): void.
	 */
	public static function use_transaction( ?object $driver ): void {
		self::$tx = $driver;
	}

	private static function tx(): object {
		if ( null === self::$tx ) {
			self::$tx = new EMCP_Tools_Change_WPDB_Transaction();
		}
		return self::$tx;
	}

	/**
	 * Whether the caller runs inside transaction(): lock and write, never start, commit or roll back.
	 *
	 * @since 3.19.0
	 */
	public static function in_transaction(): bool {
		return self::$in_tx;
	}

	/**
	 * Queue work for after the running transaction commits; discarded when it rolls back.
	 * Outside a transaction the work runs at once.
	 *
	 * @since 3.19.0
	 * @param callable $fn Work.
	 */
	public static function after_commit( callable $fn ): void {
		if ( ! self::$in_tx ) {
			$fn();
			return;
		}
		self::$after_commit[] = $fn;
	}

	/**
	 * Run $fn inside one database transaction on the History connection, so the writes it makes
	 * and the History entries it records commit together or not at all. A WP_Error from $fn, or a
	 * throw, rolls back; so does $rollback_only (a dry run). After a commit the after_commit()
	 * queue runs; a throwing callback is reported as hook_error on an array result and never
	 * undoes the commit.
	 *
	 * @since 3.19.0
	 * @param callable $fn            Work; returns its result or a WP_Error.
	 * @param bool     $rollback_only Roll back even on success.
	 * @return mixed|WP_Error not_transactional, transaction_active, commit_failed or $fn's error.
	 */
	public static function transaction( callable $fn, bool $rollback_only = false ) {
		if ( self::$in_tx ) {
			return new WP_Error( 'transaction_active', __( 'A History transaction is already running.', 'emcp-tools' ) );
		}
		$tx = self::tx();
		if ( ! $tx->supported() || ! $tx->begin() ) {
			return new WP_Error( 'not_transactional', __( 'History cannot run this change in a database transaction right now: its table is not ready or does not support transactions. Try again once the History upgrade has finished.', 'emcp-tools' ) );
		}
		$exit   = array();
		$result = self::run_transaction( $tx, $fn, $rollback_only, $exit );
		// Snapshot taken before running: a callback may start another transaction().
		foreach ( $exit as $work ) {
			try {
				$result = $work( $result );
			} catch ( \Throwable $e ) {
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					error_log( 'EMCP Tools: a callback after a History transaction failed: ' . get_class( $e ) . ': ' . $e->getMessage() );
				}
			}
		}
		return $result;
	}

	/**
	 * Check run after the transaction's work succeeded and right before its COMMIT. A WP_Error,
	 * or a throw (transaction_failed), rolls the transaction back and becomes its result.
	 *
	 * @since 3.23.0
	 * @param callable $fn (): true|WP_Error.
	 */
	public static function before_commit( callable $fn ): void {
		if ( self::$in_tx ) {
			self::$before_commit[] = $fn;
		}
	}

	/**
	 * Work for after the running transaction has committed or rolled back, whatever ended it.
	 * Each callback receives the transaction's result and returns the result transaction()
	 * hands back; it may start its own transaction. Outside a transaction it runs at once.
	 *
	 * @since 3.23.0
	 * @param callable $fn ( mixed $result ): mixed.
	 */
	public static function after_exit( callable $fn ): void {
		if ( ! self::$in_tx ) {
			$fn( null );
			return;
		}
		self::$after_exit[] = $fn;
	}

	/** Use a lease for rollback leases (tests); null returns to the options table. @since 3.23.0 */
	public static function use_rollback_lease( ?EMCP_Tools_Lease $lease ): void {
		self::$rollback_lease = $lease;
	}

	/** The lease that rollback leases go through. @since 3.23.0 */
	public static function rollback_lease(): EMCP_Tools_Lease {
		if ( null === self::$rollback_lease ) {
			self::$rollback_lease = new EMCP_Tools_Lease();
		}
		return self::$rollback_lease;
	}

	/** Id of the entry the running rollback undoes ('' when none). @since 3.23.0 */
	public static function rollback_entry_id(): string {
		return self::$rollback_entry;
	}

	/** Owner of the leases the running rollback holds ('' when none). @since 3.23.0 */
	public static function rollback_lease_owner(): string {
		return self::$rollback_owner;
	}

	/**
	 * transaction() body: the work, the before_commit checks, COMMIT or ROLLBACK and the
	 * after_commit queue. Hands back the after_exit queue through $exit.
	 *
	 * @return mixed|WP_Error
	 */
	private static function run_transaction( object $tx, callable $fn, bool $rollback_only, array &$exit ) {
		self::$in_tx         = true;
		self::$after_commit  = array();
		self::$before_commit = array();
		self::$after_exit    = array();
		try {
			$result = $fn();
			if ( ! is_wp_error( $result ) && ! $rollback_only ) {
				$checks              = self::$before_commit;
				self::$before_commit = array();
				foreach ( $checks as $check ) {
					$verdict = $check();
					if ( is_wp_error( $verdict ) ) {
						$result = $verdict;
						break;
					}
				}
			}
		} catch ( \Throwable $e ) {
			$result = new WP_Error( 'transaction_failed', $e->getMessage() );
		}
		self::$in_tx         = false;
		$queue               = self::$after_commit;
		$exit                = self::$after_exit;
		self::$after_commit  = array();
		self::$before_commit = array();
		self::$after_exit    = array();
		if ( is_wp_error( $result ) || $rollback_only ) {
			$tx->rollback();
			return $result;
		}
		if ( ! $tx->commit() ) {
			$tx->rollback();
			return new WP_Error( 'commit_failed', __( 'The database did not confirm the commit, so nothing was saved.', 'emcp-tools' ) );
		}
		foreach ( $queue as $work ) {
			try {
				$work();
			} catch ( \Throwable $e ) {
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					error_log( 'EMCP Tools: a callback after a History commit failed: ' . get_class( $e ) . ': ' . $e->getMessage() );
				}
				if ( is_array( $result ) && ! isset( $result['hook_error'] ) ) {
					$result['hook_error'] = array(
						'class'   => get_class( $e ),
						'message' => $e->getMessage(),
					);
				}
			}
		}
		return $result;
	}

	/** The store (spec 9.1 writer protocol). */
	public static function store(): EMCP_Tools_Change_Store {
		if ( null === self::$store ) {
			self::$store = new EMCP_Tools_Change_Store( new EMCP_Tools_Change_WPDB_Storage() );
		}
		return self::$store;
	}

	/** Why the last delete() or clear() did nothing (409 history_busy / history_upgrading), or null. */
	public static function last_error(): ?WP_Error {
		return self::$last_error;
	}

	/**
	 * Append an entry. Returns its id, or '' when suppressed or persistence fails.
	 *
	 * @param array $entry { domain, action, target?, summary?, rollback?, client?, session? }.
	 * @return string
	 */
	public static function record( array $entry ): string {
		if ( self::$suppress ) {
			return '';
		}
		$id    = self::uid();
		$ctx   = class_exists( 'EMCP_Tools_Request_Context' ) ? EMCP_Tools_Request_Context::current() : array(
			'client'  => '',
			'session' => '',
		);
		$entry = array_merge(
			array(
				'target'   => '',
				'summary'  => '',
				'rollback' => null,
				'client'   => $ctx['client'],
				'session'  => $ctx['session'],
			),
			$entry,
			array(
				'id'             => $id,
				'ts'             => time(),
				'ts_us'          => (int) round( microtime( true ) * 1000000 ),
				'user_id'        => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
				'user_login'     => self::current_login(),
				'rolled_back'    => false,
				'rolled_back_at' => null,
			)
		);
		$dropped = array();
		if ( '' === self::store()->add( $entry, $dropped ) ) {
			// Inside a transaction the caller rolls its change back, so nothing went unrecorded.
			if ( ! self::$in_tx ) {
				self::not_recorded( $entry );
			}
			return '';
		}
		self::forget_blobs( $dropped );
		return $id;
	}

	/**
	 * Mark a change as unrecorded from outside record() (#212 review): the
	 * change happened and History threw. Never throws.
	 *
	 * @param array $entry The entry that could not be stored.
	 */
	public static function mark_unrecorded( array $entry ): void {
		try {
			self::not_recorded( $entry );
		} catch ( \Throwable $e ) {
			// The flag is best effort: the store that failed may fail again.
			if ( class_exists( 'EMCP_Tools_Request_Context' ) ) {
				EMCP_Tools_Request_Context::flag_ledger_not_recorded();
			}
		}
	}

	/**
	 * The change happened but its undo record did not persist (spec 9.1 step 2):
	 * its blob is deleted, the MCP log row says so, the History banner counts it.
	 *
	 * @param array $entry The entry that could not be stored.
	 */
	private static function not_recorded( array $entry ): void {
		self::forget_blobs( array( $entry ) );
		if ( class_exists( 'EMCP_Tools_Request_Context' ) ) {
			EMCP_Tools_Request_Context::flag_ledger_not_recorded();
		}
		$s = self::store()->storage();
		$u = $s->get_meta( EMCP_Tools_Change_Names::unrecorded() );
		$s->set_meta(
			EMCP_Tools_Change_Names::unrecorded(),
			array(
				'count'       => ( is_array( $u ) ? (int) ( $u['count'] ?? 0 ) : 0 ) + 1,
				'last_ts'     => time(),
				'last_target' => (string) ( $entry['target'] ?? '' ),
				'last_tool'   => (string) ( $entry['action'] ?? '' ),
			)
		);
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( sprintf( 'EMCP Tools: a change to %s (%s) was made but could not be added to History.', (string) ( $entry['target'] ?? '' ), (string) ( $entry['action'] ?? '' ) ) );
		}
	}

	/**
	 * The newest 500 entries, oldest first. Internal and kept for backward
	 * compatibility; History and list-changes use query().
	 *
	 * @return array[]
	 */
	public static function all(): array {
		return array_reverse( self::store()->select( array( 'limit' => self::MAX_COUNT ) ) );
	}

	/**
	 * Number of entries matching EMCP_Tools_Change_Memory_Filter arguments.
	 *
	 * @param array $args Filters (domain, client, session, user_id, rolled_back, search, since, until).
	 */
	public static function count( array $args = array() ): int {
		return self::store()->count( $args );
	}

	/**
	 * Changes kept and rolled back per site-local day, oldest first (spec 9.3).
	 * One read for the whole range. Each day runs midnight to midnight, so a
	 * DST change at midnight never overlaps two days, and the rows a rollback
	 * records about itself are not changes.
	 *
	 * @param int      $days Days ending today (1..90).
	 * @param int|null $now  Timestamp (tests).
	 * @return array<int, array{date: string, kept: int, rolled: int}>
	 */
	public static function daily( int $days, ?int $now = null ): array {
		$now   = $now ?? time();
		$days  = max( 1, min( 90, $days ) );
		$tz    = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
		$today = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $tz )->setTime( 0, 0 );
		$dates  = array();
		$bounds = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$start    = $today->modify( '-' . $i . ' days' )->setTime( 0, 0 );
			$next     = $start->modify( '+1 day' )->setTime( 0, 0 );
			$dates[]  = $start->format( 'Y-m-d' );
			$bounds[] = array( $start->getTimestamp(), $next->getTimestamp() - 1 );
		}
		$counts = self::store()->buckets( $bounds, array( 'no_audit' => true ) );
		$out    = array();
		foreach ( $dates as $i => $date ) {
			list( $all, $rolled ) = $counts[ $i ] ?? array( 0, 0 );
			$out[]                = array(
				'date'   => $date,
				'kept'   => $all - $rolled,
				'rolled' => $rolled,
			);
		}
		return $out;
	}

	/** Distinct clients that recorded changes, sorted (at most 50). */
	public static function clients(): array {
		return self::store()->clients();
	}

	/** Domains per History kind (spec 8.19); anything else is settings. */
	const KINDS = array(
		'content' => array( 'content', 'post', 'posts', 'terms', 'meta', 'acf', 'media', 'menu', 'menus', 'seo', 'funnelkit', 'funnelkit-automations', 'polylang', 'translatepress', 'tablepress', 'tutor', 'lifterlms', 'tec', 'amelia', 'fluentcrm', 'mailpoet' ),
		'design'  => array( 'elementor', 'globals', 'global-styles', 'gutenberg', 'blocks', 'block', 'atomic', 'themer' ),
	);

	/**
	 * History kind of a domain: content, design or settings.
	 *
	 * @param string $domain Ledger domain.
	 */
	public static function kind_of( string $domain ): string {
		foreach ( self::KINDS as $kind => $domains ) {
			if ( in_array( strtolower( $domain ), $domains, true ) ) {
				return $kind;
			}
		}
		return 'settings';
	}

	/**
	 * Row icon type: undo (a rollback's compensating entry), delete, add, settings or edit.
	 *
	 * @param array $entry Ledger entry.
	 */
	public static function type_of( array $entry ): string {
		$action = strtolower( (string) ( $entry['action'] ?? '' ) );
		if ( 'rollback' === $action ) {
			return 'undo';
		}
		if ( preg_match( '/delete|trash|remove/', $action ) ) {
			return 'delete';
		}
		if ( preg_match( '/create|add|upload|insert|install/', $action ) ) {
			return 'add';
		}
		return 'settings' === self::kind_of( (string) ( $entry['domain'] ?? '' ) ) ? 'settings' : 'edit';
	}

	/**
	 * A page of entries, newest first.
	 *
	 * @param array $args domain, client, session, user_id, rolled_back, search, since, until,
	 *                    cursor (the seq of the last row seen), limit (default 50, max 200).
	 * @return array{items: array, next_cursor: ?int}
	 */
	public static function query( array $args ): array {
		$limit = max( 1, min( 200, (int) ( $args['limit'] ?? 50 ) ) );
		$sel   = array_intersect_key( $args, array_flip( array( 'domain', 'client', 'session', 'user_id', 'rolled_back', 'search', 'since', 'until', 'no_audit' ) ) );
		if ( ! empty( $args['cursor'] ) ) {
			$sel['before_seq'] = (int) $args['cursor'];
		}
		$rows = self::store()->select(
			$sel + array(
				'order' => 'desc',
				'limit' => $limit + 1,
			)
		);
		$more = count( $rows ) > $limit;
		$rows = array_slice( $rows, 0, $limit );
		return array(
			'items'       => $rows,
			'next_cursor' => ( $more && $rows ) ? (int) $rows[ count( $rows ) - 1 ]['seq'] : null,
		);
	}

	/**
	 * A page of sessions, newest first (spec 9.1).
	 *
	 * @param array $args limit (default 20), cursor, client, user_id.
	 * @return array{items: array, next_cursor: ?int}
	 */
	public static function sessions( array $args ): array {
		return ( new EMCP_Tools_Change_Sessions( self::store() ) )->page( $args );
	}

	/**
	 * The entry a rollback records about itself: an audit row with nothing to undo.
	 *
	 * @param array $entry Ledger entry.
	 */
	public static function is_audit( array $entry ): bool {
		return 'rollback' === ( $entry['action'] ?? '' ) && empty( $entry['rollback'] );
	}

	/**
	 * Undo a whole session, newest first. Each undo is a normal rollback();
	 * the run stops at the first blocker or failure. Not transactional across
	 * rows: the report says what was undone and where it stopped.
	 *
	 * @param string $session Session key from sessions().
	 * @param bool   $force   Passed to each rollback.
	 * @return array{undone: string[], stopped_at: ?string, reason: ?string, remaining: int}|WP_Error
	 */
	public static function rollback_session( string $session, bool $force = false ) {
		$guard = self::store()->guard_destructive();
		if ( $guard ) {
			return $guard;
		}
		$rows = ( new EMCP_Tools_Change_Sessions( self::store() ) )->rows_for( $session, 'desc' );
		if ( ! $rows ) {
			return new WP_Error( 'not_found', __( 'Session not found.', 'emcp-tools' ), array( 'status' => 404 ) );
		}
		$todo   = array_values(
			array_filter(
				$rows,
				static function ( $r ) {
					return empty( $r['rolled_back'] ) && ! self::is_audit( $r );
				}
			)
		);
		$undone = array();
		foreach ( $todo as $i => $row ) {
			$result = self::rollback_blocker( $row );
			if ( ! is_wp_error( $result ) ) {
				$result = self::rollback( $row['id'], $force );
			}
			if ( is_wp_error( $result ) ) {
				return array(
					'undone'     => $undone,
					'stopped_at' => $row['id'],
					'reason'     => $result->get_error_message(),
					'remaining'  => count( $todo ) - $i,
				);
			}
			$undone[] = $row['id'];
		}
		return array(
			'undone'     => $undone,
			'stopped_at' => null,
			'reason'     => null,
			'remaining'  => 0,
		);
	}

	/**
	 * Fetch an entry by id.
	 *
	 * @param string $id Entry id.
	 * @return array|null
	 */
	public static function get( string $id ): ?array {
		return '' === $id ? null : self::store()->find( $id );
	}

	/**
	 * Clear an entry's rolled-back mark, only while it is marked (a reconciliation found the
	 * undo's write did not persist although its mark did).
	 *
	 * @since 3.23.0
	 * @param string $id Entry id.
	 */
	public static function unmark_rolled_back( string $id ): bool {
		$entry = self::get( $id );
		if ( null === $entry || empty( $entry['rolled_back'] ) ) {
			return false;
		}
		return true === self::store()->update(
			$id,
			array(
				'rolled_back'    => false,
				'rolled_back_at' => null,
			)
		);
	}

	/**
	 * Flag an entry as rolled back.
	 *
	 * @param string $id Entry id.
	 */
	public static function mark_rolled_back( string $id ): bool {
		$r = self::store()->update(
			$id,
			array(
				'rolled_back'    => true,
				'rolled_back_at' => time(),
			)
		);
		return true === $r;
	}

	/**
	 * Delete a single entry from the ledger.
	 *
	 * Note: an entry carries its own before-image, so deleting a reversible
	 * entry permanently forfeits the ability to roll it back. The admin UI
	 * warns about this before calling.
	 *
	 * @since 3.4.2
	 * @param string $id Entry id.
	 * @return bool True when an entry was removed; see last_error() otherwise.
	 */
	public static function delete( string $id ): bool {
		self::$last_error = null;
		if ( '' === $id ) {
			return false;
		}
		$removed = self::store()->remove( $id );
		if ( is_wp_error( $removed ) ) {
			self::$last_error = $removed;
			return false;
		}
		if ( ! is_array( $removed ) ) {
			return false;
		}
		self::forget_blobs( array( $removed ) );
		return true;
	}

	/**
	 * Wipe the whole ledger.
	 *
	 * @since 3.4.2
	 * @return int Number of entries removed; see last_error() when 0.
	 */
	public static function clear(): int {
		self::$last_error = null;
		$count            = self::store()->remove_all( array( __CLASS__, 'forget_blobs' ) );
		if ( is_wp_error( $count ) ) {
			self::$last_error = $count;
			return 0;
		}
		return (int) $count;
	}

	/**
	 * Remove a person's data from the History entries of one domain, in either store (3.19.0).
	 *
	 * Every entry of the domain is passed, oldest first and in pages, to
	 * $rewrite( array $rollback, ?array $heavy ), where $heavy is the entry's blob (null when the
	 * payload is inline). It answers:
	 * - ['keep']: nothing changes;
	 * - ['strip']: the payload and its blob go; the entry keeps its summary and answers
	 *   `redacted` (with $reason) to an undo;
	 * - ['rewrite', array $rollback, ?array $heavy]: the new rollback is stored; a non-null
	 *   heavy part goes to a new blob and the old blob is deleted.
	 * Entries already redacted and entries without a rollback are skipped, and so is every entry
	 * $match( array $rollback ) answers false for, before its blob is read (an integration that
	 * names the affected people in the rollback can skip the rest cheaply).
	 *
	 * @param string        $domain  Domain.
	 * @param callable      $rewrite Decision per entry.
	 * @param string        $reason  Shown when an undo of a stripped entry is attempted.
	 * @param callable|null $match   Optional cheap pre-filter on the rollback.
	 * @return int Entries changed.
	 */
	public static function redact( string $domain, callable $rewrite, string $reason, ?callable $match = null ): int {
		$store   = self::store();
		$changed = 0;
		$store->each_in_domain(
			$domain,
			static function ( array $row ) use ( $store, $rewrite, $reason, $match, &$changed ) {
				$rb = isset( $row['rollback'] ) && is_array( $row['rollback'] ) ? $row['rollback'] : null;
				if ( null === $rb || 'redacted' === ( $rb['type'] ?? '' ) || ( null !== $match && ! $match( $rb ) ) ) {
					return;
				}
				$old_blob = (string) ( $rb['blob_id'] ?? '' );
				$heavy    = '' !== $old_blob && class_exists( 'EMCP_Tools_Change_Blobs' ) ? EMCP_Tools_Change_Blobs::get( $old_blob ) : null;
				$answer   = (array) $rewrite( $rb, $heavy );
				$new_blob = '';
				switch ( (string) ( $answer[0] ?? 'keep' ) ) {
					case 'strip':
						$next = array(
							'type'   => 'redacted',
							'reason' => $reason,
						);
						break;
					case 'rewrite':
						$next = (array) ( $answer[1] ?? array() );
						unset( $next['blob_id'] );
						$part = $answer[2] ?? null;
						if ( is_array( $part ) ) {
							$new_blob = class_exists( 'EMCP_Tools_Change_Blobs' ) ? EMCP_Tools_Change_Blobs::put( $part ) : '';
							$next     = '' !== $new_blob ? $next + array( 'blob_id' => $new_blob ) : array_merge( $next, $part );
						} elseif ( '' !== $old_blob && null === $heavy ) {
							$next['blob_id'] = $old_blob;
						}
						break;
					default:
						return;
				}
				if ( ! $store->replace_rollback( (string) $row['id'], $rb, $next ) ) {
					if ( '' !== $new_blob ) {
						EMCP_Tools_Change_Blobs::delete( $new_blob );
					}
					return;
				}
				if ( '' !== $old_blob && $old_blob !== (string) ( $next['blob_id'] ?? '' ) ) {
					EMCP_Tools_Change_Blobs::delete( $old_blob );
				}
				++$changed;
			}
		);
		return $changed;
	}

	/**
	 * Delete the out-of-band before-image blobs for a set of dropped/removed
	 * ledger rows, so evicted entries don't orphan their snapshots.
	 *
	 * @param array $rows Ledger rows being removed.
	 */
	public static function forget_blobs( array $rows ): void {
		if ( ! class_exists( 'EMCP_Tools_Change_Blobs' ) ) {
			return;
		}
		foreach ( $rows as $r ) {
			$bid = ( isset( $r['rollback']['blob_id'] ) ) ? (string) $r['rollback']['blob_id'] : '';
			if ( '' !== $bid ) {
				EMCP_Tools_Change_Blobs::delete( $bid );
			}
		}
	}

	/**
	 * Undo an entry by id, dispatching on its rollback type. Marks the entry
	 * rolled_back and records a compensating entry.
	 *
	 * @param string $id    Entry id.
	 * @param bool   $force  Roll back even if the target changed since (skips the conflict guard).
	 * @return array|WP_Error
	 */
	public static function rollback( string $id, bool $force = false ) {
		$guard = self::store()->guard_destructive();
		if ( $guard ) {
			return $guard;
		}
		// In the option store the whole undo holds the lock, so the conflict
		// check, the restore and the ledger writes see one consistent list.
		return self::store()->with_lock(
			static function () use ( $id, $force ) {
				return self::rollback_now( $id, $force );
			}
		);
	}

	/**
	 * rollback() body, run inside the store's lock.
	 *
	 * @param string $id    Entry id.
	 * @param bool   $force Skip the conflict guard.
	 * @return array|WP_Error
	 */
	private static function rollback_now( string $id, bool $force ) {
		$entry = self::get( $id );
		if ( null === $entry ) {
			return new WP_Error( 'not_found', __( 'Change not found.', 'emcp-tools' ) );
		}
		if ( ! empty( $entry['rolled_back'] ) ) {
			return new WP_Error( 'already_rolled_back', __( 'This change has already been rolled back.', 'emcp-tools' ) );
		}
		$rb = ( isset( $entry['rollback'] ) && is_array( $entry['rollback'] ) ) ? $entry['rollback'] : null;
		if ( null === $rb ) {
			return new WP_Error( 'not_reversible', __( 'This change is not reversible.', 'emcp-tools' ) );
		}
		$authorization = self::authorize_rollback_target( $rb );
		if ( is_wp_error( $authorization ) ) {
			return $authorization;
		}
		if ( 'option-bytes' === ( $rb['type'] ?? '' ) ) {
			self::option_editor_ready(); // Hooks the option's lease below.
		}
		// Leases an add-on names for this undo, taken before its transaction and never waiting,
		// so they commit at once and a foreign ROLLBACK cannot remove them.
		$keys = function_exists( 'apply_filters' ) ? (array) apply_filters( 'emcp_tools_change_rollback_leases', array(), $entry ) : array();
		$keys = array_values( array_unique( array_filter( array_map( 'strval', $keys ) ) ) );
		sort( $keys );
		if ( ! $keys ) {
			return self::rollback_checked( $entry, $id, $rb, $force );
		}
		$lease = self::rollback_lease();
		$owner = 'rollback-' . self::uid();
		$taken = array();
		foreach ( $keys as $key ) {
			if ( ! $lease->acquire( $key, $owner, 120 ) ) {
				foreach ( $taken as $held ) {
					$lease->release( $held, $owner );
				}
				return new WP_Error( 'busy', __( 'Another process is changing this item. Try the undo again in a moment.', 'emcp-tools' ), array( 'status' => 409 ) );
			}
			$taken[] = $key;
		}
		$prior                = self::$rollback_owner;
		self::$rollback_owner = $owner;
		try {
			return self::rollback_checked( $entry, $id, $rb, $force );
		} finally {
			self::$rollback_owner = $prior;
			foreach ( $taken as $held ) {
				$lease->release( $held, $owner );
			}
		}
	}

	/**
	 * rollback_now() after authorization and leases: blockers, the conflict guard, the restore.
	 *
	 * @return array|WP_Error
	 */
	private static function rollback_checked( array $entry, string $id, array $rb, bool $force ) {
		$prior                = self::$rollback_entry;
		self::$rollback_entry = $id;
		try {
			return self::rollback_guarded( $entry, $id, $rb, $force );
		} finally {
			self::$rollback_entry = $prior;
		}
	}

	/** rollback_checked() body. @return array|WP_Error */
	private static function rollback_guarded( array $entry, string $id, array $rb, bool $force ) {
		$blocker = self::rollback_blocker( $entry );
		if ( is_wp_error( $blocker ) ) {
			return $blocker;
		}

		// Conflict guard: refuse if the target changed after we recorded it,
		// unless the caller forces it. Undoing then would clobber newer edits.
		if ( ! $force ) {
			$conflict = self::detect_conflict( $rb );
			if ( is_wp_error( $conflict ) ) {
				return $conflict;
			}
		}

		if ( ! empty( $rb['transactional'] ) ) {
			return self::transaction(
				static function () use ( $entry, $id, $rb, $force ) {
					return self::restore_and_mark( $entry, $id, $rb, $force, true );
				}
			);
		}
		return self::restore_and_mark( $entry, $id, $rb, $force, false );
	}

	/**
	 * Load the option editor on demand (History can run outside the MCP surface) and hook its
	 * undo lease.
	 */
	private static function option_editor_ready(): bool {
		if ( ! class_exists( 'EMCP_Tools_Option_Editor' ) && defined( 'EMCP_TOOLS_DIR' ) && is_file( EMCP_TOOLS_DIR . 'includes/options/class-option-editor.php' ) ) {
			require_once EMCP_TOOLS_DIR . 'includes/options/class-option-value.php';
			require_once EMCP_TOOLS_DIR . 'includes/options/class-option-rows.php';
			require_once EMCP_TOOLS_DIR . 'includes/options/class-option-editor.php';
		}
		if ( ! class_exists( 'EMCP_Tools_Option_Editor' ) ) {
			return false;
		}
		EMCP_Tools_Option_Editor::boot();
		return true;
	}

	/**
	 * Apply the target post's object capability before any rollback write.
	 *
	 * Deleted post snapshots receive equivalent checks for executable EMCP
	 * Themer templates and globally rendered Elementor documents.
	 *
	 * @param array $rb Rollback reference.
	 * @return true|WP_Error
	 */
	private static function authorize_rollback_target( array $rb ) {
		// Options changed by patch-option: the capabilities the write needed.
		if ( 'option-bytes' === ( $rb['type'] ?? '' ) && ! ( current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' ) ) ) {
			return new WP_Error( 'cannot_rollback_target', __( 'Undoing an option change needs the manage_options and unfiltered_html capabilities.', 'emcp-tools' ) );
		}
		// Database rows: the capability the write needed (the database tools need manage_options).
		if ( 'db-rows' === ( $rb['type'] ?? '' ) && ! current_user_can( (string) ( $rb['cap'] ?? 'manage_options' ) ) ) {
			return new WP_Error( 'cannot_rollback_target', __( 'You do not have permission to undo this database change.', 'emcp-tools' ) );
		}
		$resolved = class_exists( 'EMCP_Tools_Change_Recorder' ) ? EMCP_Tools_Change_Recorder::resolve_before( $rb ) : $rb;
		$post_id  = (int) ( $resolved['post_id'] ?? 0 );
		if ( $post_id > 0 && get_post( $post_id ) ) {
			return current_user_can( 'edit_post', $post_id )
				? true
				: new WP_Error( 'cannot_rollback_target', __( 'You do not have permission to edit the rollback target.', 'emcp-tools' ) );
		}

		$snapshot  = isset( $resolved['snapshot'] ) && is_array( $resolved['snapshot'] ) ? $resolved['snapshot'] : array();
		$post      = isset( $snapshot['post'] ) && is_array( $snapshot['post'] ) ? $snapshot['post'] : array();
		$meta      = isset( $snapshot['meta'] ) && is_array( $snapshot['meta'] ) ? $snapshot['meta'] : array();
		$post_type = (string) ( $post['post_type'] ?? '' );
		$meta_one  = static function ( string $key ) use ( $meta ) {
			$values = isset( $meta[ $key ] ) ? (array) $meta[ $key ] : array();
			return empty( $values ) ? null : maybe_unserialize( reset( $values ) );
		};

		if ( 'elementor_library' === $post_type ) {
			$type = sanitize_key( (string) $meta_one( '_elementor_template_type' ) );
			if ( in_array( $type, EMCP_Tools_Post_Authorization::SITEWIDE_ELEMENTOR_TYPES, true )
				|| ! empty( $meta_one( '_elementor_conditions' ) )
				|| ! empty( $meta_one( '_elementor_popup_display_settings' ) )
				|| ! empty( $meta_one( '_elementor_popup_triggers' ) )
				|| ! empty( $meta_one( '_elementor_popup_timing' ) ) ) {
				return current_user_can( 'edit_theme_options' )
					? true
					: new WP_Error( 'cannot_rollback_target', __( 'You do not have permission to restore a sitewide Elementor template.', 'emcp-tools' ) );
			}
		}

		if ( 'emcp_theme_template' === $post_type && ! empty( $meta_one( '_emcp_themer_php_template' ) ) ) {
			return current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' )
				? true
				: new WP_Error( 'cannot_rollback_target', __( 'You do not have permission to restore a PHP-backed theme template.', 'emcp-tools' ) );
		}
		return true;
	}

	/**
	 * Restore the target, mark the entry rolled back and record the audit entry. Inside the
	 * change log's transaction ($atomic) any failure is an error the transaction rolls back.
	 *
	 * @param array  $entry  Ledger entry.
	 * @param string $id     Entry id.
	 * @param array  $rb     Rollback ref.
	 * @param bool   $force  Caller's force flag.
	 * @param bool   $atomic Running inside transaction().
	 * @return array|WP_Error
	 */
	private static function restore_and_mark( array $entry, string $id, array $rb, bool $force, bool $atomic ) {
		$was_suppressed = self::$suppress;
		self::$suppress = true;
		try {
			$result = self::apply_rollback( $rb, $force );
		} catch ( \Throwable $e ) {
			$result = new WP_Error( 'rollback_failed', $e->getMessage() );
		} finally {
			self::$suppress = $was_suppressed;
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( true !== $result ) {
			return new WP_Error( 'rollback_failed', __( 'The rollback handler did not confirm successful restoration.', 'emcp-tools' ) );
		}

		if ( ! self::mark_rolled_back( $id ) ) {
			if ( $atomic ) {
				return new WP_Error( 'rollback_state_failed', __( 'History could not save that the change was undone, so the undo was cancelled and nothing changed. Try again.', 'emcp-tools' ) );
			}
			return new WP_Error( 'rollback_state_failed', __( 'The target was restored, but History could not save completion. Inspect the target before retrying.', 'emcp-tools' ) );
		}
		$comp = self::record( array(
			'domain'   => $entry['domain'] ?? '',
			'action'   => 'rollback',
			'target'   => $entry['target'] ?? '',
			'summary'  => 'Rolled back: ' . ( $entry['summary'] ?? $id ),
			'rollback' => null,
		) );
		if ( '' === $comp && ! $was_suppressed ) {
			if ( $atomic ) {
				return new WP_Error( 'rollback_audit_failed', __( 'History could not record the undo, so it was cancelled and nothing changed. Try again.', 'emcp-tools' ) );
			}
			return new WP_Error( 'rollback_audit_failed', __( 'The target was restored and marked rolled back, but the rollback activity entry could not be saved.', 'emcp-tools' ) );
		}
		$out = array(
			'rolled_back'  => $id,
			'compensating' => $comp,
		);
		return $out;
	}

	/**
	 * Structural undo eligibility, shared by the API and History UI. Force may
	 * override a state conflict, never an unsafe or incomplete inverse.
	 *
	 * @param array $entry Ledger entry.
	 * @return true|WP_Error
	 */
	public static function rollback_blocker( array $entry ) {
		if ( ! empty( $entry['rolled_back'] ) ) {
			return new WP_Error( 'already_rolled_back', __( 'This change has already been rolled back.', 'emcp-tools' ) );
		}
		$rb = $entry['rollback'] ?? null;
		if ( ! is_array( $rb ) || empty( $rb['type'] ) ) {
			return new WP_Error( 'not_reversible', __( 'This change is not reversible.', 'emcp-tools' ) );
		}
		// An entry whose payload was removed because the data it held was erased (redact()).
		if ( 'redacted' === $rb['type'] ) {
			$reason = isset( $rb['reason'] ) && '' !== (string) $rb['reason'] ? (string) $rb['reason'] : __( 'The data this change held was erased, so it cannot be undone.', 'emcp-tools' );
			return new WP_Error( 'redacted', $reason );
		}
		// A change recorded for the audit trail only, with the reason it cannot be undone.
		if ( 'irreversible' === $rb['type'] ) {
			$reason = isset( $rb['reason'] ) && '' !== (string) $rb['reason'] ? (string) $rb['reason'] : __( 'This change cannot be undone.', 'emcp-tools' );
			return new WP_Error( 'irreversible', $reason );
		}
		if ( 'db-before-image' === $rb['type'] ) {
			return new WP_Error( 'legacy_unverified', __( 'This database snapshot does not contain verified row identities and after-state. Automatic rollback is unavailable; the snapshot is retained for inspection.', 'emcp-tools' ) );
		}
		if ( ! empty( $rb['partial'] ) ) {
			return new WP_Error( 'snapshot_incomplete', __( 'This snapshot is incomplete and cannot fully restore the change.', 'emcp-tools' ) );
		}
		if ( 'post-restore' === $rb['type'] && 'attachment' === ( $rb['snapshot']['post']['post_type'] ?? '' ) ) {
			return new WP_Error( 'snapshot_incomplete', __( 'This generic post snapshot has no attachment file backups. Automatic rollback is unavailable.', 'emcp-tools' ) );
		}
		if ( ( ! empty( $rb['creation_guard'] ) || isset( $rb['after_scope'] ) || in_array( $rb['type'], array( 'user-fields', 'acf-fields' ), true ) ) && empty( $rb['after_hash'] ) ) {
			return new WP_Error( 'legacy_unverified', __( 'This snapshot has no verifiable after-state. Automatic rollback is unavailable.', 'emcp-tools' ) );
		}
		if ( 'post-fields' === $rb['type'] && ! isset( $rb['after_scope'] ) && ! empty( $rb['after_hash'] ) ) {
			// Old post hashes omitted metadata, terms and some core fields. They
			// cannot prove that a newer edit is safe to overwrite.
			return new WP_Error( 'legacy_unverified', __( 'This older post snapshot does not have a complete conflict guard. Automatic rollback is unavailable.', 'emcp-tools' ) );
		}
		/**
		 * Lets an integration block an undo outright (force does not override it, and History shows
		 * the entry as not undoable), for example when undoing would remove students' work.
		 *
		 * @since 3.19.0
		 *
		 * @param true|WP_Error $blocker true, or a WP_Error naming the reason.
		 * @param array         $entry   Ledger entry.
		 */
		$blocker = function_exists( 'apply_filters' ) ? apply_filters( 'emcp_tools_change_rollback_blocker', true, $entry ) : true;
		return is_wp_error( $blocker ) ? $blocker : true;
	}

	/**
	 * Detect whether the target changed since the recorded write, by comparing
	 * the stored `after_hash` against the target's current state hash. Returns a
	 * `conflict` WP_Error on mismatch or unreadable current state. Structural
	 * legacy restrictions are checked separately by rollback_blocker().
	 *
	 * @param array $rb Rollback ref.
	 * @return true|WP_Error
	 */
	private static function detect_conflict( array $rb ) {
		$expected = isset( $rb['after_hash'] ) ? (string) $rb['after_hash'] : '';
		if ( '' === $expected || ! class_exists( 'EMCP_Tools_Change_Recorder' ) ) {
			return true;
		}
		$current = self::current_hash( $rb );
		if ( '' === $current ) {
			return new WP_Error( 'conflict', __( 'The current target state could not be verified. The target may have been removed or become unreadable.', 'emcp-tools' ) );
		}
		if ( ! hash_equals( $expected, $current ) && ! EMCP_Tools_Change_Recorder::matches_old_hash( $rb, $expected ) ) {
			return new WP_Error( 'conflict', __( 'This target has changed since the recorded change. Roll back anyway with force to overwrite the newer state.', 'emcp-tools' ) );
		}
		return true;
	}

	/**
	 * The target's current state hash, matching how the recorder stamped it.
	 *
	 * @param array $rb Rollback ref.
	 * @return string '' when not hashable for this type.
	 */
	private static function current_hash( array $rb ): string {
		switch ( $rb['type'] ?? '' ) {
			case 'elementor-data':
				return EMCP_Tools_Change_Recorder::hash_elementor( (int) ( $rb['post_id'] ?? 0 ) );
			case 'file-backup':
			case 'file-create':
				return EMCP_Tools_Change_Recorder::hash_file( (string) ( $rb['target_path'] ?? '' ) );
			case 'option':
				if ( isset( $rb['option_keys'] ) && is_array( $rb['option_keys'] ) ) {
					return EMCP_Tools_Change_Recorder::hash_options( $rb['option_keys'] );
				}
				return EMCP_Tools_Change_Recorder::hash_option( (string) ( $rb['option'] ?? '' ) );
			case 'post-fields':
				if ( isset( $rb['after_scope'] ) && is_array( $rb['after_scope'] ) ) {
					return EMCP_Tools_Change_Recorder::hash_post_scope( (int) ( $rb['post_id'] ?? 0 ), $rb['after_scope'] );
				}
				return EMCP_Tools_Change_Recorder::hash_post( (int) ( $rb['post_id'] ?? 0 ) );
			case 'post-create':
				return EMCP_Tools_Change_Recorder::hash_created_resource( (int) ( $rb['post_id'] ?? 0 ) );
			case 'meta-before-image':
				return EMCP_Tools_Change_Recorder::hash_meta( (string) ( $rb['object'] ?? 'post' ), (int) ( $rb['id'] ?? 0 ), (array) ( $rb['meta_keys'] ?? array() ) );
			case 'user-fields':
				return EMCP_Tools_Change_Recorder::hash_user_fields( (int) ( $rb['user_id'] ?? 0 ), (array) ( $rb['field_keys'] ?? array() ) );
			case 'acf-fields':
				return EMCP_Tools_Change_Recorder::hash_acf_fields( $rb['acf_target'] ?? 0, (array) ( $rb['field_keys'] ?? array() ) );
			default:
				/**
				 * Current state hash for a rollback type this class does not know.
				 *
				 * @param string $hash '' when unknown.
				 * @param array  $rb   Rollback ref.
				 */
				return (string) apply_filters( 'emcp_tools_change_current_hash', '', $rb );
		}
	}

	/**
	 * Dispatch a rollback by type.
	 *
	 * @param array $rb    Rollback ref.
	 * @param bool  $force The caller's force flag (passed on to add-on rollback types).
	 * @return true|WP_Error
	 */
	private static function apply_rollback( array $rb, bool $force = false ) {
		// Resolve an out-of-band before-image (large snapshots live in the blob
		// store; the row carries only a blob_id pointer).
		if ( ! empty( $rb['blob_id'] ) ) {
			if ( ! class_exists( 'EMCP_Tools_Change_Blobs' ) ) {
				return new WP_Error( 'blob_missing', __( 'The snapshot store is unavailable.', 'emcp-tools' ) );
			}
			$heavy = EMCP_Tools_Change_Blobs::get( (string) $rb['blob_id'] );
			if ( ! is_array( $heavy ) ) {
				return new WP_Error( 'blob_missing', __( 'The saved snapshot for this change is no longer available.', 'emcp-tools' ) );
			}
			$rb = array_merge( $rb, $heavy );
		}
		switch ( $rb['type'] ?? '' ) {
			case 'elementor-data':
				return self::rollback_elementor( $rb );
			case 'file-backup':
				return self::rollback_file_restore( $rb );
			case 'file-create':
				return self::rollback_file_delete( $rb );
			case 'db-before-image':
				return self::rollback_db( $rb );
			case 'db-rows':
				return EMCP_Tools_DB_Change::rollback( $rb, $force );
			case 'meta-before-image':
				return self::rollback_meta( $rb );
			case 'post-fields':
			case 'post-create':
			case 'post-restore':
				$post_id = (int) ( $rb['post_id'] ?? ( $rb['post']['ID'] ?? ( $rb['snapshot']['post']['ID'] ?? 0 ) ) );
				$current = $post_id > 0 ? get_post( $post_id ) : null;
				$type    = is_object( $current ) && isset( $current->post_type ) ? (string) $current->post_type : '';
				if ( '' === $type ) {
					$type = (string) ( $rb['post']['post_type'] ?? ( $rb['snapshot']['post']['post_type'] ?? '' ) );
				}
				if ( 'post-fields' === $rb['type'] ) {
					$result = self::rollback_post_fields( $rb );
				} elseif ( 'post-create' === $rb['type'] ) {
					$result = self::rollback_post_create( $rb );
				} else {
					$result = self::rollback_post_restore( $rb );
				}
				if ( ! is_wp_error( $result ) && $post_id > 0 && function_exists( 'do_action' ) ) {
					/**
					 * A post was put back by an undo (3.22.1). Lets caches keyed on post
					 * meta, such as Elementor Pro's snippet conditions, rebuild.
					 *
					 * @param int    $post_id   Post id.
					 * @param string $post_type Its post type, read before the undo.
					 */
					do_action( 'emcp_tools_post_rolled_back', $post_id, $type );
				}
				return $result;
			case 'option':
				return self::rollback_option( $rb );
			case 'attachment-delete':
				return self::rollback_attachment_delete( $rb );
			case 'user-create':
				return self::rollback_user_create( $rb );
			case 'user-fields':
				return self::rollback_user_fields( $rb );
			case 'acf-fields':
				return self::rollback_acf_fields( $rb );
			case 'redirect-row':
				if ( class_exists( 'EMCP_Tools_Redirect_Store' ) && EMCP_Tools_Redirect_Store::rollback( $rb ) ) {
					return true;
				}
				return new WP_Error( 'rollback_failed', __( 'Could not reverse the redirect change.', 'emcp-tools' ) );
			case 'option-bytes':
				// patch-option (#233): exact bytes and autoload back, under the row lock.
				if ( self::option_editor_ready() ) {
					return EMCP_Tools_Option_Editor::rollback( $rb, $force );
				}
				return new WP_Error( 'rollback_failed', __( 'The option editor is unavailable.', 'emcp-tools' ) );
			case 'file-quarantine':
				// Moves the quarantined item back; force restores over whatever sits there now.
				// History can run outside the MCP surface, so load the classes on demand.
				if ( ! class_exists( 'EMCP_Tools_File_Quarantine' ) && defined( 'EMCP_TOOLS_DIR' ) && is_file( EMCP_TOOLS_DIR . 'includes/class-file-quarantine.php' ) ) {
					require_once EMCP_TOOLS_DIR . 'includes/class-filesystem-guard.php';
					require_once EMCP_TOOLS_DIR . 'includes/class-file-mover.php';
					require_once EMCP_TOOLS_DIR . 'includes/class-file-quarantine.php';
				}
				if ( class_exists( 'EMCP_Tools_File_Quarantine' ) ) {
					return EMCP_Tools_File_Quarantine::rollback( $rb, $force );
				}
				return new WP_Error( 'rollback_failed', __( 'The file quarantine is unavailable.', 'emcp-tools' ) );
			default:
				/**
				 * Apply a rollback type this class does not know.
				 *
				 * @param true|WP_Error|null $result null when unhandled.
				 * @param array              $rb     Rollback ref.
				 * @param bool               $force  The caller's force flag.
				 */
				$result = apply_filters( 'emcp_tools_change_apply_rollback', null, $rb, $force );
				if ( true === $result || is_wp_error( $result ) ) {
					return $result;
				}
				return new WP_Error( 'unknown_rollback', __( 'Unknown rollback type.', 'emcp-tools' ) );
		}
	}

	/**
	 * Restore a page's prior Elementor data.
	 *
	 * @param array $rb Rollback ref.
	 * @return true|WP_Error
	 */
	private static function rollback_elementor( array $rb ) {
		$post_id = (int) ( $rb['post_id'] ?? 0 );
		$before  = ( isset( $rb['before'] ) && is_array( $rb['before'] ) ) ? $rb['before'] : array();
		if ( $post_id <= 0 || ! class_exists( 'EMCP_Tools_Data' ) ) {
			return new WP_Error( 'rollback_failed', __( 'Cannot restore this page.', 'emcp-tools' ) );
		}
		$data = new EMCP_Tools_Data();
		$res  = $data->save_page_data( $post_id, $before );
		return is_wp_error( $res ) ? $res : ( true === $res ? true : new WP_Error( 'rollback_failed', __( 'Could not restore the Elementor page.', 'emcp-tools' ) ) );
	}

	/**
	 * Restore a file from its backup (ABSPATH-confined).
	 *
	 * @param array $rb Rollback ref.
	 * @return true|WP_Error
	 */
	private static function rollback_file_restore( array $rb ) {
		$target = (string) ( $rb['target_path'] ?? '' );
		$backup = (string) ( $rb['backup_path'] ?? '' );
		if ( class_exists( 'EMCP_Tools_FS_Backup_Store' ) ) {
			$backup = EMCP_Tools_FS_Backup_Store::resolve( $backup ); // The copy may have moved (#196).
		}
		if ( '' === $target || '' === $backup || ! is_file( $backup ) ) {
			return new WP_Error( 'rollback_failed', __( 'Backup is unavailable.', 'emcp-tools' ) );
		}
		$safe = self::guard_target( $target );
		if ( is_wp_error( $safe ) ) {
			return $safe;
		}
		return copy( $backup, $safe ) ? true : new WP_Error( 'rollback_failed', __( 'Could not restore the file.', 'emcp-tools' ) );
	}

	/**
	 * Delete a file that a recorded write created (ABSPATH-confined).
	 *
	 * @param array $rb Rollback ref.
	 * @return true|WP_Error
	 */
	private static function rollback_file_delete( array $rb ) {
		$target = (string) ( $rb['target_path'] ?? '' );
		if ( '' === $target || ! is_file( $target ) ) {
			return true; // Already gone, nothing to undo.
		}
		$safe = self::guard_target( $target );
		if ( is_wp_error( $safe ) ) {
			return $safe;
		}
		return @unlink( $safe ) ? true : new WP_Error( 'rollback_failed', __( 'Could not delete the created file.', 'emcp-tools' ) );
	}

	/**
	 * Inverse a database write from its before-image.
	 *
	 * @param array $rb Rollback ref.
	 * @return true|WP_Error
	 */
	private static function rollback_db( array $rb ) {
		return new WP_Error( 'legacy_unverified', __( 'Database rollback requires a snapshot with verified row identities and after-state.', 'emcp-tools' ) );
	}

	/**
	 * Re-create a deleted attachment from its snapshot — re-insert the post,
	 * restore all meta, and copy the trashed files back to their original paths.
	 *
	 * @param array $rb Rollback ref: { snapshot:{ post, meta, files } }.
	 * @return true|WP_Error
	 */
	private static function rollback_attachment_delete( array $rb ) {
		$snap = ( isset( $rb['snapshot'] ) && is_array( $rb['snapshot'] ) ) ? $rb['snapshot'] : array();
		$post = ( isset( $snap['post'] ) && is_array( $snap['post'] ) ) ? $snap['post'] : array();
		if ( empty( $post ) ) {
			return new WP_Error( 'rollback_failed', __( 'No attachment snapshot to restore.', 'emcp-tools' ) );
		}
		$old_id = (int) ( $post['ID'] ?? 0 );
		if ( $old_id <= 0 || get_post( $old_id ) ) {
			return new WP_Error( 'restore_identity_conflict', __( 'The original attachment ID is unavailable. Nothing was restored.', 'emcp-tools' ) );
		}
		// Validate every required backup before creating a post or copying files.
		foreach ( (array) ( $snap['files'] ?? array() ) as $file ) {
			$orig = (string) ( $file['orig'] ?? '' );
			$backup = (string) ( $file['trashed'] ?? '' );
			if ( '' === $orig || '' === $backup || ! is_readable( $backup ) || ! is_file( $backup ) ) {
				return new WP_Error( 'backup_missing', __( 'A required attachment backup is unavailable. Nothing was restored.', 'emcp-tools' ) );
			}
			if ( file_exists( $orig ) ) {
				return new WP_Error( 'restore_identity_conflict', __( 'An attachment destination is already occupied. Nothing was restored.', 'emcp-tools' ) );
			}
			$safe = self::guard_target( $orig );
			if ( is_wp_error( $safe ) ) {
				return $safe;
			}
		}
		unset( $post['ID'] );
		if ( $old_id > 0 && ! get_post( $old_id ) ) {
			$post['import_id'] = $old_id;
		}
		$new_id = wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}
		$new_id = (int) $new_id;
		if ( $old_id !== $new_id ) {
			return new WP_Error( 'rollback_failed', __( 'The original attachment ID could not be restored. Inspect the partially restored attachment before retrying.', 'emcp-tools' ) );
		}
		foreach ( (array) ( $snap['meta'] ?? array() ) as $key => $values ) {
			// save_post handlers that ran during the insert may have written this
			// key already (Elementor Pro's snippet handler does); the snapshot wins.
			delete_post_meta( $new_id, (string) $key );
			foreach ( (array) $values as $value ) {
				if ( false === add_post_meta( $new_id, (string) $key, wp_slash( maybe_unserialize( $value ) ) ) ) {
					return new WP_Error( 'rollback_failed', __( 'The attachment was only partially restored: metadata could not be written.', 'emcp-tools' ) );
				}
			}
		}
		foreach ( (array) ( $snap['files'] ?? array() ) as $file ) {
			$orig    = (string) ( $file['orig'] ?? '' );
			$trashed = (string) ( $file['trashed'] ?? '' );
			if ( '' !== $orig && is_file( $trashed ) ) {
				$parent = dirname( $orig );
				if ( ! is_dir( $parent ) && function_exists( 'wp_mkdir_p' ) ) {
					wp_mkdir_p( $parent );
				}
				$copied = @copy( $trashed, $orig ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- failure returned below.
				$source_hash = $copied ? @hash_file( 'sha256', $trashed ) : false;
				$target_hash = $copied ? @hash_file( 'sha256', $orig ) : false;
				if ( false === $source_hash || false === $target_hash || ! hash_equals( $source_hash, $target_hash ) ) {
					return new WP_Error( 'rollback_failed', __( 'The attachment was only partially restored: a file could not be restored and verified.', 'emcp-tools' ) );
				}
			} else {
				return new WP_Error( 'backup_missing', __( 'An attachment backup disappeared during restoration.', 'emcp-tools' ) );
			}
		}
		return true;
	}

	/**
	 * Undo a user creation by deleting the user. Refuses if the user has since
	 * gained administrator-level capabilities (safety).
	 *
	 * @param array $rb Rollback ref: { user_id }.
	 * @return true|WP_Error
	 */
	private static function rollback_user_create( array $rb ) {
		$user_id = (int) ( $rb['user_id'] ?? 0 );
		if ( $user_id <= 0 ) {
			return new WP_Error( 'rollback_failed', __( 'Missing user id.', 'emcp-tools' ) );
		}
		if ( function_exists( 'get_userdata' ) && ! get_userdata( $user_id ) ) {
			return true; // Already gone.
		}
		if ( function_exists( 'user_can' ) && user_can( $user_id, 'manage_options' ) ) {
			return new WP_Error( 'rollback_refused', __( 'This user now has administrator capabilities and will not be deleted by a rollback.', 'emcp-tools' ) );
		}
		if ( ! function_exists( 'wp_delete_user' ) ) {
			return new WP_Error( 'rollback_failed', __( 'User deletion is unavailable.', 'emcp-tools' ) );
		}
		$result = wp_delete_user( $user_id );
		return $result && ! get_userdata( $user_id ) ? true : new WP_Error( 'rollback_failed', __( 'Could not delete the created user.', 'emcp-tools' ) );
	}

	/**
	 * Restore a user's prior profile fields.
	 *
	 * @param array $rb Rollback ref: { user_id, before:{ field => value } }.
	 * @return true|WP_Error
	 */
	private static function rollback_user_fields( array $rb ) {
		$user_id = (int) ( $rb['user_id'] ?? 0 );
		$before  = ( isset( $rb['before'] ) && is_array( $rb['before'] ) ) ? $rb['before'] : array();
		if ( $user_id <= 0 || empty( $before ) || ! function_exists( 'wp_update_user' ) ) {
			return new WP_Error( 'rollback_failed', __( 'Cannot restore this user.', 'emcp-tools' ) );
		}
		$res = wp_update_user( array_merge( array( 'ID' => $user_id ), $before ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$user = get_userdata( $user_id );
		foreach ( $before as $key => $value ) {
			if ( ! $res || ! $user || (string) ( $user->$key ?? '' ) !== (string) $value ) {
				return new WP_Error( 'rollback_failed', __( 'Could not restore the user profile.', 'emcp-tools' ) );
			}
		}
		return true;
	}

	/**
	 * Restore ACF field values by re-writing the prior raw values through ACF
	 * (by field key), which correctly reverses simple and complex fields alike.
	 *
	 * @param array $rb Rollback ref: { acf_target, before:{ field_key => value } }.
	 * @return true|WP_Error
	 */
	private static function rollback_acf_fields( array $rb ) {
		if ( ! function_exists( 'update_field' ) ) {
			return new WP_Error( 'rollback_failed', __( 'ACF is not available to restore these fields.', 'emcp-tools' ) );
		}
		$target = $rb['acf_target'] ?? 0;
		$before = ( isset( $rb['before'] ) && is_array( $rb['before'] ) ) ? $rb['before'] : array();
		if ( empty( $before ) ) {
			return new WP_Error( 'rollback_failed', __( 'No ACF values to restore.', 'emcp-tools' ) );
		}
		foreach ( $before as $key => $value ) {
			update_field( (string) $key, wp_slash( $value ), $target );
			if ( ! function_exists( 'get_field' ) || maybe_serialize( EMCP_Tools_Change_Recorder::as_stored_deep( get_field( (string) $key, $target, false ) ) ) !== maybe_serialize( EMCP_Tools_Change_Recorder::as_stored_deep( $value ) ) ) {
				return new WP_Error( 'rollback_failed', __( 'Could not restore an ACF field value.', 'emcp-tools' ) );
			}
		}
		return true;
	}

	/**
	 * Restore option values from a before-image. `values` maps each option to its
	 * prior value, or the marker '__ABSENT__' when it did not exist (deleted on undo).
	 *
	 * @param array $rb Rollback ref: { values:{ option => prior|'__ABSENT__' } } or { option, before }.
	 * @return true|WP_Error
	 */
	private static function rollback_option( array $rb ) {
		$values = ( isset( $rb['values'] ) && is_array( $rb['values'] ) ) ? $rb['values'] : array();
		if ( empty( $values ) ) {
			return new WP_Error( 'rollback_failed', __( 'No option values to restore.', 'emcp-tools' ) );
		}
		foreach ( $values as $name => $value ) {
			$name = (string) $name;
			if ( '__ABSENT__' === $value ) {
				delete_option( $name );
				$absent = new \stdClass();
				if ( $absent !== get_option( $name, $absent ) ) {
					return new WP_Error( 'rollback_failed', __( 'Could not remove the created option.', 'emcp-tools' ) );
				}
			} else {
				if ( 'emcp_tools_disabled_tools' === $name && is_array( $value ) ) {
					$value = EMCP_Tools_Settings_Sync::current_slugs( $value );
				}
				update_option( $name, $value );
				if ( maybe_serialize( EMCP_Tools_Change_Recorder::as_stored( get_option( $name ) ) ) !== maybe_serialize( EMCP_Tools_Change_Recorder::as_stored( $value ) ) ) {
					return new WP_Error( 'rollback_failed', __( 'Could not restore the option value.', 'emcp-tools' ) );
				}
			}
		}
		return true;
	}

	/**
	 * Restore post/term meta from a before-image.
	 *
	 * `before` maps meta_key => prior value (as returned by get_*_meta(single);
	 * an empty string/array means the key was unset, so it is deleted on undo).
	 *
	 * @param array $rb Rollback ref: { object:'post'|'term', id:int, before:array }.
	 * @return true|WP_Error
	 */
	private static function rollback_meta( array $rb ) {
		$object = 'term' === ( $rb['object'] ?? '' ) ? 'term' : 'post';
		$id     = (int) ( $rb['id'] ?? 0 );
		$before = ( isset( $rb['before'] ) && is_array( $rb['before'] ) ) ? $rb['before'] : array();
		if ( $id <= 0 ) {
			return new WP_Error( 'rollback_failed', __( 'Missing object id.', 'emcp-tools' ) );
		}
		foreach ( $before as $key => $value ) {
			$key   = (string) $key;
			$empty = '' === $value || array() === $value || null === $value;
			if ( 'term' === $object ) {
				$empty ? delete_term_meta( $id, $key ) : update_term_meta( $id, $key, wp_slash( $value ) );
				$actual = get_term_meta( $id, $key, ! $empty );
			} else {
				$empty ? delete_post_meta( $id, $key ) : update_post_meta( $id, $key, wp_slash( $value ) );
				$actual = get_post_meta( $id, $key, ! $empty );
			}
			if ( $empty ? array() !== $actual : maybe_serialize( $actual ) !== maybe_serialize( $value ) ) {
				return new WP_Error( 'rollback_failed', __( 'Could not restore the metadata value.', 'emcp-tools' ) );
			}
		}
		return true;
	}

	/**
	 * Restore a post's prior fields, meta, and terms (content/media/Gutenberg).
	 *
	 * @param array $rb Rollback ref: { post_id, before:{ fields, meta, terms } }.
	 * @return true|WP_Error
	 */
	private static function rollback_post_fields( array $rb ) {
		$post_id = (int) ( $rb['post_id'] ?? 0 );
		$before  = ( isset( $rb['before'] ) && is_array( $rb['before'] ) ) ? $rb['before'] : array();
		if ( $post_id <= 0 || ! get_post( $post_id ) ) {
			return new WP_Error( 'rollback_failed', __( 'The post no longer exists.', 'emcp-tools' ) );
		}
		// Entries up to 3.23.4 name a mixed-case key in lowercase and took its value for absent. The database
		// ignores case, so "delete eventdate" would remove the owner's "eventDate".
		$names = array_map( 'strval', array_keys( (array) get_post_meta( $post_id ) ) );
		foreach ( (array) ( $before['meta'] ?? array() ) as $key => $value ) {
			if ( '__DELETE__' === $value && ! in_array( (string) $key, $names, true ) && in_array( strtolower( (string) $key ), array_map( 'strtolower', $names ), true ) ) {
				/* translators: %s: custom field name */
				return new WP_Error( 'snapshot_incomplete', sprintf( __( 'This entry did not record the earlier value of the custom field "%s". Nothing was changed.', 'emcp-tools' ), (string) $key ) );
			}
		}
		$fields = ( isset( $before['fields'] ) && is_array( $before['fields'] ) ) ? $before['fields'] : array();
		if ( ! empty( $fields ) ) {
			$fields['ID'] = $post_id;
			$result = wp_update_post( wp_slash( $fields ), true );
			if ( is_wp_error( $result ) || ! $result ) {
				return is_wp_error( $result ) ? $result : new WP_Error( 'rollback_failed', __( 'Could not restore the post fields.', 'emcp-tools' ) );
			}
			$post = get_post( $post_id );
			foreach ( $fields as $key => $value ) {
				if ( ! $post || (string) ( $post->$key ?? '' ) !== (string) $value ) {
					return new WP_Error( 'rollback_failed', __( 'The restored post fields did not match the snapshot.', 'emcp-tools' ) );
				}
			}
		}
		foreach ( (array) ( $before['meta'] ?? array() ) as $key => $value ) {
			$key = (string) $key;
			if ( '__DELETE__' === $value ) {
				delete_post_meta( $post_id, $key );
				if ( array() !== get_post_meta( $post_id, $key, false ) ) {
					return new WP_Error( 'rollback_failed', __( 'Could not remove the created metadata.', 'emcp-tools' ) );
				}
			} else {
				update_post_meta( $post_id, $key, wp_slash( $value ) );
				if ( maybe_serialize( get_post_meta( $post_id, $key, true ) ) !== maybe_serialize( $value ) ) {
					return new WP_Error( 'rollback_failed', __( 'Could not restore the metadata.', 'emcp-tools' ) );
				}
			}
		}
		foreach ( (array) ( $before['meta_rows'] ?? array() ) as $key => $values ) {
			if ( ! is_array( $values ) ) {
				return new WP_Error( 'snapshot_invalid', __( 'The metadata snapshot is invalid.', 'emcp-tools' ) );
			}
			if ( get_post_meta( $post_id, (string) $key, false ) !== $values ) {
				delete_post_meta( $post_id, (string) $key );
				if ( array() !== get_post_meta( $post_id, (string) $key, false ) ) {
					return new WP_Error( 'rollback_failed', __( 'Could not clear the metadata before restoring it.', 'emcp-tools' ) );
				}
				foreach ( $values as $value ) {
					if ( false === add_post_meta( $post_id, (string) $key, wp_slash( $value ) ) ) {
						return new WP_Error( 'rollback_failed', __( 'Could not restore a metadata row.', 'emcp-tools' ) );
					}
				}
			}
			if ( get_post_meta( $post_id, (string) $key, false ) !== $values ) {
				return new WP_Error( 'rollback_failed', __( 'The restored metadata did not match the snapshot.', 'emcp-tools' ) );
			}
			if ( '_elementor_page_settings' === $key ) {
				// Elementor builds the stylesheet again on the next page view; cached copies of
				// the page link to the old file until then (#223).
				delete_post_meta( $post_id, '_elementor_css' );
				delete_post_meta( $post_id, '_elementor_element_cache' );
			}
		}
		foreach ( (array) ( $before['terms'] ?? array() ) as $tax => $ids ) {
			$ids = array_map( 'intval', (array) $ids );
			$result = wp_set_object_terms( $post_id, $ids, (string) $tax, false );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$actual = wp_get_object_terms( $post_id, (string) $tax, array( 'fields' => 'ids' ) );
			if ( is_wp_error( $actual ) ) {
				return $actual;
			}
			$actual = array_map( 'intval', (array) $actual );
			sort( $actual );
			sort( $ids );
			if ( $actual !== $ids ) {
				return new WP_Error( 'rollback_failed', __( 'Could not restore the taxonomy terms.', 'emcp-tools' ) );
			}
		}
		return true;
	}

	/**
	 * Undo a post creation by deleting the created post.
	 *
	 * @param array $rb Rollback ref: { post_id }.
	 * @return true|WP_Error
	 */
	private static function rollback_post_create( array $rb ) {
		$post_id = (int) ( $rb['post_id'] ?? 0 );
		if ( $post_id <= 0 ) {
			return new WP_Error( 'rollback_failed', __( 'Missing post id.', 'emcp-tools' ) );
		}
		if ( ! get_post( $post_id ) ) {
			foreach ( (array) ( $rb['created_files'] ?? array() ) as $path ) {
				clearstatcache( true, $path );
				if ( file_exists( $path ) ) {
					return new WP_Error( 'rollback_failed', __( 'The attachment is gone but an uploaded file remains. Manual file cleanup is required.', 'emcp-tools' ) );
				}
			}
			return true; // Already gone.
		}
		$post = get_post( $post_id );
		$files = ! empty( $rb['creation_guard'] ) && 'attachment' === ( $post->post_type ?? '' )
			? EMCP_Tools_Change_Recorder::attachment_files( $post_id ) : array();
		$files = array_unique( array_merge( $files, (array) ( $rb['created_files'] ?? array() ) ) );
		// WP's path_join() does not recognize Windows drive paths with forward
		// slashes. Give core a native path for this attachment so its own guarded
		// deletion removes the sub-sizes too; retain all WordPress delete hooks.
		$native_path = static function ( $file, $attachment_id ) use ( $post_id ) {
			return (int) $attachment_id === $post_id ? ( realpath( $file ) ?: $file ) : $file;
		};
		$normalize = '\\' === DIRECTORY_SEPARATOR && ! empty( $files ) && function_exists( 'add_filter' );
		if ( $normalize ) {
			add_filter( 'get_attached_file', $native_path, PHP_INT_MAX, 2 );
		}
		try {
			$result = wp_delete_post( $post_id, true );
		} finally {
			if ( $normalize ) {
				remove_filter( 'get_attached_file', $native_path, PHP_INT_MAX );
			}
		}
		if ( ! $result || get_post( $post_id ) ) {
			return new WP_Error( 'rollback_failed', __( 'Could not delete the created post.', 'emcp-tools' ) );
		}
		foreach ( $files as $path ) {
			clearstatcache( true, $path );
			if ( file_exists( $path ) ) {
				return new WP_Error( 'rollback_failed', __( 'The attachment was removed, but an uploaded file could not be deleted. Inspect the files before retrying.', 'emcp-tools' ) );
			}
		}
		return true;
	}

	/**
	 * Undo a post deletion — untrash a trashed post, or re-insert a force-deleted
	 * one from its snapshot (post + meta + terms), preserving the id when free.
	 *
	 * @param array $rb Rollback ref: { mode:'untrash'|'reinsert', post_id?, snapshot? }.
	 * @return true|WP_Error
	 */
	private static function rollback_post_restore( array $rb ) {
		if ( 'untrash' === ( $rb['mode'] ?? '' ) ) {
			$post_id = (int) ( $rb['post_id'] ?? 0 );
			if ( $post_id <= 0 ) {
				return new WP_Error( 'rollback_failed', __( 'Missing post id.', 'emcp-tools' ) );
			}
			// Core untrashes to draft; undo puts back the status the post had (3.22.1).
			$keep   = static function ( $status, $id, $previous ) use ( $post_id ) {
				return (int) $id === $post_id && is_string( $previous ) && '' !== $previous ? $previous : $status;
			};
			add_filter( 'wp_untrash_post_status', $keep, 10, 3 );
			try {
				$result = wp_untrash_post( $post_id );
			} finally {
				remove_filter( 'wp_untrash_post_status', $keep, 10 );
			}
			$post = get_post( $post_id );
			return $result && $post && 'trash' !== $post->post_status ? true : new WP_Error( 'rollback_failed', __( 'Could not restore the trashed post.', 'emcp-tools' ) );
		}
		$snap = ( isset( $rb['snapshot'] ) && is_array( $rb['snapshot'] ) ) ? $rb['snapshot'] : array();
		$post = ( isset( $snap['post'] ) && is_array( $snap['post'] ) ) ? $snap['post'] : array();
		if ( empty( $post ) ) {
			return new WP_Error( 'rollback_failed', __( 'No snapshot to restore.', 'emcp-tools' ) );
		}
		// Also guard legacy snapshots loaded from blobs: restoring just the
		// attachment row and metadata would leave a broken media-library item.
		if ( 'attachment' === ( $post['post_type'] ?? '' ) ) {
			return new WP_Error( 'snapshot_incomplete', __( 'This generic post snapshot has no attachment file backups. Automatic rollback is unavailable.', 'emcp-tools' ) );
		}
		$old_id = (int) ( $post['ID'] ?? 0 );
		if ( $old_id <= 0 || get_post( $old_id ) ) {
			return new WP_Error( 'restore_identity_conflict', __( 'The original post ID is unavailable. Nothing was restored.', 'emcp-tools' ) );
		}
		unset( $post['ID'] );
		if ( $old_id > 0 && ! get_post( $old_id ) ) {
			$post['import_id'] = $old_id; // Reuse the original id when it is free.
		}
		$new_id = wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}
		$new_id = (int) $new_id;
		if ( $old_id !== $new_id ) {
			return new WP_Error( 'rollback_failed', __( 'The original post ID could not be restored. Inspect the partially restored post before retrying.', 'emcp-tools' ) );
		}
		foreach ( (array) ( $snap['meta'] ?? array() ) as $key => $values ) {
			// save_post handlers that ran during the insert may have written this
			// key already (Elementor Pro's snippet handler does); the snapshot wins.
			delete_post_meta( $new_id, (string) $key );
			foreach ( (array) $values as $value ) {
				if ( false === add_post_meta( $new_id, (string) $key, wp_slash( maybe_unserialize( $value ) ) ) ) {
					return new WP_Error( 'rollback_failed', __( 'The post was only partially restored: metadata could not be written.', 'emcp-tools' ) );
				}
			}
		}
		foreach ( (array) ( $snap['terms'] ?? array() ) as $tax => $ids ) {
			$result = wp_set_object_terms( $new_id, array_map( 'intval', (array) $ids ), (string) $tax, false );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		return true;
	}

	/**
	 * Confine a filesystem target to ABSPATH via the shared guard.
	 *
	 * @param string $target Absolute path.
	 * @return string|WP_Error Canonical path or error.
	 */
	private static function guard_target( string $target ) {
		if ( class_exists( 'EMCP_Tools_Filesystem_Guard' ) ) {
			return EMCP_Tools_Filesystem_Guard::resolve_path( $target );
		}
		return $target;
	}

	/**
	 * A short unique id.
	 *
	 * @return string
	 */
	private static function uid(): string {
		return substr( md5( uniqid( '', true ) ), 0, 12 );
	}

	/**
	 * Current user login (best-effort).
	 *
	 * @return string
	 */
	private static function current_login(): string {
		if ( function_exists( 'wp_get_current_user' ) ) {
			$u = wp_get_current_user();
			if ( $u && isset( $u->user_login ) ) {
				return (string) $u->user_login;
			}
		}
		return '';
	}
}
