import React, { useEffect, useRef, useState } from "react";
import { __, _x } from "@wordpress/i18n";
import { useBuilderContext } from "quickbuilder";
import { postToTarget } from "./form";
import {
    blankFrame,
    Box,
    canRead,
    CARD_TIMEOUT,
    findCard,
    fitView,
    FRAME_SIZES,
    hiddenOnDevice,
    isLiveStep,
    isOtherPage,
    LIVE_DELAY,
    LiveDevice,
    livePanelSupported,
    livePayload,
    LOAD_TIMEOUT,
} from "./live";

/**
 * The builder's live preview panel, in the sidebar under Publish: the real
 * front-end card with the unsaved values, updated LIVE_DELAY ms after the
 * last change. See docs/features/builder-live-preview.md.
 *
 * Two frames take turns: a new render loads in the hidden one and replaces
 * the visible one when its card is there, so the panel never goes blank.
 * At most one request is in flight; a change meanwhile waits for it.
 */

export const FRAME_NAMES = ["nx-live-preview-a", "nx-live-preview-b"];

/** Screens at least this wide show the panel; narrower ones only the Preview button. */
export const SHOW_QUERY = "(min-width: 1024px)";
/** Screens at least this wide start with the panel open. */
export const OPEN_QUERY = "(min-width: 1280px)";

const matches = (query: string): boolean =>
    typeof window === "undefined" || typeof window.matchMedia !== "function" ? true : window.matchMedia(query).matches;

const useMatches = (query: string): boolean => {
    const [match, setMatch] = useState(() => matches(query));
    useEffect(() => {
        if (typeof window.matchMedia !== "function") {
            return;
        }
        const list = window.matchMedia(query);
        const update = () => setMatch(list.matches);
        update();
        // Safari before 14 has only addListener.
        if (list.addEventListener) {
            list.addEventListener("change", update);
            return () => list.removeEventListener("change", update);
        }
        list.addListener(update);
        return () => list.removeListener(update);
    }, [query]);
    return match;
};

let lastId = 0;
const useId = (prefix: string) => {
    const id = useRef("");
    if (!id.current) {
        lastId += 1;
        id.current = `${prefix}-${lastId}`;
    }
    return id.current;
};

/** Renames a frame's window back to its name before a post (see form.ts resetFrameName()). */
const nameFrame = (frame: HTMLIFrameElement | null, name: string) => {
    if (!frame) {
        return;
    }
    frame.name = name;
    try {
        if (frame.contentWindow && frame.contentWindow.name !== name) {
            frame.contentWindow.name = name;
        }
    } catch (e) {
        // A frame on another origin can't be renamed.
    }
};

/** Why a render has no card: none came (`card`), or the frame shows another page (`page`). */
type Failure = "" | "card" | "page";

type FramesProps = {
    values: any;
    device: LiveDevice;
    url: string;
    replay: number;
};

