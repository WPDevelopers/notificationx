/**
 * Review platform line ("· on Google") on review cards: which notifications
 * get it, which row it goes in (never the stars' row), the Verified Cards
 * Scorecard and Ratings, the cards that never get it (Pro's mobile card, the
 * slim Verified Card), translation, and that "None" changes no markup.
 */
import React from 'react';
import ReactDOM from 'react-dom';
import { act } from 'react-dom/test-utils';
import { setLocaleData, resetLocaleData } from '@wordpress/i18n';
import Theme from '../../../nxdev/notificationx/frontend/themes/Theme';
import GetTemplate from '../../../nxdev/notificationx/frontend/themes/GetTemplate';
import { NotificationProvider } from '../../../nxdev/notificationx/frontend/core/NotificationProvider';
import {
	REVIEW_PLATFORMS,
	getReviewPlatform,
	getReviewPlatforms,
	pickReviewPlatformRow,
	withReviewPlatformDot,
	REVIEW_PLATFORM_DOT_HTML,
} from '../../../nxdev/notificationx/frontend/themes/helpers/ReviewPlatform';
import { renderCard } from './card-size-render';
import { installHooks } from '../helpers';

// Free lists WordPress.org only. Google comes from NotificationX Pro through
// this filter (its nxdev/frontend-themes/features/reviewPlatform.ts); the tests
// add it the same way.
const FILTER = 'nx_frontend_review_platforms';
const GOOGLE_PLATFORM = { name: 'Google', sources: [ 'google_reviews' ], apartFromStars: true };
let hooks;
const originalWp = window.wp;
beforeEach( () => {
	hooks = installHooks();
	hooks.addFilter( FILTER, 'test/google', ( platforms ) => ( { ...platforms, google: GOOGLE_PLATFORM } ) );
} );
afterEach( () => {
	window.wp = originalWp;
} );

const frontendContext = {
	rest: { root: 'https://example.org/wp-json/', namespace: 'notificationx/v1', omit_credentials: false },
	getTime: () => ( { fromNow: ( withoutSuffix ) => ( withoutSuffix ? '2 days' : '2 days ago' ) } ),
	state: { is_pro: false },
};

// Templates as Types/Reviews.php and Extensions/Google/GoogleReviews.php set them.
const WP = {
	'total-rated': { first_param: 'tag_rated', second_param: 'people rated', third_param: 'tag_plugin_name', fourth_param: 'tag_rating' },
	reviewed: { first_param: 'tag_username', second_param: 'just reviewed', third_param: 'tag_plugin_name', fourth_param: 'tag_rating' },
	review_saying: {
		first_param: 'tag_username',
		second_param: 'saying',
		third_param: 'tag_title',
		review_fourth_param: 'about',
		fifth_param: 'tag_plugin_name',
		sixth_param: 'tag_custom',
		custom_sixth_param: 'Try it now',
	},
	'review-comment': { first_param: 'tag_username', second_param: 'just reviewed', third_param: 'tag_plugin_review', fourth_param: 'tag_rating' },
	'review-comment-2': { first_param: 'tag_username', second_param: 'just reviewed', third_param: 'tag_plugin_review', fourth_param: 'tag_rating' },
	'review-comment-3': { first_param: 'tag_username', second_param: 'just reviewed', third_param: 'tag_plugin_review', fourth_param: 'tag_time' },
	'vc-scorecard': {
		first_param: 'tag_username',
		second_param: 'on',
		third_param: 'tag_plugin_name',
		fourth_param: 'tag_rating',
		fifth_param: 'tag_plugin_review',
		sixth_param: 'tag_title',
	},
	'vc-ratings': { first_param: 'tag_rated', second_param: 'people rated', third_param: 'tag_plugin_name' },
};
const GOOGLE = {
	'total-rated': { first_param: 'tag_rated', second_param: 'people rated', third_param: 'tag_place_name', fourth_param: 'tag_rating' },
	reviewed: { first_param: 'tag_username', second_param: 'just reviewed', third_param: 'tag_place_name', fourth_param: 'tag_rating' },
	'review-comment': { first_param: 'tag_username', second_param: 'just reviewed', third_param: 'tag_place_review', fourth_param: 'tag_time' },
	'review-comment-2': { first_param: 'tag_username', second_param: 'just reviewed', third_param: 'tag_place_review', fourth_param: 'tag_time' },
	'review-comment-3': { first_param: 'tag_username', second_param: 'just reviewed', third_param: 'tag_place_review', fourth_param: 'tag_time' },
	maps_theme: { first_param: 'tag_rated', second_param: 'people rated', third_param: 'tag_place_name', fourth_param: 'tag_rating' },
	'vc-scorecard': {
		first_param: 'tag_username',
		second_param: 'on',
		third_param: 'tag_place_name',
		fourth_param: 'tag_rating',
		fifth_param: 'tag_place_review',
	},
	'vc-ratings': { first_param: 'tag_rated', second_param: 'reviews', third_param: 'tag_place_name', fourth_param: 'tag_rating' },
};

