import apiFetch from "@wordpress/api-fetch";
import { addQueryArgs } from "@wordpress/url";
import { sprintf, __ } from "@wordpress/i18n";
import Swal from "sweetalert2";
import { useNotificationXContext } from "../hooks";
import { ToastAlert } from "./ToasterMsg";

// Simple utility functions to replace quickbuilder dependencies
const isObject = (value: any): boolean => {
    return value !== null && typeof value === 'object' && !Array.isArray(value);
};

const getIn = (object: any, path: string, defaultValue?: any): any => {
    const keys = path.split('.');
    let result = object;

    for (const key of keys) {
        if (result == null || typeof result !== 'object') {
            return defaultValue;
        }
        result = result[key];
    }

    return result !== undefined ? result : defaultValue;
};

/**
 * apiFetch setup
 */
// apiFetch.use(apiFetch.createNonceMiddleware(api_nonce));
// apiFetch.use(apiFetch.createRootURLMiddleware(rest_url));

// A route is letters, digits, "-", "_" and "/" only, so it has no query string
// ("?", "&") and no "..": query values go in params, never in the path.
const ROUTE_PATTERN = /^[A-Za-z0-9_\-/]*$/;

const isScalar = (value: any) =>
    typeof value === "string" || typeof value === "number" || typeof value === "boolean";

/**
 * Builds "<base>/<route>?<query>" for a REST request.
 *
 * Every value in `params` is encoded by addQueryArgs(), so a value can never
 * add or change another parameter. Values are strings, numbers or booleans;
 * undefined and null are left out. Throws when the route has characters
 * outside ROUTE_PATTERN or a value is not a string, number or boolean.
 */
export type RequestParams = { [key: string]: string | number | boolean | null | undefined };

export const buildRequestPath = (base: string, endpoint: string, params: RequestParams = {}) => {
    const raw = String(endpoint ?? "");
    if (!ROUTE_PATTERN.test(raw)) {
        throw new Error("Invalid request path.");
    }

    const clean: { [key: string]: any } = {};
    for (const key of Object.keys(params || {})) {
        const value = params[key];
        if (value === undefined || value === null) {
            continue;
        }
        if (!isScalar(value)) {
            throw new Error("Invalid request parameter.");
        }
        clean[key] = value;
    }

    const path = `${base}/${raw}`;
    return Object.keys(clean).length ? addQueryArgs(path, clean) : path;
};

class NotificationXHelpers {
    namespace = "/notificationx";
    version = "v1";
    getPath = (path, params: RequestParams = {}) => {
        return buildRequestPath(`${this.namespace}/${this.version}`, path, params);
    };
    /**
     * Sends a request. A path that getPath() refuses becomes a rejected
     * promise, so each method's own error handling applies.
     */
    send = (endpoint, params: RequestParams, args: any) => {
        let path;
        try {
            path = this.getPath(endpoint, params);
        } catch (err) {
            return Promise.reject(err);
        }
        // `url` would take the place of `path` in apiFetch.
        const { url, ...options } = args || {};
        return apiFetch({ ...options, path });
    };
    post = (endpoint, data = {}, args:any = {}) => {
        args = { method: "POST", data, ...args };
        return this.send(endpoint, {}, args)
            .then((res) => res)
            .catch((err) => {
                console.error(err);
                if( args?.get_error ) {
                    return err;
                }
            });
    };
    delete = (endpoint, data = {}, args = {}) => {
        args = { method: "DELETE", data, ...args };
        return this.send(endpoint, {}, args)
            .then((res) => res)
            .catch((err) => console.error(err));
    };
    /**
     * GET request. Query values go in `params` (encoded here); `args` are
     * apiFetch options such as `signal`.
     */
    get = (endpoint, params: RequestParams = {}, args = {}) => {
        args = { method: "GET", ...args };
        return this.send(endpoint, params, args)
            .then((res) => res)
            .catch((err) => {});
    };
    getData = (data) => {
        return apiFetch({
            path: "/notificationx/v1/get-data",
            method: "POST",
            data: data,
        })
        .then((res) => res)
        .catch((err) => {});
    };
    useQuery = (search) => {
        search = search;
        return new URLSearchParams(search);
    };
    getParam = (param, d = null) => {
        const query = nxHelper.useQuery(location.search);
        return query.get(param) || d;
    };
    getRedirect = (params: { [key: string]: any }, keepHash = false) => {
        const query = nxHelper.useQuery(location.search);
        const hash =
            keepHash === true
                ? location.hash
                : typeof keepHash == "string"
                ? keepHash
                : "";

        switch (params.page) {
            case "nx-admin":
                query.delete("comparison");
                query.delete("tab");
                query.delete("id");
                break;
            case "nx-edit":
                query.delete("comparison");
                query.delete("tab");
                query.delete("status");
                query.delete("per-page");
                query.delete("p");

                break;
            case "nx-settings":
                query.delete("comparison");
                query.delete("status");
                query.delete("per-page");
                query.delete("p");
                query.delete("id");

                break;
            case "nx-analytics":
                query.delete("tab");
                query.delete("status");
                query.delete("per-page");
                query.delete("p");
                query.delete("id");

                break;
            case "nx-builder":
                query.delete("comparison");
                query.delete("tab");
                query.delete("status");
                query.delete("per-page");
                query.delete("p");
                query.delete("id");

                break;

            default:
                break;
        }

        for (const key in params) {
            query.set(key, params[key]);
        }

        return {
            pathname: "/admin.php",
            search: "?" + query.toString() + hash,
        };
    };
    filtered = (notices, status) => {
        return notices.filter((val) => {
            switch (status) {
                case "enabled":
                    return !!val?.enabled;
                    break;
                case "disabled":
                    return !val?.enabled;
                    break;
                case "all":
                default:
                    return true;
                    break;
            }
        });
    };
    swal = ({
        confirmedCallback,
        completeAction,
        completeArgs,
        afterComplete,
        ...args
    }) => {
        Swal.fire(args).then((result) => {
            if (result.isConfirmed) {
                const callbackResult = confirmedCallback();
                const promise = callbackResult instanceof Promise
                    ? callbackResult
                    : Promise.resolve(callbackResult);
        
                promise
                    .then((res) => {
                        if (res?.success) {
                            const result = completeAction(res);
                            const [type, message] = completeArgs(result);
                            ToastAlert(type, message).then(afterComplete);
                        }
                    })
                    .catch((err) => console.error("Delete Error: ", err));
            }
        });
        
    };
}

