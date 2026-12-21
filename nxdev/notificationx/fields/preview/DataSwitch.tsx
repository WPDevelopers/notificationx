import React from "react";
import { __ } from "@wordpress/i18n";
import { ToolbarSize } from "./size";

export type PreviewDataMode = "sample" | "real";

/**
 * What the preview page says about the entries it shows
 * (Preview::preview_entries(), `notificationXArr[0].nxPreviewData`).
 */
export type PreviewDataInfo = {
    mode: PreviewDataMode;
    fallback: boolean;
};

/**
 * Whether "My data" applies, as Preview::supports_real_data() decides: a type
 * whose entries are stored (`real_data_types`), and not an inline source or a
 * source that keeps the sample (`real_data_sample_sources`).
 */
export const supportsRealData = (values: any, types: unknown, sampleSources?: unknown): boolean => {
    const source = typeof values?.source === "string" ? values.source : "";
    return Array.isArray(types)
        && !!values?.type
        && types.indexOf(values.type) !== -1
        && "" !== source
        && !/_inline$/.test(source)
        && !(Array.isArray(sampleSources) && sampleSources.indexOf(source) !== -1);
};

/** A saved notification has an id; its entries are read by that id. */
export const isSaved = (values: any): boolean => Number(values?.nx_id) > 0;

/**
 * The data the request asks for: "real" only when it applies and the
 * notification is saved; the sample otherwise, as before.
 */
export const requestedMode = (mode: PreviewDataMode, values: any, types: unknown, sampleSources?: unknown): PreviewDataMode =>
    "real" === mode && supportsRealData(values, types, sampleSources) && isSaved(values) ? "real" : "sample";

/**
 * What the preview frame reports, or null (another origin, not loaded yet,
 * an older page).
 */
export const readFrameInfo = (iframe: HTMLIFrameElement | null): PreviewDataInfo | null => {
    try {
        const info = (iframe?.contentWindow as any)?.notificationXArr?.[0]?.nxPreviewData;
        if (info && ("real" === info.mode || "sample" === info.mode)) {
            return { mode: info.mode, fallback: !!info.fallback };
        }
    } catch (e) {
        // A frame on another origin can't be read.
    }
    return null;
};

type DataSwitchProps = {
    mode: PreviewDataMode;
    saved: boolean;
    size: ToolbarSize;
    onChange: (mode: PreviewDataMode) => void;
};

/**
 * "Data: Sample | My data" on the left of the Preview's top bar.
 */
const DataSwitch = ({ mode, saved, size, onChange }: DataSwitchProps) => {
    const real = "real" === mode && saved;
    return (
        <div
            className={`nx-preview-data${"compact" === size ? " nx-preview-data-compact" : ""}`}
            role="group"
            aria-label={__("Preview data", "notificationx")}
        >
            {"compact" !== size && <span className="nx-preview-data-label">{__("Data:", "notificationx")}</span>}
            <button
                type="button"
                className={`nx-preview-data-option${!real ? " active" : ""}`}
                aria-pressed={!real}
                onClick={() => onChange("sample")}
            >
                {__("Sample", "notificationx")}
            </button>
            {/* A disabled button shows no tooltip in every browser: the hint is on its wrapper. */}
            <span title={saved ? undefined : __("Save the notification to preview its own data.", "notificationx")}>
                <button
                    type="button"
                    className={`nx-preview-data-option${real ? " active" : ""}`}
                    aria-pressed={real}
                    disabled={!saved}
                    onClick={() => onChange("real")}
                >
                    {__("My data", "notificationx")}
                </button>
            </span>
        </div>
    );
};

export default DataSwitch;
