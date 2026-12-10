/**
 * NotificationX block settings: the get-data answer is used only when it is a
 * list (WordPress 7.2's apiFetch resolves an empty body to null), and a failed
 * request does not end in an uncaught error.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const { toOptionList } = require( '../../blocks/notificationx/components/data-options' );

describe( 'toOptionList', () => {
	it( 'keeps a list of options as it is', () => {
		const options = [ { label: 'Product one', value: '1' } ];
		expect( toOptionList( options ) ).toBe( options );
	} );

	it.each( [
		[ 'null (empty body on WordPress 7.2)', null ],
		[ 'undefined', undefined ],
		[ 'an error object', { code: 'nx_response_error', message: '400 Bad Request.' } ],
		[ 'a string', 'nothing' ],
		[ 'a number', 0 ],
	] )( 'gives an empty list for %s', ( _label, value ) => {
		expect( toOptionList( value ) ).toEqual( [] );
		expect( () => [ {}, ...toOptionList( value ) ] ).not.toThrow();
	} );
} );

describe( 'block settings panel', () => {
	// The product search (inspector.js) and the first product list (use-product-options.js).
	const source = [ 'inspector.js', 'use-product-options.js' ]
		.map( ( file ) => fs.readFileSync( path.join( __dirname, '../../blocks/notificationx/components', file ), 'utf8' ) )
		.join( '\n' );
	// The code right after each get-data request (its promise chain).
	const calls = source.split( 'notificationx/v1/get-data' ).slice( 1 ).map( ( part ) => part.slice( 0, 400 ) );

	it( 'makes two get-data requests', () => {
		expect( calls ).toHaveLength( 2 );
	} );

	it.each( [ 0, 1 ] )( 'request %i reads the answer through toOptionList and handles a failure', ( i ) => {
		expect( calls[ i ] ).toMatch( /toOptionList\(\s*res\s*\)/ );
		expect( calls[ i ] ).toContain( '.catch(' );
	} );

	it.each( [ 0, 1 ] )( 'request %i never spreads the raw answer', ( i ) => {
		expect( calls[ i ] ).not.toMatch( /\.\.\.\s*res\b/ );
	} );
} );
