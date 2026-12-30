/**
 * Local verification only. Normally keep each PHPUnit suite in one process so
 * order-dependent regressions remain visible. No site or release actions.
 */
import { spawn } from 'node:child_process';
import { createHash } from 'node:crypto';
import {
	existsSync,
	mkdtempSync,
	readdirSync,
	readFileSync,
	rmSync,
} from 'node:fs';
import { availableParallelism, freemem, tmpdir } from 'node:os';
import path from 'node:path';

const pro = existsSync( 'pro' ) && readdirSync( 'pro' ).length > 0;
const configs = [
	'package-lock.json',
	'package.json',
	'webpack.config.js',
	'admin-build/externals.js',
	'jest.config.js',
];
if ( pro ) {
	for ( const file of [
		'pro/webpack.config.js',
		'pro/admin-src/screens',
		'pro/includes/class-map-pro.php',
		'pro/tests/bootstrap.php',
	] ) {
		if ( ! existsSync( file ) ) {
			throw new Error( `Incomplete Pro checkout. Missing ${ file }` );
		}
	}
	configs.push( 'pro/webpack.config.js', 'admin-build/pro-entries.js' );
}

// Only cache transforms. Every invocation rebuilds, lints and runs all tests.
const key = createHash( 'sha256' ).update(
	[ process.platform, process.arch, process.version ].join( '-' )
);
for ( const file of configs ) {
	key.update( file ).update( readFileSync( file ) );
}
const cache = path.resolve(
	'node_modules/.cache/emcp-verify',
	pro ? 'pro' : 'free',
	key.digest( 'hex' ).slice( 0, 16 )
);
const cores = availableParallelism();
const freeGiB = freemem() / 1024 ** 3;
const parallel = cores >= 8 && freeGiB >= 4;
const sharedFixture =
	process.env.EMCP_SAFE_UPDATE_TEST_DB ||
	process.env.EMCP_SAFE_UPDATE_TEST_APACHE;
const quick =
	process.argv.includes( '--quick' ) &&
	! sharedFixture &&
	cores >= 16 &&
	freeGiB >= 4.5;
const start = Date.now();
const seconds = ( since ) => ( ( Date.now() - since ) / 1000 ).toFixed( 1 );

function run( label, command, args, env = {} ) {
	const since = Date.now();
	console.log( `[verify] Starting ${ label }` );
	return new Promise( ( resolve ) => {
		const child = spawn( command, args, {
			stdio: 'inherit',
			env: { ...process.env, ...env },
		} );
		child.on( 'error', ( error ) => console.error( error.message ) );
		child.on( 'close', ( code ) => {
			if ( code !== 0 ) {
				process.exitCode = 1;
			}
			console.log(
				`[verify] ${ label } ${ code === 0 ? 'passed' : 'failed' } in ${ seconds( since ) }s`
			);
			resolve( code === 0 );
		} );
	} );
}

const npm = ( script, args = [], env = {} ) =>
	run(
		script,
		process.execPath,
		[ process.env.npm_execpath, 'run', script, ...args ],
		env
	);

async function suite( label, config ) {
	const dir = mkdtempSync( path.join( tmpdir(), 'emcp-verify-' ) );
	try {
		await run(
			label,
			'php',
			[
				process.env.EMCP_PHPUNIT || 'vendor/bin/phpunit',
				'-c',
				config,
				'--do-not-cache-result',
				'--no-progress',
				'--fail-on-empty-test-suite',
			],
			{ TMP: dir, TEMP: dir, TMPDIR: dir }
		);
	} finally {
		rmSync( dir, { recursive: true, force: true } );
	}
}

async function phpTests() {
	if ( quick ) {
		return run( 'Parallel PHPUnit', 'php', [
			'tests/support/run-parallel.php',
			pro ? 'all' : 'tests/phpunit.xml',
			`--jobs=${ Math.min( 12, Math.floor( cores / 2 ) ) }`,
		] );
	}
	// A configured integration fixture may be shared across both suites.
	const free = suite( 'Public PHPUnit', 'tests/phpunit.xml' );
	if ( ! parallel || sharedFixture ) {
		await free;
	}
	await Promise.all( [ free, pro && suite( 'Pro PHPUnit', 'phpunit.xml' ) ] );
}

async function lint() {
	await npm( 'lint:js' );
	if ( pro ) {
		await npm( 'lint:js:pro' );
	}
	await npm( 'lint:style' );
}

function jestTests() {
	const workers = parallel ? 4 : 1;
	return npm( 'test', [
		'--',
		'--ci',
		`--maxWorkers=${ quick ? 5 : workers }`,
		`--cacheDirectory=${ path.join( cache, 'jest' ) }`,
	] );
}

const checks = [
	() =>
		run( 'Class maps', 'php', [
			'tests/support/build-class-map.php',
			'--check',
		] ),
];

const mode = parallel ? 'parallel' : 'sequential';
console.log(
	`[verify] ${ pro ? 'Free + Pro' : 'Free' }, ${ quick ? 'quick' : mode }`
);
// Jest reads the sources. Only overlap its workers with webpack on larger hosts.
const testing = quick && jestTests();
if ( ! quick ) {
	checks.push( jestTests );
}
const linting = parallel && lint();
const built = await npm( 'build', [], {
	BABEL_CACHE_DIRECTORY: path.join( cache, 'babel' ),
} );
if ( built ) {
	// Size and PHP read generated bundles, asset metadata and icons.
	checks.push( () => npm( 'size' ), phpTests );
} else {
	console.error( '[verify] Build failed. Skipping size and PHPUnit.' );
}
if ( parallel ) {
	await Promise.all( [
		linting,
		testing,
		...checks.map( ( check ) => check() ),
	] );
} else {
	await lint();
	for ( const check of checks ) {
		await check();
	}
}
console.log( `[verify] Total ${ seconds( start ) }s` );
