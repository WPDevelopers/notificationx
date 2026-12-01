/**
 * How the runtime asks the `notice` REST route for its notifications.
 *
 * On the site that owns the notifications the request is a POST with a JSON
 * body, as it always was.
 *
 * On a page of another origin (a Cross Domain Notice site) a JSON POST makes
 * the browser send a CORS preflight (`OPTIONS`) first, and the source site
 * answers that with a full WordPress request. So there the runtime sends a
 * GET with the same data in the query string and no custom header: a request
 * the browser sends without a preflight.
 *
 * A source site that runs an older NotificationX has no GET route and answers
 * 404. The runtime then sends the POST, and remembers for a day not to try
 * the GET on that source again.
 *
 * `rest.notice_method` (`"GET"` or `"POST"`, PHP filter `nx_rest_data`, or
 * edited into a pasted snippet) overrides the choice.
 *
 * Server side: REST::notice_get_params() in includes/Core/REST.php.
 */

type RestConfig = {
    root?: string;
    notice_method?: string;
    [key: string]: any;
};

type NoticePost = (url: string, data?: any, args?: any) => Promise<any>;

/** ID lists of a `notice` request (REST::NOTICE_ID_LISTS). */
const ID_LISTS = ['global', 'active', 'pressbar', 'shortcode', 'gdpr', 'popup', 'exit_intent'];

/** How long a source without the GET route is remembered, in milliseconds. */
export const GET_UNSUPPORTED_FOR = 24 * 60 * 60 * 1000;

/** localStorage key prefix; the REST root follows. */
export const GET_UNSUPPORTED_KEY = 'nx_notice_post:';

/** A longer URL goes by POST: some servers refuse long request lines. */
export const MAX_GET_URL_LENGTH = 1900;

/** Whether the REST root is on another origin than the page. */
export const isCrossOrigin = (root?: string): boolean => {
    if (!root) {
        return false;
    }
    try {
        return new URL(root, window.location.href).origin !== window.location.origin;
    } catch (e) {
        return false;
    }
};

/** The method the `notice` request starts with. */
export const noticeMethod = (rest?: RestConfig): 'GET' | 'POST' => {
    const forced = String(rest?.notice_method || '').toUpperCase();
    if (forced === 'GET' || forced === 'POST') {
        return forced;
    }
    return isCrossOrigin(rest?.root) ? 'GET' : 'POST';
};

const storageKey = (root?: string) => GET_UNSUPPORTED_KEY + (root || '');

/** Whether this source answered a GET with "no such route" in the last day. */
export const isGetUnsupported = (root?: string): boolean => {
    try {
        const since = Number(window.localStorage.getItem(storageKey(root)));
        if (!since) {
            return false;
        }
        if (Date.now() - since < GET_UNSUPPORTED_FOR) {
            return true;
        }
        window.localStorage.removeItem(storageKey(root));
    } catch (e) {
        // No storage (private mode, blocked): try the GET every time.
    }
    return false;
};

const rememberGetUnsupported = (root?: string) => {
    try {
        window.localStorage.setItem(storageKey(root), String(Date.now()));
    } catch (e) {
        // See isGetUnsupported().
    }
};

/**
 * The request data as query parameters.
 *
 * Empty lists and false flags are left out. ID lists are comma separated,
 * flags are `1`, and `extra` keeps its scalar values as `extra[key]`.
 */
export const buildNoticeQuery = (data: {[key: string]: any} = {}): {[key: string]: string} => {
    const query: {[key: string]: string} = {};

    ID_LISTS.forEach((key) => {
        const list = Array.isArray(data[key]) ? data[key].filter((id) => id !== null && id !== undefined && id !== '') : [];
        if (list.length) {
            query[key] = list.join(',');
        }
    });
    ['all_active', 'addon_scripts'].forEach((key) => {
        if (data[key]) {
            query[key] = '1';
        }
    });
    if (data.deviceType) {
        query.deviceType = String(data.deviceType);
    }
    const extra = data.extra && typeof data.extra === 'object' ? data.extra : {};
    Object.keys(extra).forEach((key) => {
        const value = extra[key];
        if (typeof value === 'boolean') {
            query[`extra[${key}]`] = value ? '1' : '0';
        } else if ((typeof value === 'string' && value !== '') || typeof value === 'number') {
            query[`extra[${key}]`] = String(value);
        }
    });
    return query;
};

/** The GET URL for this request, or null when it would be too long. */
export const noticeGetUrl = (url: string, data: {[key: string]: any}): string | null => {
    const target = new URL(url, window.location.href);
    const query = buildNoticeQuery(data);
    Object.keys(query).forEach((key) => target.searchParams.set(key, query[key]));
    const result = target.toString();
    return result.length > MAX_GET_URL_LENGTH ? null : result;
};

const getNotice = (target: string, args: {[key: string]: any}) =>
    // No headers: a custom header would bring the preflight back.
    fetch(target, { method: 'GET', credentials: 'omit', cache: 'no-store', ...args }).then((response) => {
        if (response.status === 404 || response.status === 405) {
            // An older NotificationX on the source site: POST only.
            return Promise.reject({ nxGetUnsupported: true });
        }
        if (!response.ok) {
            return Promise.reject(new Error(`NotificationX: notice request failed (${response.status}).`));
        }
        return response.json().then((json) => {
            if (!json || typeof json !== 'object' || Array.isArray(json)) {
                return Promise.reject(new Error('NotificationX: unexpected notice response.'));
            }
            return json;
        });
    });

/**
 * Send the `notice` request.
 *
 * @param url  The route URL, with `frontend` and `lang` already in its query.
 * @param data The request data, as the POST body carries it.
 * @param rest The `rest` part of the config.
 * @param args Extra fetch options (`credentials`).
 * @param post Sends the POST (nxHelper.post).
 */
export const requestNotice = (
    url: string,
    data: {[key: string]: any},
    rest: RestConfig | undefined,
    args: {[key: string]: any},
    post: NoticePost,
): Promise<any> => {
    if (noticeMethod(rest) !== 'GET' || isGetUnsupported(rest?.root)) {
        return post(url, data, args);
    }
    const target = noticeGetUrl(url, data);
    if (!target) {
        return post(url, data, args);
    }
    return getNotice(target, args).catch((error) => {
        if (error?.nxGetUnsupported) {
            rememberGetUnsupported(rest?.root);
        }
        // Whatever stopped the GET (no route, a firewall rule, a broken
        // answer), the POST is what worked before.
        return post(url, data, args);
    });
};
