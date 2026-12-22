/**
 * Front-end requests carry the page's signed notification IDs (`rest.nx_token`)
 * as the `nx_token` query parameter, so the `notice` route can serve
 * notifications with page or login rules. Every front-end request URL is built
 * by nxHelper.getPath().
 */
import nxHelper from '../../../nxdev/notificationx/frontend/core/functions';

const rest = { root: 'https://example.test/wp-json/', namespace: 'notificationx/v1' };

describe( 'getPath: nx_token', () => {
	it( 'adds the page token to the request URL', () => {
		const url = new URL( nxHelper.getPath( { ...rest, nx_token: 'abc.def' }, 'analytics/' ) );

		expect( url.pathname ).toBe( '/wp-json/notificationx/v1/analytics/' );
		expect( url.searchParams.get( 'nx_token' ) ).toBe( 'abc.def' );
		expect( url.searchParams.get( 'frontend' ) ).toBe( 'true' );
	} );

	it( 'keeps the other query parameters', () => {
		const url = new URL( nxHelper.getPath( { ...rest, nx_token: 'abc.def' }, 'notice/', { lang: 'en' } ) );

		expect( url.searchParams.get( 'lang' ) ).toBe( 'en' );
		expect( url.searchParams.get( 'nx_token' ) ).toBe( 'abc.def' );
	} );

	it( 'adds nothing when the page has no token', () => {
		const url = new URL( nxHelper.getPath( rest, 'analytics/' ) );

		expect( url.searchParams.has( 'nx_token' ) ).toBe( false );
		expect( url.searchParams.get( 'frontend' ) ).toBe( 'true' );
	} );
} );
