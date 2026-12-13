import apiFetch from "@wordpress/api-fetch";

/**
 * Ask notificationx/v1/get-data for a source's data (#199).
 *
 * Without a source there is nothing to ask, so no request is sent: the block
 * can render before a notification is picked. A failed request resolves to
 * null instead of rejecting, so the editor shows no unhandled error.
 *
 * @param {string} source The notification's source, if any.
 * @param {Object} data   The other request fields.
 * @return {Promise<*>} The response, or null without a source or on failure.
 */
export const fetchSourceData = (source, data) => {
  if (!source) {
    return Promise.resolve(null);
  }
  return apiFetch({
    path: "notificationx/v1/get-data",
    method: "POST",
    data: { ...data, source },
  }).catch(() => null);
};
