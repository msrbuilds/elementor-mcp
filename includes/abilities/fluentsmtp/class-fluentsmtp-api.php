<?php
/** Bounded, credential-free native FluentSMTP access. */
defined( 'ABSPATH' ) || exit;
final class EMCP_Tools_Fluentsmtp_Api {
	/** Oldest qualified release. Later releases in the same major series are accepted (#211). */
	public const TESTED_VERSION = '2.4.1';
	public static function active(): bool {
		return function_exists( 'fluentMailGetSettings' ) && defined( 'FLUENTMAIL_PLUGIN_VERSION' ); }
	public static function allowed(): bool {
		return current_user_can( 'manage_options' ) && ( ! self::active() || fluentMailCurrentUserCanManage() ); }
	public static function error( string $code, string $message ): WP_Error {
		return new WP_Error( $code, $message ); }
	public static function ready() {
		if ( ! self::active() ) {
			return self::error( 'plugin_inactive', 'Activate FluentSMTP first.' ); }
		if ( ! EMCP_Tools_Version_Gate::accepts( FLUENTMAIL_PLUGIN_VERSION, self::TESTED_VERSION ) ) {
			return self::error( 'unsupported_version', EMCP_Tools_Version_Gate::message( 'FluentSMTP', self::TESTED_VERSION ) ); }
		if ( is_multisite() ) {
			return self::error( 'unsupported_environment', 'This adapter currently supports single-site configuration.' ); }
		return true;
	}
	public static function settings(): array {
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( 'fluentmail-settings', 'options' );
		return (array) fluentMailGetSettings( array(), false );
	}
	private static function refresh( string $sender ): void {
		static $manager;
		if ( ! $manager ) {
			$manager = new class() extends FluentMail\App\Services\Mailer\Manager {
				public function __construct() {}
				public function refresh(): void {
					$this->loadConfigAndSettings(); }
			}; }
		$manager->refresh();
		fluentMailGetProvider( $sender, true );
	}
	public static function receipt_key( string $id ): string {
		return 'emcp_fluentsmtp_test_' . hash( 'sha256', strtolower( $id ) ); }
	public static function read( string $operation, array $args ) {
		if ( 'test-status' === $operation ) {
			$key = self::receipt_key( $args['request_id'] );
			wp_cache_delete( $key, 'options' );
			$row = get_option( $key );
			if ( ! is_array( $row ) || (int) $row['actor'] !== get_current_user_id() ) {
				return self::error( 'not_found', 'No test receipt exists for this actor and request.' ); }
			return self::public_receipt( $row );
		}
		$settings = self::settings();
		if ( 'list-connections' === $operation ) {
			$items = array();
			foreach ( $settings['connections'] ?? array() as $key => $connection ) {
				$p       = $connection['provider_settings'] ?? array();
				$items[] = array(
					'id'           => $key,
					'provider'     => sanitize_key( $p['provider'] ?? '' ),
					'sender_email' => sanitize_email( $p['sender_email'] ?? '' ),
				);
			} return array( 'connections' => $items );
		}
		if ( 'routing' === $operation ) {
			return array(
				'default_connection'  => $settings['misc']['default_connection'] ?? '',
				'fallback_connection' => $settings['misc']['fallback_connection'] ?? '',
				'mappings'            => $settings['mappings'] ?? array(),
			); }
		if ( 'health' === $operation ) {
			$items = array();
			foreach ( ( new FluentMail\App\Services\ConnectionHealth() )->getReport() as $key => $row ) {
				$items[] = array(
					'connection_id' => $key,
					'status'        => sanitize_key( $row['status'] ?? '' ),
					'checked_at'    => $row['checked_at'] ?? '',
				);
			} return array(
				'stored_health' => $items,
				'live_probe'    => false,
			);
		}
		if ( 'list-logs' === $operation || 'get-log' === $operation ) {
			$query = fluentMailDb()->table( 'fsmpt_email_logs' )->select( array( 'id', 'status', 'created_at', 'updated_at', 'retries', 'resent_count' ) );
			if ( 'get-log' === $operation ) {
				$row = $query->where( 'id', $args['id'] )->first();
				return $row ? (array) $row : self::error( 'not_found', 'Native mail log not found.' ); }
			if ( isset( $args['status'] ) ) {
				$query->where( 'status', $args['status'] ); }
			$rows  = $query->orderBy( 'id', 'DESC' )->limit( $args['per_page'] ?? 20 )->offset( ( $args['page'] ?? 0 ) * ( $args['per_page'] ?? 20 ) )->get();
			$count = fluentMailDb()->table( 'fsmpt_email_logs' );
			if ( isset( $args['status'] ) ) {
				$count->where( 'status', $args['status'] ); }
			return array(
				'items' => array_map(
					static function ( $row ) {
						return (array) $row;
					},
					(array) $rows
				),
				'total' => (int) $count->count(),
				'page'  => $args['page'] ?? 0,
			);
		}
		return array(
			'version'     => FLUENTMAIL_PLUGIN_VERSION,
			'connections' => count( $settings['connections'] ?? array() ),
			'simulation'  => 'yes' === ( $settings['misc']['simulate_emails'] ?? 'no' ),
			'logging'     => 'yes' === ( $settings['misc']['log_emails'] ?? 'yes' ),
		);
	}
	public static function public_receipt( array $row ): array {
		return array_intersect_key( $row, array_flip( array( 'request_id', 'state', 'change_id', 'created_at', 'log_ids' ) ) ); }
	public static function write( string $operation, array $args ) {
		if ( ! is_email( $args['recipient'] ) || preg_match( '/[\r\n]/', $args['recipient'] ) ) {
			return self::error( 'invalid_recipient', 'Provide one valid email address.' ); }
		$lease = new EMCP_Tools_Lease();
		$owner = wp_generate_uuid4();
		if ( ! $lease->acquire( 'fluentsmtp_send', $owner, 300 ) ) {
			return self::error( 'send_busy', 'Another test send is running.' ); }
		try {
			if ( ! self::allowed() ) {
				return self::error( 'forbidden', 'Native mail management permission is required.' ); }
			$settings   = self::settings();
			$connection = $settings['connections'][ $args['connection_id'] ]['provider_settings'] ?? array();
			$sender     = $connection['sender_email'] ?? '';
			if ( ! is_email( $sender ) || ( $settings['mappings'][ $sender ] ?? '' ) !== $args['connection_id'] ) {
				return self::error( 'connection_unavailable', 'Select a configured connection with an explicit sender mapping.' ); }
			if ( function_exists( 'wp_mail_smtp' ) ) {
				return self::error( 'competing_mailer', 'Deactivate the competing WP Mail SMTP plugin before sending through FluentSMTP.' ); }
			if ( ! empty( $args['dry_run'] ) ) {
				return array(
					'dry_run'   => true,
					'validated' => true,
				); }
			self::refresh( $sender );
			$key = self::receipt_key( $args['request_id'] );
			wp_cache_delete( $key, 'options' );
			$hash     = hash( 'sha256', get_current_user_id() . '|' . $args['recipient'] . '|' . $args['connection_id'] );
			$existing = get_option( $key );
			if ( is_array( $existing ) ) {
				return hash_equals( $existing['hash'], $hash ) ? self::public_receipt( $existing ) : self::error( 'request_conflict', 'This request ID is already bound to another input or actor.' ); }
			$row = array(
				'request_id' => strtolower( $args['request_id'] ),
				'actor'      => get_current_user_id(),
				'hash'       => $hash,
				'state'      => 'unknown',
				'created_at' => time(),
				'change_id'  => '',
			);
			if ( ! add_option( $key, $row, '', false ) ) {
				return self::error( 'reservation_failed', 'Could not reserve this request. Nothing sent.' ); }
			$row['change_id'] = EMCP_Tools_Change_Log::record(
				array(
					'domain'   => 'fluentsmtp',
					'action'   => 'send-test',
					'target'   => $row['request_id'],
					'summary'  => 'FluentSMTP test attempt. Inspect its receipt for the outcome.',
					'rollback' => array(
						'type'   => 'irreversible',
						'reason' => 'A mail attempt cannot be undone or automatically replayed.',
					),
				)
			);
			if ( '' === $row['change_id'] ) {
				$row['state'] = 'not_sent';
				update_option( $key, $row, false );
				return self::error( 'history_failed', 'Nothing sent because the audit record could not be saved.' ); }
			update_option( $key, $row, false );
			$intercepted = false;
			$observer    = static function ( $result ) use ( &$intercepted ) {
				if ( null !== $result ) {
					$intercepted = true;
				} return $result;
			};
			add_filter( 'pre_wp_mail', $observer, PHP_INT_MAX );
			global $wpdb;
			$events         = fluentMailDb()->getConnection()->getEventHandler();
			$table          = $wpdb->prefix . 'fsmpt_email_logs';
			$previous       = $events->getEvent( 'after-insert', $table );
			$row['log_ids'] = array();
			$events->registerEvent(
				'after-insert',
				$table,
				static function ( $query, $id, $duration ) use ( &$row, $previous ) {
					global $wpdb;
					if ( 1 === (int) $wpdb->rows_affected && '' === $wpdb->last_error && (int) $id === (int) $wpdb->insert_id && $id > 0 ) {
						$row['log_ids'][] = (int) $id; }
					return $previous ? $previous( $query, $id, $duration ) : null;
				}
			);
			try {
				$result       = ( new FluentMail\App\Models\Settings() )->sendTestEmail(
					array(
						'email'  => $args['recipient'],
						'from'   => $sender,
						'isHtml' => 'false',
					),
					$settings
				);
				$row['state'] = $intercepted ? 'intercepted' : ( true === $result ? ( 'yes' === ( $settings['misc']['simulate_emails'] ?? 'no' ) || ( defined( 'FLUENTMAIL_SIMULATE_EMAILS' ) && FLUENTMAIL_SIMULATE_EMAILS ) ? 'simulated' : 'accepted' ) : 'failed' );
			} catch ( Throwable $error ) {
				$row['state'] = 'unknown'; } finally {
				remove_filter( 'pre_wp_mail', $observer, PHP_INT_MAX );
				$events->removeEvent( 'after-insert', $table );
				if ( $previous ) {
					$events->registerEvent( 'after-insert', $table, $previous ); }
				}
				// A failure here leaves the durable unknown receipt and prevents duplicate delivery.
				try {
					update_option( $key, $row, false );
					wp_cache_delete( $key, 'options' );
					if ( get_option( $key ) !== $row ) {
						$row['state'] = 'unknown'; }
				} catch ( Throwable $error ) {
					$row['state'] = 'unknown'; }
				return self::public_receipt( $row );
		} finally {
			$lease->release( 'fluentsmtp_send', $owner ); }
	}
}
