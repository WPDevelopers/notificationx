/**
 * Design tab: an Elementor bar's real design (BarDesignFrame), in the PREVIEW
 * pane (PressbarAdminPreview) and the THEMES > Custom card (NxBarPresets).
 * Everything that is not an Elementor bar renders as before.
 */
import React from 'react';
import ReactDOM from 'react-dom';
import { act } from 'react-dom/test-utils';

jest.mock( 'quickbuilder', () => ( { useBuilderContext: () => mockBuilder } ) );
jest.mock( '../../../nxdev/notificationx/hooks', () => ( { useNotificationXContext: () => mockContext } ) );
jest.mock( '../../../nxdev/notificationx/icons/responsive/desktop.svg', () => ( { ReactComponent: () => null } ) );
jest.mock( '../../../nxdev/notificationx/icons/responsive/tablet.svg', () => ( { ReactComponent: () => null } ) );
jest.mock( '../../../nxdev/notificationx/icons/responsive/mobile.svg', () => ( { ReactComponent: () => null } ) );

// eslint-disable-next-line import/first
import NxBarPresets from '../../../nxdev/notificationx/fields/NxBarPresets';
// eslint-disable-next-line import/first
import PressbarAdminPreview from '../../../nxdev/notificationx/fields/helpers/PressbarAdminPreview';
// eslint-disable-next-line import/first
import BarDesignFrame, {
	clampHeight,
	fitScale,
	homeUrl,
	LOAD_GRACE,
	MAX_HEIGHT,
	MIN_HEIGHT,
	POST_DELAY,
	READY_TIMEOUT,
	SANDBOX,
	VIEWPORT_WIDTHS,
} from '../../../nxdev/notificationx/fields/helpers/BarDesignFrame';

let mockBuilder;
let mockContext;
let container;
let submitted;

const HOME = 'http://shop.test/';
const ADMIN = 'http://shop.test/wp-content/plugins/notificationx/assets/admin/';
const PICTURE = `${ ADMIN }/images/extensions/themes/bar-elementor/theme-one.jpg`;
const elementorBar = ( extra = {} ) => ( {
	source: 'press_bar',
	type: 'notification_bar',
	nx_id: 7,
	is_elementor: true,
	elementor_id: 42,
	elementor_bar_theme: 'theme-one',
	...extra,
} );

beforeEach( () => {
	jest.useFakeTimers();
	window.notificationxTabs = { preview_nonce: 'n0nce' };
	mockContext = { assets: { admin: ADMIN, home: HOME } };
	mockBuilder = { values: elementorBar() };
	submitted = [];
	jest.spyOn( HTMLFormElement.prototype, 'submit' ).mockImplementation( function () {
		submitted.push( {
			action: this.getAttribute( 'action' ),
			method: this.getAttribute( 'method' ),
			target: this.target,
			fields: Object.fromEntries( Array.from( this.elements ).map( ( el ) => [ el.name, el.value ] ) ),
			frameNamed: !! document.querySelector( `iframe[name="${ this.target }"]` ),
		} );
	} );
	container = document.createElement( 'div' );
	document.body.appendChild( container );
} );

afterEach( () => {
	act( () => {
		ReactDOM.unmountComponentAtNode( container );
	} );
	container.remove();
	jest.restoreAllMocks();
	jest.useRealTimers();
	delete window.notificationxTabs;
} );

const renderOnly = ( element ) => act( () => {
	ReactDOM.render( element, container );
} );
/** Render, then let the frame stay long enough to send its request. */
const render = ( element ) => {
	renderOnly( element );
	act( () => {
		jest.advanceTimersByTime( POST_DELAY );
	} );
};
const frame = () => container.querySelector( 'iframe' );
const picture = () => container.querySelector( 'img' );
const space = () => container.querySelector( '.nx-bar-design-frame__space' );

