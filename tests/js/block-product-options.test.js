/**
 * NotificationX block, "Choose Product": the list comes from one get-data
 * request per source, and a reply for an earlier source never replaces the
 * list of the source chosen now (#229 QA: after switching notifications the
 * list could come back empty).
 */
import React from 'react';
import ReactDOM from 'react-dom';
import { act } from 'react-dom/test-utils';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

// eslint-disable-next-line import/first
import apiFetch from '@wordpress/api-fetch';
// eslint-disable-next-line import/first
import useProductOptions from '../../blocks/notificationx/components/use-product-options';

const WOO = [ { label: 'Honey oat bread', value: '12' }, { label: 'Rye loaf', value: '14' } ];

let container;
let seen;
let pending;

const Probe = ( { source } ) => {
	seen = useProductOptions( source );
	return null;
};
const render = ( source ) => act( () => {
	ReactDOM.render( <Probe source={ source } />, container );
} );
// The request for a source, answered when the test says so.
const requestFor = ( source ) => pending.find( ( p ) => p.source === source );
const answer = async ( source, how, value ) => {
	await act( async () => {
		requestFor( source )[ how ]( value );
		await Promise.resolve();
	} );
};

beforeEach( () => {
	pending = [];
	apiFetch.mockReset();
	apiFetch.mockImplementation( ( { data } ) => new Promise( ( resolve, reject ) => {
		pending.push( { source: data.source, data, resolve, reject } );
	} ) );
	seen = undefined;
	container = document.createElement( 'div' );
	document.body.appendChild( container );
} );

afterEach( () => {
	ReactDOM.unmountComponentAtNode( container );
	container.remove();
} );

describe( 'useProductOptions', () => {
	it( 'asks once for the source and lists its products after "Select"', async () => {
		render( 'woocommerce_sales_inline' );
		expect( apiFetch ).toHaveBeenCalledTimes( 1 );
		expect( requestFor( 'woocommerce_sales_inline' ).data ).toEqual( {
			search_empty: true,
			type: 'inline',
			source: 'woocommerce_sales_inline',
			field: 'product_list',
		} );
		await answer( 'woocommerce_sales_inline', 'resolve', WOO );
		expect( seen ).toEqual( [ { label: 'Select', value: '' }, ...WOO ] );
	} );

	it( 'keeps the new list when the previous source answers last', async () => {
		render( 'wp_comments' );
		render( 'woocommerce_sales_inline' );
		await answer( 'woocommerce_sales_inline', 'resolve', WOO );
		// The older request answers late, with an empty body (null on WordPress 7.2).
		await answer( 'wp_comments', 'resolve', null );
		expect( seen ).toEqual( [ { label: 'Select', value: '' }, ...WOO ] );
	} );

	it( 'ignores a late failure of the previous source', async () => {
		render( 'wp_comments' );
		render( 'woocommerce_sales_inline' );
		await answer( 'woocommerce_sales_inline', 'resolve', WOO );
		await answer( 'wp_comments', 'reject', new Error( 'late' ) );
		expect( seen ).toEqual( [ { label: 'Select', value: '' }, ...WOO ] );
	} );

	it( 'drops the previous list as soon as the source changes', async () => {
		render( 'woocommerce_sales_inline' );
		await answer( 'woocommerce_sales_inline', 'resolve', WOO );
		render( 'tutor_inline' );
		expect( seen ).toBeNull();
		await answer( 'tutor_inline', 'resolve', [ { label: 'Bread basics', value: '7' } ] );
		expect( seen ).toEqual( [ { label: 'Select', value: '' }, { label: 'Bread basics', value: '7' } ] );
	} );

	it( 'ignores a reply that comes after the block is gone', async () => {
		const error = jest.spyOn( console, 'error' ).mockImplementation( () => {} );
		render( 'woocommerce_sales_inline' );
		act( () => {
			ReactDOM.unmountComponentAtNode( container );
		} );
		await answer( 'woocommerce_sales_inline', 'resolve', WOO );
		expect( error ).not.toHaveBeenCalled();
		error.mockRestore();
	} );

	it( 'gives only "Select" when the current source fails', async () => {
		render( 'woocommerce_sales_inline' );
		await answer( 'woocommerce_sales_inline', 'reject', new Error( 'offline' ) );
		expect( seen ).toEqual( [ { label: 'Select', value: '' } ] );
	} );

	it( 'sends nothing without a source', () => {
		render( null );
		render( undefined );
		render( '' );
		expect( apiFetch ).not.toHaveBeenCalled();
		expect( seen ).toBeNull();
	} );

	it( 'does not ask again while the source stays the same', () => {
		render( 'woocommerce_sales_inline' );
		render( 'woocommerce_sales_inline' );
		expect( apiFetch ).toHaveBeenCalledTimes( 1 );
	} );
} );
