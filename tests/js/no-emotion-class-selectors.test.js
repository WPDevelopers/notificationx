/**
 * Styles must not target the generated class names (`css-<hash>`) of WordPress
 * components. The hashes change between WordPress versions, and since
 * WordPress 7.2 the components no longer have them at all, so such a rule
 * silently stops applying. Target the stable `components-*` classes instead.
 */
const fs = require( 'fs' );
const path = require( 'path' );

const ROOT = path.join( __dirname, '../..' );
// A class selector `.css-` followed by a 5 to 8 character hash, e.g. `.css-1t5ousf`.
// Hashes need not contain a digit (`.css-hsfpxc`), so a stable class named like
// `.css-editor` would also match: rename it rather than loosen this check.
const HASHED = /\.css-[0-9a-z]{5,8}(?![0-9a-z_-])/g;

const walk = ( dir, ext ) =>
	fs.readdirSync( dir, { withFileTypes: true } ).flatMap( ( entry ) => {
		const full = path.join( dir, entry.name );
		if ( entry.isDirectory() ) {
			return entry.name === 'node_modules' ? [] : walk( full, ext );
		}
		return full.endsWith( ext ) ? [ full ] : [];
	} );

const hashedIn = ( files ) =>
	files.flatMap( ( file ) => {
		const found = fs.readFileSync( file, 'utf8' ).match( HASHED ) || [];
		return found.map( ( selector ) => `${ path.relative( ROOT, file ) }: ${ selector }` );
	} );

describe( 'no selectors on generated component class names', () => {
	it( 'recognises a hashed selector and leaves stable classes alone', () => {
		expect( '.a .css-1t5ousf { }'.match( HASHED ) ).toEqual( [ '.css-1t5ousf' ] );
		expect( '.css-hsfpxc{color:red}'.match( HASHED ) ).toEqual( [ '.css-hsfpxc' ] );
		expect( '.components-select-control__input .css-loader-x frontend.css (x)'.match( HASHED ) ).toBeNull();
	} );

	it( 'none in the SCSS sources', () => {
		const files = walk( path.join( ROOT, 'nxdev' ), '.scss' );
		expect( files.length ).toBeGreaterThan( 0 );
		expect( hashedIn( files ) ).toEqual( [] );
	} );

	it( 'none in the built stylesheets', () => {
		const files = [ 'assets/admin/css', 'assets/public/css' ].flatMap( ( dir ) => walk( path.join( ROOT, dir ), '.css' ) );
		expect( files.length ).toBeGreaterThan( 0 );
		expect( hashedIn( files ) ).toEqual( [] );
	} );
} );