/** A message as the preview page sends it (source and origin set). */
const message = ( data, { origin = 'http://shop.test', source } = {} ) => {
	const event = new Event( 'message' );
	Object.defineProperties( event, {
		data: { value: data },
		origin: { value: origin },
		source: { value: source === undefined ? frame().contentWindow : source },
	} );
	act( () => {
		window.dispatchEvent( event );
	} );
};
const ready = ( height = 60 ) => message( { type: 'nx-bar-design-preview', height, ready: true } );

const pane = ( values ) => (
	<PressbarAdminPreview position="top" nxBar={ { config: values, data: '' } } dispatch="frontendContext.dispatch" />
);

describe( 'THEMES > Custom card', () => {
	test( 'posts the design id and the preview nonce into its own frame, showing the picture meanwhile', () => {
		render( <NxBarPresets /> );
		expect( submitted ).toEqual( [
			{
				action: HOME,
				method: 'post',
				target: frame().name,
				fields: { 'nx-bar-design-preview': '42', 'nx-preview-nonce': 'n0nce' },
				frameNamed: true,
			},
		] );
		expect( frame().getAttribute( 'title' ) ).toBe( 'Preview' );
		expect( frame().style.visibility ).toBe( 'hidden' );
		expect( frame().style.width ).toBe( `${ VIEWPORT_WIDTHS.desktop }px` );
		expect( picture().getAttribute( 'src' ) ).toBe( PICTURE );
		expect( space().style.height ).toBe( '0px' );
	} );

	test( 'shows the design once the page is ready, at its height', () => {
		render( <NxBarPresets /> );
		message( { type: 'nx-bar-design-preview', height: 72, ready: false } );
		expect( picture() ).not.toBeNull();
		ready( 72 );
		expect( picture() ).toBeNull();
		expect( frame().style.visibility ).toBe( 'visible' );
		expect( frame().style.height ).toBe( '72px' );
		expect( space().style.height ).toBe( '72px' );
		expect( container.querySelector( '.nx-bar-design-frame--ready' ) ).not.toBeNull();

		// Later height changes follow.
		message( { type: 'nx-bar-design-preview', height: 90, ready: true } );
		expect( space().style.height ).toBe( '90px' );
	} );

	test( 'keeps a reported height within bounds', () => {
		render( <NxBarPresets /> );
		ready( 5000 );
		expect( frame().style.height ).toBe( `${ MAX_HEIGHT }px` );
		ready( 3 );
		expect( frame().style.height ).toBe( `${ MIN_HEIGHT }px` );
	} );

	test( 'lays the page out at a device width and scales it down to the space', () => {
		jest.spyOn( HTMLElement.prototype, 'clientWidth', 'get' ).mockImplementation( function () {
			return this.classList.contains( 'nx-bar-design-frame__space' ) ? 640 : 0;
		} );
		render( pane( elementorBar() ) );
		ready( 60 );
		expect( frame().style.width ).toBe( '1280px' );
		expect( frame().style.transform ).toBe( 'scale(0.5)' );
		expect( frame().style.left ).toBe( '0px' );
		expect( space().style.height ).toBe( '30px' );

		// A phone layout fits: not scaled, centred.
		const phone = container.querySelectorAll( '.nx-admin-modal-preview-button' )[ 2 ];
		act( () => {
			phone.dispatchEvent( new MouseEvent( 'click', { bubbles: true } ) );
		} );
		expect( frame().style.width ).toBe( '375px' );
		expect( frame().style.transform ).toBe( '' );
		expect( frame().style.left ).toBe( '133px' );
		expect( space().style.height ).toBe( '60px' );
	} );

	test( 'the frame is sandboxed: no top navigation, popups or forms', () => {
		render( <NxBarPresets /> );
		expect( SANDBOX ).toBe( 'allow-scripts allow-same-origin' );
		expect( frame().getAttribute( 'sandbox' ) ).toBe( SANDBOX );
	} );

	test( 'sends nothing until the frame is on screen', () => {
		const observers = [];
		window.IntersectionObserver = class {
			constructor( callback ) {
				this.callback = callback;
				this.disconnected = false;
				observers.push( this );
			}
			observe( el ) {
				this.el = el;
			}
			disconnect() {
				this.disconnected = true;
			}
		};
		try {
			render( <NxBarPresets /> );
			act( () => {
				jest.advanceTimersByTime( READY_TIMEOUT );
			} );
			expect( submitted ).toEqual( [] );
			expect( picture().getAttribute( 'src' ) ).toBe( PICTURE );
			expect( observers ).toHaveLength( 1 );
			expect( observers[ 0 ].el.classList.contains( 'nx-bar-design-frame' ) ).toBe( true );

			act( () => {
				observers[ 0 ].callback( [ { isIntersecting: false } ] );
				jest.advanceTimersByTime( POST_DELAY );
			} );
			expect( submitted ).toEqual( [] );

			act( () => {
				observers[ 0 ].callback( [ { isIntersecting: true } ] );
			} );
			act( () => {
				jest.advanceTimersByTime( POST_DELAY );
			} );
			expect( submitted ).toHaveLength( 1 );
			expect( observers[ 0 ].disconnected ).toBe( true );
		} finally {
			delete window.IntersectionObserver;
		}
	} );

	test( 'a frame that is mounted again right away sends one request', () => {
		renderOnly( <NxBarPresets /> );
		act( () => {
			jest.advanceTimersByTime( POST_DELAY - 1 );
		} );
		act( () => {
			ReactDOM.unmountComponentAtNode( container );
		} );
		render( <NxBarPresets /> );
		act( () => {
			jest.advanceTimersByTime( POST_DELAY );
		} );
		expect( submitted ).toHaveLength( 1 );
	} );

	test( 'after a failure, a new design posts into its own frame again', () => {
		render( <NxBarPresets /> );
		act( () => {
			jest.advanceTimersByTime( READY_TIMEOUT );
		} );
		expect( frame() ).toBeNull();
		mockBuilder = { values: elementorBar( { elementor_id: 43 } ) };
		render( <NxBarPresets /> );
		expect( submitted ).toHaveLength( 2 );
		expect( submitted[ 1 ].fields[ 'nx-bar-design-preview' ] ).toBe( '43' );
		expect( submitted[ 1 ].frameNamed ).toBe( true );
		ready( 60 );
		expect( picture() ).toBeNull();
	} );

	test( 'ignores a ready message that comes before its request is sent', () => {
		renderOnly( <NxBarPresets /> );
		ready( 60 );
		expect( picture() ).not.toBeNull();
		act( () => {
			jest.advanceTimersByTime( POST_DELAY );
		} );
		expect( submitted ).toHaveLength( 1 );
		expect( frame().style.visibility ).toBe( 'hidden' );
		ready( 60 );
		expect( picture() ).toBeNull();
	} );

	test( 'posts to the frame even if its page renamed the window', () => {
		render( <NxBarPresets /> );
		const name = frame().name;
		frame().contentWindow.name = 'renamed-by-the-page';
		mockBuilder = { values: elementorBar( { elementor_id: 43 } ) };
		render( <NxBarPresets /> );
		expect( submitted ).toHaveLength( 2 );
		expect( frame().contentWindow.name ).toBe( name );
		expect( submitted[ 1 ].target ).toBe( name );
	} );

	test( 'ignores messages from other windows, origins or types', () => {
		render( <NxBarPresets /> );
		message( { type: 'nx-bar-design-preview', height: 60, ready: true }, { origin: 'http://evil.test' } );
		message( { type: 'nx-bar-design-preview', height: 60, ready: true }, { source: window } );
		message( { type: 'other', height: 60, ready: true } );
		message( 'nx-bar-design-preview' );
		message( { type: 'nx-bar-design-preview', height: 'tall', ready: true } );
		message( { type: 'nx-bar-design-preview', height: 60, ready: 'yes' } );
		expect( picture() ).not.toBeNull();
		expect( frame().style.visibility ).toBe( 'hidden' );
	} );

	test( 'keeps the picture when the page is not ready in time', () => {
		render( <NxBarPresets /> );
		act( () => {
			jest.advanceTimersByTime( READY_TIMEOUT - 1 );
		} );
		expect( frame() ).not.toBeNull();
		act( () => {
			jest.advanceTimersByTime( 1 );
		} );
		expect( frame() ).toBeNull();
		expect( picture().getAttribute( 'src' ) ).toBe( PICTURE );
	} );

	test( 'keeps the picture soon after an answer that is not the preview page (an error page)', () => {
		render( <NxBarPresets /> );
		const answer = frame();
		// The frame's first, empty document: not the answer.
		act( () => {
			answer.dispatchEvent( new Event( 'load' ) );
			jest.advanceTimersByTime( LOAD_GRACE );
		} );
		expect( frame() ).not.toBeNull();

		// The answer loaded (another document), without a ready message.
		Object.defineProperty( answer, 'contentWindow', { configurable: true, value: { location: { href: 'http://shop.test/' } } } );
		act( () => {
			answer.dispatchEvent( new Event( 'load' ) );
			jest.advanceTimersByTime( LOAD_GRACE );
		} );
		expect( frame() ).toBeNull();
		expect( picture().getAttribute( 'src' ) ).toBe( PICTURE );
	} );

	test( 'a page on another origin that is ready within the grace period stays', () => {
		render( <NxBarPresets /> );
		const answer = frame();
		// Another origin: reading the frame's address throws.
		const otherWindow = { get location() { throw new Error( 'cross-origin' ); } };
		Object.defineProperty( answer, 'contentWindow', { configurable: true, value: otherWindow } );
		act( () => {
			answer.dispatchEvent( new Event( 'load' ) );
			jest.advanceTimersByTime( LOAD_GRACE - 1 );
		} );
		message( { type: 'nx-bar-design-preview', height: 60, ready: true }, { source: otherWindow } );
		act( () => {
			jest.advanceTimersByTime( READY_TIMEOUT );
		} );
		expect( picture() ).toBeNull();
		expect( frame().style.visibility ).toBe( 'visible' );
	} );

	test.each( [
		[ 'no nonce', () => {
			window.notificationxTabs = {};
		} ],
		[ 'no home URL', () => {
			mockContext = { assets: { admin: ADMIN } };
		} ],
		[ 'a home URL that is not http(s)', () => {
			mockContext = { assets: { admin: ADMIN, home: 'javascript:alert(1)' } };
		} ],
	] )( 'shows only the picture with %s', ( label, setup ) => {
		setup();
		render( <NxBarPresets /> );
		expect( frame() ).toBeNull();
		expect( submitted ).toEqual( [] );
		expect( picture().getAttribute( 'src' ) ).toBe( PICTURE );
	} );

	test( 'other bars render as before', () => {
		// Elementor inactive: the design is not shown on the site either.
		mockBuilder = { values: elementorBar( { is_elementor: false, is_gutenberg: true, gutenberg_bar_theme: 'theme-two', gutenberg_id: 9 } ) };
		render( <NxBarPresets /> );
		expect( frame() ).toBeNull();
		expect( container.innerHTML ).toBe(
			`<div class="nxbar-presets"><div class="nxbar-selected-presets"><div class="nxbar-selected-presets-gutenberg"><img src="${ ADMIN }/images/extensions/themes/bar-gutenberg/theme-two.png" alt=""></div></div></div>`
		);

		mockBuilder = { values: { source: 'press_bar', is_gutenberg: true, elementor_id: false, gutenberg_id: false } };
		render( <NxBarPresets /> );
		expect( frame() ).toBeNull();
		expect( container.querySelector( '.nxbar-presets-empty-state' ) ).not.toBeNull();
		expect( submitted ).toEqual( [] );
	} );

	test( 'a new design id posts again', () => {
		render( <NxBarPresets /> );
		mockBuilder = { values: elementorBar( { elementor_id: 43 } ) };
		render( <NxBarPresets /> );
		expect( submitted.map( ( s ) => s.fields[ 'nx-bar-design-preview' ] ) ).toEqual( [ '42', '43' ] );
	} );
} );

