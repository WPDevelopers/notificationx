import React, { useEffect, useLayoutEffect, useRef, useState } from "react";
import { __ } from "@wordpress/i18n";
import classNames from "classnames";
import { postToTarget } from "../preview/form";

/**
 * An Elementor bar's real design in the Design tab.
 *
 * Posts the design id and the builder's preview nonce into a hidden frame on
 * the site's front page. PressBar::design_preview_setup() answers with a bare
 * page of the design, rendered as on the live site, and the page reports its
 * height with a `{ type: MESSAGE_TYPE, height, ready }` message. Until the page
 * is ready, and whenever it can't be (no nonce or home URL, an error page, a
 * site that refuses frames, a timeout), `fallback` shows instead: today's
 * picture of the design.
 *
 * The page is laid out at `viewportWidth`, so Elementor applies the desktop,
 * tablet or mobile layout of that width, and scaled down when the space is
 * narrower. It is never scaled up.
 */

export const MESSAGE_TYPE = "nx-bar-design-preview";
/** Field names checked by PressBar::design_preview_status(). */
export const DESIGN_FIELD = "nx-bar-design-preview";
export const NONCE_FIELD = "nx-preview-nonce";
/** How long the page may take to load before the picture stays. */
export const READY_TIMEOUT = 8000;
/** After the frame loads, how long to wait for its "ready" message. */
export const LOAD_GRACE = 2500;
/** How long a frame must stay on screen before it sends the request. */
export const POST_DELAY = 300;
/**
 * The page runs the site's scripts with the admin's session. The sandbox
 * stops them from navigating the builder away by accident (a frame-buster),
 * opening popups or submitting forms. Scripts and same-origin stay, so
 * Elementor runs, the builder's POST keeps its cookies and the height
 * message arrives. It is not a wall against a hostile script: on the same
 * origin, a script in the frame can still reach the builder's window.
 */
export const SANDBOX = "allow-scripts allow-same-origin";
export const MIN_HEIGHT = 20;
export const MAX_HEIGHT = 600;
/** Layout widths: above Elementor's tablet breakpoint (1024), its tablet and a phone. */
export const VIEWPORT_WIDTHS = { desktop: 1280, tablet: 768, phone: 375 };

export const clampHeight = (height) => Math.min(MAX_HEIGHT, Math.max(MIN_HEIGHT, Math.ceil(height)));

/** The front page as a URL, or null when it isn't an http(s) address. */
export const homeUrl = (home) => {
    if (!home || typeof home !== "string") {
        return null;
    }
    try {
        const url = new URL(home, window.location.href);
        return url.protocol === "http:" || url.protocol === "https:" ? url : null;
    } catch (e) {
        return null;
    }
};

/** Scale that fits `viewportWidth` into `available` pixels (at most 1). */
export const fitScale = (available, viewportWidth) => {
    if (!available || !viewportWidth || available >= viewportWidth) {
        return 1;
    }
    return available / viewportWidth;
};

let frameCount = 0;

