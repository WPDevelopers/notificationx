import { __, sprintf } from '@wordpress/i18n';
import React, { useEffect, useState, useRef } from 'react';
import nxHelper from '../core/functions';

/** The same review link for every rating (#242, G-10). */
export const REVIEW_URL = 'https://wordpress.org/support/plugin/notificationx/reviews/#new-post';

/**
 * "Rate NotificationX" (#242, G-10, WordPress.org guideline 7).
 *
 * - A star click sends nothing. Every rating gets the same thanks and the
 *   same link to an honest review on WordPress.org.
 * - Private feedback is a separate, explicit step: a message, an optional
 *   contact address, and a list of what is sent. Only "Send feedback" emails
 *   WPDeveloper (PHP: RatingEmail::send_rating()).
 * - "Hide" only stores the site's own flag that hides this box.
 */
const RatingWidget = () => {

    // @ts-ignore
    const isSharedFeedback = notificationxTabs?.nx_feedback_shared;
    const [rating, setRating] = useState<number | null>(null);
    const [hover, setHover] = useState(-1);
    const [step, setStep] = useState<'stars' | 'thanks' | 'feedback' | 'sent' | 'hidden'>('stars');
    const [message, setMessage] = useState('');
    const [contact, setContact] = useState('');
    const [sending, setSending] = useState(false);
    const [failed, setFailed] = useState(false);
    const [contactInvalid, setContactInvalid] = useState(false);
    const feedbackRef = useRef(null);
    const contactRef = useRef(null);
    const headingRef = useRef(null);

    // Keep keyboard focus in the box when a step replaces the one in focus.
    useEffect(() => {
        if (step === 'feedback') {
            feedbackRef.current?.focus();
        } else if (step === 'thanks' || step === 'sent') {
            headingRef.current?.focus();
        }
    }, [step]);

    const choose = (value: number) => {
        setRating(value);
        setStep('thanks');
    };

    const sendFeedback = async () => {
        // type="email" outside a form is not checked by the browser on its own,
        // and the server (is_email()) also wants a dot in the domain.
        const typed = contact.trim();
        if (typed && ((contactRef.current && !contactRef.current.checkValidity()) || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(typed))) {
            setContactInvalid(true);
            return;
        }
        setContactInvalid(false);
        setSending(true);
        setFailed(false);
        const res: any = await nxHelper.post('send-rating', {
            rating,
            review: message,
            contact,
        });
        setSending(false);
        if (res?.success === true) {
            setStep('sent');
        } else {
            setFailed(true);
        }
    };

    // Stores the site's flag that hides this box from the next load on;
    // nothing is emailed.
    const storeHidden = () => nxHelper.post('send-rating', { dismiss: 1 });

    const hide = () => {
        setStep('hidden');
        storeHidden();
    };

    const showRating = !isSharedFeedback && step !== 'hidden';

    return (
        <div className="notificationx-rating-widget sidebar-widget nx-widget">
            { showRating &&
                <div className="nx-widget-title-wrapper">
                    <div className="nx-widget-title">
                        { step === 'stars' && (
                            <>
                                <h4>{__('Rate NotificationX', 'notificationx')}</h4>
                                <div className="nx-widget-rating-area">
                                    {[...Array(5)].map((_, index) => {
                                        const ratingValue = index + 1;
                                        const starLabel = sprintf(
                                            /* translators: %d: number of stars, 1 to 5. */
                                            __('%d out of 5 stars', 'notificationx'),
                                            ratingValue
                                        );
                                        return (
                                            <svg
                                                key={index}
                                                role="button"
                                                tabIndex={0}
                                                aria-label={starLabel}
                                                onKeyDown={(e) => {
                                                    if (e.key === 'Enter' || e.key === ' ') {
                                                        e.preventDefault();
                                                        choose(ratingValue);
                                                    }
                                                }}
                                                width="32"
                                                height="32"
                                                viewBox="0 0 32 32"
                                                fill={(ratingValue <= (hover || rating) || hover == -1) ? '#ffc107' : '#e4e5e9'}
                                                xmlns="http://www.w3.org/2000/svg"
                                                onMouseEnter={() => setHover(ratingValue)}
                                                onMouseLeave={() => setHover(null)}
                                                onClick={() => choose(ratingValue)}
                                                style={{ cursor: 'pointer', transition: 'fill 0.2s' }}
                                            >
                                                <path xmlns="http://www.w3.org/2000/svg" d="M6.1822 4.8034L1.3972 5.49715L1.31245 5.5144C1.18415 5.54846 1.06719 5.61596 0.973516 5.71001C0.879839 5.80405 0.812799 5.92127 0.779243 6.0497C0.745687 6.17813 0.746817 6.31316 0.782517 6.44101C0.818217 6.56886 0.887209 6.68494 0.982446 6.7774L4.44895 10.1517L3.63145 14.9179L3.6217 15.0004C3.61384 15.1331 3.6414 15.2655 3.70153 15.384C3.76167 15.5026 3.85223 15.603 3.96395 15.675C4.07566 15.7471 4.20451 15.7881 4.33731 15.794C4.4701 15.7998 4.60207 15.7703 4.7197 15.7084L8.9992 13.4584L13.2689 15.7084L13.3439 15.7429C13.4677 15.7917 13.6023 15.8066 13.7338 15.7862C13.8652 15.7658 13.9889 15.7108 14.0921 15.6269C14.1953 15.5429 14.2744 15.433 14.3211 15.3084C14.3678 15.1838 14.3805 15.049 14.3579 14.9179L13.5397 10.1517L17.0077 6.77665L17.0662 6.7129C17.1498 6.60998 17.2046 6.48674 17.225 6.35575C17.2454 6.22476 17.2308 6.09069 17.1825 5.9672C17.1343 5.84372 17.0541 5.73523 16.9503 5.65279C16.8465 5.57035 16.7227 5.51691 16.5914 5.4979L11.8064 4.8034L9.66745 0.468404C9.60555 0.342805 9.50973 0.23704 9.39084 0.163082C9.27194 0.0891243 9.13472 0.0499268 8.9947 0.0499268C8.85468 0.0499268 8.71745 0.0891243 8.59855 0.163082C8.47966 0.23704 8.38384 0.342805 8.32195 0.468404L6.1822 4.8034Z"/>
                                            </svg>
                                        );
                                    })}
                                </div>
                                <div className="nx-widget-text-actions">
                                    <button type="button" className="nx-widget-text-button" onClick={hide}>
                                        {__('Hide', 'notificationx')}
                                    </button>
                                </div>
                            </>
                        )}

                        { step === 'thanks' && (
                            <div className="review-submitted-box">
                                <h5 ref={headingRef} tabIndex={-1}>{__('Thanks for rating NotificationX!', 'notificationx')}</h5>
                                <p>{__('If you have a minute, an honest review on WordPress.org helps other users decide, whatever your rating.', 'notificationx')}</p>
                                <a href={REVIEW_URL} target="_blank" rel="noopener noreferrer" onClick={storeHidden}>
                                    { __('Write a review on WordPress.org', 'notificationx') }
                                </a>
                                <div className="nx-widget-text-actions">
                                    <button type="button" className="nx-widget-text-button" onClick={() => setStep('feedback')}>
                                        {__('Send private feedback instead', 'notificationx')}
                                    </button>
                                    <button type="button" className="nx-widget-text-button" onClick={hide}>
                                        {__('Hide', 'notificationx')}
                                    </button>
                                </div>
                            </div>
                        )}

                        { step === 'feedback' && (
                            <div className="nx-widget-review-box">
                                <h4>{__('Private feedback', 'notificationx')}</h4>
                                <div className="review-box">
                                    <label htmlFor="nx-review-box-desc">{__('Your feedback', 'notificationx')}<span>*</span></label>
                                    <textarea
                                        id="nx-review-box-desc"
                                        ref={feedbackRef}
                                        aria-required="true"
                                        maxLength={5000}
                                        value={message}
                                        onChange={(e) => setMessage(e.target.value)}
                                    ></textarea>
                                    <label htmlFor="nx-review-box-contact">{__('Your email (optional, if you would like a reply)', 'notificationx')}</label>
                                    <input
                                        id="nx-review-box-contact"
                                        ref={contactRef}
                                        type="email"
                                        value={contact}
                                        aria-invalid={contactInvalid}
                                        onChange={(e) => {
                                            setContact(e.target.value);
                                            setContactInvalid(false);
                                        }}
                                    />
                                    { contactInvalid && (
                                        <p className="nx-widget-send-error" role="alert">
                                            {__('Enter a valid email address, or leave it empty.', 'notificationx')}
                                        </p>
                                    )}
                                    <p className="nx-widget-sent-data">
                                        {__('Sent to WPDeveloper by email: your rating, this message, the email above if you enter one, and your WordPress and NotificationX versions. Nothing else.', 'notificationx')}
                                    </p>
                                    { failed && (
                                        <p className="nx-widget-send-error" role="alert">
                                            {__('The feedback could not be sent. Please try again.', 'notificationx')}
                                        </p>
                                    )}
                                </div>
                                <button type="button" disabled={ !message.trim() || sending } onClick={sendFeedback}>
                                    {__('Send feedback', 'notificationx')}
                                </button>
                                <div className="nx-widget-text-actions">
                                    <button type="button" className="nx-widget-text-button" onClick={() => setStep('thanks')}>
                                        {__('Back', 'notificationx')}
                                    </button>
                                </div>
                            </div>
                        )}

                        { step === 'sent' && (
                            <div className="review-submitted-box">
                                <h5 ref={headingRef} tabIndex={-1}>{__('Thank you!', 'notificationx')}</h5>
                                <p>{__('Your feedback was sent to WPDeveloper.', 'notificationx')}</p>
                            </div>
                        )}
                    </div>
                </div>
            }
            <div className="nx-widget-initiate-chat">
                <svg xmlns="http://www.w3.org/2000/svg" width="32" height="33" viewBox="0 0 32 33" fill="none">
                    <rect y="0.298462" width="32" height="32" rx="5.33333" fill="url(#paint0_linear_4156_3185)"/>
                    <g clipPath="url(#clip0_4156_3185)">
                        <path d="M24.9995 19.4801C24.9995 17.2465 23.7181 15.253 21.799 14.2833C21.7393 18.5661 18.2671 22.0383 13.9844 22.0979C14.9541 24.0171 16.9475 25.2985 19.1812 25.2985C20.2285 25.2985 21.2469 25.0196 22.1417 24.4896L24.9741 25.2731L24.1907 22.4407C24.7206 21.5458 24.9995 20.5274 24.9995 19.4801Z" fill="white"/>
                        <path d="M20.7461 14.1715C20.7461 10.3816 17.6629 7.29846 13.873 7.29846C10.0832 7.29846 7 10.3816 7 14.1715C7 15.4066 7.32877 16.6092 7.95306 17.665L7.02527 21.0191L10.3795 20.0915C11.4353 20.7158 12.6379 21.0446 13.873 21.0446C17.6629 21.0446 20.7461 17.9614 20.7461 14.1715ZM12.8184 12.5719H11.7637C11.7637 11.4087 12.7099 10.4625 13.873 10.4625C15.0362 10.4625 15.9824 11.4087 15.9824 12.5719C15.9824 13.1623 15.7325 13.7297 15.2965 14.1285L14.4004 14.9487V15.7711H13.3457V14.4842L14.5844 13.3504C14.8058 13.1479 14.9277 12.8714 14.9277 12.5719C14.9277 11.9903 14.4546 11.5172 13.873 11.5172C13.2915 11.5172 12.8184 11.9903 12.8184 12.5719ZM13.3457 16.8258H14.4004V17.8805H13.3457V16.8258Z" fill="white"/>
                    </g>
                    <defs>
                        <linearGradient id="paint0_linear_4156_3185" x1="16" y1="0.298462" x2="16" y2="32.2985" gradientUnits="userSpaceOnUse">
                            <stop offset="0.436632" stopColor="#6141FD"/>
                            <stop offset="1" stopColor="#9A86FC"/>
                        </linearGradient>
                        <clipPath id="clip0_4156_3185">
                            <rect width="18" height="18" fill="white" transform="translate(7 7.29846)"/>
                        </clipPath>
                    </defs>
                </svg>
                <h5>{__('Need help? We\'re here', 'notificationx')}</h5>
                <p>{__('Ready to assist you every step of the way', 'notificationx')}</p>
                <a href="https://notificationx.com/support/?support=chat" target="_blank">{__('Let\'s Chat', 'notificationx')}</a>
            </div>
        </div>
    );
};

export default RatingWidget;