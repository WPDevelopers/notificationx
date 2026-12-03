#!/usr/bin/env node
/**
 * End-to-end check that two plugin versions can share one database, as they do
 * while an update is rolled out across several web servers (NotificationX Pro
 * issue #80).
 *
 * Before the fix each version overwrote the version markers with its own
 * number, so the two sides kept undoing each other. Almost every request then
 * ran the table check (two ALTER TABLE on `nx_posts`) and deleted and rewrote
 * the cached builder fields (about 1 MB), and the site stalled.
 *
 * The script starts two PHP servers on this machine. Each serves the local
 * WordPress with its own plugin directory, and both use one copy of the site's
 * database. It sends frontend `/notice` requests to them in turn and reads,
 * per request, what was written:
 *   1. control: two released versions, both without the fix, must show the
 *      problem (so a pass below means something),
 *   2. a released version without the fix and the working tree,
 *   3. the same pair under concurrent requests,
 *   4. the working tree and a copy of it with a higher version number (two
 *      versions that both have the fix),
 *   5. the lower of those two alone after the higher one ran (a rollback).
 * In 2 to 5, once each side has served its first request, no request may send
 * an ALTER TABLE, write a version marker or write the builder cache.
 *
 *   node tests/e2e/rolling-update.js
 *
 * It needs no browser and no WP-CLI. It needs `php`, `git`, `rsync`, `mysql`
 * and `mysqldump` on PATH, NotificationX Pro beside this plugin, and the git
 * tags named below in both repositories. It prints SKIP when something is
 * missing.
 *
 * It writes only to a copy of the database (NX_E2E_ROLLING_DB, created at the
 * start and dropped at the end) and to a temporary directory. The site's own
 * database and plugin files are not changed. Requests to other hosts and
 * WP-Cron are switched off in the two servers.
 *
 * Environment:
 *   NX_E2E_SITE_URL       https://nx.test (only used as the Host of the requests)
 *   NX_E2E_WP_PATH        WordPress root three levels above the plugin
 *   NX_E2E_ROLLING_DB     nx_e2e_rolling (must start with nx_e2e_)
 *   NX_E2E_OLD_FREE       v3.4.0   released free version without the fix
 *   NX_E2E_OLD_PRO        v3.3.0   released Pro version without the fix
 *   NX_E2E_CONTROL_FREE   v3.3.5   an older release, for the control
 *   NX_E2E_CONTROL_PRO    v3.2.5
 *   NX_E2E_PORT           8931 (and the next one)
 *   NX_E2E_KEEP           1 keeps the database copy and the temporary directory
 * Exit code 1 on any failure.
 */
const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );
const http = require( 'http' );
const { execFileSync, spawn, spawnSync } = require( 'child_process' );

const PLUGIN = path.resolve( __dirname, '../..' );
const PLUGINS_DIR = path.resolve( PLUGIN, '..' );
const PRO = path.join( PLUGINS_DIR, 'notificationx-pro' );
const SITE_URL = ( process.env.NX_E2E_SITE_URL || 'https://nx.test' ).replace( /\/$/, '' );
const WP_PATH = process.env.NX_E2E_WP_PATH || path.resolve( PLUGIN, '../../..' );
const DB = process.env.NX_E2E_ROLLING_DB || 'nx_e2e_rolling';
const PORT = parseInt( process.env.NX_E2E_PORT || '8931', 10 );
const TAGS = {
	old: { free: process.env.NX_E2E_OLD_FREE || 'v3.4.0', pro: process.env.NX_E2E_OLD_PRO || 'v3.3.0' },
	control: { free: process.env.NX_E2E_CONTROL_FREE || 'v3.3.5', pro: process.env.NX_E2E_CONTROL_PRO || 'v3.2.5' },
};
// The version number given to the copy of the working tree that plays "the next release".
const NEXT_VERSION = '99.0.0';
const ROUTER = path.join( __dirname, 'rolling-update-router.php' );

const skip = ( reason ) => {
	console.log( `SKIP  ${ reason }` );
	process.exit( 0 );
};

const run = ( command, args, options = {} ) =>
	execFileSync( command, args, { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'pipe' ], ...options } ).trim();

const has = ( command ) => 0 === spawnSync( 'which', [ command ] ).status;

const failures = [];
const check = ( ok, label ) => {
	console.log( `${ ok ? 'PASS' : 'FAIL' }  ${ label }` );
	if ( ! ok ) {
		failures.push( label );
	}
};