const wpConfig = ( layout, extra = {} ) => config( `reviews_${ layout }`, 'wp_reviews', WP[ layout ], extra );
const googleConfig = ( layout, extra = {} ) => config( `google_reviews_${ layout }`, 'google_reviews', GOOGLE[ layout ], extra );

function config( themes, source, tmpl, extra ) {
	const settings = {
		nx_id: 7,
		id: 7,
		themes,
		source,
		type: 'reviews',
		position: 'bottom_left',
		close_button: true,
		link_type: 'review_page',
		image_shape: 'circle',
		'notification-template': tmpl,
		...extra,
	};
	if ( ! settings.template_adv ) {
		settings.template = GetTemplate( settings );
	}
	return settings;
}

const entry = ( extra = {} ) => ( {
	nx_id: 7,
	username: 'Maria Lopez',
	rated: '120',
	plugin_name: 'NotificationX',
	place_name: 'WPDeveloper',
	plugin_review: 'Works well.',
	place_review: 'Friendly team.',
	title: 'Great plugin',
	rating: '4',
	updated_at: '2026-12-18 10:00:00',
	image_data: { url: 'https://example.org/i.png', alt: '' },
	link: 'https://example.org/review',
	...extra,
} );

const matchMedia = ( matches ) => ( query ) => ( {
	matches,
	media: query,
	addEventListener() {},
	removeEventListener() {},
	addListener() {},
	removeListener() {},
} );

let container;
const originalMatchMedia = window.matchMedia;
beforeEach( () => {
	window.matchMedia = matchMedia( false );
	container = document.createElement( 'div' );
	document.body.appendChild( container );
} );
afterEach( () => {
	act( () => {
		ReactDOM.unmountComponentAtNode( container );
	} );
	container.remove();
	if ( originalMatchMedia ) {
		window.matchMedia = originalMatchMedia;
	} else {
		delete window.matchMedia;
	}
	resetLocaleData( undefined, 'notificationx' );
} );

const renderTheme = ( settings, data = entry(), extra = {} ) => {
	act( () => {
		ReactDOM.render(
			<NotificationProvider value={ frontendContext }>
				<Theme config={ settings } data={ data } id="nx-rp" dispatch={ () => {} } { ...extra } />
			</NotificationProvider>,
			container
		);
	} );
	return container.innerHTML;
};

const lines = () => container.querySelectorAll( '.nx-review-platform' );
const ROWS = [ '.nx-first-row', '.nx-second-row', '.nx-third-row' ];
// The row (0, 1, 2) holding the line, or -1.
const lineRow = () => ROWS.findIndex( ( selector ) => container.querySelector( `${ selector } .nx-review-platform` ) );

describe( 'getReviewPlatform', () => {
	it( 'returns each platform for its own source', () => {
		expect( getReviewPlatform( { review_platform: 'wordpress_org', source: 'wp_reviews' } ) ).toEqual( { id: 'wordpress_org', name: 'WordPress.org', apartFromStars: false } );
		expect( getReviewPlatform( { review_platform: 'google', source: 'google_reviews' } ) ).toEqual( { id: 'google', name: 'Google', apartFromStars: true } );
	} );

	it.each( [
		[ 'none', 'wp_reviews' ],
		[ 'google', 'wp_reviews' ],
		[ 'wordpress_org', 'google_reviews' ],
		[ 'google', 'woo_reviews' ],
		[ 'google', 'zapier_reviews' ],
		[ 'wordpress_org', 'reviewx' ],
		[ 'facebook', 'wp_reviews' ],
		[ '', 'wp_reviews' ],
		[ 'constructor', 'wp_reviews' ],
		[ '__proto__', 'wp_reviews' ],
		[ 'toString', 'google_reviews' ],
		[ [ 'google' ], 'google_reviews' ],
		[ { id: 'google' }, 'google_reviews' ],
		[ undefined, 'google_reviews' ],
		[ null, 'google_reviews' ],
		[ 'google', undefined ],
	] )( '%p for %p gives no line', ( review_platform, source ) => {
		expect( getReviewPlatform( { review_platform, source } ) ).toBeNull();
	} );

	it( 'handles a missing config', () => {
		expect( getReviewPlatform( undefined ) ).toBeNull();
		expect( getReviewPlatform( null ) ).toBeNull();
	} );

	it( 'knows only WordPress.org without an add-on', () => {
		expect( Object.keys( REVIEW_PLATFORMS ) ).toEqual( [ 'wordpress_org' ] );
		for ( const wp of [ undefined, {} ] ) {
			window.wp = wp;
			expect( getReviewPlatform( { review_platform: 'google', source: 'google_reviews' } ) ).toBeNull();
			expect( getReviewPlatform( { review_platform: 'wordpress_org', source: 'wp_reviews' } )?.name ).toBe( 'WordPress.org' );
		}
	} );
} );

