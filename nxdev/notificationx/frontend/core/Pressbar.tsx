import { __ } from "@wordpress/i18n";
import classNames from "classnames";
import delegate from "delegate";
import React, { useCallback, useEffect, useRef, useState } from "react";
import cookie from "react-cookies";
import { createPortal } from "react-dom";
import usePortal from "../hooks/usePortal";
import { Close } from "../themes/helpers";
import Analytics, { analyticsOnClick, recordAnalyticsClick } from "./Analytics";
import BarFrame from "./BarFrame";
import useNotificationContext from "./NotificationProvider";
import nxHelper, { addParentSelectorToCSS } from "./functions";
import { loadAssets } from "./LoadAssets";
import BarCoupon from './helper/BarCoupon';
import { themes_has_bg } from "../../shared/helpers";
import { releaseBarReserve, reportBarHeight } from "./barReserve";
import { rememberSubmit } from "./submitRule";
import { watchFormSuccess } from "./watchFormSuccess";

/**
 * @example
 * <Portal id="modal">
 *   <p>Thinking with portals</p>
 * </Portal>
 */
const Pressbar = ({ position, nxBar, dispatch }) => {
    let innerContent;
    // @todo isShortcode
    const isShortcode = false;
    let elementorRef = useRef();
    let gutenbergRef = useRef();
    const frontendContext = useNotificationContext();
    const target = usePortal(`nx-bar-${position}`, position == 'top');
    const { config: settings, data: content } = nxBar;
    const [timeConfig, setTimeConfig] = useState<timeConfig>({ days: '00', hours: '00', minutes: '00', seconds: '00', expired: false });
    const hasContent = content?.replace(/<[^>]+>|[\n\r]/g, '')?.trim() != '';
    const [styles, setStyles] = useState<{ [key: string]: any }>({});
    const [closed, setClosed] = useState(false);
    const [isTimeBetween,setIsTimeBetween] = useState(false);
    const assetsOnPage = gutenbergAssetsOnPage(settings);
    // On another site the design is shown in a frame; '' once that has failed.
    const [frameUrl, setFrameUrl] = useState(assetsOnPage ? '' : settings.bar_frame_url || '');
    const [frameHeight, setFrameHeight] = useState(0);
    const [isLoading, setIsLoading] = useState(!!frameUrl || (settings.is_gutenberg && settings.gutenberg_id && !assetsOnPage));

    const common_assets_url = frontendContext.assets.common + 'images/';
    const consentCallback = useCallback( (event) => {
        setClosed(true);
    }, []
    );

    const analyticCallback = useCallback( (event) => {
        const restUrl = nxHelper.getPath(frontendContext.rest, `analytics/`);
        analyticsOnClick(event, restUrl, settings, frontendContext.rest.omit_credentials);
    }, []
    );

    const onFrameClick = ({ click, accept, hash }) => {
        // As on the site itself, only the links of an Elementor design are counted.
        if (click && settings?.elementor_id) {
            recordAnalyticsClick(nxHelper.getPath(frontendContext.rest, `analytics/`), settings, frontendContext.rest.omit_credentials)
                .catch((err) => console.error("Fetch Error: ", err));
        }
        if (accept) {
            setClosed(true);
        } else if (typeof hash === 'string' && hash.length > 1 && hash.charAt(0) === '#') {
            window.location.hash = hash;
        }
    };

    const getTime = (settings) => {
        let currentTime = new Date().getTime();
        let expiredTime: number;
        let countRand = settings?.countdown_rand ? `-${settings.countdown_rand}` : '';
        if (settings?.evergreen_timer) {
            let startedAt = cookie.load(`pressbar-evergreen-started-at-${settings.nx_id}${countRand}`);
            if (!startedAt) {
                startedAt = currentTime;
                const expires = new Date();
                expires.setDate(expires.getDate() + (settings?.time_reset ? 1 : 365));
                cookie.save(`pressbar-evergreen-started-at-${settings.nx_id}${countRand}`, currentTime, { path: '/', expires })
            }

            if (settings?.time_randomize) {
                let timeBetween = cookie.load(`pressbar-evergreen-random-expire-${settings.nx_id}${countRand}`);

                if (!timeBetween) {
                    const start_time = settings?.time_randomize_between?.start_time;
                    const end_time = settings?.time_randomize_between?.end_time;
                    timeBetween = Math.round((Math.random() * (end_time - start_time) + start_time));
                    const expires = new Date();
                    expires.setDate(expires.getDate() + (settings?.time_reset ? 1 : 365));
                    cookie.save(`pressbar-evergreen-random-expire-${settings.nx_id}${countRand}`, timeBetween, { path: '/', expires })
                }                
                expiredTime = parseInt(startedAt) + timeBetween * 60 * 60 * 1000;
            }
            else {
                expiredTime = parseInt(startedAt) + settings?.time_rotation * 60 * 60 * 1000;
            }
        }
        else {
            expiredTime = frontendContext.getTime(settings.countdown_end_date || undefined).unix() * 1000;
            const startTime = frontendContext.getTime(settings.countdown_start_date || undefined).unix() * 1000;
            if( startTime < Date.now() ) {
                setIsTimeBetween(true);
            }
        }
        return { currentTime, expiredTime };
    }

    const calcHeight = () => {
        if(isLoading) return;
        let countdownInterval;
        if (settings?.enable_countdown) {
            countdownInterval = setInterval(function () {
                setTimeConfig(countdown(getTime(settings)));
                // if (countdownInterval && timeConfig.time <= 0) {
                //     clearInterval(countdownInterval);
                // }
            }, 1000);
            setTimeConfig(countdown(getTime(settings)));
        }

        // @ts-ignore
        if (elementorRef?.current && window.elementorFrontend?.elementsHandler?.runReadyTrigger) {
            // @ts-ignore
            const elements = elementorRef?.current?.getElementsByClassName('elementor-element');
            for (const element of elements) {
                // @ts-ignore
                elementorFrontend.elementsHandler.runReadyTrigger(element);
            }
        }


        const componentCSS: any = {};
        const buttonCSS: any = {};
        const counterCSS: any = {};
        const closeButtonCSS: any = {};        
        if (settings?.advance_edit) {
            if (settings?.bar_bg_color) componentCSS.background = settings.bar_bg_color;            
            if (settings?.bar_bg_image?.url) {
                componentCSS.backgroundImage = `url('${settings.bar_bg_image.url}')`;
            }
            if (settings?.bar_text_color) componentCSS.color = settings.bar_text_color;
            if (typeof settings?.bar_font_size !== 'undefined') componentCSS.fontSize = settings.bar_font_size || '13px';
            if (settings?.bar_btn_bg) buttonCSS.backgroundColor = settings.bar_btn_bg;
            if (settings?.bar_btn_text_color) buttonCSS.color = settings.bar_btn_text_color;
            if (settings?.bar_counter_bg) counterCSS.backgroundColor = settings.bar_counter_bg;
            if (settings?.bar_counter_text_color) counterCSS.color = settings.bar_counter_text_color;
            if (settings?.bar_close_color) closeButtonCSS.fill = settings.bar_close_color;
        }
        const barHeight = document.getElementById(`nx-bar-${settings.nx_id}`)?.offsetHeight ?? 0;

        document.body.classList.add("has-nx-bar");
        if(settings?.sticky_bar){
            document.body.classList.add("nx-sticky-bar");
        }
        if(settings?.pressbar_body){
            document.body.classList.add("nx-overlapping-bar");
        }
        if (position == 'top') {
            document.body.classList.add("nx-position-top")
            const xAdminBar = document.getElementById("wpadminbar");
            if (xAdminBar?.offsetHeight) componentCSS.top = xAdminBar.offsetHeight;
            if (!settings?.pressbar_body) {
                document.body.style.paddingTop = `${barHeight}px`;
                reportBarHeight(frontendContext.rest, settings, barHeight);
            }
        }
        else {
            if (!settings?.pressbar_body) {
                document.body.style.paddingBottom = `${barHeight}px`;
            }

        }
        // The bar's own padding has taken over from the space reserved in <head>.
        releaseBarReserve();

        setStyles({
            componentCSS,
            buttonCSS,
            counterCSS,
            closeButtonCSS,
        })

        //@ts-ignore
        let analyticDelegation;
        let consentDelegation;
        if(elementorRef?.current){
            analyticDelegation = delegate(elementorRef?.current, 'a', 'click', analyticCallback);
            consentDelegation  = delegate(elementorRef?.current, '#nx-consent-accept', 'click', consentCallback);
        }
        return () => {
            countdownInterval && clearInterval(countdownInterval);
            document.body.classList.remove("has-nx-bar");
            document.body.classList.remove("nx-sticky-bar");
            document.body.classList.remove("nx-overlapping-bar");
            document.body.classList.remove("nx-position-top");

            if(analyticDelegation){
                analyticDelegation.destroy();
            }
            if(consentDelegation){
                consentDelegation.destroy();
            }

            if (position == 'top') {
                document.body.style.paddingTop = null;
            }
            else {
                document.body.style.paddingBottom = null;
            }
        };

    };

    useEffect(() => {
        if (settings?.elementor_id && timeConfig.expired) {
            setClosed(true);
        }
        else if (settings?.close_after_expire && timeConfig.expired) {
            setClosed(true);
        }
    }, [timeConfig.expired])

    useEffect(() => {
        if (settings?.elementor_id && timeConfig.expired) {
            setClosed(true);
        }
    }, [timeConfig.expired])

    // "After a form submit" (submitRule.ts): a successful submit in a form of
    // an Elementor bar is remembered. The bar stays on screen; it is hidden
    // from the next page load on. Stores nothing for "Same as closing".
    useEffect(() => {
        const root = elementorRef?.current as unknown as HTMLElement;
        if (!settings?.elementor_id || !root) return;
        return watchFormSuccess(root, settings?.nx_id, (alreadySubmitted) => {
            // A form locked by an earlier submit elsewhere is not a submit here.
            if (!alreadySubmitted) rememberSubmit(settings, frontendContext);
        });
    }, [settings?.elementor_id, content, frameUrl]);

    useEffect(() => {
        setTimeout(() => {
            // While block content is still loading the bar is hidden and its
            // unstyled height is wrong, so leave the page alone (any reserved
            // space holds it); calcHeight() sets the padding once it's styled.
            if (isLoading) return;
            const barHeight = document.getElementById(`nx-bar-${settings.nx_id}`)?.offsetHeight ?? 0;
            if (!settings?.pressbar_body) {
                if (position == 'top') {
                    document.body.style.paddingTop = `${barHeight}px`;
                }else {
                    document.body.style.paddingBottom = `${barHeight}px`;
                }
            }
        }, 0);
        setTimeout(() => {
            calcHeight();
        }, 1000);
    }, [])

    useEffect(() => {
        // event elementor/frontend/init
        window.addEventListener('elementor/frontend/init', calcHeight);

        return () => {
            window.removeEventListener('elementor/frontend/init', calcHeight);
        }
    }, []);

    useEffect(() => {
        const cleanup = calcHeight();
        return () => {
            if (typeof cleanup === 'function') cleanup();
        };
    }, [isLoading, gutenbergRef.current, settings, frameHeight]);

    useEffect(() => {
        if(frameUrl || !settings.is_gutenberg || !settings.gutenberg_id){
            return;
        }
        if (assetsOnPage) {
            // The page already has the bar's block assets (and ran their scripts
            // at DOMContentLoaded, before the bar existed), so only the countdown
            // needs starting on the bar's markup.
            // @ts-ignore
            if( typeof window.ebRunCountDown === 'function' ) {
                // @ts-ignore
                ebRunCountDown();
            }
            return;
        }
        setIsLoading(true);

        let originalAddEventListener = document.addEventListener;

        document.addEventListener = function(type: string, listener: EventListenerOrEventListenerObject, options?: boolean | AddEventListenerOptions, ...args: any[]) {
            if(type === 'DOMContentLoaded'){
                // Do your custom stuff here
                // check if the callback is a function
                if (typeof listener === 'function') {
                    // create a dummy Event object
                    let event = new Event(args[0]);
                    // call the callback function with the Event object
                    listener(event);
                } else if (typeof listener === 'object' && listener !== null && 'handleEvent' in listener) {
                    // create a dummy Event object
                    let event = new Event(args[0]);
                    // call the handleEvent method of the callback object with the Event object
                    listener.handleEvent(event);
                }
            }
            originalAddEventListener.apply(document, [type, listener, options, ...args]);

        };

        // The bar stays hidden until its styles are in. If an asset fails, or
        // the fetch hangs, show it anyway rather than never.
        const revealFallback = setTimeout(() => setIsLoading(false), BAR_ASSETS_TIMEOUT);
        loadAssets(settings.gutenberg_url).catch(() => {}).then(() => {
            if(originalAddEventListener){
                document.addEventListener = originalAddEventListener;
            }
            originalAddEventListener = null;
            clearTimeout(revealFallback);
            settleTransitions(document.getElementById(`nx-bar-${settings.nx_id}`));
            setIsLoading(false);
        });
        
        // @ts-ignore
        if( typeof window.ebRunCountDown === 'function' ) {
            // @ts-ignore
            ebRunCountDown();
        }
        return () => {
            if(originalAddEventListener){
                document.addEventListener = originalAddEventListener;
            }
            originalAddEventListener = null;
        }
    }, [frameUrl]);

    const [currentSlide, setCurrentSlide] = useState(0);
    const slidingContent = settings?.sliding_content || [];
    const direction = settings?.bar_transition_style == 'slide_right' ? 'right' : 'left';    
    const slideInterval = settings?.sliding_interval || 3000; // default 3s
    const transitionSpeed = settings?.bar_transition_speed || 500; // default 500ms
    const getDeviceClass = () => {
        const width = window.innerWidth;
        if (width <= 520) {
            return 'mobile';
        } else if (width <= 768) {
            return 'tablet';
        }
        return 'desktop';
    };
    // Start from the real device, not 'desktop': the first render is what
    // calcHeight() measures, and a phone laid out as desktop is taller, so the
    // page was pushed down and then back up once the mobile class applied.
    const [deviceClass, setDeviceClass] = useState(getDeviceClass);


    useEffect(() => {
        const updateDeviceClass = () => {
            setDeviceClass(getDeviceClass());
        };

        updateDeviceClass(); // set on mount
        window.addEventListener('resize', updateDeviceClass);

        return () => window.removeEventListener('resize', updateDeviceClass);
    }, []);

    useEffect(() => {
        if (!slidingContent.length) return;

        const interval = setInterval(() => {
            setCurrentSlide((prevIndex) => (prevIndex + 1) % slidingContent.length);
        }, slideInterval);

        return () => clearInterval(interval);
    }, [slidingContent, slideInterval]);
    
    // debugger;
    if (frameUrl) {
        innerContent = (
            <div className="nx-bar-content-wrap">
                <BarFrame
                    src={frameUrl}
                    onReady={() => setIsLoading(false)}
                    onFail={() => {
                        // Show the design without its styles, as before the frame.
                        setFrameUrl('');
                        setIsLoading(false);
                    }}
                    onHeight={setFrameHeight}
                    onClick={onFrameClick}
                />
            </div>
        );
    } else if (settings?.elementor_id) {
        innerContent = (
            <div
                ref={elementorRef}
                className="nx-bar-content-wrap"
                dangerouslySetInnerHTML={{ __html: addParentSelectorToCSS(content) }}
            ></div>
        );
    } else if (settings?.gutenberg_id) {
        innerContent = (
            <div
                ref={gutenbergRef}
                className="nx-bar-content-wrap"
                dangerouslySetInnerHTML={{ __html: content }}
            ></div>
        );
    } else {
        innerContent = (
            <div className="nx-bar-content-wrap">
                {settings?.enable_countdown && (
                    <div className="nx-countdown-wrapper">
                        {!timeConfig.expired && settings?.countdown_text && (
                            <div className="nx-countdown-text">
                                {__(settings?.countdown_text, "notificationx")}
                            </div>
                        )}
                        <div className="nx-countdown" style={styles?.counterCSS}>
                            { ( ( !timeConfig.expired && isTimeBetween) || ( !timeConfig.expired && settings?.evergreen_timer) ) &&
                                <>
                                    <div className="nx-time-section" style={styles?.counterCSS}>
                                        <span className="nx-days">
                                            {timeConfig.days}
                                        </span>
                                        <span className="nx-countdown-time-text">
                                            {__("Days", "notificationx")}
                                        </span>
                                    </div>
                                    <div className="nx-time-section" style={styles?.counterCSS}>
                                        <span className="nx-hours">
                                            {timeConfig.hours}
                                        </span>
                                        <span className="nx-countdown-time-text">
                                            {__("Hrs", "notificationx")}
                                        </span>
                                    </div>
                                    <div className="nx-time-section" style={styles?.counterCSS}>
                                        <span className="nx-minutes">
                                            {timeConfig.minutes}
                                        </span>
                                        <span className="nx-countdown-time-text">
                                            {__("Mins", "notificationx")}
                                        </span>
                                    </div>
                                    <div className="nx-time-section" style={styles?.counterCSS}>
                                        <span className="nx-seconds">
                                            {timeConfig.seconds}
                                        </span>
                                        <span className="nx-countdown-time-text">
                                            {__("Secs", "notificationx")}
                                        </span>
                                    </div>
                                </>}
                            <span className={classNames("nx-expired-text", { "nx-countdown-expired": timeConfig.expired })} style={styles?.counterCSS}>
                                {timeConfig.expired && __(
                                    settings?.countdown_expired_text,
                                    "notificationx"
                                )}
                            </span>
                        </div>
                    </div>
                )}

                <div className="nx-inner-content-wrapper">
                    {( settings?.bar_content_type == 'static' && hasContent) && (
                        <div className="nx-bar-content" dangerouslySetInnerHTML={{ __html: content }}></div>
                    )}
                    {settings?.bar_content_type === 'sliding' && slidingContent.length > 0 && (
                        <div className={classNames("nx-bar-content nx-bar-slide-wrapper", `slide-direction-${direction}`)}>
                            {slidingContent.map((item: any, index: number) => {
                            const isActive = index === currentSlide;
                            const isPrevious = (index === currentSlide - 1) || (currentSlide === 0 && index === slidingContent.length - 1);

                            return (
                                <div
                                    key={index}
                                    className={classNames("nx-bar-slide", {
                                        'active': isActive,
                                        'previous': isPrevious,
                                        'left-exit': isPrevious,
                                        'right-exit': isPrevious
                                    })}
                                    style={{
                                        transition: `all ${transitionSpeed}ms ease-in-out`
                                    }}
                                    dangerouslySetInnerHTML={{ __html: item.title }}
                                />
                            );
                            })}
                        </div>
                    )}

                    { (!hasContent && slidingContent?.length == 0 ) && (
                        <div className="nx-bar-content">
                            {__(
                                "You should setup NX Bar properly",
                                "notificationx"
                            )}
                        </div>
                    )}

                    {(settings?.button_url && settings?.button_text) && (
                        <Analytics
                            style={styles?.buttonCSS}
                            className="nx-bar-button"
                            href={settings?.button_url}
                            config={settings}
                            dispatch={dispatch}
                        >
                            {settings?.button_text}
                        </Analytics>
                    )}

                    {settings?.coupon_text && settings?.enable_coupon && (
                        <BarCoupon settings={settings} />
                    )}

                </div>
                {/* @todo close button &&& filters */}
            </div>
        );
    }
    

    const wrapper = (
        // @todo advanced style.
        <div
            id={`nx-bar-${settings.nx_id}`}
            className={classNames(
                `nx-bar`,
                settings.themes,
                `nx-bar-${settings.nx_id}`,
                `nx-bar-${deviceClass}-device`,
                {
                    ["nx-bar-shortcode nx-bar-visible"]: isShortcode,
                    "nx-position-top": "top" == settings?.position,
                    "nx-position-bottom":
                        "bottom" == settings?.position,
                    [`nx-close-${settings?.bar_close_position}`]: settings?.bar_close_position,
                    "nx-admin": isAdminBar(),
                    "nx-sticky-bar": settings?.sticky_bar,
                    "nx-bar-has-elementor": settings?.elementor_id,
                    "nx-bar-has-gutenberg": settings?.gutenberg_id,
                    "nx-bar-default-design": !settings?.advance_edit,
                }
            )}
            // Hidden, not display:none, so block scripts can still measure the
            // markup while the bar's stylesheets load.
            style={{
                ...styles?.componentCSS,
                ...(isLoading ? { visibility: 'hidden' } : {}),
                ...(themes_has_bg.includes(settings.themes) ?  {
                    background : settings.bar_bg_image?.url ? `url('${settings.bar_bg_image.url}')` : `url(${common_assets_url + settings.themes + '.webp'})`,
                    backgroundSize  : 'cover',
                    backgroundRepeat: 'no-repeat',
                } : { background: settings.bar_bg_color } ),
            }}
        >
            <div className="nx-bar-inner">
                {innerContent}
                <Close {...nxBar} dispatch={dispatch} style={styles?.closeButtonCSS} closed={closed} />
            </div>
        </div>
    );

    return createPortal(wrapper, target);
};

