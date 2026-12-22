/**
 * Notification list bulk menu: "Regenerate" is offered only to users who can
 * edit notifications (bulk-action/regenerate needs edit_notificationx), at the
 * same place in the menu as before.
 */
import React from 'react';
import ReactDOM from 'react-dom';
import { act } from 'react-dom/test-utils';

let mockContext = {};
let mockSelectOptions = null;

jest.mock( '../../../nxdev/notificationx/hooks', () => ( {
	useNotificationXContext: () => mockContext,
} ) );
jest.mock( '../../../nxdev/notificationx/core/functions', () => ( {
	__esModule: true,
	default: { post: jest.fn(), get: jest.fn(), swal: jest.fn() },
} ) );
jest.mock( '../../../nxdev/notificationx/core/ToasterMsg', () => ( {
	__esModule: true,
	default: {},
} ) );
jest.mock( '../../../nxdev/notificationx/components/NavLink', () => ( props ) => props.children );
jest.mock( '../../../nxdev/notificationx/icons/searchIcon.svg', () => 'search-icon.svg' );
jest.mock( 'copy-to-clipboard', () => jest.fn() );
jest.mock( 'quickbuilder', () => ( { downloadFile: jest.fn() } ) );
jest.mock( 'react-select', () => ( props ) => {
	mockSelectOptions = props.options;
	return null;
} );

import NotificationXItemsMenu from '../../../nxdev/notificationx/admin/NotificationXItemsMenu';

const values = () => mockSelectOptions.map( ( option ) => option.value );

describe( 'bulk menu: Regenerate', () => {
	let container;

	const render = ( context ) => {
		mockContext = context;
		mockSelectOptions = null;
		act( () => {
			ReactDOM.render(
				<NotificationXItemsMenu
					notificationx={ [] }
					status="all"
					perPage={ 20 }
					totalItems={ { all: 0, enabled: 0, disabled: 0 } }
					filteredNotice={ [] }
					updateNotice={ jest.fn() }
					setTotalItems={ jest.fn() }
					setCheckAll={ jest.fn() }
					setReload={ jest.fn() }
					setCurrentPage={ jest.fn() }
					setFilteredNotice={ jest.fn() }
					searchKey=""
					setSearchKey={ jest.fn() }
				/>,
				container
			);
		} );
	};

	beforeEach( () => {
		container = document.createElement( 'div' );
		document.body.appendChild( container );
	} );

	afterEach( () => {
		ReactDOM.unmountComponentAtNode( container );
		container.remove();
	} );

	it( 'is in the menu for users who can edit, at the same place as before', () => {
		render( { createRedirect: false } );
		expect( values() ).toEqual( [ '', 'enable', 'disable', 'regenerate', 'reset', 'delete', 'export' ] );
	} );

	it( 'is not offered to view-only users', () => {
		render( { createRedirect: true } );
		expect( values() ).toEqual( [ '' ] );
	} );

	it( 'keeps Cross Domain Notice where it was for both kinds of user', () => {
		render( { createRedirect: false, is_pro_active: true, xss_data: { a: 1 } } );
		expect( values() ).toEqual( [ '', 'enable', 'disable', 'regenerate', 'xss', 'reset', 'delete', 'export' ] );

		render( { createRedirect: true, is_pro_active: true, xss_data: { a: 1 } } );
		expect( values() ).toEqual( [ '', 'xss' ] );
	} );
} );
