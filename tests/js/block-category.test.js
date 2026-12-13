/**
 * The NotificationX blocks have a category (#198): older block editors
 * refuse to register a block type without one.
 */
jest.mock( '@wordpress/blocks', () => ( { registerBlockType: jest.fn() } ) );
jest.mock( '../../blocks/notificationx/components/edit', () => () => null );
// attributes.js reads editor globals that the test does not load.
jest.mock( '../../blocks/notificationx/components/attributes', () => ( {} ) );

import { registerBlockType } from '@wordpress/blocks';

describe( 'NotificationX block registration', () => {
	it( 'registers both blocks with the widgets category', () => {
		require( '../../blocks/notificationx/index.jsx' );

		const registered = Object.fromEntries( registerBlockType.mock.calls.map( ( [ name, settings ] ) => [ name, settings.category ] ) );
		expect( registered ).toEqual( {
			'notificationx-pro/notificationx': 'widgets',
			'notificationx-pro/notificationx-render': 'widgets',
		} );
	} );
} );