const BarDesignFrame = ({ elementorId, home, viewportWidth = VIEWPORT_WIDTHS.desktop, fallback = null, className = "" }) => {
    const wrapRef = useRef(null);
    const frameRef = useRef(null);
    const nameRef = useRef("");
    if (!nameRef.current) {
        frameCount += 1;
        nameRef.current = `nx-bar-design-preview-${frameCount}`;
    }
    const boxRef = useRef(null);
    const timers = useRef({});
    const posted = useRef(false);
    const [status, setStatus] = useState("loading");
    const [height, setHeight] = useState(0);
    const [available, setAvailable] = useState(0);
    // Without IntersectionObserver every frame counts as shown.
    const [shown, setShown] = useState(() => typeof window.IntersectionObserver !== "function");

    const nonce = window.notificationxTabs?.preview_nonce || "";
    const url = homeUrl(home);
    const canPreview = !!(elementorId && nonce && url);
    const action = url ? url.href : "";

    // The request is a full front-end page load: send it only once the
    // frame is on screen (a hidden tab sends nothing).
    useEffect(() => {
        const box = boxRef.current;
        if (!canPreview || shown || !box) {
            return undefined;
        }
        const observer = new window.IntersectionObserver((entries) => {
            if (entries.some((entry) => entry.isIntersecting)) {
                observer.disconnect();
                setShown(true);
            }
        });
        observer.observe(box);
        return () => observer.disconnect();
    }, [canPreview, shown]);

    const fail = () => setStatus((current) => (current === "ready" ? current : "failed"));

    // After the frame loads, its "ready" message must follow soon: an error
    // page (403, 404) or a refused frame never sends one.
    const onFrameLoad = () => {
        if (!posted.current) {
            return;
        }
        const frame = frameRef.current;
        try {
            // The frame's first, empty document; not the answer.
            if (frame && frame.contentWindow && frame.contentWindow.location.href === "about:blank") {
                return;
            }
        } catch (e) {
            // Another origin: the answer has loaded.
        }
        clearTimeout(timers.current.grace);
        timers.current.grace = setTimeout(fail, LOAD_GRACE);
    };

    // Post the request; listen for the page's height and "ready".
    useEffect(() => {
        if (!canPreview || !shown) {
            return undefined;
        }
        setStatus("loading");
        setHeight(0);
        posted.current = false;
        const t = timers.current;
        const origin = new URL(action).origin;
        const onMessage = (event) => {
            // Only the page this request loads: not one still loading from before.
            if (!posted.current) {
                return;
            }
            const frame = frameRef.current;
            if (!frame || event.source !== frame.contentWindow || event.origin !== origin) {
                return;
            }
            const data = event.data;
            if (!data || typeof data !== "object" || data.type !== MESSAGE_TYPE) {
                return;
            }
            const value = Number(data.height);
            if (!Number.isFinite(value)) {
                return;
            }
            setHeight(clampHeight(value));
            if (data.ready === true) {
                clearTimeout(t.grace);
                setStatus((current) => (current === "failed" ? current : "ready"));
            }
        };
        window.addEventListener("message", onMessage);
        // A short wait: the builder may mount the field again right away,
        // and only the frame that stays sends the request.
        t.post = setTimeout(() => {
            const frame = frameRef.current;
            // Never post to a name no frame has: that opens a new tab.
            if (!frame || !frame.isConnected) {
                fail();
                return;
            }
            frame.name = nameRef.current;
            try {
                // A page may rename its own window; the form posts to this name.
                if (frame.contentWindow && frame.contentWindow.name !== nameRef.current) {
                    frame.contentWindow.name = nameRef.current;
                }
            } catch (e) {
                // Another origin: it can't be renamed from here.
            }
            posted.current = true;
            t.ready = setTimeout(fail, READY_TIMEOUT);
            postToTarget(action, "post", nameRef.current, {
                [DESIGN_FIELD]: String(elementorId),
                [NONCE_FIELD]: nonce,
            });
        }, POST_DELAY);
        return () => {
            window.removeEventListener("message", onMessage);
            clearTimeout(t.post);
            clearTimeout(t.ready);
            clearTimeout(t.grace);
            posted.current = false;
        };
    }, [canPreview, shown, action, elementorId, nonce]);

    // Width available for the frame.
    useLayoutEffect(() => {
        const wrap = wrapRef.current;
        if (!canPreview || !wrap) {
            return undefined;
        }
        const measure = () => setAvailable(wrap.clientWidth);
        measure();
        const ResizeObserver = window.ResizeObserver;
        if (ResizeObserver) {
            const observer = new ResizeObserver(measure);
            observer.observe(wrap);
            return () => observer.disconnect();
        }
        window.addEventListener("resize", measure);
        return () => window.removeEventListener("resize", measure);
    }, [canPreview]);

    if (!canPreview || status === "failed") {
        return fallback;
    }

    const ready = status === "ready";
    const scale = fitScale(available, viewportWidth);
    const shownWidth = Math.round(viewportWidth * scale);
    const offset = available > shownWidth ? Math.round((available - shownWidth) / 2) : 0;

    return (
        <div ref={boxRef} className={classNames("nx-bar-design-frame", className, { "nx-bar-design-frame--ready": ready })}>
            {!ready && fallback}
            <div
                ref={wrapRef}
                className="nx-bar-design-frame__space"
                style={{ height: ready ? Math.round(height * scale) : 0 }}
            >
                <iframe
                    ref={frameRef}
                    name={nameRef.current}
                    title={__("Preview", "notificationx")}
                    className="nx-bar-design-frame__iframe"
                    scrolling="no"
                    sandbox={SANDBOX}
                    tabIndex={-1}
                    onLoad={onFrameLoad}
                    style={{
                        width: viewportWidth,
                        height: height || MIN_HEIGHT,
                        left: offset,
                        transform: scale < 1 ? `scale(${scale})` : undefined,
                        visibility: ready ? "visible" : "hidden",
                    }}
                />
            </div>
        </div>
    );
};

export default BarDesignFrame;
