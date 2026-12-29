import React, { useState, useEffect, useRef } from 'react';
import nxHelper from './functions';
import useNotificationContext from './NotificationProvider';
import { nxApplyFilters } from "./hooks";
import { msUntilExitIntentEnd } from "./exitIntentEnd";
import { rememberSubmit } from "./submitRule";
import { watchFormSuccess } from "./watchFormSuccess";
import ExitIntentGutenberg from "./ExitIntentGutenberg";
import { exitIntentCookieDays } from "./exitIntentDismiss";
import { EXIT_INTENT_EXIT_MS, exitIntentBackdropClass, exitIntentLeaving, exitIntentMotion, exitIntentShown, freeRendersCard, prefersReducedMotion } from "./exitIntentMotion";

const px = (v: any): string | undefined => (v || v === 0) ? `${v}px` : undefined;

const ExitIntentPopup = (props: any) => {
    const { nxExitIntent, dispatch, rest } = props;
    const { config: settings }             = nxExitIntent;
    const frontEndContext                  = useNotificationContext();
    const is_pro                           = frontEndContext?.state?.is_pro ?? false;
    const [isVisible, setIsVisible]        = useState(true);
    const [name, setName]                  = useState('');
    const [email, setEmail]                = useState('');
    const [message, setMessage]            = useState('');
    const [submitting, setSubmitting]      = useState(false);
    const [submitted, setSubmitted]        = useState(false);
    const [videoPlaying, setVideoPlaying]  = useState(false);
    const elementorBodyRef                 = useRef<HTMLDivElement | null>(null);
    const [recheck, setRecheck]            = useState(0);

    const theme     = settings?.themes?.replace(`${settings?.source}_`, '') || 'theme-one';
    const showClose = settings?.show_close_button !== false;
    const adv       = !!settings?.advance_edit;
    const s         = settings || {};
    const position  = ['center', 'bottom-left', 'bottom-right'].includes(s.exit_intent_position) ? s.exit_intent_position : 'center';
    const overlayClass = `nx-exit-intent-overlay nx-exit-intent-position-${position}`;

    // Show / Hide animations (exitIntentMotion.ts). null with "None" for both,
    // without Pro, and for Pro's own themes: then nothing below changes.
    const noticeId                         = nxExitIntent.id;
    const [hiding, setHiding]             = useState(() => exitIntentLeaving.remaining(noticeId) !== null);
    const leaveTimer                       = useRef<ReturnType<typeof setTimeout> | null>(null);
    // Already shown in this page view: re-mounted, so no second entrance.
    const [skipEntrance]                   = useState(() => exitIntentShown.has(noticeId));
    const motion        = freeRendersCard(s, theme) ? exitIntentMotion(s, is_pro, hiding, skipEntrance) : null;
    const isGutenberg   = s.mode === 'gutenberg' && typeof s.gutenberg_html === 'string' && !!s.gutenberg_html;
    const backdropClass = exitIntentBackdropClass(motion, hiding);
    // Overlay and card classes for the cards Free renders (unchanged without motion).
    const freeOverlayClass = backdropClass ? `${overlayClass} ${backdropClass}` : overlayClass;
    const cardClass        = motion?.cardClass ? ` ${motion.cardClass}` : '';
    const withCardStyle    = (style: React.CSSProperties): React.CSSProperties =>
        motion && Object.keys(motion.cardStyle).length ? { ...style, ...motion.cardStyle } : style;
    // Remove the popup (after its exit animation, if any).
    const finish = () => {
        exitIntentLeaving.done(noticeId);
        exitIntentShown.forget(noticeId);
        setIsVisible(false);
        dispatch?.({ type: 'REMOVE_NOTIFICATION', payload: noticeId });
    };
    useEffect(() => {
        // Re-mounted during its exit (exitIntentLeaving): finish leaving.
        const left = exitIntentLeaving.remaining(noticeId);
        if (left !== null) leaveTimer.current = setTimeout(finish, left);
        // A block design counts as shown once its assets are in (onShown).
        if (!isGutenberg) exitIntentShown.add(noticeId);
        return () => {
            if (leaveTimer.current) clearTimeout(leaveTimer.current);
        };
    }, []);

    // Boot Elementor widgets inside the server-rendered popup HTML. The markup is
    // injected via dangerouslySetInnerHTML after page load, so Elementor's own DOM
    // scan never sees it; fire the element_ready triggers manually (same as the
    // Pressbar) so widgets like the countdown timer initialise their layout + JS.
    useEffect(() => {
        if (s.mode !== 'elementor' || !s.elementor_html) return;
        const root = elementorBodyRef.current;
        // @ts-ignore
        const handler = window.elementorFrontend?.elementsHandler?.runReadyTrigger;
        if (!root || typeof handler !== 'function') return;
        const elements = root.getElementsByClassName('elementor-element');
        for (const element of Array.from(elements)) {
            // @ts-ignore
            window.elementorFrontend.elementsHandler.runReadyTrigger(element);
        }
    }, [s.mode, s.elementor_html, isVisible]);

    // Set once a successful submit was remembered by the "After a form submit"
    // rule (submitRule.ts); from then on closing stores no close key. Pro's
    // themes submit through submitEntry() and close through handleClose(), so
    // they get the rule without a change on their side.
    const submitRememberedRef = useRef(false);
    const rememberSuccessfulSubmit = () => {
        if (rememberSubmit(settings, frontEndContext)) {
            submitRememberedRef.current = true;
        }
    };

    // Remove the popup; with a Hide animation, after it has played.
    const leave = () => {
        if (motion?.animatesOut && !prefersReducedMotion()) {
            exitIntentLeaving.start(noticeId, EXIT_INTENT_EXIT_MS);
            setHiding(true);
            leaveTimer.current = setTimeout(finish, EXIT_INTENT_EXIT_MS);
            return;
        }
        finish();
    };

    const handleClose = () => {
        // Already leaving (a second click, Escape during the exit animation).
        if (leaveTimer.current) return;
        if (!submitRememberedRef.current) {
            const _theme = settings?.themes || '';
            const key = `notificationx_exit_intent_${settings?.nx_id}_${_theme}`;
            sessionStorage.setItem(key, 'closed');
            // "Do Not Show Again": the days apply only with the toggle on.
            const days = exitIntentCookieDays(settings);
            if (days > 0) {
                const exp = new Date(Date.now() + days * 24 * 60 * 60 * 1000);
                document.cookie = `${key}=closed; expires=${exp.toUTCString()}; path=/; SameSite=Lax`;
            }
        }
        leave();
    };

    // "Stop Showing After End Date": close the popup when the end time arrives
    // while it is open. Covers built-in themes, Pro themes and Elementor designs.
    // It is not a dismissal, so no "closed" cookie is written.
    useEffect(() => {
        if (!isVisible) return;
        const left = msUntilExitIntentEnd(settings);
        if (left === null) return;
        const expire = () => {
            if (!leaveTimer.current) leave();
        };
        if (left <= 0) {
            expire();
            return;
        }
        // setTimeout overflows above 2^31-1 ms (~24.8 days); re-check later instead.
        const MAX_DELAY = 2147483647;
        const timer = setTimeout(left > MAX_DELAY ? () => setRecheck((n) => n + 1) : expire, Math.min(left, MAX_DELAY));
        return () => clearTimeout(timer);
    }, [isVisible, settings?.exit_intent_end_ts, settings?.exit_intent_hide_after_end, recheck]);

    // When the popup hosts an Elementor-built form (e.g. an Elementor Pro Form
    // widget or our own .nx-form), Elementor / the form script handles the
    // submit via its own AJAX and only swaps in a success message — it has no
    // idea it lives inside our popup. Watch for a successful submission and
    // dismiss the popup so the visitor isn't left staring at the form (with a
    // now-disabled button) after they've already sent it. The three success
    // signals are in watchFormSuccess.ts (shared with the Notification Bar).
    useEffect(() => {
        if (s.mode !== 'elementor' || !s.elementor_html) return;
        const root = elementorBodyRef.current;
        if (!root) return;

        return watchFormSuccess(root, settings?.nx_id, (alreadySubmitted) => {
            // A form locked by an earlier submit closes as before, with the
            // close keys, but isn't remembered as a submit in this popup.
            if (!alreadySubmitted) rememberSuccessfulSubmit();
            // Let the success message register for a beat before closing.
            setTimeout(() => handleClose(), 2000);
        });
    }, [s.mode, s.elementor_html, isVisible]);

    const renderCta = (className: string, style: React.CSSProperties, label: string) => {
        const rawUrl  = s.exit_intent_button_url;
        const url     = typeof rawUrl === 'string' ? rawUrl.trim() : '';
        const newTab  = s.exit_intent_button_new_tab !== false;
        const onClick = () => handleClose();
        if (url) {
            return (
                <a
                    href={url}
                    className={className}
                    style={style}
                    target={newTab ? '_blank' : '_self'}
                    rel={newTab ? 'noopener noreferrer' : undefined}
                    onClick={onClick}
                >
                    {label}
                </a>
            );
        }
        return (
            <button type="button" className={className} style={style} onClick={onClick}>
                {label}
            </button>
        );
    };

    // Store a submission in the feedback entries (REST `popup-submit`).
    // Resolves true only when the server accepted it (`success: true`), and
    // false when the page has no REST URL, the server refused it, or the
    // request failed. Only an accepted submit counts for the "After a form
    // submit" rule. Themes show their thank-you only on true; Pro's themes
    // close the popup on false.
    const submitEntry = async (payload: Record<string, any>): Promise<boolean> => {
        if (!rest) return false;
        const submitUrl = nxHelper.getPath(rest, 'popup-submit');
        const response: any = await nxHelper.post(submitUrl, payload, { credentials: 'same-origin' });
        if (response && response.success === true) {
            rememberSuccessfulSubmit();
            return true;
        }
        return false;
    };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (submitting) return;

        if (!rest) {
            handleClose();
            return;
        }

        setSubmitting(true);
        try {
            const _showMessage = s.exit_intent_show_message === true;

            const payload: Record<string, any> = {
                nx_id: String(settings?.nx_id || ''),
                theme: settings?.themes        || '',
                title: s.exit_intent_title || '',
            };

            // Name/email: NotificationX Pro (filter `nx_exit_intent_submission_fields`).
            Object.assign(payload, nxApplyFilters('nx_exit_intent_submission_fields', {}, { s, name, email, is_pro }));
            if (_showMessage && message) payload.message = message;

            if (!(await submitEntry(payload))) {
                // Nothing was saved: close as on any other error, without a
                // thank-you.
                handleClose();
                return;
            }

            setSubmitted(true);
            setTimeout(() => handleClose(), 2500);
        } catch {
            handleClose();
        } finally {
            setSubmitting(false);
        }
    };

    if (!isVisible) return null;

    // Shared close button style — used by every theme.
    const closeStyle: React.CSSProperties = adv ? {
        color:    s.exit_intent_close_color || undefined,
        fontSize: px(s.exit_intent_close_size),
    } : {};

    // ─── Elementor-built popup ────────────────────────────────────────────────
    // When the campaign is backed by an Elementor design, render only the
    // React chrome (overlay + close button) and drop the server-rendered
    // Elementor HTML inside. All per-theme branches are skipped.
    if (s.mode === 'elementor' && typeof s.elementor_html === 'string' && s.elementor_html) {
        const overlayStyle: React.CSSProperties = {
            background: s.exit_intent_overlay_color || 'rgba(0,0,0,0.5)',
        };
        // Constrain the React wrapper to the configured popup width so the
        // absolutely-positioned close button anchors to the card's corner
        // instead of the full-width overlay. Falls back to the 540px CSS default.
        const elementorWrapStyle: React.CSSProperties = {};
        if (s.popup_layout?.width) {
            (elementorWrapStyle as any)['--nx-exit-width'] = s.popup_layout.width;
        }
        return (
            <div
                className={freeOverlayClass}
                style={overlayStyle}
                onClick={(e) => { if (e.target === e.currentTarget) handleClose(); }}
            >
                <div className={`nx-exit-intent-elementor${cardClass}`} style={withCardStyle(elementorWrapStyle)}>
                    {showClose && (
                        <button
                            className="nx-exit-intent-close"
                            style={closeStyle}
                            onClick={handleClose}
                            aria-label="Close"
                        >
                            ×
                        </button>
                    )}
                    <div
                        ref={elementorBodyRef}
                        className="nx-exit-intent-elementor-body"
                        dangerouslySetInnerHTML={{ __html: s.elementor_html }}
                    />
                </div>
            </div>
        );
    }

    // ─── Block-editor popup ("Build With Gutenberg") ───────────────────────────
    // Its own component (dialog semantics, focus, Escape, scrolling, #nx-close
    // links, block-asset loading); the Elementor branch above is untouched.
    if (s.mode === 'gutenberg' && typeof s.gutenberg_html === 'string' && s.gutenberg_html) {
        return (
            <ExitIntentGutenberg
                settings={s}
                showClose={showClose}
                closeStyle={closeStyle}
                overlayClass={overlayClass}
                backdropClass={backdropClass}
                cardClass={motion?.cardClass || ''}
                cardStyle={motion?.cardStyle}
                onShown={() => exitIntentShown.add(noticeId)}
                onClose={handleClose}
            />
        );
    }

    // ─── Themes rendered by NotificationX Pro ─────────────────────────────────
    // Themes two, five, six and seven live in NotificationX Pro (filter
    // `nx_exit_intent_theme`). Free does not render them; PHP skips those
    // notifications when Pro cannot (NotificationX::is_theme_unrenderable()).
    const addonTheme = nxApplyFilters('nx_exit_intent_theme', undefined, {
        theme,
        settings,
        is_pro,
        overlayClass,
        showClose,
        closeStyle,
        handleClose,
        renderCta,
        submitEntry,
    });
    if (addonTheme !== undefined && addonTheme !== null) {
        return addonTheme;
    }

    // ─── Theme Four ───────────────────────────────────────────────────────────
    if (theme === 'theme-four') {
        const badge    = s.exit_intent_t4_badge    || 'Before you go...';
        const title    = s.exit_intent_t4_title    || 'Watch this short demo video';
        const subtitle = s.exit_intent_t4_subtitle || 'See how our product simplifies your workflow.';
        const imageUrl = s.exit_intent_image_url?.url || s.exit_intent_image_url || '';

        const rawVideoUrl = s.exit_intent_t4_video_url;
        const videoUrl = typeof rawVideoUrl === 'string'
            ? rawVideoUrl
            : (rawVideoUrl?.url || '');

        const getEmbedUrl = (url: string) => {
            if (typeof url !== 'string' || !url) return '';
            const ytMatch = url.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/)([^&?/]+)/);
            if (ytMatch) return `https://www.youtube.com/embed/${ytMatch[1]}?autoplay=1`;
            const vimeoMatch = url.match(/vimeo\.com\/(\d+)/);
            if (vimeoMatch) return `https://player.vimeo.com/video/${vimeoMatch[1]}?autoplay=1`;
            return url;
        };

        const handlePlay = (e: React.MouseEvent) => {
            e.preventDefault();
            e.stopPropagation();
            if (videoUrl && !videoPlaying) setVideoPlaying(true);
        };

        const overlayStyle: React.CSSProperties = adv
            ? { background: s.exit_intent_overlay_color || 'rgba(0,0,0,0.5)' } : {};
        const popupStyle: React.CSSProperties = adv ? {
            background:   s.exit_intent_t4_bg_color   || undefined,
            borderRadius: px(s.exit_intent_t4_border_radius),
            maxWidth:     px(s.exit_intent_t4_max_width),
        } : {};
        const badgeStyle: React.CSSProperties = adv ? {
            background: s.exit_intent_t4_badge_bg    || undefined,
            color:      s.exit_intent_t4_badge_color || undefined,
            fontSize:   px(s.exit_intent_t4_badge_font_size),
        } : {};
        const titleStyle: React.CSSProperties = adv ? {
            color:      s.exit_intent_t4_title_color       || undefined,
            fontSize:   px(s.exit_intent_t4_title_font_size),
            fontWeight: s.exit_intent_t4_title_font_weight || undefined,
        } : {};
        const subtitleStyle: React.CSSProperties = adv ? {
            color:    s.exit_intent_t4_subtitle_color || undefined,
            fontSize: px(s.exit_intent_t4_subtitle_font_size),
        } : {};
        const videoWrapStyle: React.CSSProperties = adv ? {
            background:   s.exit_intent_t4_video_bg || undefined,
            borderRadius: px(s.exit_intent_t4_video_radius),
        } : {};
        const playIconStyle: React.CSSProperties = adv ? {
            background: s.exit_intent_t4_play_bg || undefined,
        } : {};
        const playFill = adv ? (s.exit_intent_t4_play_color || '#1a1a2e') : '#1a1a2e';

        return (
            <div className={freeOverlayClass} style={overlayStyle} onClick={(e) => { if (e.target === e.currentTarget) handleClose(); }}>
                <div
                    className={`nx-exit-intent-popup nx-exit-intent-theme-four nx-exit-intent-${settings?.nx_id}${cardClass}`}
                    style={withCardStyle(popupStyle)}
                >
                    {showClose && (
                        <button className="nx-exit-intent-close" style={closeStyle} onClick={handleClose} aria-label="Close">
                            &times;
                        </button>
                    )}

                    <span className="nx-exit-intent-t4-badge" style={badgeStyle}>{badge}</span>
                    <h2 className="nx-exit-intent-t4-title" style={titleStyle}>{title}</h2>
                    {subtitle && <p className="nx-exit-intent-t4-subtitle" style={subtitleStyle}>{subtitle}</p>}

                    {videoPlaying && videoUrl ? (
                        <iframe
                            className="nx-exit-intent-t4-iframe"
                            src={getEmbedUrl(videoUrl)}
                            allow="autoplay; encrypted-media; fullscreen; picture-in-picture"
                            allowFullScreen
                            title="Video"
                            style={{ borderRadius: px(s.exit_intent_t4_video_radius) }}
                        />
                    ) : (
                        <div
                            className={`nx-exit-intent-t4-video-wrap${!imageUrl ? ' nx-exit-intent-t4-no-image' : ''}`}
                            style={videoWrapStyle}
                            onClick={videoUrl ? handlePlay : undefined}
                            role={videoUrl ? 'button' : undefined}
                            tabIndex={videoUrl ? 0 : undefined}
                        >
                            {imageUrl && <img src={imageUrl} alt="" />}
                            {videoUrl && (
                                <button
                                    type="button"
                                    className="nx-exit-intent-t4-play"
                                    aria-label="Play video"
                                    onClick={handlePlay}
                                >
                                    <div className="nx-exit-intent-t4-play-icon" style={playIconStyle}>
                                        <svg viewBox="0 0 24 24" fill="none">
                                            <polygon points="5,3 19,12 5,21" fill={playFill}/>
                                        </svg>
                                    </div>
                                </button>
                            )}
                        </div>
                    )}
                </div>
            </div>
        );
    }

    // ─── Theme Three ─────────────────────────────────────────────────────────
    if (theme === 'theme-three') {
        const title       = s.exit_intent_t3_title       || "Wait, don't go!";
        const subtitle    = s.exit_intent_t3_subtitle    || 'Before you leave, we have a special offer just for you!';
        const offerText   = s.exit_intent_t3_offer       || 'Get 15% off your next purchase!';
        const couponText  = s.exit_intent_t3_coupon_text || "Use code STAY15 at checkout. Don't miss out on this limited-time offer.";
        const buttonText  = s.exit_intent_button_text    || 'Claim Offer';
        const dismissText = s.exit_intent_dismiss_text   || 'No, thanks!';
        const imageUrl    = s.exit_intent_image_url?.url || s.exit_intent_image_url || '';

        const overlayStyle: React.CSSProperties = adv
            ? { background: s.exit_intent_overlay_color || 'rgba(0,0,0,0.5)' } : {};
        const popupStyle: React.CSSProperties = adv ? {
            borderRadius: px(s.exit_intent_t3_border_radius),
            maxWidth:     px(s.exit_intent_t3_max_width),
        } : {};
        // The outer `.nx-exit-intent-theme-three` wrapper is transparent with
        // no padding — the visible surface is the `.nx-exit-intent-t3-body`
        // card (hardcoded white in SCSS) that the text sits on. Apply the
        // background there so it's actually visible, instead of the outer
        // wrapper where it only ever showed as a thin sliver behind the
        // floating character PNG.
        const bodyStyle: React.CSSProperties = adv ? {
            background: s.exit_intent_t3_bg_color || undefined,
        } : {};
        const titleStyle: React.CSSProperties = adv ? {
            color:      s.exit_intent_t3_title_color       || undefined,
            fontSize:   px(s.exit_intent_t3_title_font_size),
            fontWeight: s.exit_intent_t3_title_font_weight || undefined,
        } : {};
        const subtitleStyle: React.CSSProperties = adv ? {
            color:    s.exit_intent_t3_subtitle_color || undefined,
            fontSize: px(s.exit_intent_t3_subtitle_font_size),
        } : {};
        const offerStyle: React.CSSProperties = adv ? {
            color:      s.exit_intent_t3_offer_color       || undefined,
            fontSize:   px(s.exit_intent_t3_offer_font_size),
            fontWeight: s.exit_intent_t3_offer_font_weight || undefined,
        } : {};
        const couponStyle: React.CSSProperties = adv ? {
            background:   s.exit_intent_t3_coupon_bg    || undefined,
            color:        s.exit_intent_t3_coupon_color || undefined,
            fontSize:     px(s.exit_intent_t3_coupon_font_size),
            borderRadius: px(s.exit_intent_t3_coupon_border_radius),
        } : {};
        const btnStyle: React.CSSProperties = adv ? {
            background:   s.exit_intent_t3_btn_bg            || undefined,
            color:        s.exit_intent_t3_btn_color         || undefined,
            borderRadius: px(s.exit_intent_t3_btn_border_radius),
            fontSize:     px(s.exit_intent_t3_btn_font_size),
            fontWeight:   s.exit_intent_t3_btn_font_weight   || undefined,
        } : {};
        const dismissStyle: React.CSSProperties = adv ? {
            color:    s.exit_intent_t3_dismiss_color || undefined,
            fontSize: px(s.exit_intent_t3_dismiss_font_size),
        } : {};

        return (
            <div className={freeOverlayClass} style={overlayStyle} onClick={(e) => { if (e.target === e.currentTarget) handleClose(); }}>
                <div
                    className={`nx-exit-intent-popup nx-exit-intent-theme-three nx-exit-intent-${settings?.nx_id}${cardClass}`}
                    style={withCardStyle(popupStyle)}
                >
                    {imageUrl && (
                        <div className="nx-exit-intent-t3-character" aria-hidden="true">
                            <img src={imageUrl} alt="" />
                        </div>
                    )}

                    <div className="nx-exit-intent-t3-body" style={bodyStyle}>
                        {showClose && (
                            <button className="nx-exit-intent-close" style={closeStyle} onClick={handleClose} aria-label="Close">
                                &times;
                            </button>
                        )}
                        <h2 className="nx-exit-intent-t3-title" style={titleStyle}>{title}</h2>
                        <p  className="nx-exit-intent-t3-subtitle" style={subtitleStyle}>{subtitle}</p>
                        <p  className="nx-exit-intent-t3-offer" style={offerStyle}>{offerText}</p>
                        <p  className="nx-exit-intent-t3-coupon-text" style={couponStyle}>{couponText}</p>
                        {renderCta('nx-exit-intent-t3-btn', btnStyle, buttonText)}
                        <button type="button" className="nx-exit-intent-t3-dismiss" style={dismissStyle} onClick={handleClose}>
                            {dismissText}
                        </button>
                    </div>
                </div>
            </div>
        );
    }

    // ─── Theme One (default) ──────────────────────────────────────────────────
    const title       = s.exit_intent_title    || 'Wait! Before You Go...';
    const subtitle    = s.exit_intent_subtitle || "We'd love to understand what's holding you back";
    const buttonText  = s.exit_intent_button_text || 'SUBMIT';
    const showMessage = s.exit_intent_show_message === true;
    const namePlaceholder    = s.exit_intent_name_label          || 'Name *';
    const emailPlaceholder   = s.exit_intent_email_label         || 'Enter Your Email *';
    const messagePlaceholder = s.exit_intent_message_placeholder || 'Your message...';

    const popupStyle: React.CSSProperties = adv ? {
        background:   s.exit_intent_bg_color      || '#EDE7FF',
        borderRadius: px(s.exit_intent_border_radius),
        maxWidth:     px(s.exit_intent_max_width),
    } : {};
    const overlayStyle: React.CSSProperties = adv ? {
        background: s.exit_intent_overlay_color || 'rgba(0,0,0,0.5)',
    } : {};
    const patternStyle: React.CSSProperties = adv ? {
        color: s.exit_intent_pattern_color || undefined,
    } : {};
    const titleStyle: React.CSSProperties = adv ? {
        color:      s.exit_intent_title_color       || undefined,
        fontSize:   px(s.exit_intent_title_font_size),
        fontWeight: s.exit_intent_title_font_weight || undefined,
    } : {};
    const subtitleStyle: React.CSSProperties = adv ? {
        color:    s.exit_intent_subtitle_color || undefined,
        fontSize: px(s.exit_intent_subtitle_font_size),
    } : {};
    const inputStyle: React.CSSProperties = adv ? {
        background:   s.exit_intent_input_bg              || undefined,
        borderColor:  s.exit_intent_input_border_color    || undefined,
        borderRadius: px(s.exit_intent_input_border_radius),
        color:        s.exit_intent_input_text_color      || undefined,
    } : {};
    const btnStyle: React.CSSProperties = adv ? {
        background:   s.exit_intent_btn_bg            || undefined,
        color:        s.exit_intent_btn_color         || undefined,
        borderRadius: px(s.exit_intent_btn_border_radius),
        fontSize:     px(s.exit_intent_btn_font_size),
        fontWeight:   s.exit_intent_btn_font_weight   || undefined,
    } : {};

    const showPattern = !adv || s.exit_intent_show_pattern !== false;

    return (
        <div className={freeOverlayClass} style={overlayStyle} onClick={(e) => { if (e.target === e.currentTarget) handleClose(); }}>
            <div
                className={`nx-exit-intent-popup nx-exit-intent-theme-one nx-exit-intent-${settings?.nx_id}${cardClass}`}
                style={withCardStyle(popupStyle)}
            >
                {showPattern && (
                    <div className="nx-exit-intent-pattern" style={patternStyle} aria-hidden="true">
                        <svg viewBox="0 0 200 200" xmlns="http://www.w3.org/2000/svg">
                            <polygon points="100,10 190,190 10,190" fill="none" stroke="currentColor" strokeWidth="18" strokeLinejoin="round"/>
                            <polygon points="100,55 158,170 42,170"  fill="none" stroke="currentColor" strokeWidth="12" strokeLinejoin="round"/>
                        </svg>
                    </div>
                )}

                {showClose && (
                    <button className="nx-exit-intent-close" style={closeStyle} onClick={handleClose} aria-label="Close">
                        &times;
                    </button>
                )}

                <div className="nx-exit-intent-body">
                    <h2 className="nx-exit-intent-title" style={titleStyle}>{title}</h2>
                    <p  className="nx-exit-intent-subtitle" style={subtitleStyle}>{subtitle}</p>

                    {submitted ? (
                        <div className="nx-exit-intent-success">
                            <div className="nx-exit-intent-success-icon">
                                <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M5 13l4 4L19 7" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round"/>
                                </svg>
                            </div>
                            <p className="nx-exit-intent-success-text">Thank you! We received your message.</p>
                        </div>
                    ) : (
                        <form className="nx-exit-intent-form" onSubmit={handleSubmit}>
                            {/* Name and email fields: NotificationX Pro (filter `nx_exit_intent_form_fields`). */}
                            {nxApplyFilters('nx_exit_intent_form_fields', null, {
                                s,
                                name,
                                email,
                                setName,
                                setEmail,
                                inputStyle,
                                namePlaceholder,
                                emailPlaceholder,
                                is_pro,
                            })}

                            {showMessage && (
                                <textarea
                                    className="nx-exit-intent-input nx-exit-intent-textarea"
                                    style={inputStyle}
                                    placeholder={messagePlaceholder}
                                    value={message}
                                    onChange={(e) => setMessage(e.target.value)}
                                />
                            )}

                            <button
                                type="submit"
                                className="nx-exit-intent-submit"
                                style={btnStyle}
                                disabled={submitting}
                            >
                                {submitting ? '...' : buttonText}
                            </button>
                        </form>
                    )}
                </div>
            </div>
        </div>
    );
};

export default ExitIntentPopup;
