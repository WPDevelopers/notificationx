/**
 * The NotificationX block's get-data request (#199): no request without a
 * source, and a failed request does not leave an unhandled rejection.
 */
jest.mock( '@wordpress/api-fetch', () => jest.fn() );

import apiFetch from '@wordpress/api-fetch';
import { fetchSourceData } from '../../blocks/notificationx/components/getData';

describe( 'fetchSourceData', () => {
	beforeEach( () => {
		apiFetch.mockReset();
	} );

	it.each( [ undefined, null, '' ] )( 'sends no request without a source (%p)', async ( source ) => {
		await expect( fetchSourceData( source, { type: 'inline' } ) ).resolves.toBeNull();
		expect( apiFetch ).not.toHaveBeenCalled();
	} );

	it( 'posts the data with the source, as before', async () => {
		apiFetch.mockResolvedValue( [ { label: 'A', value: 1 } ] );

		await expect(
			fetchSourceData( 'woocommerce', { search_empty: true, type: 'inline', field: 'product_list' } )
		).resolves.toEqual( [ { label: 'A', value: 1 } ] );

		expect( apiFetch ).toHaveBeenCalledWith( {
			path: 'notificationx/v1/get-data',
			method: 'POST',
			data: { search_empty: true, type: 'inline', field: 'product_list', source: 'woocommerce' },
		} );
	} );

	it( 'resolves to null when the request fails', async () => {
		apiFetch.mockRejectedValue( { code: 'nx_response_error', message: '400 Bad Request.' } );

		await expect( fetchSourceData( 'woocommerce', {} ) ).resolves.toBeNull();
	} );
} );

describe( 'the block inspector', () => {
	it( 'sends its get-data requests through fetchSourceData', () => {
		const fs = require( 'fs' );
		const path = require( 'path' );
		const source = fs.readFileSync( path.join( __dirname, '../../blocks/notificationx/components/inspector.js' ), 'utf8' );

		expect( source ).toContain( "from \"./getData\"" );
		expect( source ).not.toContain( 'notificationx/v1/get-data' );
		expect( source.match( /fetchSourceData\(/g ) ).toHaveLength( 2 );
	} );
} );