describe( 'PREVIEW pane', () => {
	test( 'device buttons change the layout width only', () => {
		render( pane( elementorBar() ) );
		expect( submitted ).toHaveLength( 1 );
		expect( frame().style.width ).toBe( '1280px' );
		const buttons = container.querySelectorAll( '.nx-admin-modal-preview-button' );
		act( () => {
			buttons[ 1 ].dispatchEvent( new MouseEvent( 'click', { bubbles: true } ) );
		} );
		expect( frame().style.width ).toBe( '768px' );
		act( () => {
			buttons[ 2 ].dispatchEvent( new MouseEvent( 'click', { bubbles: true } ) );
		} );
		expect( frame().style.width ).toBe( '375px' );
		expect( submitted ).toHaveLength( 1 );
		ready( 120 );
		expect( frame().style.height ).toBe( '120px' );
	} );

	test( 'a bar without an Elementor design renders as before', () => {
		render( pane( { source: 'press_bar', nx_id: 7, themes: 'press_bar_theme-one', press_content: 'Hello', bar_bg_color: '#000' } ) );
		expect( frame() ).toBeNull();
		expect( container.querySelector( '.nx-bar.nx-bar-section-preview' ) ).not.toBeNull();
		expect( submitted ).toEqual( [] );

		render( pane( { source: 'press_bar', nx_id: 7, is_gutenberg: true, gutenberg_id: 9, gutenberg_bar_theme: 'theme-four' } ) );
		expect( frame() ).toBeNull();
		expect( picture().getAttribute( 'src' ) ).toBe( `${ ADMIN }/images/extensions/themes/bar-gutenberg/theme-four.png` );
		expect( submitted ).toEqual( [] );
	} );
} );

