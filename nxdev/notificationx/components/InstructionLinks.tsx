import React, { useMemo } from 'react';
import { __ } from '@wordpress/i18n';
import { useBuilderContext } from 'quickbuilder';

type Kind = 'docs' | 'video' | 'blog' | 'plugin' | 'integration' | 'link';
type Resource = { href: string; name: string; desc: string };
type Group = { kind: Kind; links: Resource[] };
// introHtml: the guide's first paragraph, its links as plain text (they are
// listed below, so no URL shows twice)
type Parsed = { introHtml: string; groups: Group[] };

const KIND_ORDER: Kind[] = ['docs', 'video', 'plugin', 'integration', 'blog', 'link'];
// Links shown per group; the footer bar has the whole guide.
const MAX_PER_GROUP = 4;

// Link texts that only name the kind ("documentation", "tutorial"). Such
// links are named from their URL instead.
const GENERIC_TEXT = /^(the )?(documentation|docs?|tutorials?|video( tutorial)?|watch( the)? video( tutorial)?|guides?|step[- ]by[- ]step guides?|here|click here|learn more)$/i;

const parseUrl = (href: string): URL | null => {
    try {
        return new URL(href, window.location.href);
    } catch (e) {
        return null;
    }
};

const kindOf = (url: URL): Kind => {
    const host = url.hostname.replace(/^www\./, '');
    const path = url.pathname;
    if (/(^|\.)youtube\.com$|^youtu\.be$/.test(host)) {
        return 'video';
    }
    if (host === 'wordpress.org' && path.indexOf('/plugins/') === 0) {
        return 'plugin';
    }
    if (host === 'notificationx.com') {
        if (/^\/docs(-category)?\//.test(path)) {
            return 'docs';
        }
        if (path.indexOf('/blog/') === 0) {
            return 'blog';
        }
        if (path.indexOf('/integrations/') === 0) {
            return 'integration';
        }
    }
    if (host === 'wpdeveloper.com') {
        return 'blog';
    }
    return 'link';
};

// Same page whatever the protocol, "www.", trailing slash, #hash or utm_*.
const keyOf = (url: URL): string => {
    const params = new URLSearchParams(url.search);
    Array.from(params.keys()).forEach((key) => {
        if (/^utm_/i.test(key)) {
            params.delete(key);
        }
    });
    const query = params.toString();
    return url.hostname.replace(/^www\./, '').toLowerCase() + url.pathname.replace(/\/+$/, '') + (query ? `?${query}` : '');
};

const capitalize = (text: string) => text.charAt(0).toUpperCase() + text.slice(1);

// Product and brand names as they are written
const PROPER_WORDS: Record<string, string> = {
    ai: 'AI', api: 'API', ccpa: 'CCPA', css: 'CSS', edd: 'EDD', gdpr: 'GDPR', lms: 'LMS', seo: 'SEO', ui: 'UI', url: 'URL', wp: 'WP',
    convertkit: 'ConvertKit', elementor: 'Elementor', envato: 'Envato', freemius: 'Freemius', gutenberg: 'Gutenberg',
    learndash: 'LearnDash', learnpress: 'LearnPress', mailchimp: 'MailChimp', notificationx: 'NotificationX',
    woocommerce: 'WooCommerce', wordpress: 'WordPress', youtube: 'YouTube', zapier: 'Zapier',
};

const properCase = (text: string): string =>
    text.replace(/[A-Za-z]+/g, (word) => PROPER_WORDS[word.toLowerCase()] || word);

// "how-to-design-a-notification-bar-with-ai" -> "How to design a notification bar with AI"
const nameFromUrl = (url: URL): string => {
    const slug = url.pathname.split('/').filter(Boolean).pop() || '';
    return capitalize(properCase(decodeURIComponent(slug).replace(/[-_]+/g, ' ').trim()));
};

// Card names for links whose text in the guide is a word of a sentence
// ("...using both Elementor and Gutenberg"), keyed by keyOf().
const linkNames = (): Record<string, string> => ({
    'notificationx.com/docs/notification-bar': __('Configure Notification Bar in NotificationX', 'notificationx'),
    'notificationx.com/docs/configure-a-notification-bar-in-gutenberg': __('Configure A Notification Bar with Gutenberg', 'notificationx'),
    'notificationx.com/docs/notification-bar-with-elementor': __('Configure Notification Bar with Elementor', 'notificationx'),
    'notificationx.com/docs/how-to-design-a-notification-bar-with-ai': __('Configure Notification Bar with AI', 'notificationx'),
});

