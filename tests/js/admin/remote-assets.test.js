/**
 * #242 G-14: admin help images come from the plugin (assets/admin/images/help/),
 * not from notificationx.com.
 */
import React from 'react';
import ReactDOM from 'react-dom';
import { act } from 'react-dom/test-utils';
import { MemoryRouter } from 'react-router-dom';

const ADMIN = 'https://site.test/wp-content/plugins/notificationx/assets/admin/';
jest.mock( '../../../nxdev/notificationx/hooks', () => ( {
	useNotificationXContext: () => ( { assets: { admin: 'https://site.test/wp-content/plugins/notificationx/assets/admin/', public: '' } } ),
} ) );

const REMOTE = /notificationx\.com\/wp-content\/uploads/;
let container;

beforeEach( () => {
	container = document.createElement( 'div' );
	document.body.appendChild( container );
} );

afterEach( () => {
	ReactDOM.unmountComponentAtNode( container );
	container.remove();
} );

const render = async ( element ) => {
	await act( async () => {
		ReactDOM.render( <MemoryRouter initialEntries={ [ '/admin.php?page=nx-dashboard' ] }>{ element }</MemoryRouter>, container );
	} );
};

const imageSources = () => [ ...container.querySelectorAll( 'img' ) ].map( ( img ) => img.getAttribute( 'src' ) );

describe( 'Floating help button', () => {
	it( 'shows its animation from the plugin folder', async () => {
		const FloatingAction = require( '../../../nxdev/notificationx/admin/Dashboard/FloatingAction' ).default;
		await render( <FloatingAction isPro={ false } /> );
		// The component's inline SVGs use `clip-path` (an existing React warning, not under test).
		expect( console ).toHaveErrored();
		const sources = imageSources();
		expect( sources ).toContain( `${ ADMIN }/images/help/main.webp` );
		expect( sources.filter( ( src ) => REMOTE.test( src ) ) ).toEqual( [] );
	} );
} );
