import { previewPayload } from "./form";

/**
 * The builder's live preview panel (LivePreview.tsx): helpers without React,
 * so Jest can check them directly.
 *
 * The panel sends the Preview request (previewPayload()) into a small frame,
 * with `nx-preview-mode=panel`: the server then shows the card at once and
 * keeps it, without sound, on a bare page (Preview::panel_notifications()).
 */

/** Builder steps that show the panel. */
export const LIVE_STEPS = ["design_tab", "content_tab", "customize_tab"];

/** Wait after the last change before the panel updates. */
export const LIVE_DELAY = 600;

/** How long a new render may take to show its card before the note shows. */
export const CARD_TIMEOUT = 4000;

/** How long a frame may take to load before the panel stops waiting for it. */
export const LOAD_TIMEOUT = 20000;

/** The body class of the panel's own page (includes/FrontEnd/views/preview-panel.php). */
export const PANEL_PAGE_CLASS = "nx-preview-panel";

export type LiveDevice = "desktop" | "phone";

/**
 * The frame's own size. The desktop frame is wider than 768px, so the theme's
 * desktop styles apply; the phone frame is narrower than 480px.
 */
export const FRAME_SIZES: { [device in LiveDevice]: { width: number; height: number } } = {
    desktop: { width: 1280, height: 720 },
    phone: { width: 390, height: 720 },
};

/** Area shown when the card can't be measured (a frame on another origin). */
export const CORNER = { width: 560, height: 260 };

/** Space kept around the card. */
export const CARD_PADDING = 16;

export type LiveConfig = { types: string[]; sources: string[] };

/**
 * The panel's settings from the Preview button's config
 * (`content_heading.preview.live_preview`), or null when they are missing:
 * then the panel is not shown (e.g. a builder config cached before the panel
 * existed).
 */
export const liveConfig = (preview: any): LiveConfig | null => {
    const live = preview?.live_preview;
    if (!live || !Array.isArray(live.types) || !Array.isArray(live.sources)) {
        return null;
    }
    return { types: live.types, sources: live.sources };
};

/**
 * Whether the panel can show this notification: a floating card, not a bar,
 * popup, cookie notice, inline type or Flashing Tab, and not a source whose
 * Preview opens its own page (`urls[source]`, from `nx_preview_url`).
 */
export const livePanelSupported = (values: any, preview: any): boolean => {
    const live = liveConfig(preview);
    const type = values?.type;
    const source = values?.source;
    if (!live || !type || !source) {
        return false;
    }
    if (live.types.includes(type) || live.sources.includes(source)) {
        return false;
    }
    if (/_inline$/.test(source)) {
        return false;
    }
    return !preview?.urls?.[source];
};

/** Whether the current builder step shows the panel. */
export const isLiveStep = (step: unknown): boolean => typeof step === "string" && LIVE_STEPS.includes(step);

/**
 * Whether the site hides this notification on phones: Notification
 * Visibility → Mobile is unticked. `hide_on_mobile` set means "show on
 * mobile" (FrontEnd::filtered_notifications() skips the card when it is empty).
 */
export const hiddenOnDevice = (values: any, device: LiveDevice): boolean =>
    "phone" === device && !values?.hide_on_mobile;

/**
 * The panel's request: the Preview request plus the panel mode, and the
 * replay flag when the entrance animation should play.
 */
export const livePayload = (values: any, device: LiveDevice, replay = false): { [key: string]: string } => {
    const payload: { [key: string]: string } = {
        ...previewPayload(values, device),
        "nx-preview-mode": "panel",
    };
    if (replay) {
        payload["nx-preview-replay"] = "1";
    }
    return payload;
};

export type Box = { left: number; top: number; width: number; height: number };

export type LiveView = {
    /** Frame scale. */
    scale: number;
    /** Frame offset in panel pixels. */
    x: number;
    y: number;
    /** Panel body height in pixels. */
    height: number;
};

