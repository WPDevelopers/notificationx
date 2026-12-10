/**
 * Options from the get-data route.
 *
 * The route answers a list of options, or an empty body when the selected
 * notification has no product list. Since WordPress 7.2, apiFetch resolves an
 * empty body to null (before, it rejected it), so only a list is used.
 *
 * @param {*} res The resolved apiFetch value.
 * @return {Array} The options, or an empty list.
 */
export const toOptionList = ( res ) => ( Array.isArray( res ) ? res : [] );
