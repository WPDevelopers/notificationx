import React, { useEffect, useMemo, useRef, useState } from 'react'
import { __ } from '@wordpress/i18n';
import { useBuilderContext } from 'quickbuilder';

// An emoji (with optional variation selector or ZWJ sequence) at the start of
// a line. Built inside the try below, so a browser without Unicode property
// escapes skips the structuring instead of failing.
const LEADING_EMOJI_SOURCE = '^\\s*((?:\\p{Extended_Pictographic}|\\p{Regional_Indicator})(?:\\uFE0F|\\u200D\\p{Extended_Pictographic})*)\\s*';

/**
 * The instructions come from each extension's doc() as plain paragraphs.
 * Tag them so the bar can show them as an intro, section headings
 * ("Recommended Blog:") and link rows (lines that start with an emoji).
 * The text and links are left as they are.
 */
type Structured = { html: string; summary: string };

const structureInstruction = (html: string): Structured => {
    if (!html || typeof window === 'undefined' || !window.DOMParser) {
        return { html, summary: '' };
    }
    try {
        const LEADING_EMOJI = new RegExp(LEADING_EMOJI_SOURCE, 'u');
        const doc = new window.DOMParser().parseFromString(`<div>${html}</div>`, 'text/html');
        const root = doc.body.firstElementChild as HTMLElement;
        if (!root) {
            return { html, summary: '' };
        }
        root.querySelectorAll('p').forEach((p) => {
            const text = (p.textContent || '').trim();
            if (!text) {
                p.classList.add('nxins-empty');
                return;
            }
            // <p><strong>Recommended Blog:</strong></p>
            const only = p.children.length === 1 ? p.children[0] : null;
            if (only && /^(STRONG|B)$/.test(only.tagName) && (only.textContent || '').trim() === text) {
                p.classList.add('nxins-heading');
                only.textContent = text.replace(/\s*:\s*$/, '');
                return;
            }
            const match = text.match(LEADING_EMOJI);
            if (match) {
                // Move the emoji into its own badge and keep the rest as is.
                const walker = doc.createTreeWalker(p, NodeFilter.SHOW_TEXT);
                let node = walker.nextNode();
                while (node && !(node.textContent || '').trim()) {
                    node = walker.nextNode();
                }
                if (node) {
                    node.textContent = (node.textContent || '').replace(LEADING_EMOJI, '');
                    const icon = doc.createElement('span');
                    icon.className = 'nxins-item__icon';
                    icon.setAttribute('aria-hidden', 'true');
                    icon.textContent = match[1];
                    const body = doc.createElement('span');
                    body.className = 'nxins-item__text';
                    while (p.firstChild) {
                        body.appendChild(p.firstChild);
                    }
                    p.appendChild(icon);
                    p.appendChild(body);
                    p.classList.add('nxins-item');
                    return;
                }
            }
            p.classList.add('nxins-text');
        });
        // Two groups for the open bar: the intro and its notes, then the
        // "Recommended ..." sections from the first heading on.
        const firstHeading = root.querySelector(':scope > p.nxins-heading');
        if (firstHeading && firstHeading.previousElementSibling) {
            const main = doc.createElement('div');
            main.className = 'nxins-col nxins-col--main';
            const links = doc.createElement('div');
            links.className = 'nxins-col nxins-col--links';
            let target = main;
            Array.from(root.childNodes).forEach((node) => {
                if (node === firstHeading) {
                    target = links;
                }
                target.appendChild(node);
            });
            root.appendChild(main);
            root.appendChild(links);
            root.classList.add('nxins-cols');
        }
        // First line of the intro, for the collapsed bar
        const intro = root.querySelector('p.nxins-text') || root.querySelector('p');
        const summary = (intro?.textContent || '').replace(/\s+/g, ' ').trim();
        return { html: root.outerHTML, summary };
    } catch (e) {
        return { html, summary: '' };
    }
};

