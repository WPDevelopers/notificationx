import React from 'react';
import ReactDOM from 'react-dom';
import { act } from 'react-dom/test-utils';
import Pressbar from '../../../nxdev/notificationx/frontend/core/Pressbar';
import { NotificationProvider } from '../../../nxdev/notificationx/frontend/core/NotificationProvider';
import { BAR_FRAME_TIMEOUT, isOtherSite } from '../../../nxdev/notificationx/frontend/core/BarFrame';
import { loadAssets } from '../../../nxdev/notificationx/frontend/core/LoadAssets';

/**
 * A custom bar (block editor or Elementor) on another site shows its design in
 * a frame served by the site it was made on. Before, it showed unstyled.
 */
jest.mock( '../../../nxdev/notificationx/frontend/core/LoadAssets', () => ( { loadAssets: jest.fn( () => Promise.reject( new Error( 'CORS' ) ) ) } ) );

const URL_ = 'https://shop.example/?nx_bar=design&nx_bar_frame=1';
const ENTRY = {
	rest: { root: 'https://shop.example/wp-json/', namespace: 'notificationx/v1', omit_credentials: true },
	assets: { free: '', pro: '', common: '' },
	state: { is_pro: false },
};
let container;
let dispatch;

beforeEach( () => {
	jest.useFakeTimers();
	loadAssets.mockClear();
	window.notificationXArr = [ {} ];
	window.fetch = jest.fn( () => Promise.resolve( { ok: true, status: 200, json: () => Promise.resolve( {} ), text: () => Promise.resolve( '' ) } ) );
	dispatch = jest.fn();
	container = document.createElement( 'div' );
	document.body.appendChild( container );
} );

afterEach( () => {
	act( () => {
		ReactDOM.unmountComponentAtNode( container );
	} );
	container.remove();
	document.querySelectorAll( '[id^="nx-bar-"]' ).forEach( ( el ) => el.remove() );
	document.body.className = '';
	window.location.hash = '';
	delete window.notificationXArr;
	delete window.fetch;
	jest.useRealTimers();
} );

const render = ( settings ) => {
	act( () => {
		ReactDOM.render(
			<NotificationProvider value={ ENTRY }>
				<Pressbar
					position="top"
					nxBar={ { id: 'u', config: { nx_id: 12, source: 'press_bar', type: 'notification_bar', themes: 'press_bar_theme-one', enable_analytics: true, bar_frame_url: URL_, ...settings }, data: '<p class="qa">Design</p>' } }
					dispatch={ dispatch }
				/>
			</NotificationProvider>,
			container
		);
	} );
};
const bar = () => document.getElementById( 'nx-bar-12' );
const frame = () => bar().querySelector( 'iframe' );
const tick = async ( ms ) => {
	await act( async () => {
		jest.advanceTimersByTime( ms );
		await Promise.resolve();
	} );
};
const say = ( data, source = frame().contentWindow ) => {
	act( () => {
		window.dispatchEvent( new MessageEvent( 'message', { data: { type: 'nx-bar-frame', ...data }, source } ) );
	} );
};
const ELEMENTOR = { elementor_id: 87 };
const BLOCKS = { is_gutenberg: true, gutenberg_id: 90 };

