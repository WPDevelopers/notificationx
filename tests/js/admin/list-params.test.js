/**
 * The notification list (nxdev/notificationx/admin/NotificationXItems.tsx):
 * values read from the page address are checked (listParams.ts) and sent
 * through the REST helper as params; list links are built encoded.
 */
import React from 'react';
import ReactDOM from 'react-dom';
import { act } from 'react-dom/test-utils';
import { MemoryRouter } from 'react-router-dom';
import {
	toListStatus,
	toPositiveInt,
	toListPage,
	toListPerPage,
	toSearchText,
	listLinkSearch,
	MAX_PER_PAGE,
	MAX_PAGE,
	MAX_SEARCH_LENGTH,
} from '../../../nxdev/notificationx/admin/listParams';

const mockGet = jest.fn();
jest.mock( '../../../nxdev/notificationx/core/functions', () => ( {
	__esModule: true,
	default: {
		get: ( ...args ) => mockGet( ...args ),
		useQuery: ( search ) => new URLSearchParams( search ),
		filtered: ( posts ) => posts,
	},
	assetsURL: () => '',
} ) );
const mockSetRedirect = jest.fn();
jest.mock( '../../../nxdev/notificationx/hooks', () => ( {
	useNotificationXContext: () => ( { setRedirect: mockSetRedirect } ),
} ) );
jest.mock( '../../../nxdev/notificationx/admin/NotificationXInner', () => () => null );
jest.mock( '../../../nxdev/notificationx/admin/NotificationXItemsMenu', () => () => null );
jest.mock( '../../../nxdev/notificationx/components', () => ( {
	WrapperWithLoader: ( { children } ) => children,
} ) );
jest.mock( '@wordpress/components', () => ( { SelectControl: () => null } ) );
jest.mock( 'quickbuilder', () => ( { isArray: Array.isArray } ) );
jest.mock( 'rc-pagination', () => () => null );
jest.mock( 'rc-pagination/es/locale/en_US', () => ( {} ) );

const { NotificationXItems } = require( '../../../nxdev/notificationx/admin/NotificationXItems' );
const NavLink = require( '../../../nxdev/notificationx/components/NavLink' ).default;

const queryOf = ( search ) => new URLSearchParams( search.replace( /^\?/, '' ) );

describe( 'toListStatus', () => {
	it.each( [ 'all', 'enabled', 'disabled' ] )( 'keeps %p', ( status ) => {
		expect( toListStatus( status ) ).toBe( status );
	} );

	it.each( [ [ '' ], [ 'archived' ], [ 'Enabled' ], [ ' all' ], [ null ], [ undefined ], [ 1 ], [ [ 'all' ] ] ] )(
		'falls back to all for %p',
		( value ) => {
			expect( toListStatus( value ) ).toBe( 'all' );
		}
	);
} );

describe( 'toPositiveInt and the list limits', () => {
	it.each( [
		[ 1, 1 ],
		[ '3', 3 ],
		[ ' 7 ', 7 ],
		[ 250, 250 ],
	] )( 'keeps %p', ( value, expected ) => {
		expect( toPositiveInt( value, 9 ) ).toBe( expected );
	} );

	it.each( [ [ 0 ], [ -2 ], [ 1.5 ], [ '1.5' ], [ '' ], [ 'abc' ], [ '2abc' ], [ '-1' ], [ NaN ], [ Infinity ], [ null ], [ undefined ], [ {} ] ] )(
		'uses the fallback for %p',
		( value ) => {
			expect( toPositiveInt( value, 9 ) ).toBe( 9 );
		}
	);

	it( 'caps at the maximum', () => {
		expect( toPositiveInt( 500, 9, 200 ) ).toBe( 200 );
		expect( toListPage( String( MAX_PAGE + 5 ) ) ).toBe( MAX_PAGE );
		expect( toListPage( '9'.repeat( 40 ) ) ).toBe( MAX_PAGE );
		expect( toListPerPage( '0000000000000000050' ) ).toBe( 50 );
		expect( toListPerPage( '1000' ) ).toBe( MAX_PER_PAGE );
		expect( toListPage( MAX_PAGE + 5 ) ).toBe( MAX_PAGE );
	} );

	it( 'returns any fallback given, for ids that may be missing', () => {
		expect( toPositiveInt( '12', null ) ).toBe( 12 );
		expect( toPositiveInt( 12, null ) ).toBe( 12 );
		expect( toPositiveInt( 'abc', null ) ).toBeNull();
		expect( toPositiveInt( '12abc', null ) ).toBeNull();
		expect( toPositiveInt( '', undefined ) ).toBeUndefined();
		expect( toPositiveInt( undefined, undefined ) ).toBeUndefined();
	} );

	it( 'uses the list defaults', () => {
		expect( toListPage( 'x' ) ).toBe( 1 );
		expect( toListPerPage( 'x' ) ).toBe( 20 );
		expect( toListPerPage( '50' ) ).toBe( 50 );
	} );
} );

