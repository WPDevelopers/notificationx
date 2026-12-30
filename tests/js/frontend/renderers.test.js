// Required again for each test: the module keeps what it has downloaded.
let React;
let ReactDOM;
let act;

const DIR = '../../../nxdev/notificationx/frontend/core/';
const flush = () => act( async () => { await new Promise( ( r ) => setTimeout( r, 0 ) ); } );

let R;
let attempts;
let failures;
beforeEach( () => {
	jest.resetModules();
	React = require( 'react' );
	ReactDOM = require( 'react-dom' );
	act = require( 'react-dom/test-utils' ).act;
	attempts = 0;
	failures = 0;
	jest.doMock( DIR + 'Popup', () => {
		attempts++;
		if ( attempts <= failures ) {
			throw new Error( 'Loading chunk failed' );
		}
		return { __esModule: true, default: ( { nxPopup } ) => require( 'react' ).createElement( 'b', { className: 'popup' }, nxPopup ) };
	} );
	R = require( DIR + 'renderers' );
} );

describe( 'rendererTypes', () => {
	it( 'reads the groups of the page config', () => {
		expect( R.rendererTypes( { active: [ '1' ], global: [], pressbar: [ '2' ], gdpr: [], popup: [], total: 2 } ) ).toEqual( [ 'notification_bar' ] );
		expect( R.rendererTypes( { active: [ '1' ] } ) ).toEqual( [] );
		expect( R.rendererTypes( undefined ) ).toEqual( [] );
	} );

	it( 'reads the posts of a response, whatever group they are in', () => {
		expect( R.rendererTypes( {
			active: { 1: { post: { type: 'conversions' } } },
			shortcode: { 5: { post: { type: 'popup' } } },
			gdpr: { 6: { post: { type: 'gdpr' } } },
			exit_intent: [],
		} ).sort() ).toEqual( [ 'gdpr', 'popup' ] );
	} );
} );

describe( 'loading', () => {
	const popup = { popup: { 1: { post: { type: 'popup' } } } };
	const render = ( el ) => {
		ReactDOM.render( <R.TypeRenderer type="popup" nxPopup="hello" />, el );
		return el;
	};

	it( 'downloads a type once and renders it at once afterwards', async () => {
		await Promise.all( [ R.loadRenderers( popup ), R.loadRenderers( popup ) ] );
		expect( attempts ).toBe( 1 );
		expect( render( document.createElement( 'div' ) ).textContent ).toBe( 'hello' );
	} );

	it( 'renders as soon as the file is there when it was not loaded before', async () => {
		const el = document.createElement( 'div' );
		act( () => { render( el ); } );
		await flush();
		expect( el.querySelector( '.popup' ).textContent ).toBe( 'hello' );
	} );

	it( 'tries a failed download once more', async () => {
		failures = 1;
		await R.loadRenderers( popup );
		expect( attempts ).toBe( 2 );
		expect( render( document.createElement( 'div' ) ).textContent ).toBe( 'hello' );
	} );

	it( 'stops waiting for a file that takes too long', async () => {
		jest.useFakeTimers();
		// The popup's file never answers.
		jest.spyOn( Promise, 'all' ).mockReturnValueOnce( new Promise( () => {} ) );
		const done = jest.fn();
		R.loadRenderers( popup ).then( done );
		jest.advanceTimersByTime( R.RENDERER_TIMEOUT - 1 );
		await Promise.resolve();
		expect( done ).not.toHaveBeenCalled();
		jest.advanceTimersByTime( 1 );
		await Promise.resolve();
		expect( done ).toHaveBeenCalledTimes( 1 );
		Promise.all.mockRestore();
		jest.useRealTimers();
	} );

	it( 'resolves when a file cannot be loaded, so the other types still show', async () => {
		failures = 9;
		const log = jest.spyOn( console, 'error' ).mockImplementation( () => {} );
		await expect( R.loadRenderers( popup ) ).resolves.toBeUndefined();
		expect( log ).toHaveBeenCalledTimes( 1 );
		log.mockRestore();
	} );
} );
