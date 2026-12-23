/**
 * The split frontend stylesheets on the runtime side: before a notification
 * renders, the family stylesheet its type needs is on the page (added in load
 * order after the base, or switched on if PHP printed it deferred), with a
 * time limit. Nothing happens on a page that loads the full frontend.css.
 */
import {
	CSS_FAMILIES,
	familiesFor,
	familiesForResponse,
	ensureFamilyStyles,
} from '../../../nxdev/notificationx/frontend/core/css-split';

const URLS = {
	vc: 'https://example.org/css/frontend-vc.css',
	bar: 'https://example.org/css/frontend-bar.css',
	popup: 'https://example.org/css/frontend-popup.css',
	'exit-intent': 'https://example.org/css/frontend-exit-intent.css',
};
const config = { css_split: URLS };

const link = ( id, attrs = {} ) => {
	const el = document.createElement( 'link' );
	el.id = id;
	el.rel = 'stylesheet';
	Object.keys( attrs ).forEach( ( k ) => el.setAttribute( k, attrs[ k ] ) );
	document.head.appendChild( el );
	return el;
};
const ids = () => [ ...document.head.children ].map( ( el ) => el.id || el.tagName );
const fire = ( id, type = 'load' ) => document.getElementById( id ).dispatchEvent( new Event( type ) );
const flush = () => new Promise( ( r ) => setTimeout( r, 0 ) );
// Settle pending promise callbacks while timers are faked.
const ticks = async () => {
	for ( let i = 0; i < 10; i++ ) {
		await Promise.resolve();
	}
};

afterEach( () => {
	document.head.innerHTML = '';
	document.body.innerHTML = '';
	jest.useRealTimers();
} );

describe( 'familiesFor (mirrors FrontEnd::css_families_for)', () => {
	it( 'classic designs need no family', () => {
		expect( familiesFor( { type: 'conversions', source: 'woocommerce', themes: 'conversions_theme-one' } ) ).toEqual( [] );
		expect( familiesFor( { type: 'gdpr', source: 'gdpr_notification', themes: 'gdpr_theme-light-one' } ) ).toEqual( [] );
	} );
	it( 'maps each family', () => {
		expect( familiesFor( { type: 'notification_bar', source: 'press_bar', themes: 'press_bar_theme-one' } ) ).toEqual( [ 'bar' ] );
		expect( familiesFor( { type: 'popup', source: 'popup_notification', themes: 'popup_notification_theme-one' } ) ).toEqual( [ 'popup' ] );
		expect( familiesFor( { type: 'exit_intent', source: 'exit_intent_custom', themes: 'x' } ) ).toEqual( [ 'exit-intent' ] );
		expect( familiesFor( { type: 'reviews', source: 'wp_reviews', themes: 'reviews_vc-scorecard' } ) ).toEqual( [ 'vc' ] );
	} );
	it( 'an unknown type needs every family', () => {
		expect( familiesFor( { type: 'inline', source: 'woo_inline', themes: 'x' } ) ).toEqual( [ ...CSS_FAMILIES ] );
		expect( familiesFor( {} ) ).toEqual( [ ...CSS_FAMILIES ] );
		expect( familiesFor( null ) ).toEqual( [ ...CSS_FAMILIES ] );
	} );
} );

describe( 'familiesForResponse', () => {
	it( 'reads every group of a /notice response, in load order', () => {
		const response = {
			popup: { 5: { post: { type: 'popup', source: 'popup_notification', themes: 'x' }, entries: [] } },
			active: { 7: { post: { type: 'reviews', source: 'wp_reviews', themes: 'reviews_vc-ratings' }, entries: [] } },
			shortcode: { 9: { post: { type: 'conversions', source: 'woocommerce', themes: 'conversions_theme-one' } } },
			settings: { delay_before: 5 },
		};
		expect( familiesForResponse( response ) ).toEqual( [ 'vc', 'popup' ] );
	} );
	it( 'an add-on group with an unknown type needs every family', () => {
		expect( familiesForResponse( { my_group: { 1: { post: { type: 'my_type' } } } } ) ).toEqual( [ ...CSS_FAMILIES ] );
	} );
	it( 'survives empty or odd responses', () => {
		expect( familiesForResponse( null ) ).toEqual( [] );
		expect( familiesForResponse( { active: [], popup: null, total: 3 } ) ).toEqual( [] );
	} );
} );