export const LiveFrames = ({ values, device, url, replay }: FramesProps) => {
    const frames = useRef<(HTMLIFrameElement | null)[]>([null, null]);
    const view = useRef<HTMLDivElement | null>(null);
    const [visible, setVisible] = useState(-1);
    const [card, setCard] = useState<Box | null>(null);
    const [failed, setFailed] = useState<Failure>("");
    const [busy, setBusy] = useState(false);
    const [panelWidth, setPanelWidth] = useState(0);

    // Request state, kept out of renders.
    const state = useRef({
        visible: -1,
        inFlight: -1,
        queued: null as null | { payload: { [key: string]: string }; key: string },
        sent: "",
        poll: 0,
        // Ends a request whose frame never loads.
        watchdog: 0,
        timers: [] as number[],
        hiddenChange: false,
        mounted: true,
        // The frame got another page: only a reload of the builder helps.
        stopped: false,
        // The first render still plays the entrance animation.
        entrance: true,
    });
    const latest = useRef({ values, device, url });
    latest.current = { values, device, url };

    const later = (fn: () => void, ms: number) => {
        const id = window.setTimeout(fn, ms);
        state.current.timers.push(id);
        return id;
    };

    const send = (payload: { [key: string]: string }, key: string) => {
        const s = state.current;
        if (!s.mounted) {
            return;
        }
        if (s.inFlight !== -1) {
            s.queued = { payload, key };
            return;
        }
        const target = 0 === s.visible ? 1 : 0;
        const name = FRAME_NAMES[target];
        s.inFlight = target;
        s.sent = key;
        if (payload["nx-preview-replay"]) {
            s.entrance = false;
        }
        setBusy(true);
        nameFrame(frames.current[target], name);
        postToTarget(latest.current.url, "post", name, payload);
        // Without a load event nothing else would end the request, and every
        // later change would wait for it.
        s.watchdog = later(() => finish(target, null, "card"), LOAD_TIMEOUT);
    };

    // Builds the request from the current values; skipped when nothing
    // changed. Returns whether a request was sent or queued. `force` (the
    // Replay button) sends even unchanged values or in a hidden tab.
    const update = (replayIt = false, force = false): boolean => {
        const s = state.current;
        if (s.stopped) {
            return false;
        }
        const { values: current, device: currentDevice } = latest.current;
        // A change that waits for the request in flight is out of date now,
        // unless it is a Replay.
        const dropQueued = () => {
            if (s.queued && !s.queued.payload["nx-preview-replay"]) {
                s.queued = null;
            }
        };
        if (hiddenOnDevice(current, currentDevice)) {
            dropQueued();
            return false;
        }
        if (typeof document !== "undefined" && document.hidden && !force) {
            dropQueued();
            s.hiddenChange = true;
            return false;
        }
        const payload = livePayload(current, currentDevice, replayIt);
        const key = `${currentDevice}:${payload["nx-preview"]}`;
        if (!force && key === s.sent) {
            // Back to what is shown or loading.
            dropQueued();
            return false;
        }
        send(payload, key);
        return true;
    };

    const finish = (index: number, box: Box | null, failure: Failure) => {
        const s = state.current;
        if (!s.mounted || s.inFlight !== index) {
            return;
        }
        window.clearTimeout(s.watchdog);
        s.inFlight = -1;
        s.visible = index;
        setVisible(index);
        setCard(box);
        setFailed(failure);
        setBusy(false);
        if ("page" === failure) {
            // Every later request would get that page too. It must not keep
            // running in the frame either.
            s.stopped = true;
            s.queued = null;
            frames.current.forEach(blankFrame);
            return;
        }
        if (!failure) {
            // Images and a replayed entrance can still move the card.
            [700, 1600].forEach((ms) =>
                later(() => {
                    if (state.current.visible !== index) {
                        return;
                    }
                    const again = findCard(frames.current[index]);
                    if (again) {
                        setCard(again);
                    }
                }, ms)
            );
        }
        if (s.queued) {
            const next = s.queued;
            s.queued = null;
            if (next.key !== s.sent || next.payload["nx-preview-replay"]) {
                send(next.payload, next.key);
            }
        }
    };

    const onLoad = (index: number) => {
        const s = state.current;
        if (s.inFlight !== index) {
            // The empty document a new frame starts with.
            return;
        }
        // Loaded: from here CARD_TIMEOUT limits the wait.
        window.clearTimeout(s.watchdog);
        const frame = frames.current[index];
        const poll = ++s.poll;
        const started = Date.now();
        const look = () => {
            if (!state.current.mounted || state.current.poll !== poll) {
                return;
            }
            if (!canRead(frame)) {
                // Another origin: the card can't be measured, show its corner.
                finish(index, null, "");
                return;
            }
            if (isOtherPage(frame)) {
                finish(index, null, "page");
                return;
            }
            const box = findCard(frame);
            if (box) {
                finish(index, box, "");
            } else if (Date.now() - started >= CARD_TIMEOUT) {
                finish(index, null, "card");
            } else {
                later(look, 100);
            }
        };
        look();
    };

    useEffect(() => {
        const s = state.current;
        s.mounted = true;
        const onVisibility = () => {
            if (!document.hidden && state.current.hiddenChange) {
                state.current.hiddenChange = false;
                update(state.current.entrance);
            }
        };
        document.addEventListener("visibilitychange", onVisibility);
        return () => {
            s.mounted = false;
            s.timers.forEach((id) => window.clearTimeout(id));
            document.removeEventListener("visibilitychange", onVisibility);
        };
    }, []);

    // The first load and every change: LIVE_DELAY after the last change, so
    // the values the builder fills in while it opens make one request. The
    // first one plays the entrance animation.
    useEffect(() => {
        const id = window.setTimeout(() => update(state.current.entrance), LIVE_DELAY);
        return () => window.clearTimeout(id);
    }, [values]);

    // Desktop / Mobile: at once.
    const firstDevice = useRef(true);
    useEffect(() => {
        if (firstDevice.current) {
            firstDevice.current = false;
            return;
        }
        setCard(null);
        if (!update(state.current.entrance)) {
            // That width's render is already loaded: measure the card again
            // once the frame has its new size.
            later(() => {
                const box = findCard(frames.current[state.current.visible]);
                if (box) {
                    setCard(box);
                }
            }, 50);
        }
    }, [device]);

    // Replay: at once, with the entrance animation.
    useEffect(() => {
        if (replay > 0) {
            update(true, true);
        }
    }, [replay]);

    // The panel's width decides the scale.
    useEffect(() => {
        const element = view.current;
        if (!element) {
            return;
        }
        setPanelWidth(element.clientWidth);
        if (typeof ResizeObserver === "undefined") {
            return;
        }
        const observer = new ResizeObserver(([entry]) => setPanelWidth(entry.contentRect.width));
        observer.observe(element);
        return () => observer.disconnect();
    }, []);

    const size = FRAME_SIZES[device];
    const fit = fitView(card, size, values?.position, panelWidth);
    const hidden = hiddenOnDevice(values, device);

    return (
        <div className="nx-live-preview__body" aria-busy={busy}>
            {hidden && <p className="nx-live-preview__note">{__("This notification is hidden on mobile.", "notificationx")}</p>}
            {!hidden && failed && (
                <p className="nx-live-preview__note">
                    {"page" === failed
                        ? __("The live preview couldn't load. Reload this page and try again.", "notificationx")
                        : __("The live preview couldn't load on this site. Use Preview instead.", "notificationx")}
                </p>
            )}
            <div
                ref={view}
                className={`nx-live-preview__view${hidden || failed ? " is-hidden" : ""}${visible < 0 ? " is-empty" : ""}`}
                style={{ height: visible < 0 ? 120 : fit.height }}
            >
                {busy && <div className="nx-live-preview__loading" aria-hidden="true" />}
                {FRAME_NAMES.map((name, index) => (
                    <iframe
                        key={name}
                        ref={(element) => {
                            frames.current[index] = element;
                        }}
                        name={name}
                        title={__("Live preview of this notification", "notificationx")}
                        tabIndex={-1}
                        aria-hidden={index !== visible}
                        className={index === visible ? "is-visible" : ""}
                        width={size.width}
                        height={size.height}
                        style={{
                            width: size.width,
                            height: size.height,
                            transform: `translate(${fit.x}px, ${fit.y}px) scale(${fit.scale})`,
                        }}
                        onLoad={() => onLoad(index)}
                    />
                ))}
            </div>
        </div>
    );
};

