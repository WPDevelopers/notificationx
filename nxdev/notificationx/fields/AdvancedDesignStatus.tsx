import React, { useEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { __ } from '@wordpress/i18n';
import { useBuilderContext } from 'quickbuilder';

/**
 * Top of Advanced Design once a theme is picked (field
 * `advance_design_status`). There is no toggle there: the options show
 * (GlobalFields::advanced_design_rule()) and Advanced Design (`advance_edit`)
 * turns on with the first change the owner makes in them. Until then the
 * notification keeps the look of its theme: turning `advance_edit` on by
 * itself would apply the option defaults (white background, black text).
 *
 * The field shows nothing in its own row. Once Advanced Design is on, a
 * "Use theme design" button sits on the right of the section title: it turns
 * Advanced Design off and puts every option back to the theme's value (the
 * selected theme's trigger default, else the field default).
 */

const SECTION_ID = 'advance_design_section';
// The status field and the toggle itself are not design options.
const IGNORED = ['advance_design_status', 'advance_edit'];
// A change counts as the owner's only right after they used the section.
const INTERACTION_WINDOW = 4000;

type Collected = { defaults: { [name: string]: any }; themeTriggers: { [theme: string]: any } };

// Every option in the Advanced Design section with its field default, and
// the `themes` field's trigger map (theme => ["@field:value", ...]).
const collect = (node: any, inSection = false, out: Collected = { defaults: {}, themeTriggers: {} }, depth = 0): Collected => {
    if (!node || typeof node !== 'object' || depth > 14) {
        return out;
    }
    if (Array.isArray(node)) {
        node.forEach((child) => collect(child, inSection, out, depth + 1));
        return out;
    }
    const here = inSection || node.name === SECTION_ID;
    if (here && node.name && node.type && node.type !== 'section' && !IGNORED.includes(node.name)) {
        if (!(node.name in out.defaults)) {
            out.defaults[node.name] = node.default;
        }
    }
    if (node.name === 'themes' && node.trigger?.defaults && typeof node.trigger.defaults === 'object') {
        out.themeTriggers = node.trigger.defaults;
    }
    const children = node.fields || node.tabs || (depth === 0 ? node : null);
    if (children && typeof children === 'object') {
        Object.values(children).forEach((child) => collect(child, here, out, depth + 1));
    }
    return out;
};

// "@bg_color:#fff" => ['bg_color', '#fff'], for the options of the section.
const parseTrigger = (entry: any): [string, any] | null => {
    if (typeof entry !== 'string' || entry.charAt(0) !== '@') {
        return null;
    }
    const at = entry.indexOf(':');
    if (at < 2) {
        return null;
    }
    const key = entry.slice(1, at);
    const raw = entry.slice(at + 1);
    const value = raw === 'true' ? true : raw === 'false' ? false : raw;
    return [key, value];
};

const same = (a: any, b: any) => {
    if (a === b) {
        return true;
    }
    try {
        return JSON.stringify(a) === JSON.stringify(b);
    } catch (e) {
        return false;
    }
};

const AdvancedDesignStatus = () => {
    const builderContext = useBuilderContext();
    const values = builderContext?.values || {};
    const enabled = Boolean(values.advance_edit);
    const tabs = builderContext?.tabs;
    const collected = useMemo(() => collect(tabs), [tabs]);
    const names = useMemo(() => Object.keys(collected.defaults), [collected]);
    const [titleHost, setTitleHost] = useState<HTMLElement | null>(null);

    const snapshot = useRef<{ [key: string]: any } | null>(null);
    const lastInteraction = useRef(0);

    const takeSnapshot = (from: any) => {
        const next: { [key: string]: any } = {};
        names.forEach((name) => {
            next[name] = from?.[name];
        });
        snapshot.current = next;
    };

    // Remember when the owner last used the Advanced Design section.
    useEffect(() => {
        const mark = (event: Event) => {
            const target = event.target as Element | null;
            if (target?.closest?.(`#${SECTION_ID}, .components-popover, .wprf-colorpicker-wrap`)) {
                lastInteraction.current = Date.now();
            }
        };
        const events = ['pointerdown', 'keydown', 'input', 'change', 'paste'];
        events.forEach((name) => document.addEventListener(name, mark, true));
        return () => events.forEach((name) => document.removeEventListener(name, mark, true));
    }, []);

    // A change the owner made in the section turns Advanced Design on. Any
    // other change (a theme filling in its defaults) only moves the snapshot.
    useEffect(() => {
        if (!snapshot.current) {
            takeSnapshot(values);
            return;
        }
        const changed = names.some((name) => !same(snapshot.current?.[name], values?.[name]));
        if (!changed) {
            return;
        }
        if (!enabled && Date.now() - lastInteraction.current < INTERACTION_WINDOW) {
            builderContext?.setFieldValue?.('advance_edit', true);
        }
        takeSnapshot(values);
    }, [values, names]);

    // A slot on the right of the section title for the button.
    useEffect(() => {
        const title = document.querySelector(`#${SECTION_ID} > .wprf-section-title`);
        if (!title) {
            return;
        }
        const host = document.createElement('div');
        host.className = 'nx-advanced-status';
        title.appendChild(host);
        title.classList.add('has-advanced-status');
        setTitleHost(host);
        return () => {
            title.classList.remove('has-advanced-status');
            host.remove();
            setTitleHost(null);
        };
    }, []);

    const resetToTheme = () => {
        // The click was in the section: it must not count as a design change.
        lastInteraction.current = 0;
        const theme = values?.themes;
        const fromTheme: { [key: string]: any } = {};
        const triggers = theme ? collected.themeTriggers?.[theme] : null;
        if (triggers && typeof triggers === 'object') {
            Object.values(triggers).forEach((entry) => {
                const parsed = parseTrigger(entry);
                if (parsed && parsed[0] in collected.defaults) {
                    fromTheme[parsed[0]] = parsed[1];
                }
            });
        }
        const next: { [key: string]: any } = {};
        names.forEach((name) => {
            next[name] = name in fromTheme ? fromTheme[name] : collected.defaults[name];
            if (!same(values?.[name], next[name])) {
                builderContext?.setFieldValue?.(name, next[name]);
            }
        });
        builderContext?.setFieldValue?.('advance_edit', false);
        snapshot.current = next;
    };

    if (!enabled || !titleHost) {
        return null;
    }

    return createPortal(
        <button type="button" className="nx-advanced-status__reset" onClick={resetToTheme}>
            {__('Use theme design', 'notificationx')}
        </button>,
        titleHost
    );
};

export default AdvancedDesignStatus;
