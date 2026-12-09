/**
 * Values the notification list reads from the page address, checked before
 * they are used in a request or a link. Anything unexpected falls back to
 * the default.
 */

export const LIST_STATUSES = ["all", "enabled", "disabled"];
export const DEFAULT_STATUS = "all";
export const DEFAULT_PAGE = 1;
export const MAX_PAGE = 100000;
export const DEFAULT_PER_PAGE = 20;
// The largest option in the list's "Show Notifications" select.
export const MAX_PER_PAGE = 200;
// Matches the maxLength of the `s` argument on the REST route.
export const MAX_SEARCH_LENGTH = 200;

/**
 * One of LIST_STATUSES, else "all".
 */
export const toListStatus = (value: any): string => {
    const status = typeof value === "string" ? value : "";
    return LIST_STATUSES.includes(status) ? status : DEFAULT_STATUS;
};

/**
 * A whole number from 1 to `max`, else `fallback`. Accepts a number or a
 * string of digits; a larger value is capped at `max`.
 */
export const toPositiveInt = <T = number>(value: any, fallback: T, max: number = Number.MAX_SAFE_INTEGER): number | T => {
    let number = NaN;
    if (typeof value === "number") {
        number = value;
    } else if (typeof value === "string" && /^\s*\d+\s*$/.test(value)) {
        const digits = value.trim().replace(/^0+(?=\d)/, "");
        // Too many digits to read exactly: treat it as "very large".
        number = digits.length > 15 ? Number.MAX_SAFE_INTEGER : Number(digits);
    }
    if (!Number.isInteger(number) || number < 1) {
        return fallback;
    }
    return Math.min(number, max);
};

export const toListPage = (value: any): number => toPositiveInt<number>(value, DEFAULT_PAGE, MAX_PAGE);

export const toListPerPage = (value: any): number => toPositiveInt<number>(value, DEFAULT_PER_PAGE, MAX_PER_PAGE);

/**
 * Search text as plain text: a string, without control characters or
 * unpaired surrogates, at most MAX_SEARCH_LENGTH characters. Characters are
 * counted whole, so the cut never splits one (an emoji, for example).
 */
export const toSearchText = (value: any): string => {
    if (typeof value !== "string" && typeof value !== "number") {
        return "";
    }
    // eslint-disable-next-line no-control-regex
    const text = String(value).replace(/[\u0000-\u001f\u007f]/g, "");
    // Array.from() splits by character; a lone surrogate comes out on its own.
    return Array.from(text)
        .filter((char) => !/^[\uD800-\uDFFF]$/.test(char))
        .slice(0, MAX_SEARCH_LENGTH)
        .join("");
};

/**
 * The query string for a list page link: "?page=nx-admin&status=…&per-page=…&p=…&s=…",
 * with every value checked and encoded.
 */
export const listLinkSearch = ({ status, perPage, current, s }: { status?: any; perPage?: any; current?: any; s?: any }): string => {
    const query = new URLSearchParams();
    query.set("page", "nx-admin");
    query.set("status", toListStatus(status));
    query.set("per-page", String(toListPerPage(perPage)));
    query.set("p", String(toListPage(current)));
    query.set("s", toSearchText(s));
    return `?${query.toString()}`;
};
