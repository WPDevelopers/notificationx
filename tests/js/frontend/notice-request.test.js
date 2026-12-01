/**
 * The `notice` request: a POST on the site that owns the notifications, a GET
 * without custom headers on a page of another origin (no CORS preflight), and
 * the POST again when the source site has no GET route (issue #214).
 */
import {
	GET_UNSUPPORTED_FOR,
	GET_UNSUPPORTED_KEY,
	MAX_GET_URL_LENGTH,
	buildNoticeQuery,
	isCrossOrigin,
	isGetUnsupported,
	noticeGetUrl,
	noticeMethod,
	requestNotice,
} from '../../../nxdev/notificationx/frontend/core/noticeRequest';

const HERE = window.location.origin; // http://localhost
const SOURCE = 'https://source.example/wp-json/';
const URL_OF = ( root ) => `${ root }notificationx/v1/notice/?frontend=true`;

const DATA = {
	all_active: false,
	global: [ 12 ],
	active: [ 15, '16' ],
	pressbar: [],
	shortcode: [],
	gdpr: [],
	popup: [],
	exit_intent: [],
	deviceType: 'desktop',
	extra: { is_singular: false, query: null, queried_id: 0, pid: 0, url: '/pricing/', page_title: 'Pricing & plans' },
	addon_scripts: true,
};

const NOTICE = { global: {}, active: {}, settings: {} };

const jsonResponse = ( body, status = 200 ) => ( {
	status,
	ok: status >= 200 && status < 300,
	json: () => Promise.resolve( body ),
} );

let post;

beforeEach( () => {
	window.localStorage.clear();
	post = jest.fn( () => Promise.resolve( { from: 'post' } ) );
	global.fetch = jest.fn( () => Promise.resolve( jsonResponse( NOTICE ) ) );
} );

afterEach( () => {
	jest.restoreAllMocks();
	delete global.fetch;
} );

describe( 'isCrossOrigin', () => {
	it( 'is false for the page origin and for a missing or broken root', () => {
		expect( isCrossOrigin( `${ HERE }/wp-json/` ) ).toBe( false );
		expect( isCrossOrigin( '/wp-json/' ) ).toBe( false );
		expect( isCrossOrigin( undefined ) ).toBe( false );
		expect( isCrossOrigin( 'http://[bad' ) ).toBe( false );
	} );

	it( 'is true for another host, scheme or port', () => {
		expect( isCrossOrigin( SOURCE ) ).toBe( true );
		expect( isCrossOrigin( 'https://localhost/wp-json/' ) ).toBe( true );
		expect( isCrossOrigin( 'http://localhost:8080/wp-json/' ) ).toBe( true );
	} );
} );

describe( 'noticeMethod', () => {
	it( 'is POST on the same origin and GET on another', () => {
		expect( noticeMethod( { root: `${ HERE }/wp-json/` } ) ).toBe( 'POST' );
		expect( noticeMethod( { root: SOURCE } ) ).toBe( 'GET' );
		expect( noticeMethod( undefined ) ).toBe( 'POST' );
	} );

	it( 'follows rest.notice_method when it is GET or POST', () => {
		expect( noticeMethod( { root: SOURCE, notice_method: 'post' } ) ).toBe( 'POST' );
		expect( noticeMethod( { root: `${ HERE }/wp-json/`, notice_method: 'GET' } ) ).toBe( 'GET' );
		expect( noticeMethod( { root: SOURCE, notice_method: 'DELETE' } ) ).toBe( 'GET' );
	} );
} );