const clamp = (value: number, min: number, max: number) => Math.min(Math.max(value, min), Math.max(min, max));

/**
 * Which part of the frame the panel shows, and at what scale: the card with
 * some space around it, never larger than its real size. Without a card box,
 * the bottom corner of the card's position (top corner for top positions).
 */
export const fitView = (card: Box | null, frame: { width: number; height: number }, position: string, panelWidth: number): LiveView => {
    let region: Box;
    if (card && card.width > 0 && card.height > 0) {
        region = {
            left: card.left - CARD_PADDING,
            top: card.top - CARD_PADDING,
            width: card.width + 2 * CARD_PADDING,
            height: card.height + 2 * CARD_PADDING,
        };
    } else {
        const width = Math.min(frame.width, CORNER.width);
        const height = Math.min(frame.height, CORNER.height);
        region = {
            left: /right/.test(position || "") ? frame.width - width : 0,
            top: /^top/.test(position || "") ? 0 : frame.height - height,
            width,
            height,
        };
    }
    region.width = Math.min(region.width, frame.width);
    region.height = Math.min(region.height, frame.height);
    region.left = clamp(region.left, 0, frame.width - region.width);
    region.top = clamp(region.top, 0, frame.height - region.height);

    const width = panelWidth > 0 ? panelWidth : region.width;
    const scale = Math.min(1, width / region.width);
    // A card narrower than the panel stays centred at its real size.
    const centre = Math.max(0, (width - region.width * scale) / 2);
    return {
        scale,
        // `|| 0`: no -0 in the transform.
        x: Math.round(centre - region.left * scale) || 0,
        y: Math.round(-region.top * scale) || 0,
        height: Math.round(region.height * scale),
    };
};

/** Card selectors: free's card and NotificationX Pro's mobile card. */
export const CARD_SELECTOR = ".notificationx-frontend .nx-notification, .notificationx-frontend .nx-res-notification";

/** The frame's document, or null when it can't be read (another origin, or not loaded). */
const frameDocument = (frame: HTMLIFrameElement | null): Document | null => {
    try {
        const doc = frame?.contentDocument || null;
        return doc && "about:blank" !== frame?.contentWindow?.location?.href ? doc : null;
    } catch (e) {
        return null;
    }
};

/**
 * Whether the frame shows a page that is not the panel's own, for example the
 * home page when the preview nonce is out of date. A card on such a page is
 * one of the site's live notifications, not the preview. False while the
 * frame is empty or can't be read.
 */
export const isOtherPage = (frame: HTMLIFrameElement | null): boolean => {
    const body = frameDocument(frame)?.body;
    return !!body && !body.classList.contains(PANEL_PAGE_CLASS);
};

/**
 * The card's box in a frame, `null` when there is no card yet, or `false`
 * when the frame can't be read (another origin, or not loaded) or shows a
 * page that is not the panel's own.
 */
export const findCard = (frame: HTMLIFrameElement | null): Box | null | false => {
    const doc = frameDocument(frame);
    if (!doc || isOtherPage(frame)) {
        return false;
    }
    const card = doc.querySelector(CARD_SELECTOR) as HTMLElement | null;
    if (!card) {
        return null;
    }
    const box = card.getBoundingClientRect();
    if (!box.width || !box.height) {
        return null;
    }
    return { left: box.left, top: box.top, width: box.width, height: box.height };
};

/** Empties a frame, so that the page in it stops running. */
export const blankFrame = (frame: HTMLIFrameElement | null) => {
    try {
        frame?.contentWindow?.location.replace("about:blank");
    } catch (e) {
        // The frame is gone.
    }
};

/** Whether the frame's page can be read from the builder (same origin). */
export const canRead = (frame: HTMLIFrameElement | null): boolean => {
    try {
        return !!frame?.contentDocument;
    } catch (e) {
        return false;
    }
};
