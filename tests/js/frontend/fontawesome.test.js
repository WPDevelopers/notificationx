import { addFontAwesome, usesFontAwesome } from '../../../nxdev/notificationx/frontend/core/fontawesome';

const fs = require( 'fs' );
const path = require( 'path' );
const URL = 'https://example.com/font-awesome.min.css?ver=1';
const item = ( post, extra = {} ) => ( { post: { type: 'conversions', themes: 'conversions_theme-one', ...post }, ...extra } );
const link = () => document.getElementById( 'notificationx-fontawesome-4-css' );

describe( 'usesFontAwesome', () => {
	it.each( [
		[ 'a design without an icon', item( {} ), false ],
		[ 'a design with one', item( { themes: 'conversions_conv-theme-seven' } ), true ],
		[ 'a mobile design with one', item( { is_mobile_responsive: true, responsive_themes: 'conversions_res-theme-nine' } ), true ],
		[ 'that mobile design while the mobile layout is off', item( { is_mobile_responsive: false, responsive_themes: 'conversions_res-theme-nine' } ), false ],
		[ 'an icon in the bar content', item( { type: 'notification_bar', themes: 'press_bar_theme-one' }, { content: '<i class="fa fa-bell"></i>' } ), true ],
		[ 'an unknown type', item( { type: 'addon' } ), true ],
		[ 'a group without posts', 5, false ],
	] )( '%s', ( name, value, expected ) => {
		expect( usesFontAwesome( value ) ).toBe( expected );
	} );

	it( 'knows the same types and designs as FrontEnd::uses_fontawesome()', () => {
		const root = path.join( __dirname, '../../..' );
		const php = fs.readFileSync( path.join( root, 'includes/FrontEnd/FrontEnd.php' ), 'utf8' );
		const ts = fs.readFileSync( path.join( root, 'nxdev/notificationx/frontend/core/fontawesome.ts' ), 'utf8' );
		const words = ( source, re ) => source.match( re )[ 1 ].match( /'[a-z_]+'/g ).sort();
		expect( words( ts, /KNOWN_TYPES = \[([^\]]+)\]/ ) ).toEqual( words( php, /FONTAWESOME_KNOWN_TYPES = \[([^\]]+)\]/ ) );
		php.match( /preg_match\('\/(\(theme-|res-theme|\\bfa)[^']+'/g ).forEach( ( call ) => {
			expect( ts ).toContain( call.match( /'(.+)'/ )[ 1 ] );
		} );
	} );
} );

describe( 'addFontAwesome', () => {
	afterEach( () => { document.head.innerHTML = ''; } );

	it( 'adds the stylesheet once, for a notification that uses it', () => {
		addFontAwesome( { fontawesome: URL }, { active: { 1: item( {} ) }, total: 1 } );
		expect( link() ).toBeNull();
		const response = { shortcode: { 2: item( { themes: 'conversions_conv-theme-nine' } ) } };
		addFontAwesome( { fontawesome: URL }, response );
		addFontAwesome( { fontawesome: URL }, response );
		expect( document.querySelectorAll( 'link' ) ).toHaveLength( 1 );
		expect( link().href ).toBe( URL );
	} );

	it( 'adds nothing when the page has it or the site turned it off', () => {
		addFontAwesome( {}, { active: { 1: item( { themes: 'conversions_conv-theme-nine' } ) } } );
		expect( link() ).toBeNull();
	} );
} );
