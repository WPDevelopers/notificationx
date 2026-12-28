import React, { useEffect, useMemo, useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { useBuilderContext } from 'quickbuilder';

/**
 * Design tab › Themes: after a theme is picked, fold the theme grid into a
 * one-line "Selected theme" bar with a "Change theme" button, so Advanced
 * Design sits right below instead of under a long grid. The chosen theme
 * itself shows in the sidebar Preview (with its device switcher).
 *
 * - Collapses after the user clicks a theme in the grid, never on a theme the
 *   builder sets by itself (type/source defaults, triggers).
 * - A saved notification opens collapsed.
 * - Changing the type or source opens the grid again.
 *
 * The grid fields stay mounted (only hidden with CSS), so values, rules and
 * triggers are untouched.
 */

// Theme tabs that show the plain radio-card grids this summary stands in for.
const GRID_TABS = ['for_desktop', 'for_mobile'];
// Types whose Design tab has no standard theme grid.
const EXCLUDED_TYPES = ['gdpr', 'exit_intent'];
const COLLAPSED_CLASS = 'nx-themes-collapsed';
// State classes, set on <body>: React rewrites the className of the builder's
// own elements on re-render. The flow is on (this field is shown), a theme is
// being chosen (hides Advanced Design), a theme is picked (folds the grid and
// hides the Advanced Design toggles).
const FLOW_CLASS = 'nx-theme-flow';
const CHOOSING_CLASS = 'nx-theme-choosing';
const PICKED_CLASS = 'nx-theme-picked';

type ThemeOption = { value?: string; icon?: string; is_pro?: boolean };

// Finds the options of the radio-card field `name` anywhere in the builder tabs.
const findOptions = (node: any, name: string, depth = 0): ThemeOption[] | null => {
    if (!node || typeof node !== 'object' || depth > 12) {
        return null;
    }
    if (node.name === name && node.type === 'radio-card' && node.options) {
        return Object.values(node.options) as ThemeOption[];
    }
    const children = Array.isArray(node) ? node : Object.values(node.fields || node.tabs || (depth === 0 ? node : {}));
    for (const child of children) {
        const found = findOptions(child, name, depth + 1);
        if (found) {
            return found;
        }
    }
    return null;
};

const GridIcon = () => (
    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        <rect x="3" y="3" width="7" height="7" rx="1.5" />
        <rect x="14" y="3" width="7" height="7" rx="1.5" />
        <rect x="3" y="14" width="7" height="7" rx="1.5" />
        <rect x="14" y="14" width="7" height="7" rx="1.5" />
    </svg>
);

const ThemeSummary = () => {
    const builderContext = useBuilderContext();
    const values = builderContext?.values || {};
    const rootRef = useRef<HTMLDivElement>(null);
    const valuesRef = useRef(values);
    valuesRef.current = values;

    const isSaved = Boolean(values.nx_id);
    const themesTab = values.themes_tab || 'for_desktop';
    const [collapsed, setCollapsed] = useState<boolean>(
        () => isSaved && GRID_TABS.includes(themesTab)
    );

    const supported = values.type && !EXCLUDED_TYPES.includes(values.type);

    // Changing the type or source picks new default themes: show the grid again.
    const firstRun = useRef(true);
    useEffect(() => {
        if (firstRun.current) {
            firstRun.current = false;
            return;
        }
        setCollapsed(false);
    }, [values.type, values.source]);

    // Collapse after a click on a theme in the grid, once the click has
    // actually selected it (a Pro-locked theme leaves the value unchanged).
    useEffect(() => {
        const card = rootRef.current?.closest('.wprf-control-section');
        if (!card || !supported) {
            return;
        }
        let timer: ReturnType<typeof setTimeout>;
        const onClick = (event: Event) => {
            const input = event.target as HTMLInputElement;
            if (!input || input.tagName !== 'INPUT' || input.type !== 'radio') {
                return;
            }
            const field = input.name;
            if (field !== 'themes' && field !== 'responsive_themes') {
                return;
            }
            clearTimeout(timer);
            timer = setTimeout(() => {
                const current = valuesRef.current;
                if (current?.[field] === input.value && GRID_TABS.includes(current?.themes_tab || 'for_desktop')) {
                    setCollapsed(true);
                }
            }, 60);
        };
        card.addEventListener('click', onClick);
        return () => {
            clearTimeout(timer);
            card.removeEventListener('click', onClick);
        };
    }, [supported]);

    const tabs = builderContext?.tabs;
    const desktopOptions = useMemo(() => findOptions(tabs, 'themes'), [tabs]);
    const desktop = desktopOptions?.find((o) => o?.value === values.themes);

    const isCollapsed = Boolean(collapsed && supported && desktop);
    const isChoosing = Boolean(supported && !isCollapsed && GRID_TABS.includes(themesTab));

    // Shows the Advanced Design options without the toggle
    // (GlobalFields::advanced_design_rule()).
    useEffect(() => {
        if (!supported || !builderContext?.setFieldValue) {
            return;
        }
        if (Boolean(valuesRef.current?.theme_summary) !== isCollapsed) {
            builderContext.setFieldValue('theme_summary', isCollapsed);
        }
    }, [isCollapsed, supported, values.theme_summary]);

    useEffect(() => {
        const body = document.body.classList;
        body.toggle(FLOW_CLASS, Boolean(supported));
        body.toggle(CHOOSING_CLASS, isChoosing);
        body.toggle(PICKED_CLASS, isCollapsed);
        body.toggle(COLLAPSED_CLASS, isCollapsed);
    }, [supported, isChoosing, isCollapsed]);

    useEffect(() => () => document.body.classList.remove(FLOW_CLASS, CHOOSING_CLASS, PICKED_CLASS, COLLAPSED_CLASS), []);

    const openGrid = (tab: string) => {
        if (builderContext?.setFieldValue && GRID_TABS.includes(tab)) {
            builderContext.setFieldValue('themes_tab', tab);
        }
        setCollapsed(false);
    };

    return (
        <div ref={rootRef} className="nx-theme-summary" hidden={!isCollapsed}>
            {isCollapsed && (
                <div className="nx-theme-summary__head">
                    <div className="nx-theme-summary__titles">
                        <span className="nx-theme-summary__title">{__('Selected theme', 'notificationx')}</span>
                        <span className="nx-theme-summary__hint">
                            {__('See it in the Preview on the right. Fine-tune it in Advanced Design below.', 'notificationx')}
                        </span>
                    </div>
                    <button type="button" className="nx-theme-summary__change" onClick={() => openGrid(themesTab)}>
                        <GridIcon />
                        {__('Change theme', 'notificationx')}
                    </button>
                </div>
            )}
        </div>
    );
};

export default ThemeSummary;
