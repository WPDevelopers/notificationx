# PressBar Extension (`modules_bar`)

> The built-in Notification Bar integration. Unlike most other Extensions, PressBar is
> not a third-party data-source connector — it is a config-only Extension whose
> "data" is the bar's own saved content, optionally designed with the **Elementor**
> page builder or the **Gutenberg** block editor.

## At a glance

| | |
|---|---|
| **Integration** | `PressBar` (Notification Bar) |
| **Directory** | [`includes/Extensions/PressBar/`](../../includes/Extensions/PressBar/) |
| **Module key(s) (`$module`)** | `modules_bar` |
| **Feeds Types** | `notification_bar` |
| **Extension classes** | `PressBar.php` → `(notification_bar, press_bar)` |
| **Depends on** | Nothing required. Optionally detects **Elementor** (`\Elementor\Plugin` class) for page-builder design, and **Essential Blocks** (`essential-blocks/essential-blocks.php`) for the Gutenberg-block bar theme, upselling installation when either is missing. |

## What it does

PressBar powers the "Notification Bar" type — a sticky bar (top/bottom of the page)
typically used for announcements, countdowns, and promotional CTAs. There is no
external plugin whose events drive it: the admin builds the bar's text, button,
colors, and (optionally) a countdown directly in the NotificationX builder, and the
frontend renders that saved configuration verbatim.

Two optional page-builder integrations exist on top of the base bar:

- **Elementor** — the bar can be designed visually with Elementor. `register_post_type()`
  registers a `nx_bar` CPT with `'elementor'` in its `supports` array, and
  [`importer.php`](../../includes/Extensions/PressBar/importer.php) defines
  `Importer extends \Elementor\TemplateLibrary\Source_Local` to import one of the
  bundled Elementor theme templates from
  [`jsons/`](../../includes/Extensions/PressBar/jsons/) (`theme-one.json` … `theme-five.json`)
  into a new Elementor document. Presence is detected via
  `class_exists('\Elementor\Plugin')`; without it, Elementor-specific fields/buttons
  (edit link, build-with-Elementor, etc.) are gated off via `Rules::is('is_elementor', false)`.
- **Gutenberg / Essential Blocks** — a second CPT, `nx_bar_eb`, is registered with
  `show_in_rest => true` for block-editor–based bar design, backed by templates in
  [`jsons-gb/`](../../includes/Extensions/PressBar/jsons-gb/) (`theme-one.json` …
  `theme-seven.json`). `load_plugin_dependencies()` checks
  `Helper::is_plugin_active('essential-blocks/essential-blocks.php')` and, if the
  plugin is not active, sets `$this->popup` to a forced upsell dialog prompting the
  user to install Essential Blocks.

## Design tab preview of an Elementor design

The Design tab's PREVIEW pane and the THEMES → Custom card show a bar's Elementor
design as the site renders it. Before, both showed a picture of the starter theme
the design was imported from (`bar-elementor/{elementor_bar_theme}.jpg`), whatever
the design looked like after editing.

