#!/usr/bin/env node
/**
 * End-to-end check of the GET `notice` request for Cross Domain Notice pages
 * (issue #214). QA guide: docs/qa-guide/notice-get-cross-domain.md.
 *
 * A JSON POST from a page of another origin makes the browser send a CORS
 * preflight (`OPTIONS`) first, and WordPress answers that with a full request.
 * The runtime now sends a GET without custom headers from such a page.
 *
 * Part 1, real HTTP requests, no browser, for a temporary Notification Bar:
 *   - GET returns what the same POST returns, and each counts one view;
 *   - the GET answer is marked "do not cache", and carries the CORS header;
 *   - the preflight answer for `notice` and `analytics` has
 *     Access-Control-Max-Age, and an admin route's has not.
 *
 * Part 2, Chrome. A page on http://127.0.0.1 (another origin than the site)
 * holds the Cross Domain snippet. Its REST root is a local proxy that forwards
 * to the site and records every request, preflights included:
 *   - the page sends one GET, no OPTIONS and no POST, and shows the bar;
 *   - against a source without the GET route (the proxy answers 404, as an
 *     older NotificationX does) the page falls back to the POST, shows the
 *     bar, and the next page view sends no GET;
 *   - `"notice_method":"POST"` in the snippet keeps the POST;
 *   - a page of the site itself still sends the POST.
 *
 *   npm run frontend && node tests/e2e/notice-get-cross-domain.js
 *
 * It creates one temporary Notification Bar ("NX E2E notice GET") and deletes
 * it, with its views, when it finishes. It turns "Enable Analytics" on for the
 * run and puts the original value back.
 *
 * Environment: NX_E2E_SITE_URL, NX_E2E_WP_PATH, NX_E2E_USER, NX_E2E_CHROME, as
 * in compare-frontend-bundles.js, and NX_E2E_PHP_MEMORY (PHP memory limit for
 * WP-CLI). Exit code 1 on any failure.
 */
const path = require( 'path' );
const https = require( 'https' );
const http = require( 'http' );
const { execFileSync } = require( 'child_process' );

const PLUGIN = path.resolve( __dirname, '../..' );
const puppeteer = require( path.join( PLUGIN, 'node_modules/puppeteer-core' ) );

const SITE_URL = ( process.env.NX_E2E_SITE_URL || 'https://nx.test' ).replace( /\/$/, '' );
const WP_PATH = process.env.NX_E2E_WP_PATH || path.resolve( PLUGIN, '../../..' );
const ADMIN = process.env.NX_E2E_USER || 'admin';
const CHROME = process.env.NX_E2E_CHROME || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const MEMORY = process.env.NX_E2E_PHP_MEMORY;
const ASSETS = `${ SITE_URL }/wp-content/plugins/${ path.basename( PLUGIN ) }/assets/public/`;
const NOTICE = '/wp-json/notificationx/v1/notice';

const WP_CLI = MEMORY ? execFileSync( 'which', [ 'wp' ], { encoding: 'utf8' } ).trim() : 'wp';
const wp = ( ...args ) =>
	execFileSync(
		MEMORY ? 'php' : WP_CLI,
		[ ...( MEMORY ? [ '-d', `memory_limit=${ MEMORY }`, WP_CLI ] : [] ), ...args, `--path=${ WP_PATH }` ],
		{ encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'inherit' ] }
	).trim();
const wpJson = ( php, ...args ) => JSON.parse( wp( 'eval', php, ...args ).split( '\n' ).pop() );

const createBar = () =>
	wpJson(
		'$r = ( new \\NotificationX\\Abilities\\Manage\\CreateNotification() )->execute( array( "config" => array( "title" => "NX E2E notice GET", "type" => "notification_bar", "source" => "press_bar", "themes" => "press_bar_theme-one", "press_content" => "NX E2E notice GET bar" ) ) ); if ( is_wp_error( $r ) ) { fwrite( STDERR, $r->get_error_message() ); exit( 1 ); } \\NotificationX\\Core\\PostType::get_instance()->update_status( array( "nx_id" => $r["nx_id"], "enabled" => true, "update_status" => true, "source" => "press_bar" ) ); echo wp_json_encode( (int) $r["nx_id"] );',
		`--user=${ ADMIN }`
	);
