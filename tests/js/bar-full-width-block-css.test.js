/**
 * A full-width block inside a column of a block editor bar keeps to its column.
 *
 * Classic themes style .alignfull with width: 100vw and a negative margin; in a
 * bar's design that put the headline under the button. This checks the CSS that
 * ships.
 */
const fs = require( 'fs' );
const path = require( 'path' );

const CSS_DIR = path.join( __dirname, '../../assets/public/css' );

describe.each( [ 'frontend.css', 'crossSite.css' ] )( '%s', ( file ) => {
	const css = fs.readFileSync( path.join( CSS_DIR, file ), 'utf8' );
	const rules = [ ...css.matchAll( /([^{}]+)\{([^{}]*)\}/g ) ].filter( ( [ , selector ] ) => selector.includes( 'alignfull' ) );

	it( 'has one rule, for columns of a block editor bar only', () => {
		expect( rules ).toHaveLength( 1 );
		const selectors = rules[ 0 ][ 1 ].split( ',' ).map( ( s ) => s.trim().replace( /\s*>\s*/, '>' ) );
		expect( selectors.sort() ).toEqual( [
			'.nx-bar-has-gutenberg .eb-column-inner>.alignfull',
			'.nx-bar-has-gutenberg .wp-block-column>.alignfull',
		] );
	} );

	it( 'undoes the width, its limit and the side margins', () => {
		const body = rules[ 0 ][ 2 ].replace( /\s/g, '' );
		expect( body ).toContain( 'width:auto' );
		expect( body ).toContain( 'max-width:none' );
		expect( body ).toContain( 'margin-left:0' );
		expect( body ).toContain( 'margin-right:0' );
	} );
} );
