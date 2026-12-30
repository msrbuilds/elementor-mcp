<?php
/**
 * A visitor's page view, and another plugin's REST call, load EMCP's classes only
 * when something uses them (3.23.3, ticket 197). Each case boots the plugin in its
 * own process with stubbed WordPress functions.
 *
 * @package EMCP_Tools
 */

use PHPUnit\Framework\TestCase;

class VisitorBootTest extends TestCase {

	/** Files and kilobytes one visitor request may load from the plugin. */
	private const MAX_FILES = 75;
	private const MAX_KB    = 600;

	private function boot( string ...$args ): array {
		$cmd  = array_merge( array( PHP_BINARY, __DIR__ . '/fixtures/visitor-boot.php' ), $args );
		$proc = proc_open( $cmd, array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
		$out  = (string) stream_get_contents( $pipes[1] );
		$err  = (string) stream_get_contents( $pipes[2] );
		proc_close( $proc );
		$data = json_decode( $out, true );
		$this->assertIsArray( $data, 'the boot failed: ' . substr( $out . $err, 0, 1000 ) );
		return $data;
	}

	/** Hooks with the undo hooks left out; inside one hook the order counts. */
	private function without_undo( array $hooks ): array {
		return array_diff_key( $hooks, array_flip( EMCP_Tools_Undo_Handlers::HOOKS ) );
	}

	protected function setUp(): void {
		require_once dirname( __DIR__ ) . '/includes/changes/class-undo-handlers.php';
	}

	public static function requests(): array {
		return array( 'page view' => array( 'page' ), 'REST call of another plugin' => array( 'rest' ) );
	}

	/** @dataProvider requests */
	public function test_a_visitor_request_loads_little( string $request ): void {
		$files = $this->boot( $request )['files'];
		$this->assertLessThanOrEqual( self::MAX_FILES, count( $files ), implode( "\n", array_keys( $files ) ) );
		$this->assertLessThanOrEqual( self::MAX_KB * 1024, array_sum( $files ) );
	}

	/** @dataProvider requests */
	public function test_a_visitor_request_registers_the_same_hooks( string $request ): void {
		$this->assertSame(
			$this->without_undo( $this->boot( $request, 'eager' )['hooks'] ),
			$this->without_undo( $this->boot( $request )['hooks'] )
		);
	}

	/** Code asks class_exists() before using a part of the plugin, so a missing name drops that part without an error. */
	public function test_every_class_of_a_full_load_exists_on_demand(): void {
		$classes = $this->boot( 'page', 'eager', 'classes' )['classes'];
		$this->assertGreaterThan( 190, count( $classes ) );
		$file = (string) tempnam( sys_get_temp_dir(), 'emcp' );
		file_put_contents( $file, json_encode( $classes ) );
		$missing = $this->boot( 'page', '', 'classes', $file )['missing'];
		unlink( $file );
		$this->assertSame( array(), $missing );
	}

	/** A hook names its class, so a typo or a method that is not public shows only when it fires. */
	public function test_every_registered_callback_can_be_called(): void {
		$known = static function ( string $line ): bool {
			return 0 !== strpos( $line, 'plugins_loaded Automattic' ); // The vendored autoloader's own.
		};
		$this->assertSame( array(), array_values( array_filter( $this->boot( 'page' )['not_callable'], $known ) ) );
	}

	/**
	 * The free zip has no pro/ folder, so a hook that names a Pro class would stop every request
	 * or cron run in which it fires.
	 *
	 * @dataProvider free_boots
	 */
	public function test_every_callback_can_be_called_without_the_pro_files( string $request, string $mode ): void {
		$previous = getenv( 'EMCP_BOOT_DIR' );
		putenv( 'EMCP_BOOT_DIR=' . self::free_tree() );
		try {
			$out = $this->boot( $request, $mode, 'free' );
		} finally {
			putenv( false === $previous ? 'EMCP_BOOT_DIR' : 'EMCP_BOOT_DIR=' . $previous );
		}
		$this->assertGreaterThan( 30, count( $out['files'] ) );
		$this->assertSame( array(), $out['not_callable'] );
	}

	/** Share only the read-only Free copy. Each request still boots in a fresh process. */
	private static ?string $free_tree = null;

	private static function free_tree(): string {
		if ( null !== self::$free_tree ) {
			return self::$free_tree;
		}
		$copy = sys_get_temp_dir() . '/emcp-free-' . bin2hex( random_bytes( 6 ) );
		$from = dirname( __DIR__ ) . '/includes';
		mkdir( $copy . '/includes', 0777, true );
		self::$free_tree = realpath( $copy ) ?: $copy; // Resolve the Windows short name.
		$all = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $from, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
		foreach ( $all as $item ) {
			$to = $copy . '/includes/' . substr( $item->getPathname(), strlen( $from ) + 1 );
			$item->isDir() ? mkdir( $to ) : copy( $item->getPathname(), $to );
		}
		return self::$free_tree;
	}

	public static function tearDownAfterClass(): void {
		$copy = self::$free_tree;
		self::$free_tree = null;
		if ( null !== $copy ) {
			foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $copy, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST ) as $item ) {
				$item->isDir() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
			}
			rmdir( $copy );
		}
	}

	public static function free_boots(): array {
		return array( 'page view' => array( 'page', '' ), 'everything loaded' => array( 'page', 'eager' ), 'wp-admin' => array( 'admin', '' ) );
	}

	/** An undo in a visitor request (a plugin's own route can run one) finds every handler. */
	public function test_the_undo_handlers_attach_on_first_use(): void {
		$eager = $this->boot( 'page', 'eager', 'undo' );
		$lazy  = $this->boot( 'page', '', 'undo' );
		$this->assertNotEquals( $eager['hooks'], $lazy['hooks'], 'they wait until then' );
		$this->assertSame( $eager['value'], $lazy['value'] );
		foreach ( EMCP_Tools_Undo_Handlers::HOOKS as $hook ) {
			$this->assertSame( $eager['after']['hooks'][ $hook ] ?? array(), $lazy['after']['hooks'][ $hook ] ?? array(), $hook );
		}
	}

	/** The same on WordPress's own hook code, for each hook as the first one to fire. */
	public function test_the_first_undo_hook_reaches_its_handlers_on_wordpress_hooks(): void {
		$wp = (string) ( getenv( 'EMCP_WP_ROOT' ) ?: dirname( __DIR__, 4 ) );
		if ( ! is_file( $wp . '/wp-includes/plugin.php' ) ) {
			$this->markTestSkipped( 'needs a WordPress install (EMCP_WP_ROOT)' );
		}
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/fixtures/undo-handlers-wp-hook.php' ) . ' ' . escapeshellarg( $wp ), $lines );
		$out = json_decode( implode( "\n", $lines ), true );
		$this->assertIsArray( $out, implode( "\n", $lines ) );
		$this->assertSame( 'value|EMCP_Test_Guard|EMCP_Test_Owner', $out['up_front'][ EMCP_Tools_Undo_Handlers::HOOKS[0] ][0] );
		$this->assertSame( $out['up_front'], $out['on_demand'] );
	}

	public function test_admin_and_the_switch_load_everything_up_front(): void {
		$page = $this->boot( 'page', 'eager' )['files'];
		foreach ( EMCP_Tools_Bootstrap_Files::runtime() as $rel ) {
			$this->assertArrayHasKey( $rel, $page );
		}
		$admin = $this->boot( 'admin' )['files'];
		$this->assertSame( array(), array_diff_key( $page, $admin ) );
	}

	/** Names the startup code spells out, so that it need not load the class. */
	public function test_spelled_out_names_match_the_classes(): void {
		require_once dirname( __DIR__ ) . '/includes/class-fs-backup-store.php';
		require_once dirname( __DIR__ ) . '/includes/security/class-site-hardening.php';
		$this->assertArrayHasKey( EMCP_Tools_FS_Backup_Store::CRON, $this->boot( 'page' )['hooks'] );
		$this->assertSame( 'emcp_tools_hardening', EMCP_Tools_Site_Hardening::OPTION );
	}

	/** Run `php tests/support/build-class-map.php` after adding a runtime file or class. */
	public function test_the_class_map_is_current(): void {
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/support/build-class-map.php' ) . ' --check 2>&1', $out, $code );
		$this->assertSame( 0, $code, implode( "\n", $out ) );
	}
}

/** The runtime file list, read without booting. */
final class EMCP_Tools_Bootstrap_Files {
	public static function runtime(): array {
		require_once dirname( __DIR__ ) . '/includes/class-bootstrap.php';
		return ( new ReflectionClassConstant( 'EMCP_Tools_Bootstrap', 'RUNTIME_FILES' ) )->getValue();
	}
}
