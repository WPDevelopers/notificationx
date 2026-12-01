import React, { useEffect, useState } from "react";
import { useNotificationContext, Notification, Shortcode, Pressbar } from ".";
import GDPR from "./GDPR";
import Popup from "./Popup";
import ExitIntentPopup from "./ExitIntentPopup";
import { nxApplyFilters, nxApplyListFilter } from "./hooks";
import StackGlide from "./StackGlide";

// 84710: stacked cards glide in the four corners (not shortcode, center or cookie containers).
const GLIDE_POSITIONS = ['bottom_left', 'bottom_right', 'top_left', 'top_right'];
const NotificationContainer = (props: any) => {
    const frontendContext = useNotificationContext();
    const [isMobile, setIsMobile] = useState(false);

    // Detect screen size
    useEffect(() => {
        const handleResize = () => {
            setIsMobile(window.innerWidth <= 574);
        };
        handleResize();
        window.addEventListener("resize", handleResize);
        return () => window.removeEventListener("resize", handleResize);
    }, []);

    const renderNotice = (NoticeList, position) => {
        // Sources rendered by <Notification> that opt out of the compact mobile layout.
        // Add-ons append the sources they render (Pro: announcements).
        const noMobileDesign = nxApplyListFilter(
            'nx_frontend_no_mobile_design_sources',
            ['custom_notification', 'inline', 'gdpr_notification']
        );
        // Types drawn by their own component (<Popup>, <GDPR>, <ExitIntentPopup>,
        // <Pressbar>) instead of <Notification>. They carry no `template`, which is
        // the only thing <NotificationForMobile> knows how to render, so routing one
        // there yields an empty box with just a close button. Most are dispatched
        // above; this list keeps any that slip through (e.g. a bar saved with a
        // position other than top/bottom) out of the mobile branch.
        const ownRendererTypes = ['popup', 'exit_intent', 'gdpr', 'notification_bar'];
        
        return (
            <StackGlide
                key={`container-${position}`}
                enabled={GLIDE_POSITIONS.includes(position)}
                itemKeys={NoticeList.map((notice) => notice?.id).join(',')}
            >
            {(glideRef) => (
            <div className={`nx-container nxc-${position}`} ref={glideRef}>
                {NoticeList.map((notice) => {
                    const { nx_id, notification_reappearance, countdown_rand } = notice?.config ?? {};
                    const countRand = countdown_rand ? `-${countdown_rand}` : '';
                    const storageKey = `notificationx_${nx_id}${countRand}`;
                     let shouldShowBar = false;
                    // @ts-ignore Check if already closed in current session (global)
                    if ( window.notificationXClosed && window.notificationXClosed[nx_id] ) {
                        shouldShowBar = true; // skip showing
                    }

                    const storageMap = {
                        dont_show_notification: localStorage,
                        show_notification_next_visit: sessionStorage,
                    };
                    
                    // @ts-ignore 
                    const crossValue = window?.notificationXArr[0]?.cross;
                    const reappearance = crossValue ? 'show_notification_next_visit' : notification_reappearance;
                    
                    // A visitor's click opens a popup whatever was closed before (clickOpen.ts).
                    if (!notice?.config?.nx_click_open && (storageMap[reappearance]?.getItem(storageKey) || shouldShowBar)) {
                        return null;
                    }

                    // Dispatch the notifications that have their own component BEFORE the
                    // mobile branch below. <NotificationForMobile> is a compact variant of
                    // <Notification> and builds its content from `config.template`; a popup
                    // or GDPR notice never gets one, so reaching it here used to render an
                    // empty white box with only the close button on screens <= 574px.
                    if (
                        notice?.config?.type == 'gdpr' &&
                        (position == 'cookie_notice_bottom_left' ||
                        position == 'cookie_notice_bottom_right' ||
                        position == 'cookie_notice_center' ||
                        position == 'cookie_banner_bottom' ||
                        position == 'cookie_banner_top' )
                    ) {
                        const gdprItem = notice;
                        return (
                            <GDPR
                                key={`pressbar-${gdprItem?.config?.nx_id}`}
                                position={position}
                                gdpr={gdprItem}
                                dispatch={frontendContext.dispatch} />
                        );

                    }

                    if (notice?.config?.type == 'popup') {
                        const popupItem = notice;
                        return (
                            <Popup
                                // Its own key per copy: with "both", the automatic copy and a
                                // clicked one can be in the list together (clickOpen.ts), and a
                                // shared key let React drop the visible one when the other left.
                                key={`popup-${popupItem?.config?.nx_id}-${popupItem?.id}`}
                                position={position}
                                nxPopup={popupItem}
                                dispatch={frontendContext.dispatch} />
                        );
                    }

                    if (
                        isMobile &&
                        notice?.config?.is_mobile_responsive &&
                        !noMobileDesign?.includes(notice?.config?.source) &&
                        !ownRendererTypes.includes(notice?.config?.type)
                    ) {
                        // Compact mobile layout: rendered by NotificationX Pro
                        // (filter `nx_frontend_mobile_notification`). Without it
                        // the regular <Notification> below is used.
                        const mobileNotice = nxApplyFilters('nx_frontend_mobile_notification', undefined, {
                            notice,
                            assets: frontendContext.assets,
                            dispatch: frontendContext.dispatch,
                            is_pro: frontendContext?.is_pro,
                        });
                        if (mobileNotice !== undefined && mobileNotice !== null) {
                            return mobileNotice;
                        }
                    }

                    return (
                        <Notification
                            assets={frontendContext.assets}
                            dispatch={frontendContext.dispatch}
                            key={notice.id}
                            {...notice}
                        />
                    );
                })}
            </div>
            )}
            </StackGlide>
        );
    };    
    return (
        <>
            {frontendContext.getNxToRender((position, NoticeList) => {                
                if (NoticeList?.[0]?.config?.type == 'exit_intent') {
                    // Keyed, so React matches this group by key instead of by
                    // its index in the list: another notification's group
                    // appearing or going before it no longer re-mounts an open
                    // popup (typed text, focus and animations are kept).
                    return (
                        <React.Fragment key="exit-intent">
                            {NoticeList.map((notice) => (
                                <ExitIntentPopup
                                    key={`exit-intent-${notice?.config?.nx_id}`}
                                    nxExitIntent={notice}
                                    dispatch={frontendContext.dispatch}
                                    rest={frontendContext.rest}
                                />
                            ))}
                        </React.Fragment>
                    );
                }

                if (NoticeList?.[0]?.config?.type == 'notification_bar' && (position == 'top' || position == 'bottom')) {
                    return NoticeList.map((nxBar) => {
                        const nxId = nxBar?.config?.nx_id;
                        const reappearance = nxBar?.config?.bar_reappearance;
                        const countRand = nxBar?.config?.countdown_rand ? `-${nxBar.config.countdown_rand}` : '';
                        const storageKey = `notificationx_${nxId}${countRand}`;
                        if (
                            (reappearance === 'dont_show_welcomebar' && localStorage.getItem(storageKey)) ||
                            (reappearance === 'show_welcomebar_next_visit' && sessionStorage.getItem(storageKey))
                        ) {
                            return null;
                        }

                        return (
                            <Pressbar
                                key={`pressbar-${nxId}`}
                                position={position}
                                nxBar={nxBar}
                                dispatch={frontendContext.dispatch}
                            />
                        );
                    });
                }                
                if (position.indexOf('notificationx-shortcode-') === 0) {
                    return (
                        <Shortcode key={`shortcode-${position}`} position={position}>
                            {renderNotice(NoticeList, position)}
                        </Shortcode>
                    );
                }
                return renderNotice(NoticeList, position);
            })}
        </>
    );
};

export default NotificationContainer;