/**
 * Sidebar widget: shown on the Design, Content and Customize steps for
 * floating cards, on screens at least 1024px wide; open by default from
 * 1280px. Whether it is open is not remembered.
 */
const LivePreview = () => {
    const builder = useBuilderContext();
    const values = builder?.values || {};
    const preview = builder?.config?.content_heading?.preview;
    const step = builder?.config?.active;
    const wide = useMatches(SHOW_QUERY);
    const [open, setOpen] = useState(() => matches(OPEN_QUERY));
    const [device, setDevice] = useState<LiveDevice>("desktop");
    const [replay, setReplay] = useState(0);
    const titleId = useId("nx-live-preview-title");
    const bodyId = useId("nx-live-preview-body");

    const url = preview?.urls?.default || "";
    if (!wide || !url || !isLiveStep(step) || !livePanelSupported(values, preview)) {
        return null;
    }
    const hidden = hiddenOnDevice(values, device);

    return (
        <section className="nx-live-preview sidebar-widget nx-widget" aria-labelledby={titleId}>
            <div className="nx-widget-title">
                <h4 id={titleId}>
                    <button
                        type="button"
                        className="nx-live-preview__toggle"
                        aria-expanded={open}
                        aria-controls={open ? bodyId : undefined}
                        onClick={() => setOpen(!open)}
                    >
                        {__("Live preview", "notificationx")}
                        <span className={`nx-live-preview__caret${open ? " is-open" : ""}`} aria-hidden="true" />
                    </button>
                </h4>
            </div>
            {open && (
                <div className="nx-widget-content" id={bodyId}>
                    <div className="nx-live-preview__tools">
                        <div className="nx-live-preview__devices" role="group" aria-label={__("Preview width", "notificationx")}>
                            <button type="button" aria-pressed={"desktop" === device} onClick={() => setDevice("desktop")}>
                                {__("Desktop", "notificationx")}
                            </button>
                            <button type="button" aria-pressed={"phone" === device} onClick={() => setDevice("phone")}>
                                {__("Mobile", "notificationx")}
                            </button>
                        </div>
                        <button
                            type="button"
                            className="nx-live-preview__replay"
                            disabled={hidden}
                            onClick={() => setReplay((n) => n + 1)}
                        >
                            {_x("Replay", "re-run the entrance animation", "notificationx")}
                        </button>
                    </div>
                    <LiveFrames values={values} device={device} url={url} replay={replay} />
                </div>
            )}
        </section>
    );
};

export default LivePreview;
