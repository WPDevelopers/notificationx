import cookie from "react-cookies";

/**
 * Consent for the values NotificationX keeps in the visitor's browser.
 *
 * NotificationX declares itself to the WP Consent API. When that API is on the
 * page, a value that outlives the visit (a cookie, a localStorage key) is kept
 * only if the visitor consented to the consent category (`preferences` by
 * default, the `nx_consent_category` PHP filter changes it). Without consent
 * the value is kept for the visit only, as a sessionStorage copy under
 * SESSION_PREFIX + its name, so the notification still behaves within the
 * visit and shows again on the next one.
 *
 * Without the WP Consent API, or with it but no consent plugin (the API then
 * allows everything), every value is stored exactly as before.
 *
 * The countdown block and the Elementor countdown are plain scripts outside
 * this bundle and repeat the same check (blocks/countdown/frontend.js,
 * assets/public/js/nx-countdown.js). FrontEnd\BarSpace's pre-paint scripts read
 * the session copies too.
 */

/** The WP Consent API categories. */
export const CONSENT_CATEGORIES = ['functional', 'preferences', 'statistics', 'statistics-anonymous', 'marketing'];

export const DEFAULT_CATEGORY = 'preferences';

/** Prefix of the session copies kept instead of a cookie or a localStorage value. */
export const SESSION_PREFIX = 'nx_session:';

/**
 * Beginnings of the names of NotificationX's own cookies and localStorage keys.
 * `nx_cookie_manager` is the cookie notice's consent record itself and is not
 * one of them.
 */
export const OWN_PREFIXES = [
    'notificationx_',
    'nx_exit_intent_',
    'pressbar-evergreen-',
    'nx_countdown_evergreen_',
];

/**
 * The `{{random:…}}` cookies: `randomNumber` (this bundle) and Pro's
 * `randomNumber_<product>`. Matched exactly: the name is generic, and the
 * Cross Domain Notice runs on other sites.
 */
const RANDOM_NUMBER = /^randomNumber(_\d+)?$/;

/** The exit-intent close cookie; its readers also check this session marker. */
const EXIT_INTENT_CLOSED = 'notificationx_exit_intent_';

const getWindow = (): any => (typeof window !== 'undefined' ? window : {});

const getStorage = (type: 'localStorage' | 'sessionStorage'): Storage | null => {
    try {
        return getWindow()[type] || null;
    } catch (e) {
        // Site data blocked.
        return null;
    }
};

/** Whether the consent plugin asked to be waited for and hasn't decided yet. */
const isWaiting = (): boolean => {
    const w = getWindow();
    return typeof w.wp_has_consent === 'function' && !!w.waitfor_consent_hook && typeof w.wp_consent_type === 'undefined';
};

/** The consent category NotificationX asks for. */
export const consentCategory = (): string => {
    const w = getWindow();
    const category = w.notificationxPublic?.consent_category || w.nxConsentCategory;
    return CONSENT_CATEGORIES.indexOf(category) !== -1 ? category : DEFAULT_CATEGORY;
};

/**
 * Whether a value may outlive the visit.
 *
 * - No WP Consent API on the page: yes, as before.
 * - The consent plugin is still deciding the consent type (it asked to be
 *   waited for): not yet.
 * - Otherwise the API's answer for the category; an error counts as no.
 */
export const canStore = (): boolean => {
    const w = getWindow();
    if (typeof w.wp_has_consent !== 'function') {
        return true;
    }
    if (isWaiting()) {
        return false;
    }
    try {
        return !!w.wp_has_consent(consentCategory());
    } catch (e) {
        return false;
    }
};

export const isOwnName = (name: string): boolean =>
    typeof name === 'string' &&
    (OWN_PREFIXES.some((prefix) => name.indexOf(prefix) === 0) || RANDOM_NUMBER.test(name));


/** The session copy of a value, or null. */
export const sessionGet = (name: string): string | null => {
    const storage = getStorage('sessionStorage');
    if (!storage) {
        return null;
    }
    try {
        return storage.getItem(SESSION_PREFIX + name);
    } catch (e) {
        return null;
    }
};

/** Keep a value for this visit only. */
export const sessionSet = (name: string, value: unknown): boolean => {
    const storage = getStorage('sessionStorage');
    if (!storage) {
        return false;
    }
    try {
        storage.setItem(SESSION_PREFIX + name, String(value));
        return true;
    } catch (e) {
        return false;
    }
};

