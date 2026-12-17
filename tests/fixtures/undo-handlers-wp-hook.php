<?php
/**
 * EMCP_Tools_Undo_Handlers on WordPress's own hook code: prints, as JSON, what each
 * undo hook answers the first time it fires, booted up front and on demand.
 *
 * Argument: the WordPress folder.
 *
 * @package EMCP_Tools
 */

// phpcs:disable

define( 'ABSPATH', rtrim( $argv[1], '/\\' ) . '/' );
require ABSPATH . 'wp-includes/plugin.php';
require dirname( __DIR__, 2 ) . '/includes/class-autoloader.php';
require dirname( __DIR__, 2 ) . '/includes/changes/class-undo-handlers.php';

/** Adds one callback to every undo hook, as an integration's History class does. */
class EMCP_Test_Owner {
	public static $boots = 0;
	public static function boot(): void {
		self::$boots++;
		foreach ( EMCP_Tools_Undo_Handlers::HOOKS as $hook ) {
			add_filter( $hook, array( static::class, 'answer' ), 10, 2 );
		}
	}
	public static function answer( $value ) {
		return $value . '|' . static::class;
	}
}
class EMCP_Test_Guard extends EMCP_Test_Owner {
	public static function boot(): void {
		self::$boots++;
		foreach ( EMCP_Tools_Undo_Handlers::HOOKS as $hook ) {
			add_filter( $hook, array( static::class, 'answer' ), 1 );
		}
	}
}

$map = (string) tempnam( sys_get_temp_dir(), 'emcp' );
file_put_contents( $map, "<?php return array( 'emcp_test_none' => 'none.php' );" );

$out = array();
foreach ( array( 'up_front', 'on_demand' ) as $way ) {
	if ( 'on_demand' === $way ) {
		EMCP_Tools_Autoloader::add_map( $map, '' );
	}
	foreach ( EMCP_Tools_Undo_Handlers::HOOKS as $first ) {
		foreach ( EMCP_Tools_Undo_Handlers::HOOKS as $hook ) {
			remove_all_filters( $hook );
		}
		EMCP_Test_Owner::$boots = 0;
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Test_Owner' );
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Test_Guard' );
		$out[ $way ][ $first ] = array( apply_filters( $first, 'value', array() ), apply_filters( $first, 'again', array() ), EMCP_Test_Owner::$boots );
	}
}
unlink( $map );
echo json_encode( $out );
