/**
 * Click-open popups (nxdev/notificationx/frontend/core/clickOpen.ts and the
 * Popup component): "When to Open" = click or both.
 */
import React from 'react';
import ReactDOM from 'react-dom';
import { act } from 'react-dom/test-utils';
import {
	clickSelectors,
	findTrigger,
	focusableOpener,
	listenForClicks,
	markOpen,
	mayOpenAutomatically,
	mayOpenOnClick,
	opensAutomatically,
	opensOnClick,
	rememberOpener,
} from '../../../nxdev/notificationx/frontend/core/clickOpen';
import Popup from '../../../nxdev/notificationx/frontend/core/Popup';
import { loadRenderer } from '../../../nxdev/notificationx/frontend/core/renderers';
import { NotificationProvider } from '../../../nxdev/notificationx/frontend/core/NotificationProvider';
import { normalizeResponse } from '../../../nxdev/notificationx/frontend/core/utils';
import cookie from 'react-cookies';
import { rememberSubmit } from '../../../nxdev/notificationx/frontend/core/submitRule';
import NotificationContainer from '../../../nxdev/notificationx/frontend/core/NotificationContainer';
import frontendReducer from '../../../nxdev/notificationx/frontend/core/frontendReducer';

const popup = ( extra = {} ) => ( { nx_id: 7, source: 'popup_notification', themes: 'popup_notification_theme-one', ...extra } );

describe( 'settings', () => {
	test( 'auto (and saved before the setting) opens as today; click and both listen', () => {
		expect( opensAutomatically( popup() ) ).toBe( true );
		expect( opensOnClick( popup() ) ).toBe( false );
		expect( opensAutomatically( popup( { popup_open_on: 'auto' } ) ) ).toBe( true );
		expect( opensAutomatically( popup( { popup_open_on: 'click' } ) ) ).toBe( false );
		expect( opensOnClick( popup( { popup_open_on: 'click' } ) ) ).toBe( true );
		expect( opensAutomatically( popup( { popup_open_on: 'both' } ) ) ).toBe( true );
		expect( opensOnClick( popup( { popup_open_on: 'both' } ) ) ).toBe( true );
		expect( opensOnClick( popup( { popup_open_on: 'weird' } ) ) ).toBe( false );
	} );

	test( 'the builder preview always shows it and never listens', () => {
		expect( opensAutomatically( popup( { popup_open_on: 'click', previewType: 'desktop' } ) ) ).toBe( true );
		expect( opensOnClick( popup( { popup_open_on: 'click', previewType: 'desktop' } ) ) ).toBe( false );
	} );

	test( 'the preview frame (is_preview, empty previewType) shows a click-only popup too', () => {
		// What Preview.php sends: is_preview on the settings, and no #phone/#desktop hash.
		const preview = popup( { popup_open_on: 'click', is_preview: true, previewType: '' } );
		expect( opensAutomatically( preview ) ).toBe( true );
		expect( opensOnClick( preview ) ).toBe( false );
		expect( opensAutomatically( popup( { popup_open_on: 'click', nxPreview: true } ) ) ).toBe( true );
		expect( opensAutomatically( popup( { popup_open_on: 'click', previewType: '' } ) ) ).toBe( false, 'On the site: still click only.' );
	} );

	test( 'targets: classes and IDs only, plus the #nx-popup-<id> link', () => {
		expect( clickSelectors( popup( { popup_click_selector: '.offer, #buy, bare, .offer, a[href], .x:hover' } ) ) ).toEqual( [
			'.offer',
			'#buy',
			'.bare',
			'a[href$="#nx-popup-7"]',
		] );
		expect( clickSelectors( popup() ) ).toEqual( [ 'a[href$="#nx-popup-7"]' ] );
	} );
} );

describe( 'a popup closed before', () => {
	afterEach( () => {
		sessionStorage.clear();
		// react-cookies keeps cookies in memory under Jest.
		cookie.remove( 'notificationx_7', { path: '/' } );
		cookie.remove( 'notificationx_8', { path: '/' } );
	} );

	test( 'stays in the response when a click can open it; automatic ones are dropped as before', () => {
		sessionStorage.setItem( 'notificationx_popup_7', 'closed' );
		sessionStorage.setItem( 'notificationx_popup_8', 'closed' );
		const response = { settings: {}, popup: { 7: { post: popup( { popup_open_on: 'click' } ) }, 8: { post: popup( { nx_id: 8 } ) } } };
		expect( normalizeResponse( response ).popup.map( ( p ) => p.post.nx_id ) ).toEqual( [ 7 ] );
		sessionStorage.clear();
		cookie.save( 'notificationx_7', true, { path: '/' } );
		cookie.save( 'notificationx_8', true, { path: '/' } );
		expect( normalizeResponse( response ).popup.map( ( p ) => p.post.nx_id ) ).toEqual( [ 7 ] );
	} );
} );

