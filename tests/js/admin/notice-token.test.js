/**
 * Cross Domain Notice copy actions (row and bulk) ask the `notice-token` route
 * for a signed list of exactly their IDs and put it in `rest.nx_token`.
 */
jest.mock( '../../../nxdev/notificationx/hooks', () => ( { useNotificationXContext: () => ( {} ) } ) );
jest.mock( '../../../nxdev/notificationx/core/ToasterMsg', () => ( { ToastAlert: jest.fn() } ) );
jest.mock( '@wordpress/api-fetch', () => jest.fn() );

const apiFetch = require( '@wordpress/api-fetch' );
const { fetchNoticeToken, withNoticeToken } = require( '../../../nxdev/notificationx/admin/noticeToken' );

describe( 'fetchNoticeToken', () => {
	beforeEach( () => {
		apiFetch.mockReset();
		jest.spyOn( console, 'error' ).mockImplementation( () => {} );
	} );

	afterEach( () => {
		console.error.mockRestore();
	} );

	it( 'asks for exactly the given IDs', async () => {
		apiFetch.mockResolvedValue( { token: 'abc.def' } );

		await expect( fetchNoticeToken( [ 5, 9 ] ) ).resolves.toBe( 'abc.def' );
		expect( apiFetch ).toHaveBeenCalledTimes( 1 );
		const call = apiFetch.mock.calls[ 0 ][ 0 ];
		expect( call.method ).toBe( 'POST' );
		expect( call.path ).toBe( '/notificationx/v1/notice-token' );
		expect( call.data ).toEqual( { ids: [ 5, 9 ] } );
	} );

	it( 'gives an empty token when the request fails or there are no IDs', async () => {
		apiFetch.mockRejectedValue( { code: 'rest_forbidden' } );
		await expect( fetchNoticeToken( [ 5 ] ) ).resolves.toBe( '' );

		apiFetch.mockResolvedValue( { something: 'else' } );
		await expect( fetchNoticeToken( [ 5 ] ) ).resolves.toBe( '' );

		apiFetch.mockReset();
		await expect( fetchNoticeToken( [] ) ).resolves.toBe( '' );
		expect( apiFetch ).not.toHaveBeenCalled();
	} );
} );

describe( 'withNoticeToken', () => {
	const data = { rest: { root: 'https://example.test/wp-json/', namespace: 'notificationx/v1' }, active: [ 5 ] };

	it( 'puts the token in rest.nx_token and keeps the rest', () => {
		const out = withNoticeToken( data, 'abc.def' );

		expect( out.rest ).toEqual( { ...data.rest, nx_token: 'abc.def' } );
		expect( out.active ).toEqual( [ 5 ] );
		expect( data.rest.nx_token ).toBeUndefined();
	} );

	it( 'leaves the data alone without a token', () => {
		expect( withNoticeToken( data, '' ) ).toBe( data );
	} );
} );
