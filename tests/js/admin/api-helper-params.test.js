/**
 * The admin REST helper (nxdev/notificationx/core/functions.ts): query values
 * go in `params` and are encoded by the helper, and the route is checked
 * before a request is sent.
 */
jest.mock( '../../../nxdev/notificationx/hooks', () => ( { useNotificationXContext: () => ( {} ) } ) );
jest.mock( '../../../nxdev/notificationx/core/ToasterMsg', () => ( { ToastAlert: jest.fn() } ) );
jest.mock( '@wordpress/api-fetch', () => jest.fn() );

const apiFetch = require( '@wordpress/api-fetch' );
const functions = require( '../../../nxdev/notificationx/core/functions' );
const nxHelper = functions.default;
const { buildRequestPath } = functions;

const BASE = '/notificationx/v1';

// Splits a built path into its route and its decoded query.
const parse = ( path ) => {
	const at = path.indexOf( '?' );
	return {
		route: at === -1 ? path : path.slice( 0, at ),
		query: new URLSearchParams( at === -1 ? '' : path.slice( at + 1 ) ),
	};
};

const lastCall = () => apiFetch.mock.calls[ apiFetch.mock.calls.length - 1 ][ 0 ];

beforeEach( () => {
	apiFetch.mockReset();
	apiFetch.mockResolvedValue( { ok: true } );
	jest.spyOn( console, 'error' ).mockImplementation( () => {} );
} );

afterEach( () => {
	console.error.mockRestore();
} );

describe( 'buildRequestPath', () => {
	it( 'keeps a route without params unchanged', () => {
		expect( buildRequestPath( BASE, 'nx' ) ).toBe( '/notificationx/v1/nx' );
		expect( buildRequestPath( BASE, 'regenerate/12' ) ).toBe( '/notificationx/v1/regenerate/12' );
	} );

	it( 'keeps each value inside its own query parameter', () => {
		const value = 'alpha&beta=gamma#delta?epsilon';
		const { route, query } = parse( buildRequestPath( BASE, 'nx', { status: 'all', s: value, page: 2 } ) );

		expect( route ).toBe( '/notificationx/v1/nx' );
		expect( Array.from( query.keys() ).sort() ).toEqual( [ 'page', 's', 'status' ] );
		expect( query.get( 's' ) ).toBe( value );
		expect( query.get( 'status' ) ).toBe( 'all' );
		expect( query.get( 'page' ) ).toBe( '2' );
	} );

	it( 'encodes spaces, plus signs and percent signs in values', () => {
		const { query } = parse( buildRequestPath( BASE, 'nx', { s: 'one two+three%20four' } ) );
		expect( query.get( 's' ) ).toBe( 'one two+three%20four' );
	} );

	it( 'drops undefined and null values', () => {
		const { query } = parse( buildRequestPath( BASE, 'nx', { status: 'all', s: undefined, page: null } ) );
		expect( Array.from( query.keys() ) ).toEqual( [ 'status' ] );
	} );

	it.each( [
		[ { list: 'x' } ],
		[ [ 1, 2 ] ],
		[ () => 1 ],
	] )( 'refuses a value that is not a string, number or boolean: %p', ( value ) => {
		expect( () => buildRequestPath( BASE, 'nx', { s: value } ) ).toThrow();
	} );

	it.each( [
		[ 'nx?page=1' ],
		[ 'nx?' ],
		[ 'nx&page=1' ],
		[ 'nx/../settings' ],
		[ 'nx/..' ],
		[ 'nx word' ],
		[ 'nx#word' ],
		[ 'nx%2Fword' ],
		[ 'nx\\word' ],
	] )( 'refuses the path %p', ( path ) => {
		expect( () => buildRequestPath( BASE, path ) ).toThrow();
		expect( () => buildRequestPath( BASE, path, { page: 1 } ) ).toThrow();
	} );

	it( 'accepts every route the admin app uses', () => {
		[
			'nx', 'nx/12', 'builder', 'settings', 'miscellaneous', 'admin-notice-close', 'send-rating',
			'analytics/get', 'export', 'csv-upload', 'core-install', 'bulk-action/enable',
			'regenerate/12', 'reset/12', 'why-not-showing/12', 'entries/12', 'feedback-entries',
			'feedback-entries/12', 'feedback-entries/bulk-delete', 'feedback-entries/export',
		].forEach( ( route ) => {
			expect( buildRequestPath( BASE, route ) ).toBe( `${ BASE }/${ route }` );
		} );
	} );
} );