describe( 'nx_frontend_review_platforms', () => {
	const add = ( callback ) => hooks.addFilter( FILTER, 'test/more', callback );

	it( 'adds a platform for its own source', () => {
		add( ( platforms ) => ( { ...platforms, example: { name: 'Example', sources: [ 'example_reviews' ] } } ) );
		expect( Object.keys( getReviewPlatforms() ) ).toEqual( [ 'wordpress_org', 'google', 'example' ] );
		expect( getReviewPlatform( { review_platform: 'example', source: 'example_reviews' } ) ).toEqual( { id: 'example', name: 'Example', apartFromStars: false } );
		expect( getReviewPlatform( { review_platform: 'example', source: 'wp_reviews' } ) ).toBeNull();
	} );

	it( 'cannot change or remove a built-in platform, and drops broken entries', () => {
		add( () => ( {
			wordpress_org: { name: 'Changed', sources: [ 'woo_reviews' ] },
			no_name: { sources: [ 'woo_reviews' ] },
			no_sources: { name: 'X' },
			'Bad id': { name: 'X', sources: [ 'woo_reviews' ] },
			nothing: null,
		} ) );
		expect( getReviewPlatforms() ).toEqual( REVIEW_PLATFORMS );
	} );

	it( 'keeps the built-in platforms when a filter returns no list or throws', () => {
		add( () => undefined );
		expect( getReviewPlatforms() ).toEqual( REVIEW_PLATFORMS );
		const error = jest.spyOn( console, 'error' ).mockImplementation( () => {} );
		add( () => {
			throw new Error( 'broken' );
		} );
		expect( getReviewPlatforms() ).toEqual( REVIEW_PLATFORMS );
		error.mockRestore();
	} );

	it( 'is not run for a card without a platform', () => {
		const callback = jest.fn( ( platforms ) => platforms );
		add( callback );
		getReviewPlatform( { source: 'wp_reviews' } );
		getReviewPlatform( { review_platform: 'none', source: 'wp_reviews' } );
		expect( callback ).not.toHaveBeenCalled();
	} );
} );

describe( 'withReviewPlatformDot', () => {
	const DOT = REVIEW_PLATFORM_DOT_HTML;
	it( 'ends a plain row with the dot, without the trailing space', () => {
		expect( withReviewPlatformDot( 'NotificationX ' ) ).toBe( `NotificationX${ DOT }` );
		expect( withReviewPlatformDot( 'NotificationX' ) ).toBe( `NotificationX${ DOT }` );
	} );
	it( 'puts the dot before the closing </p> of an Advanced Template row', () => {
		expect( withReviewPlatformDot( '<p>2 days ago </p>' ) ).toBe( `<p>2 days ago${ DOT }</p>` );
		expect( withReviewPlatformDot( '<p>2 days ago</p> ' ) ).toBe( `<p>2 days ago${ DOT }</p>` );
		expect( withReviewPlatformDot( '<P>2 days ago</P>' ) ).toBe( `<P>2 days ago${ DOT }</p>` );
	} );
	it( 'drops the &nbsp; the editor saves for a trailing space', () => {
		expect( withReviewPlatformDot( '<p>Maria just reviewed&nbsp;</p>' ) ).toBe( `<p>Maria just reviewed${ DOT }</p>` );
		expect( withReviewPlatformDot( '<p>Maria just reviewed &#160;</p>' ) ).toBe( `<p>Maria just reviewed${ DOT }</p>` );
		expect( withReviewPlatformDot( 'NotificationX&nbsp;' ) ).toBe( `NotificationX${ DOT }` );
	} );
	it( 'only looks at a </p> that ends the row', () => {
		expect( withReviewPlatformDot( '<p>a</p> b' ) ).toBe( `<p>a</p> b${ DOT }` );
		expect( withReviewPlatformDot( '<p>a</p><p>b</p>' ) ).toBe( `<p>a</p><p>b${ DOT }</p>` );
	} );
} );

