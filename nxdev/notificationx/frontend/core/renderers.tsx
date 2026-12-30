import React, { useEffect, useState } from "react";
import { releaseBarReserve } from "./barReserve";

/**
 * The components of the types that draw themselves, each in its own file.
 *
 * frontend.js holds what every page needs plus the cards. The bar, the popup,
 * the cookie notice and Exit Intent are downloaded only on a page that shows
 * one. The files are emitted as assets/public/js/frontend-{type}.js (see
 * webpack.frontend.config.js) and load from the directory frontend.js is in,
 * or from the localized asset URL (setChunkPath() in ../index.tsx).
 */
const loaders = {
    notification_bar: () => import(/* webpackChunkName: "js/frontend-bar" */ "./Pressbar"),
    popup: () => import(/* webpackChunkName: "js/frontend-popup" */ "./Popup"),
    gdpr: () => import(/* webpackChunkName: "js/frontend-gdpr" */ "./GDPR"),
    exit_intent: () => import(/* webpackChunkName: "js/frontend-exit-intent" */ "./ExitIntentPopup"),
};
export type RendererType = keyof typeof loaders;

/** Group of the localized config and of a `/notice` response => its type. */
const GROUPS: Record<string, RendererType> = {
    pressbar: 'notification_bar',
    gdpr: 'gdpr',
    popup: 'popup',
    exit_intent: 'exit_intent',
};

const loaded: Partial<Record<RendererType, any>> = {};
const pending: Partial<Record<RendererType, Promise<void>>> = {};

/**
 * Download a type's component. Resolves once it can render, or after a second
 * failed try: a file that can't be loaded never holds back the other types,
 * and a later notification of the type tries again.
 */
export const loadRenderer = (type: RendererType): Promise<void> => {
    if (loaded[type]) {
        return Promise.resolve();
    }
    if (!pending[type]) {
        const load = () => loaders[type]().then((module) => { loaded[type] = module.default; });
        pending[type] = load().catch(load).catch(() => {
            console.error(`NotificationX: couldn't load the ${type} script.`);
            if (type === 'notification_bar') {
                releaseBarReserve();
            }
        }).then(() => { delete pending[type]; });
    }
    return pending[type];
};

const hasItems = (items: any): boolean => !!items && typeof items === 'object' && Object.keys(items).length > 0;

/**
 * The types with their own component in a runtime config (IDs per group) or a
 * `/notice` response (`{ post }` per ID). A shortcode or an add-on's group can
 * hold any type, so the posts are checked too.
 */
export const rendererTypes = (groups: any): RendererType[] => {
    const types = new Set<RendererType>();
    if (groups && typeof groups === 'object') {
        Object.keys(groups).forEach((group) => {
            if (!hasItems(groups[group])) {
                return;
            }
            if (GROUPS.hasOwnProperty(group)) {
                types.add(GROUPS[group]);
            }
            Object.keys(groups[group]).forEach((key) => {
                const type = groups[group][key]?.post?.type;
                if (typeof type === 'string' && loaders.hasOwnProperty(type)) {
                    types.add(type as RendererType);
                }
            });
        });
    }
    return Array.from(types);
};

/** Longest wait in ms: a file that hangs must not hold back the other types. */
export const RENDERER_TIMEOUT = 3000;

/**
 * Download the components a config or a `/notice` response needs. Resolves
 * when they are there, or after `timeout`; <TypeRenderer> draws a later one.
 */
export const loadRenderers = (groups: any, timeout = RENDERER_TIMEOUT): Promise<void> => {
    const types = rendererTypes(groups);
    if (!types.length) {
        return Promise.resolve();
    }
    return new Promise((resolve) => {
        const timer = setTimeout(resolve, timeout);
        Promise.all(types.map(loadRenderer)).then(() => {
            clearTimeout(timer);
            resolve();
        });
    });
};

/**
 * Renders a type's component. useNotificationX() has loaded it before the
 * first notification is dispatched, so it renders at once; the builder preview
 * dispatches straight away and gets it as soon as the file is there.
 */
export const TypeRenderer = ({ type, ...props }: { type: RendererType, [key: string]: any }) => {
    const [, ready] = useState(!!loaded[type]);
    useEffect(() => {
        let mounted = true;
        if (!loaded[type]) {
            loadRenderer(type).then(() => mounted && ready(true));
        }
        return () => { mounted = false; };
    }, [type]);
    const Component = loaded[type];
    return Component ? <Component {...props} /> : null;
};