const deleteBar = ( nxId ) => wp( 'eval', `\\NotificationX\\Core\\PostType::get_instance()->delete_post( ${ nxId } );` );
const getEnabled = () =>
	wpJson( 'echo wp_json_encode( (bool) \\NotificationX\\Admin\\Settings::get_instance()->get( "settings.enable_analytics", true ) );' );
const setEnabled = ( enabled ) =>
	wp( 'eval', `\\NotificationX\\Admin\\Settings::get_instance()->set( "settings.enable_analytics", ${ enabled ? 'true' : 'false' } );` );
const views = ( nxId ) =>
	wpJson(
		`global $wpdb; $t = \\NotificationX\\Core\\Database::$table_stats; echo wp_json_encode( (int) $wpdb->get_var( "SELECT SUM(views) FROM $t WHERE nx_id = ${ nxId }" ) );`
	);

/** One request to the site. Resolves { status, headers, body }. */
const send = ( method, target, { headers = {}, body = null } = {} ) =>
	new Promise( ( resolve, reject ) => {
		const url = new URL( target );
		const request = ( 'https:' === url.protocol ? https : http ).request(
			url,
			{
				method,
				rejectUnauthorized: false, // Local sites use a self-signed certificate.
				headers: { ...headers, ...( null !== body ? { 'Content-Length': Buffer.byteLength( body ) } : {} ) },
			},
			( response ) => {
				const chunks = [];
				response.on( 'data', ( chunk ) => chunks.push( chunk ) );
				response.on( 'end', () =>
					resolve( { status: response.statusCode, headers: response.headers, body: Buffer.concat( chunks ) } )
				);
			}
		);
		request.on( 'error', reject );
		request.end( null !== body ? body : undefined );
	} );

const failures = [];
const check = ( ok, label, detail = '' ) => {
	console.log( `${ ok ? 'PASS' : 'FAIL' }  ${ label }${ ! ok && detail ? ` (${ detail })` : '' }` );
	if ( ! ok ) {
		failures.push( label );
	}
};

const sleep = ( ms ) => new Promise( ( resolve ) => setTimeout( resolve, ms ) );

/* ------------------------------------------------------------------ Part 1 */

const httpChecks = async ( nxId ) => {
	const url = `${ SITE_URL }${ NOTICE }/?frontend=true`;
	const origin = 'https://consumer.example';
	const before = views( nxId );

	const post = await send( 'POST', url, {
		headers: { 'Content-Type': 'application/json', Origin: origin },
		body: JSON.stringify( { all_active: false, pressbar: [ nxId ], deviceType: 'desktop', addon_scripts: true } ),
	} );
	const get = await send( 'GET', `${ url }&pressbar=${ nxId }&deviceType=desktop&addon_scripts=1`, { headers: { Origin: origin } } );

	check( 200 === post.status && Boolean( JSON.parse( post.body ).pressbar?.[ nxId ] ), 'POST: the bar is in the response', `status ${ post.status }` );
	check( 200 === get.status && Boolean( JSON.parse( get.body ).pressbar?.[ nxId ] ), 'GET: the bar is in the response', `status ${ get.status }` );
	check( get.body.equals( post.body ), 'GET returns the same body as the POST' );
	check( before + 2 === views( nxId ), 'POST and GET count one view each', `${ before } -> ${ views( nxId ) }` );
	check( /no-store/.test( get.headers[ 'cache-control' ] || '' ), 'GET answer is marked "do not cache"', get.headers[ 'cache-control' ] );
	check( origin === get.headers[ 'access-control-allow-origin' ], 'GET answer allows the calling origin', get.headers[ 'access-control-allow-origin' ] );

	const off = await send( 'GET', `${ url }&all_active=false`, { headers: { Origin: origin } } );
	check( 200 === off.status && 0 === Object.keys( JSON.parse( off.body ).pressbar || {} ).length, 'GET all_active=false loads no notification' );

	const preflight = ( route ) =>
		send( 'OPTIONS', `${ SITE_URL }/wp-json/notificationx/v1/${ route }`, {
			headers: { Origin: origin, 'Access-Control-Request-Method': 'POST', 'Access-Control-Request-Headers': 'content-type' },
		} );
	for ( const route of [ 'notice/', 'analytics/' ] ) {
		const answer = await preflight( route );
		check( '600' === answer.headers[ 'access-control-max-age' ], `preflight for ${ route } has Access-Control-Max-Age: 600`, String( answer.headers[ 'access-control-max-age' ] ) );
	}
	const admin = await preflight( 'settings/' );
	check( undefined === admin.headers[ 'access-control-max-age' ], 'preflight for an admin route has no Access-Control-Max-Age' );
};

