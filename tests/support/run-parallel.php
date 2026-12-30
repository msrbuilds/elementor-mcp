<?php
/**
 * Runs a PHPUnit suite as several processes at once.
 *
 * Usage (from the plugin root):
 *   php tests/support/run-parallel.php                  Pro suite (phpunit.xml)
 *   php tests/support/run-parallel.php tests/phpunit.xml  public suite
 *   php tests/support/run-parallel.php all              both suites at once
 *
 * Options: --jobs=N (default: half the CPU cores, 2 to 12).
 * EMCP_PHPUNIT names the phpunit script when vendor/bin has none (git worktrees).
 *
 * A suite is cut into chunks of neighbouring files, in the suite's own order, so
 * a test meets the same neighbours on every run and on every machine. The run
 * fails unless the chunks executed exactly as many tests as `phpunit
 * --list-tests` names, so a process that dies early or a file that is not picked
 * up can never look like a pass.
 *
 * Exit code: 0 all passed, 1 failures or a count mismatch, 2 usage error.
 *
 * @package EMCP_Tools
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 2 );
}

$emcp_root    = dirname( __DIR__, 2 );
$emcp_phpunit = getenv( 'EMCP_PHPUNIT' ) ?: $emcp_root . '/vendor/bin/phpunit';
$emcp_configs = array();
$emcp_jobs    = 0;

foreach ( array_slice( $argv, 1 ) as $emcp_arg ) {
	if ( preg_match( '/^--jobs=([1-9]\d*)$/', $emcp_arg, $emcp_m ) ) {
		$emcp_jobs = (int) $emcp_m[1];
	} elseif ( 'all' === $emcp_arg ) {
		$emcp_configs = array( 'phpunit.xml', 'tests/phpunit.xml' );
	} elseif ( '-' !== $emcp_arg[0] ) {
		$emcp_configs[] = $emcp_arg;
	} else {
		fwrite( STDERR, "Unknown option: $emcp_arg\n" );
		exit( 2 );
	}
}
const EMCP_CHUNKS = 36; // Per suite, whatever the number of cores.

$emcp_configs = $emcp_configs ?: array( 'phpunit.xml' );
$emcp_jobs    = $emcp_jobs ?: max( 2, min( 12, intdiv( emcp_cores(), 2 ) ) );

if ( ! is_file( $emcp_phpunit ) ) {
	fwrite( STDERR, "PHPUnit not found at $emcp_phpunit. Run composer install or set EMCP_PHPUNIT.\n" );
	exit( 2 );
}

/** Number of CPU cores, or 4 when it cannot be read. */
function emcp_cores(): int {
	$n = (int) getenv( 'NUMBER_OF_PROCESSORS' );
	if ( $n < 1 && is_readable( '/proc/cpuinfo' ) ) {
		$n = substr_count( (string) file_get_contents( '/proc/cpuinfo' ), 'processor	:' );
	}
	return $n > 0 ? $n : 4;
}

/**
 * Test files of a config, in its own order.
 *
 * @return string[]
 */
function emcp_test_files( DOMDocument $xml, string $base ): array {
	$files = array();
	$xpath = new DOMXPath( $xml );
	foreach ( $xpath->query( '//testsuite/file | //testsuite/directory' ) as $node ) {
		$path = $base . '/' . trim( $node->textContent );
		if ( 'file' === $node->nodeName ) {
			$files[] = (string) realpath( $path );
			continue;
		}
		if ( ! is_dir( $path ) ) {
			continue;
		}
		$suffix = $node->getAttribute( 'suffix' ) ?: 'Test.php';
		$found  = array();
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			if ( str_ends_with( $file->getFilename(), $suffix ) ) {
				$found[] = (string) realpath( $file->getPathname() );
			}
		}
		sort( $found );
		$files = array_merge( $files, $found );
	}
	return array_values( array_unique( array_filter( $files ) ) );
}

/** Removes a directory this script created. */
function emcp_remove( string $dir ): void {
	if ( ! is_dir( $dir ) ) {
		return;
	}
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST ) as $item ) {
		$item->isDir() && ! $item->isLink() ? @rmdir( $item->getPathname() ) : @unlink( $item->getPathname() );
	}
	@rmdir( $dir );
}

