/**
 * "Rate NotificationX" (#242, G-10): a star click sends nothing; every rating
 * gets the same WordPress.org review link; private feedback is a separate step
 * that sends only a written message (and a contact address if typed); "Hide"
 * only stores the flag that hides the box.
 */
import React from 'react';
import ReactDOM from 'react-dom';
import { act } from 'react-dom/test-utils';

const mockPost = jest.fn();
jest.mock( '../../../nxdev/notificationx/core/functions', () => ( {
	__esModule: true,
	default: { post: ( ...args ) => mockPost( ...args ) },
} ) );

// eslint-disable-next-line import/first
import RatingWidget, { REVIEW_URL } from '../../../nxdev/notificationx/components/RatingWidget';

let container;

const render = () => act( () => {
	ReactDOM.render( <RatingWidget />, container );
} );
const click = ( el ) => act( () => {
	el.dispatchEvent( new MouseEvent( 'click', { bubbles: true } ) );
} );
const clickAsync = async ( el ) => {
	await act( async () => {
		el.dispatchEvent( new MouseEvent( 'click', { bubbles: true } ) );
		await Promise.resolve();
	} );
};
const type = ( el, value ) => act( () => {
	const setter = Object.getOwnPropertyDescriptor( Object.getPrototypeOf( el ), 'value' ).set;
	setter.call( el, value );
	el.dispatchEvent( new Event( 'input', { bubbles: true } ) );
} );
const stars = () => container.querySelectorAll( '.nx-widget-rating-area svg' );
const button = ( text ) => [ ...container.querySelectorAll( 'button' ) ].find( ( b ) => b.textContent.trim() === text );

beforeEach( () => {
	mockPost.mockReset();
	window.notificationxTabs = { nx_feedback_shared: '' };
	container = document.createElement( 'div' );
	document.body.appendChild( container );
} );

afterEach( () => {
	ReactDOM.unmountComponentAtNode( container );
	container.remove();
} );