describe( 'pickReviewPlatformRow', () => {
	it( 'prefers the time row', () => {
		expect( pickReviewPlatformRow( [ '{{username}} just reviewed', '<span>{{plugin_name}}</span>', '<span>{{time}}</span>' ] ) ).toBe( 2 );
	} );

	it( 'else the plugin, place or product name row', () => {
		expect( pickReviewPlatformRow( [ '{{rated}} people rated', '<span>{{plugin_name}}</span>', '{{rating}}' ] ) ).toBe( 1 );
		expect( pickReviewPlatformRow( [ 'a', '{{place_name}}', '{{rating}}' ] ) ).toBe( 1 );
		expect( pickReviewPlatformRow( [ 'a', '{{product_title}}' ] ) ).toBe( 1 );
	} );

	it( 'else the first row', () => {
		expect( pickReviewPlatformRow( [ '{{username}} just reviewed', '{{plugin_review}}', '{{rating}}' ] ) ).toBe( 0 );
	} );

	it( 'reads Advanced Template tags (tag_ prefix, spaces)', () => {
		expect( pickReviewPlatformRow( [ '{{tag_username}}', '{{ tag_time }}' ] ) ).toBe( 1 );
		expect( pickReviewPlatformRow( [ '{{tag_username}}', '{{tag_plugin_name}}' ] ) ).toBe( 1 );
	} );

	it( 'never picks a row with the stars', () => {
		expect( pickReviewPlatformRow( [ '{{rating}} {{time}}', '{{plugin_name}}' ] ) ).toBe( -1 );
		expect( pickReviewPlatformRow( [ '{{plugin_name}} {{tag_rating}}', 'x' ] ) ).toBe( -1 );
		expect( pickReviewPlatformRow( [ '{{rating}} {{username}}' ] ) ).toBe( -1 );
	} );

	it( 'apart from the stars: also not right above or below the star row', () => {
		const above = [ '{{rated}} people rated', '<span>{{place_name}}</span>', '{{rating}}' ];
		expect( pickReviewPlatformRow( above ) ).toBe( 1 );
		expect( pickReviewPlatformRow( above, true ) ).toBe( -1 );
		const below = [ '{{rating}}', '<span>{{place_name}}</span>', 'x' ];
		expect( pickReviewPlatformRow( below ) ).toBe( 1 );
		expect( pickReviewPlatformRow( below, true ) ).toBe( -1 );
		expect( pickReviewPlatformRow( [ '{{username}}', '{{tag_rating}}', '{{time}}' ], true ) ).toBe( -1 );
		// Two rows away is fine.
		expect( pickReviewPlatformRow( [ '{{rating}}', 'x', '{{time}}' ], true ) ).toBe( 2 );
		expect( pickReviewPlatformRow( [ '{{username}}', '{{place_review}}', '{{time}}' ], true ) ).toBe( 2 );
	} );

	it( 'gives -1 for no rows', () => {
		expect( pickReviewPlatformRow( [] ) ).toBe( -1 );
		expect( pickReviewPlatformRow( undefined ) ).toBe( -1 );
	} );
} );