describe( 'listening', () => {
	let stop;
	afterEach( () => {
		stop && stop();
		document.body.innerHTML = '';
	} );

	test( 'a click on a target added later opens it, from the target or inside it', () => {
		const open = jest.fn();
		stop = listenForClicks( [ popup( { popup_open_on: 'click', popup_click_selector: '.offer' } ) ], open );
		document.body.innerHTML = '<p><a class="offer" href="/sale"><span id="inner">Sale</span></a></p>';
		const event = new MouseEvent( 'click', { bubbles: true, cancelable: true } );
		document.getElementById( 'inner' ).dispatchEvent( event );
		expect( open ).toHaveBeenCalledTimes( 1 );
		expect( open.mock.calls[ 0 ][ 1 ] ).toBe( document.querySelector( '.offer' ) );
		expect( event.defaultPrevented ).toBe( true );
	} );

	test( 'a class on <body> or <html> is never a trigger; a real element with it still is', () => {
		const open = jest.fn();
		document.body.classList.add( 'home' );
		document.documentElement.classList.add( 'home' );
		stop = listenForClicks( [ popup( { popup_open_on: 'click', popup_click_selector: 'home' } ) ], open );
		document.body.innerHTML = '<p id="text">Any text</p><button class="home" id="btn">Home</button>';
		const event = new MouseEvent( 'click', { bubbles: true, cancelable: true } );
		document.getElementById( 'text' ).dispatchEvent( event );
		expect( open ).not.toHaveBeenCalled();
		expect( event.defaultPrevented ).toBe( false );
		expect( findTrigger( document.body, [ '.home' ] ) ).toBeNull();
		expect( findTrigger( document.documentElement, [ '.home' ] ) ).toBeNull();

		document.getElementById( 'btn' ).dispatchEvent( new MouseEvent( 'click', { bubbles: true, cancelable: true } ) );
		expect( open ).toHaveBeenCalledTimes( 1 );
		document.body.classList.remove( 'home' );
		document.documentElement.classList.remove( 'home' );
	} );

	test( 'focus goes back to the button inside a wrapper with the class, not the wrapper', () => {
		const open = jest.fn();
		stop = listenForClicks( [ popup( { popup_open_on: 'click', popup_click_selector: 'promo' } ) ], open );
		document.body.innerHTML = '<div class="promo" id="wrap"><span>Offer</span> <button id="btn"><span id="label">Show</span></button></div>';
		document.getElementById( 'label' ).dispatchEvent( new MouseEvent( 'click', { bubbles: true, cancelable: true } ) );
		expect( open.mock.calls[ 0 ][ 1 ] ).toBe( document.getElementById( 'wrap' ) );
		expect( open.mock.calls[ 0 ][ 2 ] ).toBe( document.getElementById( 'btn' ) );

		const wrap = document.getElementById( 'wrap' );
		expect( focusableOpener( wrap.querySelector( 'span' ), wrap ) ).toBe( document.getElementById( 'btn' ) );
		const link = document.createElement( 'a' );
		link.href = '#nx-popup-7';
		expect( focusableOpener( link, link ) ).toBe( link );
		const plain = document.createElement( 'div' );
		expect( focusableOpener( plain, plain ) ).toBe( plain );
	} );

	test( 'a link to #nx-popup-<id> opens it; other clicks do nothing', () => {
		const open = jest.fn();
		stop = listenForClicks( [ popup( { popup_open_on: 'both' } ), popup( { nx_id: 8 } ) ], open );
		document.body.innerHTML = '<a id="l7" href="#nx-popup-7">7</a><a id="l8" href="#nx-popup-8">8</a><a id="x" href="#top">x</a>';
		document.getElementById( 'x' ).click();
		document.getElementById( 'l8' ).click();
		expect( open ).not.toHaveBeenCalled();
		document.getElementById( 'l7' ).click();
		expect( open ).toHaveBeenCalledTimes( 1 );
		expect( open.mock.calls[ 0 ][ 0 ].nx_id ).toBe( 7 );
	} );

	test( 'Enter and Space on a non-button target open it; buttons rely on their own click', () => {
		const open = jest.fn();
		stop = listenForClicks( [ popup( { popup_open_on: 'click', popup_click_selector: '.offer' } ) ], open );
		document.body.innerHTML = '<div class="offer" tabindex="0" id="d">Open</div><button class="offer" id="b">Open</button>';
		const key = ( id, k ) => document.getElementById( id ).dispatchEvent( new KeyboardEvent( 'keydown', { key: k, bubbles: true, cancelable: true } ) );
		key( 'd', 'Enter' );
		key( 'd', ' ' );
		key( 'd', 'a' );
		expect( open ).toHaveBeenCalledTimes( 2 );
		key( 'b', 'Enter' );
		expect( open ).toHaveBeenCalledTimes( 2 );
	} );

	test( 'clicks inside a NotificationX popup never count; stopping removes the listeners', () => {
		const open = jest.fn();
		stop = listenForClicks( [ popup( { popup_open_on: 'click', popup_click_selector: '.offer' } ) ], open );
		document.body.innerHTML = '<div class="nx-popup-overlay"><a class="offer" id="in">x</a></div><a class="offer" id="out">y</a>';
		document.getElementById( 'in' ).click();
		expect( open ).not.toHaveBeenCalled();
		stop();
		stop = null;
		document.getElementById( 'out' ).click();
		expect( open ).not.toHaveBeenCalled();
	} );

	test( 'popups that open automatically get no listener', () => {
		const add = jest.spyOn( document, 'addEventListener' );
		stop = listenForClicks( [ popup(), popup( { popup_open_on: 'auto' } ) ], jest.fn() );
		expect( add ).not.toHaveBeenCalled();
		add.mockRestore();
		expect( findTrigger( null, [ '.x' ] ) ).toBeNull();
	} );
} );

