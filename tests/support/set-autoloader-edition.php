<?php
/**
 * Gives a vendor folder the Jetpack Autoloader namespace of one edition.
 *
 * Free and Pro can be active together, and the Jetpack Autoloader then loads the file of
 * whichever plugin comes first. Two copies with one namespace end in "Cannot declare class".
 * The repository holds the Free name; pro/tools/build-release.sh runs this on the Pro tree.
 *
 * Usage: php tests/support/set-autoloader-edition.php <vendor folder> <free|pro>
 *
 * @package EMCP_Tools
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput

$names  = array(
	'free' => 'jpEmcpToolsFree',
	'pro'  => 'jpEmcpToolsPro',
);
$vendor = rtrim( (string) ( $argv[1] ?? '' ), '/\\' );
$name   = $names[ $argv[2] ?? '' ] ?? '';
$files  = glob( $vendor . '/jetpack-autoloader/*.php' );

if ( '' === $name || ! $files || ! is_file( $vendor . '/autoload_packages.php' ) ) {
	echo "ERROR: usage: set-autoloader-edition.php <vendor folder> <free|pro>\n";
	exit( 1 );
}

foreach ( array_merge( array( $vendor . '/autoload_packages.php' ), $files ) as $file ) {
	$code = preg_replace( '/(Automattic\\\\Jetpack\\\\Autoloader\\\\)jp\w+(?=\\\\al)/', '${1}' . $name, (string) file_get_contents( $file ), -1, $count );
	if ( ! $count || false === file_put_contents( $file, $code ) ) {
		echo "ERROR: no autoloader namespace changed in $file\n";
		exit( 1 );
	}
}