describe( 'classic review cards', () => {
	it.each( [
		[ 'total-rated', 1, 'NotificationX · on WordPress.org' ],
		[ 'reviewed', 1, 'NotificationX · on WordPress.org' ],
		[ 'review_saying', 1, 'NotificationX · on WordPress.org' ],
		[ 'review-comment', 0, 'Maria Lopez just reviewed · on WordPress.org' ],
		[ 'review-comment-2', 0, 'Maria Lopez just reviewed · on WordPress.org' ],
		[ 'review-comment-3', 2, '2 days ago · on WordPress.org' ],
	] )( 'WordPress.org %s: row %i', ( layout, row, text ) => {
		renderTheme( wpConfig( layout, { review_platform: 'wordpress_org', disable_powered_by: true } ) );
		expect( lines() ).toHaveLength( 1 );
		expect( lineRow() ).toBe( row );
		expect( container.querySelector( ROWS[ row ] ).textContent.replace( /\s+/g, ' ' ).trim() ).toBe( text );
	} );

	it.each( [
		[ 'review-comment', 2, '2 days ago · on Google' ],
		[ 'review-comment-2', 2, '2 days ago · on Google' ],
		[ 'review-comment-3', 2, '2 days ago · on Google' ],
	] )( 'Google %s: row %i', ( layout, row, text ) => {
		renderTheme( googleConfig( layout, { review_platform: 'google', disable_powered_by: true } ) );
		expect( lines() ).toHaveLength( 1 );
		expect( lineRow() ).toBe( row );
		expect( container.querySelector( ROWS[ row ] ).textContent.replace( /\s+/g, ' ' ).trim() ).toBe( text );
	} );

	// Google's brand rule: no stars by the Google name. These layouts would put
	// the line in the row right above the stars.
	it.each( [ 'total-rated', 'reviewed', 'maps_theme' ] )( 'Google %s: no line, the same markup as None', ( layout ) => {
		const without = renderTheme( googleConfig( layout ) );
		expect( renderTheme( googleConfig( layout, { review_platform: 'google' } ) ) ).toBe( without );
		expect( lines() ).toHaveLength( 0 );
	} );

	it( 'Google with an edited template: shown when the stars are not next to the line', () => {
		// reviewed with the time instead of the rating: no stars at all.
		renderTheme( googleConfig( 'reviewed', { review_platform: 'google', disable_powered_by: true, 'notification-template': { ...GOOGLE.reviewed, fourth_param: 'tag_time' } } ) );
		expect( lineRow() ).toBe( 2 );
		// Stars in row 1, the time in row 3: two rows apart.
		const settings = googleConfig( 'review-comment-3', { review_platform: 'google' } );
		settings.template = [ '{{rating}}', '{{username}} just reviewed', '{{time}}' ];
		renderTheme( settings );
		expect( lineRow() ).toBe( 2 );
		// Stars in row 2, the time in row 3: right below the stars.
		settings.template = [ '{{username}}', '{{rating}}', '{{time}}' ];
		renderTheme( settings );
		expect( lines() ).toHaveLength( 0 );
	} );

	it( 'WordPress.org keeps the row right above the stars', () => {
		for ( const layout of [ 'total-rated', 'reviewed' ] ) {
			renderTheme( wpConfig( layout, { review_platform: 'wordpress_org' } ) );
			expect( lineRow() ).toBe( 1 );
		}
	} );

	it( 'comes before the "powered by" mark in the last row', () => {
		renderTheme( googleConfig( 'review-comment-3', { review_platform: 'google' } ) );
		const row = container.querySelector( '.nx-third-row' );
		const parts = Array.from( row.children );
		const line = parts.findIndex( ( el ) => el.classList.contains( 'nx-review-platform' ) );
		expect( line ).toBeGreaterThan( 0 );
		expect( parts.length ).toBeGreaterThan( line + 1 );
		expect( row.textContent ).toContain( 'NotificationX' );
	} );

	it( 'is never in the row with the stars', () => {
		for ( const layout of [ 'total-rated', 'reviewed', 'review-comment', 'review-comment-2' ] ) {
			renderTheme( wpConfig( layout, { review_platform: 'wordpress_org' } ) );
			const starRow = container.querySelector( 'svg' ).closest( 'p' );
			expect( starRow.querySelector( '.nx-review-platform' ) ).toBeNull();
		}
	} );

	it( 'hides the dot from screen readers and reads "on WordPress.org"', () => {
		renderTheme( wpConfig( 'reviewed', { review_platform: 'wordpress_org' } ) );
		const line = lines()[ 0 ];
		expect( line.className ).toBe( 'nx-review-platform nx-review-platform-wordpress_org' );
		// Not a span: theme rules that style the template's spans by position must not reach it.
		expect( line.tagName ).toBe( 'BDI' );
		expect( line.parentElement.tagName ).toBe( 'P' );
		expect( line.textContent ).toBe( 'on WordPress.org' );
		const dots = line.parentElement.querySelectorAll( '.nx-review-platform-sep' );
		expect( dots ).toHaveLength( 1 );
		expect( dots[ 0 ].tagName ).toBe( 'BDI' );
		expect( dots[ 0 ].getAttribute( 'aria-hidden' ) ).toBe( 'true' );
		expect( dots[ 0 ].textContent ).toBe( '\u00A0·' );
	} );

	// The rows are flex boxes: a line that doesn't fit moves to a new row as a
	// whole. The dot ends the text before it, so that new row starts with "on".
	it.each( [
		[ 'total-rated', 'NotificationX' ],
		[ 'reviewed', 'NotificationX' ],
		[ 'review_saying', 'NotificationX' ],
		[ 'review-comment', 'Maria Lopez just reviewed' ],
		[ 'review-comment-2', 'Maria Lopez just reviewed' ],
		[ 'review-comment-3', '2 days ago' ],
	] )( '%s: the dot ends the text before the line, joined by a no-break space', ( layout, before ) => {
		renderTheme( wpConfig( layout, { review_platform: 'wordpress_org' } ) );
		const line = lines()[ 0 ];
		const text = line.previousElementSibling;
		expect( text.tagName ).toBe( 'SPAN' );
		const dot = text.lastChild;
		expect( dot.className ).toBe( 'nx-review-platform-sep' );
		expect( dot.textContent ).toBe( '\u00A0·' );
		// One space before the dot: the template's own trailing space is dropped.
		expect( text.textContent ).toMatch( /\S\u00A0·$/ );
		expect( text.textContent.replace( /\s+/g, ' ' ).trim() ).toBe( `${ before } ·` );
		expect( line.querySelector( '.nx-review-platform-sep' ) ).toBeNull();
	} );

	// Hidden with the name at 576px and below: no text of its own is left beside them.
	it( 'leaves no text outside the name and the dot in row 2', () => {
		renderTheme( wpConfig( 'reviewed', { review_platform: 'wordpress_org' } ) );
		const text = lines()[ 0 ].previousElementSibling;
		const loose = Array.from( text.childNodes ).filter( ( n ) => n.nodeType === Node.TEXT_NODE ).map( ( n ) => n.textContent ).join( '' );
		expect( loose.trim() ).toBe( '' );
		expect( loose ).not.toContain( '\u00A0' );
	} );

	it( 'adds no dot to the other rows', () => {
		renderTheme( wpConfig( 'review-comment-3', { review_platform: 'wordpress_org' } ) );
		expect( container.querySelectorAll( '.nx-review-platform-sep' ) ).toHaveLength( 1 );
	} );

	it( 'follows a custom template: the name row when the time is not shown', () => {
		renderTheme(
			wpConfig( 'review-comment-3', {
				review_platform: 'wordpress_org',
				'notification-template': { ...WP[ 'review-comment-3' ], third_param: 'tag_plugin_name', fourth_param: 'tag_custom', custom_fourth_param: 'Thanks' },
			} )
		);
		expect( lineRow() ).toBe( 1 );
	} );

	it( 'shows nothing when the chosen row holds the stars', () => {
		// The time row is also the star row: no line anywhere.
		const settings = wpConfig( 'review-comment-3', { review_platform: 'wordpress_org' } );
		settings.template = [ '{{username}} just reviewed', '{{plugin_review}}', '{{rating}} {{time}}' ];
		renderTheme( settings );
		expect( lines() ).toHaveLength( 0 );
	} );

	it( 'Advanced Template: the line goes in the time line', () => {
		const settings = wpConfig( 'reviewed', { review_platform: 'wordpress_org', template_adv: true } );
		settings.template = [ '{{tag_username}} rated {{tag_plugin_name}}', '{{tag_rating}}', '{{tag_time}}' ];
		renderTheme( settings );
		expect( lines() ).toHaveLength( 1 );
		expect( lineRow() ).toBe( 2 );
		expect( container.querySelector( '.notificationx-content.adv-template' ) ).not.toBeNull();
	} );

	describe( 'Advanced Template rows saved as "<p>…</p>"', () => {
		// The builder saves one "<p>…</p>" per line (fields/AdvancedTemplate.tsx),
		// a trailing space as &nbsp;.
		const rows = [ '<p>{{tag_username}} just reviewed&nbsp;</p>', '<p>{{tag_plugin_review}}</p>', '<p>{{tag_rating}}</p>' ];

		it.each( [ 'review-comment', 'review-comment-2', 'review-comment-3' ] )( '%s: the dot ends the text inside the row\'s <p>', ( layout ) => {
			const settings = wpConfig( layout, { review_platform: 'wordpress_org', template_adv: true } );
			settings.template = [ ...rows ];
			renderTheme( settings );
			const dots = container.querySelectorAll( '.nx-review-platform-sep' );
			expect( dots ).toHaveLength( 1 );
			expect( lines() ).toHaveLength( 1 );
			// Inside the template's own <p>, right after its text: never after the </p> on a line of its own.
			const inner = dots[ 0 ].parentElement;
			expect( inner.tagName ).toBe( 'P' );
			expect( inner.closest( '.notificationx-content > p' ) ).not.toBe( inner );
			expect( dots[ 0 ].nextSibling ).toBeNull();
			// One no-break space before the dot (its own), not two.
			expect( inner.textContent ).toMatch( /[^\s\u00A0]\u00A0·$/ );
		} );

		it( 'adds the same markup as before to a row without a closing </p>', () => {
			const settings = wpConfig( 'reviewed', { review_platform: 'wordpress_org', template_adv: true } );
			settings.template = [ '{{tag_username}} rated {{tag_plugin_name}}', '{{tag_rating}}', '{{tag_time}} ' ];
			renderTheme( settings );
			const dot = container.querySelector( '.nx-review-platform-sep' );
			expect( dot.parentElement.tagName ).toBe( 'SPAN' );
			expect( dot.previousSibling.textContent ).not.toMatch( /\s$/ );
		} );
	} );

	it( 'Advanced Template with the stars on the only line: no line', () => {
		const settings = wpConfig( 'reviewed', { review_platform: 'wordpress_org', template_adv: true } );
		settings.template = [ '{{tag_rating}} {{tag_username}} {{tag_time}}' ];
		renderTheme( settings );
		expect( lines() ).toHaveLength( 0 );
	} );

	it( 'add-on row filters see the line too: rows are read after nx_frontend_template_row', () => {
		// pickReviewPlatformRow reads the filtered rows; a plain render is enough here.
		renderTheme( googleConfig( 'review-comment-3', { review_platform: 'google' } ) );
		expect( lineRow() ).toBe( 2 );
	} );
} );