/* ------------------------------------------------------------------ Part 2 */

/**
 * A proxy in front of the site's REST API that records each request. In "old"
 * mode it answers a GET `notice` as a NotificationX without the GET route does.
 */
const startProxy = () => {
	const state = { old: false, seen: [] };
	const server = http.createServer( ( request, response ) => {
		const chunks = [];
		request.on( 'data', ( chunk ) => chunks.push( chunk ) );
		request.on( 'end', async () => {
			const isNotice = request.url.startsWith( NOTICE );
			if ( isNotice ) {
				state.seen.push( { method: request.method, url: request.url, contentType: request.headers[ 'content-type' ] || '' } );
			}
			if ( state.old && isNotice && 'GET' === request.method ) {
				response.writeHead( 404, {
					'Content-Type': 'application/json; charset=UTF-8',
					'Access-Control-Allow-Origin': request.headers.origin || '*',
					Vary: 'Origin',
				} );
				response.end( JSON.stringify( { code: 'rest_no_route', message: 'No route was found matching the URL and request method.', data: { status: 404 } } ) );
				return;
			}
			try {
				const headers = { ...request.headers };
				delete headers.host;
				delete headers.connection;
				delete headers[ 'accept-encoding' ];
				delete headers[ 'content-length' ];
				const body = chunks.length ? Buffer.concat( chunks ) : null;
				const answer = await send( request.method, SITE_URL + request.url, { headers, body } );
				const out = { ...answer.headers };
				delete out[ 'transfer-encoding' ];
				delete out.connection;
				out[ 'content-length' ] = answer.body.length;
				response.writeHead( answer.status, out );
				response.end( answer.body );
			} catch ( error ) {
				response.writeHead( 502 );
				response.end( String( error ) );
			}
		} );
	} );
	return new Promise( ( resolve ) => server.listen( 0, '127.0.0.1', () => resolve( { server, state, port: server.address().port } ) ) );
};

/** The page of the consuming site: the Cross Domain snippet and nothing else. */
const startPage = ( config ) => {
	const server = http.createServer( ( request, response ) => {
		const extra = new URL( request.url, 'http://127.0.0.1' ).searchParams.get( 'method' );
		const page = { ...config(), };
		if ( extra ) {
			page.rest = { ...page.rest, notice_method: extra };
		}
		response.writeHead( 200, { 'Content-Type': 'text/html; charset=UTF-8' } );
		response.end( `<!doctype html><html><head><meta charset="utf-8"><title>Consumer page</title>
<link rel="stylesheet" href="${ ASSETS }css/frontend.css"></head><body><h1>Consumer page</h1>
<script>window.notificationXArr = window.notificationXArr || []; window.notificationXArr.push(${ JSON.stringify( page ) });</script>
<script src="${ ASSETS }js/frontend.js"></script></body></html>` );
	} );
	return new Promise( ( resolve ) => server.listen( 0, '127.0.0.1', () => resolve( { server, port: server.address().port } ) ) );
};

const methods = ( seen ) => seen.map( ( request ) => request.method ).join( ' ' ) || 'none';