describe( 'helpers', () => {
	test( 'heights are kept within bounds', () => {
		expect( clampHeight( 0 ) ).toBe( MIN_HEIGHT );
		expect( clampHeight( 59.2 ) ).toBe( 60 );
		expect( clampHeight( 99999 ) ).toBe( MAX_HEIGHT );
	} );

	test( 'the layout is scaled down to the space, never up', () => {
		expect( fitScale( 0, 1280 ) ).toBe( 1 );
		expect( fitScale( 2000, 1280 ) ).toBe( 1 );
		expect( fitScale( 640, 1280 ) ).toBe( 0.5 );
	} );

	test( 'only http(s) front pages are used', () => {
		expect( homeUrl( HOME ).href ).toBe( HOME );
		expect( homeUrl( 'https://shop.test/sub/' ).origin ).toBe( 'https://shop.test' );
		expect( homeUrl( 'javascript:alert(1)' ) ).toBeNull();
		expect( homeUrl( '' ) ).toBeNull();
		expect( homeUrl( undefined ) ).toBeNull();
	} );

	test( 'unmounting stops listening', () => {
		render( <BarDesignFrame elementorId={ 42 } home={ HOME } fallback={ <img src="x.jpg" alt="" /> } /> );
		const win = frame().contentWindow;
		act( () => {
			ReactDOM.unmountComponentAtNode( container );
		} );
		const event = new Event( 'message' );
		Object.defineProperties( event, { data: { value: { type: 'nx-bar-design-preview', height: 60, ready: true } }, origin: { value: 'http://shop.test' }, source: { value: win } } );
		expect( () => window.dispatchEvent( event ) ).not.toThrow();
		act( () => {
			jest.advanceTimersByTime( READY_TIMEOUT );
		} );
	} );
} );