describe( '"None" and invalid values change nothing', () => {
	const cases = [
		[ 'WordPress.org reviewed', () => wpConfig( 'reviewed' ) ],
		[ 'WordPress.org review-comment-3', () => wpConfig( 'review-comment-3' ) ],
		[ 'Google total-rated', () => googleConfig( 'total-rated' ) ],
		[ 'Google maps_theme', () => googleConfig( 'maps_theme' ) ],
		[ 'WordPress.org Scorecard', () => wpConfig( 'vc-scorecard' ) ],
		[ 'WordPress.org Ratings', () => wpConfig( 'vc-ratings' ) ],
		[ 'Google Ratings', () => googleConfig( 'vc-ratings' ) ],
	];

	it.each( cases )( '%s: none, unknown, wrong source and missing give the same markup', ( name, make ) => {
		const without = renderTheme( make() );
		for ( const review_platform of [ 'none', 'facebook', '<b>x</b>', 'google_x', '' ] ) {
			expect( renderTheme( { ...make(), review_platform } ) ).toBe( without );
		}
		const wrongSource = make().source === 'wp_reviews' ? 'google' : 'wordpress_org';
		expect( renderTheme( { ...make(), review_platform: wrongSource } ) ).toBe( without );
		expect( without ).not.toContain( 'nx-review-platform' );
	} );

	it( 'other review sources never get it', () => {
		const woo = config( 'woo_reviews_reviewed', 'woo_reviews', { ...WP.reviewed, third_param: 'tag_product_title' }, { review_platform: 'google' } );
		renderTheme( woo );
		expect( lines() ).toHaveLength( 0 );
		const zapier = config( 'reviews_reviewed', 'zapier_reviews', WP.reviewed, { review_platform: 'wordpress_org' } );
		renderTheme( zapier );
		expect( lines() ).toHaveLength( 0 );
	} );
} );