describe( 'toSearchText', () => {
	it( 'keeps ordinary text, spaces and punctuation', () => {
		expect( toSearchText( 'Order #12 & more' ) ).toBe( 'Order #12 & more' );
	} );

	it( 'drops control characters and caps the length, keeping the start', () => {
		expect( toSearchText( 'one\u0000two\nthree\tfour' ) ).toBe( 'onetwothreefour' );
		const long = 'b' + 'a'.repeat( MAX_SEARCH_LENGTH + 20 );
		expect( toSearchText( long ) ).toBe( long.slice( 0, MAX_SEARCH_LENGTH ) );
	} );

	it( 'never cuts a character in half', () => {
		const text = toSearchText( 'a'.repeat( MAX_SEARCH_LENGTH - 1 ) + '\u{1F600}\u{1F600}' );
		expect( Array.from( text ) ).toHaveLength( MAX_SEARCH_LENGTH );
		expect( text.endsWith( '\u{1F600}' ) ).toBe( true );
		expect( () => encodeURIComponent( text ) ).not.toThrow();
	} );

	it( 'drops unpaired surrogates', () => {
		expect( toSearchText( 'one\uD83Dtwo\uDE00' ) ).toBe( 'onetwo' );
		expect( () => encodeURIComponent( toSearchText( '\uDE00x\uD83D' ) ) ).not.toThrow();
		expect( toSearchText( '\uDE00\uDE00a\uD83D\uD83Db' ) ).toBe( 'ab' );
		expect( toSearchText( 'a\u{1F600}b' ) ).toBe( 'a\u{1F600}b' );
	} );

	it( 'returns an empty string for non-text values', () => {
		expect( toSearchText( null ) ).toBe( '' );
		expect( toSearchText( undefined ) ).toBe( '' );
		expect( toSearchText( {} ) ).toBe( '' );
		expect( toSearchText( 12 ) ).toBe( '12' );
	} );
} );

describe( 'listLinkSearch', () => {
	it( 'reads back as the same values', () => {
		const query = queryOf( listLinkSearch( { status: 'enabled', perPage: 50, current: 3, s: 'one & two = three' } ) );
		expect( Array.from( query.keys() ) ).toEqual( [ 'page', 'status', 'per-page', 'p', 's' ] );
		expect( query.get( 'page' ) ).toBe( 'nx-admin' );
		expect( query.get( 'status' ) ).toBe( 'enabled' );
		expect( query.get( 'per-page' ) ).toBe( '50' );
		expect( query.get( 'p' ) ).toBe( '3' );
		expect( query.get( 's' ) ).toBe( 'one & two = three' );
	} );

	it( 'uses the defaults for missing or unexpected values', () => {
		const query = queryOf( listLinkSearch( { status: 'archived', perPage: 'x', current: 0 } ) );
		expect( query.get( 'status' ) ).toBe( 'all' );
		expect( query.get( 'per-page' ) ).toBe( '20' );
		expect( query.get( 'p' ) ).toBe( '1' );
		expect( query.get( 's' ) ).toBe( '' );
	} );
} );

