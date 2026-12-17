/**
 * WP Consent API: without consent, values NotificationX keeps in the browser
 * beyond the visit are kept for the visit only (frontend/core/consent.ts).
 * Without the API, everything is stored as before.
 */
import fs from 'fs';
import path from 'path';
import cookie from 'react-cookies';
import {
	canStore,
	consentCategory,
	hasCookie,
	loadCookie,
	moveOwnValuesToSession,
	resetConsentWatch,
	saveCookie,
	SESSION_PREFIX,
	sessionGet,
	watchConsent,
	writeCookie,
} from '../../../nxdev/notificationx/frontend/core/consent';
import { handleCloseNotification } from '../../../nxdev/notificationx/frontend/core/functions';
import { isNotClosed } from '../../../nxdev/notificationx/frontend/core/utils';
import {
	clearSubmittedKeys,
	isHiddenBySubmit,
	rememberSubmit,
	submittedKey,
} from '../../../nxdev/notificationx/frontend/core/submitRule';

const ROOT = path.resolve( __dirname, '../../..' );

const clearCookies = () => {
	document.cookie.split( ';' ).forEach( ( c ) => {
		const name = c.split( '=' )[ 0 ].trim();
		if ( name ) {
			document.cookie = `${ name }=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/`;
		}
	} );
};

const cookieNames = () =>
	document.cookie
		.split( ';' )
		.map( ( c ) => c.split( '=' )[ 0 ].trim() )
		.filter( Boolean );

// The WP Consent API on the page, answering `allowed` for every category.
const consentApi = ( allowed ) => {
	window.wp_has_consent = jest.fn( () => allowed );
};

beforeEach( () => {
	clearCookies();
	// Under Jest, react-cookies keeps its cookies in memory, not in document.cookie.
	cookie.setRawCookie( '' );
	localStorage.clear();
	sessionStorage.clear();
	delete window.wp_has_consent;
	delete window.waitfor_consent_hook;
	delete window.wp_consent_type;
	delete window.notificationxPublic;
	delete window.nxConsentCategory;
	window.notificationXArr = [ {} ];
	resetConsentWatch();
} );

describe( 'canStore()', () => {
	it( 'stores as before without the WP Consent API', () => {
		expect( canStore() ).toBe( true );
	} );

	it( 'follows the API for the preferences category by default', () => {
		consentApi( true );
		expect( canStore() ).toBe( true );
		expect( window.wp_has_consent ).toHaveBeenCalledWith( 'preferences' );
		consentApi( false );
		expect( canStore() ).toBe( false );
	} );

	it( 'uses the category the site set, and ignores an unknown one', () => {
		consentApi( true );
		window.notificationxPublic = { consent_category: 'functional' };
		canStore();
		expect( window.wp_has_consent ).toHaveBeenLastCalledWith( 'functional' );
		window.notificationxPublic = { consent_category: 'anything' };
		expect( consentCategory() ).toBe( 'preferences' );
		delete window.notificationxPublic;
		window.nxConsentCategory = 'marketing';
		expect( consentCategory() ).toBe( 'marketing' );
	} );

	it( 'says no while the consent plugin is still deciding the consent type', () => {
		consentApi( true );
		window.waitfor_consent_hook = true;
		expect( canStore() ).toBe( false );
		window.wp_consent_type = 'optin';
		expect( canStore() ).toBe( true );
	} );

	it( 'says no when the API throws', () => {
		window.wp_has_consent = () => {
			throw new Error( 'broken' );
		};
		expect( canStore() ).toBe( false );
	} );
} );