describe( 'Verified Cards', () => {
	it( 'Scorecard: under the time, top right, no dot', () => {
		renderTheme( wpConfig( 'vc-scorecard', { review_platform: 'wordpress_org' } ) );
		const card = container.querySelector( '.nx-vc-card.nx-vc-scorecard' );
		expect( card.classList.contains( 'has-time' ) ).toBe( true );
		expect( card.classList.contains( 'has-review-platform' ) ).toBe( true );
		const corner = card.querySelector( '.nx-vc-time.nx-vc-time-platform' );
		expect( corner.querySelector( '.nx-vc-time-text' ).textContent ).toBe( '2 days ago' );
		expect( corner.querySelector( '.nx-review-platform' ).textContent ).toBe( 'on WordPress.org' );
		expect( corner.querySelector( '.nx-review-platform-sep' ) ).toBeNull();
		expect( lines() ).toHaveLength( 1 );
		// Not in the "on <place>" line and not in the stars' row.
		expect( card.querySelector( '.nx-vc-on .nx-review-platform' ) ).toBeNull();
		expect( card.querySelector( '.nx-vc-rate .nx-review-platform' ) ).toBeNull();
	} );

	it( 'Google Scorecard: no line (the corner is right above the stars), the same markup as None', () => {
		const without = renderTheme( googleConfig( 'vc-scorecard' ) );
		expect( renderTheme( googleConfig( 'vc-scorecard', { review_platform: 'google' } ) ) ).toBe( without );
		expect( container.querySelector( '.nx-vc-scorecard .nx-vc-rate' ) ).not.toBeNull();
		expect( lines() ).toHaveLength( 0 );
	} );

	it( 'Google Scorecard without a rating (no stars): the line shows in the corner', () => {
		renderTheme( googleConfig( 'vc-scorecard', { review_platform: 'google' } ), entry( { rating: '' } ) );
		expect( container.querySelector( '.nx-vc-rate' ) ).toBeNull();
		expect( container.querySelector( '.nx-vc-time-platform .nx-review-platform' ).textContent ).toBe( 'on Google' );
	} );

	it( 'Scorecard without a time still shows the line in the corner', () => {
		renderTheme( wpConfig( 'vc-scorecard', { review_platform: 'wordpress_org' } ), entry( { updated_at: '' } ) );
		const corner = container.querySelector( '.nx-vc-time.nx-vc-time-platform' );
		expect( corner.querySelector( '.nx-vc-time-text' ) ).toBeNull();
		expect( corner.textContent ).toBe( 'on WordPress.org' );
	} );

	it( 'Ratings: under the label in the left column, away from the stars', () => {
		renderTheme( wpConfig( 'vc-ratings', { review_platform: 'wordpress_org' } ) );
		const left = container.querySelector( '.nx-vc-rt-left' );
		const labels = left.querySelectorAll( '.nx-vc-label' );
		expect( labels[ labels.length - 1 ].classList.contains( 'nx-vc-rt-platform' ) ).toBe( true );
		expect( labels[ labels.length - 1 ].textContent ).toBe( 'on WordPress.org' );
		expect( container.querySelector( '.nx-vc-rt-right .nx-review-platform' ) ).toBeNull();
	} );

	it( 'Google Ratings: no line (the left column is beside the stars), the same markup as None', () => {
		const without = renderTheme( googleConfig( 'vc-ratings' ), entry( { rating: '4.7' } ) );
		expect( renderTheme( googleConfig( 'vc-ratings', { review_platform: 'google' } ), entry( { rating: '4.7' } ) ) ).toBe( without );
		expect( container.querySelector( '.nx-vc-ratings.is-average' ) ).not.toBeNull();
		expect( lines() ).toHaveLength( 0 );
	} );

	it( 'Ratings with no count or label: the left column holds only the line', () => {
		renderTheme( wpConfig( 'vc-ratings', { review_platform: 'wordpress_org', 'notification-template': { first_param: 'tag_custom', custom_first_param: '', second_param: '', third_param: 'tag_plugin_name' } } ) );
		const left = container.querySelector( '.nx-vc-rt-left' );
		expect( left.textContent ).toBe( 'on WordPress.org' );
	} );

	it( 'the slim card (480px and below) has no line', () => {
		window.matchMedia = matchMedia( true );
		renderTheme( googleConfig( 'vc-scorecard', { review_platform: 'google' } ) );
		expect( container.querySelector( '.nx-vc-slim' ) ).not.toBeNull();
		expect( lines() ).toHaveLength( 0 );
		renderTheme( googleConfig( 'vc-ratings', { review_platform: 'google' } ) );
		expect( lines() ).toHaveLength( 0 );
	} );
} );