/** Longest a block-editor bar stays hidden waiting for its assets (ms). */
const BAR_ASSETS_TIMEOUT = 8000;

/**
 * Jump the bar's running CSS transitions to their end.
 *
 * Block styles (Essential Blocks' rows, for example) carry transitions, so
 * when their stylesheet arrives after the markup, padding and colors animate
 * from the unstyled values and the bar wobbles for half a second after it is
 * shown. Keyframe animations (a pulsing button) are left alone.
 */
const settleTransitions = (bar: HTMLElement | null) => {
    // @ts-ignore -- CSSTransition is missing from older DOM typings.
    if (!bar || typeof bar.getAnimations !== 'function' || typeof CSSTransition === 'undefined') {
        return;
    }
    try {
        bar.getAnimations({ subtree: true }).forEach((animation) => {
            // @ts-ignore
            if (animation instanceof CSSTransition) {
                animation.finish();
            }
        });
    } catch (e) {
        // Leave the transitions to run; the bar still shows.
    }
};

/**
 * Whether this page already carries a block-editor bar's block assets.
 *
 * PHP renders the bar's blocks while the page's assets are collected, so every
 * block enqueues what it needs, and marks the body with
 * `nx-bar-assets-{gutenberg_id}` (FrontEnd::enqueue_gutenberg_bar_assets()).
 * Without the mark — a cross-domain embed, the builder preview, an older
 * cached page — the bar's permalink is fetched for its assets as before.
 */
const gutenbergAssetsOnPage = (settings) => {
    const id = parseInt(settings?.gutenberg_id, 10);
    return !!id && !!document.body?.classList.contains(`nx-bar-assets-${id}`);
};

const isAdminBar = () => {
    const adminBar = document.getElementById("wpadminbar");
    if (adminBar) {
        return true;
    }
    return false;
};

const countdown = ({ currentTime, expiredTime }) => {
    let expired = false;
    let time = Math.round((expiredTime - currentTime) / 1000);
    if (time <= 0) {
        time = 0;
        expired = true;
        // if (args.evergreen_timer) {
        //     // @todo set cookie
        // }
    }

    var days,
        hours,
        minutes,
        seconds;

    seconds = time % 60;
    time = (time - seconds) / 60;
    minutes = time % 60;
    time = (time - minutes) / 60;
    hours = time % 24;
    days = (time - hours) / 24;

    days = (days < 10 ? "0" : "") + days;
    hours = (hours < 10 ? "0" : "") + hours;
    minutes = (minutes < 10 ? "0" : "") + minutes;
    seconds = (seconds < 10 ? "0" : "") + seconds;

    return { days, hours, minutes, seconds, expired };
};

export default Pressbar;

