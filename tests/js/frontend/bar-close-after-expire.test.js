import React from 'react';
import ReactDOM from 'react-dom';
import { act } from 'react-dom/test-utils';
import cookie from 'react-cookies';
import Pressbar from '../../../nxdev/notificationx/frontend/core/Pressbar';
import { NotificationProvider } from '../../../nxdev/notificationx/frontend/core/NotificationProvider';

/**
 * A Notification Bar whose countdown has ended, with "Close After Expire" on.
 * Before the fix the auto-close called handleCloseNotification() with no
 * arguments ("dispatch is not a function"), the height timers read
 * offsetHeight of a bar that was already gone, and a bar whose close button
 * is hidden on the device never closed at all.
 */

const ENTRY = {
	rest: { root: 'https://shop.example/wp-json/', namespace: 'notificationx/v1', omit_credentials: true },
	storage_scope: 'a1b2c3d4e5',
	assets: { free: '', pro: '', common: '' },
	state: { is_pro: false },
	getTime: ( date ) => ( { unix: () => ( date ? Date.parse( date ) : Date.now() ) / 1000 } ),
};
const PAST = '2020-01-01T00:00:00Z';
const FUTURE = '2099-01-01T00:00:00Z';

let container;
let dispatch;

beforeEach( () => {
	jest.useFakeTimers();
	sessionStorage.clear();
	Object.keys( cookie.loadAll() ).forEach( ( name ) => cookie.remove( name, { path: '/' } ) );
	window.notificationXArr = [ {} ];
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
	document.body.style.paddingTop = '';
	delete window.notificationXArr;
	jest.restoreAllMocks();
	jest.useRealTimers();
} );

const render = ( settings ) => {
	act( () => {
		ReactDOM.render(
			<NotificationProvider value={ ENTRY }>
				<Pressbar
					position="top"
					nxBar={ {
						id: 'bar-uuid',
						config: {
							nx_id: 12,
							source: 'press_bar',
							type: 'notification_bar',
							themes: 'press_bar_theme-one',
							enable_countdown: true,
							countdown_start_date: PAST,
							countdown_end_date: PAST,
							close_after_expire: true,
							close_button: true,
							close_button_tab: true,
							close_button_mobile: true,
							...settings,
						},
						data: '<p>Sale ends soon</p>',
					} }
					dispatch={ dispatch }
				/>
			</NotificationProvider>,
			container
		);
	} );
};

const tick = ( ms ) => {
	act( () => {
		jest.advanceTimersByTime( ms );
	} );
};

const closedCalls = () => dispatch.mock.calls.filter( ( [ action ] ) => action?.type === 'REMOVE_NOTIFICATION' );

describe( 'Close After Expire', () => {
	it( 'closes an ended countdown bar without throwing', () => {
		render();
		expect( () => tick( 2000 ) ).not.toThrow();
		expect( closedCalls() ).toEqual( [ [ { type: 'REMOVE_NOTIFICATION', payload: 'bar-uuid' } ] ] );
	} );

	it( 'still closes when the close button is hidden on this device', () => {
		render( { close_button: false, close_button_tab: false, close_button_mobile: false } );
		expect( document.querySelector( '.notificationx-close' ) ).toBeNull();
		tick( 2000 );
		expect( closedCalls() ).toHaveLength( 1 );
	} );

	it( 'leaves the bar alone while the countdown is still running', () => {
		render( { countdown_end_date: FUTURE } );
		tick( 3000 );
		expect( closedCalls() ).toHaveLength( 0 );
	} );

	it( 'keeps the bar (showing the expired text) when Close After Expire is off', () => {
		render( { close_after_expire: false } );
		tick( 2000 );
		expect( closedCalls() ).toHaveLength( 0 );
	} );
} );

describe( 'bar height', () => {
	it( 'does not throw when the bar element is gone before the height is read', () => {
		const byId = document.getElementById.bind( document );
		jest.spyOn( document, 'getElementById' ).mockImplementation( ( id ) => ( id === 'nx-bar-12' ? null : byId( id ) ) );
		render( { enable_countdown: false, close_after_expire: false } );
		expect( () => tick( 1500 ) ).not.toThrow();
		expect( document.body.style.paddingTop ).toBe( '0px' );
	} );
} );