describe( "Pro's mobile card (is_mobile)", () => {
	it.each( [
		[ 'classic', () => wpConfig( 'reviewed', { review_platform: 'wordpress_org' } ) ],
		[ 'Verified Card rows', () => googleConfig( 'vc-scorecard', { review_platform: 'google' } ) ],
	] )( '%s: no line', ( name, make ) => {
		renderTheme( make(), entry(), { is_mobile: true } );
		expect( container.querySelector( '.notificationx-content' ) ).not.toBeNull();
		expect( lines() ).toHaveLength( 0 );
	} );
} );

describe( 'Card Size', () => {
	it.each( [ 'compact', 'large' ] )( '%s keeps its class and scale; the line is inside the card', ( size ) => {
		const html = renderCard( 'reviews_reviewed', { card_size: size, review_platform: 'wordpress_org' } );
		const without = renderCard( 'reviews_reviewed', { card_size: size } );
		const holder = document.createElement( 'div' );
		holder.innerHTML = html;
		const item = holder.querySelector( `.notification-item.nx-card-size-${ size }` );
		expect( item ).not.toBeNull();
		expect( item.querySelector( '.nx-second-row .nx-review-platform' ) ).not.toBeNull();
		// The only differences are the dot and the line.
		const dot = html.match( /<bdi class="nx-review-platform-sep" aria-hidden="true">&nbsp;·<\/bdi>/g );
		const line = html.match( / <bdi class="nx-review-platform nx-review-platform-wordpress_org">on WordPress\.org<\/bdi>/g );
		expect( dot ).toHaveLength( 1 );
		expect( line ).toHaveLength( 1 );
		expect( html.replace( dot[ 0 ], '' ).replace( line[ 0 ], '' ) ).toBe( without );
	} );
} );

describe( 'translation', () => {
	it( 'translates "on %s" around the name; the name stays as it is', () => {
		setLocaleData( { 'review platform: on Google\u0004on %s': [ 'auf %s' ] }, 'notificationx' );
		renderTheme( googleConfig( 'review-comment', { review_platform: 'google' } ) );
		expect( lines()[ 0 ].textContent ).toBe( 'auf Google' );
	} );

	it( 'word order can change ("%s\'da")', () => {
		setLocaleData( { 'review platform: on Google\u0004on %s': [ "%s'da" ] }, 'notificationx' );
		renderTheme( wpConfig( 'reviewed', { review_platform: 'wordpress_org' } ) );
		expect( lines()[ 0 ].textContent ).toBe( "WordPress.org'da" );
	} );

	it( 'a translation is text, never markup', () => {
		setLocaleData( { 'review platform: on Google\u0004on %s': [ '<img src=x onerror=alert(1)>%s' ] }, 'notificationx' );
		renderTheme( googleConfig( 'review-comment', { review_platform: 'google' } ) );
		expect( lines()[ 0 ].querySelector( 'img' ) ).toBeNull();
		expect( lines()[ 0 ].textContent ).toBe( '<img src=x onerror=alert(1)>Google' );
	} );
} );

describe( 'RTL', () => {
	it( 'the markup is the same; the row direction mirrors it', () => {
		const ltr = renderTheme( wpConfig( 'reviewed', { review_platform: 'wordpress_org' } ) );
		container.setAttribute( 'dir', 'rtl' );
		const rtl = renderTheme( wpConfig( 'reviewed', { review_platform: 'wordpress_org' } ) );
		expect( rtl ).toBe( ltr );
		// The line is the last part of its row, after the name.
		const row = container.querySelector( '.nx-second-row' );
		expect( row.lastElementChild.classList.contains( 'nx-review-platform' ) ).toBe( true );
	} );
} );
