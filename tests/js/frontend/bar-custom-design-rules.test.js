/**
 * Which coupon and countdown settings the builder shows for a Notification Bar.
 *
 * The rules come from tests/js/fixtures/bar-custom-design-rules.json, which
 * tests/test-bar-custom-design-fields.php keeps identical to what the PHP
 * fields send. They are evaluated with quickbuilder's own rule engine.
 */
import RULES from '../fixtures/bar-custom-design-rules.json';

// See submit-reappearance-rules.test.js for these two.
jest.mock( 'lodash-es', () => jest.requireActual( 'lodash' ) );
jest.mock( 'react-draft-wysiwyg/dist/react-draft-wysiwyg.css', () => ( {} ), { virtual: true } );

const { when } = require( 'quickbuilder/dist/dev/quickbuilder.cjs.js' );

const base = { source: 'press_bar', enable_countdown: true, evergreen_timer: false, elementor_id: false, gutenberg_id: false };
const shown = ( field, values ) => when( RULES[ field ], { ...base, ...values } );

describe.each( [ [ 'Elementor', { elementor_id: 87 } ], [ 'Gutenberg', { gutenberg_id: 88 } ] ] )( 'a bar built with %s', ( name, design ) => {
	it.each( [ 'bar_coupon', 'countdown_text' ] )( 'hides %s', ( field ) => {
		expect( shown( field, design ) ).toBe( false );
	} );

	it.each( [ 'countdown_timer', 'countdown_custom_design_note', 'countdown_end_date' ] )( 'shows %s', ( field ) => {
		expect( shown( field, design ) ).toBe( true );
	} );
} );

describe.each( [ [ 'false', false ], [ 'missing', undefined ], [ 'an empty string', '' ] ] )( 'a default bar, design id %s', ( label, id ) => {
	const design = { elementor_id: id, gutenberg_id: id };

	it.each( [ 'bar_coupon', 'countdown_timer', 'countdown_text', 'countdown_end_date' ] )( 'shows %s', ( field ) => {
		expect( shown( field, design ) ).toBe( true );
	} );

	it( 'has no note', () => {
		expect( shown( 'countdown_custom_design_note', design ) ).toBe( false );
	} );
} );

it( 'hides the text of a countdown that is off', () => {
	expect( shown( 'countdown_text', { enable_countdown: false } ) ).toBe( false );
} );

it.each( [ 'bar_coupon', 'countdown_timer' ] )( 'hides %s for another source', ( field ) => {
	expect( shown( field, { source: 'popup_notification' } ) ).toBe( false );
} );
