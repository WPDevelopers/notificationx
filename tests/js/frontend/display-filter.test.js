import React from 'react';
import ReactDOM from 'react-dom';
import { act } from 'react-dom/test-utils';
import { filterNotices, shouldDisplay, DISPLAY_FILTER } from '../../../nxdev/notificationx/frontend/core/displayFilter';
import useNotificationX from '../../../nxdev/notificationx/frontend/core/useNotificationX';
import { installHooks } from '../helpers';

/**
 * `nx_frontend_should_display`: add-ons drop notifications this visitor must
 * not see, after the `notice` response is normalized and before state is set.
 */

const card = ( nx_id, entry = {} ) => ( { data: { nx_id, ...entry }, props: { nx_id, source: 'woocommerce' } } );
const item = ( nx_id, source ) => ( { post: { nx_id, source }, content: '' } );

/** A response in the shape normalizeResponse() returns. */
const normalized = () => ( {
	settings: { random: false },
	activeNotice: [ [ card( 7, { id: 'a' } ), card( 7, { id: 'b' } ) ], [ card( 8 ) ] ],
	globalNotice: [ card( 7 ), card( 9 ) ],
	shortcodeNotice: [ [ card( 7 ) ], [ card( 10 ) ] ],
	pressbar: [ item( 7, 'press_bar' ), item( 11, 'press_bar' ) ],
	gdpr: [ item( 7, 'gdpr_notification' ), item( 12, 'gdpr_notification' ) ],
	popup: [ item( 7, 'popup_notification' ), item( 13, 'popup_notification' ) ],
	exit_intent: [ item( 7, 'exit_intent_custom' ), item( 14, 'exit_intent_custom' ) ],
} );

const ids = ( list ) =>
	list.map( ( i ) => ( Array.isArray( i ) ? i.map( ( c ) => c.props.nx_id ) : i.props?.nx_id ?? i.post.nx_id ) );

const hideSeven = () => installHooks().addFilter( DISPLAY_FILTER, 'test', ( show, settings ) => ( 7 === settings?.nx_id ? false : show ) );

describe( 'filterNotices', () => {
	it( 'changes nothing without a hooks registry', () => {
		expect( filterNotices( normalized(), {} ) ).toEqual( normalized() );
	} );

	it( 'changes nothing when no filter is registered', () => {
		installHooks();
		expect( filterNotices( normalized(), {} ) ).toEqual( normalized() );
	} );

	it( 'keeps a notification unless a filter returns exactly false', () => {
		const values = [ undefined, null, 0, '', 'no', {} ];
		values.forEach( ( v ) => {
			installHooks().addFilter( DISPLAY_FILTER, 'test', () => v );
			expect( filterNotices( normalized(), {} ) ).toEqual( normalized() );
		} );
	} );

	it( 'drops the notification from every list', () => {
		hideSeven();
		const out = filterNotices( normalized(), {} );
		expect( ids( out.activeNotice ) ).toEqual( [ [ 8 ] ] );
		expect( ids( out.globalNotice ) ).toEqual( [ 9 ] );
		expect( ids( out.shortcodeNotice ) ).toEqual( [ [ 10 ] ] );
		expect( ids( out.pressbar ) ).toEqual( [ 11 ] );
		expect( ids( out.gdpr ) ).toEqual( [ 12 ] );
		expect( ids( out.popup ) ).toEqual( [ 13 ] );
		expect( ids( out.exit_intent ) ).toEqual( [ 14 ] );
		expect( out.settings ).toEqual( { random: false } );
	} );

	it( 'checks cards once per entry', () => {
		installHooks().addFilter( DISPLAY_FILTER, 'test', ( show, settings, entry ) => ( 'a' === entry?.id ? false : show ) );
		const out = filterNotices( normalized(), {} );
		expect( out.activeNotice[ 0 ].map( ( c ) => c.data.id ) ).toEqual( [ 'b' ] );
	} );

	it( 'passes the settings and the entry', () => {
		const seen = [];
		installHooks().addFilter( DISPLAY_FILTER, 'test', ( show, settings, entry ) => {
			seen.push( [ settings.nx_id, entry ] );
			return show;
		} );
		const res = normalized();
		filterNotices( res, {} );
		expect( seen ).toContainEqual( [ 8, res.activeNotice[ 1 ][ 0 ].data ] );
		expect( seen ).toContainEqual( [ 11, res.pressbar[ 1 ] ] );
	} );

	it( 'keeps the notification when a filter throws', () => {
		const error = jest.spyOn( console, 'error' ).mockImplementation( () => {} );
		installHooks().addFilter( DISPLAY_FILTER, 'test', () => {
			throw new Error( 'broken add-on' );
		} );
		expect( filterNotices( normalized(), {} ) ).toEqual( normalized() );
		expect( shouldDisplay( { nx_id: 7 }, {} ) ).toBe( true );
		expect( error ).toHaveBeenCalled();
		error.mockRestore();
	} );

	it( 'is skipped in the builder preview', () => {
		const filter = jest.fn( () => false );
		installHooks().addFilter( DISPLAY_FILTER, 'test', filter );
		expect( filterNotices( normalized(), { nxPreview: true } ) ).toEqual( normalized() );
		expect( filter ).not.toHaveBeenCalled();
	} );

	it( 'leaves a missing response or list alone', () => {
		hideSeven();
		expect( filterNotices( undefined, {} ) ).toBeUndefined();
		expect( filterNotices( { settings: {}, popup: undefined }, {} ).popup ).toBeUndefined();
	} );
} );