const nxHelper = new NotificationXHelpers();

export const SweetAlert = (args: any = {}) => {
    return Swal.mixin({
        target: args?.target ?? "#notificationx",
        type: args?.type ?? "success",
        html: args?.html,
        title: args?.title ?? __("Title Goes Here: title", "notificationx"),
        text: args?.text ?? __("Text Goes Here: text", "notificationx"),
        icon: args?.icon ?? (args?.type || "success"),
        timer: args?.timer ?? null,
        ...args,
    });
};

export const getThemeName = (settings) => {
    let themeName = settings.themes.replace(settings.source + "_", "");
    themeName = themeName.replace(settings.type + "_", "");
    if (settings?.custom_type) {
        themeName = themeName.replace(settings?.custom_type + "_", "");
    }
    return themeName;
};

// Plugins installed from a popup in this page load (see pluginInstallAlert()).
const installedFromPopup = new Set<string>();

/**
 * A popup whose main (deny) button installs and activates a plugin through
 * the /core-install route, e.g. Essential Blocks for the Notification Bar's
 * Gutenberg themes (PressBar::load_plugin_dependencies()).
 *
 * The popup stays open while the plugin installs. A failure shows the
 * message in the popup instead of closing it. Once a plugin is installed,
 * later picks in the same page load don't ask again: the builder fields
 * still carry the popup until the page reloads.
 */
const pluginInstallAlert = (options: any) => {
    // forced, type and message are builder keys, not SweetAlert options.
    const { install_plugin: plugin, forced, type, message, ...rest } = options;
    if (installedFromPopup.has(plugin.slug)) {
        return { fire: () => Promise.resolve({}) };
    }
    const alert = Swal.mixin({
        target: "#notificationx",
        icon: "warning",
        showConfirmButton: false,
        showDenyButton: true,
        customClass: {
            actions: "nx-pro-alert-actions",
        },
        denyButtonText: __("Install", "notificationx"),
        ...rest,
        html: message || rest.html,
        // No showLoaderOnDeny: it swaps the button for a spinner, which hides
        // the "Installing Essential Blocks…" text. SweetAlert2 already
        // disables the buttons while preDeny runs.
        preDeny: () => {
            const denyButton = Swal.getDenyButton();
            if (denyButton && plugin.loading) {
                denyButton.textContent = plugin.loading;
            }
            return apiFetch({
                path: nxHelper.getPath("core-install"),
                method: "POST",
                data: {
                    slug: plugin.slug,
                    file: plugin.file,
                    is_installed: !!plugin.is_installed,
                },
            })
                .then((res) => {
                    // The route answers true once the plugin is active.
                    if (res !== true) {
                        throw new Error("");
                    }
                    installedFromPopup.add(plugin.slug);
                    return true;
                })
                .catch((err) => {
                    if (denyButton) {
                        denyButton.innerHTML = rest.denyButtonText;
                    }
                    // No rights to install or activate plugins: say so, instead
                    // of telling the user to install it themselves.
                    if (err?.data?.status === 403 && plugin.no_permission) {
                        const note = document.createElement("span");
                        note.textContent = plugin.no_permission;
                        Swal.showValidationMessage(note.outerHTML);
                        return false;
                    }
                    // The route's own message (e.g. no permission), as text.
                    const text = document.createElement("span");
                    text.textContent = err?.message || "";
                    const reason = text.innerHTML ? ` ${text.innerHTML}` : "";
                    // One span: the message box is a flex row, which would split a link out.
                    Swal.showValidationMessage(`<span>${plugin.failed}${reason}</span>`);
                    return false;
                });
        },
    });
    return {
        fire: () =>
            alert.fire().then((result) => {
                if (result?.isDenied && installedFromPopup.has(plugin.slug)) {
                    ToastAlert("success", plugin.success);
                }
                return result;
            }),
    };
};