/**
 * Starts one PHP process with its own temp folder and its output in a file.
 *
 * @param string[] $args Arguments after the PHP binary.
 * @return array{proc:resource,log:string,started:float}
 */
function emcp_start( array $args, string $dir, string $root ): array {
	mkdir( $dir . '/tmp', 0700, true );
	$log = $dir . '/output.txt';
	$env = array_merge( getenv(), array( 'TMP' => $dir . '/tmp', 'TEMP' => $dir . '/tmp', 'TMPDIR' => $dir . '/tmp' ) );
	unset( $env['EMCP_JUNIT_DIR'] ); // Nested runner fixtures must not write to the parent report directory.
	$io  = array( array( 'file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r' ), array( 'file', $log, 'w' ), array( 'file', $log, 'a' ) );
	$ini = array( '-d', 'memory_limit=' . ( ini_get( 'memory_limit' ) ?: '-1' ) );
	$p   = proc_open( array_merge( array( PHP_BINARY ), $ini, $args ), $io, $pipes, $root, $env );
	if ( ! is_resource( $p ) ) {
		fwrite( STDERR, "Could not start a PHP process.\n" );
		exit( 1 );
	}
	return array( 'proc' => $p, 'log' => $log, 'started' => microtime( true ) );
}

$emcp_work = sys_get_temp_dir() . '/emcp-parallel-' . getmypid() . '-' . bin2hex( random_bytes( 4 ) );
mkdir( $emcp_work, 0700 );
register_shutdown_function( 'emcp_remove', $emcp_work );

$emcp_begin  = microtime( true );
$emcp_queue  = array();
$emcp_suites = array();

foreach ( $emcp_configs as $emcp_i => $emcp_config ) {
	$emcp_path = realpath( $emcp_root . '/' . $emcp_config ) ?: realpath( $emcp_config );
	$emcp_xml  = new DOMDocument();
	if ( ! $emcp_path || ! $emcp_xml->load( $emcp_path ) ) {
		fwrite( STDERR, "Cannot read $emcp_config\n" );
		exit( 2 );
	}
	$emcp_base   = dirname( $emcp_path );
	$emcp_files  = emcp_test_files( $emcp_xml, $emcp_base );
	$emcp_chunks = array_chunk( $emcp_files, max( 1, (int) ceil( count( $emcp_files ) / EMCP_CHUNKS ) ) );

	$emcp_suites[ $emcp_i ] = array( 'name' => $emcp_config, 'listed' => null, 'tests' => 0, 'assertions' => 0, 'skipped' => 0, 'bad' => 0 );
	$emcp_queue[]           = array( 'suite' => $emcp_i, 'list' => true, 'dir' => "$emcp_work/$emcp_i-list", 'args' => array( $emcp_phpunit, '-c', $emcp_path, '--list-tests' ) );

	foreach ( $emcp_chunks as $emcp_n => $emcp_chunk ) {
		// The suite's own config with this chunk's files, so every other setting stays.
		$emcp_copy = clone $emcp_xml;
		$emcp_top  = $emcp_copy->documentElement;
		if ( $emcp_top->hasAttribute( 'bootstrap' ) ) {
			$emcp_top->setAttribute( 'bootstrap', str_replace( '\\', '/', (string) realpath( $emcp_base . '/' . $emcp_top->getAttribute( 'bootstrap' ) ) ) );
		}
		$emcp_top->removeAttribute( 'cacheDirectory' );
		$emcp_old = $emcp_copy->getElementsByTagName( 'testsuites' )->item( 0 );
		$emcp_new = $emcp_copy->createElement( 'testsuites' );
		$emcp_ts  = $emcp_new->appendChild( $emcp_copy->createElement( 'testsuite' ) );
		$emcp_ts->setAttribute( 'name', 'chunk' );
		foreach ( $emcp_chunk as $emcp_file ) {
			$emcp_ts->appendChild( $emcp_copy->createElement( 'file' ) )->appendChild( $emcp_copy->createTextNode( $emcp_file ) );
		}
		$emcp_old->parentNode->replaceChild( $emcp_new, $emcp_old );
		$emcp_dir = "$emcp_work/$emcp_i-$emcp_n";
		mkdir( $emcp_dir );
		$emcp_copy->save( $emcp_dir . '/phpunit.xml' );
		$emcp_queue[] = array( 'suite' => $emcp_i, 'list' => false, 'dir' => $emcp_dir, 'args' => array( $emcp_phpunit, '-c', $emcp_dir . '/phpunit.xml', '--do-not-cache-result', '--colors=never', '--fail-on-deprecation', '--display-deprecations', '--log-junit', $emcp_dir . '/junit.xml' ) );
	}
}

