<?php
/**
 * Writes the class maps of the runtime files: includes/class-map.php for
 * EMCP_Tools_Bootstrap::RUNTIME_FILES, and pro/includes/class-map-pro.php for
 * EMCP_Tools_Pro_Loader::FILES when the Pro files are present. Files a runtime file
 * requires at its top level count as well.
 *
 * Usage: php tests/support/build-class-map.php [--check]
 *
 * @package EMCP_Tools
 */

// phpcs:disable

define( 'ABSPATH', __DIR__ );
$root = str_replace( '\\', '/', dirname( __DIR__, 2 ) );
require $root . '/includes/class-bootstrap.php';
require $root . '/includes/class-pro-loader.php';

/** Classes a file declares, and the files it requires outside classes and functions. */
function emcp_scan( string $file ): array {
	$tokens = array_values( array_filter( token_get_all( (string) file_get_contents( $file ) ), static function ( $t ) {
		return ! is_array( $t ) || ! in_array( $t[0], array( T_COMMENT, T_DOC_COMMENT, T_WHITESPACE ), true );
	} ) );
	$depth = 0;
	$kind  = ''; // What the outermost braces belong to: a declaration, or an if.
	$found = array( 'classes' => array(), 'requires' => array(), 'other' => array() );
	foreach ( $tokens as $i => $t ) {
		$id   = is_array( $t ) ? $t[0] : 0;
		$text = is_array( $t ) ? $t[1] : $t;
		if ( '{' === $text || T_CURLY_OPEN === $id || T_DOLLAR_OPEN_CURLY_BRACES === $id ) {
			$depth++;
		} elseif ( '}' === $text ) {
			$depth--;
		} elseif ( 0 === $depth && in_array( $id, array( T_CLASS, T_INTERFACE, T_TRAIT ), true ) ) {
			$kind               = 'declaration';
			$found['classes'][] = $tokens[ $i + 1 ][1];
		} elseif ( 0 === $depth && T_IF === $id ) {
			$kind = 'if';
		} elseif ( T_REQUIRE_ONCE === $id && ( 0 === $depth || 'if' === $kind ) ) {
			$rest = '';
			for ( $n = $i + 1; ';' !== $tokens[ $n ]; $n++ ) {
				$rest .= is_array( $tokens[ $n ] ) ? $tokens[ $n ][1] : $tokens[ $n ];
			}
			if ( ! preg_match( "#^(__DIR__|EMCP_TOOLS_DIR|dirname\(__DIR__(?:,(\d))?\))\.'([^']+)'$#", $rest, $m ) ) {
				fwrite( STDERR, "$file: cannot follow require_once $rest\n" );
				exit( 2 );
			}
			if ( 'EMCP_TOOLS_DIR' === $m[1] ) {
				$found['requires'][] = $GLOBALS['root'] . '/' . $m[3];
			} else {
				$found['requires'][] = ( '__DIR__' === $m[1] ? dirname( $file ) : dirname( $file, 1 + (int) ( $m[2] ?: 1 ) ) ) . $m[3];
			}
		} elseif ( T_FUNCTION === $id && is_array( $tokens[ $i + 1 ] ) && T_STRING === $tokens[ $i + 1 ][0] && 0 === $depth ) {
			$found['other'][] = $tokens[ $i + 1 ][1];
		} elseif ( 0 === $depth && T_STRING === $id && in_array( $text, array( 'add_action', 'add_filter', 'function_exists' ), true ) ) {
			$found['other'][] = $text;
		}
	}
	return $found;
}

/** Class => file for a list of files, requires followed. */
function emcp_map( array $files, string $base, array $known = array() ): array {
	$map  = array();
	$todo = $files;
	$seen = array();
	while ( $todo ) {
		$file = array_shift( $todo );
		if ( isset( $seen[ $file ] ) ) {
			continue;
		}
		$seen[ $file ] = true;
		if ( ! is_file( $file ) ) {
			fwrite( STDERR, "missing: $file\n" );
			exit( 2 );
		}
		$found = emcp_scan( $file );
		if ( $found['other'] ) {
			fwrite( STDERR, "$file does more than declare classes (" . implode( ', ', $found['other'] ) . "), so it cannot load on demand: move that to includes/functions.php or a hook\n" );
			exit( 2 );
		}
		foreach ( $found['classes'] as $class ) {
			$key = strtolower( $class );
			if ( ! isset( $known[ $key ] ) && 0 === strpos( $file, $base . '/' ) ) {
				$map[ $key ] = substr( $file, strlen( $base ) + 1 );
			}
		}
		$todo = array_merge( $todo, $found['requires'] );
	}
	ksort( $map );
	return $map;
}

/** The map as a PHP file. */
function emcp_render( array $map, string $of ): string {
	$out = "<?php\n/**\n * Classes of $of, by file.\n * Written by tests/support/build-class-map.php; do not edit.\n *\n * @package EMCP_Tools\n */\n\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n\nreturn array(\n";
	foreach ( $map as $class => $rel ) {
		$out .= "\t'$class' => '$rel',\n";
	}
	return $out . ");\n";
}

$list = static function ( string $class, string $name, string $base ): array {
	return array_map( static function ( $rel ) use ( $base ) { return "$base/$rel"; }, ( new ReflectionClassConstant( $class, $name ) )->getValue() );
};
$free  = emcp_map( $list( 'EMCP_Tools_Bootstrap', 'RUNTIME_FILES', $root ), $root );
$write = array( "$root/includes/class-map.php" => emcp_render( $free, 'EMCP_Tools_Bootstrap::RUNTIME_FILES' ) );
if ( is_dir( "$root/pro/includes" ) ) {
	$pro = emcp_map( $list( 'EMCP_Tools_Pro_Loader', 'FILES', "$root/pro" ), "$root/pro", $free );
	$write[ "$root/pro/includes/class-map-pro.php" ] = emcp_render( $pro, 'EMCP_Tools_Pro_Loader::FILES' );
}
$stale = 0;
foreach ( $write as $file => $text ) {
	$now = is_file( $file ) ? str_replace( "\r\n", "\n", (string) file_get_contents( $file ) ) : '';
	if ( $now === $text ) {
		continue;
	}
	$stale++;
	if ( in_array( '--check', $argv, true ) ) {
		echo "out of date: $file (run php tests/support/build-class-map.php)\n";
	} else {
		file_put_contents( $file, $text );
		echo "written: $file\n";
	}
}
exit( $stale && in_array( '--check', $argv, true ) ? 1 : 0 );