describe( 'useNotificationX with the filter', () => {
	const CONFIG = {
		rest: { root: 'https://shop.example/wp-json/', namespace: 'notificationx/v1', omit_credentials: true },
		gmt_offset: 0,
		pressbar: [ 7 ],
		popup: [ 8 ],
	};
	const RESPONSE = {
		settings: {},
		pressbar: { 7: { post: { nx_id: 7, type: 'notification_bar', source: 'press_bar', themes: 'press_bar_theme-one', initial_delay: 0 }, content: '' } },
		popup: { 8: { post: { nx_id: 8, type: 'popup', source: 'popup_notification', themes: 'popup_notification_theme-five' }, content: '' } },
	};

	let ctx;
	let container;
	const Harness = ( { config } ) => {
		ctx = useNotificationX( { config } );
		return null;
	};

	const flush = async () => {
		for ( let i = 0; i < 10; i++ ) {
			await act( async () => {
				await Promise.resolve();
			} );
		}
	};

	const run = async () => {
		global.fetch = jest.fn( () => Promise.resolve( { json: () => Promise.resolve( RESPONSE ) } ) );
		act( () => {
			ReactDOM.render( <Harness config={ CONFIG } />, container );
		} );
		await flush();
		act( () => {
			jest.advanceTimersByTime( 1500 );
		} );
		return ctx.state.notices.map( ( n ) => n.props?.nx_id ?? n.config?.nx_id ?? n.nx_id );
	};

	beforeEach( () => {
		jest.useFakeTimers();
		document.documentElement.classList.remove( 'nx-bar-reserve-off' );
		container = document.createElement( 'div' );
		document.body.appendChild( container );
	} );

	afterEach( () => {
		act( () => {
			ReactDOM.unmountComponentAtNode( container );
		} );
		container.remove();
		jest.useRealTimers();
		delete global.fetch;
	} );

	it( 'shows both without a filter', async () => {
		expect( await run() ).toHaveLength( 2 );
		expect( document.documentElement.classList.contains( 'nx-bar-reserve-off' ) ).toBe( false );
	} );

	it( 'does not dispatch a dropped notification, and a dropped bar releases its space', async () => {
		installHooks().addFilter( DISPLAY_FILTER, 'test', ( show, settings ) => ( 7 === settings?.nx_id ? false : show ) );
		const shown = await run();
		expect( shown ).toHaveLength( 1 );
		expect( document.documentElement.classList.contains( 'nx-bar-reserve-off' ) ).toBe( true );
	} );
} );
