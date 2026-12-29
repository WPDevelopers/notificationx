/**
 * Every builder screen registers the `toast` alert.
 *
 * Quickbuilder calls `context.alerts.toast()` after an `ajax` button (unless it
 * sets `hideSwal`). Without the registration, Exit Intent's Build With
 * Gutenberg Import threw "context.alerts.toast is not a function" in the
 * Quick Builder and on the Edit screen (PR #222 review, finding 1).
 */
import React from 'react';
import ReactDOM from 'react-dom';
import { act } from 'react-dom/test-utils';

const mockRegisterAlert = jest.fn();
jest.mock( 'react-toastify', () => ( { toast: { info: jest.fn(), error: jest.fn(), warning: jest.fn() } } ) );
jest.mock( 'quickbuilder', () => ( {
	FormBuilder: () => null,
	useBuilderContext: () => ( { registerAlert: mockRegisterAlert, registerIcons: () => {} } ),
} ) );
jest.mock( '../../../nxdev/notificationx/components', () => {
	const Pass = ( { children } ) => children || null;
	const Empty = () => null;
	return { Content: Pass, Sidebar: Pass, PublishWidget: Empty, Instructions: Empty, RatingWidget: Empty, ProWidget: Empty };
} );
jest.mock( '../../../nxdev/notificationx/icons', () => {
	const Empty = () => null;
	const names = [ 'SourceIcon', 'DesignIcon', 'ContentIcon', 'DisplayIcon', 'CustomizeIcon', 'FunctionalIcon', 'NecessaryIcon', 'AnalyticsIcon', 'PerformanceIcon', 'UncategorizedIcon', 'ManagerIcon', 'EditIcon', 'ScanHistory', 'DiscoveredCookies' ];
	return names.reduce( ( icons, name ) => ( { ...icons, [ name ]: Empty } ), {} );
} );
jest.mock( '../../../nxdev/notificationx/core/functions', () => ( {
	permissionAlert: () => {},
	proAlert: () => {},
	updateGeneratedCSS: () => {},
} ) );
jest.mock( '../../../nxdev/notificationx/hooks', () => ( { useNotificationXContext: () => ( { setRedirect: () => {} } ) } ) );

// eslint-disable-next-line import/first
import { ToastAlert } from '../../../nxdev/notificationx/core/ToasterMsg';
// eslint-disable-next-line import/first
import CreateNx from '../../../nxdev/notificationx/admin/AddEditNx/CreateNx';
// eslint-disable-next-line import/first
import EditNx from '../../../nxdev/notificationx/admin/AddEditNx/EditNx';
// eslint-disable-next-line import/first
import QuickBuild from '../../../nxdev/notificationx/admin/QuickBuild/QuickBuild';

let container;
beforeEach( () => {
	mockRegisterAlert.mockClear();
	container = document.createElement( 'div' );
	document.body.appendChild( container );
} );
afterEach( () => {
	ReactDOM.unmountComponentAtNode( container );
	container.remove();
} );

const registered = ( element ) => {
	act( () => {
		ReactDOM.render( element, container );
	} );
	return Object.fromEntries( mockRegisterAlert.mock.calls );
};

describe.each( [
	[ 'Add New (CreateNx)', () => <CreateNx setIsLoading={ () => {} } title="" setTitle={ () => {} } /> ],
	[ 'Edit (EditNx)', () => <EditNx setIsLoading={ () => {} } title="" setTitle={ () => {} } setIsUpdated={ () => {} } /> ],
	[ 'Quick Builder', () => <QuickBuild /> ],
] )( '%s', ( name, element ) => {
	it( 'registers the toast alert, so ajax buttons can report their result', () => {
		const alerts = registered( element() );
		expect( alerts.toast ).toBe( ToastAlert );
		expect( typeof alerts.pro_alert ).toBe( 'function' );
		expect( typeof alerts.has_permission_alert ).toBe( 'function' );
	} );
} );

// Exit Intent's Remove (block design) uses it: silent on success, a refusal shows.
it( "the 'none' icon shows nothing; an error still shows", () => {
	window.notificationxTabs = { assets: { admin: '/' } };
	const { toast } = require( 'react-toastify' );
	ToastAlert( 'none', 'Complete' );
	[ toast.info, toast.error, toast.warning ].forEach( ( show ) => expect( show ).not.toHaveBeenCalled() );
	ToastAlert( 'error', 'Not allowed' );
	expect( toast.error ).toHaveBeenCalledTimes( 1 );
} );