describe( 'cookie helpers', () => {
	it( 'save a cookie with consent', () => {
		consentApi( true );
		saveCookie( 'notificationx_5', true, { path: '/' } );
		expect( cookie.load( 'notificationx_5' ) ).toBe( true );
		expect( sessionGet( 'notificationx_5' ) ).toBeNull();
		expect( loadCookie( 'notificationx_5' ) ).toBe( true );
	} );

	it( 'keep a session copy without consent', () => {
		consentApi( false );
		saveCookie( 'notificationx_5', true, { path: '/' } );
		expect( cookie.load( 'notificationx_5' ) ).toBeUndefined();
		expect( sessionStorage.getItem( SESSION_PREFIX + 'notificationx_5' ) ).toBe( 'true' );
		expect( loadCookie( 'notificationx_5' ) ).toBe( 'true' );
		expect( loadCookie( 'notificationx_6' ) ).toBeUndefined();
	} );

	it( 'write and find a raw cookie, or its session copy', () => {
		writeCookie( 'nx_exit_intent_7', '1', 'path=/; max-age=60' );
		expect( cookieNames() ).toContain( 'nx_exit_intent_7' );
		expect( hasCookie( 'nx_exit_intent_7' ) ).toBe( true );
		expect( hasCookie( 'nx_exit_intent_8' ) ).toBe( false );

		consentApi( false );
		writeCookie( 'nx_exit_intent_8', '1', 'path=/; max-age=60' );
		expect( cookieNames() ).not.toContain( 'nx_exit_intent_8' );
		expect( hasCookie( 'nx_exit_intent_8' ) ).toBe( true );
	} );
} );

describe( '"Don\'t show again"', () => {
	const config = { nx_id: 9, type: 'notification_bar', bar_reappearance: 'dont_show_welcomebar' };
	const entry = { nx_id: 9, post: { nx_id: 9 } };

	it( 'sets the close cookie without the API, as before', () => {
		handleCloseNotification( config, 'a', jest.fn() );
		expect( cookie.load( 'notificationx_9' ) ).toBe( true );
		expect( isNotClosed( entry ) ).toBe( false );
	} );

	it( 'keeps the close for this visit only without consent', () => {
		consentApi( false );
		handleCloseNotification( config, 'a', jest.fn() );
		expect( cookie.load( 'notificationx_9' ) ).toBeUndefined();
		expect( isNotClosed( entry ) ).toBe( false );
		sessionStorage.clear(); // A new visit.
		expect( isNotClosed( entry ) ).toBe( true );
	} );
} );

describe( 'form submit record', () => {
	const ENTRY = { storage_scope: 'abc' };
	const settings = { nx_id: 4, submit_reappearance: 'never' };
	const KEY = submittedKey( 4, ENTRY );

	it( 'goes to localStorage with consent, as before', () => {
		consentApi( true );
		expect( rememberSubmit( settings, ENTRY, 1000 ) ).toBe( true );
		expect( localStorage.getItem( KEY ) ).not.toBeNull();
		expect( sessionStorage.getItem( SESSION_PREFIX + KEY ) ).toBeNull();
		expect( isHiddenBySubmit( settings, ENTRY, 2000 ) ).toBe( true );
	} );

	it( 'is kept for the visit only without consent', () => {
		consentApi( false );
		expect( rememberSubmit( settings, ENTRY, 1000 ) ).toBe( true );
		expect( localStorage.getItem( KEY ) ).toBeNull();
		expect( sessionStorage.getItem( SESSION_PREFIX + KEY ) ).not.toBeNull();
		expect( isHiddenBySubmit( settings, ENTRY, 2000 ) ).toBe( true );
		// "Days" rules expire the session copy the same way.
		expect( isHiddenBySubmit( { nx_id: 4, submit_reappearance: 'days', submit_hide_days: 1 }, ENTRY, 1000 + 2 * 864e5 ) ).toBe( false );
		expect( sessionStorage.getItem( SESSION_PREFIX + KEY ) ).toBeNull();
	} );

	it( 'is cleared from both places by the cookie notice', () => {
		localStorage.setItem( KEY, JSON.stringify( { v: 1, at: 1 } ) );
		sessionStorage.setItem( SESSION_PREFIX + KEY, JSON.stringify( { v: 1, at: 1 } ) );
		sessionStorage.setItem( SESSION_PREFIX + 'other', 'x' );
		expect( clearSubmittedKeys( ENTRY ) ).toBe( 2 );
		expect( localStorage.getItem( KEY ) ).toBeNull();
		expect( sessionStorage.getItem( SESSION_PREFIX + KEY ) ).toBeNull();
		expect( sessionStorage.getItem( SESSION_PREFIX + 'other' ) ).toBe( 'x' );
	} );
} );

