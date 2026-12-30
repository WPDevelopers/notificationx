/**
 * Builder live preview panel: which notifications and steps show it, the
 * request it sends, when it sends it, and its controls.
 */
import React from 'react';
import ReactDOM from 'react-dom';
import { act } from 'react-dom/test-utils';
import { fromBase64 } from 'js-base64';

jest.mock( 'quickbuilder', () => ( { useBuilderContext: () => mockBuilder } ) );
jest.mock( '../../../nxdev/notificationx/fields/preview/live', () => {
	const actual = jest.requireActual( '../../../nxdev/notificationx/fields/preview/live' );
	return { ...actual, findCard: jest.fn(), canRead: jest.fn(), isOtherPage: jest.fn(), blankFrame: jest.fn() };
} );

// eslint-disable-next-line import/first
import LivePreview, { FRAME_NAMES } from '../../../nxdev/notificationx/fields/preview/LivePreview';
// eslint-disable-next-line import/first
import * as live from '../../../nxdev/notificationx/fields/preview/live';

const actual = jest.requireActual( '../../../nxdev/notificationx/fields/preview/live' );

let mockBuilder;
let container;
let submitted;

const HOME = 'http://example.org/';
const LIVE = {
	types: [ 'notification_bar', 'popup', 'exit_intent', 'gdpr', 'inline', 'flashing_tab' ],
	sources: [ 'press_bar', 'popup_notification', 'gdpr_notification', 'flashing_tab' ],
};
const preview = ( extra = {} ) => ( {
	urls: { default: HOME, woocommerce_sales_inline: 'http://example.org/product/bread/' },
	live_preview: LIVE,
	...extra,
} );
const comments = ( extra = {} ) => ( {
	type: 'comments',
	source: 'wp_comments',
	themes: 'comments_theme-one',
	position: 'bottom_left',
	hide_on_mobile: true,
	...extra,
} );
const builder = ( values = comments(), step = 'design_tab', previewConfig = preview() ) => ( {
	values,
	config: { active: step, content_heading: { preview: previewConfig } },
} );
const BOX = { left: 30, top: 600, width: 400, height: 90 };

const render = () => {
	act( () => {
		ReactDOM.render( <LivePreview />, container );
	} );
};
// Mount, then wait for the first request (LIVE_DELAY after the values settle).
const start = () => {
	render();
	act( () => {
		jest.advanceTimersByTime( 600 );
	} );
};
const setValues = ( values ) => {
	mockBuilder = { ...mockBuilder, values };
	render();
};
const frames = () => Array.from( container.querySelectorAll( 'iframe' ) );
const load = ( index ) => {
	act( () => {
		frames()[ index ].dispatchEvent( new Event( 'load' ) );
	} );
};
const advance = ( ms ) => {
	act( () => {
		jest.advanceTimersByTime( ms );
	} );
};
const click = ( element ) => {
	act( () => {
		element.click();
	} );
};
const button = ( text ) => Array.from( container.querySelectorAll( 'button' ) ).find( ( b ) => b.textContent === text );
const sent = ( i = submitted.length - 1 ) => {
	const { fields } = submitted[ i ];
	return { ...submitted[ i ], values: JSON.parse( fromBase64( fields[ 'nx-preview' ] ) ) };
};

beforeEach( () => {
	jest.useFakeTimers();
	mockBuilder = builder();
	window.notificationxTabs = { preview_nonce: 'n0nce' };
	submitted = [];
	jest.spyOn( HTMLFormElement.prototype, 'submit' ).mockImplementation( function () {
		submitted.push( {
			action: this.getAttribute( 'action' ),
			method: this.getAttribute( 'method' ),
			target: this.target,
			fields: Object.fromEntries( Array.from( this.elements ).map( ( el ) => [ el.name, el.value ] ) ),
		} );
	} );
	live.findCard.mockReset();
	live.findCard.mockReturnValue( BOX );
	live.canRead.mockReset();
	live.canRead.mockReturnValue( true );
	live.isOtherPage.mockReset();
	live.isOtherPage.mockReturnValue( false );
	live.blankFrame.mockReset();
	container = document.createElement( 'div' );
	document.body.appendChild( container );
} );

