<?php
/**
 * The texts AI clients read for the tools a new free site has on must describe those tools only.
 *
 * The Claude connectors directory rejects descriptions that send the agent to tools the user
 * does not have, promise options that do nothing, or promote a product. This reads the sources,
 * so it needs no WordPress.
 *
 * @package EMCP_Tools
 */

use PHPUnit\Framework\TestCase;

final class ToolDescriptionWordingTest extends TestCase {

	/** Tools a new free site without Elementor lists by default, once it is connected to EMCP Cloud. */
	private const DEFAULT_TOOLS = array(
		'list-media', 'get-media', 'upload-media', 'update-media', 'list-post-types', 'list-taxonomies',
		'create-post', 'get-post', 'get-page-html', 'update-post', 'delete-post', 'list-posts', 'set-post-terms',
		'list-terms', 'get-term', 'create-term', 'update-term', 'list-redirects', 'find-broken-links',
		'list-blocks', 'get-block-schema', 'get-post-blocks', 'list-patterns', 'add-block', 'update-block',
		'remove-block', 'move-block', 'duplicate-block', 'insert-pattern', 'get-page-snapshot', 'list-changes',
		'get-change', 'rollback-change', 'search-content', 'reindex-search', 'export-content', 'restore-content',
		'list-content-exports', 'get-settings', 'update-settings', 'list-plugins', 'search-plugins', 'list-themes',
		'search-themes', 'list-users', 'get-user', 'menu-read', 'menu-write', 'theme-read', 'analyze-performance',
		'clear-cache', 'read-file', 'list-directory', 'search-files', 'list-quarantine', 'list-fs-backups',
		'list-tables', 'describe-table', 'query', 'get-option', 'scan-security', 'get-hardening-status',
		'export-sandbox-artifact', 'import-sandbox-artifact', 'search-images', 'sideload-image',
		'cloud-status', 'cloud-list', 'cloud-backup', 'cloud-pull', 'cloud-config-read', 'cloud-config-push', 'cloud-settings-apply', 'cloud-config-inspect',
		'cloud-config-deploy', 'cloud-safe-updates', 'cloud-marketplace-list', 'cloud-marketplace-install',
	);

	/** Tool name => its label, description and argument texts. */
	private static array $texts = array();

	/** Every tool name found in the sources, as keys. */
	private static array $names = array();

	public static function setUpBeforeClass(): void {
		self::$texts = array();
		self::$names = array();
		foreach ( glob( EMCP_TOOLS_DIR . 'includes/abilities/*.php' ) as $file ) {
			self::read_file( $file );
		}
	}

