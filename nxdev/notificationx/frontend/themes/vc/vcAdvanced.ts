/**
 * Advanced Design on the Verified Cards (vc-*).
 *
 * The card keeps its own layout, so the settings do not go inline on the
 * parts. Notification.tsx puts the `nx-vc-adv` class and these custom
 * properties on the root, and the vc SCSS (free's and an add-on's) reads them
 * with the design's own value as the fallback. Without Advanced Design
 * nothing is added and every card looks as designed.
 *
 *  --nx-vc-bg  background            --nx-vc-f1  row 1: the name or headline
 *  --nx-vc-fg  text colour           --nx-vc-f2  row 2: the main text
 *  --nx-vc-bd  border                --nx-vc-f3  row 3: the time, small text
 *  --nx-vc-bw  border width          --nx-vc-ir  custom image radius (Pro)
 *
 * The image shape is Image.js's `image-<shape>` class and the position is the
 * root's `img-position-<side>` class.
 */
const px = (value): string | undefined => {
    const size = parseFloat(value);
    return size > 0 ? `${size}px` : undefined;
};

export const vcAdvancedStyle = (config): Record<string, string> => {
    const style: Record<string, string> = {};
    if (!config?.advance_edit) {
        return style;
    }
    const set = (name: string, value?: string) => {
        if (value) style[name] = value;
    };
    set("--nx-vc-bg", config.bg_color);
    set("--nx-vc-fg", config.text_color);
    set("--nx-vc-f1", px(config.first_font_size));
    set("--nx-vc-f2", px(config.second_font_size));
    set("--nx-vc-f3", px(config.third_font_size));
    const width = +config.border ? px(config.border_size) : undefined;
    if (width) {
        set("--nx-vc-bw", width);
        set("--nx-vc-bd", `${width} ${config.border_style || "solid"} ${config.border_color || "currentColor"}`);
    }
    if (config.image_shape === "custom" && config.custom_image_shape) {
        const radius = String(config.custom_image_shape).trim();
        set("--nx-vc-ir", /^[\d.]+$/.test(radius) ? `${radius}px` : radius);
    }
    return style;
};

export default vcAdvancedStyle;
