/**
 * Setup Wizard, Welcome step: usage-data consent is an unticked checkbox,
 * offered only to users who can manage the site; the wizard goes on the same
 * either way, and the opt-in request is sent only when the box is ticked
 * (issue #242, G-13).
 */
import React from 'react';
import ReactDOM from 'react-dom';
import { act } from 'react-dom/test-utils';

let mockContext = {};
const mockPost = jest.fn( () => Promise.resolve( { success: true } ) );

jest.mock( '../../../nxdev/notificationx/hooks/useNotificationXContext', () => ( {
	__esModule: true,
	default: () => mockContext,
} ) );
jest.mock( '../../../nxdev/notificationx/core/functions', () => ( {
	__esModule: true,
	default: { post: ( ...args ) => mockPost( ...args ) },
} ) );
jest.mock( '../../../nxdev/notificationx/admin/SetupWizard/icons', () => ( {
	__esModule: true,
	default: () => null,
} ) );
jest.mock( '../../../nxdev/notificationx/admin/SetupWizard/CampaignPreview', () => ( {
	__esModule: true,
	default: () => null,
} ) );
jest.mock( '../../../nxdev/notificationx/admin/SetupWizard/Illustration', () => ( {
	__esModule: true,
	default: () => null,
} ) );
jest.mock( '../../../nxdev/notificationx/frontend/themes/helpers/BrandLogo', () => ( {
	__esModule: true,
	default: () => null,
} ) );

// eslint-disable-next-line import/first
import SetupWizard from '../../../nxdev/notificationx/admin/SetupWizard/SetupWizard';

let container;

const render = ( context ) => {
	mockContext = context;
	act( () => {
		ReactDOM.render( <SetupWizard />, container );
	} );
};
const checkbox = () => container.querySelector( '.nx-sw__consent input[type="checkbox"]' );
const startButton = () => container.querySelector( '.nx-sw__cta' );
const optinCalls = () => mockPost.mock.calls.filter( ( [ , body ] ) => body && body.action === 'setup_wizard_optin' );
const onWelcomeStep = () => !! container.querySelector( '.nx-sw__welcome-card' );
const click = ( el ) => act( () => {
	el.dispatchEvent( new MouseEvent( 'click', { bubbles: true } ) );
} );

beforeEach( () => {
	mockPost.mockClear();
	container = document.createElement( 'div' );
	document.body.appendChild( container );
} );

afterEach( () => {
	ReactDOM.unmountComponentAtNode( container );
	container.remove();
} );

// wp_localize_script() sends top-level scalars as strings: true as "1", false as "".
const ADMIN = { can_share_usage: '1' };
const OTHER = { can_share_usage: '' };

describe( 'Setup Wizard usage-data consent', () => {
	it( 'shows an unticked checkbox to a user who can manage the site', () => {
		render( ADMIN );
		expect( checkbox() ).not.toBeNull();
		expect( checkbox().checked ).toBe( false );
	} );

	it( 'sends nothing and still goes on when the box is left unticked', () => {
		render( ADMIN );
		click( startButton() );
		expect( optinCalls() ).toHaveLength( 0 );
		expect( onWelcomeStep() ).toBe( false );
	} );

	it( 'opts in once, and goes on, when the box is ticked', () => {
		render( ADMIN );
		click( checkbox() );
		expect( checkbox().checked ).toBe( true );
		click( startButton() );
		expect( optinCalls() ).toHaveLength( 1 );
		expect( optinCalls()[ 0 ][ 0 ] ).toBe( 'miscellaneous' );
		expect( onWelcomeStep() ).toBe( false );
	} );

	it( 'sends nothing when the box is ticked and then unticked', () => {
		render( ADMIN );
		click( checkbox() );
		click( checkbox() );
		click( startButton() );
		expect( optinCalls() ).toHaveLength( 0 );
	} );

	it( 'offers no checkbox and sends nothing to other users', () => {
		render( OTHER );
		expect( checkbox() ).toBeNull();
		expect( container.querySelector( '.nx-sw__collect-toggle' ) ).toBeNull();
		click( startButton() );
		expect( optinCalls() ).toHaveLength( 0 );
		expect( onWelcomeStep() ).toBe( false );
	} );

	it( 'accepts the flag as a real boolean too', () => {
		render( { can_share_usage: true } );
		expect( checkbox() ).not.toBeNull();
		render( { can_share_usage: false } );
		expect( checkbox() ).toBeNull();
	} );

	it( 'puts the choice before the buttons', () => {
		render( ADMIN );
		// eslint-disable-next-line no-bitwise
		expect( checkbox().compareDocumentPosition( startButton() ) & Node.DOCUMENT_POSITION_FOLLOWING ).toBeTruthy();
	} );

	it( 'treats a missing flag as "may not share"', () => {
		render( {} );
		expect( checkbox() ).toBeNull();
		click( startButton() );
		expect( optinCalls() ).toHaveLength( 0 );
	} );
} );
