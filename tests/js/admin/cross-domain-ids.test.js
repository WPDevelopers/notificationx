import { crossDomainIds } from '../../../nxdev/notificationx/admin/crossDomain';

/**
 * The lists in a Cross Domain Notice snippet copied from one notification.
 * A bar went into `active`, where the site never looks for bars.
 */
describe( 'crossDomainIds', () => {
	it.each( [
		[ 'a bar', { source: 'press_bar' }, { pressbar: [ 5 ] } ],
		[ 'a bar with the global queue on', { source: 'press_bar', global_queue: true }, { pressbar: [ 5 ] } ],
		[ 'an Elementor bar', { source: 'press_bar', elementor_id: 9 }, { pressbar: [ 5 ] } ],
		[ 'a popup', { source: 'popup_notification' }, { popup: [ 5 ] } ],
		[ 'a queued notification', { source: 'woocommerce', global_queue: true }, { global: [ 5 ] } ],
		[ 'any other notification', { source: 'woocommerce' }, { active: [ 5 ] } ],
	] )( 'puts %s in its list', ( name, item, expected ) => {
		expect( crossDomainIds( item, 5 ) ).toEqual( expected );
	} );
} );