afterEach( () => {
	act( () => {
		ReactDOM.unmountComponentAtNode( container );
	} );
	container.remove();
	document.body.innerHTML = '';
	delete window.notificationxTabs;
	delete window.matchMedia;
	jest.restoreAllMocks();
	jest.useRealTimers();
} );

describe( 'which notifications show the panel', () => {
	test( 'floating cards do', () => {
		expect( actual.livePanelSupported( comments(), preview() ) ).toBe( true );
		expect( actual.livePanelSupported( { type: 'conversions', source: 'woocommerce' }, preview() ) ).toBe( true );
		expect( actual.livePanelSupported( { type: 'offer_announcement', source: 'announcements' }, preview() ) ).toBe( true );
	} );

	test( 'bars, popups, exit intent, cookie notice, inline types and Flashing Tab do not', () => {
		[
			{ type: 'notification_bar', source: 'press_bar' },
			{ type: 'popup', source: 'popup_notification' },
			{ type: 'exit_intent', source: 'exit_intent_custom' },
			{ type: 'gdpr', source: 'gdpr_notification' },
			{ type: 'inline', source: 'woo_inline' },
			{ type: 'flashing_tab', source: 'flashing_tab' },
			// A hidden source under another type.
			{ type: 'custom', source: 'press_bar' },
		].forEach( ( values ) => expect( actual.livePanelSupported( values, preview() ) ).toBe( false ) );
	} );

	test( 'inline sources and sources with their own Preview page do not', () => {
		expect( actual.livePanelSupported( { type: 'conversions', source: 'woocommerce_sales_inline' }, preview() ) ).toBe( false );
		expect( actual.livePanelSupported( { type: 'conversions', source: 'edd_inline' }, preview() ) ).toBe( false );
		const own = preview( { urls: { default: HOME, free_shipping: 'http://example.org/product/bread/' } } );
		expect( actual.livePanelSupported( { type: 'woocommerce_sales', source: 'free_shipping' }, own ) ).toBe( false );
	} );

	test( 'nothing shows without the panel settings or a type and source', () => {
		expect( actual.livePanelSupported( comments(), { urls: { default: HOME } } ) ).toBe( false );
		expect( actual.livePanelSupported( comments(), preview( { live_preview: { types: 'x' } } ) ) ).toBe( false );
		expect( actual.livePanelSupported( { type: 'comments' }, preview() ) ).toBe( false );
		expect( actual.livePanelSupported( {}, preview() ) ).toBe( false );
	} );

	test( 'steps: Design, Content and Customize', () => {
		expect( [ 'design_tab', 'content_tab', 'customize_tab' ].map( actual.isLiveStep ) ).toEqual( [ true, true, true ] );
		expect( [ 'source_tab', 'display_tab', 'finalize_tab', undefined ].map( actual.isLiveStep ) ).toEqual( [ false, false, false, false ] );
	} );

	test( 'the panel renders nothing on other steps, for hidden types or without settings', () => {
		mockBuilder = builder( comments(), 'source_tab' );
		render();
		expect( container.innerHTML ).toBe( '' );

		mockBuilder = builder( { type: 'notification_bar', source: 'press_bar' } );
		render();
		expect( container.innerHTML ).toBe( '' );

		mockBuilder = builder( comments(), 'design_tab', { urls: { default: HOME } } );
		render();
		expect( container.innerHTML ).toBe( '' );
		expect( submitted ).toHaveLength( 0 );
	} );
} );

describe( 'the request', () => {
	test( 'the Preview request plus the panel mode, replay only when asked', () => {
		const payload = actual.livePayload( comments(), 'phone' );
		expect( Object.keys( payload ).sort() ).toEqual( [ 'nx-preview', 'nx-preview-mode', 'nx-preview-nonce' ] );
		expect( payload[ 'nx-preview-mode' ] ).toBe( 'panel' );
		expect( payload[ 'nx-preview-nonce' ] ).toBe( 'n0nce' );
		expect( JSON.parse( fromBase64( payload[ 'nx-preview' ] ) ) ).toEqual( { ...comments(), previewType: 'phone' } );
		expect( actual.livePayload( comments(), 'desktop', true )[ 'nx-preview-replay' ] ).toBe( '1' );
	} );

	test( 'hidden on mobile only for a phone preview with Mobile visibility unticked', () => {
		// `hide_on_mobile` set means "show on mobile" (the builder default).
		expect( actual.hiddenOnDevice( comments( { hide_on_mobile: true } ), 'phone' ) ).toBe( false );
		expect( actual.hiddenOnDevice( comments( { hide_on_mobile: false } ), 'phone' ) ).toBe( true );
		expect( actual.hiddenOnDevice( comments( { hide_on_mobile: '' } ), 'phone' ) ).toBe( true );
		expect( actual.hiddenOnDevice( comments( { hide_on_mobile: false } ), 'desktop' ) ).toBe( false );
	} );
} );

