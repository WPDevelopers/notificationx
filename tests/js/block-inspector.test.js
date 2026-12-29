/**
 * The NotificationX block's settings panel (#199): a late product list answer
 * for the notification picked before is ignored, and the "no notification
 * enabled" note shows only when the list request succeeded.
 */
jest.mock( '@wordpress/api-fetch', () => jest.fn() );
jest.mock( '@wordpress/block-editor', () => ( { InspectorControls: ( { children } ) => children, PanelColorSettings: () => null } ), { virtual: true } );
jest.mock( '@wordpress/data', () => ( { select: () => ( { __experimentalGetPreviewDeviceType: () => 'Desktop' } ) } ), { virtual: true } );
jest.mock( '@wordpress/components', () => {
	const Null = () => null;
	return {
		PanelBody: Null,
		Button: Null,
		ButtonGroup: Null,
		BaseControl: Null,
		SelectControl: ( { value, options } ) => <span data-test="notification">{ `${ value }:${ ( options || [] ).length }` }</span>,
		TabPanel: ( { children } ) => children( { name: 'general' } ),
	};
}, { virtual: true } );
jest.mock( 'react-select/async', () => ( {
	__esModule: true,
	default: ( { defaultOptions } ) => <span data-test="products">{ defaultOptions.map( ( o ) => o.label ).join( ',' ) }</span>,
} ) );
jest.mock( '../../blocks/notificationx/components/attributes', () => ( { __esModule: true, default: {} } ) );
jest.mock( '../../blocks/notificationx/components/constants', () => ( { WRAPPER_ALIGN: [], TEXT_ALIGN: [], UNIT_TYPES: [] } ) );
jest.mock( '../../blocks/notificationx/components/typographyConstants', () => ( {} ) );

import apiFetch from '@wordpress/api-fetch';
import { render, unmountComponentAtNode } from 'react-dom';
import { act } from 'react-dom/test-utils';

const POSTS = [
	{ nx_id: '1', title: 'Comments', enabled: true, type: 'comments', source: 'wp_comments' },
	{ nx_id: '2', title: 'Growth Alert', enabled: true, type: 'inline', source: 'woo_inline' },
];

describe( 'the block inspector panel', () => {
	let Inspector, container, list, replies;

	beforeAll( () => {
		window.EBControls = {};
		window.nx_style_handler = { editor_type: 'edit-post' };
		Inspector = require( '../../blocks/notificationx/components/inspector' ).default;
	} );

	beforeEach( () => {
		container = document.createElement( 'div' );
		replies = {};
		apiFetch.mockReset();
		apiFetch.mockImplementation( ( { method, data } ) =>
			'GET' === method ? list() : new Promise( ( resolve ) => {
				( replies[ data.source ] = replies[ data.source ] || [] ).push( resolve );
			} )
		);
	} );

	afterEach( () => {
		unmountComponentAtNode( container );
	} );

	const show = ( nx_id ) => act( async () => {
		render( <Inspector attributes={ { nx_id } } setAttributes={ () => {} } />, container );
	} );
	const answer = ( source, products ) => act( async () => {
		replies[ source ].forEach( ( resolve ) => resolve( products ) );
	} );
	const products = () => container.querySelector( '[data-test="products"]' ).textContent;
	const note = () => container.querySelector( '.nx-block-no-nx-notice' );

	it( 'keeps the product list when the answer for the previous notification comes late', async () => {
		list = () => Promise.resolve( { posts: POSTS } );
		await show( '1' );
		await show( '2' );
		await answer( 'woo_inline', [ { label: 'Hoodie', value: 10 } ] );
		expect( products() ).toBe( 'Select,Hoodie' );

		await answer( 'wp_comments', [] );
		expect( products() ).toBe( 'Select,Hoodie' );
	} );

	it( 'does not say that nothing is enabled when the list request fails', async () => {
		list = () => Promise.reject( { code: 'rest_forbidden' } );
		await show( '2' );
		expect( container.querySelector( '[data-test="notification"]' ).textContent ).toBe( '2:1' );
		expect( note() ).toBeNull();
	} );

	it( 'says it when the list has no enabled notification', async () => {
		list = () => Promise.resolve( { posts: [ { ...POSTS[ 0 ], enabled: false } ] } );
		await show( '' );
		expect( note() ).not.toBeNull();
	} );

	it( 'does not say it when a notification is enabled', async () => {
		list = () => Promise.resolve( { posts: POSTS } );
		await show( '' );
		expect( note() ).toBeNull();
	} );
} );