const STORAGE_KEY = 'nx_builder_instructions_open';

const readOpen = (): boolean => {
    try {
        return window.localStorage.getItem(STORAGE_KEY) === '1';
    } catch (e) {
        return false;
    }
};

/**
 * Instructions for the selected type and source, in a bar fixed to the bottom
 * of the Add New / Edit page. Collapsed it shows the title and the first line
 * of the guide; open it shows the whole guide. The open state is remembered.
 * Rendered at page level (outside the `container` elements, which would
 * otherwise anchor the fixed bar).
 */
const Instructions = () => {
    const builderContext = useBuilderContext();
    const type = builderContext?.values?.type;
    const source = builderContext?.values?.source;
    const raw = builderContext?.instructions?.[type]?.[source];
    const { html, summary } = useMemo(() => structureInstruction(raw), [raw]);
    const [open, setOpen] = useState<boolean>(readOpen);

    useEffect(() => {
        try {
            window.localStorage.setItem(STORAGE_KEY, open ? '1' : '0');
        } catch (e) {
            // Storage unavailable: the bar just starts collapsed next time.
        }
    }, [open]);

    useEffect(() => {
        if (!open) {
            return;
        }
        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setOpen(false);
            }
        };
        document.addEventListener('keydown', onKey);
        return () => document.removeEventListener('keydown', onKey);
    }, [open]);

    // Line the bar's content up with the page (its edges depend on the
    // WordPress menu and the page's own margins).
    const barRef = useRef<HTMLDivElement>(null);
    const [inset, setInset] = useState<{ left: number; right: number } | null>(null);
    useEffect(() => {
        const bar = barRef.current;
        const page = bar?.closest('.nx-builder-page') as HTMLElement | null;
        if (!bar || !page) {
            return;
        }
        const measure = () => {
            const b = bar.getBoundingClientRect();
            const p = page.getBoundingClientRect();
            const left = Math.max(0, Math.round(p.left - b.left));
            const right = Math.max(0, Math.round(b.right - p.right));
            setInset((prev) => (prev && prev.left === left && prev.right === right ? prev : { left, right }));
        };
        measure();
        window.addEventListener('resize', measure);
        let observer: ResizeObserver | null = null;
        if (typeof ResizeObserver !== 'undefined') {
            observer = new ResizeObserver(measure);
            observer.observe(page);
        }
        return () => {
            window.removeEventListener('resize', measure);
            observer?.disconnect();
        };
    }, [html]);

    if (!html) {
        // null, not undefined: React 17 (core React before WP 6.2) throws on undefined.
        return null;
    }

    return (
        <div
            className={`nx-instructions-bar${open ? ' is-open' : ''}`}
            role="region"
            aria-label={__('NotificationX Instructions', 'notificationx')}
            ref={barRef}
        >
            <div
                className="nx-instructions-bar__inner"
                style={inset ? { paddingLeft: inset.left, paddingRight: inset.right } : undefined}
            >
                <button
                    type="button"
                    className="nx-instructions-bar__head"
                    aria-expanded={open}
                    aria-controls="nx-instructions-panel"
                    onClick={() => setOpen(!open)}
                >
                    <span className="nx-instructions-bar__icon" aria-hidden="true"></span>
                    <span className="nx-instructions-bar__title">{__('NotificationX Instructions', 'notificationx')}</span>
                    {summary && !open && <span className="nx-instructions-bar__summary">{summary}</span>}
                    <span className="nx-instructions-bar__toggle">
                        {open ? __('Hide', 'notificationx') : __('Show', 'notificationx')}
                    </span>
                </button>
                <div id="nx-instructions-panel" className="nx-instructions-bar__panel" hidden={!open}>
                    <div className={`nxins-type ${type}`}>
                        <div
                            className={`nxins-type-${type} ${source}`}
                            dangerouslySetInnerHTML={{ __html: html }}>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    )
}

export default Instructions;
