<?php
/**
 * Daily MCP activity counts for the Dashboard (spec 9.3). Incremented at the
 * same point the MCP log records a request.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Per-day calls, errors and tool counts.
 */
final class EMCP_Tools_Activity_Stats {

	const OPTION    = 'emcp_tools_activity_daily';
	const DAYS      = 90;
	const TOP_TOOLS = 50;
	const TOP_RANGE = 10;
	const DAY       = 86400;

	/** Keep one site-specific value per user. Never derive usage from installation age. */
	private static function review_key(): string {
		return 'emcp_tools_review_' . get_current_blog_id();
	}

	/** Exclude even unlicensed Pro packages and development overlays. */
	private static function free_build(): bool {
		static $free = null;
		return $free ??= ! file_exists( EMCP_TOOLS_DIR . '.emcp-pro' ) && ! EMCP_Tools_Pro_Loader::is_present();
	}

	/** Require successful tool calls more than 72 hours apart, even across log rotation. */
	private static function note_tool_use( int $now ): void {
		$user = get_current_user_id();
		if ( ! $user ) {
			return;
		}
		$key   = self::review_key();
		$first = get_user_meta( $user, $key, true );
		if ( '' === $first ) {
			add_user_meta( $user, $key, $now, true );
		} elseif ( (int) $first > 0 && $now - (int) $first > 3 * self::DAY ) {
			// A long-lived MCP worker may still have the timestamp cached after dismissal.
			update_user_meta( $user, $key, 'ready', $first );
		}
	}

	/** Claim the single display on the user's own EMCP dashboard, even across concurrent tabs. */
	public static function claim_review_notice( string $tab ): bool {
		if ( 'dashboard' !== $tab || ! self::free_build() ) {
			return false;
		}
		$user = get_current_user_id();
		$key  = self::review_key();
		return $user && 'ready' === get_user_meta( $user, $key, true )
			&& update_user_meta( $user, $key, 'shown', 'ready' );
	}

	/**
	 * Count one request.
	 *
	 * @param string   $tool  Tool name for tools/call, '' otherwise.
	 * @param bool     $error Whether it failed.
	 * @param int|null $now   Timestamp (tests).
	 */
	public static function record( string $tool, bool $error, ?int $now = null ): void {
		$now   = $now ?? time();
		$key   = self::day_key( $now );
		$stats = self::load();
		$day   = $stats[ $key ] ?? array(
			'calls'  => 0,
			'errors' => 0,
			'tools'  => array(),
		);

		++$day['calls'];
		if ( $error ) {
			++$day['errors'];
		}
		if ( '' !== $tool ) {
			if ( ! $error && self::free_build() ) {
				self::note_tool_use( $now );
			}
			$tool                  = substr( $tool, 0, 100 );
			$day['tools'][ $tool ] = (int) ( $day['tools'][ $tool ] ?? 0 ) + 1;
			if ( count( $day['tools'] ) > self::TOP_TOOLS ) {
				arsort( $day['tools'] );
				$day['tools'] = array_slice( $day['tools'], 0, self::TOP_TOOLS, true );
			}
		}
		$stats[ $key ] = $day;

		$oldest = self::day_key( $now - ( self::DAYS - 1 ) * self::DAY );
		foreach ( array_keys( $stats ) as $date ) {
			if ( $date < $oldest ) {
				unset( $stats[ $date ] );
			}
		}
		update_option( self::OPTION, $stats, false );
	}

	/**
	 * Per-day series (oldest first, zero-filled) and the top tools in the range.
	 *
	 * @param int      $days Number of days ending today.
	 * @param int|null $now  Timestamp (tests).
	 * @return array{days: array<int, array{date:string, calls:int, errors:int}>, tools: array<string,int>}
	 */
	public static function range( int $days, ?int $now = null ): array {
		$now   = $now ?? time();
		$days  = max( 1, min( self::DAYS, $days ) );
		$stats = self::load();
		$out   = array();
		$tools = array();
		// Calendar days, not 86400-second steps: around a DST change those
		// skip a date or repeat one.
		$tz    = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
		$today = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $tz )->setTime( 12, 0 );
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$key   = $today->modify( '-' . $i . ' days' )->format( 'Y-m-d' );
			$day   = $stats[ $key ] ?? array();
			$out[] = array(
				'date'   => $key,
				'calls'  => (int) ( $day['calls'] ?? 0 ),
				'errors' => (int) ( $day['errors'] ?? 0 ),
			);
			foreach ( (array) ( $day['tools'] ?? array() ) as $slug => $count ) {
				$tools[ $slug ] = ( $tools[ $slug ] ?? 0 ) + (int) $count;
			}
		}
		arsort( $tools );
		return array(
			'days'  => $out,
			'tools' => array_slice( $tools, 0, self::TOP_RANGE, true ),
		);
	}

	/**
	 * Site-local date key.
	 *
	 * @param int $ts Timestamp.
	 */
	public static function day_key( int $ts ): string {
		return function_exists( 'wp_date' ) ? (string) wp_date( 'Y-m-d', $ts ) : gmdate( 'Y-m-d', $ts );
	}

	/**
	 * Stored stats.
	 *
	 * @return array<string,array>
	 */
	private static function load(): array {
		// Fresh read, as in EMCP_Tools_MCP_Request_Log::all(): a long-running
		// stdio process must not write from its first cached copy.
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$stats = get_option( self::OPTION, array() );
		return is_array( $stats ) ? $stats : array();
	}
}