describe( 'buildNoticeQuery', () => {
	it( 'leaves out empty lists and false flags, joins IDs, keeps scalar extras', () => {
		expect( buildNoticeQuery( DATA ) ).toEqual( {
			global: '12',
			active: '15,16',
			addon_scripts: '1',
			deviceType: 'desktop',
			'extra[is_singular]': '0',
			'extra[queried_id]': '0',
			'extra[pid]': '0',
			'extra[url]': '/pricing/',
			'extra[page_title]': 'Pricing & plans',
		} );
	} );

	it( 'sends all_active only when it is on', () => {
		expect( buildNoticeQuery( { all_active: true } ) ).toEqual( { all_active: '1' } );
		expect( buildNoticeQuery( { all_active: false } ) ).toEqual( {} );
		expect( buildNoticeQuery() ).toEqual( {} );
	} );

	it( 'drops objects, empty strings and empty IDs', () => {
		expect(
			buildNoticeQuery( {
				global: [ null, '', 7 ],
				active: 'not a list',
				extra: { query: { page: 2 }, page_title: '', is_singular: true },
			} )
		).toEqual( { global: '7', 'extra[is_singular]': '1' } );
	} );
} );

describe( 'noticeGetUrl', () => {
	it( 'adds the data to the query the URL already has', () => {
		const url = new URL( noticeGetUrl( `${ URL_OF( SOURCE ) }&lang=fr`, DATA ) );
		expect( url.origin + url.pathname ).toBe( 'https://source.example/wp-json/notificationx/v1/notice/' );
		expect( url.searchParams.get( 'frontend' ) ).toBe( 'true' );
		expect( url.searchParams.get( 'lang' ) ).toBe( 'fr' );
		expect( url.searchParams.get( 'active' ) ).toBe( '15,16' );
		expect( url.searchParams.get( 'extra[page_title]' ) ).toBe( 'Pricing & plans' );
	} );

	it( 'is null when the URL would be too long', () => {
		const data = { ...DATA, extra: { page_title: 'x'.repeat( MAX_GET_URL_LENGTH ) } };
		expect( noticeGetUrl( URL_OF( SOURCE ), data ) ).toBeNull();
	} );
} );

