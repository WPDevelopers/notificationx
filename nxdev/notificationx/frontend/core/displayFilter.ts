import { nxApplyFilters } from "./hooks";

/**
 * Lets an add-on keep a notification from this visitor.
 *
 * The /notice response is normalized, then every notification in every list
 * goes through the `nx_frontend_should_display` filter before anything is put
 * into state. A notification is dropped only when a filter returns exactly
 * `false`. Nothing renders first, so nothing flashes, and a bar that is dropped
 * releases its reserved space through the usual "no bar" path.
 *
 * - Default value: `true`. Extra args: `settings` (the merged notification
 *   settings) and `entry` (for cards, the entry data; for bars, popups, GDPR
 *   and Exit Intent, the whole item with its `post`).
 * - Cards are checked once per entry, the other kinds once per notification.
 * - A filter that throws is logged and ignored (nxApplyFilters), so the
 *   notification shows.
 * - The builder preview never reaches this: it renders from its own config.
 *
 * NotificationX Pro uses it for visitor source conditions. See
 * docs/api/frontend-js-hooks.md.
 *
 * @since x.x.x
 */
export const DISPLAY_FILTER = "nx_frontend_should_display";

export const shouldDisplay = (settings: any, entry: any): boolean =>
    nxApplyFilters<unknown>(DISPLAY_FILTER, true, settings, entry) !== false;

/** A card item is `{ data, props }`; active lists also hold groups of them. */
const keepCard = (item: any) => shouldDisplay(item?.props, item?.data);

const filterCards = (list: any) => {
    if (!Array.isArray(list)) return list;
    return list
        .map((item) => (Array.isArray(item) ? item.filter(keepCard) : item))
        .filter((item) => (Array.isArray(item) ? item.length > 0 : keepCard(item)));
};

/** Bars, GDPR, popups and Exit Intent are `{ post, ... }`. */
const filterPosts = (list: any) => {
    if (!Array.isArray(list)) return list;
    return list.filter((item) => shouldDisplay(item?.post, item));
};

export const filterNotices = (response: any, config: any = {}) => {
    if (!response || config?.nxPreview) {
        return response;
    }
    return {
        ...response,
        activeNotice   : filterCards(response.activeNotice),
        globalNotice   : filterCards(response.globalNotice),
        shortcodeNotice: filterCards(response.shortcodeNotice),
        pressbar       : filterPosts(response.pressbar),
        gdpr           : filterPosts(response.gdpr),
        popup          : filterPosts(response.popup),
        exit_intent    : filterPosts(response.exit_intent),
    };
};

export default filterNotices;
