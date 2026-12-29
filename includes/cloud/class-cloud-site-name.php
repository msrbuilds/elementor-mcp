<?php
/**
 * Keeps the site's name in EMCP Cloud in step with its WordPress title.
 *
 * Cloud took the title once, at connect time, so a site renamed later (or a copy
 * renamed after it connected) kept its old name in the dashboard and the Gateway.
 * The title is sent again once a day and shortly after it changes, only when it
 * differs from the last one Cloud accepted. A name an owner set in the Cloud
 * dashboard is kept there; Cloud records the title but does not show it.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps the site name in EMCP Cloud in step with the WordPress title.
 */
class EMCP_Tools_Cloud_Site_Name {
	/** Single event scheduled after the title changes. */
	const HOOK = 'emcp_tools_cloud_site_name';

	/** Hash of the site id and title Cloud last accepted (not autoloaded). */
	const OPTION_SENT = 'emcp_tools_cloud_site_name_sent';

	/** After a failed report: the title and when to try again (not autoloaded). */
	const OPTION_HOLD = 'emcp_tools_cloud_site_name_hold';

	/** Delay after a title change, so a settings save never waits on Cloud. */
	const DELAY = 60;

	/**
	 * Wait after a failed report, as long as the keepalive waits between renewals.
	 * Each try may refresh the Cloud token, and every refresh rotates it, so a site
	 * Cloud keeps refusing must not rotate once a day for ever.
	 */
	const RETRY_AFTER = 604800;

	/** Answers that will not change for this title: give up until the title changes. */
	const FINAL_STATUS = array( 400, 409, 422 );

	/**
	 * @return void
	 */
	public static function init(): void {
		add_action( self::HOOK, array( __CLASS__, 'sync' ) );
		add_action( 'update_option_blogname', array( __CLASS__, 'schedule' ) );
	}

	/**
	 * Send the title soon, outside the request that changed it.
	 *
	 * @return void
	 */
	public static function schedule(): void {
		if ( ! EMCP_Tools_Cloud::is_connected() || wp_next_scheduled( self::HOOK ) ) {
			return;
		}
		wp_schedule_single_event( time() + self::DELAY, self::HOOK );
	}

	/**
	 * The site title as people read it. WordPress stores it HTML-escaped
	 * (`Copper &amp; Crema`), which Cloud would otherwise show literally.
	 *
	 * @return string
	 */
	public static function title(): string {
		return trim( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );
	}

	/**
	 * Report the title when Cloud has not accepted this one yet.
	 *
	 * Uses the same guards as the keepalive: an authenticated call can refresh the
	 * token, and a copy of the site doing that would revoke the original's tokens.
	 *
	 * @return string sent | unchanged | waiting | skipped | failed
	 */
	public static function sync(): string {
		$c = EMCP_Tools_Cloud::get_connection();
		if ( empty( $c['refresh_token'] ) || ! empty( $c['unhealthy'] ) || ! EMCP_Tools_Cloud::identity_bound() ) {
			return 'skipped';
		}
		if ( ( $c['installation_base'] ?? '' ) !== EMCP_Tools_Cloud::installation_base() ) {
			return 'skipped';
		}
		$title = self::title();
		if ( '' === $title ) {
			return 'skipped';
		}
		$key = hash( 'sha256', EMCP_Tools_Cloud::site_uuid() . "\n" . $title );
		if ( get_option( self::OPTION_SENT, '' ) === $key ) {
			return 'unchanged';
		}
		$hold = get_option( self::OPTION_HOLD, array() );
		if ( is_array( $hold ) && ( $hold['key'] ?? '' ) === $key && (int) ( $hold['until'] ?? 0 ) > time() ) {
			return 'waiting';
		}
		$res = EMCP_Tools_Cloud_Client::post(
			'/api/cloud/v1/site/profile',
			array(
				'name' => $title,
				// The address Cloud stored at connect time came from one of these.
				'base' => EMCP_Tools_Cloud_Connect::public_base(),
				'home' => EMCP_Tools_Cloud::installation_base(),
			)
		);
		if ( is_wp_error( $res ) ) {
			$data   = $res->get_error_data();
			$status = is_array( $data ) ? (int) ( $data['status'] ?? 0 ) : 0;
			// A refusal that will not change for this title waits for a new title;
			// anything else (an older Cloud's 404, an outage) waits a week.
			$until = in_array( $status, self::FINAL_STATUS, true ) ? PHP_INT_MAX : time() + self::RETRY_AFTER;
			update_option( self::OPTION_HOLD, array( 'key' => $key, 'until' => $until ), false );
			return 'failed';
		}
		update_option( self::OPTION_SENT, $key, false );
		delete_option( self::OPTION_HOLD );
		return 'sent';
	}

	/**
	 * Forget what was sent, so a new connection reports the title again.
	 *
	 * @return void
	 */
	public static function forget(): void {
		delete_option( self::OPTION_SENT );
		delete_option( self::OPTION_HOLD );
	}
}
