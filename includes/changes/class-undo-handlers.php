<?php
/**
 * The classes that answer History's undo hooks.
 *
 * @package EMCP_Tools
 * @since   3.23.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Each integration with its own undo has a class whose boot() only adds callbacks to
 * the hooks below. Where classes load on demand (EMCP_Tools_Autoloader), those
 * classes wait until one of the hooks fires: an undo, or a write that checks its
 * History entry. Everywhere else they boot at once.
 *
 * A class whose boot() also adds other hooks names those in add(), so WordPress holds
 * their callbacks without the class being loaded; a class whose boot() schedules
 * something is not added here. VisitorBootTest compares the hooks of both ways of
 * booting, so a hook added to a boot() and forgotten here fails it.
 */
final class EMCP_Tools_Undo_Handlers {

	/** The hooks a waiting class may use. */
	const HOOKS = array(
		'emcp_tools_change_current_hash',
		'emcp_tools_change_apply_rollback',
		'emcp_tools_change_rollback_blocker',
		'emcp_tools_change_rollback_leases',
		'emcp_tools_change_details',
		'emcp_tools_change_entry_view',
		'emcp_tools_jet_option_restore_check',
		'emcp_tools_page_text_around',
	);

	/** @var string[] Classes waiting, in boot order. */
	private static $waiting = array();

	/** @var bool Whether the hooks are watched. */
	private static $watching = false;

	/**
	 * Boots a class now, or on first use of an undo hook.
	 *
	 * @param string  $class Class with a static boot(). Skipped when it does not exist (free build).
	 * @param array[] $more  The other hooks its boot() adds: array( hook, method, priority, accepted arguments ).
	 */
	public static function add( string $class, array $more = array() ): void {
		if ( ! EMCP_Tools_Autoloader::has( $class ) ) {
			return;
		}
		if ( ! EMCP_Tools_Autoloader::active() ) {
			$class::boot();
			return;
		}
		// boot() adds these again later: the same callback at the same place, so it stays one.
		foreach ( $more as $hook ) {
			add_filter( $hook[0], array( $class, $hook[1] ), $hook[2], $hook[3] );
		}
		self::$waiting[] = $class;
		if ( ! self::$watching ) {
			self::$watching = true;
			foreach ( self::HOOKS as $hook ) {
				add_filter( $hook, array( __CLASS__, 'attach' ), PHP_INT_MIN );
			}
		}
	}

	/**
	 * Runs before every other callback of the hook that fired; WordPress then also
	 * runs the callbacks added here, because their priorities are later. The classes
	 * boot before this callback is removed: a hook left without any callback is
	 * dropped by WordPress together with its run in progress, and the undo would go on
	 * without its leases and blockers.
	 *
	 * @param mixed $value The filtered value, unchanged.
	 * @return mixed
	 */
	public static function attach( $value = null ) {
		if ( ! self::$waiting ) {
			return $value; // A boot() below fired an undo hook itself.
		}
		$classes       = self::$waiting;
		self::$waiting = array();
		foreach ( $classes as $class ) {
			$class::boot();
		}
		foreach ( self::HOOKS as $hook ) {
			remove_filter( $hook, array( __CLASS__, 'attach' ), PHP_INT_MIN );
		}
		self::$watching = false;
		return $value;
	}
}
