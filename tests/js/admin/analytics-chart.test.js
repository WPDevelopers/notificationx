/**
 * Analytics: the chart, its filters and the counter cards are shown with or
 * without NotificationX Pro (issue #242, G-7.1). The data is the free plugin's
 * own views and clicks, served by its own analytics/get route.
 */
import React from 'react';
import ReactDOM from 'react-dom';
import { act } from 'react-dom/test-utils';
import { MemoryRouter } from 'react-router-dom';

let mockContext = {};

jest.mock( '../../../nxdev/notificationx/hooks', () => ( {
	useNotificationXContext: () => mockContext,
} ) );
jest.mock( '../../../nxdev/notificationx/components', () => ( {
	Header: () => null,
	WrapperWithLoader: ( { children } ) => children,
} ) );
jest.mock( '../../../nxdev/notificationx/core/functions', () => ( {
	__esModule: true,
	default: { post: () => new Promise( () => {} ) },
} ) );
jest.mock( '../../../nxdev/notificationx/admin/Analytics/AnalyticsFilters', () => {
	const mockReact = require( 'react' );
	return {
		__esModule: true,
		default: () => mockReact.createElement( 'div', { className: 'mock-analytics-filters' } ),
		comparisonOptions: {},
	};
} );
// The page reads the date settings through __experimentalGetSettings(), which
// logs a deprecation on current WordPress; that is not what is tested here.
jest.mock( '@wordpress/date', () => ( {
	...jest.requireActual( '@wordpress/date' ),
	__experimentalGetSettings: () => ( { formats: {}, timezone: {} } ),
} ) );
jest.mock( 'react-lazy-with-preload', () => {
	const mockReact = require( 'react' );
	return {
		lazyWithPreload: () => {
			const Chart = () => mockReact.createElement( 'div', { className: 'mock-chart' } );
			Chart.preload = () => {};
			return Chart;
		},
	};
} );

// eslint-disable-next-line import/first
import Analytics from '../../../nxdev/notificationx/admin/Analytics/Analytics';
// eslint-disable-next-line import/first
import AnalyticsForDashboard from '../../../nxdev/notificationx/admin/Analytics/AnalyticsForDashboard';
// eslint-disable-next-line import/first
import AnalyticsCard from '../../../nxdev/notificationx/admin/Analytics/AnalyticsCard';
// eslint-disable-next-line import/first
import AnalyticsHeader from '../../../nxdev/notificationx/admin/Analytics/AnalyticsHeader';

let container;

const render = ( element ) => act( () => {
	ReactDOM.render( <MemoryRouter>{ element }</MemoryRouter>, container );
} );
const context = ( extra ) => ( {
	assets: { admin: '/a/', public: '/p/' },
	state: { analytics: { totalViews: 12, totalClicks: 3, totalCtr: 25 } },
	...extra,
} );

beforeEach( () => {
	// withDocumentTitle() writes the page title into <title>.
	if ( ! document.querySelector( 'title' ) ) {
		document.head.appendChild( document.createElement( 'title' ) );
	}
	container = document.createElement( 'div' );
	document.body.appendChild( container );
} );

afterEach( () => {
	ReactDOM.unmountComponentAtNode( container );
	container.remove();
} );

// is_pro_active as the admin app gets it: wp_localize_script() sends "1" or "".
describe.each( [
	[ 'Analytics page', Analytics, false ],
	[ 'dashboard widget', AnalyticsForDashboard, true ],
] )( '%s', ( _name, Component, isDashboard ) => {
	it.each( [
		[ 'without Pro', '' ],
		[ 'with Pro', '1' ],
	] )( 'shows the chart and its filters %s', ( _label, isPro ) => {
		// analyticsRedirect arrives as "" when the user may read analytics.
		mockContext = context( { is_pro_active: isPro, analyticsRedirect: '' } );
		render( <Component isDashboard={ isDashboard } /> );
		expect( container.querySelector( '.nx-analytics-graph-wrapper .mock-chart' ) ).not.toBeNull();
		expect( container.querySelector( '.mock-analytics-filters' ) ).not.toBeNull();
		expect( container.querySelector( '.nx-stats-tease' ) ).toBeNull();
		expect( container.textContent ).not.toContain( 'Get PRO to Unlock' );
	} );
} );

describe( 'without analytics access', () => {
	it.each( [
		[ 'Analytics page', Analytics ],
		[ 'dashboard widget', AnalyticsForDashboard ],
	] )( '%s mounts no filters or chart while it redirects away', ( _name, Component ) => {
		const setRedirect = jest.fn();
		mockContext = context( { is_pro_active: '', analyticsRedirect: '1', setRedirect } );
		render( <Component /> );
		expect( setRedirect ).toHaveBeenCalledWith( { page: 'nx-admin' } );
		expect( container.querySelector( '.mock-analytics-filters' ) ).toBeNull();
		expect( container.querySelector( '.mock-chart' ) ).toBeNull();
	} );
} );

describe( 'counter cards', () => {
	it( 'link to the Analytics page without Pro', () => {
		mockContext = context( { is_pro_active: '', analyticsRedirect: '' } );
		render( <AnalyticsHeader assetsURL={ { admin: '/a/' } } /> );
		const cards = container.querySelectorAll( '.nx-analytics-counter' );
		expect( cards ).toHaveLength( 3 );
		cards.forEach( ( card ) => {
			expect( card.classList.contains( 'disabled' ) ).toBe( false );
			expect( card.querySelector( 'a' ).getAttribute( 'href' ) ).toMatch( /page=nx-analytics&comparison=(views|clicks|ctr)$/ );
		} );
	} );

	it( 'a card is a working link on its own', () => {
		render( <AnalyticsCard type="views" url="" icon="/i.png" title="Total Views" count={ 7 } /> );
		const card = container.querySelector( '.nx-analytics-counter' );
		expect( card.classList.contains( 'disabled' ) ).toBe( false );
		expect( card.querySelector( 'a' ).getAttribute( 'href' ) ).toBe( '/admin.php?page=nx-analytics&comparison=views' );
		expect( card.textContent ).toContain( '7' );
	} );
} );
