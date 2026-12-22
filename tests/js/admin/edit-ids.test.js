/**
 * Edit and Duplicate read a notification id (from the page address and from
 * router state); only a whole number is requested.
 */
import React from 'react';
import ReactDOM from 'react-dom';
import { act } from 'react-dom/test-utils';

const mockGet = jest.fn();
const mockSetRedirect = jest.fn();
const mockBuilder = {
	setValues: jest.fn(),
	setSavedValues: jest.fn(),
	setActiveTab: jest.fn(),
	setFormField: jest.fn(),
};

jest.mock( '../../../nxdev/notificationx/core/functions', () => ( {
	__esModule: true,
	default: { get: ( ...args ) => mockGet( ...args ) },
} ) );
jest.mock( '../../../nxdev/notificationx/hooks', () => ( {
	useNotificationXContext: () => ( { setRedirect: mockSetRedirect, getOptions: () => false, state: {} } ),
} ) );
jest.mock( '../../../nxdev/notificationx/core/withDocumentTitle', () => ( { __esModule: true, default: ( Component ) => Component } ) );
jest.mock( '../../../nxdev/notificationx/components', () => ( {
	Header: () => null,
	WrapperWithLoader: ( { children } ) => children,
} ) );
jest.mock( '../../../nxdev/notificationx/admin/AddEditNx', () => ( { EditNx: () => null, CreateNx: () => null } ) );
jest.mock( '../../../nxdev/notificationx/admin/AddEditNx/Notice', () => () => null );
jest.mock( 'quickbuilder', () => ( {
	BuilderProvider: ( { children } ) => children,
	useBuilder: () => mockBuilder,
	isArray: Array.isArray,
} ) );

global.notificationxTabs = {};

const EditNotification = require( '../../../nxdev/notificationx/admin/AddEditNx/EditNotification' ).default;
const AddNewNotification = require( '../../../nxdev/notificationx/admin/AddEditNx/AddNewNotification' ).default;

let container;

beforeEach( () => {
	mockGet.mockReset();
	mockGet.mockResolvedValue( { title: 'Saved', currentTab: 'source_tab' } );
	mockSetRedirect.mockReset();
	container = document.createElement( 'div' );
	document.body.appendChild( container );
} );

afterEach( () => {
	ReactDOM.unmountComponentAtNode( container );
	container.remove();
} );

const render = async ( element ) => {
	await act( async () => {
		ReactDOM.render( element, container );
	} );
};

const itemRequests = () => mockGet.mock.calls.filter( ( [ route ] ) => /^nx\//.test( route ) );

describe( 'Edit', () => {
	it.each( [ [ '12', 'nx/12' ], [ '012', 'nx/12' ] ] )( 'requests the notification for id %p', async ( id, route ) => {
		await render( <EditNotification match={ { params: { edit: id } } } location={ {} } /> );
		expect( itemRequests() ).toEqual( [ [ route ] ] );
		expect( mockSetRedirect ).not.toHaveBeenCalled();
	} );

	it.each( [ [ 'abc' ], [ '12abc' ], [ '1.5' ], [ '0' ], [ '-3' ] ] )( 'opens the list for id %p without a request', async ( id ) => {
		await render( <EditNotification match={ { params: { edit: id } } } location={ {} } /> );
		expect( itemRequests() ).toEqual( [] );
		expect( mockSetRedirect ).toHaveBeenCalledWith( { page: 'nx-admin' } );
	} );
} );

describe( 'Duplicate', () => {
	it.each( [ [ 7 ], [ '7' ] ] )( 'requests the notification for _id %p', async ( id ) => {
		await render( <AddNewNotification location={ { state: { duplicate: true, _id: id } } } /> );
		expect( itemRequests() ).toEqual( [ [ 'nx/7' ] ] );
	} );

	it.each( [ [ undefined ], [ 'abc' ], [ 0 ], [ '7x' ] ] )( 'makes no request for _id %p', async ( id ) => {
		await render( <AddNewNotification location={ { state: { duplicate: true, _id: id } } } /> );
		expect( itemRequests() ).toEqual( [] );
	} );
} );
