import { styleApplies } from './external-styles';

/**
 * The split frontend stylesheets (FrontEnd::css_split_families()).
 *
 * On a page PHP knows everything about, it loads frontend-base.css (as
 * `notificationx-public`) plus the type families its notifications use, and
 * passes every family's URL as `config.css_split`. Before a notification
 * renders, the runtime makes sure its family is on the page: a shortcode, a
 * notification added after the page was cached, or a type PHP did not see may
 * need one that was not printed. Without `css_split` (the full frontend.css, a
 * Cross Domain Notice, an older free) nothing happens.
 */

/** Families in load order: the order of their partials in scss/theme.scss. */
export const CSS_FAMILIES = ['vc', 'bar', 'popup', 'exit-intent'] as const;
export type CssFamily = typeof CSS_FAMILIES[number];

/** Types FrontEnd::CSS_SPLIT_TYPES maps; any other type needs every family. */
const KNOWN_TYPES = [
    'comments', 'conversions', 'custom', 'donation', 'download_stats', 'elearning',
    'email_subscription', 'exit_intent', 'form', 'gdpr', 'notification_bar',
    'page_analytics', 'popup', 'reviews', 'video', 'woocommerce_sales',
];

/**
 * Wait at most this long for a family the runtime adds before rendering
 * anyway. A family PHP printed is waited for until it loads or fails, like
 * `notificationx-public` (whenStyled()).
 */
export const CSS_SPLIT_TIMEOUT = 500;

/**
 * The families a notification needs; every family for a type that is not
 * known here. Mirrors FrontEnd::css_families_for().
 */
export const familiesFor = (post: any): CssFamily[] => {
    const type = typeof post?.type === 'string' ? post.type : '';
    const source = typeof post?.source === 'string' ? post.source : '';
    const themes = typeof post?.themes === 'string' ? post.themes : '';
    if (!KNOWN_TYPES.includes(type)) {
        return [...CSS_FAMILIES];
    }
    const families: CssFamily[] = [];
    if (/(^|_)vc-/.test(themes)) {
        families.push('vc');
    }
    if (type === 'notification_bar' || source === 'press_bar') {
        families.push('bar');
    }
    if (type === 'popup' || source === 'popup_notification') {
        families.push('popup');
    }
    if (type === 'exit_intent' || source === 'exit_intent_custom') {
        families.push('exit-intent');
    }
    return families;
};

/**
 * The families the notifications in a `/notice` response need, in load order.
 * Every group (global, active, shortcode, pressbar, gdpr, popup, exit_intent,
 * and any an add-on adds) maps keys to `{ post, entries }`.
 */
export const familiesForResponse = (response: any): CssFamily[] => {
    const needed = new Set<CssFamily>();
    if (response && typeof response === 'object') {
        Object.keys(response).forEach((group) => {
            const items = response[group];
            if (!items || typeof items !== 'object') {
                return;
            }
            Object.keys(items).forEach((key) => {
                const post = items[key]?.post;
                if (post && typeof post === 'object') {
                    familiesFor(post).forEach((family) => needed.add(family));
                }
            });
        });
    }
    return CSS_FAMILIES.filter((family) => needed.has(family));
};

const linkId = (family: CssFamily) => `notificationx-public-${family}-css`;

/**
 * Where a new family link goes: right after the base link or the last family
 * before it in load order, so the cascade order is the one PHP prints (and
 * any inline custom CSS after those links stays after them).
 */
const insertLink = (link: HTMLLinkElement, family: CssFamily) => {
    const order = CSS_FAMILIES.indexOf(family);
    let after: Element | null = document.getElementById('notificationx-public-css');
    for (let i = 0; i < order; i++) {
        const prev = document.getElementById(linkId(CSS_FAMILIES[i]));
        if (prev) {
            after = prev;
        }
    }
    if (after && after.parentNode) {
        after.parentNode.insertBefore(link, after.nextSibling);
    } else {
        document.head.appendChild(link);
    }
};

const loaded = (link: HTMLLinkElement): Promise<void> => new Promise((resolve) => {
    // A link that has loaded has a sheet (same origin) and fires nothing more.
    if (link.sheet && !link.dataset.nxPending) {
        resolve();
        return;
    }
    link.addEventListener('load', () => resolve(), { once: true });
    link.addEventListener('error', () => resolve(), { once: true });
});

/**
 * Make sure one family applies, adding its stylesheet if needed.
 *
 * A link PHP printed is deferred (`media="print"`, see
 * FrontEnd::non_blocking_style_tag()): it is switched to `all` here too, as
 * applyDeferredStyles() does. A family with no link on the page may still
 * apply through a file an optimizer combined: its probe rule tells.
 */
type FamilyWait = { wait: Promise<void>, added: boolean };

const ensureFamily = (family: CssFamily, href: unknown): FamilyWait => {
    const existing = document.getElementById(linkId(family)) as HTMLLinkElement | null;
    if (existing && existing.tagName === 'LINK') {
        if (existing.media === 'print') {
            existing.media = 'all';
        }
        return { wait: loaded(existing), added: false };
    }
    if (existing || typeof href !== 'string' || !href || styleApplies('css-' + family)) {
        return { wait: Promise.resolve(), added: false };
    }
    const link = document.createElement('link');
    link.id = linkId(family);
    link.rel = 'stylesheet';
    link.href = href;
    link.dataset.nxPending = '1';
    const settle = () => { delete link.dataset.nxPending; };
    link.addEventListener('load', settle, { once: true });
    link.addEventListener('error', settle, { once: true });
    insertLink(link, family);
    return { wait: loaded(link), added: true };
};

/**
 * Resolve once the families a `/notice` response needs apply. Families the
 * runtime had to add are waited for at most `timeout` ms. Resolves at once
 * when the page does not use the split stylesheets.
 *
 * @param config   The runtime config (`notificationXArr` item).
 * @param response The raw `/notice` response.
 * @param timeout  Longest wait in ms.
 */
export const ensureFamilyStyles = (config: any, response: any, timeout = CSS_SPLIT_TIMEOUT): Promise<void> => {
    const urls = config?.css_split;
    if (!urls || typeof urls !== 'object' || typeof document === 'undefined') {
        return Promise.resolve();
    }
    const waits = familiesForResponse(response).map((family) => ensureFamily(family, urls[family]));
    if (!waits.length) {
        return Promise.resolve();
    }
    const printed = Promise.all(waits.filter((w) => !w.added).map((w) => w.wait));
    const added = waits.filter((w) => w.added).map((w) => w.wait);
    const limited = added.length
        ? Promise.race([Promise.all(added), new Promise<void>((resolve) => setTimeout(resolve, timeout))])
        : Promise.resolve();
    return Promise.all([printed, limited]).then(() => undefined);
};
