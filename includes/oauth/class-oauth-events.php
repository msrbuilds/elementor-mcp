<?php
/**
 * A short log of OAuth registration events for the Connection screen (#209).
 *
 * "This site does not recognise the app" can mean the registration was never
 * stored, was deleted (by an admin, or pruned because it never signed in), or
 * the app is sending another id. The last 20 events let an admin tell these
 * apart. Entries hold no tokens, codes or full client ids.
 *
 * @package EMCP_Tools
 */

defined( 'ABSPATH' ) || exit;

final class EMCP_Tools_OAuth_Events {

	const OPTION = 'emcp_tools_oauth_events';
	const KEEP   = 20;

	/**
	 * Record one event.
	 *
	 * @param string $stage     register | authorize | gc | delete.
	 * @param string $result    ok | failed | unknown_client | deleted.
	 * @param string $client_id Client id; only short() of it is kept.
	 */
	public static function add( string $stage, string $result, string $client_id = '' ): void {
		$agent  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$events = self::recent();
		array_unshift(
			$events,
			array(
				'time'   => time(),
				'stage'  => sanitize_key( $stage ),
				'result' => sanitize_key( $result ),
				'client' => self::short( $client_id ),
				'agent'  => mb_substr( sanitize_text_field( $agent ), 0, 60 ),
			)
		);
		update_option( self::OPTION, array_slice( $events, 0, self::KEEP ), false );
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

	/** Newest first. */
	public static function recent(): array {
		$events = get_option( self::OPTION, array() );
		return is_array( $events ) ? array_values( array_filter( $events, 'is_array' ) ) : array();
	}
}