describe( 'moving stored values to the session', () => {
	const seed = () => {
		document.cookie = 'notificationx_3=true; path=/';
		document.cookie = 'pressbar-evergreen-started-at-3=12345; path=/';
		document.cookie = 'randomNumber=42; path=/';
		document.cookie = 'nx_cookie_manager=%7B%7D; path=/';
		document.cookie = 'someone_else=1; path=/';
		localStorage.setItem( 'notificationx_submitted_abc_3', '{"v":1,"at":1}' );
		localStorage.setItem( 'nx_countdown_evergreen_time_w1', '99' );
		localStorage.setItem( 'unrelated', 'keep' );
	};

	it( 'moves only NotificationX\'s own values', () => {
		seed();
		expect( moveOwnValuesToSession() ).toBe( 5 );
		expect( cookieNames().sort() ).toEqual( [ 'nx_cookie_manager', 'someone_else' ] );
		expect( localStorage.getItem( 'unrelated' ) ).toBe( 'keep' );
		expect( localStorage.length ).toBe( 1 );
		expect( sessionGet( 'notificationx_3' ) ).toBe( 'true' );
		expect( sessionGet( 'pressbar-evergreen-started-at-3' ) ).toBe( '12345' );
		expect( sessionGet( 'randomNumber' ) ).toBe( '42' );
		expect( sessionGet( 'nx_countdown_evergreen_time_w1' ) ).toBe( '99' );
		// What the visitor sees doesn't change within the visit.
		expect( isNotClosed( { nx_id: 3 } ) ).toBe( false );
	} );

	it( 'runs on load only when consent is missing', () => {
		seed();
		watchConsent();
		expect( cookieNames() ).toContain( 'notificationx_3' );

		resetConsentWatch();
		consentApi( false );
		watchConsent();
		expect( cookieNames() ).not.toContain( 'notificationx_3' );
	} );

	it( 'runs when the visitor withdraws consent, and not when they give it', () => {
		consentApi( true );
		watchConsent();
		seed();
		document.dispatchEvent( new CustomEvent( 'wp_listen_for_consent_change', { detail: { preferences: 'allow' } } ) );
		document.dispatchEvent( new CustomEvent( 'wp_listen_for_consent_change', { detail: { marketing: 'deny' } } ) );
		expect( cookieNames() ).toContain( 'notificationx_3' );
		document.dispatchEvent( new CustomEvent( 'wp_listen_for_consent_change', { detail: { preferences: 'deny' } } ) );
		expect( cookieNames() ).not.toContain( 'notificationx_3' );
		expect( sessionGet( 'notificationx_3' ) ).toBe( 'true' );
	} );

	it( 'runs when the consent plugin settles on a type that denies it', () => {
		consentApi( true );
		window.waitfor_consent_hook = true;
		window.wp_consent_type = 'optin';
		watchConsent();
		seed();
		consentApi( false );
		document.dispatchEvent( new Event( 'wp_consent_type_defined' ) );
		expect( cookieNames() ).not.toContain( 'notificationx_3' );
	} );

	it( 'moves nothing while the consent plugin is still deciding', () => {
		consentApi( true );
		window.waitfor_consent_hook = true;
		seed();
		watchConsent();
		expect( cookieNames() ).toContain( 'notificationx_3' );
		expect( localStorage.getItem( 'notificationx_submitted_abc_3' ) ).not.toBeNull();
		// It decides: the visitor had consented, so everything stays.
		window.wp_consent_type = 'optin';
		document.dispatchEvent( new Event( 'wp_consent_type_defined' ) );
		expect( cookieNames() ).toContain( 'notificationx_3' );
		expect( localStorage.getItem( 'notificationx_submitted_abc_3' ) ).not.toBeNull();
	} );

	it( 'keeps a moved exit-intent close for the visit, as its reader expects', () => {
		document.cookie = 'notificationx_exit_intent_8_theme-one=closed; path=/';
		moveOwnValuesToSession();
		expect( cookieNames() ).not.toContain( 'notificationx_exit_intent_8_theme-one' );
		// useNotificationX's exit-intent check reads this session marker.
		expect( sessionStorage.getItem( 'notificationx_exit_intent_8_theme-one' ) ).toBe( 'closed' );
	} );

	it( 'matches the random number cookies exactly', () => {
		document.cookie = 'randomNumber_12=7; path=/';
		document.cookie = 'randomNumberOfVisits=3; path=/';
		document.cookie = 'randomNumber_x=3; path=/';
		expect( moveOwnValuesToSession() ).toBe( 1 );
		expect( cookieNames().sort() ).toEqual( [ 'randomNumberOfVisits', 'randomNumber_x' ] );
	} );

	it( 'stores again after consent is given later', () => {
		consentApi( false );
		saveCookie( 'notificationx_2', true, { path: '/' } );
		consentApi( true );
		saveCookie( 'notificationx_1', true, { path: '/' } );
		expect( cookie.load( 'notificationx_1' ) ).toBe( true );
		// The earlier session copy is not turned into a cookie.
		expect( cookie.load( 'notificationx_2' ) ).toBeUndefined();
		expect( loadCookie( 'notificationx_2' ) ).toBe( 'true' );
	} );
} );