describe( 'what part of the frame shows', () => {
	const DESKTOP = actual.FRAME_SIZES.desktop;

	test( 'the card with space around it, scaled to the panel', () => {
		const view = actual.fitView( BOX, DESKTOP, 'bottom_left', 270 );
		const region = BOX.width + 2 * actual.CARD_PADDING;
		expect( view.scale ).toBeCloseTo( 270 / region );
		expect( view.height ).toBe( Math.round( ( BOX.height + 2 * actual.CARD_PADDING ) * view.scale ) );
		expect( view.y ).toBe( Math.round( -( BOX.top - actual.CARD_PADDING ) * view.scale ) );
	} );

	test( 'never larger than the real card; a narrow card is centred', () => {
		const view = actual.fitView( { left: 30, top: 600, width: 200, height: 80 }, DESKTOP, 'bottom_left', 400 );
		expect( view.scale ).toBe( 1 );
		expect( view.x ).toBe( Math.round( ( 400 - 232 ) / 2 - 14 ) );
	} );

	test( 'without a card box: the corner of the position', () => {
		const left = actual.fitView( null, DESKTOP, 'bottom_left', 280 );
		const right = actual.fitView( null, DESKTOP, 'bottom_right', 280 );
		const top = actual.fitView( null, DESKTOP, 'top_right', 280 );
		expect( left.scale ).toBeCloseTo( 280 / actual.CORNER.width );
		expect( left.x ).toBe( 0 );
		expect( right.x ).toBe( Math.round( -( DESKTOP.width - actual.CORNER.width ) * right.scale ) );
		expect( left.y ).toBe( Math.round( -( DESKTOP.height - actual.CORNER.height ) * left.scale ) );
		expect( top.y ).toBe( 0 );
	} );

	test( 'the region stays inside the frame', () => {
		// Wider than the frame and below its bottom edge.
		const view = actual.fitView( { left: -50, top: 700, width: 2000, height: 90 }, DESKTOP, 'bottom_left', 300 );
		const scale = 300 / DESKTOP.width;
		expect( view.scale ).toBeCloseTo( scale );
		expect( view.x ).toBe( 0 );
		// 90 + 2 * 16 high, moved up to end at the frame's bottom edge.
		expect( view.y ).toBe( Math.round( -( DESKTOP.height - 122 ) * scale ) );
		expect( view.height ).toBe( Math.round( 122 * scale ) );
	} );

	test( 'a frame that is empty or on another origin has no card box', () => {
		const frame = document.createElement( 'iframe' );
		document.body.appendChild( frame );
		expect( actual.findCard( frame ) ).toBe( false );
		expect( actual.canRead( frame ) ).toBe( true );
		expect( actual.findCard( null ) ).toBe( false );
		expect( actual.canRead( null ) ).toBe( false );
		expect( actual.isOtherPage( frame ) ).toBe( false );
		expect( actual.isOtherPage( null ) ).toBe( false );
	} );

	test( "a card counts only on the panel's own page", () => {
		const frameWith = ( bodyClass ) => {
			const doc = document.implementation.createHTMLDocument( '' );
			doc.body.className = bodyClass;
			doc.body.innerHTML = '<div class="notificationx-frontend"><div class="nx-notification"></div></div>';
			doc.querySelector( '.nx-notification' ).getBoundingClientRect = () => BOX;
			return { contentDocument: doc, contentWindow: { location: { href: HOME } } };
		};
		const panel = frameWith( 'home nx-preview-panel' );
		expect( actual.isOtherPage( panel ) ).toBe( false );
		expect( actual.findCard( panel ) ).toEqual( BOX );

		// The home page with one of the site's live notifications.
		const home = frameWith( 'home blog' );
		expect( actual.isOtherPage( home ) ).toBe( true );
		expect( actual.findCard( home ) ).toBe( false );
	} );
} );