// ---------------------------------------------------------------- database

/** Database settings from wp-config.php, read without loading WordPress. */
const dbConfig = () => {
	const source = fs.readFileSync( path.join( WP_PATH, 'wp-config.php' ), 'utf8' );
	const config = {};
	for ( const match of source.matchAll( /^\s*define\(\s*['"](DB_\w+)['"]\s*,\s*(['"])(.*?)\2\s*\)\s*;/gm ) ) {
		config[ match[ 1 ] ] = match[ 3 ];
	}
	const prefix = source.match( /^\s*\$table_prefix\s*=\s*['"]([^'"]+)['"]/m );
	config.prefix = prefix ? prefix[ 1 ] : 'wp_';
	for ( const key of [ 'DB_NAME', 'DB_USER', 'DB_PASSWORD' ] ) {
		if ( undefined === config[ key ] ) {
			throw new Error( `${ key } is not a plain string in wp-config.php` );
		}
	}
	return config;
};

/** A MySQL option file, so the password is never on a command line. */
const writeMysqlConfig = ( file, config ) => {
	const lines = [ '[client]', `user=${ config.DB_USER }`, `password="${ String( config.DB_PASSWORD ).replace( /(["\\])/g, '\\$1' ) }"` ];
	const [ host, extra ] = String( config.DB_HOST || 'localhost' ).split( ':' );
	lines.push( `host=${ host }` );
	if ( extra && /^\d+$/.test( extra ) ) {
		lines.push( `port=${ extra }` );
	} else if ( extra ) {
		lines.push( `socket=${ extra }` );
	}
	fs.writeFileSync( file, lines.join( '\n' ) + '\n', { mode: 0o600 } );
};

// ------------------------------------------------------------- plugin sets

/** Every other plugin of the site, linked into a set so the site loads as usual. */
const linkOtherPlugins = ( dir ) => {
	for ( const name of fs.readdirSync( PLUGINS_DIR ) ) {
		const source = path.join( PLUGINS_DIR, name );
		if ( [ 'notificationx', 'notificationx-pro' ].includes( name ) || ! fs.statSync( source ).isDirectory() ) {
			continue;
		}
		fs.symlinkSync( source, path.join( dir, name ) );
	}
};

/** A released version of both plugins, from the git tags. */
const releasedSet = ( root, name, tags ) => {
	const dir = path.join( root, name, 'plugins' );
	fs.mkdirSync( dir, { recursive: true } );
	for ( const [ repo, slug, tag ] of [ [ PLUGIN, 'notificationx', tags.free ], [ PRO, 'notificationx-pro', tags.pro ] ] ) {
		const archive = path.join( root, `${ name }-${ slug }.tar` );
		run( 'git', [ '-C', repo, 'archive', `--prefix=${ slug }/`, '-o', archive, tag ] );
		run( 'tar', [ '-xf', archive, '-C', dir ] );
		fs.unlinkSync( archive );
	}
	linkOtherPlugins( dir );
};

/** The working tree of both plugins, as it would be deployed. */
const workingTreeSet = ( root, name, version ) => {
	const dir = path.join( root, name, 'plugins' );
	fs.mkdirSync( dir, { recursive: true } );
	for ( const [ repo, slug, main, constant ] of [
		[ PLUGIN, 'notificationx', 'notificationx.php', 'NOTIFICATIONX_VERSION' ],
		[ PRO, 'notificationx-pro', 'notificationx-pro.php', 'NOTIFICATIONX_PRO_VERSION' ],
	] ) {
		run( 'rsync', [
			'-a',
			'--exclude=.git',
			'--exclude=node_modules',
			'--exclude=nxdev',
			'--exclude=tests',
			'--exclude=docs',
			`${ repo }/`,
			`${ path.join( dir, slug ) }/`,
		] );
		if ( version ) {
			const file = path.join( dir, slug, main );
			const source = fs.readFileSync( file, 'utf8' );
			const pattern = new RegExp( `(define\\(\\s*'${ constant }'\\s*,\\s*')[^']+(')` );
			if ( ! pattern.test( source ) ) {
				throw new Error( `${ constant } not found in ${ main }` );
			}
			fs.writeFileSync( file, source.replace( pattern, `$1${ version }$2` ) );
		}
	}
	linkOtherPlugins( dir );
};

// ----------------------------------------------------------------- servers

let servers = [];
let requestId = 0;

