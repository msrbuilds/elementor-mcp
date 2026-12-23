<?php
/**
 * A short log of OAuth registration events for the Connection screen (#209).
 *
 * "This site does not recognise the app" can mean the registration was never
 * stored, was deleted (by an admin, or pruned because it never signed in), or
 * the app is sending another id. The recent events let an admin tell these
 * apart. Entries hold no tokens, codes or full client ids.
 *
 * Anyone can open the sign-in page with a made-up client id, so those failures
 * go to their own smaller list, at most one write every THROTTLE seconds, with
 * repeats of the same code merged into one entry; they never push out the main
 * list. In the main list, repeats of the same event and code within
 * MERGE_WINDOW (an app re-registering on every reconnect) merge too, so they
 * cannot flush removal events. The user agent is whatever the caller sent.
 *
 * @package EMCP_Tools
 */

defined( 'ABSPATH' ) || exit;

/**
 * Short log of OAuth registration events for the Connection screen.
 */
final class EMCP_Tools_OAuth_Events {

	const OPTION           = 'emcp_tools_oauth_events';
	const OPTION_UNTRUSTED = 'emcp_tools_oauth_events_signin';
	const KEEP             = 20;
	const KEEP_UNTRUSTED   = 10;
	const THROTTLE         = 10;
	const MERGE_WINDOW     = 600;

	/**
	 * Record an event from an admin action, registration or housekeeping.
	 *
	 * @param string $stage     register | gc | delete.
	 * @param string $result    ok | failed | deleted.
	 * @param string $client_id Client id; only short() of it is kept.
	 */
	public static function add( string $stage, string $result, string $client_id = '' ): void {
		$now    = time();
		$events = self::read( self::OPTION );
		$entry  = self::entry( $stage, $result, $client_id, $now );
		if ( isset( $events[0] ) && self::same( $events[0], $entry ) && $now - (int) ( $events[0]['time'] ?? 0 ) < self::MERGE_WINDOW ) {
			$events[0]['count'] = (int) ( $events[0]['count'] ?? 1 ) + 1;
			$events[0]['time']  = $now;
		} else {
			array_unshift( $events, $entry );
		}
		update_option( self::OPTION, array_slice( $events, 0, self::KEEP ), false );
	}

	/**
	 * Record an event any visitor can trigger (a sign-in with an unknown client).
	 *
	 * @param string $stage     authorize.
	 * @param string $result    unknown_client.
	 * @param string $client_id Client id the caller sent.
	 * @param int    $now       Time (tests).
	 */
	public static function add_untrusted( string $stage, string $result, string $client_id = '', int $now = 0 ): void {
		$now    = $now > 0 ? $now : time();
		$events = self::read( self::OPTION_UNTRUSTED );
		$head   = $events[0] ?? null;
		if ( is_array( $head ) && $now - (int) ( $head['time'] ?? 0 ) < self::THROTTLE ) {
			return;
		}
		$entry = self::entry( $stage, $result, $client_id, $now );
		if ( is_array( $head ) && $now - (int) ( $head['time'] ?? 0 ) < self::MERGE_WINDOW && self::same( $head, $entry ) ) {
			$events[0]['count'] = (int) ( $head['count'] ?? 1 ) + 1;
			$events[0]['time']  = $now;
		} else {
			array_unshift( $events, $entry );
		}
		update_option( self::OPTION_UNTRUSTED, array_slice( $events, 0, self::KEEP_UNTRUSTED ), false );
	}

	/**
	 * Eight characters that tell client ids apart: EMCP ids all start with `emcp_`, so it is skipped.
	 *
	 * @param string $client_id Client id.
	 */
	public static function short( string $client_id ): string {
		$id = preg_replace( '/[^A-Za-z0-9_-]/', '', $client_id );
		if ( 0 === strpos( $id, 'emcp_' ) ) {
			$id = substr( $id, 5 );
		}
		return substr( $id, 0, 8 );
	}

	/** Both lists, newest first. */
	public static function recent(): array {
		$events = array_merge( self::read( self::OPTION ), self::read( self::OPTION_UNTRUSTED ) );
		usort( $events, static function ( $a, $b ) { return (int) ( $b['time'] ?? 0 ) <=> (int) ( $a['time'] ?? 0 ); } );
		return $events;
	}

	private static function same( array $a, array $b ): bool {
		return ( $a['stage'] ?? null ) === $b['stage'] && ( $a['result'] ?? null ) === $b['result'] && ( $a['client'] ?? null ) === $b['client'];
	}

	private static function entry( string $stage, string $result, string $client_id, int $now ): array {
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return array(
			'time'   => $now,
			'stage'  => sanitize_key( $stage ),
			'result' => sanitize_key( $result ),
			'client' => self::short( $client_id ),
			'agent'  => mb_substr( sanitize_text_field( $agent ), 0, 60 ),
			'count'  => 1,
		);
	}

	private static function read( string $option ): array {
		$events = get_option( $option, array() );
		return is_array( $events ) ? array_values( array_filter( $events, 'is_array' ) ) : array();
	}
}