describe( 'countdown block script', () => {
	const run = () => {
		document.body.innerHTML = `
			<div class="nx-countdown-wrapper" data-countdown-id="w1" data-countdown-type="evergreen" data-evergreen-time="3600">
				<div class="nx-countdown-container"><span data-days></span><span data-hours></span><span data-minutes></span><span data-seconds></span></div>
			</div>`;
		// eslint-disable-next-line no-new-func
		new Function( fs.readFileSync( path.join( ROOT, 'blocks/countdown/frontend.js' ), 'utf8' ) )();
	};

	beforeEach( () => {
		jest.useFakeTimers();
	} );
	afterEach( () => {
		jest.clearAllTimers();
		jest.useRealTimers();
		document.body.innerHTML = '';
	} );

	it( 'keeps the evergreen time in localStorage without the API, as before', () => {
		run();
		expect( localStorage.getItem( 'nx_countdown_evergreen_time_w1' ) ).not.toBeNull();
		expect( sessionStorage.length ).toBe( 0 );
	} );

	it( 'keeps it for the visit only without consent, and moves an older value', () => {
		localStorage.setItem( 'nx_countdown_evergreen_interval_w1', '3600' );
		localStorage.setItem( 'nx_countdown_evergreen_time_w1', '123456789' );
		consentApi( false );
		run();
		expect( localStorage.getItem( 'nx_countdown_evergreen_time_w1' ) ).toBeNull();
		expect( sessionStorage.getItem( SESSION_PREFIX + 'nx_countdown_evergreen_time_w1' ) ).toBe( '123456789' );
		expect( sessionStorage.getItem( SESSION_PREFIX + 'nx_countdown_evergreen_interval_w1' ) ).toBe( '3600' );
	} );

	it( 'moves nothing while the consent plugin is still deciding', () => {
		localStorage.setItem( 'nx_countdown_evergreen_interval_w1', '3600' );
		localStorage.setItem( 'nx_countdown_evergreen_time_w1', '123456789' );
		consentApi( true );
		window.waitfor_consent_hook = true;
		run();
		expect( localStorage.getItem( 'nx_countdown_evergreen_time_w1' ) ).toBe( '123456789' );
		expect( sessionStorage.getItem( SESSION_PREFIX + 'nx_countdown_evergreen_time_w1' ) ).toBeNull();
	} );

	it( 'asks for the category printed for it', () => {
		consentApi( true );
		window.nxConsentCategory = 'functional';
		run();
		expect( window.wp_has_consent ).toHaveBeenCalledWith( 'functional' );
	} );

	it( 'shares its storage helper with the Elementor countdown', () => {
		const helper = ( file ) => {
			const src = fs.readFileSync( path.join( ROOT, file ), 'utf8' );
			const start = src.indexOf( '// Consent (WP Consent API)' );
			const end = src.indexOf( 'function storeSet' );
			const tail = src.slice( end, src.indexOf( '\n\n', end ) );
			return ( src.slice( start, end ) + tail ).replace( /^\s+/gm, '' );
		};
		expect( helper( 'assets/public/js/nx-countdown.js' ) ).toBe( helper( 'blocks/countdown/frontend.js' ) );
	} );
} );