describe( 'after a form submit (review 220-6)', () => {
	const entry = { rest: { root: 'https://shop.example/wp-json/' } };
	afterEach( () => localStorage.clear() );

	test( 'a click doesn’t reopen a popup the owner hides after a submit', () => {
		const config = popup( { nx_id: 21, popup_open_on: 'click', submit_reappearance: 'never' } );
		expect( mayOpenOnClick( config, entry ) ).toBe( true );
		expect( rememberSubmit( config, entry ) ).toBe( true );
		expect( mayOpenOnClick( config, entry ) ).toBe( false );
	} );

	test( '"Same as closing" (the default): a click still opens it after a submit, like after a close', () => {
		const config = popup( { nx_id: 22, popup_open_on: 'click' } );
		rememberSubmit( config, entry );
		expect( mayOpenOnClick( config, entry ) ).toBe( true );
	} );

	test( 'not while it is on screen', () => {
		const config = popup( { nx_id: 23, popup_open_on: 'click' } );
		const unmark = markOpen( 23 );
		expect( mayOpenOnClick( config, entry ) ).toBe( false );
		unmark();
		expect( mayOpenOnClick( config, entry ) ).toBe( true );
	} );
} );

describe( 'the popup', () => {
	let container;
	const context = { rest: { root: '/', namespace: 'notificationx/v1' }, state: { is_pro: false } };
	beforeEach( () => {
		jest.useFakeTimers();
		window.matchMedia = jest.fn( () => ( { matches: false, addEventListener() {}, removeEventListener() {} } ) );
		window.notificationXArr = [ {} ];
		container = document.createElement( 'div' );
		document.body.appendChild( container );
		sessionStorage.clear();
	} );
	afterEach( () => {
		ReactDOM.unmountComponentAtNode( container );
		document.body.innerHTML = '';
		jest.useRealTimers();
		delete window.matchMedia;
	} );

	const render = ( config, dispatch = jest.fn() ) => {
		act( () => {
			ReactDOM.render(
				<NotificationProvider value={ context }>
					<Popup position="center" nxPopup={ { id: 'p1', config, data: {} } } dispatch={ dispatch } />
				</NotificationProvider>,
				container
			);
		} );
		return dispatch;
	};

	test( 'click-opened: shows at once even if closed before; Esc closes and focus goes back', () => {
		sessionStorage.setItem( 'notificationx_popup_7', 'closed' );
		const opener = document.createElement( 'button' );
		document.body.appendChild( opener );
		rememberOpener( 7, opener );
		const dispatch = render( popup( { nx_click_open: true, delay_before: 30, popup_title: 'Sale' } ) );
		const dialog = container.querySelector( '#nx-popup-7' );
		expect( dialog ).not.toBeNull();
		expect( dialog.getAttribute( 'role' ) ).toBe( 'dialog' );
		expect( dialog.getAttribute( 'aria-label' ) ).toBe( 'Sale' );
		expect( document.activeElement ).toBe( dialog );
		act( () => {
			document.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Escape' } ) );
		} );
		expect( document.activeElement ).toBe( opener );
		expect( dispatch ).toHaveBeenCalledWith( { type: 'REMOVE_NOTIFICATION', payload: 'p1' } );
	} );

	test( '"both": the automatic timer doesn’t open a second copy while a click-opened one is on screen', () => {
		// Its own id: the on-screen count is shared by every popup on the page.
		const nine = ( extra = {} ) => popup( { nx_id: 9, ...extra } );
		expect( mayOpenAutomatically( nine() ) ).toBe( true );
		const unmark = markOpen( 9 );
		expect( mayOpenAutomatically( nine() ) ).toBe( false );
		expect( mayOpenAutomatically( popup( { nx_id: 10 } ) ) ).toBe( true );

		const dispatch = render( nine( { popup_open_on: 'both', delay_before: 2 } ) );
		act( () => {
			jest.advanceTimersByTime( 2000 );
		} );
		expect( container.querySelector( '#nx-popup-9' ) ).toBeNull();
		expect( dispatch ).toHaveBeenCalledWith( { type: 'REMOVE_NOTIFICATION', payload: 'p1' } );

		unmark();
		expect( mayOpenAutomatically( nine() ) ).toBe( true );
	} );

	test( 'a click-opened popup without a title still has a name', () => {
		render( popup( { nx_id: 31, nx_click_open: true } ) );
		expect( container.querySelector( '#nx-popup-31' ).getAttribute( 'aria-label' ) ).toBe( 'Popup' );
	} );

	test( 'an automatic popup is unchanged: waits for its delay, stays closed for the session, no dialog role, Esc does nothing', () => {
		// Its own id: a click-opened popup above marked 7 as opened by a click on this page.
		render( popup( { nx_id: 8, delay_before: 2 } ) );
		expect( container.querySelector( '#nx-popup-8' ) ).toBeNull();
		act( () => {
			jest.advanceTimersByTime( 2000 );
		} );
		const el = container.querySelector( '#nx-popup-8' );
		expect( el ).not.toBeNull();
		expect( el.hasAttribute( 'role' ) ).toBe( false );
		act( () => {
			document.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Escape' } ) );
			jest.advanceTimersByTime( 400 );
		} );
		expect( container.querySelector( '#nx-popup-8' ) ).not.toBeNull();

		ReactDOM.unmountComponentAtNode( container );
		sessionStorage.setItem( 'notificationx_popup_8', 'closed' );
		const dispatch = render( popup( { nx_id: 8 } ) );
		expect( dispatch ).toHaveBeenCalledWith( { type: 'REMOVE_NOTIFICATION', payload: 'p1' } );
	} );
} );