export const proAlert = (html = null) => {
    if (isObject(html) && html?.install_plugin?.slug) {
        return pluginInstallAlert(html);
    }
    let htmlObject = {};
    if (html === null) {
        html = sprintf(
            __(
                "You need to upgrade to the <strong><a href='%s' target='_blank'>Premium Version</a></strong> to use this feature.",
                "notificationx"
            ),
            "https://notificationx.com/#pricing"
        );
    }
    if (isObject(html)) {
        htmlObject = html;
        html = html.message || html.html;
    }
    let alertOptions = {
        showConfirmButton: false,
        showDenyButton: true,
        type: "warning",
        title: __("Opps...", "notificationx"),
        customClass: {
            actions: "nx-pro-alert-actions",
        },
        denyButtonText: "Close",
        ...htmlObject,
        html,
    };
    return SweetAlert(alertOptions);
};

export const permissionAlert = (html = null) => {
    let htmlObject = {};

    if (html === null) {
        // Globalized message
        html = __(
            "You are not authorized to perform this action. Please contact the administrator or check your access rights.",
            "notificationx"
        );
    }

    if (isObject(html)) {
        htmlObject = html;
        html = html.message || html.html;
    }

    let alertOptions = {
        showConfirmButton: false,
        showDenyButton: true,
        type: "warning",
        title: __("Access Denied", "notificationx"),
        customClass: {
            actions: "nx-alert-actions",
        },
        denyButtonText: __("Close", "notificationx"),
        ...htmlObject,
        html,
    };

    return SweetAlert(alertOptions);
};


export const assetsURL = (path = "", admin = true) => {
    const builderContext = useNotificationXContext();
    if (admin) {
        return builderContext.assets.admin + path;
    } else {
        return builderContext.assets.public + path;
    }
};

// Help images and animations shipped in assets/admin/images/help/, so the admin
// does not load them from notificationx.com (#242 G-14).
// assets.admin already ends with a slash.
export const helpAssetURL = (file: string) => assetsURL(`images/help/${file}`);

export const commonAssetsURL = (path = "") => {
    const builderContext = useNotificationXContext();
    return builderContext.assets.common + path;
};

export const chunkArray = (array, chunkSize) => {
    const result = [];
    for (let i = 0; i < array.length; i += chunkSize) {
        result.push(array.slice(i, i + chunkSize));
    }
    return result;
};

