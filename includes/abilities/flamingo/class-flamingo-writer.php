<?php
/** Native status transitions and content-free, conflict-aware History. */
defined( 'ABSPATH' ) || exit;
final class EMCP_Tools_Flamingo_Writer {
	const HISTORY = 'flamingo-status';
	public static function boot(): void {
		add_filter( 'emcp_tools_change_current_hash', array( __CLASS__, 'history_hash' ), 10, 2 );
		add_filter( 'emcp_tools_change_apply_rollback', array( __CLASS__, 'history_apply' ), 10, 3 ); }
	private static function locked( callable $fn ) {
		$lease = new EMCP_Tools_Lease();
		$owner = wp_generate_uuid4();
		if ( ! $lease->acquire( 'flamingo_native', $owner, 120 ) ) {
			return EMCP_Tools_Flamingo_Api::error( 'busy', 'Another Flamingo change is running.' );
		} try {
			return $fn();
		} finally {
			$lease->release( 'flamingo_native', $owner ); } }
	private static function check( int $id, string $target ) {
		if ( ! EMCP_Tools_Flamingo_Api::allowed() ) {
			return EMCP_Tools_Flamingo_Api::error( 'forbidden', 'Pro and native Flamingo access required.' ); }
		$object = EMCP_Tools_Flamingo_Api::object( $id );
		if ( is_wp_error( $object ) ) {
			return $object; }
		if ( ! in_array( get_post_status( $id ), array( 'publish', 'flamingo-spam', 'trash' ), true ) || ! in_array( $target, array( 'publish', 'flamingo-spam', 'trash' ), true ) ) {
			return EMCP_Tools_Flamingo_Api::error( 'unsupported_status', 'This native status is unsupported.' ); }
		if ( ! empty( $object->akismet ) ) {
			return EMCP_Tools_Flamingo_Api::error( 'external_side_effect', 'Messages carrying Akismet payloads require native moderation.' ); }
		if ( 'trash' === $target && ! EMPTY_TRASH_DAYS ) {
			return EMCP_Tools_Flamingo_Api::error( 'trash_disabled', 'Native trash would permanently delete this message.' ); }
		foreach ( array( 'flamingo_delete_inbound_message', 'flamingo_spam_inbound_message', 'flamingo_unspam_inbound_message' ) as $cap ) {
			if ( ! current_user_can( $cap, $id ) ) {
				return EMCP_Tools_Flamingo_Api::error( 'forbidden', 'Native moderation capability denied.' ); }
		}
		return $object;
	}
	private static function transition( int $id, string $target ) {
		$object = self::check( $id, $target );
		if ( is_wp_error( $object ) ) {
			return $object; }
		if ( get_post_status( $id ) === $target ) {
			return true; }
		if ( 'trash' === $target ) {
			$object->trash(); } else {
			if ( 'trash' === get_post_status( $id ) ) {
				$previous = get_post_meta( $id, '_wp_trash_meta_status', true );
				if ( ! in_array( $previous, array( 'publish', 'flamingo-spam' ), true ) ) {
					return EMCP_Tools_Flamingo_Api::error( 'restore_unavailable', 'The native previous status is unavailable.' ); }
				$filter = static function ( $status, $post_id, $old ) use ( $id, $previous ) {
					return $post_id === $id ? $previous : $status;
				};
				add_filter( 'wp_untrash_post_status', $filter, 10, 3 );
				try {
					$object->untrash();
				} finally {
					remove_filter( 'wp_untrash_post_status', $filter, 10 ); }
				$object = EMCP_Tools_Flamingo_Api::object( $id );
				if ( is_wp_error( $object ) ) {
					return $object; }
			}
			if ( 'flamingo-spam' === $target ) {
				$object->spam();
			} else {
				$object->unspam(); }
			}
			clean_post_cache( $id );
			return get_post_status( $id ) === $target;
	}
	private static function record( string $operation, int $id, string $before, bool $irreversible = false ): string {
		return EMCP_Tools_Change_Log::record(
			array(
				'domain'   => 'flamingo',
				'action'   => $operation,
				'target'   => (string) $id,
				'summary'  => 'Flamingo message status: ' . $operation,
				'rollback' => $irreversible ? array(
					'type'   => 'irreversible',
					'reason' => 'Inspect the native status and audit trail after a failed transition.',
				) : array(
					'type'          => self::HISTORY,
					'id'            => $id,
					'before_status' => $before,
					'after_hash'    => EMCP_Tools_Flamingo_Api::hash( $id ),
				),
			)
		);
	}
	private static function change( string $operation, int $id, string $target, bool $history = true ) {
		$before      = get_post_status( $id );
		$before_hash = EMCP_Tools_Flamingo_Api::hash( $id );
		try {
			$result = self::transition( $id, $target );
		} catch ( Throwable $e ) {
			$result = false; }
		// Native hooks may change access after untrash has committed. An error is not proof of no write.
		if ( is_wp_error( $result ) && hash_equals( $before_hash, EMCP_Tools_Flamingo_Api::hash( $id ) ) ) {
			return $result; }
		if ( true !== $result ) {
			try {
				$recovery = self::transition( $id, $before );
			} catch ( Throwable $e ) {
				$recovery = false; }
			$change = self::record( 'partial-' . $operation, $id, $before, true );
			return new WP_Error(
				'partial_write',
				'Native transition did not finish cleanly. Inspect the status and native audit trail before retrying.',
				array(
					'status_recovered' => true === $recovery,
					'change_id'        => $change,
				)
			);
		}
		if ( ! $history ) {
			return true; }
		$change = self::record( $operation, $id, $before );
		if ( '' === $change ) {
			try {
				self::transition( $id, $before );
			} catch ( Throwable $e ) {
			} return EMCP_Tools_Flamingo_Api::error( 'partial_write', 'History failed. Inspect the native status before retrying.' ); }
		return array(
			'id'        => $id,
			'status'    => get_post_status( $id ),
			'version'   => EMCP_Tools_Flamingo_Api::hash( $id ),
			'change_id' => $change,
		);
	}
	public static function write( string $operation, array $args ) {
		return self::locked(
			static function () use ( $operation, $args ) {
				$id     = $args['id'];
				$object = EMCP_Tools_Flamingo_Api::object( $id );
				if ( is_wp_error( $object ) ) {
					return $object; }
				$target = array(
					'spam'    => 'flamingo-spam',
					'unspam'  => 'publish',
					'trash'   => 'trash',
					'restore' => get_post_meta( $id, '_wp_trash_meta_status', true ),
				)[ $operation ];
				$valid  = self::check( $id, $target );
				if ( is_wp_error( $valid ) ) {
					return $valid; }
				if ( ! hash_equals( EMCP_Tools_Flamingo_Api::hash( $id ), $args['version'] ) ) {
					return EMCP_Tools_Flamingo_Api::error( 'conflict', 'Message changed. Read it again.' ); }
				if ( 'restore' === $operation && 'trash' !== get_post_status( $id ) || in_array( $operation, array( 'spam', 'unspam' ), true ) && 'trash' === get_post_status( $id ) ) {
					return EMCP_Tools_Flamingo_Api::error( 'invalid_transition', 'Restore a trashed message before moderating it.' ); }
				if ( ! empty( $args['dry_run'] ) ) {
					return array(
						'dry_run'   => true,
						'validated' => true,
					); }
				return self::change( $operation, $id, $target );
			}
		);
	}
	public static function history_hash( $hash, array $rb ): string {
		return self::HISTORY === ( $rb['type'] ?? '' ) ? EMCP_Tools_Flamingo_Api::hash( $rb['id'] ) : (string) $hash; }
	public static function history_apply( $result, array $rb, bool $force ) {
		if ( self::HISTORY !== ( $rb['type'] ?? '' ) ) {
			return $result;
		} $ready = EMCP_Tools_Flamingo_Api::ready();
		if ( is_wp_error( $ready ) ) {
			return $ready; }
		return self::locked(
			static function () use ( $rb, $force ) {
				$valid = self::check( $rb['id'], $rb['before_status'] );
				if ( is_wp_error( $valid ) ) {
					return $valid;
				} if ( ! $force && ! hash_equals( $rb['after_hash'], self::history_hash( '', $rb ) ) ) {
					return EMCP_Tools_Flamingo_Api::error( 'conflict', 'Message changed before undo acquired its lease.' );
				} return self::change( 'undo', $rb['id'], $rb['before_status'], false );
			}
		);
	}
}
