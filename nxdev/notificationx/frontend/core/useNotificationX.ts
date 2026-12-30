import { useReducer, useEffect, useRef, useState, useCallback } from "react";
import { frontendReducer } from ".";
import { isNotClosed, normalize, normalizePressBar, normalizeResponse } from "./utils";
import { v4 } from "uuid";
import cookie from "react-cookies";
import sortArray from "sort-array";
import nxHelper, { parseDelaySeconds } from "./functions";
import moment from "moment";
import usePreviewType from "./usePreviewType";
import { releaseBarReserve, reservedBarId } from "./barReserve";
import { loadAddonScripts, needsAddonScripts } from "./addons";
import { listenForClicks, mayOpenAutomatically, mayOpenOnClick, opensAutomatically, rememberOpener } from "./clickOpen";
import { isExitIntentPastEnd } from "./exitIntentEnd";
import { isHiddenBySubmit } from "./submitRule";
import { loadRenderers } from "./renderers";
import { addFontAwesome } from "./fontawesome";

const useNotificationX = (props: any) => {

    const [state, dispatch] = useReducer(frontendReducer, {
        is_pro: props?.config?.is_pro,
        notices: [],
        templates: {},
    });

    const isMounted = useRef(null);
    const previewType = usePreviewType();
    const [activeNotices, setActiveNotices] = useState(null);
    const [globalNotices, setGlobalNotices] = useState(null);
    const [pressbarNotices, setPressbarNotices] = useState(null);
    const [gdprNotices, setGdprNotices] = useState(null);
    const [popupNotices, setPopupNotices] = useState(null);
    const [shortcodeNotices, setShortcodeNotices] = useState(null);
    const [exitIntentNotices, setExitIntentNotices] = useState(null);

    const getTime = (value?, keepLocalTime: boolean = false) => {
        const _value = moment.utc(value ? value : undefined).utcOffset(+props.config.gmt_offset, keepLocalTime);
        return _value;
    }
    // The Fisher-Yates algorith
    const shuffleArray = array => {
        for (let i = array.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            const temp = array[i];
            array[i] = array[j];
            array[j] = temp;
        }
    }

    // Helper function to check if popup was closed in session
    const isPopupClosedInSession = (config) => {
        if (config?.source === 'popup_notification') {
            const cookieKey = "notificationx_popup_" + config?.nx_id;
            return sessionStorage.getItem(cookieKey) === 'closed';
        }
        return false;
    };

    const dispatchNotification = useCallback(( { data, config, ...args } ) => {
            if (!isNotClosed(data)) {
                args?.intervalID && clearInterval(args?.intervalID);
                args?.timeoutID && clearTimeout(args?.timeoutID);
                return;
            }

            // Check if popup was closed in this session
            if (isPopupClosedInSession(config)) {
                args?.intervalID && clearInterval(args?.intervalID);
                args?.timeoutID && clearTimeout(args?.timeoutID);
                return;
            }

            // "After a form submit" (submitRule.ts): hidden while the visitor's
            // submit counts. Reads nothing for "Same as closing" or in the
            // builder preview, so those keep today's behaviour.
            if (isHiddenBySubmit(config, props.config)) {
                args?.intervalID && clearInterval(args?.intervalID);
                args?.timeoutID && clearTimeout(args?.timeoutID);
                return;
            }

            const ID = v4();
            dispatch({
                type: "ADD_NOTIFICATION",
                payload: { id: ID, data, config },
            });
            return ID;
        },
        [ state ],
    );



    useEffect(() => {
        if(props.config.nxPreview){
            const config = {...props.config};
            // const params = new URLSearchParams(window.location.search);
            // let settings = JSON.parse(params.get('nx-preview'));
            // settings = {...settings, previewType};


            if(Object.keys(config.active).length){
                const filteredConfig = {};
                Object.keys(config.active).forEach((key) => {
                    const active   = config.active[key];
                    let settings = {...active['post'], previewType};
                    if(settings._global_queue){
                        settings = {...settings, ...config.settings};
                    }
                    if(!(previewType === 'phone' && settings.hide_on_mobile)){
                        active['post']      = settings;
                        filteredConfig[key] = active;
                    }
                });
                setActiveNotices(normalize(filteredConfig, config.settings));
            }
            if(Object.keys(config.pressbar).length){
                const filteredConfig = {};
                Object.keys(config.pressbar).forEach((key) => {
                    const pressbar = config.pressbar[key];
                    let settings = {...pressbar['post'], previewType};
                    if(settings._global_queue){
                        settings = {...settings, ...config.settings};
                    }
                    if(!(previewType === 'phone' && settings.hide_on_mobile)){
                        pressbar['post']    = settings;
                        filteredConfig[key] = pressbar;
                    }
                });
                setPressbarNotices(normalizePressBar(filteredConfig, config.settings));
            }
            if(config && Object.keys(config?.gdpr).length){
                const filteredConfig = {};
                Object.keys(config.gdpr).forEach((key) => {
                    const gdpr = config.gdpr[key];
                    let settings = {...gdpr['post'], previewType};
                    if(settings._global_queue){
                        settings = {...settings, ...config.settings};
                    }
                    if(!(previewType === 'phone' && settings.hide_on_mobile)){
                        gdpr['post']    = settings;
                        filteredConfig[key] = gdpr;
                    }
                });
                setGdprNotices(normalizePressBar(filteredConfig, config.settings));
            }

            if(config && Object.keys(config?.popup).length){
                const filteredConfig = {};
                Object.keys(config.popup).forEach((key) => {
                    const popup = config.popup[key];
                    let settings = {...popup['post'], previewType};
                    if(settings._global_queue){
                        settings = {...settings, ...config.settings};
                    }
                    if(!(previewType === 'phone' && settings.hide_on_mobile)){
                        popup['post']    = settings;
                        filteredConfig[key] = popup;
                    }
                });
                setPopupNotices(normalizePressBar(filteredConfig, config.settings));
            }

            if(config && config?.exit_intent && Object.keys(config.exit_intent).length){
                const filteredConfig = {};
                Object.keys(config.exit_intent).forEach((key) => {
                    const exitIntent = config.exit_intent[key];
                    let settings = {...exitIntent['post'], previewType};
                    if(settings._global_queue){
                        settings = {...settings, ...config.settings};
                    }
                    if(!(previewType === 'phone' && settings.hide_on_mobile)){
                        exitIntent['post']  = settings;
                        filteredConfig[key] = exitIntent;
                    }
                });
                setExitIntentNotices(normalizePressBar(filteredConfig, config.settings));
            }
        }
    }, [previewType])

    const getDeviceType = () => {
        const width = window?.innerWidth;
    
        if (width >= 1024) {
            return "desktop";
        } else if (width >= 768 && width < 1024) {
            return "tablet";
        } else {
            return "mobile";
        }
    }

    useEffect(() => {
        isMounted.current = true;
        // console.log("props frontend", props);
        // Fetch Notices

        if(props.config.nxPreview){
            return;
        }


        let query:{[key: string]:string} = {};
        if(props.config.rest?.lang){
            query.lang = props.config.rest.lang;
        }
        let url = nxHelper.getPath(props.config.rest, `notice/`, query);
        const extras = props.config?.extra || [];
        const deviceType = getDeviceType();
        const data = {
            all_active  : props.config?.all_active || false,
            global      : props.config?.global || [],
            active      : props.config?.active || [],
            pressbar    : props.config?.pressbar || [],
            shortcode   : props.config?.shortcode || [],
            gdpr        : props.config?.gdpr || [],
            popup       : props.config?.popup || [],
            exit_intent : props.config?.exit_intent || [],
            deviceType: deviceType,
            extra     : { ...extras,'url': location.pathname, 'page_title': document.title },
            // No WordPress hooks registry means no WordPress script loading
            // (a Cross Domain Notice site): ask for the add-on scripts. See core/addons.ts.
            addon_scripts: needsAddonScripts(),
        };

        const args: {[key: string]: any} = {};
        if(!props.config.rest.omit_credentials){
            args.credentials = 'same-origin';
        }

        // Start on the page's own types now, next to the request.
        loadRenderers(props.config);

        nxHelper
        .post(url, data, args)
        // Add-on scripts must register their filters before the first render.
        .then((response: any) => loadAddonScripts(response?.addon_scripts).then(() => response))
        // A type's component must be there before it renders (core/renderers.tsx).
        .then((response: any) => loadRenderers(response).then(() => response))
        .then((response: any) => { addFontAwesome(props.config, response); return response; })
        .then(response => normalizeResponse(response))
        .then((response: any) => {
            // Add Active Notices into State
            if (isMounted.current) {
                setActiveNotices(response?.activeNotice);

                let gNotices = response?.globalNotice || [];
                if(response.settings?.random){
                    shuffleArray(gNotices);
                }
                else{
                    sortArray(gNotices, {
                        by: 'timestamp',
                        order: 'desc',
                        computed: {
                            timestamp: row => row.data?.timestamp ? row.data.timestamp : getTime(row.data?.updated_at)
                        }
                    });
                }
                setGlobalNotices(gNotices);
                setShortcodeNotices(response?.shortcodeNotice);
                setPressbarNotices(response?.pressbar);
                // This page's bar config decides the <head> reservation: drop
                // it when no bar will mount (closed, hidden on this device…).
                if (props.config?.pressbar?.length) {
                    if (!response?.pressbar?.length) {
                        releaseBarReserve();
                    } else {
                        // Look for the reserved bar itself: `.nx-bar` also matches
                        // other bars (e.g. a shortcode bar) and would keep the gap.
                        setTimeout(() => {
                            const id = reservedBarId();
                            if (!id || !document.getElementById(`nx-bar-${id}`)) releaseBarReserve();
                        }, 3000);
                    }
                }
                setGdprNotices(response?.gdpr);
                setPopupNotices(response?.popup);
                setExitIntentNotices(response?.exit_intent);
            }
        })
        .catch(() => {
            if (props.config?.pressbar?.length) releaseBarReserve();
        });
        return () => {
            isMounted.current = false;
        };
    }, []);

    /**
     * Active Notices Dispatch Mechanism
     */
    useEffect(() => {
        // Procces to render;
        let timeoutIDs = {};
        let intervalIDs = {};
        if (activeNotices != null && activeNotices.length > 0) {
            activeNotices.forEach((entries) => {
                if (entries?.length > 0) {
                    let id = 0;
                    const config = entries[id].props;
                    if(!config?.random_order && config.source !== 'custom_notification' && config.source !== 'custom_notification_conversions'){
                        sortArray(entries, {
                            by: 'timestamp',
                            order: 'desc',
                            computed: {
                                timestamp: row => row.data?.timestamp ? row.data.timestamp : getTime(row.data?.updated_at)
                            }
                        });
                    }
                    const delayBefore = (config?.delay_before || 5) * 1000;
                    const delayBetween = (config?.delay_between || 5) * 1000;
                    const displayFor = (config?.display_for || 5) * 1000;

                    let args = {
                        id,
                        count: entries?.length || 0,
                        loop: config?.loop || false,
                        intervalID: null,
                        timeoutID: null,
                        data: null,
                        config
                    }

                    timeoutIDs[id] = setTimeout(() => {
                        args.timeoutID = timeoutIDs[id];
                        args.data = entries[id].data;
                        dispatchNotification( args );
                        // notice
                        intervalIDs[id] = setInterval(() => {
                            if ( id === entries?.length - 1 ) {
                                if (config.loop) {
                                    id = 0;
                                } else {
                                    clearInterval(intervalIDs[id]);
                                    clearTimeout(timeoutIDs[id]);
                                    return;
                                }
                            } else {
                                id++;
                            }
                            args.intervalID = intervalIDs[id];
                            args.data = entries[id].data;
                            dispatchNotification( args );
                        }, displayFor + delayBetween );
                    }, delayBefore );
                }
            });
        }
        return () => {
            // console.log(activeNotices, timeoutIDs, intervalIDs);

            if(Object.keys(timeoutIDs)?.length){
                Object.keys(timeoutIDs).forEach(id => {
                    clearTimeout(timeoutIDs?.[id]);
                });
            }
            if(Object.keys(intervalIDs)?.length){
                Object.keys(intervalIDs).forEach(id => {
                    clearInterval(intervalIDs?.[id]);
                });
            }

        }
    }, [activeNotices]);
    /**
     * Global Notices Dispatch Mechanism
     */
    useEffect(() => {
        // Procces to render;
        if (globalNotices != null && globalNotices.length > 0) {
            let   id           = 0;
            const config      = globalNotices[id].props;
            const delayBefore  = (config?.delay_before || 5) * 1000;
            const delayBetween = (config?.delay_between || 5) * 1000;
            const displayFor = (config?.display_for || 5) * 1000;

            let args = {
                id,
                count: globalNotices?.length || 0,
                loop: config?.loop || false,
                intervalID: null,
                timeoutID: null,
                data: null,
                config
            }

            const timeoutID = setTimeout(() => {
                args.timeoutID = timeoutID;
                args.data      = globalNotices[id].data;
                dispatchNotification( args );
                const intervalID = setInterval(() => {
                    if ( id === globalNotices?.length - 1 ) {
                        if (args.loop) {
                            id = 0;
                        } else {
                            clearInterval(intervalID);
                            clearInterval(timeoutID);
                            return;
                        }
                    } else {
                        id++;
                    }
                    const config = globalNotices[id].props;
                    args.intervalID = intervalID;
                    args.loop = config?.loop || false;
                    args.config = config;
                    args.data = globalNotices[id].data;
                    dispatchNotification( args );
                }, delayBetween + displayFor);
            }, delayBefore)
        }
    }, [globalNotices]);
    /**
     * Pressbar
     */
    
   useEffect(() => {
        if (pressbarNotices != null && pressbarNotices.length > 0) {
            const triggeredNotices = new Set();

            const checkAndShowNotice = (nxBar) => {
                const config = nxBar.post;
                const uniqueKey = config?.nx_id;

                if (triggeredNotices.has(uniqueKey)) return;

                const mode = config?.scroll_offset?.scroll_trigger_mode || null;
                const value = parseFloat(config?.scroll_offset?.scroll_trigger_value || "300");
                const appearCondition = config?.appear_condition || "after_few_seconds"; // default: show immediately

                const scrollTop = window.scrollY || window.pageYOffset;
                const windowHeight = window.innerHeight;
                const fullHeight = document.documentElement.scrollHeight;

                let show = false;

                if (appearCondition === 'on_scroll') {
                    // Only show if scroll condition is satisfied
                    if (mode === "px" && scrollTop >= value) {
                        show = true;
                    } else if (mode === "percent") {
                        const percentScrolled = (scrollTop / (fullHeight - windowHeight)) * 100;
                        if (percentScrolled >= value) show = true;
                    } else if (mode === "vh") {
                        const vhValue = (windowHeight * value) / 100;
                        if (scrollTop >= vhValue) show = true;
                    }
                } else {
                    // Show immediately regardless of scroll
                    show = true;
                }

                if (show) {
                    triggeredNotices.add(uniqueKey);

                    const initialDelay = (+config?.initial_delay || 0) * 1000;
                    const hideAfter = (+config?.hide_after || 5) * 1000;

                    const args = {
                        intervalID: null,
                        timeoutID: null,
                        data: nxBar.content,
                        config,
                    };

                    const timeoutID = setTimeout(() => {
                        args.timeoutID = timeoutID;
                        const ID = dispatchNotification(args);

                        if (config?.auto_hide && +config?.hide_after) {
                            if (config?.close_forever) {
                                const expires = new Date();
                                expires.setDate(expires.getDate() + (config?.time_reset ? 1 : 365));
                                const countRand = config?.countdown_rand ? `-${config.countdown_rand}` : '';
                                cookie.save(
                                    "notificationx_" + config?.nx_id + countRand,
                                    true,
                                    { path: "/", expires }
                                );
                            }

                            setTimeout(() => {
                                dispatch({
                                    type: "REMOVE_NOTIFICATION",
                                    payload: ID,
                                });
                                document.body.style.paddingTop = `0px`;
                            }, hideAfter);
                        }
                    }, initialDelay);
                }
            };

            // On load: only show if appear_condition !== 'on_scroll'
            pressbarNotices.forEach((nxBar) => {
                if (nxBar.post?.appear_condition !== 'on_scroll') {
                    checkAndShowNotice(nxBar);
                }
            });

            // Always setup scroll handler (for scroll-triggered ones)
            const handleScroll = () => {
                pressbarNotices.forEach((nxBar) => {
                    if (nxBar.post?.appear_condition === 'on_scroll') {
                        checkAndShowNotice(nxBar);
                    }
                });
            };

            window.addEventListener("scroll", handleScroll);

            return () => {
                window.removeEventListener("scroll", handleScroll);
            };
        }
    }, [pressbarNotices]);


    /**
     * GDPR
     */
    useEffect(() => {
        // Process to render;
        if (gdprNotices != null && gdprNotices.length > 0) {
            gdprNotices.forEach((gdprItem) => {
                const config = gdprItem.post;
                const initialDelay = parseDelaySeconds(config?.cookie_visibility_delay_before, 5) * 1000;
                const hideAfter = (+config?.hide_after || 5) * 1000;

                let args = {
                    intervalID: null,
                    timeoutID: null,
                    data: null,
                    config
                }

                const timeoutID = setTimeout(() => {
                    args.timeoutID = timeoutID;
                    args.data = gdprItem.content;
                    const ID = dispatchNotification(args);

                    if (config?.auto_hide && +config?.hide_after) {
                        if (config?.close_forever) {
                            const expires = new Date();
                            expires.setDate(
                                expires.getDate() +
                                    (config?.time_reset ? 1 : 365)
                            );
                            let countRand = config?.countdown_rand ? `-${config.countdown_rand}` : '';
                            cookie.save(
                                "notificationx_" + config?.nx_id + countRand,
                                true,
                                { path: "/", expires }
                            );
                        }
                        setTimeout(() => {
                            dispatch({
                                type: "REMOVE_NOTIFICATION",
                                payload: ID,
                            });
                        }, hideAfter);
                    }
                }, initialDelay);
            });
            
        }
    }, [gdprNotices]);

    /**
     * Popup
     */
    useEffect(() => {
        // Process to render;
        if (popupNotices != null && popupNotices.length > 0) {
            popupNotices.forEach((popupItem) => {
                const config = popupItem.post;

                // "Only when a visitor clicks": no automatic opening (see below).
                if (!opensAutomatically(config)) {
                    return;
                }

                // Check if popup was closed in this session
                const cookieKey = "notificationx_popup_" + config?.nx_id;
                if (sessionStorage.getItem(cookieKey) === 'closed') {
                    return; // Skip this popup
                }

                const popupInitialDelay = 1000;
                const hideAfter = (+config?.hide_after || 5) * 1000;

                let args = {
                    intervalID: null,
                    timeoutID: null,
                    data: null,
                    config
                }

                const timeoutID = setTimeout(() => {
                    // "Both": a visitor's click may have opened it during the wait.
                    if (!mayOpenAutomatically(config)) {
                        return;
                    }
                    args.timeoutID = timeoutID;
                    args.data = popupItem.content;
                    const ID = dispatchNotification(args);

                    if (config?.auto_hide && +config?.hide_after) {
                        if (config?.close_forever) {
                            const expires = new Date();
                            expires.setDate(
                                expires.getDate() +
                                    (config?.time_reset ? 1 : 365)
                            );
                            let countRand = config?.countdown_rand ? `-${config.countdown_rand}` : '';
                            cookie.save(
                                "notificationx_" + config?.nx_id + countRand,
                                true,
                                { path: "/", expires }
                            );
                        }
                        setTimeout(() => {
                            dispatch({
                                type: "REMOVE_NOTIFICATION",
                                payload: ID,
                            });
                        }, hideAfter);
                    }
                }, popupInitialDelay);
            });
            
        }
    }, [popupNotices]);

    /**
     * Popups that open on a visitor's click ("When to Open": click or both).
     * A click always opens it, even if it was closed before.
     */
    useEffect(() => {
        if (!popupNotices || !popupNotices.length) {
            return;
        }
        const byId = {};
        popupNotices.forEach((popupItem) => {
            byId[popupItem?.post?.nx_id] = popupItem;
        });
        return listenForClicks(popupNotices.map((popupItem) => popupItem.post), (config, trigger, opener) => {
            if (!mayOpenOnClick(config, props.config)) {
                return;
            }
            // Focus goes back to what the visitor clicked (the button inside a wrapper).
            rememberOpener(config?.nx_id, opener || trigger);
            dispatch({
                type: "ADD_NOTIFICATION",
                payload: { id: v4(), data: byId[config?.nx_id]?.content, config: { ...config, nx_click_open: true } },
            });
        });
    }, [popupNotices]);

    /**
     * Exit Intent
     */
    useEffect(() => {
        if (exitIntentNotices != null && exitIntentNotices.length > 0) {
            const triggered = new Set();

            const dismissKey = (config) =>
                `notificationx_exit_intent_${config?.nx_id}_${config?.themes || ''}`;

            const isDismissed = (config) => {
                const key = dismissKey(config);
                if (sessionStorage.getItem(key) === 'closed') return true;
                const escaped = key.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                if (new RegExp('(?:^|; )' + escaped + '=').test(document.cookie)) return true;
                // "After a form submit" (submitRule.ts); false for "Same as closing".
                return isHiddenBySubmit(config, props.config);
            };

            const trigger = (exitItem) => {
                const config = exitItem.post;
                const nx_id = config?.nx_id;
                if (triggered.has(nx_id)) return;
                if (isDismissed(config)) return;
                // "Stop Showing After End Date": the page may be cached or left open.
                if (isExitIntentPastEnd(config)) return;

                triggered.add(nx_id);
                const args = { intervalID: null, timeoutID: null, data: exitItem.content || null, config };
                dispatchNotification(args);
            };

            if (props.config.nxPreview) {
                exitIntentNotices.forEach(trigger);
                return;
            }

            const isTouchDevice = ('ontouchstart' in window) ||
                (window.matchMedia && window.matchMedia('(pointer: coarse)').matches);

            const eligible = exitIntentNotices.filter((item) => {
                const cfg = item?.post || {};
                // exit_intent_mobile_disable defaults to true; only honor when explicitly false to
                // suppress on touch devices.
                if (isTouchDevice && cfg.exit_intent_mobile_disable !== false) return false;
                return true;
            });

            if (eligible.length === 0) return;

            const handleMouseLeave = (e: MouseEvent) => {
                eligible.forEach((item) => {
                    const cfg = item?.post || {};
                    const parsed = parseInt(cfg.exit_intent_sensitivity, 10);
                    const threshold = Number.isFinite(parsed) ? parsed : 20;
                    if (e.clientY > threshold) return;
                    trigger(item);
                });
            };

            document.addEventListener('mouseleave', handleMouseLeave);
            return () => document.removeEventListener('mouseleave', handleMouseLeave);
        }
    }, [exitIntentNotices]);

    /**
     * ShortCode Dispatch
     */
    useEffect(() => {
        // Procces to render;
        if (shortcodeNotices != null && shortcodeNotices.length > 0) {
            shortcodeNotices.forEach((entries, index) => {
                if (entries?.length > 0) {
                    const reverseEntries = entries; //.reverse();

                    let id = 0;
                    const config = reverseEntries[id].props;
                    const delayBefore  = (config?.delay_before || 5) * 1000;
                    const delayBetween = (config?.delay_between || 5) * 1000;
                    const displayFor = (config?.display_for || 5) * 1000;

                    let args = {
                        id,
                        count: reverseEntries?.length || 0,
                        loop: config?.loop || false,
                        intervalID: null,
                        timeoutID: null,
                        data: null,
                        config
                    }

                    const timeoutID = setTimeout(() => {
                        args.timeoutID = timeoutID;
                        args.data = reverseEntries[id].data;
                        dispatchNotification( args );
                        const intervalID = setInterval(() => {
                            if ( id === reverseEntries?.length - 1 ) {
                                if (config.loop) {
                                    id = 0;
                                } else {
                                    clearInterval(intervalID);
                                    clearInterval(timeoutID);
                                }
                            } else {
                                id++;
                            }
                            args.intervalID = intervalID;
                            args.data = reverseEntries[id].data;
                            dispatchNotification( args );
                        }, delayBetween + displayFor );
                    }, delayBefore)
                }
            });
        }
    }, [shortcodeNotices]);    

    const getNxToRender = (callback: (position, NoticeList: []) => void) => {
        const noticeToRender = {};
        // Define a fixed order of positions
        let fixedOrder = ['top','bottom', 'bottom_left', 'bottom_right', 'top_left', 'top_right','center','cookie_notice_bottom_left','cookie_notice_bottom_right', 'cookie_notice_center','cookie_banner_top', 'cookie_banner_bottom', 'exit_intent'];
        for (let i = 0; i < state.notices.length; i++) {
            const notice = state.notices[i];
            let get_position = "top"; // default to "top"
            if( notice.config.type == 'gdpr' ) {
                let { gdpr_position } = notice.config;
                get_position = gdpr_position;
            } else if( notice.config.type == 'exit_intent' ) {
                get_position = 'exit_intent';
            } else {
                let { position } = notice.config;
                get_position = position;
            }
            if (get_position && get_position.startsWith('notificationx-shortcode-')) {
                fixedOrder.push(get_position);
            }
            noticeToRender[get_position] || (noticeToRender[get_position] = []);
            noticeToRender[get_position]!.push(notice);
        }
        return fixedOrder.map((p) => 
            noticeToRender[p] ? callback(p, noticeToRender[p]!) : null
        ).filter(Boolean);
    };

    return {
        ...props.config,
        isMounted,
        state,
        dispatch,
        getNxToRender,
        getTime,
        assets: { free: props.config.assets, pro: props.config?.pro_assets, common : props.config?.common_assets },
        rest: props.config.rest,
    };
};

export default useNotificationX;