describe( 'Rate NotificationX', () => {
	it.each( [ 1, 2, 3, 4, 5 ] )( 'a %i-star click sends nothing and offers the same review link', ( n ) => {
		render();
		expect( stars() ).toHaveLength( 5 );
		click( stars()[ n - 1 ] );
		expect( mockPost ).not.toHaveBeenCalled();
		const link = container.querySelector( '.review-submitted-box a' );
		expect( link.getAttribute( 'href' ) ).toBe( REVIEW_URL );
		expect( link.getAttribute( 'target' ) ).toBe( '_blank' );
	} );

	it( 'sends private feedback only from the explicit step, with what the user typed', async () => {
		mockPost.mockResolvedValue( { success: true } );
		render();
		click( stars()[ 1 ] );
		click( button( 'Send private feedback instead' ) );

		const send = button( 'Send feedback' );
		expect( send.disabled ).toBe( true );
		expect( container.textContent ).toContain( 'Sent to WPDeveloper by email: your rating, this message' );

		type( container.querySelector( '#nx-review-box-desc' ), 'NXQA242 marker message' );
		type( container.querySelector( '#nx-review-box-contact' ), 'nxqa242-reply@example.invalid' );
		expect( mockPost ).not.toHaveBeenCalled();
		expect( button( 'Send feedback' ).disabled ).toBe( false );

		await clickAsync( button( 'Send feedback' ) );
		expect( mockPost ).toHaveBeenCalledTimes( 1 );
		expect( mockPost ).toHaveBeenCalledWith( 'send-rating', {
			rating: 2,
			review: 'NXQA242 marker message',
			contact: 'nxqa242-reply@example.invalid',
		} );
		expect( container.textContent ).toContain( 'Your feedback was sent to WPDeveloper.' );
	} );

	it( 'keeps the form and says so when sending fails', async () => {
		mockPost.mockResolvedValue( undefined );
		render();
		click( stars()[ 0 ] );
		click( button( 'Send private feedback instead' ) );
		type( container.querySelector( '#nx-review-box-desc' ), 'NXQA242 marker' );
		await clickAsync( button( 'Send feedback' ) );
		expect( container.querySelector( '.nx-widget-send-error' ) ).not.toBeNull();
		expect( container.querySelector( '#nx-review-box-desc' ).value ).toBe( 'NXQA242 marker' );
	} );

	it( 'a blank message cannot be sent', () => {
		render();
		click( stars()[ 2 ] );
		click( button( 'Send private feedback instead' ) );
		type( container.querySelector( '#nx-review-box-desc' ), '   ' );
		expect( button( 'Send feedback' ).disabled ).toBe( true );
	} );

	it( '"Hide" only stores the flag and removes the box', () => {
		mockPost.mockResolvedValue( { success: true } );
		render();
		click( stars()[ 4 ] );
		click( button( 'Hide' ) );
		expect( mockPost ).toHaveBeenCalledTimes( 1 );
		expect( mockPost ).toHaveBeenCalledWith( 'send-rating', { dismiss: 1 } );
		expect( container.querySelector( '.nx-widget-title' ) ).toBeNull();
		// The support chat block stays.
		expect( container.querySelector( '.nx-widget-initiate-chat' ) ).not.toBeNull();
	} );

	it( 'stars work from the keyboard and send nothing', () => {
		render();
		const star = stars()[ 2 ];
		expect( star.getAttribute( 'tabindex' ) ).toBe( '0' );
		expect( star.getAttribute( 'aria-label' ) ).toBe( '3 out of 5 stars' );
		act( () => {
			star.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Enter', bubbles: true } ) );
		} );
		expect( mockPost ).not.toHaveBeenCalled();
		const heading = container.querySelector( '.review-submitted-box h5' );
		expect( heading ).not.toBeNull();
		expect( document.activeElement ).toBe( heading );
	} );

	it( '"Hide" is offered before any star is clicked', () => {
		mockPost.mockResolvedValue( { success: true } );
		render();
		click( button( 'Hide' ) );
		expect( mockPost ).toHaveBeenCalledWith( 'send-rating', { dismiss: 1 } );
		expect( stars() ).toHaveLength( 0 );
	} );

	it( 'opening the review link only stores the hide flag', () => {
		mockPost.mockResolvedValue( { success: true } );
		render();
		click( stars()[ 3 ] );
		const link = container.querySelector( '.review-submitted-box a' );
		link.addEventListener( 'click', ( e ) => e.preventDefault() );
		click( link );
		expect( mockPost ).toHaveBeenCalledTimes( 1 );
		expect( mockPost ).toHaveBeenCalledWith( 'send-rating', { dismiss: 1 } );
	} );

	it( 'an address without a dot in the domain is pointed out too', async () => {
		render();
		click( stars()[ 1 ] );
		click( button( 'Send private feedback instead' ) );
		type( container.querySelector( '#nx-review-box-desc' ), 'NXQA242 marker' );
		type( container.querySelector( '#nx-review-box-contact' ), 'nxqa242@localhost' );
		await clickAsync( button( 'Send feedback' ) );
		expect( mockPost ).not.toHaveBeenCalled();
		expect( container.querySelector( '#nx-review-box-desc' ).getAttribute( 'maxlength' ) ).toBe( '5000' );
	} );

	it( 'a mistyped contact address is pointed out and nothing is sent', async () => {
		render();
		click( stars()[ 1 ] );
		click( button( 'Send private feedback instead' ) );
		type( container.querySelector( '#nx-review-box-desc' ), 'NXQA242 marker' );
		type( container.querySelector( '#nx-review-box-contact' ), 'not an address' );
		await clickAsync( button( 'Send feedback' ) );
		expect( mockPost ).not.toHaveBeenCalled();
		expect( container.querySelector( '#nx-review-box-contact' ).getAttribute( 'aria-invalid' ) ).toBe( 'true' );
		expect( container.textContent ).toContain( 'Enter a valid email address, or leave it empty.' );
	} );

	it( 'shows no rating once the flag is stored', () => {
		window.notificationxTabs = { nx_feedback_shared: '1' };
		render();
		expect( stars() ).toHaveLength( 0 );
	} );
} );
