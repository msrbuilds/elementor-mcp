<?php
/**
 * Keeps EMCP's own settings, licence data and WordPress's stored salts out of the
 * read-only `query` tool, as get-option does (3.24.1).
 *
 * Looking at the WHERE clause or at the result cannot do that: HEX(), an alias or a
 * subquery gets past both. So every reference to an options table is replaced with a
 * subquery that does not contain those rows, and a reference that cannot be placed is
 * refused. A misread alias ends in a syntax error of the server, never in a leak.
 *
 * @package EMCP_Tools
 * @since   3.24.1
 */

defined( 'ABSPATH' ) || exit;

final class EMCP_Tools_Own_Options_Filter {

	/** Words that can follow a table name and are not its alias. */
	private const AFTER_TABLE = array( 'where', 'join', 'inner', 'left', 'right', 'cross', 'natural', 'straight_join', 'on', 'using', 'group', 'order', 'having', 'limit', 'union', 'except', 'intersect', 'minus', 'for', 'lock', 'window', 'use', 'force', 'ignore', 'partition', 'procedure', 'into', 'offset', 'fetch', 'full', 'outer' );

	/** Statements that show a table's structure and none of its rows. */
	private const STRUCTURE = array( 'show', 'describe', 'desc', 'explain' );

	/** Told to the agent with every result of a filtered query. */
	public static function note(): string {
		return __( 'The settings of EMCP Tools, licence data (fs_*) and stored security keys are left out of the options table, also in counts and sums.', 'emcp-tools' );
	}

	/**
	 * Pure: the statement with every options table filtered. Unchanged when it reads none.
	 *
	 * @param string $sql    A statement the read-only policy accepted.
	 * @param string $prefix Base table prefix of the site or network.
	 * @return string|WP_Error
	 */
	public static function apply( string $sql, string $prefix ) {
		$readings = array();
		foreach ( EMCP_Tools_SQL_Policy::MODE_FLAGS as $flags ) {
			$tokens = EMCP_Tools_SQL_Lexer::tokenize( $sql, $flags[0], $flags[1] );
			if ( is_wp_error( $tokens ) ) {
				if ( in_array( $tokens->get_error_code(), EMCP_Tools_SQL_Policy::MODE_DEPENDENT_ERRORS, true ) ) {
					continue; // A syntax error in this mode, so not what the server runs.
				}
				return $tokens;
			}
			$one = self::rewrite( $tokens, $prefix );
			if ( is_wp_error( $one ) ) {
				return $one;
			}
			$readings[ $one ] = true;
		}
		return 1 === count( $readings ) ? (string) array_key_first( $readings ) : self::refuse();
	}

	/** @return string|WP_Error */
	private static function rewrite( array $tokens, string $prefix ) {
		$code = array_values( array_filter( array_keys( $tokens ), static fn( $i ) => ! in_array( $tokens[ $i ]['t'], array( EMCP_Tools_SQL_Lexer::T_WHITESPACE, EMCP_Tools_SQL_Lexer::T_COMMENT ), true ) ) );
		if ( ! $code ) {
			return implode( '', array_column( $tokens, 'v' ) );
		}
		$words = array_map( static fn( $i ) => EMCP_Tools_SQL_Lexer::T_IDENT === $tokens[ $i ]['t'] && ! $tokens[ $i ]['quoted'] ? strtolower( $tokens[ $i ]['v'] ) : $tokens[ $i ]['v'], $code );
		if ( in_array( $words[0], self::STRUCTURE, true ) && ! in_array( '(', $words, true ) && ! in_array( 'select', $words, true ) ) {
			return implode( '', array_column( $tokens, 'v' ) );
		}
		foreach ( $code as $n => $i ) {
			$table = EMCP_Tools_SQL_Lexer::T_IDENT === $tokens[ $i ]['t'] ? self::table( $tokens[ $i ]['name'], $prefix ) : '';
			if ( '' === $table ) {
				continue;
			}
			if ( $n > 0 && '.' === $words[ $n - 1 ] ) {
				return self::refuse(); // database.table: the subquery would need the same database.
			}
			$next = $code[ $n + 1 ] ?? null;
			if ( null !== $next && '.' === $words[ $n + 1 ] ) {
				continue; // table.column: names the subquery.
			}
			$aliased = null !== $next && EMCP_Tools_SQL_Lexer::T_IDENT === $tokens[ $next ]['t'] && ( $tokens[ $next ]['quoted'] || ! in_array( $words[ $n + 1 ], self::AFTER_TABLE, true ) );
			$tokens[ $i ]['v'] = '(SELECT * FROM `' . $table . '` WHERE ' . self::condition( str_ends_with( $table, 'sitemeta' ) ? 'meta_key' : 'option_name' ) . "\n)" . ( $aliased ? '' : ' AS `' . $table . '`' );
		}
		return implode( '', array_column( $tokens, 'v' ) );
	}

	/** The options table a name means, '' for any other. */
	private static function table( string $name, string $prefix ): string {
		// Servers that ignore the case of table names also fold these two letters.
		$name = strtolower( str_replace( array( "\u{0130}", "\u{212A}" ), array( 'i', 'k' ), $name ) );
		if ( 1 !== preg_match( '/^' . preg_quote( strtolower( $prefix ), '/' ) . '((?:\d+_)?options|sitemeta)$/D', $name, $m ) ) {
			return '';
		}
		return $prefix . $m[1];
	}

	/** True for the rows an agent may read. */
	private static function condition( string $column ): string {
		$out = array();
		foreach ( EMCP_Tools_Option_Value::READ_DENY_PREFIXES as $own ) {
			foreach ( array( '', '_transient_', '_transient_timeout_', '_site_transient_', '_site_transient_timeout_' ) as $kind ) {
				$out[] = sprintf( "LEFT(%s,%d) <> '%s'", $column, strlen( $kind . $own ), $kind . $own );
			}
		}
		$out[] = $column . " NOT IN ('" . implode( "','", EMCP_Tools_Option_Value::SECRETS ) . "')";
		return implode( ' AND ', $out );
	}

	private static function refuse(): WP_Error {
		return new WP_Error( 'protected_read', __( 'This query names an options table in a way that cannot be checked. Use the plain table name without a database name, and single quotes for text.', 'emcp-tools' ) );
	}
}