- **Admin:** [`BarDesignFrame.jsx`](../../nxdev/notificationx/fields/helpers/BarDesignFrame.jsx),
  used by [`PressbarAdminPreview.jsx`](../../nxdev/notificationx/fields/helpers/PressbarAdminPreview.jsx)
  and [`NxBarPresets.jsx`](../../nxdev/notificationx/fields/NxBarPresets.jsx) only when
  `is_elementor` and `elementor_id` are set. It posts `nx-bar-design-preview` (the
  design id) and `nx-preview-nonce` (the builder's `preview_nonce`) into a hidden
  frame on `assets.home` (the front page, `home_url('/')`).
  It posts only once the frame is on screen (IntersectionObserver; a hidden tab
  sends nothing) and has stayed mounted for 300 ms, so a field the builder mounts
  again at once sends one request. The frame is sandboxed
  (`allow-scripts allow-same-origin`): the page's scripts run, but a script that
  navigates the top window (a frame-buster), opens popups or submits forms is
  stopped. This guards against accidents, not against a hostile script: on the
  same origin, a script in the frame can still reach the builder's window. Only
  messages from the page the current request loaded are read.
- **Server:** `PressBar::design_preview_setup()` on `wp`. The request must be a POST
  with a valid `nx-preview` nonce from a user with `edit_notificationx`, or it ends
  with an empty 403. The design must be one the live bar would show
  (`PressBar::elementor_design_id()`: Elementor active, a published `nx_bar` post,
  WPML translation), or it ends with an empty 404. The answer is
  [`views/design-preview.php`](../../includes/Extensions/PressBar/views/design-preview.php):
  the site's `wp_head()` and `wp_footer()`, so Elementor's styles, scripts and fonts
  load as on the site, and the design. The design's wrapper sets what the live
  `.nx-bar` gives it to inherit (`text-align: center`, 14 px, "Open Sans", black),
  because the page doesn't load the bar's own CSS. It hides everything else in
  `<body>`, blocks links and forms, has no admin bar, loads no notifications
  (`nx_before_enqueue_scripts` → `['total' => 0]`), is not cached (`nocache_headers()`,
  `DONOTCACHEPAGE`) and is `noindex`.
- **Size:** the page posts `{ type: 'nx-bar-design-preview', height, ready }` to the
  admin's origin only. The frame is laid out at 1280 px (desktop), 768 px (tablet)
  or 375 px (phone), so Elementor applies that layout, and is scaled down to the
  space; the Custom card uses the desktop layout.
- **Fallback:** the starter-theme picture shows until the page is ready, and stays
  when the page can't be shown: no nonce or front-page URL, a 403/404 or other error
  page, a site that refuses frames, or no `ready` within 8 seconds.
- Each shown frame is a front-end page load by the logged-in admin: the site's
  own head and footer scripts run there (as in the builder's Preview popup), so
  analytics or plugins that count admin visits see it.
- Gutenberg bars, bars without a design and bars whose design Elementor can't show
  render as before. Pro adds nothing; older Pro versions get it through
  `parent::__construct()`.

## Extension classes & pairings

| Class | Pairs with Type | `$id` | Data source (`get_data()`) |
|---|---|---|---|
| [`PressBar.php`](../../includes/Extensions/PressBar/PressBar.php) | `notification_bar` | `press_bar` | No `get_data()` method exists on this class — PressBar does not pull data from any external source/table. The rendered content comes from the notification's own saved post settings via `FrontEnd::get_bar_content()`, which reads fields like `press_content` / `sliding_content`, and, if `elementor_id` is set and Elementor is active, from `\Elementor\Plugin::$instance->frontend->get_builder_content_for_display()`. |

`$module_priority = 1`, `$priority = 5`, `$default_theme = 'press_bar_theme-two'`.

## Data flow

There is no source-event → `get_data()` step for PressBar. Instead:

1. Admin saves a `notification_bar` / `press_bar` notification (post type `nx_bar`,
   or `nx_bar_eb` when built with Gutenberg blocks) with its own content fields
   (`press_content`, `sliding_content`, button/countdown/design settings) — see
   `save_post()` in `PressBar.php` (strips transient flags like `is_elementor`,
   `is_confirmed`, `is_gutenberg`, `is_gb_confirmed`, and normalizes
   `countdown_start_date`).
2. [`FrontEnd.php`](../../includes/FrontEnd/FrontEnd.php) buckets notifications whose
   `source == 'press_bar'` into the `pressbar` group inside
   `get_notifications_ids()` (routing branch at line ~194) and `get_notifications_data()`
   (result key `pressbar`, param `pressbar`).
3. In `get_notifications_data()`, for each bucketed notification: `bottom_left`
   position is remapped to `top`; if `elementor_id` is set but the Elementor post
   isn't published or Elementor isn't active, `elementor_id` is cleared; the button
   URL is filtered through `nx_notification_link`; and `get_bar_content()` produces
   the HTML body. The result shape is `{ post: {...settings}, content: "<html>" }`
   per `nx_id` — consumed on the frontend via `normalizePressBar()` (config + single
   content blob, not a multi-entry list).
4. `insert_views()` (hooked to `nx_filtered_data_{$this->id}`) records a view via
   `Analytics::get_instance()->insert_views()` on the public/frontend pass. Nothing
   is written when **Enable Analytics** is off.

## Fields & settings

- Content tab: `bar_content_type` (`static` vs pro-gated `sliding`), `press_content`
  (rich text via `nx-editor`), `sliding_content` (repeater, pro), plus countdown and
  button fields — added via `content_fields()` on `nx_content_fields`.
- Design tab: `design_tab_fields()`, `design_tab_presets_fields()`, and
  `design_tab_fields_for_button()` add bar colors/borders/counter styling, hooked on
  `nx_design_tab_fields`.
- Customize tab: `customize_fields()` on `nx_customize_fields`.
- Display tab: `hide_image_field()` and `display_fields()` on `nx_display_fields`.
- Elementor-specific fields (`is_elementor`, `elementor_id`, `elementor_edit_link`,
  build/import-with-Elementor buttons) are added inside `design_tab_fields()` and
  gated with `Rules::is('is_elementor', …)` / `Rules::is('elementor_id', …)`.
- Several option lists (country list, WP roles, etc.) are normalized via
  `GlobalFields::get_instance()->normalize_fields(...)` rather than being redefined
  locally — see call sites in `PressBar.php` (e.g. `Helper::nx_get_all_country()`
  for the country options, `$wp_roles_with_default` for role options).

## Dependency & detection

- **Elementor** (optional): detected with `class_exists('\Elementor\Plugin')`
  (used repeatedly, e.g. `init_extension`'s `get_edit_post_link` filter, `nx_get_post()`,
  `get_bar_content()`-adjacent code, and the `is_elementor` field default). When
  absent, Elementor-only UI (edit-with-Elementor link, Elementor theme picker,
  build/import-with-Elementor actions) is hidden via `Rules`, and any stored
  `elementor_id` is treated as unset when rendering.
- **Essential Blocks** (optional, for the Gutenberg/block bar experience): detected
  with `Helper::is_plugin_active('essential-blocks/essential-blocks.php')` in
  `load_plugin_dependencies()` (hooked on `init`, priority `-1`). When inactive, a
  forced popup (`$this->popup`) upsells installing Essential Blocks; the underlying
  `nx_bar_eb` CPT and `jsons-gb/` templates still exist but the feature is presented
  as unavailable until the dependency is installed.
- Neither dependency gates the base Notification Bar itself — a plain bar (static or
  pro sliding text, button, countdown) works with no third-party plugin at all;
  Elementor/Essential Blocks only unlock the respective visual-builder design paths.

## Key files

| Purpose | File |
|---|---|
| Extension class | [`includes/Extensions/PressBar/PressBar.php`](../../includes/Extensions/PressBar/PressBar.php) |
| Elementor template importer | [`includes/Extensions/PressBar/importer.php`](../../includes/Extensions/PressBar/importer.php) |
| Elementor bar theme templates | [`includes/Extensions/PressBar/jsons/`](../../includes/Extensions/PressBar/jsons/) |
| Gutenberg/Essential-Blocks bar theme templates | [`includes/Extensions/PressBar/jsons-gb/`](../../includes/Extensions/PressBar/jsons-gb/) |
| Registration | [`includes/Extensions/ExtensionFactory.php`](../../includes/Extensions/ExtensionFactory.php) (`'press_bar' => 'NotificationX\Extensions\PressBar\PressBar'`) |
| Shared fields | [`includes/Extensions/GlobalFields.php`](../../includes/Extensions/GlobalFields.php) |
| Frontend data routing/rendering | [`includes/FrontEnd/FrontEnd.php`](../../includes/FrontEnd/FrontEnd.php) (`pressbar` bucket, `get_bar_content()`) |

## Testing notes & gotchas

- Because there is no `get_data()`, changes here are almost entirely about the
  saved post settings and rendering path — test by saving a `notification_bar`
  notification with each `bar_content_type` and verifying `get_bar_content()`
  output, not by mocking an external API.
- When testing Elementor mode: verify behavior both with `\Elementor\Plugin`
  present and absent (fields must hide/show correctly, `elementor_id` must be
  cleared when the Elementor post isn't `publish`).
- When testing Gutenberg/Essential Blocks mode: verify the forced popup appears
  only when `essential-blocks/essential-blocks.php` is inactive, and that the
  `nx_bar_eb` CPT / `jsons-gb/` templates are otherwise unaffected.
- `bottom_left` position is silently remapped to `top` in
  `get_notifications_data()` — don't be surprised if a bar saved as `bottom_left`
  renders at the top.
- `press_bar` registration and type-resolution are exercised generically by
  [`tests/test-extension-factory.php`](../../tests/test-extension-factory.php),
  which iterates every registered extension. The Design tab preview of an
  Elementor design is covered by
  [`tests/test-bar-design-preview.php`](../../tests/test-bar-design-preview.php)
  and [`tests/js/admin/bar-design-frame.test.js`](../../tests/js/admin/bar-design-frame.test.js).

## Related docs

- [Adding a New Notification Type](../development/adding-a-notification-type.md)
- [Notification Bar Type](../types/notification_bar.md) — the `notification_bar` Type this Extension feeds (`NotificationBar` Type class under `includes/Types/`)
