import { __ } from "@wordpress/i18n";
import { useState, useEffect } from "@wordpress/element";
import apiFetch from "@wordpress/api-fetch";
import { toOptionList } from "./data-options";

/**
 * The first products (or courses) offered by "Choose Product" for the source
 * of the chosen inline notification, read from the get-data route.
 *
 * One request per source. When the source changes, the previous source's list
 * is dropped at once, so it can't be picked for the new notification, and a
 * reply that comes after the change is ignored: it must not replace the new
 * list with the previous notification's (often empty) one.
 *
 * @param {string|null|undefined} source The chosen notification's source.
 * @return {Array|null} The options ("Select" first), or null before the first answer.
 */
export default function useProductOptions( source ) {
  const [ products, setProducts ] = useState( null );

  useEffect( () => {
    setProducts( null );
    if ( ! source ) {
      return undefined;
    }
    let current = true;
    const first = { label: __( "Select", "notificationx" ), value: "" };
    const data = {
      "search_empty": true,
      "type": "inline",
      "source": source,
      "field": "product_list",
    };
    apiFetch( { path: "notificationx/v1/get-data", method: "POST", data: data } ).then( ( res ) => {
      if ( current ) {
        setProducts( [ first, ...toOptionList( res ) ] );
      }
    } ).catch( () => {
      if ( current ) {
        setProducts( [ first ] );
      }
    } );
    return () => {
      current = false;
    };
  }, [ source ] );

  return products;
}
