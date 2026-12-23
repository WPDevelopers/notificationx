/**
 * The WPML Translate link carries the notification ID and the nonce the
 * builder config sends (`translate_nonce`).
 */
import translateLink from '../../../nxdev/notificationx/admin/translateLink';

describe( 'translateLink', () => {
	const ajaxurl = 'https://example.org/wp-admin/admin-ajax.php';

	it( 'adds the action, the ID and the nonce', () => {
		const url = new URL( translateLink( ajaxurl, 12, 'abc123' ) );
		expect( url.origin + url.pathname ).toBe( ajaxurl );
		expect( url.searchParams.get( 'action' ) ).toBe( 'nx-translate' );
		expect( url.searchParams.get( 'id' ) ).toBe( '12' );
		expect( url.searchParams.get( '_wpnonce' ) ).toBe( 'abc123' );
	} );

	it( 'sends an empty nonce when the builder has none', () => {
		const url = new URL( translateLink( ajaxurl, '7' ) );
		expect( url.searchParams.get( 'id' ) ).toBe( '7' );
		expect( url.searchParams.get( '_wpnonce' ) ).toBe( '' );
	} );

	it( 'encodes the values', () => {
		const url = new URL( translateLink( ajaxurl, '5&x=1', 'a b' ) );
		expect( url.searchParams.get( 'id' ) ).toBe( '5&x=1' );
		expect( url.searchParams.get( 'x' ) ).toBeNull();
		expect( url.searchParams.get( '_wpnonce' ) ).toBe( 'a b' );
	} );
} );
