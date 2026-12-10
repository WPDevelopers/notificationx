/**
 * The "Items Per Page" select of the custom notification items (#229 QA):
 * - keyboard focus stays visible: the select turns off core's focus ring
 *   (box-shadow, backdrop), so its own :focus-visible rule must draw one;
 * - the Preview popup (overlay class nx-custom-notification-preview) gets the
 *   same look as the select under the item list.
 * Checked in the built stylesheets, which are what WordPress loads.
 */
const fs = require( 'fs' );
const path = require( 'path' );

const ROOT = path.join( __dirname, '../..' );
// _modal.scss (with the edit-modal copy of the select) is also built into the
// front-end GDPR and cross-site stylesheets.
const SHEETS = [ 'assets/admin/css/admin.css', 'assets/public/css/gdpr-modal.css', 'assets/public/css/crossSite.css' ];
const ADMIN = SHEETS[ 0 ];
const PREVIEW = '.nx-custom-notification-preview .wprf-modal-preview-footer .items-per-page-wrapper';
const SELECT = 'select.components-select-control__input';

// Flat list of { selector, body } for every rule, at any @media depth.
const rulesOf = ( css ) => {
	const rules = [];
	const re = /([^{}]+)\{([^{}]*)\}/g;
	let m;
	while ( ( m = re.exec( css.replace( /\/\*[\s\S]*?\*\//g, '' ) ) ) ) {
		m[ 1 ].split( ',' ).forEach( ( selector ) => rules.push( { selector: selector.trim(), body: m[ 2 ] } ) );
	}
	return rules;
};
const read = ( file ) => fs.readFileSync( path.join( ROOT, file ), 'utf8' );

describe( 'Items Per Page select styles', () => {
	it.each( SHEETS )( 'keeps a visible keyboard focus outline in %s', ( file ) => {
		const focus = rulesOf( read( file ) ).filter(
			( r ) => r.selector.includes( 'items-per-page-wrapper' ) && r.selector.includes( SELECT ) && r.selector.endsWith( ':focus-visible' )
		);
		expect( focus.length ).toBeGreaterThan( 0 );
		focus.forEach( ( r ) => {
			expect( r.body ).not.toMatch( /outline:\s*(0|none)\b/ );
			expect( r.body ).toMatch( /outline:\s*2px solid #6a4bff/i );
		} );
	} );

	it( 'shows the focus outline on the select under the item list and in the Preview popup', () => {
		const focusIn = ( scope ) => rulesOf( read( ADMIN ) ).filter(
			( r ) => r.selector.startsWith( scope ) && r.selector.endsWith( `${ SELECT }:focus-visible` )
		);
		[ '#notificationx .wprf-advanced-repeater-control .nx-admin-items-footer .items-per-page-wrapper', PREVIEW ].forEach( ( scope ) => {
			const rules = focusIn( scope );
			expect( rules ).toHaveLength( 1 );
			expect( rules[ 0 ].body ).toMatch( /outline:\s*2px solid #6a4bff/i );
		} );
	} );

	it( 'styles the select in the Preview popup like the one under the item list', () => {
		const preview = rulesOf( read( ADMIN ) ).filter(
			( r ) => r.selector.startsWith( PREVIEW ) && r.selector.endsWith( SELECT )
		);
		expect( preview ).toHaveLength( 1 );
		expect( preview[ 0 ].body ).toMatch( /border:\s*1px solid #6a4bff\s*!important/i );
		expect( preview[ 0 ].body ).toMatch( /height:\s*32px/ );
		expect( preview[ 0 ].body ).toMatch( /color:\s*#6a4bff/i );
	} );

	it.each( SHEETS.slice( 1 ) )( 'keeps the admin-only Preview popup rules out of %s', ( file ) => {
		expect( read( file ) ).not.toContain( '.nx-custom-notification-preview .wprf-modal-preview-footer' );
	} );
} );