const browserChecks = async ( nxId ) => {
	const proxy = await startProxy();
	const page = await startPage( () => ( {
		rest: { root: `http://127.0.0.1:${ proxy.port }/wp-json/`, namespace: 'notificationx/v1', omit_credentials: true },
		assets: ASSETS,
		is_pro: false,
		gmt_offset: 0,
		lang: 'en_US',
		extra: { is_singular: false, query: null, queried_id: 0, pid: 0 },
		localeData: false,
		pressbar: [ nxId ],
		cross: true,
	} ) );
	const consumer = `http://127.0.0.1:${ page.port }/`;
	const browser = await puppeteer.launch( {
		executablePath: CHROME,
		headless: true,
		ignoreHTTPSErrors: true,
		args: [ '--ignore-certificate-errors' ],
	} );

	/** Open a URL in a new profile (or a given one), wait for the bar, return what the proxy saw. */
	const visit = async ( url, context = null ) => {
		const own = context || ( await browser.createIncognitoBrowserContext() );
		const tab = await own.newPage();
		proxy.state.seen = [];
		await tab.goto( url, { waitUntil: 'load' } );
		const shown = await tab
			.waitForSelector( `#nx-bar-${ nxId }`, { timeout: 15000 } )
			.then( () => true )
			.catch( () => false );
		await sleep( 500 );
		const stored = await tab.evaluate( () => Object.keys( window.localStorage ).filter( ( key ) => key.startsWith( 'nx_notice_post:' ) ) );
		await tab.close();
		return { shown, seen: [ ...proxy.state.seen ], stored, context: own };
	};

	try {
		// A source with the GET route.
		const before = views( nxId );
		let result = await visit( consumer );
		check( result.shown, 'cross-domain page: the bar shows' );
		check( 'GET' === methods( result.seen ), 'cross-domain page: one GET, no OPTIONS, no POST', methods( result.seen ) );
		check( '' === ( result.seen[ 0 ]?.contentType || '' ), 'cross-domain page: the GET has no Content-Type header' );
		check( new RegExp( `[?&]pressbar=${ nxId }(&|$)` ).test( result.seen[ 0 ]?.url || '' ), 'cross-domain page: the GET carries the bar ID', result.seen[ 0 ]?.url );
		check( 0 === result.stored.length, 'cross-domain page: nothing is remembered in localStorage' );
		check( before + 1 === views( nxId ), 'cross-domain page: the page view counts one view', `${ before } -> ${ views( nxId ) }` );
		await result.context.close();

		// A source without the GET route (an older NotificationX).
		proxy.state.old = true;
		result = await visit( consumer );
		check( result.shown, 'old source: the bar still shows' );
		check( 'GET OPTIONS POST' === methods( result.seen ), 'old source: GET (404), then the preflight and the POST', methods( result.seen ) );
		check( 1 === result.stored.length, 'old source: the fallback is remembered', result.stored.join( ', ' ) );
		const again = await visit( consumer, result.context );
		check( again.shown, 'old source, next page view: the bar shows' );
		check( ! again.seen.some( ( request ) => 'GET' === request.method ), 'old source, next page view: no GET is sent', methods( again.seen ) );
		check( 'POST' === methods( again.seen ), 'old source, next page view: the preflight is not repeated (Access-Control-Max-Age)', methods( again.seen ) );
		await again.context.close();
		proxy.state.old = false;

		// The snippet asks for the POST.
		result = await visit( `${ consumer }?method=POST` );
		check( result.shown, '"notice_method":"POST": the bar shows' );
		check( 'OPTIONS POST' === methods( result.seen ), '"notice_method":"POST": the preflight and the POST, no GET', methods( result.seen ) );
		await result.context.close();

		// A page of the site itself.
		const context = await browser.createIncognitoBrowserContext();
		const tab = await context.newPage();
		const own = [];
		tab.on( 'request', ( request ) => {
			if ( request.url().includes( NOTICE ) ) {
				own.push( request.method() );
			}
		} );
		await tab.goto( `${ SITE_URL }/`, { waitUntil: 'load' } );
		const shown = await tab
			.waitForSelector( `#nx-bar-${ nxId }`, { timeout: 15000 } )
			.then( () => true )
			.catch( () => false );
		check( shown, 'page of the site itself: the bar shows' );
		check( own.length > 0 && own.every( ( method ) => 'POST' === method ), 'page of the site itself: the request is still a POST', own.join( ' ' ) || 'none' );
		await context.close();
	} finally {
		await browser.close();
		proxy.server.close();
		page.server.close();
	}
};

( async () => {
	const original = getEnabled();
	const nxId = createBar();
	try {
		setEnabled( true );
		await httpChecks( nxId );
		await browserChecks( nxId );
	} finally {
		setEnabled( original );
		deleteBar( nxId );
	}
	check( getEnabled() === original, `"Enable Analytics" is back to ${ original }` );
	if ( failures.length ) {
		console.error( `\n${ failures.length } check(s) failed.` );
		process.exit( 1 );
	}
	console.log( '\nAll checks passed.' );
} )().catch( ( error ) => {
	console.error( error );
	process.exit( 1 );
} );
