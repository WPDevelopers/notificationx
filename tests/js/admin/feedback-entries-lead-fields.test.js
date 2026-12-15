/**
 * Feedback Entries screen: Name and Email moved to Pro (#242, G-4).
 *
 * Free shows no Name/Email column, no stand-in values, no blur and no upgrade
 * alert. NotificationX Pro adds the columns through `nx_feedback_entries_columns`
 * and the detail rows through `nx_feedback_entry_details`.
 */
import React from 'react';
import ReactDOM from 'react-dom';
import { act } from 'react-dom/test-utils';
import { MemoryRouter } from 'react-router-dom';
import { addFilter, removeAllFilters } from '@wordpress/hooks';

const mockGet = jest.fn();
const mockFire = jest.fn();
let mockContext = {};

jest.mock( '../../../nxdev/notificationx/core/functions', () => ( {
	__esModule: true,
	default: { get: ( ...args ) => mockGet( ...args ), post: jest.fn(), delete: jest.fn() },
	assetsURL: ( path ) => path,
	getAlert: () => ( {} ),
	proAlert: () => ( { fire: mockFire } ),
} ) );
jest.mock( '../../../nxdev/notificationx/hooks', () => ( { useNotificationXContext: () => mockContext } ) );
jest.mock( '../../../nxdev/notificationx/core/withDocumentTitle', () => ( { __esModule: true, default: ( Component ) => Component } ) );
jest.mock( '../../../nxdev/notificationx/core/ToasterMsg', () => ( { __esModule: true, default: { error: jest.fn(), success: jest.fn() } } ) );
jest.mock( '../../../nxdev/notificationx/icons/searchIcon.svg', () => 'search.svg' );
jest.mock( 'rc-pagination', () => () => null );
jest.mock( 'rc-pagination/es/locale/en_US', () => ( {} ) );
jest.mock( 'react-select', () => () => null );

const FeedbackEntries = require( '../../../nxdev/notificationx/admin/FeedbackEntries/FeedbackEntries' ).default;

const ENTRY = {
	id: 11,
	date: '2026-12-01 10:00:00',
	name: 'Marker Name',
	email: 'marker@example.org',
	message: 'Marker message',
	title: 'Seam',
	theme: 'popup_notification_theme-five',
	ip: '',
	notification_name: 'Seam popup',
	notification_id: 5,
	nx_id: 5,
};

let container;

beforeEach( () => {
	mockGet.mockReset();
	mockFire.mockReset();
	mockGet.mockImplementation( ( route ) => {
		if ( 'nx' === route ) {
			return Promise.resolve( { posts: [ { nx_id: 5, source: 'popup_notification', title: 'Seam popup' } ] } );
		}
		return Promise.resolve( { entries: [ ENTRY ], total: 1 } );
	} );
	mockContext = { is_pro_active: false };
	container = document.createElement( 'div' );
	document.body.appendChild( container );
} );

afterEach( () => {
	ReactDOM.unmountComponentAtNode( container );
	container.remove();
	removeAllFilters( 'nx_feedback_entries_columns' );
	removeAllFilters( 'nx_feedback_entry_details' );
} );

const render = async () => {
	await act( async () => {
		ReactDOM.render(
			<MemoryRouter>
				<FeedbackEntries />
			</MemoryRouter>,
			container
		);
	} );
	await act( async () => {
		await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );
	} );
};

const headers = () => Array.from( container.querySelectorAll( 'thead td' ) ).map( ( td ) => td.textContent.trim() );
const rowCells = () => Array.from( container.querySelectorAll( 'tbody tr:first-child td' ) ).map( ( td ) => td.textContent.trim() );
const blurred = () => Array.from( container.querySelectorAll( 'td' ) ).filter( ( td ) => /blur/.test( td.getAttribute( 'style' ) || '' ) );

