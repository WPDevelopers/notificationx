import cookie from "react-cookies";
import { nxApplyFilters } from "./hooks";

export const isArray = (args) => {
    return args !== null && typeof args === "object" && Array.isArray(args);
};

export const isObject = (obj) => {
    return obj !== null && typeof obj === 'object' && !isArray(obj)
}

export function addParentSelectorToCSS(htmlContent) {
    let tempDiv = document.createElement('div');
    tempDiv.innerHTML = htmlContent;
    let styleElements = tempDiv.querySelectorAll('style');
    let section =  tempDiv.querySelector('section[data-id]');
    if( section && styleElements?.length > 0 ) {
        let dataId = section.getAttribute('data-id');
        let parentSelector = `.elementor-element-${dataId}`;
        styleElements.forEach(styleElement => {
            let cssText = styleElement.innerHTML;
            cssText = cssText.replace(/([^\r\n,{}]+)(\s*\{)/g, `${parentSelector} $1$2`);
            styleElement.innerHTML = cssText;
        });
        return tempDiv.innerHTML;
    }
    return htmlContent;
}

export const getThemeName = (settings) => {
    let themeName = settings.themes.replace(settings.source + "_", "");
    themeName = themeName.replace(settings.type + "_", "");
    if (settings?.custom_type) {
        themeName = themeName.replace(settings?.custom_type + "_", "");
    }
    return themeName;
};
export const getResThemeName = (settings) => {
    let themeName;
    if( settings?.responsive_themes ) {
        themeName = settings.responsive_themes.replace(settings.source + "_", "");
        themeName = themeName.replace(settings.type + "_", "");
        if (settings?.custom_type) {
            themeName = themeName.replace(settings?.custom_type + "_", "");
        }
    }
    return themeName;
};

/**
 * Card size presets: the scale of each non-default size (`--nx-scale`).
 * Matches NotificationX\Core\CardSize::SCALES.
 *
 * @since 3.4.0
 */
export const CARD_SIZE_SCALES = {
    compact: '0.8',
    large: '1.2',
};

/**
 * The card size to apply, or null for Default.
 *
 * The server already removes `card_size` unless it applies
 * (CardSize::normalize()); this checks again, so Default, a missing or an
 * unexpected value, and Verified Cards themes (keys containing `_vc-`) always
 * render exactly as before.
 *
 * @since 3.4.0
 */
export const getCardSize = (settings): 'compact' | 'large' | null => {
    const value = settings?.card_size;
    if (typeof value !== 'string' || !Object.prototype.hasOwnProperty.call(CARD_SIZE_SCALES, value)) {
        return null;
    }
    const themes = settings?.themes;
    if (typeof themes !== 'string' || themes.includes('_vc-')) {
        return null;
    }
    return value as 'compact' | 'large';
};

export const handleCloseNotification = (config, id, dispatch) => {
    let date = new Date();
    let options = {
        path: "/",
        expires: null,
    };
     // @ts-ignore 
    const crossValue = window?.notificationXArr[0]?.cross;
    const reappearance = crossValue
        ? 'show_notification_next_visit' // Force this if cross domain
        : (
            config?.type === 'notification_bar'
                ? config?.bar_reappearance
                : (config?.notification_reappearance ?? 'show_notification_next_visit')
        );


    let   countRand     = config?.countdown_rand ? `-${config.countdown_rand}` : '';
    const cacheDuration = config?.type == 'notification_bar' ? config?.bar_cache_duration_for_dont_show ?? 10 : config?.cache_duration_for_dont_show ?? 10;
    const cookieKey     = "notificationx_" + config?.nx_id + countRand;
    // Determine expiration based on bar_reappearance value
    switch (reappearance) {
        case 'dont_show_welcomebar':
        case 'dont_show_notification': 
            // formate date based on cacheDuration 
            options.expires = new Date(date.getTime() + cacheDuration * 24 * 60 * 60 * 1000);
            break;
        case 'show_welcomebar_next_visit':
        case 'show_notification_next_visit':
            sessionStorage.setItem(cookieKey, 'closed');
            // Don't set expires for session cookie
            break;
        case 'show_welcomebar_every_page':
        case 'show_notification_every_page':
            // @ts-ignore
           window.notificationXClosed = window.notificationXClosed || {};
           // @ts-ignore
           window.notificationXClosed[config?.nx_id] = true;
            break;
        default:
            if (config?.close_forever) {
                options.expires = new Date(date.getTime() + cacheDuration * 24 * 60 * 60 * 1000);
            } else if (config?.evergreen_timer && config?.time_reset) {
                options.expires = new Date(date.getTime() + 24 * 60 * 60 * 1000); // 1 day
            }
    }

    if (reappearance === 'dont_show_welcomebar' || reappearance === 'dont_show_notification') {
        cookie.save(cookieKey, true, options);
    }

    dispatch({
        type: "REMOVE_NOTIFICATION",
        payload: id,
    });

    // Only a top bar reserves body padding. Closing a popup or any other
    // notification must leave it alone, or the header slides under a bar
    // that is still on screen.
    if (config?.source === 'press_bar') {
        document.body.style.paddingTop = `0px`;
    }
};

/**
 * Reads a "seconds" setting and returns a delay in seconds.
 *
 * Empty, missing or non-numeric values fall back to `fallback`. Unlike the
 * `+value || fallback` idiom, an explicit 0 is kept, so "show immediately"
 * works. Negative values become 0 (setTimeout already treated them as 0).
 */
export const parseDelaySeconds = (value, fallback = 5) => {
    if (value === null || value === undefined || String(value).trim() === '') {
        return fallback;
    }
    const seconds = Number(value);
    if (!Number.isFinite(seconds)) {
        return fallback;
    }
    return Math.max(0, seconds);
};

export function calculateAnimationStartTime(userInput, animationType) {
    const allowedAnimations = [
        'animate__slideOutDown',
        'animate__slideOutLeft',
        'animate__slideOutRight',
        'animate__slideOutUp',
    ];
    if( !allowedAnimations.includes(animationType) ){
        return 99.5;
    }

    let result;
    switch (true) {
        case userInput < 3:
            result = 75;
        case userInput < 5:
            result = 80;
            break;
        case userInput >= 5 && userInput <= 8:
            result = 85;
            break;
        case userInput > 8 && userInput <= 10:
            result = 93;
            break;
        case userInput > 10 && userInput <= 13:
            result = 95;
            break;
        case userInput > 13 && userInput <= 16:
            result = 93 + (userInput - 13) * 1.5;
            break;
        case userInput > 16 && userInput <= 20:
            result = 95 + (userInput - 16) * 0.5;
            break;
        default:
            result = 97;
    }

    return result;
}

// Built-in speed of the card's show/hide animations and the delay before an
// exiting card is removed.
const NX_EXIT_DELAY_MS = 500;
export const NX_DEFAULT_ANIMATION_TIMING = { className: '', style: {}, scale: 1, exitDelay: NX_EXIT_DELAY_MS };

/**
 * Timing for the card's show/hide animations.
 *
 * Free animates at the built-in speed. Add-ons can return another timing
 * through the `nx_frontend_animation_timing` filter (NotificationX Pro:
 * Animation Duration): `className` and `style` go on the card, `scale`
 * multiplies Free's own entrance durations and `exitDelay` (ms) is how long an
 * exiting card stays mounted. Anything malformed falls back to the defaults.
 */
// `style` holds CSS custom properties, which React's CSSProperties type doesn't list.
export const getAnimationTiming = (settings, isPro): { className: string; style: any; scale: number; exitDelay: number } => {
    // A fresh copy per card, so a filter that edits its value in place can't
    // change the defaults of every other card.
    const defaults = { ...NX_DEFAULT_ANIMATION_TIMING, style: {} };
    const timing = nxApplyFilters<any>('nx_frontend_animation_timing', { ...defaults, style: {} }, { settings, is_pro: isPro });
    if (!timing || typeof timing !== 'object') {
        return defaults;
    }
    const scale = Number(timing.scale);
    const exitDelay = Number(timing.exitDelay);
    return {
        className: typeof timing.className === 'string' ? timing.className : '',
        style: timing.style && typeof timing.style === 'object' && !Array.isArray(timing.style) ? timing.style : {},
        scale: Number.isFinite(scale) && scale > 0 ? scale : 1,
        exitDelay: Number.isFinite(exitDelay) && exitDelay >= 0 ? exitDelay : NX_EXIT_DELAY_MS,
    };
};

class NotificationXHelpers {
    getPath = (rest, path, query = {}) => {
        query = {...query, frontend: 'true'}
        // The page's signed notification IDs; the endpoints check them. Every
        // front-end request is built here, so they are added in one place.
        if (rest?.nx_token) {
            query = {...query, nx_token: rest.nx_token};
        }
        const url = new URL(`${rest.root}${rest.namespace}/${path}`);
        for (var key in query) {
            if (!query.hasOwnProperty(key)) continue;
            url.searchParams.set(key, query[key]);
        }
        return url.toString();
    };
    post = (url, data = {}, args = {}) => {
        return fetch(url, {
            method: 'POST',
            credentials: 'omit',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(data),
            ...args,
        })
        .then(response => response.json())
        .catch((err) => console.error(err));
    };
}

const nxHelper = new NotificationXHelpers();

export default nxHelper;
