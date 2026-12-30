import { loadExternalStyles } from "./external-styles";

/**
 * FontAwesome 4.7 for a notification the page was not built for.
 *
 * PHP enqueues it only when a notification it found for the page uses it
 * (FrontEnd::uses_fontawesome()). When it did not, `config.fontawesome` is the
 * stylesheet's URL, and it is added here if a notification in the `/notice`
 * response does: a shortcode, or a page cached before the notification was
 * added. Like the enqueued copy it doesn't hold the render back.
 */

/** Mirrors FrontEnd::FONTAWESOME_KNOWN_TYPES; any other type gets it. */
const KNOWN_TYPES = [
    'comments', 'conversions', 'custom', 'donation', 'download_stats', 'elearning',
    'email_subscription', 'exit_intent', 'flashing_tab', 'form', 'free_shipping_progress',
    'gdpr', 'inline', 'notification_bar', 'offer_announcement', 'order_soon',
    'page_analytics', 'popup', 'reviews', 'video', 'woocommerce_cart_peek', 'woocommerce_sales',
];
const THEMES = /(theme-(seven|eight)-free|review-comment-[23]|conv-theme-(six|seven|eight|nine))$/;
const MOBILE_THEMES = /res-theme-(five|six|seven|eight|nine|ten|eleven)$/;
const IN_CONTENT = /\bfa-[a-z]|font-?awesome/i;

/** Mirrors FrontEnd::uses_fontawesome() for one `{ post, entries, content }` item. */
export const usesFontAwesome = (item: any): boolean => {
    const post = item?.post;
    if (!post || typeof post !== 'object') {
        return false;
    }
    return !KNOWN_TYPES.includes(post.type)
        || !!post.elementor_id || !!post.gutenberg_id
        || THEMES.test(String(post.themes || ''))
        || (!!post.is_mobile_responsive && MOBILE_THEMES.test(String(post.responsive_themes || '')))
        || IN_CONTENT.test(JSON.stringify(item));
};

export const addFontAwesome = (config: any, response: any) => {
    const href = config?.fontawesome;
    if (typeof href !== 'string' || !href || !response || typeof response !== 'object') {
        return;
    }
    const used = Object.keys(response).some((group) => {
        const items = response[group];
        return !!items && typeof items === 'object' && Object.keys(items).some((key) => usesFontAwesome(items[key]));
    });
    if (used) {
        loadExternalStyles({ 'notificationx-fontawesome-4': href });
    }
};