export const sessionRemove = (name: string): void => {
    try {
        getStorage('sessionStorage')?.removeItem(SESSION_PREFIX + name);
    } catch (e) {}
};

/** Save a cookie (react-cookies), or keep a session copy without consent. */
export const saveCookie = (name: string, value: unknown, options?: object): void => {
    if (canStore()) {
        cookie.save(name, value, options as any);
        return;
    }
    sessionSet(name, value);
};

/** A cookie's value (react-cookies), else its session copy, else undefined. */
export const loadCookie = (name: string): any => {
    const value = cookie.load(name);
    if (value !== undefined && value !== null && value !== '') {
        return value;
    }
    const copy = sessionGet(name);
    return copy === null ? undefined : copy;
};

/**
 * Write a cookie as `name=value; attributes`, or keep a session copy without
 * consent.
 */
export const writeCookie = (name: string, value: string, attributes: string): void => {
    if (canStore()) {
        document.cookie = `${name}=${value}; ${attributes}`;
        return;
    }
    sessionSet(name, value);
};

/** Whether a cookie or its session copy exists. */
export const hasCookie = (name: string): boolean => {
    let rows: string[] = [];
    try {
        rows = document.cookie ? document.cookie.split(';') : [];
    } catch (e) {}
    if (rows.some((row) => row.trim().indexOf(`${name}=`) === 0)) {
        return true;
    }
    return sessionGet(name) !== null;
};

const expireCookie = (name: string): void => {
    const past = 'expires=Thu, 01 Jan 1970 00:00:00 GMT';
    try {
        document.cookie = `${name}=; ${past}; path=/`;
        document.cookie = `${name}=; ${past}`;
    } catch (e) {}
};

const decode = (value: string): string => {
    try {
        return decodeURIComponent(value);
    } catch (e) {
        return value;
    }
};

/**
 * Move NotificationX's own cookies and localStorage values to session copies
 * and delete the originals: the visitor keeps what they see for this visit,
 * and nothing outlives it. Returns how many values were moved.
 */
export const moveOwnValuesToSession = (): number => {
    let moved = 0;

    let rows: string[] = [];
    try {
        rows = document.cookie ? document.cookie.split(';') : [];
    } catch (e) {}
    rows.forEach((row) => {
        const pair = row.trim();
        const at = pair.indexOf('=');
        const name = at === -1 ? pair : pair.slice(0, at);
        if (!isOwnName(name)) {
            return;
        }
        if (sessionGet(name) === null) {
            sessionSet(name, decode(at === -1 ? '' : pair.slice(at + 1)));
        }
        if (name.indexOf(EXIT_INTENT_CLOSED) === 0) {
            // What ExitIntentPopup writes on every close: keeps it closed for the visit.
            try {
                getStorage('sessionStorage')?.setItem(name, 'closed');
            } catch (e) {}
        }
        expireCookie(name);
        moved++;
    });

    const local = getStorage('localStorage');
    if (local) {
        const keys: string[] = [];
        try {
            for (let i = 0; i < local.length; i++) {
                const key = local.key(i);
                if (key && isOwnName(key)) {
                    keys.push(key);
                }
            }
        } catch (e) {}
        keys.forEach((key) => {
            try {
                if (sessionGet(key) === null) {
                    sessionSet(key, local.getItem(key) ?? '');
                }
                local.removeItem(key);
                moved++;
            } catch (e) {}
        });
    }

    return moved;
};

let watching = false;

/**
 * Once per page: without consent, move values stored earlier to the session
 * (they may predate the visitor's choice), and do the same when the visitor
 * withdraws consent or the consent plugin settles on a consent type that
 * denies it. Nothing is moved while the consent plugin is still deciding: a
 * visitor who consented earlier must not lose their values. Consent given
 * later needs nothing: the next value is stored.
 */
export const watchConsent = (): void => {
    if (watching || typeof document === 'undefined') {
        return;
    }
    watching = true;

    const check = () => {
        if (!isWaiting() && !canStore()) {
            moveOwnValuesToSession();
        }
    };
    check();

    document.addEventListener('wp_listen_for_consent_change', (event: any) => {
        const changed = event?.detail || {};
        if (changed[consentCategory()] === 'deny') {
            moveOwnValuesToSession();
        }
    });
    document.addEventListener('wp_consent_type_defined', check);
};

/** Test helper. */
export const resetConsentWatch = (): void => {
    watching = false;
};