describe( 'components', () => {
	let container;

	beforeEach( () => {
		mockGet.mockReset();
		mockGet.mockResolvedValue( { posts: [ { nx_id: 1 } ], total: 1, enabled: 1, disabled: 0 } );
		container = document.createElement( 'div' );
		document.body.appendChild( container );
	} );

	afterEach( () => {
		ReactDOM.unmountComponentAtNode( container );
		container.remove();
	} );

	const renderAt = async ( search, element ) => {
		await act( async () => {
			ReactDOM.render( <MemoryRouter initialEntries={ [ `/admin.php${ search }` ] }>{ element }</MemoryRouter>, container );
		} );
	};

	const lastListRequest = () => {
		const calls = mockGet.mock.calls.filter( ( call ) => call[ 0 ] === 'nx' );
		return calls[ calls.length - 1 ];
	};

	it( 'NavLink writes an encoded link', async () => {
		await renderAt( '', <NavLink status="disabled" perPage={ 10 } current={ 2 } s="one & two">2</NavLink> );
		const href = container.querySelector( 'a' ).getAttribute( 'href' );
		const query = queryOf( href.slice( href.indexOf( '?' ) ) );
		expect( query.get( 'status' ) ).toBe( 'disabled' );
		expect( query.get( 'per-page' ) ).toBe( '10' );
		expect( query.get( 'p' ) ).toBe( '2' );
		expect( query.get( 's' ) ).toBe( 'one & two' );
	} );

	it( 'the list sends its values as params', async () => {
		await renderAt( '?page=nx-admin&status=enabled&per-page=50&p=2&s=' + encodeURIComponent( 'one & two' ), <NotificationXItems /> );

		const [ route, params, args ] = lastListRequest();
		expect( route ).toBe( 'nx' );
		expect( params ).toEqual( { status: 'enabled', page: 2, per_page: 50, s: 'one & two' } );
		expect( args ).toHaveProperty( 'signal' );
	} );

	it( 'the list falls back to defaults for unexpected values', async () => {
		await renderAt( '?page=nx-admin&status=archived&per-page=5000&p=abc', <NotificationXItems /> );

		const [ , params ] = lastListRequest();
		expect( params ).toEqual( { status: 'all', page: 1, per_page: MAX_PER_PAGE, s: '' } );
	} );

	it( 'the list never sends a page or per_page below 1', async () => {
		await renderAt( '?page=nx-admin&per-page=50&p=-3', <NotificationXItems /> );
		const [ , params ] = lastListRequest();
		expect( params.per_page ).toBe( 50 );
		expect( params.page ).toBe( 1 );

		mockGet.mockClear();
		ReactDOM.unmountComponentAtNode( container );
		await renderAt( '?page=nx-admin&per-page=0&p=4', <NotificationXItems /> );
		const calls = mockGet.mock.calls.filter( ( call ) => call[ 0 ] === 'nx' );
		expect( calls.length ).toBeGreaterThan( 0 );
		calls.forEach( ( [ , sent ] ) => {
			expect( sent.page ).toBeGreaterThanOrEqual( 1 );
			expect( sent.per_page ).toBeGreaterThanOrEqual( 1 );
		} );
		expect( lastListRequest()[ 1 ] ).toMatchObject( { page: 4, per_page: 20 } );
	} );

	it( 'the list sends a long search capped and writes the capped text to the page address', async () => {
		mockSetRedirect.mockClear();
		const long = 'c'.repeat( MAX_SEARCH_LENGTH + 30 );
		await renderAt( '?page=nx-admin&s=' + long, <NotificationXItems /> );

		expect( lastListRequest()[ 1 ].s ).toBe( long.slice( 0, MAX_SEARCH_LENGTH ) );
		const redirect = mockSetRedirect.mock.calls[ mockSetRedirect.mock.calls.length - 1 ][ 0 ];
		expect( redirect ).toMatchObject( { page: 'nx-admin', status: 'all', s: long.slice( 0, MAX_SEARCH_LENGTH ) } );
	} );
} );