describe.each( [ [ 'Elementor', ELEMENTOR ], [ 'block editor', BLOCKS ] ] )( '%s bar on another site', ( name, settings ) => {
	it( 'stays hidden until the frame is ready, then has its height', () => {
		render( settings );
		expect( frame().getAttribute( 'src' ) ).toBe( URL_ );
		expect( frame().title ).toBe( 'Notification Bar' );
		expect( bar().querySelector( '.qa' ) ).toBeNull();
		expect( bar().style.visibility ).toBe( 'hidden' );
		say( { height: 40, ready: false } );
		expect( bar().style.visibility ).toBe( 'hidden' );
		say( { height: 63.5, ready: true } );
		expect( bar().style.visibility ).toBe( '' );
		expect( frame().style.height ).toBe( '63.5px' );
		expect( loadAssets ).not.toHaveBeenCalled();
	} );

	it.each( [
		[ 'is empty', () => say( { height: 0, ready: true } ) ],
		[ 'never answers', () => tick( BAR_FRAME_TIMEOUT ) ],
		[ 'is refused', async () => {
			act( () => {
				frame().dispatchEvent( new Event( 'load' ) );
			} );
			await tick( 1000 );
		} ],
	] )( 'shows the design itself when the frame %s', async ( when, fail ) => {
		render( settings );
		await fail();
		await tick( 0 );
		await tick( 0 );
		expect( frame() ).toBeNull();
		expect( bar().querySelector( '.qa' ) ).not.toBeNull();
		expect( bar().style.visibility ).toBe( '' );
	} );
} );

it( 'ignores messages from anything but its own frame, and limits the height', () => {
	render( ELEMENTOR );
	say( { height: 50, ready: true }, window );
	expect( bar().style.visibility ).toBe( 'hidden' );
	say( { height: 90000, ready: true } );
	expect( frame().style.height ).toBe( '2000px' );
} );

it( 'keeps the frame when a slow page answers after its load event', async () => {
	render( ELEMENTOR );
	say( { height: 50, ready: true } );
	act( () => {
		frame().dispatchEvent( new Event( 'load' ) );
	} );
	await tick( BAR_FRAME_TIMEOUT );
	expect( frame() ).not.toBeNull();
} );

it( 'counts link clicks of an Elementor design only', () => {
	render( ELEMENTOR );
	say( { click: true, accept: false, hash: '' } );
	expect( window.fetch ).toHaveBeenCalledTimes( 1 );
	expect( window.fetch.mock.calls[ 0 ][ 0 ] ).toContain( 'analytics' );
	act( () => {
		ReactDOM.unmountComponentAtNode( container );
	} );
	render( BLOCKS );
	say( { click: true, accept: false, hash: '' } );
	expect( window.fetch ).toHaveBeenCalledTimes( 1 );
} );

it( 'follows a section link on this page', () => {
	render( BLOCKS );
	say( { click: true, hash: '#pricing' } );
	expect( window.location.hash ).toBe( '#pricing' );
	say( { click: true, hash: 'https://evil.example/' } );
	expect( window.location.hash ).toBe( '#pricing' );
} );

it( 'uses no frame on the site itself', () => {
	document.body.classList.add( 'nx-bar-assets-90' );
	render( BLOCKS );
	expect( frame() ).toBeNull();
	act( () => {
		ReactDOM.unmountComponentAtNode( container );
	} );
	render( { ...ELEMENTOR, bar_frame_url: undefined } );
	expect( frame() ).toBeNull();
	expect( bar().querySelector( '.qa' ) ).not.toBeNull();
} );

describe( 'isOtherSite', () => {
	const here = window.location.host;
	afterEach( () => {
		delete window.notificationxPublic;
	} );
	it( 'compares hosts, without www', () => {
		expect( isOtherSite( { rest: { root: 'https://shop.example/wp-json/' } } ) ).toBe( true );
		expect( isOtherSite( { cross: true, rest: { root: `http://${ here }/wp-json/` } } ) ).toBe( false );
		expect( isOtherSite( { cross: true, rest: { root: `http://www.${ here }/wp-json/` } } ) ).toBe( false );
		expect( isOtherSite( {} ) ).toBe( false );
	} );
	it( "is false for the site's own notifications on a mapped domain", () => {
		window.notificationxPublic = {};
		expect( isOtherSite( { rest: { root: 'https://shop.example/wp-json/' } } ) ).toBe( false );
		expect( isOtherSite( { cross: true, rest: { root: 'https://shop.example/wp-json/' } } ) ).toBe( true );
	} );
} );