const registerProLikeFilters = () => {
	addFilter( 'nx_feedback_entries_columns', 'test/lead-fields', ( columns ) => [
		...columns,
		{ key: 'email', label: 'Email Address', position: 'before_message', render: ( entry ) => entry.email || '-' },
		{ key: 'name', label: 'Name', position: 'after_message', render: ( entry ) => entry.name || '-' },
	] );
	addFilter( 'nx_feedback_entry_details', 'test/lead-fields', ( fields, { entry } ) => [
		...fields,
		{ key: 'name', label: 'Name:', value: entry.name },
		{ key: 'email', label: 'Email:', value: entry.email },
	] );
};

describe( 'free alone', () => {
	it( 'shows no Name/Email column, no stand-in value, no blur and no upgrade alert', async () => {
		await render();

		expect( headers() ).toEqual( [ '', 'NotificationX Title', 'Date', 'Message', 'Action' ] );
		expect( container.textContent ).not.toContain( 'example@mail.com' );
		expect( container.textContent ).not.toContain( 'John Doe' );
		expect( container.textContent ).not.toContain( 'marker@example.org' );
		expect( blurred() ).toEqual( [] );
		expect( rowCells() ).toContain( 'Marker message' );

		Array.from( container.querySelectorAll( 'tbody td' ) ).forEach( ( td ) => td.click() );
		expect( mockFire ).not.toHaveBeenCalled();
	} );

	it( 'shows the message only in the detail view', async () => {
		await render();
		await act( async () => {
			container.querySelector( 'button[title="View Details"]' ).click();
		} );

		const fields = Array.from( container.querySelectorAll( '.nx-entry-field strong' ) ).map( ( el ) => el.textContent );
		expect( fields ).toEqual( [ 'Date:', 'Message:' ] );
	} );

	it( 'shows nothing more when Pro is active but adds no column (an older Pro)', async () => {
		mockContext = { is_pro_active: true };
		await render();

		expect( headers() ).toEqual( [ '', 'NotificationX Title', 'Date', 'Message', 'Action' ] );
		expect( container.textContent ).not.toContain( 'marker@example.org' );
	} );
} );

describe( 'with the columns a Pro adds', () => {
	it( 'shows them where they were, with the real values', async () => {
		mockContext = { is_pro_active: true };
		registerProLikeFilters();
		await render();

		expect( headers() ).toEqual( [ '', 'NotificationX Title', 'Date', 'Email Address', 'Message', 'Name', 'Action' ] );
		const cells = rowCells();
		expect( cells.slice( 3, 6 ) ).toEqual( [ 'marker@example.org', 'Marker message', 'Marker Name' ] );
		expect( blurred() ).toEqual( [] );
	} );

	it( 'adds the detail rows before the message', async () => {
		mockContext = { is_pro_active: true };
		registerProLikeFilters();
		await render();
		await act( async () => {
			container.querySelector( 'button[title="View Details"]' ).click();
		} );

		const rows = Array.from( container.querySelectorAll( '.nx-entry-field' ) ).map( ( el ) => el.textContent );
		expect( rows ).toEqual( [ 'Date:' + rows[ 0 ].slice( 5 ), 'Name:Marker Name', 'Email:marker@example.org', 'Message:Marker message' ] );
	} );

	it( 'skips an empty value in the detail view and ignores malformed columns', async () => {
		mockContext = { is_pro_active: true };
		addFilter( 'nx_feedback_entries_columns', 'test/bad', () => [ null, { key: 'x' }, 'nope' ] );
		addFilter( 'nx_feedback_entry_details', 'test/empty', () => [ { key: 'name', label: 'Name:', value: '' }, null ] );
		await render();

		expect( headers() ).toEqual( [ '', 'NotificationX Title', 'Date', 'Message', 'Action' ] );
		await act( async () => {
			container.querySelector( 'button[title="View Details"]' ).click();
		} );
		const fields = Array.from( container.querySelectorAll( '.nx-entry-field strong' ) ).map( ( el ) => el.textContent );
		expect( fields ).toEqual( [ 'Date:', 'Message:' ] );
	} );
} );