$emcp_running = array();
while ( $emcp_queue || $emcp_running ) {
	while ( $emcp_queue && count( $emcp_running ) < $emcp_jobs ) {
		$emcp_job       = array_shift( $emcp_queue );
		$emcp_running[] = $emcp_job + emcp_start( $emcp_job['args'], $emcp_job['dir'], $emcp_root );
	}
	usleep( 20000 );
	foreach ( $emcp_running as $emcp_k => $emcp_job ) {
		$emcp_state = proc_get_status( $emcp_job['proc'] );
		if ( $emcp_state['running'] ) {
			continue;
		}
		proc_close( $emcp_job['proc'] );
		unset( $emcp_running[ $emcp_k ] );
		$emcp_out = (string) file_get_contents( $emcp_job['log'] );
		$emcp_s   = &$emcp_suites[ $emcp_job['suite'] ];
		if ( $emcp_job['list'] ) {
			$emcp_s['listed'] = 0 === $emcp_state['exitcode'] ? preg_match_all( '/^ - /m', $emcp_out ) : -1;
			unset( $emcp_s );
			continue;
		}
		$emcp_junit = new DOMDocument();
		if ( is_file( $emcp_job['dir'] . '/junit.xml' ) && @$emcp_junit->load( $emcp_job['dir'] . '/junit.xml' ) ) {
			// Optional reports for test-by-test comparisons. Normal fast runs keep no logs.
			$report_dir = getenv( 'EMCP_JUNIT_DIR' );
			if ( $report_dir ) {
				$report = $report_dir . '/' . basename( $emcp_job['dir'] ) . '.xml';
				if ( file_exists( $report ) || ! copy( $emcp_job['dir'] . '/junit.xml', $report ) ) {
					throw new RuntimeException( 'Cannot save unique JUnit report.' );
				}
			}
			foreach ( $emcp_junit->getElementsByTagName( 'testcase' ) as $emcp_case ) {
				++$emcp_s['tests'];
				$emcp_s['assertions'] += (int) $emcp_case->getAttribute( 'assertions' );
				$emcp_s['skipped']    += $emcp_case->getElementsByTagName( 'skipped' )->length ? 1 : 0;
			}
		}
		if ( 0 !== $emcp_state['exitcode'] ) {
			++$emcp_s['bad'];
			echo "\n--- {$emcp_s['name']}, a chunk failed (exit {$emcp_state['exitcode']}) ---\n", $emcp_out, "\n";
		}
		unset( $emcp_s );
	}
}

$emcp_failed = false;
foreach ( $emcp_suites as $emcp_s ) {
	$emcp_same = $emcp_s['listed'] === $emcp_s['tests'] && $emcp_s['tests'] > 0;
	$emcp_ok   = $emcp_same && 0 === $emcp_s['bad'];
	if ( ! $emcp_same ) {
		echo "{$emcp_s['name']}: PHPUnit lists {$emcp_s['listed']} tests but the chunks ran {$emcp_s['tests']}.\n";
	}
	$emcp_failed = $emcp_failed || ! $emcp_ok;
	printf( "%s %s: Tests: %d, Assertions: %d, Skipped: %d.\n", $emcp_ok ? 'OK' : 'FAILED', $emcp_s['name'], $emcp_s['tests'], $emcp_s['assertions'], $emcp_s['skipped'] );
}
printf( "Time: %.1f s with %d processes at once.\n", microtime( true ) - $emcp_begin, $emcp_jobs );
exit( $emcp_failed ? 1 : 0 );
