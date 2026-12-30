import React from "react";
import { _x, sprintf } from "@wordpress/i18n";
import { nxApplyFilters } from "../../core/hooks";

/**
 * The review platform line ("on WordPress.org", after a "·" that ends the text before it) on review cards.
 *
 * `review_platform` is a platform id saved with the notification ("none" by
 * default). The server keeps it only when the platform is offered to the
 * notification's source (NotificationX\Core\ReviewPlatform); this list is
 * checked again here, and only the listed names are ever printed, never the
 * saved value. Keep it in step with ReviewPlatform::PLATFORMS. Add-ons add
 * their own platforms (getReviewPlatforms; NotificationX Pro: Google).
 *
 * Platform names are brand names and are not translated.
 *
 * `apartFromStars`: the name must not sit next to the stars, for a platform
 * whose brand rules don't allow it. Such a line is left out where it would
 * share a row with the stars or sit in the row right above or below them, and
 * on Verified Cards that show stars (pickReviewPlatformRow, VerifiedCard).
 */
type ReviewPlatforms = Record<string, { name: string; sources: string[]; apartFromStars?: boolean }>;

export const REVIEW_PLATFORMS: ReviewPlatforms = {
    wordpress_org: { name: "WordPress.org", sources: ["wp_reviews"] },
};

const PLATFORM_ID_RE = /^[a-z0-9_]+$/;

/**
 * The built-in platforms plus the ones add-ons add through the
 * `nx_frontend_review_platforms` filter. The filter gets a copy of the list
 * and returns it with its own platforms added; the same platform goes in the
 * PHP filter `nx_review_platforms`. An add-on can't change or remove a
 * built-in platform, and an entry without a name or a source is dropped.
 */
export const getReviewPlatforms = (): ReviewPlatforms => {
    const filtered = nxApplyFilters<any>("nx_frontend_review_platforms", { ...REVIEW_PLATFORMS });
    const platforms: ReviewPlatforms = { ...REVIEW_PLATFORMS };
    if (filtered && typeof filtered === "object") {
        Object.keys(filtered).forEach((id) => {
            const platform = filtered[id];
            if (
                !Object.prototype.hasOwnProperty.call(platforms, id) &&
                PLATFORM_ID_RE.test(id) &&
                platform?.name &&
                typeof platform.name === "string" &&
                Array.isArray(platform.sources)
            ) {
                platforms[id] = platform;
            }
        });
    }
    return platforms;
};

export type ReviewPlatformInfo = { id: string; name: string; apartFromStars: boolean };

/** The card's platform, or null when there is none for this notification. */
export const getReviewPlatform = (config: any): ReviewPlatformInfo | null => {
    const id = config?.review_platform;
    if (typeof id !== "string" || !id || id === "none") {
        return null;
    }
    const platforms = getReviewPlatforms();
    if (!Object.prototype.hasOwnProperty.call(platforms, id)) {
        return null;
    }
    const platform = platforms[id];
    if (platform.sources.indexOf(config?.source) === -1) {
        return null;
    }
    return { id, name: platform.name, apartFromStars: !!platform.apartFromStars };
};

// Template tags, as written in a row before they are filled in. Built-in
// layouts write `{{time}}`; Advanced Templates may write `{{tag_time}}`.
const STAR_TAG = /{{\s*(?:tag_)?rating\s*}}/;
const TIME_TAG = /{{\s*(?:tag_)?time\s*}}/;
const NAME_TAG = /{{\s*(?:tag_)?(?:plugin_name|place_name|product_title)\s*}}/;

/**
 * The index of the row that gets the line, from the rows' template text
 * (before the tags are filled in): the row with the time, else the row with
 * the plugin, place or product name, else the first row. Never a row with the
 * stars: if the chosen row holds them, -1 (no line). With `apartFromStars`,
 * also -1 when the row right above or below it holds them.
 */
export const pickReviewPlatformRow = (rows: any[], apartFromStars = false): number => {
    if (!Array.isArray(rows) || !rows.length) {
        return -1;
    }
    const text = rows.map((row) => (typeof row === "string" ? row : ""));
    let index = text.findIndex((row) => TIME_TAG.test(row));
    if (index === -1) {
        index = text.findIndex((row) => NAME_TAG.test(row));
    }
    if (index === -1) {
        index = 0;
    }
    if (STAR_TAG.test(text[index])) {
        return -1;
    }
    if (apartFromStars && (STAR_TAG.test(text[index - 1] || "") || STAR_TAG.test(text[index + 1] || ""))) {
        return -1;
    }
    return index;
};

/** "on WordPress.org": the line's words, translated around the platform name. */
export const reviewPlatformText = (platform: ReviewPlatformInfo) =>
    sprintf(
        /* translators: %s: review platform name, e.g. Google */
        _x("on %s", "review platform: on Google", "notificationx"),
        platform.name
    );

/**
 * The dot before a line that follows other text in the same row, as HTML for
 * the end of that text (Content.tsx). Inside the text, a row that wraps keeps
 * the dot with the words before it (the no-break space inside it joins
 * them, and hides with it), and the
 * line starts its new row with "on". A <bdi> like the line, so the themes'
 * rules for the template's spans (`> span span`) don't reach it; decoration,
 * hidden from screen readers.
 */
export const REVIEW_PLATFORM_DOT_HTML = '<bdi class="nx-review-platform-sep" aria-hidden="true">\u00A0·</bdi>';

// Trailing spaces, including the &nbsp; the Advanced Template editor saves
// for a space at the end of a line.
const TRAILING_SPACE = /(?:\s|&nbsp;|&#160;)+$/i;

/**
 * A row's HTML with the dot at the end of its text. The text's trailing space
 * is dropped: the dot brings its own. An Advanced Template row is a whole
 * "<p>…</p>", so there the dot goes before the closing </p>, not after it
 * on a line of its own.
 */
export const withReviewPlatformDot = (row): string => {
    const html = String(row);
    const closing = /\s*<\/p>\s*$/i.exec(html);
    if (closing) {
        return html.slice(0, closing.index).replace(TRAILING_SPACE, "") + REVIEW_PLATFORM_DOT_HTML + "</p>";
    }
    return html.replace(TRAILING_SPACE, "") + REVIEW_PLATFORM_DOT_HTML;
};

/**
 * The line: "on WordPress.org". In a review row the dot before it ends the
 * text before the line (REVIEW_PLATFORM_DOT_HTML); Verified Cards show the
 * line on its own.
 *
 * A <bdi>, not a <span>: the themes style the template's own spans by
 * position (`p > span`, `> span span`, `> span > span`), which must not reach
 * the line. <bdi> also keeps the platform name's direction on RTL sites.
 */
export const ReviewPlatformLine = ({ platform }: { platform: ReviewPlatformInfo }) => (
    <bdi className={`nx-review-platform nx-review-platform-${platform.id}`}>{reviewPlatformText(platform)}</bdi>
);