describe( 'nxHelper.get', () => {
	it( 'sends params encoded and apiFetch options as the third argument', async () => {
		const controller = new AbortController();
		await expect( nxHelper.get( 'nx', { status: 'enabled', s: 'one&two' }, { signal: controller.signal } ) ).resolves.toEqual( { ok: true } );

		expect( apiFetch ).toHaveBeenCalledTimes( 1 );
		const args = apiFetch.mock.calls[ 0 ][ 0 ];
		expect( args.method ).toBe( 'GET' );
		expect( args.signal ).toBe( controller.signal );
		const { route, query } = parse( args.path );
		expect( route ).toBe( '/notificationx/v1/nx' );
		expect( Array.from( query.keys() ).sort() ).toEqual( [ 's', 'status' ] );
		expect( query.get( 's' ) ).toBe( 'one&two' );
	} );

	it( 'does not send a refused request and resolves like a failed request', async () => {
		await expect( nxHelper.get( 'nx?page=1' ) ).resolves.toBeUndefined();
		await expect( nxHelper.get( 'nx word' ) ).resolves.toBeUndefined();
		expect( apiFetch ).not.toHaveBeenCalled();
	} );

	it( 'does not send apiFetch options given in place of params', async () => {
		const controller = new AbortController();
		await expect( nxHelper.get( 'nx', { signal: controller.signal } ) ).resolves.toBeUndefined();
		expect( apiFetch ).not.toHaveBeenCalled();
	} );

	it( 'does not let apiFetch options replace the path', async () => {
		await nxHelper.get( 'nx', {}, { path: '/other/v1/route' } );
		expect( lastCall().path ).toBe( '/notificationx/v1/nx' );

		await nxHelper.get( 'nx', {}, { url: 'http://example.org/other' } );
		expect( lastCall() ).not.toHaveProperty( 'url' );
		expect( lastCall().path ).toBe( '/notificationx/v1/nx' );
	} );
} );

describe( 'nxHelper.post and nxHelper.delete', () => {
	it( 'send the body and keep the route', async () => {
		await nxHelper.post( 'bulk-action/enable', { ids: [ 1, 2 ] } );
		expect( apiFetch.mock.calls[ 0 ][ 0 ] ).toMatchObject( { path: '/notificationx/v1/bulk-action/enable', method: 'POST', data: { ids: [ 1, 2 ] } } );

		await nxHelper.delete( 'nx/3', { nx_id: 3 } );
		expect( apiFetch.mock.calls[ 1 ][ 0 ] ).toMatchObject( { path: '/notificationx/v1/nx/3', method: 'DELETE', data: { nx_id: 3 } } );
	} );

	it( 'do not send a refused path', async () => {
		await expect( nxHelper.post( 'nx word', {} ) ).resolves.toBeUndefined();
		await expect( nxHelper.delete( 'nx word', {} ) ).resolves.toBeUndefined();
		expect( apiFetch ).not.toHaveBeenCalled();
	} );

	it( 'post still returns the error when get_error is set', async () => {
		const result = await nxHelper.post( 'nx word', {}, { get_error: true } );
		expect( result ).toBeInstanceOf( Error );
	} );

	it( 'pass apiFetch options through and keep the route', async () => {
		const controller = new AbortController();
		await nxHelper.post( 'settings', { a: 1 }, { signal: controller.signal, path: '/other/v1/route' } );
		expect( apiFetch.mock.calls[ 0 ][ 0 ] ).toMatchObject( { path: '/notificationx/v1/settings', signal: controller.signal } );

		await nxHelper.delete( 'nx/3', {}, { path: '/other/v1/route' } );
		expect( apiFetch.mock.calls[ 1 ][ 0 ].path ).toBe( '/notificationx/v1/nx/3' );
	} );
} );