export const dateConvertToHumanReadable = (dateString) => {
    const options = { year: 'numeric', month: 'long', day: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit' };
    // @ts-ignore 
    return new Date(dateString).toLocaleDateString(undefined, options);
};

export const checkCSVItems = (csvUrl: string): Promise<number> => {
    return new Promise((resolve, reject) => {
        // Ensure the URL is using HTTPS if the current page is HTTPS
        const url = new URL(csvUrl, window.location.href);
        if (window.location.protocol === 'https:' && url.protocol !== 'https:') {
            url.protocol = 'https:';
        }

        const xhr = new XMLHttpRequest();
        xhr.open('GET', url.toString(), true);
        xhr.responseType = 'blob';
        xhr.onload = function() {
            if (xhr.status === 200) {
                const fileReader = new FileReader();
                fileReader.onload = function(event) {
                    const csvContent = event.target?.result as string;
                    const rows = csvContent.split('\n');
                    resolve(rows.length);
                };
                fileReader.onerror = () => reject(new Error('Error reading CSV file.'));
                fileReader.readAsText(xhr.response);
            } else {
                reject(new Error('Error fetching CSV file.'));
            }
        };
        xhr.onerror = () => reject(new Error('Error fetching CSV file.'));
        xhr.send();
    });
};

const formatCSS = (css) => {
    return css.replace(/^\s+/gm, '').trim();
};

export const defaultCustomCSSValue = ( type = '') => {    
    if (type === 'bar') {
        return formatCSS(`
            .nx-bar-inner {
                // write css code here
            }
            .nx-bar-inner .nx-bar-content-wrap {
                // write css code here
            }
            .nx-bar-inner .nx-bar-content-wrap .nx-countdown-wrapper{
                // write css code here
            }
            .nx-bar-inner .nx-bar-content-wrap .nx-countdown-wrapper .nx-countdown{
                // write css code here
            }
            .nx-bar-inner .nx-bar-content-wrap .nx-countdown-wrapper .nx-time-section{
                // write css code here
            }
            .nx-bar-inner .nx-bar-content-wrap .nx-countdown-wrapper .nx-expired-text{
                // write css code here
            }
            .nx-bar-inner .nx-bar-content-wrap .nx-inner-content-wrapper {
                // write css code here
            }
            .nx-bar-inner .nx-bar-content-wrap .nx-bar-content p {
                // write css code here
            }
            .nx-bar-inner .nx-bar-content-wrap .nx-bar-content .notificationx-link-wrapper {
                // write css code here
            }
        `);
    } else if (type === 'gdpr') {
        return formatCSS(`
            
        `);
    }
    return formatCSS(`
        .notificationx-inner {
            // write css code here
        }
        .notificationx-inner .notificationx-content {
            // write css code here
        }
        .notificationx-content .nx-first-row {
            // write css code here
        }
        .notificationx-content .nx-second-row {
            // write css code here
        }
        .notificationx-content .nx-third-row {
            // write css code here
        }
        .notificationx-content .notificationx-close {
            // write css code here
        }
        .notificationx-content .notificationx-link-wrapper {
            // write css code here
        }
    `);
}


export const fetchAsyncValue = async (data) => {
    const { limit, page } = data;
    const queryString = new URLSearchParams({ limit, page }).toString();
    return await apiFetch({
        path: `wp-scheduled-posts/v1/get-categories?${queryString}`,
        method: 'GET',
    }).then((res) => {
        return res;
    });
};


export const getAlert = (type, context) => {
    const all_sources = getIn(context, 'tabs.0.fields.0.fields.0.options');        
    const single_type = all_sources.find( (item) => item?.value == type );
    return single_type?.popup;
} 

/**
 * Calculates relative position and generates CSS for a target element relative to the base.
 * @param {string} cssTargetSelector - The CSS selector of the element to apply styles to.
 */
export const updateGeneratedCSS = (cssTargetSelector) => {    
    const baseElement = document.querySelector('#behaviour');
    const relativeElement = document.querySelector('.wprf-name-display_from');

    const label = document.querySelector('.wprf-name-display_from .wprf-control-label');
    const cssTarget = document.querySelector(cssTargetSelector);

    if (!baseElement || !relativeElement || !label || !cssTarget) {
        return;
    }

    const basePosition = baseElement.getBoundingClientRect();
    const relativePosition = relativeElement.getBoundingClientRect();
    const labelPosition = label.getBoundingClientRect();

    // Responsive behavior for device width < 960px
    if (window.innerWidth < 960) {
        cssTarget.style.position = '';
        cssTarget.style.top = '';
        cssTarget.style.left = '';
        cssTarget.style.marginLeft = '25%';
    } else {
        // Calculate relative positions for larger devices
        const top = relativePosition.top - basePosition.top;
        const left = window.innerWidth < 1150
            ? labelPosition?.width + 135
            : labelPosition?.width + 200;

        cssTarget.style.position = 'absolute';
        cssTarget.style.top = `${top}px`;
        cssTarget.style.left = `${left}px`;
        cssTarget.style.marginLeft = ''; // Clear margin-left for other sizes
    }
};

// Defined in shared/helpers.ts so the frontend bundle can use them without
// importing this admin module. Re-exported here for existing admin imports.
export { getIconUrl, themes_has_bg } from "../shared/helpers";

export const compareVersions = (v1, v2) => {
    if( v1 == null || v2 == null ) return 0;
    const a = v1.split('.').map(Number);
    const b = v2.split('.').map(Number);

    const length = Math.max(a.length, b.length);

    for (let i = 0; i < length; i++) {
        const num1 = a[i] || 0;
        const num2 = b[i] || 0;

        if (num1 > num2) return 1;
        if (num1 < num2) return -1;
    }

    return 0;
};

export default nxHelper;