describe( 'the panel', () => {
	test( 'first load: one request, into the first frame, with the entrance animation', () => {
		render();
		advance( 599 );
		expect( submitted ).toHaveLength( 0 );
		advance( 1 );
		expect( submitted ).toHaveLength( 1 );
		const first = sent();
		expect( first.action ).toBe( HOME );
		expect( first.method ).toBe( 'post' );
		expect( first.target ).toBe( FRAME_NAMES[ 0 ] );
		expect( first.fields[ 'nx-preview-mode' ] ).toBe( 'panel' );
		expect( first.fields[ 'nx-preview-replay' ] ).toBe( '1' );
		expect( first.fields[ 'nx-preview-nonce' ] ).toBe( 'n0nce' );
		expect( first.values ).toEqual( { ...comments(), previewType: 'desktop' } );
	} );

	test( 'changes: one request 600 ms after the last one, into the other frame', () => {
		start();
		load( 0 );
		expect( frames()[ 0 ].className ).toBe( 'is-visible' );

		for ( let i = 1; i <= 10; i++ ) {
			setValues( comments( { bg_color: `#00000${ i % 10 }` } ) );
			advance( 100 );
		}
		expect( submitted ).toHaveLength( 1 );
		advance( 600 );
		expect( submitted ).toHaveLength( 2 );
		expect( sent().target ).toBe( FRAME_NAMES[ 1 ] );
		expect( sent().fields[ 'nx-preview-replay' ] ).toBeUndefined();
		expect( sent().values.bg_color ).toBe( '#000000' );

		// The old card stays until the new one is there.
		expect( frames()[ 0 ].className ).toBe( 'is-visible' );
		expect( frames()[ 1 ].getAttribute( 'aria-hidden' ) ).toBe( 'true' );
		load( 1 );
		expect( frames()[ 1 ].className ).toBe( 'is-visible' );
		expect( frames()[ 0 ].getAttribute( 'aria-hidden' ) ).toBe( 'true' );
	} );

	test( 'values the builder fills in while it opens make one request', () => {
		render();
		advance( 200 );
		setValues( comments( { nx_id: 36 } ) );
		advance( 200 );
		setValues( comments( { nx_id: 36, bg_color: '#ffffff' } ) );
		advance( 600 );
		expect( submitted ).toHaveLength( 1 );
		expect( sent().fields[ 'nx-preview-replay' ] ).toBe( '1' );
		expect( sent().values.bg_color ).toBe( '#ffffff' );
	} );

	test( 'a hidden tab sends no first request either', () => {
		const hidden = jest.spyOn( document, 'hidden', 'get' ).mockReturnValue( true );
		render();
		advance( 1000 );
		expect( submitted ).toHaveLength( 0 );
		hidden.mockReturnValue( false );
		act( () => {
			document.dispatchEvent( new Event( 'visibilitychange' ) );
		} );
		expect( submitted ).toHaveLength( 1 );
		expect( sent().fields[ 'nx-preview-replay' ] ).toBe( '1' );
	} );

	test( 'the same values are not sent again', () => {
		start();
		load( 0 );
		setValues( { ...comments() } );
		advance( 1000 );
		expect( submitted ).toHaveLength( 1 );
	} );

	test( 'one request at a time: a change during loading waits, only the latest is sent', () => {
		start();
		setValues( comments( { text_color: '#111111' } ) );
		advance( 600 );
		setValues( comments( { text_color: '#222222' } ) );
		advance( 600 );
		expect( submitted ).toHaveLength( 1 );
		load( 0 );
		expect( submitted ).toHaveLength( 2 );
		expect( sent().values.text_color ).toBe( '#222222' );
		expect( sent().target ).toBe( FRAME_NAMES[ 1 ] );
	} );

	test( 'going back to the values in flight drops the waiting change', () => {
		start();
		load( 0 );
		setValues( comments( { bg_color: '#111111' } ) );
		advance( 600 );
		expect( submitted ).toHaveLength( 2 );
		// Typed, then deleted again, while #111111 loads.
		setValues( comments( { bg_color: '#1111112' } ) );
		advance( 600 );
		setValues( comments( { bg_color: '#111111' } ) );
		advance( 600 );
		load( 1 );
		expect( submitted ).toHaveLength( 2 );
		expect( sent().values.bg_color ).toBe( '#111111' );
	} );

	test( 'Mobile, Desktop, Mobile during a load: the phone render stays', () => {
		start();
		load( 0 );
		click( button( 'Mobile' ) );
		expect( submitted ).toHaveLength( 2 );
		click( button( 'Desktop' ) );
		click( button( 'Mobile' ) );
		load( 1 );
		expect( submitted ).toHaveLength( 2 );
		expect( sent().values.previewType ).toBe( 'phone' );
	} );

	test( 'a waiting change is dropped when the card is hidden on mobile', () => {
		start();
		load( 0 );
		click( button( 'Mobile' ) );
		setValues( comments( { bg_color: '#222222' } ) );
		advance( 600 );
		setValues( comments( { bg_color: '#222222', hide_on_mobile: false } ) );
		advance( 600 );
		load( 1 );
		expect( submitted ).toHaveLength( 2 );
	} );

	test( 'a waiting Replay is kept', () => {
		start();
		load( 0 );
		setValues( comments( { bg_color: '#333333' } ) );
		advance( 600 );
		click( button( 'Replay' ) );
		// The same values again (a new object): the waiting Replay stays.
		setValues( comments( { bg_color: '#333333' } ) );
		advance( 600 );
		load( 1 );
		expect( submitted ).toHaveLength( 3 );
		expect( sent().fields[ 'nx-preview-replay' ] ).toBe( '1' );
	} );

	test( 'the frame waits for its card before it shows', () => {
		live.findCard.mockReturnValue( null );
		start();
		load( 0 );
		expect( frames()[ 0 ].className ).toBe( '' );
		expect( container.querySelector( '.nx-live-preview__body' ).getAttribute( 'aria-busy' ) ).toBe( 'true' );
		live.findCard.mockReturnValue( BOX );
		advance( 100 );
		expect( frames()[ 0 ].className ).toBe( 'is-visible' );
		expect( container.querySelector( '.nx-live-preview__body' ).getAttribute( 'aria-busy' ) ).toBe( 'false' );
	} );

	test( 'no card after the timeout: the note', () => {
		live.findCard.mockReturnValue( null );
		start();
		load( 0 );
		advance( actual.CARD_TIMEOUT + 200 );
		expect( container.textContent ).toContain( "The live preview couldn't load on this site. Use Preview instead." );
		expect( container.querySelector( '.nx-live-preview__view' ).className ).toContain( 'is-hidden' );

		// The next change tries again.
		live.findCard.mockReturnValue( BOX );
		setValues( comments( { bg_color: '#ffffff' } ) );
		advance( 600 );
		load( 1 );
		expect( container.textContent ).not.toContain( "couldn't load" );
	} );

	test( "a page that is not the panel's own: the reload note at once, no card", () => {
		start();
		load( 0 );
		live.isOtherPage.mockReturnValue( true );
		setValues( comments( { bg_color: '#ffffff' } ) );
		advance( 600 );
		load( 1 );
		expect( container.querySelector( '.nx-live-preview__note' ).textContent ).toBe(
			"The live preview couldn't load. Reload this page and try again."
		);
		expect( container.querySelector( '.nx-live-preview__view' ).className ).toContain( 'is-hidden' );
		expect( container.querySelector( '.nx-live-preview__body' ).getAttribute( 'aria-busy' ) ).toBe( 'false' );

		// Both frames are emptied.
		expect( live.blankFrame.mock.calls.map( ( [ frame ] ) => frame ) ).toEqual( frames() );
	} );

	test( "after a page that is not the panel's own nothing is sent again", () => {
		start();
		live.isOtherPage.mockReturnValue( true );
		// A change that waits for the request in flight is dropped too.
		setValues( comments( { bg_color: '#111111' } ) );
		advance( 600 );
		load( 0 );
		expect( submitted ).toHaveLength( 1 );

		// The empty documents of the frames load.
		live.isOtherPage.mockReturnValue( false );
		load( 0 );
		load( 1 );
		setValues( comments( { bg_color: '#222222' } ) );
		advance( 1000 );
		click( button( 'Replay' ) );
		click( button( 'Mobile' ) );
		advance( actual.LOAD_TIMEOUT );
		expect( submitted ).toHaveLength( 1 );
		expect( container.querySelector( '.nx-live-preview__note' ).textContent ).toBe(
			"The live preview couldn't load. Reload this page and try again."
		);
	} );

	test( 'emptying a frame replaces its page and never throws', () => {
		const replace = jest.fn();
		actual.blankFrame( { contentWindow: { location: { replace } } } );
		expect( replace ).toHaveBeenCalledWith( 'about:blank' );
		actual.blankFrame( null );
		actual.blankFrame( { contentWindow: null } );
	} );

	test( 'a frame that never loads: the note after the time limit, then the waiting change is sent', () => {
		start();
		setValues( comments( { bg_color: '#111111' } ) );
		advance( actual.LOAD_TIMEOUT - 1 );
		expect( submitted ).toHaveLength( 1 );
		expect( container.querySelector( '.nx-live-preview__note' ) ).toBeNull();
		advance( 1 );
		expect( container.textContent ).toContain( "The live preview couldn't load on this site. Use Preview instead." );
		expect( submitted ).toHaveLength( 2 );
		expect( sent().target ).toBe( FRAME_NAMES[ 1 ] );
		expect( sent().values.bg_color ).toBe( '#111111' );
		load( 1 );
		expect( container.querySelector( '.nx-live-preview__note' ) ).toBeNull();
		expect( frames()[ 1 ].className ).toBe( 'is-visible' );
	} );

	test( 'a frame that loads keeps its card after the time limit', () => {
		start();
		load( 0 );
		advance( actual.LOAD_TIMEOUT + 1000 );
		expect( container.querySelector( '.nx-live-preview__note' ) ).toBeNull();
		expect( frames()[ 0 ].className ).toBe( 'is-visible' );

		// The next request has its own time limit.
		setValues( comments( { bg_color: '#111111' } ) );
		advance( 600 + actual.LOAD_TIMEOUT - 1 );
		expect( container.querySelector( '.nx-live-preview__note' ) ).toBeNull();
		load( 1 );
		expect( frames()[ 1 ].className ).toBe( 'is-visible' );
	} );

	test( 'a frame on another origin shows the corner of the position, no note', () => {
		live.canRead.mockReturnValue( false );
		start();
		load( 0 );
		expect( frames()[ 0 ].className ).toBe( 'is-visible' );
		expect( container.textContent ).not.toContain( "couldn't load" );
	} );

	test( 'the empty document a new frame starts with is ignored', () => {
		start();
		load( 1 );
		expect( frames()[ 1 ].className ).toBe( '' );
		expect( submitted ).toHaveLength( 1 );
	} );

	test( 'Desktop / Mobile: sent at once, with the frame width', () => {
		start();
		load( 0 );
		const mobile = button( 'Mobile' );
		click( mobile );
		expect( submitted ).toHaveLength( 2 );
		expect( sent().values.previewType ).toBe( 'phone' );
		expect( mobile.getAttribute( 'aria-pressed' ) ).toBe( 'true' );
		expect( button( 'Desktop' ).getAttribute( 'aria-pressed' ) ).toBe( 'false' );
		expect( frames()[ 1 ].getAttribute( 'width' ) ).toBe( String( actual.FRAME_SIZES.phone.width ) );
		load( 1 );

		// Back to Desktop: a new request, the desktop render is gone.
		click( button( 'Desktop' ) );
		expect( submitted ).toHaveLength( 3 );
		expect( sent().values.previewType ).toBe( 'desktop' );
	} );

	test( 'Replay: sent at once with the entrance animation, even unchanged', () => {
		start();
		load( 0 );
		click( button( 'Replay' ) );
		expect( submitted ).toHaveLength( 2 );
		expect( sent().fields[ 'nx-preview-replay' ] ).toBe( '1' );
	} );

	test( 'hidden on mobile: the note, no request, Replay off', () => {
		mockBuilder = builder( comments( { hide_on_mobile: false } ) );
		start();
		load( 0 );
		click( button( 'Mobile' ) );
		expect( submitted ).toHaveLength( 1 );
		expect( container.textContent ).toContain( 'This notification is hidden on mobile.' );
		expect( button( 'Replay' ).disabled ).toBe( true );
	} );

	test( 'collapsed: no frames and no requests', () => {
		start();
		load( 0 );
		const toggle = container.querySelector( '.nx-live-preview__toggle' );
		click( toggle );
		expect( toggle.getAttribute( 'aria-expanded' ) ).toBe( 'false' );
		expect( toggle.hasAttribute( 'aria-controls' ) ).toBe( false );
		expect( frames() ).toHaveLength( 0 );
		setValues( comments( { bg_color: '#ffffff' } ) );
		advance( 2000 );
		expect( submitted ).toHaveLength( 1 );

		// Opening it again loads the current values.
		click( toggle );
		advance( 600 );
		expect( submitted ).toHaveLength( 2 );
		expect( sent().fields[ 'nx-preview-replay' ] ).toBe( '1' );
		expect( sent().values.bg_color ).toBe( '#ffffff' );
	} );

	test( 'a hidden browser tab sends nothing until it is visible again', () => {
		start();
		load( 0 );
		const hidden = jest.spyOn( document, 'hidden', 'get' ).mockReturnValue( true );
		setValues( comments( { bg_color: '#ffffff' } ) );
		advance( 1000 );
		expect( submitted ).toHaveLength( 1 );
		hidden.mockReturnValue( false );
		act( () => {
			document.dispatchEvent( new Event( 'visibilitychange' ) );
		} );
		expect( submitted ).toHaveLength( 2 );
	} );

	test( 'leaving the step stops the panel', () => {
		start();
		load( 0 );
		mockBuilder = builder( comments( { bg_color: '#ffffff' } ), 'display_tab' );
		start();
		expect( container.innerHTML ).toBe( '' );
		advance( 2000 );
		expect( submitted ).toHaveLength( 1 );
	} );
} );