describe( 'ensureFamilyStyles', () => {
	const popupResponse = { popup: { 5: { post: { type: 'popup', source: 'popup_notification', themes: 'x' } } } };

	it( 'does nothing on a page with the full frontend.css (no css_split)', async () => {
		link( 'notificationx-public-css' );
		await ensureFamilyStyles( {}, popupResponse );
		await ensureFamilyStyles( { css_split: null }, popupResponse );
		expect( ids() ).toEqual( [ 'notificationx-public-css' ] );
	} );

	it( 'adds a missing family right after the base and waits for it', async () => {
		link( 'notificationx-public-css' );
		const inline = document.createElement( 'style' );
		inline.id = 'notificationx-public-inline-css';
		document.head.appendChild( inline );
		link( 'notificationx-pro-public-css' );

		let done = false;
		const wait = ensureFamilyStyles( config, popupResponse, 10000 ).then( () => { done = true; } );
		await flush();
		expect( ids() ).toEqual( [ 'notificationx-public-css', 'notificationx-public-popup-css', 'notificationx-public-inline-css', 'notificationx-pro-public-css' ] );
		expect( document.getElementById( 'notificationx-public-popup-css' ).getAttribute( 'href' ) ).toBe( URLS.popup );
		expect( done ).toBe( false );
		fire( 'notificationx-public-popup-css' );
		await wait;
		expect( done ).toBe( true );
	} );

	it( 'keeps the load order with families already on the page', async () => {
		link( 'notificationx-public-css' );
		link( 'notificationx-public-vc-css' );
		link( 'notificationx-public-exit-intent-css' );
		const wait = ensureFamilyStyles( config, { pressbar: { 1: { post: { type: 'notification_bar', source: 'press_bar' } } } }, 10000 );
		await flush();
		expect( ids() ).toEqual( [ 'notificationx-public-css', 'notificationx-public-vc-css', 'notificationx-public-bar-css', 'notificationx-public-exit-intent-css' ] );
		fire( 'notificationx-public-bar-css', 'error' );
		await wait;
	} );

	it( 'switches on a family PHP printed deferred and waits for it', async () => {
		link( 'notificationx-public-css' );
		const printed = link( 'notificationx-public-popup-css', { media: 'print', 'data-nx-style': 'print' } );
		const wait = ensureFamilyStyles( config, popupResponse, 10000 );
		await flush();
		expect( printed.media ).toBe( 'all' );
		expect( document.querySelectorAll( '#notificationx-public-popup-css' ) ).toHaveLength( 1 );
		fire( 'notificationx-public-popup-css' );
		await wait;
	} );

	it( 'waits for a family PHP printed until it loads, with no time limit', async () => {
		jest.useFakeTimers();
		link( 'notificationx-public-css' );
		link( 'notificationx-public-popup-css', { media: 'print', 'data-nx-style': 'print' } );
		let done = false;
		ensureFamilyStyles( config, popupResponse ).then( () => { done = true; } );
		jest.advanceTimersByTime( 5000 );
		await ticks();
		expect( done ).toBe( false );
		fire( 'notificationx-public-popup-css' );
		await ticks();
		expect( done ).toBe( true );
	} );

	it( 'renders anyway when a family it added is still loading after the time limit', async () => {
		jest.useFakeTimers();
		link( 'notificationx-public-css' );
		let done = false;
		ensureFamilyStyles( config, popupResponse ).then( () => { done = true; } );
		jest.advanceTimersByTime( 499 );
		await ticks();
		expect( done ).toBe( false );
		jest.advanceTimersByTime( 1 );
		await ticks();
		expect( done ).toBe( true );
	} );

	it( 'adds nothing when the family already applies through a combined file', async () => {
		link( 'notificationx-public-css' );
		const style = document.createElement( 'style' );
		style.textContent = '.nx-style-probe{--nx-css-popup:1}';
		document.head.appendChild( style );
		const spy = jest.spyOn( window, 'getComputedStyle' ).mockReturnValue( { getPropertyValue: ( name ) => ( name === '--nx-css-popup' ? '1' : '' ) } );
		await ensureFamilyStyles( config, popupResponse );
		spy.mockRestore();
		expect( document.getElementById( 'notificationx-public-popup-css' ) ).toBeNull();
	} );

	it( 'a response that needs no family resolves at once and adds nothing', async () => {
		link( 'notificationx-public-css' );
		await ensureFamilyStyles( config, { active: { 1: { post: { type: 'conversions', themes: 'conversions_theme-one' } } } } );
		expect( ids() ).toEqual( [ 'notificationx-public-css' ] );
	} );
} );