const parse = (html: string): Parsed => {
    const empty = { introHtml: '', groups: [] };
    if (!html || typeof window === 'undefined' || !window.DOMParser) {
        return empty;
    }
    try {
        const doc = new window.DOMParser().parseFromString(`<div>${html}</div>`, 'text/html');

        // The guide's first paragraph, as in the footer, with its links
        // turned into text (keeps <strong>)
        let introHtml = '';
        const first = doc.querySelector('p');
        if (first && (first.textContent || '').trim()) {
            const intro = first.cloneNode(true) as HTMLElement;
            intro.querySelectorAll('a').forEach((a) => {
                a.replaceWith(doc.createTextNode(a.textContent || ''));
            });
            introHtml = intro.innerHTML.trim();
        }

        const names = linkNames();
        const seen: Record<string, boolean> = {};
        const byKind: Partial<Record<Kind, Resource[]>> = {};
        doc.querySelectorAll('a[href]').forEach((a) => {
            const href = a.getAttribute('href') || '';
            const url = /^https?:\/\//i.test(href) ? parseUrl(href) : null;
            if (!url) {
                return;
            }
            const key = keyOf(url);
            if (seen[key]) {
                return;
            }
            seen[key] = true;
            const kind = kindOf(url);
            const text = (a.textContent || '').replace(/\s+/g, ' ').trim();
            let name = names[key] || (text && !GENERIC_TEXT.test(text) ? capitalize(properCase(text)) : '');
            if (!name) {
                name = kind === 'video' ? __('Watch on YouTube', 'notificationx') : nameFromUrl(url);
            }
            // "<a>WP Consent API</a> - Centralize cookie handling..." keeps
            // its description, as in the footer.
            let after = '';
            for (let next = a.nextSibling; next; next = next.nextSibling) {
                after += next.textContent || '';
            }
            const match = after.replace(/\s+/g, ' ').match(/^\s*[-–—:]\s*(.+)$/);
            (byKind[kind] = byKind[kind] || []).push({ href, name: name || href, desc: match ? match[1].trim() : '' });
        });

        const groups = KIND_ORDER
            .filter((kind) => byKind[kind]?.length)
            .map((kind) => ({ kind, links: byKind[kind] as Resource[] }));
        return { introHtml, groups };
    } catch (e) {
        return empty;
    }
};

const titleOf = (kind: Kind): string => {
    switch (kind) {
        case 'docs':
            return __('Documentation', 'notificationx');
        case 'video':
            return __('Video Tutorial', 'notificationx');
        case 'blog':
            return __('Recommended Blog', 'notificationx');
        case 'plugin':
            return __('Recommended Plugin', 'notificationx');
        case 'integration':
            return __('Integration', 'notificationx');
        default:
            return __('More Resources', 'notificationx');
    }
};

// The last word and the arrow (CSS ::after) never split across lines.
const LinkName = ({ name }: { name: string }) => {
    const cut = name.lastIndexOf(' ');
    return (
        <span>
            {cut > 0 ? name.slice(0, cut + 1) : ''}
            <span className="nx-resources-group__last">{cut > 0 ? name.slice(cut + 1) : name}</span>
        </span>
    );
};

const Icon = ({ kind }: { kind: Kind }) => {
    const paths: Record<Kind, React.ReactNode> = {
        docs: (
            <>
                <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V3H6.5A2.5 2.5 0 0 0 4 5.5z" />
                <path d="M4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5M9 7h7M9 11h5" />
            </>
        ),
        video: (
            <>
                <circle cx="12" cy="12" r="9" />
                <path d="m10 8.5 5.5 3.5-5.5 3.5z" />
            </>
        ),
        blog: (
            <>
                <path d="M15 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                <path d="M15 3v5h5M8 13h8M8 17h5" />
            </>
        ),
        plugin: (
            <>
                <path d="M12 22v-5M9 8V2M15 8V2" />
                <path d="M18 8v5a4 4 0 0 1-4 4h-4a4 4 0 0 1-4-4V8z" />
            </>
        ),
        integration: (
            <path d="M19.4 13a2 2 0 0 0 0-2H18V7a1 1 0 0 0-1-1h-4V4.6a2 2 0 0 0-2 0V6H7a1 1 0 0 0-1 1v4h1.4a2 2 0 0 1 0 4H6v4a1 1 0 0 0 1 1h4v-1.4a2 2 0 0 1 4 0V20h2a1 1 0 0 0 1-1v-6z" />
        ),
        link: (
            <>
                <path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7" />
                <path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7" />
            </>
        ),
    };
    return (
        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false">
            {paths[kind]}
        </svg>
    );
};

/**
 * Sidebar card for the selected type and source, styled like the footer
 * bar's guide (Instructions.tsx): the guide's first paragraph, then a compact
 * section per kind of link (docs, video, plugin, integration, blog): an icon
 * and label, and one box with its links. No URL is listed twice.
 */
const InstructionLinks = () => {
    const builderContext = useBuilderContext();
    const type = builderContext?.values?.type;
    const source = builderContext?.values?.source;
    const raw = builderContext?.instructions?.[type]?.[source];
    const { introHtml, groups } = useMemo(() => parse(raw), [raw]);

    if (!raw) {
        // null, not undefined: React 17 (core React before WP 6.2) throws on undefined.
        return null;
    }

    return (
        <div className="sidebar-widget nx-widget nx-resources-widget">
            <div className="nx-widget-title">
                <h4>{__('NotificationX Instructions', 'notificationx')}</h4>
            </div>
            <div className="nx-widget-content">
                <div className="nx-resources-body">
                    {introHtml && <p className="nxins-text" dangerouslySetInnerHTML={{ __html: introHtml }}></p>}
                    {groups.map(({ kind, links }) => (
                        <div key={kind} className={`nx-resources-group nx-resources-group--${kind}`}>
                            <p className="nxins-heading">
                                <span className="nx-resources-group__icon"><Icon kind={kind} /></span>
                                <strong>{titleOf(kind)}</strong>
                            </p>
                            <ul className="nx-resources-group__links">
                                {links.slice(0, MAX_PER_GROUP).map((link) => (
                                    <li key={link.href}>
                                        <a href={link.href} target="_blank" rel="noopener noreferrer">
                                            <LinkName name={link.name} />
                                        </a>
                                        {link.desc && <span className="nx-resources-group__desc">{link.desc}</span>}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ))}
                </div>
            </div>
        </div>
    );
};

export default InstructionLinks;