const sleep = ( ms ) => new Promise( ( resolve ) => setTimeout( resolve, ms ) );

/** POST /notice as a visitor's page does. Resolves { id, status, ms }. */
const notice = ( port ) =>
	new Promise( ( resolve, reject ) => {
		const id = String( ++requestId );
		const payload = JSON.stringify( { all_active: true, deviceType: 'desktop', addon_scripts: true } );
		const started = process.hrtime.bigint();
		const request = http.request(
			{
				host: '127.0.0.1',
				port,
				path: '/wp-json/notificationx/v1/notice/?frontend=true',
				method: 'POST',
				headers: { 'Content-Type': 'application/json', 'Content-Length': Buffer.byteLength( payload ), 'X-NX-E2E-Id': id },
			},
			( response ) => {
				response.on( 'data', () => {} );
				response.on( 'end', () => resolve( { id, status: response.statusCode, ms: Number( process.hrtime.bigint() - started ) / 1e6 } ) );
			}
		);
		request.setTimeout( 120000, () => request.destroy( new Error( 'request timed out' ) ) );
		request.on( 'error', reject );
		request.end( payload );
	} );

const stopServers = async () => {
	for ( const server of servers ) {
		try {
			// The whole group: with PHP_CLI_SERVER_WORKERS the listener is a child of the process started here.
			process.kill( -server.pid, 'SIGKILL' );
		} catch ( error ) {
			// Already gone.
		}
	}
	servers = [];
	await sleep( 500 );
};

/** Start one server per plugin set; the first listens on PORT, the second on PORT + 1. */
const startServers = async ( root, sets, log, workers = 2 ) => {
	await stopServers();
	fs.writeFileSync( log, '' );
	sets.forEach( ( set, index ) => {
		const server = spawn(
			'php',
			[ '-d', 'memory_limit=1G', '-d', 'display_errors=0', '-d', 'opcache.enable_cli=1', '-S', `127.0.0.1:${ PORT + index }`, ROUTER ],
			{
				env: {
					...process.env,
					NX_E2E_SET: set,
					NX_E2E_ROOT: root,
					NX_E2E_WP_PATH: WP_PATH,
					NX_E2E_DB: DB,
					NX_E2E_LOG: log,
					NX_E2E_SITE_URL: SITE_URL,
					PHP_CLI_SERVER_WORKERS: String( workers ),
				},
				stdio: 'ignore',
				detached: true,
			}
		);
		servers.push( server );
	} );
	for ( let index = 0; index < sets.length; index++ ) {
		for ( let attempt = 0; ; attempt++ ) {
			try {
				const first = await notice( PORT + index );
				if ( 200 !== first.status ) {
					throw new Error( `the "${ sets[ index ] }" server answered ${ first.status } to its first request` );
				}
				const served = readLog( log )[ first.id ];
				if ( ! served || served.set !== sets[ index ] ) {
					throw new Error( `port ${ PORT + index } is served by "${ served ? served.set : 'something else' }", not "${ sets[ index ] }"` );
				}
				break;
			} catch ( error ) {
				if ( 'ECONNREFUSED' !== error.code || attempt > 50 ) {
					throw error;
				}
				await sleep( 200 );
			}
		}
	}
	// One more each: the first request of a side may answer what the first request of the other side wrote.
	for ( let index = 0; index < sets.length; index++ ) {
		await notice( PORT + index );
	}
};

/** What the servers logged, by request id. */
const readLog = ( log ) => {
	const rows = {};
	for ( const line of fs.readFileSync( log, 'utf8' ).split( '\n' ) ) {
		if ( line ) {
			const row = JSON.parse( line );
			rows[ row.id ] = row;
		}
	}
	return rows;
};

/** Send requests to the two servers in the given order (0 or 1) and return the logged rows. */
const sequence = async ( order, log ) => {
	const sent = [];
	for ( const index of order ) {
		sent.push( await notice( PORT + index ) );
	}
	const rows = readLog( log );
	return sent.map( ( request ) => ( { ...request, ...rows[ request.id ] } ) );
};

const total = ( rows, key ) => rows.reduce( ( sum, row ) => sum + ( Array.isArray( row[ key ] ) ? row[ key ].length : row[ key ] || 0 ), 0 );
const median = ( values ) => ( values.length ? [ ...values ].sort( ( a, b ) => a - b )[ Math.floor( values.length / 2 ) ] : 0 );

