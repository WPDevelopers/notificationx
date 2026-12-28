import React, { useEffect, useMemo, useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { useBuilderContext } from 'quickbuilder';
import { toBase64 } from 'js-base64';
import NxIcon from './NxIcon';
import PreviewModal from '../fields/PreviewModal';

// The front-end preview (Preview.php) renders at the device size; the widget
// then zooms in on the notification itself. The runtime picks its mobile and
// tablet layouts from the frame width (max-width 480px / 768px media
// queries), so a device switch only resizes the frame: the new layout shows at
// once, and a fresh copy for that device (the server filters by device) loads
// behind it. No #phone hash: useNotificationX reads it with the old meaning of
// `hide_on_mobile` and would hide the notification.
type Device = 'desktop' | 'tablet' | 'phone';
type Viewport = { width: number; height: number };
const DEVICES: { [key in Device]: Viewport } = {
    desktop: { width: 1280, height: 720 },
    tablet: { width: 768, height: 1024 },
    phone: { width: 390, height: 844 },
};
const DEVICE_STORAGE_KEY = 'nx_preview_widget_device';

// Stroke icons in the text colour (admin CSS fills the bundled device SVGs).
const deviceIcon = (body: React.ReactNode) => (
    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false">
        {body}
    </svg>
);
const EXPAND_ICON = (
    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false">
        <path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7" />
    </svg>
);
const DEVICE_ICONS: { [key in Device]: React.ReactNode } = {
    desktop: deviceIcon(<><rect x="2" y="3" width="20" height="14" rx="2" /><path d="M8 21h8M12 17v4" /></>),
    tablet: deviceIcon(<><rect x="4" y="2" width="16" height="20" rx="2" /><path d="M11 18h2" /></>),
    phone: deviceIcon(<><rect x="6" y="2" width="12" height="20" rx="2" /><path d="M11 18h2" /></>),
};
// `.nx-res-notification`: the mobile responsive themes (Pro), shown on phones.
const NOTIFICATION_SELECTOR = '.nx-notification, .nx-res-notification, .nx-popup, .nx-exit-intent-popup, .nx-gdpr-card, .nx-bar';
const PADDING = 12;
const MIN_STAGE_HEIGHT = 220;
const MAX_STAGE_HEIGHT = 440;
// Typing waits this long before reloading; a theme pick or a device switch
// reloads at once.
const REFRESH_DELAY = 400;
const POLL_INTERVAL = 50;
const POLL_TIMEOUT = 5000;
// Picking another theme changes the whole layout: reload without waiting.
// Design tab state (ThemeSummary, the theme tabs), not notification settings.
const UI_ONLY_FIELDS = ['theme_summary', 'themes_tab', 'advance_design_status'];
const INSTANT_FIELDS = ['themes', 'responsive_themes', 'type', 'source', 'position'];

// Still mode: show the notification at once, without animation, and keep it
// on screen while the settings are edited.
const STILL_SETTINGS = {
    delay_before: 0.1,
    display_for: 86400,
    delay_between: 0.1,
    cookie_visibility_delay_before: 0.1,
    animation_notification_show: 'default',
    animation_notification_hide: 'default',
};

// Types without a notification box to show here: the Notification Bar has its
// own full-width preview, and Flashing Tab changes the browser tab.
const UNSUPPORTED_TYPES = ['notification_bar', 'flashing_tab'];

type Box = { x: number; y: number; width: number; height: number };

// Still mode: no entrance animation or transition in the frame, so the
// notification is measured and shown as soon as it renders.
const STILL_STYLE_ID = 'nx-preview-widget-still';
const freezeMotion = (frame: HTMLIFrameElement | null) => {
    try {
        const doc = frame?.contentDocument;
        if (!doc || doc.getElementById(STILL_STYLE_ID) || !(doc.head || doc.documentElement)) {
            return;
        }
        const style = doc.createElement('style');
        style.id = STILL_STYLE_ID;
        style.textContent = '*,*::before,*::after{animation-duration:0s!important;animation-delay:0s!important;transition:none!important}';
        (doc.head || doc.documentElement).appendChild(style);
    } catch (e) {
        // Not readable: measured as it moves.
    }
};

const savedDevice = (): Device => {
    try {
        const stored = window.localStorage?.getItem(DEVICE_STORAGE_KEY) as Device;
        return stored && DEVICES[stored] ? stored : 'desktop';
    } catch (e) {
        return 'desktop';
    }
};

const findNotification = (frame: HTMLIFrameElement | null, VIEWPORT: Viewport): Box | null => {
    try {
        const doc = frame?.contentDocument;
        if (!doc) {
            return null;
        }
        const el = Array.from(doc.querySelectorAll(NOTIFICATION_SELECTOR)).find((node) => {
            const rect = node.getBoundingClientRect();
            return rect.width > 0 && rect.height > 0;
        });
        if (!el) {
            return null;
        }
        // Include parts that stick out of the box (tabs, badges, close buttons).
        let { left, top, right, bottom } = el.getBoundingClientRect();
        el.querySelectorAll('*').forEach((child) => {
            const rect = child.getBoundingClientRect();
            if (rect.width > 0 && rect.height > 0) {
                left = Math.min(left, rect.left);
                top = Math.min(top, rect.top);
                right = Math.max(right, rect.right);
                bottom = Math.max(bottom, rect.bottom);
            }
        });
        const x = Math.max(Math.floor(left) - PADDING, 0);
        const y = Math.max(Math.floor(top) - PADDING, 0);
        const width = Math.min(Math.ceil(right) + PADDING, VIEWPORT.width) - x;
        const height = Math.min(Math.ceil(bottom) + PADDING, VIEWPORT.height) - y;
        // Still outside the page (sliding in).
        if (width <= PADDING * 2 || height <= PADDING * 2) {
            return null;
        }
        return { x, y, width, height };
    } catch (e) {
        return null;
    }
};

/**
 * Sidebar preview of the selected notification. It shows the notification
 * still and updates as the settings change; Play runs it with the timing and
 * animation settings.
 */
const PreviewWidget = () => {
    const context = useBuilderContext();
    const builderValues = context?.values || {};
    // Builder-only state does not change the notification: no reload for it.
    const values = useMemo(() => {
        const copy = { ...builderValues };
        UI_ONLY_FIELDS.forEach((key) => delete copy[key]);
        return copy;
    }, [builderValues]);
    const activeStep = context?.config?.active;
    const tabsConfig = (window as any).notificationxTabs?.config;
    const previewConfig = context?.config?.preview_widget || tabsConfig?.preview_widget
        || context?.config?.content_heading?.preview || tabsConfig?.content_heading?.preview;
    const urls = previewConfig?.urls || {};
    const needsOwnPage = values.type === 'inline' || values.source === 'woocommerce_sales_inline';
    const url = urls[values.source] || (needsOwnPage ? '' : urls.default);
    const isAvailable = !!activeStep && activeStep !== 'source_tab' && !!values.source && !UNSUPPORTED_TYPES.includes(values.type);
    const isShown = isAvailable && !!url;
    // Inline notifications need a page with the product or course; without
    // one, say so here (this used to be in the Preview popup).
    const missingPageMessage = isAvailable && !url && needsOwnPage ? previewConfig?.errors?.[values.source] : '';

    const stageRef = useRef<HTMLDivElement>(null);
    const frameRefs = [useRef<HTMLIFrameElement>(null), useRef<HTMLIFrameElement>(null)];
    const frameNames = useRef([0, 1].map((i) => `nx-preview-widget-${i}-${Math.random().toString(36).slice(2)}`));
    const pendingFrame = useRef<number | null>(null);
    const lastPayload = useRef('');
    const lastValues = useRef<any>(null);
    const lastDevice = useRef<Device | null>(null);
    const loadedDevice = useRef<Device | null>(null);
    const resizeToken = useRef(0);
    const loadToken = useRef(0);
    const pollTimer = useRef<number>();
    const resizeTimer = useRef<number>();

    const [visibleFrame, setVisibleFrame] = useState(0);
    const [box, setBox] = useState<Box | null>(null);
    const [stageWidth, setStageWidth] = useState(0);
    const [playing, setPlaying] = useState(false);
    const [loading, setLoading] = useState(false);
    const [device, setDevice] = useState<Device>(savedDevice);
    const [largeOpen, setLargeOpen] = useState(false);
    const VIEWPORT = DEVICES[device];
    const viewportRef = useRef(VIEWPORT);
    viewportRef.current = VIEWPORT;
    const boxRef = useRef(box);
    boxRef.current = box;

    const chooseDevice = (next: Device) => {
        if (next === device) {
            return;
        }
        setDevice(next);
        try {
            window.localStorage?.setItem(DEVICE_STORAGE_KEY, next);
        } catch (e) {
            // Private mode: the choice lasts for this page only.
        }
    };

    // Settings changes show in still mode; playing again picks them up.
    const settingsKey = useMemo(() => JSON.stringify(values), [values]);
    const payload = useMemo(() => {
        const settings = playing ? { ...values } : { ...values, ...STILL_SETTINGS };
        return toBase64(JSON.stringify({ ...settings, previewType: device, nx_preview_isolated: true }));
    }, [settingsKey, playing, device]);

    useEffect(() => {
        setPlaying(false);
    }, [settingsKey]);

    useEffect(() => {
        const el = stageRef.current;
        if (!el) {
            return;
        }
        setStageWidth(el.clientWidth);
        if (typeof ResizeObserver === 'undefined') {
            return;
        }
        const observer = new ResizeObserver(([entry]) => setStageWidth(entry.contentRect.width));
        observer.observe(el);
        return () => observer.disconnect();
    }, [isShown]);

    // Measure a frame until the notification stops moving (the runtime slides
    // it in), then call `done` with its box, or null when it never showed.
    const settle = (
        index: number,
        isCurrent: () => boolean,
        timer: React.MutableRefObject<number | undefined>,
        timeout: number,
        done: (found: Box | null) => void,
    ) => {
        const startedAt = Date.now();
        let previous: Box | null = null;
        const step = () => {
            if (!isCurrent()) {
                return;
            }
            const found = findNotification(frameRefs[index].current, viewportRef.current);
            const isSettled = !!found && !!previous && found.x === previous.x && found.y === previous.y
                && found.width === previous.width && found.height === previous.height;
            if (isSettled || Date.now() - startedAt > timeout) {
                done(found);
                return;
            }
            previous = found;
            timer.current = window.setTimeout(step, POLL_INTERVAL);
        };
        step();
    };

    const swapIn = (index: number, found: Box | null, isPlaying: boolean) => {
        if (found && (!isPlaying || !boxRef.current)) {
            setBox(found);
        } else if (!found && !isPlaying) {
            setBox(null);
        }
        pendingFrame.current = null;
        setVisibleFrame(index);
        setLoading(false);
    };

    // Device switch: the visible frame is resized right away; measure it again
    // as soon as its layout follows.
    useEffect(() => {
        if (!isShown || lastDevice.current === null) {
            lastDevice.current = device;
            return;
        }
        lastDevice.current = device;
        window.clearTimeout(resizeTimer.current);
        const index = visibleFrame;
        const token = ++resizeToken.current;
        resizeTimer.current = window.setTimeout(() => {
            settle(index, () => token === resizeToken.current, resizeTimer, 1500, (found) => {
                if (found && pendingFrame.current !== index) {
                    setBox(found);
                }
            });
        }, 0);
        return () => window.clearTimeout(resizeTimer.current);
    }, [device]);

    // Load the new settings in the hidden frame; it is swapped in once the
    // notification has rendered, without waiting for the whole page.
    useEffect(() => {
        if (!isShown || payload === lastPayload.current) {
            return;
        }
        const previousValues = lastValues.current;
        const instant = !lastPayload.current || playing || loadedDevice.current !== device
            || !previousValues || INSTANT_FIELDS.some((key) => previousValues[key] !== values[key]);
        const delay = instant ? 0 : REFRESH_DELAY;
        const timer = window.setTimeout(() => {
            const target = lastPayload.current ? 1 - visibleFrame : visibleFrame;
            const frame = frameRefs[target].current;
            if (!frame) {
                return;
            }
            lastPayload.current = payload;
            lastValues.current = values;
            loadedDevice.current = device;
            pendingFrame.current = target;
            const token = ++loadToken.current;
            window.clearTimeout(pollTimer.current);
            setLoading(true);

            let oldDoc: Document | null = null;
            try {
                oldDoc = frame.contentDocument;
            } catch (e) {
                // Not readable: the load event swaps it in.
            }

            const form = document.createElement('form');
            form.action = url;
            form.method = 'post';
            form.target = frameNames.current[target];
            const fields = {
                'nx-preview': payload,
                // Without it the front end ignores the payload (Preview::is_authorized_preview_request()).
                'nx-preview-nonce': (window as any).notificationxTabs?.preview_nonce || '',
            };
            Object.keys(fields).forEach((key) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = key;
                input.value = fields[key];
                form.appendChild(input);
            });
            document.body.appendChild(form);
            form.submit();
            document.body.removeChild(form);

            if (playing) {
                // Played from the start: shown on the load event.
                return;
            }
            // Watch for the new page instead of waiting for every image and
            // script of the page to load.
            const startedAt = Date.now();
            const waitForPage = () => {
                if (token !== loadToken.current) {
                    return;
                }
                let doc: Document | null = null;
                try {
                    doc = frame.contentDocument;
                } catch (e) {
                    return;
                }
                const isNew = !!doc && doc !== oldDoc && doc.location?.href !== 'about:blank';
                if (isNew) {
                    freezeMotion(frame);
                }
                if (isNew && findNotification(frame, viewportRef.current)) {
                    settle(target, () => token === loadToken.current, pollTimer, 2000, (found) => swapIn(target, found, false));
                    return;
                }
                if (Date.now() - startedAt > POLL_TIMEOUT) {
                    // Nothing yet: the load event decides.
                    return;
                }
                pollTimer.current = window.setTimeout(waitForPage, POLL_INTERVAL);
            };
            pollTimer.current = window.setTimeout(waitForPage, POLL_INTERVAL);
        }, delay);
        return () => window.clearTimeout(timer);
    }, [isShown, payload, url]);

    // Hidden while on Source: load again when the preview comes back.
    useEffect(() => {
        if (!isShown) {
            lastPayload.current = '';
            lastValues.current = null;
            loadedDevice.current = null;
            pendingFrame.current = null;
            setPlaying(false);
            setLargeOpen(false);
        }
    }, [isShown]);

    useEffect(() => () => {
        window.clearTimeout(pollTimer.current);
        window.clearTimeout(resizeTimer.current);
    }, []);

    const onFrameLoad = (index: number) => {
        if (pendingFrame.current !== index) {
            return;
        }
        try {
            // The empty frame fires `load` too; wait for the preview page.
            if (frameRefs[index].current?.contentWindow?.location.href === 'about:blank') {
                return;
            }
        } catch (e) {
            // Not readable: swap it in below.
        }
        const token = loadToken.current;
        const isPlaying = playing;
        window.clearTimeout(pollTimer.current);
        if (isPlaying) {
            swapIn(index, findNotification(frameRefs[index].current, viewportRef.current), true);
            return;
        }
        freezeMotion(frameRefs[index].current);
        settle(index, () => token === loadToken.current, pollTimer, 3000, (found) => swapIn(index, found, false));
    };

    if (!isShown) {
        if (!missingPageMessage) {
            return null;
        }
        return (
            <div className="sidebar-widget nx-widget nx-preview-widget">
                <div className="nx-widget-title">
                    <h4>{__('Preview', 'notificationx')}</h4>
                </div>
                <div className="nx-widget-content">
                    <p className="nx-preview-widget__empty">{missingPageMessage}</p>
                </div>
            </div>
        );
    }

    const area = box || { x: 0, y: 0, width: VIEWPORT.width, height: VIEWPORT.height };
    const scale = stageWidth ? Math.min(stageWidth / area.width, MAX_STAGE_HEIGHT / area.height, 1) : 0;
    const stageHeight = scale ? Math.max(Math.round(area.height * scale), MIN_STAGE_HEIGHT) : MIN_STAGE_HEIGHT;
    const offsetX = (stageWidth - area.width * scale) / 2;
    // At the bottom of the stage, where the notification sits on the page
    // (at the top for top positions).
    const atTop = !!box && box.y + box.height / 2 < VIEWPORT.height / 2;
    const offsetY = atTop ? 0 : stageHeight - area.height * scale;
    const largeLabel = __('Open large preview', 'notificationx');

    return (
        <div className="sidebar-widget nx-widget nx-preview-widget">
            <div className="nx-widget-title">
                <h4>{__('Preview', 'notificationx')}</h4>
                <div className="nx-preview-widget__actions">
                    {playing && <span className="nx-preview-widget__status">{__('Playing', 'notificationx')}</span>}
                    <button
                        type="button"
                        className={`nx-preview-widget__play${playing ? ' is-playing' : ''}`}
                        onClick={() => setPlaying(!playing)}
                        title={playing ? __('Stop', 'notificationx') : __('Play', 'notificationx')}
                        aria-label={playing ? __('Stop', 'notificationx') : __('Play', 'notificationx')}
                        aria-pressed={playing}
                    >
                        <NxIcon name={playing ? 'stop' : 'play'} size={16} strokeWidth={2} />
                    </button>
                    <button
                        type="button"
                        className="nx-preview-widget__expand"
                        onClick={() => setLargeOpen(true)}
                        title={largeLabel}
                        aria-label={largeLabel}
                        aria-haspopup="dialog"
                    >
                        {EXPAND_ICON}
                    </button>
                </div>
            </div>
            <div className="nx-widget-content">
                <div className="nx-preview-widget__devices" role="radiogroup" aria-label={__('Preview device', 'notificationx')}>
                    {([
                        ['desktop', __('Desktop', 'notificationx')],
                        ['tablet', __('Tablet', 'notificationx')],
                        ['phone', __('Mobile', 'notificationx')],
                    ] as [Device, string][]).map(([key, label]) => (
                        <button
                            key={key}
                            type="button"
                            role="radio"
                            aria-checked={device === key}
                            className={`nx-preview-widget__device${device === key ? ' is-active' : ''}`}
                            onClick={() => chooseDevice(key)}
                            title={label}
                            aria-label={label}
                        >
                            {DEVICE_ICONS[key]}
                        </button>
                    ))}
                </div>
                <div
                    ref={stageRef}
                    className={`nx-preview-widget__stage nx-preview-widget__stage--${device}${loading ? ' is-loading' : ''}`}
                    style={{ height: stageHeight }}
                >
                    {[0, 1].map((index) => (
                        <div
                            key={index}
                            className={`nx-preview-widget__screen${index === visibleFrame ? ' is-visible' : ''}`}
                            style={{
                                width: VIEWPORT.width,
                                height: VIEWPORT.height,
                                transform: `translate(${offsetX - area.x * scale}px, ${offsetY - area.y * scale}px) scale(${scale || 0.2})`,
                            }}
                            aria-hidden={index !== visibleFrame}
                        >
                            <iframe
                                ref={frameRefs[index]}
                                name={frameNames.current[index]}
                                title={__('Preview', 'notificationx')}
                                width={VIEWPORT.width}
                                height={VIEWPORT.height}
                                tabIndex={-1}
                                onLoad={() => onFrameLoad(index)}
                            />
                        </div>
                    ))}
                    <span className="nx-preview-widget__spinner" aria-hidden="true" />
                </div>
                <p className="nx-preview-widget__hint">
                    {playing
                        ? __('Showing it with your timing and animation settings.', 'notificationx')
                        : __('Changes show here as you edit. Press play to see it in action.', 'notificationx')}
                </p>
            </div>
            {largeOpen && previewConfig && (
                <PreviewModal
                    {...previewConfig}
                    name="preview-widget"
                    isOpen
                    hideTrigger
                    initialPreviewType={device}
                    onClose={() => setLargeOpen(false)}
                />
            )}
        </div>
    );
};

export default PreviewWidget;