describe( 'screens and accessibility', () => {
	const media = ( width ) => {
		window.matchMedia = ( query ) => ( {
			matches: width >= Number( /(\d+)px/.exec( query )[ 1 ] ),
			addEventListener: () => {},
			removeEventListener: () => {},
		} );
	};

	test( 'narrower than 1024px: no panel', () => {
		media( 1000 );
		start();
		expect( container.innerHTML ).toBe( '' );
		expect( submitted ).toHaveLength( 0 );
	} );

	test( '1024 to 1279px: collapsed at first, no request until opened', () => {
		media( 1100 );
		start();
		const toggle = container.querySelector( '.nx-live-preview__toggle' );
		expect( toggle.getAttribute( 'aria-expanded' ) ).toBe( 'false' );
		expect( submitted ).toHaveLength( 0 );
		click( toggle );
		advance( 600 );
		expect( submitted ).toHaveLength( 1 );
	} );

	test( '1280px and wider: open', () => {
		media( 1440 );
		start();
		expect( container.querySelector( '.nx-live-preview__toggle' ).getAttribute( 'aria-expanded' ) ).toBe( 'true' );
	} );

	test( 'labelled region, real buttons, frames out of the tab order', () => {
		start();
		load( 0 );
		const section = container.querySelector( 'section.nx-live-preview' );
		const title = container.querySelector( `#${ section.getAttribute( 'aria-labelledby' ) }` );
		expect( title.textContent ).toBe( 'Live preview' );

		const toggle = title.querySelector( 'button' );
		expect( toggle.getAttribute( 'type' ) ).toBe( 'button' );
		expect( toggle.getAttribute( 'aria-expanded' ) ).toBe( 'true' );
		expect( container.querySelector( `#${ toggle.getAttribute( 'aria-controls' ) }` ) ).not.toBeNull();

		const group = container.querySelector( '[role="group"]' );
		expect( group.getAttribute( 'aria-label' ) ).toBe( 'Preview width' );
		expect( Array.from( group.querySelectorAll( 'button' ) ).map( ( b ) => b.textContent ) ).toEqual( [ 'Desktop', 'Mobile' ] );

		frames().forEach( ( frame ) => {
			expect( frame.getAttribute( 'title' ) ).toBe( 'Live preview of this notification' );
			expect( frame.getAttribute( 'tabindex' ) ).toBe( '-1' );
		} );
		expect( frames()[ 0 ].getAttribute( 'aria-hidden' ) ).toBe( 'false' );
		expect( frames()[ 1 ].getAttribute( 'aria-hidden' ) ).toBe( 'true' );
		expect( container.querySelector( '.nx-live-preview__loading' ) ).toBeNull();
	} );
} );