const describe = ( rows ) =>
	`${ rows.length } requests: ${ total( rows, 'alter' ) } ALTER TABLE, ${ total( rows, 'markers' ) } marker writes, ${ total( rows, 'cache' ) } builder cache writes`;

/** The checks every fixed pair must pass once both sides have served a request. */
const expectQuiet = ( rows, label ) => {
	check( rows.every( ( row ) => 200 === row.status ), `${ label }: every request answers 200` );
	check( rows.every( ( row ) => row.set ), `${ label }: every request was logged by its server` );
	check( 0 === total( rows, 'alter' ), `${ label }: no ALTER TABLE (${ describe( rows ) })` );
	check( 0 === total( rows, 'markers' ), `${ label }: no version marker is written` );
	check( 0 === total( rows, 'cache' ), `${ label }: the builder cache is not written` );
};

/** Concurrent requests for a few seconds; returns the logged rows. */
const load = async ( clients, seconds, log ) => {
	const stop = Date.now() + seconds * 1000;
	const sent = [];
	const client = async ( index ) => {
		while ( Date.now() < stop ) {
			sent.push( { index, ...( await notice( PORT + index ) ) } );
		}
	};
	await Promise.all( clients.flatMap( ( count, index ) => Array.from( { length: count }, () => client( index ) ) ) );
	const rows = readLog( log );
	return sent.map( ( request ) => ( { ...request, ...rows[ request.id ] } ) );
};

const loadSummary = ( rows, seconds ) =>
	[ 0, 1 ]
		.map( ( index ) => {
			const own = rows.filter( ( row ) => row.index === index );
			return `${ own[ 0 ] ? own[ 0 ].set : index } ${ ( own.length / seconds ).toFixed( 1 ) } req/s, median ${ median( own.map( ( row ) => row.ms ) ).toFixed( 0 ) } ms`;
		} )
		.join( '; ' );

// --------------------------------------------------------------------- run

const main = async ( root, mysql, prefix ) => {
	const log = path.join( root, 'requests.jsonl' );
	const marker = ( name ) => mysql( `SELECT option_value FROM \`${ DB }\`.\`${ prefix }options\` WHERE option_name = '${ name }'` );
	const turns = [ 0, 1, 0, 1, 0, 1, 0, 0, 1, 1 ];

	// 1. Control: the harness must see the problem between two versions without the fix.
	await startServers( root, [ 'control', 'old' ], log );
	let rows = await sequence( [ 0, 1, 0, 1, 0, 1 ], log );
	console.log( `      control ${ TAGS.control.free }/${ TAGS.control.pro } with ${ TAGS.old.free }/${ TAGS.old.pro }: ${ describe( rows ) }` );
	check( rows.every( ( row ) => row.alter > 0 ), 'control: two versions without the fix alter the table on every request' );
	check( rows.every( ( row ) => row.cache > 0 ), 'control: and rewrite the builder cache on every request' );
	let controlLoad = await load( [ 6, 2 ], 6, log );

	// 2. A released version without the fix, and the working tree.
	await startServers( root, [ 'old', 'new' ], log );
	rows = await sequence( turns, log );
	expectQuiet( rows, 'released version + working tree' );
	const current = rows.find( ( row ) => 'new' === row.set ) || {};
	check( marker( 'nx_free_version' ) === TAGS.old.free.replace( /^v/, '' ), `the released version keeps its own marker (nx_free_version = ${ marker( 'nx_free_version' ) })` );
	check( marker( 'nx_free_installed_version' ) === current.free, `the working tree keeps its own (nx_free_installed_version = ${ marker( 'nx_free_installed_version' ) })` );
	check( marker( 'nx_pro_db_verified' ) === TAGS.old.pro.replace( /^v/, '' ), `nx_pro_db_verified stays with the released version (${ marker( 'nx_pro_db_verified' ) })` );
	check( marker( 'nx_pro_tables_version' ) === current.pro, `nx_pro_tables_version holds the working tree's version (${ marker( 'nx_pro_tables_version' ) })` );

	// 3. The same pair under concurrent requests.
	await startServers( root, [ 'old', 'new' ], log, 4 );
	rows = await load( [ 6, 2 ], 6, log );
	expectQuiet( rows, 'released version + working tree, 8 concurrent clients' );
	console.log( `      without the fix: ${ loadSummary( controlLoad, 6 ) }` );
	console.log( `      with the fix:    ${ loadSummary( rows, 6 ) }` );

	// 4. Two versions that both have the fix.
	await startServers( root, [ 'new', 'next' ], log );
	rows = await sequence( turns, log );
	expectQuiet( rows, `working tree + version ${ NEXT_VERSION }` );
	check( marker( 'nx_free_installed_version' ) === NEXT_VERSION, `the markers hold the higher version (${ marker( 'nx_free_installed_version' ) }, ${ marker( 'nx_pro_installed_version' ) }, ${ marker( 'nx_pro_tables_version' ) })` );
	check( marker( 'nx_pro_installed_version' ) === NEXT_VERSION && marker( 'nx_pro_tables_version' ) === NEXT_VERSION, 'for NotificationX Pro too' );

	// 5. A rollback: only the lower version is left.
	await startServers( root, [ 'new' ], log );
	rows = await sequence( [ 0, 0, 0, 0 ], log );
	expectQuiet( rows, 'after a rollback to the lower version' );
	check( marker( 'nx_free_installed_version' ) === NEXT_VERSION, 'the lower version does not set the marker back' );
};

