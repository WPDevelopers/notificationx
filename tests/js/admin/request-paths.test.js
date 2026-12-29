/**
 * Admin requests pass query values as params to the REST helper, never
 * inside the path string (see nxdev/notificationx/core/functions.ts).
 */
const fs = require( 'fs' );
const path = require( 'path' );

const ROOT = path.join( __dirname, '../../../nxdev/notificationx' );

const sourceFiles = ( dir ) =>
	fs.readdirSync( dir, { withFileTypes: true } ).flatMap( ( entry ) => {
		const full = path.join( dir, entry.name );
		if ( entry.isDirectory() ) {
			// The frontend bundle has its own request helper.
			return entry.name === 'frontend' ? [] : sourceFiles( full );
		}
		return /\.(tsx?|jsx?)$/.test( entry.name ) ? [ full ] : [];
	} );

describe( 'admin request paths', () => {
	const files = sourceFiles( ROOT );

	it( 'finds the admin sources', () => {
		expect( files.length ).toBeGreaterThan( 50 );
	} );

	it( 'no nxHelper call puts a query string in its path', () => {
		const found = [];
		files.forEach( ( file ) => {
			const source = fs.readFileSync( file, 'utf8' );
			const pattern = /nxHelper\s*\.\s*(get|post|delete)\s*\(\s*[`'"][^`'"]*\?/g;
			let match;
			while ( ( match = pattern.exec( source ) ) ) {
				const line = source.slice( 0, match.index ).split( '\n' ).length;
				found.push( `${ path.relative( ROOT, file ) }:${ line }` );
			}
		} );
		expect( found ).toEqual( [] );
	} );
} );
