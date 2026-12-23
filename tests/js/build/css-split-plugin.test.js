/**
 * bin/css-split.js: cutting the marked frontend CSS into the base and the
 * family stylesheets keeps every rule, in order, and fails on broken markers.
 */
const { cut } = require( '../../../bin/css-split' );

const FAMILIES = [ 'vc', 'bar', 'popup', 'exit-intent' ];
const mark = ( name ) => `.nx-css-split-${ name }{--nx-css-split:${ name }}`;
const marked = [
	'@charset "UTF-8";',
	'.a{color:red}',
	mark( 'vc-start' ), '.notification-item .v{color:blue}', mark( 'vc-end' ),
	'.b{color:green}',
	mark( 'bar-start' ), '.nx-bar{top:0}', '@media (max-width:576px){.nx-bar{top:1px}}', mark( 'bar-end' ),
	'.c{color:black}',
	mark( 'popup-start' ), '.p{z-index:9}', mark( 'popup-end' ),
	mark( 'exit-intent-start' ), '.e{opacity:1}', mark( 'exit-intent-end' ),
	'.nx-style-probe{--nx-frontend:1}',
].join( '' );

describe( 'cut', () => {
	it( 'puts each family between its markers in its own file, the rest in the base, in order', () => {
		const out = cut( marked, FAMILIES );
		expect( out.base ).toBe( '@charset "UTF-8";.a{color:red}.b{color:green}.c{color:black}.nx-style-probe{--nx-frontend:1}' );
		expect( out.families.vc ).toBe( '@charset "UTF-8";.notification-item .v{color:blue}.nx-style-probe{--nx-css-vc:1}' );
		expect( out.families.bar ).toBe( '@charset "UTF-8";.nx-bar{top:0}@media (max-width:576px){.nx-bar{top:1px}}.nx-style-probe{--nx-css-bar:1}' );
		expect( out.families.popup ).toBe( '@charset "UTF-8";.p{z-index:9}.nx-style-probe{--nx-css-popup:1}' );
		expect( out.families[ 'exit-intent' ] ).toBe( '@charset "UTF-8";.e{opacity:1}.nx-style-probe{--nx-css-exit-intent:1}' );
		expect( Object.values( out.families ).join( '' ) + out.base ).not.toMatch( /nx-css-split-/ );
	} );

	it( 'reads markers nested under a selector (the Verified Cards import)', () => {
		const css = `.x{a:b}.notification-item .nx-css-split-vc-start{--nx-css-split:vc-start}.notification-item .v{c:d}.notification-item .nx-css-split-vc-end{--nx-css-split:vc-end}${ [ 'bar', 'popup', 'exit-intent' ].map( ( f ) => mark( f + '-start' ) + mark( f + '-end' ) ).join( '' ) }`;
		const out = cut( css, FAMILIES );
		expect( out.families.vc ).toBe( '.notification-item .v{c:d}.nx-style-probe{--nx-css-vc:1}' );
		expect( out.base ).toBe( '.x{a:b}' );
	} );

	it.each( [
		[ 'a missing family', marked.replace( mark( 'popup-start' ), '' ).replace( mark( 'popup-end' ), '' ), /no markers for "popup"/ ],
		[ 'an end without a start', marked.replace( mark( 'bar-start' ), '' ), /"bar" ends outside/ ],
		[ 'a start that never ends', marked.replace( mark( 'exit-intent-end' ), '' ), /"exit-intent" never ends/ ],
		[ 'nested families', marked.replace( mark( 'vc-end' ), '' ).replace( mark( 'bar-start' ), mark( 'vc-end' ) + mark( 'bar-start' ) ).replace( '.notification-item .v{color:blue}', '.notification-item .v{color:blue}' + mark( 'bar-start' ) ), /starts inside/ ],
		[ 'an unknown family', marked + mark( 'tabs-start' ), /unknown family "tabs"/ ],
	] )( 'fails on %s', ( name, css, error ) => {
		expect( () => cut( css, FAMILIES ) ).toThrow( error );
	} );
} );