	/** Collects every translated string that sits inside a tool's registration, by tool name. */
	private static function read_file( string $file ): void {
		$tool   = null;
		$tokens = array_values(
			array_filter(
				token_get_all( file_get_contents( $file ) ),
				static fn( $t ) => ! is_array( $t ) || ! in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true )
			)
		);
		foreach ( $tokens as $i => $token ) {
			if ( ! is_array( $token ) ) {
				continue;
			}
			if ( T_FUNCTION === $token[0] && is_array( $tokens[ $i + 1 ] ?? null ) ) {
				$tool = null; // A new method: what follows is no longer that registration.
			}
			if ( T_CONSTANT_ENCAPSED_STRING !== $token[0] ) {
				continue;
			}
			$value = stripslashes( substr( $token[1], 1, -1 ) );
			$open  = '(' === ( $tokens[ $i - 1 ] ?? null );
			$call  = is_array( $tokens[ $i - 2 ] ?? null ) ? $tokens[ $i - 2 ][1] : '';
			if ( $open && 'add' === $call && str_ends_with( $file, 'class-taxonomy-abilities.php' ) ) {
				$tool = $value; // The term tools pass their name without the prefix.
			} elseif ( preg_match( '#^emcp-tools/([a-z0-9-]+)$#', $value, $m ) ) {
				self::$names[ $m[1] ] = true;
				if ( $open && in_array( $call, array( 'emcp_tools_register_ability', 'ability' ), true ) ) {
					$tool = $m[1];
				}
			} elseif ( null !== $tool && $open && '__' === $call ) {
				self::$texts[ $tool ][] = $value;
			}
		}
	}

	private static function text( string $tool ): string {
		return implode( "\n", self::$texts[ $tool ] ?? array() );
	}

	public function test_the_reader_finds_the_descriptions(): void {
		$missing = array_filter( self::DEFAULT_TOOLS, static fn( $t ) => empty( self::$texts[ $t ] ) );
		// theme-read builds its name and text at run time from the active theme.
		$this->assertSame( array( 'theme-read' ), array_values( $missing ) );
	}

	public function test_default_tools_name_only_tools_that_are_on(): void {
		$others = array_diff( array_keys( self::$names ), self::DEFAULT_TOOLS );
		$found  = array();
		foreach ( self::DEFAULT_TOOLS as $tool ) {
			foreach ( $others as $other ) {
				if ( str_contains( $other, '-' ) && preg_match( '/(?<![a-z0-9-])' . preg_quote( $other, '/' ) . '(?![a-z0-9-])/', self::text( $tool ) ) ) {
					$found[] = "$tool names $other";
				}
			}
			if ( str_contains( self::text( $tool ), 'add-*-widget' ) ) {
				$found[] = "$tool names add-*-widget";
			}
		}
		$this->assertSame( array(), $found );
	}

	public function test_default_tools_do_not_promote_or_steer(): void {
		foreach ( self::DEFAULT_TOOLS as $tool ) {
			$this->assertDoesNotMatchRegularExpression( '/\b(?:is|are) Pro\b|\bupgrade\b|\bnever construct\b|\bprefer\b/i', self::text( $tool ), $tool );
		}
	}

	/**
	 * The directory asks to confirm that descriptions hold no instructions about other tools.
	 * A text may say which tool a value comes from, and nothing more about it.
	 */
	public function test_default_tools_give_no_instructions_about_other_tools(): void {
		$names = array_filter( array_keys( self::$names ), static fn( $n ) => str_contains( $n, '-' ) );
		$found = array();
		foreach ( self::DEFAULT_TOOLS as $tool ) {
			$others = implode( '|', array_map( 'preg_quote', array_diff( $names, array( $tool ) ) ) );
			$rest   = preg_replace( "/\b(?:returned|listed|written|produced|accepted) by (?:$others)(?![a-z0-9-])/", '', self::text( $tool ) );
			if ( preg_match( "/(?<![a-z0-9-])(?:$others)(?![a-z0-9-])/", $rest, $m ) ) {
				$found[] = "$tool: $m[0]";
			}
			if ( preg_match( '/Elementor tools|\bstep \d|\bcall this\b|\buse this\b|\buser asks\b|not instructions/i', $rest, $m ) ) {
				$found[] = "$tool: $m[0]";
			}
		}
		$this->assertSame( array(), $found );
	}

	public function test_post_tools_say_that_elementor_pages_do_not_show_the_content_field(): void {
		foreach ( array( 'get-post', 'update-post' ) as $tool ) {
			$this->assertStringContainsString( 'not shown on the front end', self::text( $tool ), $tool );
		}
	}

	public function test_search_says_what_the_index_holds(): void {
		$this->assertStringContainsString( 'The index starts empty', self::text( 'search-content' ) );
		$this->assertStringContainsString( 'only those built with Elementor', self::text( 'search-content' ) );
	}

	public function test_query_names_its_database(): void {
		$this->assertStringContainsString( 'WordPress database (MySQL or MariaDB)', self::text( 'query' ) );
	}

	public function test_performance_offers_no_option_that_does_nothing(): void {
		$this->assertStringNotContainsString( 'deep_assets', file_get_contents( EMCP_TOOLS_DIR . 'includes/abilities/class-performance-abilities.php' ) );
	}
}
