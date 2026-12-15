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

jest.mock( '../../../nxdev/notificationx/admin/Analytics/AnalyticsForDashboard', () => () => null );
jest.mock( '../../../nxdev/notificationx/admin/Analytics/Analytics', () => () => null );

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

// Exact names in assets/admin/images/help/ (case-sensitive, unlike some file systems).
const HELP_FILES = require( 'fs' ).readdirSync( require( 'path' ).join( __dirname, '../../../assets/admin/images/help' ) );
const expectShipped = ( sources ) => {
	sources.filter( ( src ) => src.includes( '/images/help/' ) ).forEach( ( src ) => {
		expect( HELP_FILES ).toContain( src.split( '/images/help/' )[ 1 ] );
	} );
};

describe( 'Floating help button', () => {
	it( 'shows its animation from the plugin folder', async () => {
		const FloatingAction = require( '../../../nxdev/notificationx/admin/Dashboard/FloatingAction' ).default;
		await render( <FloatingAction isPro={ false } /> );
		// The component's inline SVGs use `clip-path` (an existing React warning, not under
		// test). Only that warning is allowed.
		expect( console ).toHaveErrored();
		expect( console.error.mock.calls.every( ( call ) => call[ 1 ] === 'clip-path' ) ).toBe( true );
		const sources = imageSources();
		expect( sources ).toContain( `${ ADMIN }images/help/main.webp` );
		expect( sources.filter( ( src ) => REMOTE.test( src ) ) ).toEqual( [] );
		expectShipped( sources );
	} );
} );

describe( 'Dashboard', () => {
	it( 'shows the notification type previews and story images from the plugin folder', async () => {
		const NotificationTypeResource = require( '../../../nxdev/notificationx/admin/Dashboard/NotificationTypeResource' ).default;
		await render( <NotificationTypeResource props={ {} } context={ { is_pro_active: true, setRedirect: jest.fn() } } /> );
		// The component's lists have no `key` (an existing React warning, not under test).
		// Only that warning is allowed.
		expect( console ).toHaveErrored();
		expect( console.error.mock.calls.every( ( call ) => String( call[ 0 ] ).includes( 'unique "key" prop' ) ) ).toBe( true );
		const sources = imageSources();
		[ 'sales_notification', 'GDPR', 'notification_bar', 'growth_alert', 'flash_tab', 'cross_domain', 'stories-2' ].forEach( ( name ) => {
			expect( sources ).toContain( `${ ADMIN }images/help/${ name }.webp` );
		} );
		expect( sources.filter( ( src ) => REMOTE.test( src ) ) ).toEqual( [] );
		expectShipped( sources );
	} );

	it( 'shows the integrations picture from the plugin folder', async () => {
		const AnalyticsDashboard = require( '../../../nxdev/notificationx/admin/Dashboard/Analytics' ).default;
		await render( <AnalyticsDashboard props={ {} } context={ {} } /> );
		const sources = imageSources();
		expect( sources ).toContain( `${ ADMIN }images/help/integration.webp` );
		expect( sources.filter( ( src ) => REMOTE.test( src ) ) ).toEqual( [] );
		expectShipped( sources );
	} );
} );

describe( 'Help asset URLs', () => {
	it( 'have no double slash after the scheme', () => {
		const { helpAssetURL } = require( '../../../nxdev/notificationx/core/functions' );
		const url = helpAssetURL( 'main.webp' );
		expect( url ).toBe( `${ ADMIN }images/help/main.webp` );
		expect( url.replace( /^https?:\/\//, '' ) ).not.toMatch( /\/\// );
	} );
} );

describe( 'Cookie Notice scanner', () => {
	it( 'shows its scan animation from the plugin folder', () => {
		const source = require( 'fs' ).readFileSync( require( 'path' ).join( __dirname, '../../../nxdev/notificationx/fields/CookieScanner.tsx' ), 'utf8' );
		expect( source ).not.toMatch( /notificationx\.com/ );
		expect( source ).toMatch( /helpAssetURL\('Cookie-Scan\.webp'\)/ );
		expect( HELP_FILES ).toContain( 'Cookie-Scan.webp' );
	} );
} );

describe( 'Cross-Domain Notice PRO box', () => {
	it( 'shows a poster that opens the video only when clicked', () => {
		const { proFeaturePopupConfigCrossDomain } = require( '../../../nxdev/notificationx/core/constants' );
		const html = proFeaturePopupConfigCrossDomain.html;
		expect( html ).not.toMatch( /<video/ );
		expect( html ).not.toMatch( /(src|poster)=["']https?:\/\//i );
		expect( html ).toMatch( /class="nx-video-poster"/ );
		expect( html ).toMatch( /href="https:\/\/notificationx\.com\/wp-content\/uploads\/[^"]+\.mp4" target="_blank" rel="noopener noreferrer"/ );
	} );
} );
