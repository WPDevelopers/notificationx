/**
 * Link of the WPML Translate action (`wp_ajax_nx-translate`) for one
 * notification. `nonce` is the `translate_nonce` the builder config sends to
 * users who may translate (see includes/ThirdParty/WPML.php).
 *
 * @param  ajaxurl WordPress admin-ajax.php URL.
 * @param  id      Notification ID.
 * @param  nonce   Nonce from the builder config (`translate_nonce`).
 */
export const translateLink = ( ajaxurl: string, id: number | string, nonce?: string ): string => {
	const params = new URLSearchParams( {
		action: 'nx-translate',
		id: String( id ),
		_wpnonce: nonce || '',
	} );
	return `${ ajaxurl }?${ params.toString() }`;
};

export default translateLink;