describe( 'requestNotice', () => {
	it( 'on the same origin sends the POST as before', async () => {
		const rest = { root: `${ HERE }/wp-json/` };
		const args = { credentials: 'same-origin' };

		await expect( requestNotice( URL_OF( rest.root ), DATA, rest, args, post ) ).resolves.toEqual( { from: 'post' } );

		expect( post ).toHaveBeenCalledWith( URL_OF( rest.root ), DATA, args );
		expect( global.fetch ).not.toHaveBeenCalled();
	} );

	it( 'on another origin sends one GET with no header', async () => {
		const rest = { root: SOURCE };

		await expect( requestNotice( URL_OF( SOURCE ), DATA, rest, {}, post ) ).resolves.toEqual( NOTICE );

		expect( post ).not.toHaveBeenCalled();
		expect( global.fetch ).toHaveBeenCalledTimes( 1 );
		const [ url, options ] = global.fetch.mock.calls[ 0 ];
		expect( new URL( url ).searchParams.get( 'global' ) ).toBe( '12' );
		expect( options ).toEqual( { method: 'GET', credentials: 'omit', cache: 'no-store' } );
		expect( options.headers ).toBeUndefined();
		expect( options.body ).toBeUndefined();
	} );

	it( 'passes the credentials option on to the GET', async () => {
		await requestNotice( URL_OF( SOURCE ), DATA, { root: SOURCE }, { credentials: 'same-origin' }, post );
		expect( global.fetch.mock.calls[ 0 ][ 1 ].credentials ).toBe( 'same-origin' );
	} );

	it.each( [ 404, 405 ] )( 'falls back to the POST and remembers it when the source answers %d', async ( status ) => {
		global.fetch.mockResolvedValue( jsonResponse( { code: 'rest_no_route' }, status ) );
		const rest = { root: SOURCE };

		await expect( requestNotice( URL_OF( SOURCE ), DATA, rest, {}, post ) ).resolves.toEqual( { from: 'post' } );
		expect( post ).toHaveBeenCalledWith( URL_OF( SOURCE ), DATA, {} );
		expect( isGetUnsupported( SOURCE ) ).toBe( true );

		// The next page view goes straight to the POST.
		await requestNotice( URL_OF( SOURCE ), DATA, rest, {}, post );
		expect( global.fetch ).toHaveBeenCalledTimes( 1 );
		expect( post ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'remembers per source', async () => {
		global.fetch.mockResolvedValueOnce( jsonResponse( {}, 404 ) );
		await requestNotice( URL_OF( SOURCE ), DATA, { root: SOURCE }, {}, post );

		expect( isGetUnsupported( 'https://other.example/wp-json/' ) ).toBe( false );
		await requestNotice( URL_OF( 'https://other.example/wp-json/' ), DATA, { root: 'https://other.example/wp-json/' }, {}, post );
		expect( global.fetch ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'tries the GET again after a day', async () => {
		const now = 1800000000000;
		const clock = jest.spyOn( Date, 'now' ).mockReturnValue( now );
		window.localStorage.setItem( GET_UNSUPPORTED_KEY + SOURCE, String( now ) );

		clock.mockReturnValue( now + GET_UNSUPPORTED_FOR - 1 );
		expect( isGetUnsupported( SOURCE ) ).toBe( true );

		clock.mockReturnValue( now + GET_UNSUPPORTED_FOR );
		expect( isGetUnsupported( SOURCE ) ).toBe( false );
		expect( window.localStorage.getItem( GET_UNSUPPORTED_KEY + SOURCE ) ).toBeNull();

		await requestNotice( URL_OF( SOURCE ), DATA, { root: SOURCE }, {}, post );
		expect( global.fetch ).toHaveBeenCalledTimes( 1 );
		expect( post ).not.toHaveBeenCalled();
	} );

	it.each( [
		[ 'a network or CORS error', () => Promise.reject( new TypeError( 'Failed to fetch' ) ) ],
		[ 'a server error', () => Promise.resolve( jsonResponse( {}, 500 ) ) ],
		[ 'a refused origin', () => Promise.resolve( jsonResponse( {}, 403 ) ) ],
		[ 'a body that is not JSON', () => Promise.resolve( { status: 200, ok: true, json: () => Promise.reject( new SyntaxError() ) } ) ],
		[ 'a JSON list', () => Promise.resolve( jsonResponse( [] ) ) ],
		[ 'a JSON null', () => Promise.resolve( jsonResponse( null ) ) ],
	] )( 'falls back to the POST without remembering on %s', async ( _label, answer ) => {
		global.fetch.mockImplementation( answer );

		await expect( requestNotice( URL_OF( SOURCE ), DATA, { root: SOURCE }, {}, post ) ).resolves.toEqual( { from: 'post' } );

		expect( post ).toHaveBeenCalledTimes( 1 );
		expect( isGetUnsupported( SOURCE ) ).toBe( false );
	} );

	it( 'sends the POST when the GET URL would be too long', async () => {
		const data = { ...DATA, extra: { page_title: 'x'.repeat( MAX_GET_URL_LENGTH ) } };
		await requestNotice( URL_OF( SOURCE ), data, { root: SOURCE }, {}, post );
		expect( global.fetch ).not.toHaveBeenCalled();
		expect( post ).toHaveBeenCalledWith( URL_OF( SOURCE ), data, {} );
	} );

	it( 'follows rest.notice_method', async () => {
		await requestNotice( URL_OF( SOURCE ), DATA, { root: SOURCE, notice_method: 'POST' }, {}, post );
		expect( global.fetch ).not.toHaveBeenCalled();
		expect( post ).toHaveBeenCalledTimes( 1 );

		const own = `${ HERE }/wp-json/`;
		await requestNotice( URL_OF( own ), DATA, { root: own, notice_method: 'GET' }, {}, post );
		expect( global.fetch ).toHaveBeenCalledTimes( 1 );
		expect( post ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'works without localStorage', async () => {
		jest.spyOn( Storage.prototype, 'getItem' ).mockImplementation( () => {
			throw new Error( 'blocked' );
		} );
		jest.spyOn( Storage.prototype, 'setItem' ).mockImplementation( () => {
			throw new Error( 'blocked' );
		} );
		global.fetch.mockResolvedValue( jsonResponse( {}, 404 ) );

		await expect( requestNotice( URL_OF( SOURCE ), DATA, { root: SOURCE }, {}, post ) ).resolves.toEqual( { from: 'post' } );
		expect( isGetUnsupported( SOURCE ) ).toBe( false );
	} );
} );