describe( '"both" on the page: the automatic copy and a clicked copy (retest 220-1)', () => {
	let container;
	let api;
	let quiet;
	// The page downloads the popup's component before it adds one.
	beforeAll( () => loadRenderer( 'popup' ) );
	beforeEach( () => {
		jest.useFakeTimers();
		window.matchMedia = jest.fn( () => ( { matches: false, addEventListener() {}, removeEventListener() {} } ) );
		window.notificationXArr = [ {} ];
		container = document.createElement( 'div' );
		document.body.appendChild( container );
		sessionStorage.clear();
		api = {};
		// Popup's 300 ms close timer runs after the container removed it: React's
		// dev-only "unmounted component" warning, the same for every closed popup.
		// Any other error (e.g. a duplicate key) still fails the test.
		const original = console.error;
		quiet = jest.spyOn( console, 'error' ).mockImplementation( ( ...args ) => {
			if ( ! /on an unmounted component/.test( String( args[ 0 ] ) ) ) {
				original( ...args );
			}
		} );
	} );
	afterEach( () => {
		quiet.mockRestore();
		ReactDOM.unmountComponentAtNode( container );
		document.body.innerHTML = '';
		jest.useRealTimers();
		delete window.matchMedia;
	} );

	// The real container and reducer, as on the page (useNotificationX.ts adds the copies).
	const Page = () => {
		const [ state, dispatch ] = React.useReducer( frontendReducer, { notices: [] } );
		api.dispatch = dispatch;
		const value = {
			rest: { root: '/', namespace: 'notificationx/v1' },
			state: { is_pro: false },
			assets: {},
			dispatch,
			getNxToRender: ( cb ) => ( state.notices.length ? [ cb( 'center', state.notices ) ] : [] ),
		};
		return (
			<NotificationProvider value={ value }>
				<NotificationContainer />
			</NotificationProvider>
		);
	};
	const both = ( id ) => popup( { nx_id: id, type: 'popup', position: 'center', popup_open_on: 'both', delay_before: 4 } );
	const mount = () => act( () => {
		ReactDOM.render( <Page />, container );
	} );
	const add = ( id, config ) => act( () => {
		api.dispatch( { type: 'ADD_NOTIFICATION', payload: { id, data: {}, config } } );
	} );
	const wait = ( ms ) => act( () => {
		jest.advanceTimersByTime( ms );
	} );
	const copies = ( id ) => container.querySelectorAll( `#nx-popup-${ id }` );

	test( 'a click during the Delay: the clicked popup stays open when the Delay ends, one copy', () => {
		mount();
		add( 'auto', both( 41 ) ); // the automatic copy, ~1 s after load, waiting for its Delay
		wait( 1000 );
		expect( copies( 41 ) ).toHaveLength( 0 );
		add( 'click', { ...both( 41 ), nx_click_open: true } ); // the visitor clicks
		expect( copies( 41 ) ).toHaveLength( 1 );
		wait( 5000 ); // past the Delay
		expect( copies( 41 ) ).toHaveLength( 1 );
		expect( copies( 41 )[ 0 ].getAttribute( 'role' ) ).toBe( 'dialog' ); // still the clicked one
		expect( document.activeElement ).toBe( copies( 41 )[ 0 ] );
	} );

	test( 'a click before the automatic copy is added: no automatic copy afterwards', () => {
		mount();
		add( 'click', { ...both( 42 ), nx_click_open: true } );
		expect( mayOpenAutomatically( both( 42 ) ) ).toBe( false ); // useNotificationX's ~1 s timer skips it
	} );

	test( 'closed with Esc during the Delay: the automatic copy doesn’t open it again', () => {
		mount();
		add( 'auto', both( 43 ) );
		add( 'click', { ...both( 43 ), nx_click_open: true } );
		act( () => {
			document.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Escape' } ) );
		} );
		wait( 400 );
		expect( copies( 43 ) ).toHaveLength( 0 );
		wait( 5000 );
		expect( copies( 43 ) ).toHaveLength( 0 );
		expect( mayOpenAutomatically( both( 43 ) ) ).toBe( false );
	} );

	test( 'closed with × during the Delay: stays closed', () => {
		mount();
		add( 'auto', both( 44 ) );
		add( 'click', { ...both( 44 ), nx_click_open: true } );
		const close = copies( 44 )[ 0 ].closest( '.nx-popup-overlay' ).querySelector( '.nx-popup-close' );
		act( () => {
			close.click();
		} );
		wait( 400 );
		expect( copies( 44 ) ).toHaveLength( 0 );
		wait( 5000 );
		expect( copies( 44 ) ).toHaveLength( 0 );
	} );

	test( 'no click: opens once after the Delay', () => {
		mount();
		add( 'auto', both( 45 ) );
		wait( 3900 );
		expect( copies( 45 ) ).toHaveLength( 0 );
		wait( 200 );
		expect( copies( 45 ) ).toHaveLength( 1 );
		expect( copies( 45 )[ 0 ].hasAttribute( 'role' ) ).toBe( false ); // the automatic one
		wait( 10000 );
		expect( copies( 45 ) ).toHaveLength( 1 );
	} );

	test( 'a click while the automatic one is open does nothing', () => {
		mount();
		add( 'auto', both( 46 ) );
		wait( 4000 );
		expect( copies( 46 ) ).toHaveLength( 1 );
		expect( mayOpenOnClick( both( 46 ), {} ) ).toBe( false ); // useNotificationX adds no clicked copy
		expect( copies( 46 ) ).toHaveLength( 1 );
	} );
} );
