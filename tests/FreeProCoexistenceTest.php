<?php
/**
 * Free and Pro active together. WordPress loads both folders and the Jetpack Autoloader loads
 * the file of whichever active plugin comes first, so two copies that share its namespace end
 * in "Cannot declare class ... Autoloader" on every request.
 *
 * @package EMCP_Tools\Tests
 */

use PHPUnit\Framework\TestCase;

final class FreeProCoexistenceTest extends TestCase {

	private const OLD = 'jp2d554f6e20021cda7c1119f725a7c502'; // Free and Pro up to 3.23.3.

	/** @var string */
	private $root;

	protected function setUp(): void {
		$this->root = sys_get_temp_dir() . '/emcp-editions-' . bin2hex( random_bytes( 4 ) );
		mkdir( $this->root . '/plugins', 0777, true );
		$this->root = str_replace( '\\', '/', (string) realpath( $this->root ) );
	}

	protected function tearDown(): void {
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $this->root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST ) as $f ) {
			$f->isDir() ? rmdir( $f->getPathname() ) : unlink( $f->getPathname() );
		}
		rmdir( $this->root );
	}

	private function install( string $folder ): string {
		$from = EMCP_TOOLS_DIR . 'vendor';
		$to   = $this->root . '/plugins/' . $folder . '/vendor';
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $from . '/jetpack-autoloader', FilesystemIterator::SKIP_DOTS ) ) as $f ) {
			$this->copy( $f->getPathname(), $to . '/jetpack-autoloader/' . $f->getFilename() );
		}
		foreach ( array( 'autoload_packages.php', 'composer/jetpack_autoload_classmap.php', 'composer/jetpack_autoload_psr4.php' ) as $file ) {
			$this->copy( $from . '/' . $file, $to . '/' . $file );
		}
		$this->copy( $from . '/wordpress/mcp-adapter/includes/Core/McpAdapter.php', $to . '/wordpress/mcp-adapter/includes/Core/McpAdapter.php' );
		// The autoloader finds an active plugin by its main file.
		file_put_contents( dirname( $to ) . '/emcp-tools.php', "<?php\n" );
		return $to;
	}

	private function copy( string $from, string $to ): void {
		if ( ! is_dir( dirname( $to ) ) ) {
			mkdir( dirname( $to ), 0777, true );
		}
		copy( $from, $to );
	}

	private function php( string ...$args ): string {
		exec( implode( ' ', array_map( 'escapeshellarg', array_merge( array( PHP_BINARY, '-d', 'display_errors=1' ), $args ) ) ) . ' 2>&1', $out );
		return implode( "\n", $out );
	}

	private function edition( string $vendor, string $edition ): string {
		return $this->php( EMCP_TOOLS_DIR . 'tests/support/set-autoloader-edition.php', $vendor, $edition );
	}

	private function namespaces( string $vendor ): array {
		$found = array();
		foreach ( array_merge( array( $vendor . '/autoload_packages.php' ), glob( $vendor . '/jetpack-autoloader/*.php' ) ) as $file ) {
			preg_match_all( '/Autoloader\\\\(jp\w+)/', (string) file_get_contents( $file ), $m );
			$found = array_merge( $found, $m[1] );
		}
		return array_values( array_unique( $found ) );
	}

	/** @dataProvider orders */
	public function test_pro_boots_beside_an_active_free_copy( array $active, string $free ): void {
		$free_vendor = $this->install( 'emcp-tools' );
		if ( '' !== $free ) {
			foreach ( array_merge( array( $free_vendor . '/autoload_packages.php' ), glob( $free_vendor . '/jetpack-autoloader/*.php' ) ) as $file ) {
				file_put_contents( $file, preg_replace( '/\bjp\w+(?=\\\\al)/', $free, (string) file_get_contents( $file ) ) );
			}
		}
		$this->edition( $this->install( 'emcp-pro' ), 'pro' );

		$this->assertSame( 'booted', $this->php( EMCP_TOOLS_DIR . 'tests/fixtures/two-editions-autoloader.php', $this->root . '/plugins', ...$active ) );
	}

	public static function orders(): array {
		$free = 'emcp-tools/emcp-tools.php';
		$pro  = 'emcp-pro/emcp-tools.php';
		return array(
			'Free first'           => array( array( $free, $pro ), '' ),
			'Pro first'            => array( array( $pro, $free ), '' ),
			'an older Free, first' => array( array( $free, $pro ), self::OLD ),
			'Pro alone'            => array( array( $pro ), '' ),
		);
	}

	public function test_the_committed_vendor_folder_is_the_free_edition(): void {
		$this->assertSame( array( 'jpEmcpToolsFree' ), $this->namespaces( EMCP_TOOLS_DIR . 'vendor' ) );
	}

	public function test_the_edition_script_renames_every_file_and_refuses_anything_else(): void {
		$vendor = $this->install( 'emcp-pro' );
		$this->assertSame( '', $this->edition( $vendor, 'pro' ) );
		$this->assertSame( array( 'jpEmcpToolsPro' ), $this->namespaces( $vendor ) );
		$this->assertStringContainsString( 'ERROR', $this->edition( $vendor, 'lite' ) );
		$this->assertStringContainsString( 'ERROR', $this->edition( $this->root . '/nowhere', 'pro' ) );
	}

	private const FREE = 'emcp-tools/emcp-tools.php';
	private const PRO  = 'emcp-pro/emcp-tools.php';

	/** Loads the real plugin file as the given edition and returns what its guard did. */
	private function guard( string $folder, array $state ): array {
		$dir = $this->root . '/plugins/' . $folder;
		$this->copy( EMCP_TOOLS_DIR . 'emcp-tools.php', $dir . '/emcp-tools.php' );
		if ( 'emcp-pro' === $folder ) {
			touch( $dir . '/.emcp-pro' );
		}
		file_put_contents( $this->root . '/state.json', json_encode( $state + array( 'site' => array(), 'network' => array(), 'multisite' => true, 'old' => false ) ) );
		$out = $this->php( EMCP_TOOLS_DIR . 'tests/fixtures/retire-free.php', $dir . '/emcp-tools.php', $this->root . '/state.json' );
		$this->assertJson( $out );
		return json_decode( $out, true );
	}

	public function test_pro_switches_the_free_copy_off(): void {
		$this->assertSame( array( self::FREE ), $this->guard( 'emcp-pro', array( 'site' => array( self::FREE, self::PRO ), 'multisite' => false ) )['deactivated'] );
		$this->assertSame( array( self::FREE ), $this->guard( 'emcp-pro', array( 'site' => array( self::FREE, self::PRO ) ) )['deactivated'] );
		$this->assertSame( array( self::FREE ), $this->guard( 'emcp-pro', array( 'network' => array( self::FREE, self::PRO ) ) )['deactivated'] );
	}

	public function test_pro_on_one_site_leaves_a_network_wide_free_copy_on(): void {
		foreach ( array( false, true ) as $old ) {
			$state = array( 'site' => array( self::PRO ), 'network' => array( self::FREE ), 'old' => $old );
			$this->assertSame( array(), $this->guard( 'emcp-pro', $state )['deactivated'] );
		}
	}

	public function test_the_free_copy_asks_to_be_deleted_only_where_that_is_safe(): void {
		$one_site = $this->guard( 'emcp-tools', array( 'site' => array( self::FREE, self::PRO ) ) );
		$this->assertStringContainsString( 'deactivate and delete', $one_site['notices'] );
		$network = $this->guard( 'emcp-tools', array( 'site' => array( self::PRO ), 'network' => array( self::FREE ) ) );
		$this->assertSame( '', $network['notices'] );
	}
}