( async () => {
	for ( const command of [ 'php', 'git', 'rsync', 'tar', 'mysql', 'mysqldump' ] ) {
		if ( ! has( command ) ) {
			skip( `${ command } is not on PATH` );
		}
	}
	if ( ! fs.existsSync( path.join( PRO, 'notificationx-pro.php' ) ) ) {
		skip( 'NotificationX Pro is not beside this plugin' );
	}
	if ( ! DB.startsWith( 'nx_e2e_' ) ) {
		console.error( 'NX_E2E_ROLLING_DB must start with nx_e2e_.' );
		process.exit( 1 );
	}
	for ( const [ repo, tag ] of [ [ PLUGIN, TAGS.old.free ], [ PRO, TAGS.old.pro ], [ PLUGIN, TAGS.control.free ], [ PRO, TAGS.control.pro ] ] ) {
		if ( 0 !== spawnSync( 'git', [ '-C', repo, 'rev-parse', '-q', '--verify', `${ tag }^{commit}` ] ).status ) {
			skip( `git tag ${ tag } is missing in ${ path.basename( repo ) } (git fetch --tags)` );
		}
	}

	const config = dbConfig();
	if ( config.DB_NAME === DB ) {
		console.error( 'NX_E2E_ROLLING_DB is the site database.' );
		process.exit( 1 );
	}
	const root = fs.mkdtempSync( path.join( os.tmpdir(), 'nx-e2e-rolling-' ) );
	const cnf = path.join( root, 'my.cnf' );
	writeMysqlConfig( cnf, config );
	const mysql = ( sql ) => run( 'mysql', [ `--defaults-extra-file=${ cnf }`, '-N', '-e', sql ] );

	let failed = null;
	try {
		console.log( `Copying ${ config.DB_NAME } to ${ DB } and preparing four plugin sets in ${ root } ...` );
		mysql( `DROP DATABASE IF EXISTS \`${ DB }\`; CREATE DATABASE \`${ DB }\`` );
		execFileSync( 'sh', [ '-c', 'mysqldump --defaults-extra-file="$1" --single-transaction --no-tablespaces "$2" | mysql --defaults-extra-file="$1" "$3"', 'sh', cnf, config.DB_NAME, DB ], {
			stdio: [ 'ignore', 'ignore', 'pipe' ],
		} );
		releasedSet( root, 'control', TAGS.control );
		releasedSet( root, 'old', TAGS.old );
		workingTreeSet( root, 'new', null );
		workingTreeSet( root, 'next', NEXT_VERSION );
		await main( root, mysql, config.prefix );
	} catch ( error ) {
		failed = error;
	} finally {
		await stopServers();
		if ( process.env.NX_E2E_KEEP ) {
			console.log( `Kept ${ DB } and ${ root }.` );
		} else {
			try {
				mysql( `DROP DATABASE IF EXISTS \`${ DB }\`` );
			} catch ( error ) {
				console.error( `Could not drop ${ DB }: ${ error.message }` );
			}
			fs.rmSync( root, { recursive: true, force: true } );
		}
	}
	if ( failed ) {
		console.error( failed );
		process.exit( 1 );
	}
	if ( failures.length ) {
		console.error( `\n${ failures.length } check(s) failed.` );
		process.exit( 1 );
	}
	console.log( '\nAll checks passed.' );
} )();
