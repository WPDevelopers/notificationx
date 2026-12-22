# Hooks & Filters

The public extensibility surface — how themes, other plugins, and especially `notificationx-pro` integrate with the free plugin.

Everything below is defined in `includes/`. Naming conventions to keep in mind:

- **Prefix.** NotificationX's own hooks are prefixed `nx_` (a handful of older ones use `notificationx_`). Hooks like `wpml_*`, `nf_*`, `ninja_forms_*`, and `qm/*` that appear in the source are *other plugins'* hooks that we consume — they are **not** part of our surface and are not listed here.
- **Dynamic suffixes.** Many hooks fire twice: once with a `_{$source}` (extension id, e.g. `woocommerce`, `edd`) or `_{$type}` (type id, e.g. `conversions`, `reviews`) suffix, then again with no suffix. The suffixed variant lets an extension target only its own notifications; the bare variant is global. Below, `{source}` = extension id (`$this->id`), `{type}` = Type id.

---

## Actions

| Action | Fires | Args |
| --- | --- | --- |
| `nx::extension::init` | An extension finishes booting ([Extension.php:86](../../includes/Extensions/Extension.php#L86)). **The main Pro integration point** — Pro attaches per-extension wiring here. | `$this` (the `Extension` instance) |
| `nx_saved_post` / `nx_saved_post_{source}` | A notification (CPT) is saved/updated ([PostType.php:216-218](../../includes/Core/PostType.php#L216)). | `$post`, `$data`, `$nx_id` |
| `nx_status_updated` | A notification is enabled or disabled via the list toggle or a bulk action, which do not fire `nx_saved_post` ([PostType.php:267](../../includes/Core/PostType.php#L267)). Not fired when the status is unchanged or enabling is refused. Use it to purge page caches; see [../features/frontend-performance/01-optimizer-compatibility.md](../features/frontend-performance/01-optimizer-compatibility.md). | `int $nx_id`, `bool $enabled`, `string $source` (`''` when not supplied) |
| `nx_delete_post` | A notification is deleted ([PostType.php:531](../../includes/Core/PostType.php#L531)). | `$post_id`, `$post` |
| `nx_after_entry_inserted` | An analytics/data entry row is inserted ([Entries.php:75](../../includes/Admin/Entries.php#L75)). | `$entry` |
| `nx_settings_saved` | Global settings are persisted ([Settings.php:677](../../includes/Admin/Settings.php#L677)). | `$settings` |
| `nx_before_settings_fields` | Before the settings field schema is assembled ([Settings.php:105](../../includes/Admin/Settings.php#L105)). | — |
| `notificationx_scripts` | Frontend/preview runtime localizes its notification array ([FrontEnd.php:150](../../includes/FrontEnd/FrontEnd.php#L150), [Preview.php:127](../../includes/FrontEnd/Preview.php#L127)). | `$notificationXArr` |
| `notificationx_admin_scripts` | Admin builder assets are enqueued ([PostType.php:108](../../includes/Core/PostType.php#L108)). | — |
| `nx_before_metabox_load` | Before the QuickBuilder metabox/GlobalFields schema loads ([GlobalFields.php:48](../../includes/Extensions/GlobalFields.php#L48)). | — |
| `nx_api_response_success` / `nx_api_response_success_{source}` | A remote API integration call succeeds ([Rest/Integration.php:188-191](../../includes/Core/Rest/Integration.php#L188)). | `$data` |
| `nx_inline` | An inline (shortcode/block) notification renders. Fired by NotificationX Pro since free 3.3.4 removed its copies of the inline classes (notificationx-pro `Core/Inline.php`, `Core/ShortcodeInline.php`). | — |
| `{$hook}_{$source}` (dynamic cron) | A scheduled data-sync fires for a source ([Cron.php:114](../../includes/Admin/Cron.php#L114)). Extensions register the matching handler. | `$post_id`, `$post` |

> The `wpdeveloper_*_notice_for_notificationx` actions in [Notice.php](../../includes/Admin/Notice.php) belong to the shared `wp-notice` library, not to NotificationX's public API — treat them as internal.

---

## Filters

### Registration & the source/type registry

These are how a plugin (Pro or third-party) adds new Types, Extensions, sources, and themes.

| Filter | Modifies | Args |
| --- | --- | --- |
| `nx_extension_classes` | The list of `Extension` classes to instantiate. **Pro registers its extensions here** ([ExtensionFactory.php:98](../../includes/Extensions/ExtensionFactory.php#L98)). | `$extension_classes` |
| `nx_types_classes` | The list of `Types` classes to register ([TypesFactory.php:51](../../includes/Types/TypesFactory.php#L51)). NotificationX Pro adds `woocommerce_cart_peek` here (free 3.3.4+ has no Cart Peek Type). Add your filter before anything builds the `TypeFactory`. | `$types` |
| `nx_sources` | Source (extension) options shown in the builder dropdown ([GlobalFields.php:141](../../includes/Extensions/GlobalFields.php#L141)); each extension appends via `__nx_sources` ([Extension.php:451](../../includes/Extensions/Extension.php#L451)). | `[]` (array of source configs) |
| `nx_is_pro_sources` | Which source ids are flagged Pro-only ([GlobalFields.php:63](../../includes/Extensions/GlobalFields.php#L63)). | `[]` |
| `nx_themes` / `nx_res_themes` | Theme (design) options, and responsive-theme options ([GlobalFields.php:340](../../includes/Extensions/GlobalFields.php#L340), [:379](../../includes/Extensions/GlobalFields.php#L379)). | `[]` |
| `nx_themes_trigger` / `nx_themes_trigger_for_responsive` / `nx_source_trigger` / `nx_source_types_title` | Default/trigger values and titles wired to the theme & source pickers. | varies |
| `nx_metabox_tabs` / `nx_metabox_config` | The full builder tab tree ([GlobalFields.php:2274-2275](../../includes/Extensions/GlobalFields.php#L2274)). | `$tabs` |
| `nx_builder_configs` | Builder tab config passed to the admin SPA ([PostType.php:142](../../includes/Core/PostType.php#L142)). | `$tabs` |
| `nx_card_size_themes` | Theme keys (as saved in `themes`) that offer the Card Size setting, after Free's own list ([CardSize.php:157](../../includes/Core/CardSize.php#L157)). Keys containing `_vc-` are ignored. Add a theme only after it looks right at Compact and Large; see [../features/card-size.md](../features/card-size.md). | `string[] $themes` |

### The Pro upsell surface

| Filter | Modifies | Args |
| --- | --- | --- |
| `nx_pro_alert_popup` | Wraps a field/source's `popup` config with the "upgrade to Pro" overlay when the feature is Pro-gated ([Extension.php:451](../../includes/Extensions/Extension.php#L451), [GlobalFields.php:113](../../includes/Extensions/GlobalFields.php#L113)). This is the canonical filter referenced in [CLAUDE.md](../../CLAUDE.md). | `$popup` |
| `nx_offer_pointer_pro_active` | Whether the seasonal offer pointer treats the site as a Pro site; return `true` to hide the pointer on a free site ([OfferPointer.php](../../includes/Admin/OfferPointer.php), [features/offer-campaign.md](../features/offer-campaign.md)). | `$is_pro` |
| `nx_popup_alert` / `nx_instructions` | Pro-alert payload and instruction blocks in the metabox ([GlobalFields.php:2270-2271](../../includes/Extensions/GlobalFields.php#L2270)). | `[]` |

### Save / read a notification (CPT)

| Filter | Modifies | Args |
| --- | --- | --- |
| `nx_save_post` / `nx_save_post_{source}` | Post array just before it is written ([PostType.php:184-185](../../includes/Core/PostType.php#L184)). | `$post`, `$data`, `$nx_id` |
| `nx_get_post` / `nx_get_post_{source}` | A single notification when read back ([PostType.php:202-203](../../includes/Core/PostType.php#L202), [:386-388](../../includes/Core/PostType.php#L386)). Context-dependent 2nd arg. | `$data` (`, $context`) |
| `nx_get_posts` | The full list of notifications ([PostType.php:401](../../includes/Core/PostType.php#L401)). | `$posts`, `$context` |
| `nx_can_enable` | Whether a source can be enabled/published ([PostType.php:344](../../includes/Core/PostType.php#L344)). | `$return`, `$source`, `$rest` |
| `nx_theme_preview_{source}` | Theme preview image URL ([PostType.php:505](../../includes/Core/PostType.php#L505)). | `$url`, `$post` |

### Analytics / data entries

| Filter | Modifies | Args |
| --- | --- | --- |
| `nx_can_entry_{source}` | Gate whether a fetched entry is stored — return `false` to drop it (used for GDPR, dedup, etc.) ([Extension.php:654](../../includes/Extensions/Extension.php#L654), [:680](../../includes/Extensions/Extension.php#L680)). | `true`, `$entry`, `$post` |
| `nx_can_entry_gdpr_notification` | Same gate, applied by the GDPR scanner ([Scanner.php:183](../../includes/Admin/Scanner/Scanner.php#L183)). | `true`, `$entry`, `$post` |
| `nx_insert_entry` | Entry row just before insert ([Entries.php:72](../../includes/Admin/Entries.php#L72), [:93](../../includes/Admin/Entries.php#L93)). | `$entry` |
| `nx_get_entry` / `nx_get_entries` | Entries read back from the table ([Entries.php:104-114](../../includes/Admin/Entries.php#L104)). | `$entry` / `$entries` |
| `nx_feedback_entries_csv_headers` | Feedback entries CSV columns between "NotificationX Title" and "Message" ([Rest/Popup.php](../../includes/Core/Rest/Popup.php), `generate_csv_data()`). NotificationX Pro adds Name and Email Address. Since 3.3.4. | `$columns` |
| `nx_feedback_entries_csv_cells` | The matching cells for one feedback entry ([Rest/Popup.php](../../includes/Core/Rest/Popup.php)). Must match `nx_feedback_entries_csv_headers`. Since 3.3.4. | `$cells`, `$data` |

### Frontend render pipeline

Fired, roughly in order, as [FrontEnd.php](../../includes/FrontEnd/FrontEnd.php) turns stored entries into the JSON the popup runtime consumes.

| Filter | Modifies | Args |
| --- | --- | --- |
| `nx_frontend_script_deps` | Script dependencies of `notificationx-public` ([:85](../../includes/FrontEnd/FrontEnd.php#L85)). `wp-hooks` is always kept. See [frontend-js-hooks.md](frontend-js-hooks.md). | `['wp-hooks']` |
| `nx_before_enqueue_scripts` | Short-circuit: return truthy to skip enqueuing entirely ([:121](../../includes/FrontEnd/FrontEnd.php#L121)). | `$exit` |
| `nx_frontend_addon_scripts` | Add-on scripts that the frontend runtime loads on pages without WordPress script loading, such as Cross Domain Notice sites ([FrontEnd.php:778](../../includes/FrontEnd/FrontEnd.php#L778)). Returned in the `notice` REST response as `addon_scripts` only when the runtime asks for them. Items: `handle`, absolute `src`, optional `data` (`['name' => 'jsGlobal', 'value' => …]`). See [frontend-js-hooks.md](frontend-js-hooks.md#cross-domain-notice). | `[]`, `$result` (the `notice` response) |
| `nx_frontend_localize_data` | The whole localized data array before it's handed to JS ([:209](../../includes/FrontEnd/FrontEnd.php#L209)). | `$notificationXArr` |
| `nx_frontend_get_entries` | Entries pulled for the active notifications ([:722](../../includes/FrontEnd/FrontEnd.php#L722)). | `$entries`, `$ids`, `$notifications`, `$params` |
| `nx_get_entries_query_part_{source}` | Per-source SQL fragment for the entries query ([:705](../../includes/FrontEnd/FrontEnd.php#L705)). | `$global_query`, `$notification`, `$params` |
| `nx_entry_show_on_frontend_{source}` | Return `true` to skip an entry. Runs for every stored entry on every `notice` request, so keep it cheap: WooCommerce hides entries of unpublished products with it and checks each product once per request ([:310](../../includes/FrontEnd/FrontEnd.php#L310)). | `false`, `$entry`, `$settings` |
| `nx_entry_display_{source}` | Whether an entry outside the display window is still skipped ([:323](../../includes/FrontEnd/FrontEnd.php#L323)). | `true`, `$entry`, `$settings` |
| `nx_fallback_data` / `nx_fallback_data_{source}` | Default values merged into a sparse entry ([:329-330](../../includes/FrontEnd/FrontEnd.php#L329)). | `$defaults`, `$entry`, `$settings` |
| `nx_filtered_entry` / `_{type}` / `_{source}` | A single processed entry ([:338-340](../../includes/FrontEnd/FrontEnd.php#L338)). | `$entry`, `$settings` |
| `nx_filtered_data` / `_{type}` / `_{source}` | The entries array for one notification ([:376-378](../../includes/FrontEnd/FrontEnd.php#L376)). | `$entries`, `$post`, `$params` |
| `nx_filtered_post` | The notification's settings/post array ([:379](../../includes/FrontEnd/FrontEnd.php#L379), and bar/other branches). | `$post`, `$params` |
| `nx_filtered_notice` | The assembled result for all notifications ([:382](../../includes/FrontEnd/FrontEnd.php#L382)). | `$result`, `$params` |
| `nx_notification_link` / `nx_notification_link_{source}` | The click-through URL of an entry ([:742-743](../../includes/FrontEnd/FrontEnd.php#L742)). | `$link`, `$post`, `$entry`, `$params` |
| `nx_notification_image` / `nx_notification_image_{source}` | Resolved image data for an entry ([:793-794](../../includes/FrontEnd/FrontEnd.php#L793)). | `$image_data`, `$data`, `$settings` |
| `nx_should_combine` | Whether like entries are merged into one "X people…" notice ([WooCommerce.php:493](../../includes/Extensions/WooCommerce/WooCommerce.php#L493), [EDD.php:114](../../includes/Extensions/EDD/EDD.php#L114)). | `true`, `$data`, `$settings` |
| `nx_show_on_exclude` / `nx_check_location` / `nx_location_status` | Page-targeting / display-location logic ([:570](../../includes/FrontEnd/FrontEnd.php#L570), [:666](../../includes/FrontEnd/FrontEnd.php#L666), [Locations.php:92](../../includes/Core/Locations.php#L92)). `nx_show_on_exclude` runs for every enabled notification on every front-end request, so a callback that throws takes the whole site down. Don't assume a setting's type there; see [types/inline.md](../types/inline.md#excluding-inline-notifications-from-the-popup-loop). | varies |
| `nx_branding_url` | The "powered by NotificationX" branding link ([:471](../../includes/FrontEnd/FrontEnd.php#L471)). | `$url` |
| `nx_frontend_js_version` / `nx_frontend_css_version` | Asset cache-bust version ([:80-81](../../includes/FrontEnd/FrontEnd.php#L80)). | `NOTIFICATIONX_VERSION` |

### Live Visitors (built-in live count)

NotificationX Pro counts visitors for the `live_visitors` source ([../extensions/live-visitors.md](../extensions/live-visitors.md)). These hooks are harmless without it. Pro detects them with `defined( 'NOTIFICATIONX_LIVE_API' )`. Since x.x.x.

An entry with `nx_awaiting_data: true` keeps that key through `FrontEnd::filtered_data()`, and the frontend renders it only once a filter supplies its data (see [frontend-js-hooks.md](frontend-js-hooks.md#nx_awaiting_data)).

| Filter | Modifies | Args |
| --- | --- | --- |
| `nx_live_visitors_supported` | Whether the active add-on counts live visitors ([LiveVisitors.php](../../includes/Extensions/LiveVisitors/LiveVisitors.php) `is_supported()`). Only read when NotificationX Pro is active. Without `true`, the source card is locked with an update prompt and its notifications are kept off the page. Add the filter before `init`. | `false` |
| `nx_live_viewers_available` | Whether the WooCommerce Growth Alert "live viewers" design is offered ([LiveVisitors.php](../../includes/Extensions/LiveVisitors/LiveVisitors.php) `live_viewers_available()`, used by `WooInline` and `WooCommerceSalesInline`). | `bool`: the Google Analytics module is on, or the Live Visitors module is on and Pro counts visitors |
| `nx_live_visitors_themes` | Theme keys the source offers, after the type's other themes are dropped. Add your own live design here. | `['page_analytics_pa-theme-three']`, `$themes` (all inherited themes) |
| `nx_public_rest_routes` | Public frontend routes an add-on registers **in NotificationX's own namespace** (`notificationx/v1`) ([REST.php](../../includes/Core/REST.php) `public_route_paths()`). Give route names (`live`) or full paths in this namespace (`notificationx/v1/live`). Everything else is rejected with `_doing_it_wrong()`: another plugin's route (`wp/v2/users`, `myplugin/v1/x`), patterns or wildcards, upper case, `..`, more than three segments or 64 characters. A listed route passes three outer layers: the "Enable REST API" restriction (`rest_authentication_errors`, as a logged-out visitor), BuddyBoss's private-network REST restriction (`bb_exclude_endpoints_from_restriction`) and JWT Authentication's token requirement (`jwt_auth_whitelist`). WordPress still runs the route's own `permission_callback`. **Every public route must validate its own input, rate-limit callers and expect abuse**: anyone can call it. | `[]` |

### In-builder preview

Preview mirrors the frontend pipeline with `nx_preview_*` variants — see [Preview.php](../../includes/FrontEnd/Preview.php): `nx_preview_entry_{type}` / `_{source}`, `nx_preview_settings_{source}`, `nx_is_preview`, `nx_preview_url`, `nx_preview_trusted_settings`, plus reuse of `nx_fallback_data*`, `nx_filtered_entry*`, and `nx_get_post*`.

`nx_is_preview` only switches preview styling and behaviour on. The POSTed `nx-preview` payload is read only for a request with a valid `nx-preview-nonce` from a user with `edit_notificationx`, whatever the filter returns. If you force the filter on, remove your callback again as soon as you are done, or preview mode stays on for the rest of the request. See [In-builder preview](../architecture/frontend-runtime.md#in-builder-preview).

| Filter | Modifies | Args |
| --- | --- | --- |
| `nx_preview_trusted_settings` | Available from Free 3.4.0. Settings a preview renders when the request has **no** authorised preview POST, for example a snapshot an add-on stored itself (Pro's share links). Use it together with `nx_is_preview`. Asked only when the POST gate fails; it never makes the POST readable. Return only settings your code stored, never anything from the request. The result is cleaned like a POSTed payload ([Preview.php](../../includes/FrontEnd/Preview.php) `trusted_settings()`). | `array $settings` (empty) |
| `nx_preview_page_post_types` | Available from Free 3.4.0. Post types the Preview's page picker searches ([Rest/PreviewPages.php](../../includes/Core/Rest/PreviewPages.php)). Default: public, searchable, no attachments. Unknown types are dropped. | `string[] $types` |

**Builder JS filter `nx_preview_toolbar_items`** ([fields/preview/PreviewToolbar.tsx](../../nxdev/notificationx/fields/preview/PreviewToolbar.tsx), `@wordpress/hooks`, available from Free 3.4.0): add-on controls in the Preview popup's top bar, after the page picker and "Open in new tab". Return the list with your React elements added (anything else is ignored; the items render in an error boundary). The second argument has `values` (unsaved builder values; `values.nx_id` is the saved notification's id, empty before the first save), `previewType`, `page` (the picked page or `null`), `url` (what the preview shows now), `defaultUrl`, `size` (`wide`, `narrow` at an 820px window or the tablet frame, `compact` with the phone frame), `panel` / `setPanel(name|null)` (one panel open at a time; Escape and outside clicks close it), and `openInNewTab()`. Give your buttons the class `nx-preview-tool` (`icon` for icon-only, `active` while open) and your panel `nx-preview-panel` to match.

### Why isn't it showing?

- `nx_why_not_showing_reasons ( array $reasons, array $post )`: add reasons for your own sources or features. Each reason is `[ 'key', 'level' => 'blocked'|'limited'|'note'|'ok', 'title', 'detail', 'fix' => [ 'label', 'url' ] | null ]`. Reasons without a key, title or known level are dropped, links go through `esc_url_raw()`, and the list is sorted most serious first. Pro adds Flashing Tab, Growth Alert locations, API connections and the Zapier / IFTTT wording.
- `nx_why_not_showing_without_entries ( string[] $sources )`: sources that render without entries, so the "no data to show" check skips them (default: `press_bar`, `gdpr_notification`, `popup_notification`, `exit_intent_custom`, `flashing_tab`).

### Settings tabs

`nx_settings`, `nx_settings_configs`, `nx_settings_page_settings`, `nx_role_management`, and the per-tab filters `nx_settings_tab`, `nx_settings_tab_general`, `nx_settings_tab_advanced`, `nx_settings_tab_email_analytics`, `nx_settings_tab_entries`, `nx_settings_tab_cache`, `nx_settings_tab_miscellaneous` — all in [Settings.php](../../includes/Admin/Settings.php). Add a Pro settings section by hooking `nx_settings_tab`.

### Data-source option lists

Populated by extensions to fill builder dropdowns: `nx_post_types`, `nx_loop_taxonomies` ([Helper.php](../../includes/Core/Helper.php)), `nx_form_list` ([ContactForm.php](../../includes/Types/ContactForm.php)), `nx_elearning_course_list` ([ELearning.php](../../includes/Types/ELearning.php)), `nx_conversion_category_list`, `nx_conversion_product_list`, `nx_woo_order_status`, `nx_surecart_order_status`, `nx_fluentcart_order_status`, `nx_text_trim_length`, `nx_wp_reviews_rating_condition` (in [GlobalFields.php](../../includes/Extensions/GlobalFields.php) and the respective Type/Extension classes).

### MCP & abilities

| Filter | Modifies | Args |
| --- | --- | --- |
| `nx_register_abilities` | The `AbilityBase` instances exposed as MCP tools and mirrored into the WordPress Abilities API ([Registrar.php:93](../../includes/Abilities/Registrar.php#L93)). **Pro and third-party add-ons register their abilities here.** | `$abilities` |
| `nx_mcp_is_supported` | Whether the MCP module boots at all — the PHP capability gate ([Bootstrap.php:53](../../includes/MCP/Bootstrap.php#L53)). | `$supported` |

The registry also *consumes* two core actions on WordPress 6.9+: `wp_abilities_api_categories_init` (registers the `notificationx` ability category) and `wp_abilities_api_init` (registers the abilities themselves). Order matters — see [../features/mcp/](../features/mcp/).

### Cron & misc

`nx_cron_schedules` ([Cron.php:102](../../includes/Admin/Cron.php#L102)), `nx_rest_data` / `nx_rest_miscellaneous` ([REST.php](../../includes/Core/REST.php)), `nx_api_response` / `nx_api_connect_{source}` ([Rest/Integration.php](../../includes/Core/Rest/Integration.php)), `nx_usage_tracker_data` / `nx_plugin_usage_tracker_data`, `nx_settings_xss_code_default` ([XSS.php](../../includes/Admin/XSS.php)), `gdpr_d_domains_filter` ([Helper.php:739](../../includes/Core/Helper.php#L739)).

---

## How Pro hooks in

Pro features live in the **separate `notificationx-pro` plugin** and integrate through the same Extension/Type system plus the filters above — never by editing the free repo. The typical path:

1. **Register classes** — `notificationx-pro` adds its Extension classes via `nx_extension_classes` and any new Types via `nx_types_classes`. From there they flow through `ExtensionFactory` / `TypesFactory` exactly like the built-in ones. `ExtensionFactory` skips an extension whose `$types` is not in the `TypeFactory` map (free 3.3.4+), so a source stub for a Pro-only Type (the Cart Peek stub) registers only when Pro registers that Type.
2. **Boot per-extension** — Pro attaches to the `nx::extension::init` action to wire up instance-level behavior.
3. **Gate the free UI** — free-plugin fields that represent Pro features wrap their config in `nx_pro_alert_popup` (and `nx_is_pro_sources` / `nx_popup_alert`), so the builder shows an upgrade overlay until Pro is active. `NotificationX::is_pro()` flips these off once Pro is installed.
4. **Extend data & render** — Pro extensions produce entries (`get_data()` → stored via `Entries`) and adjust the frontend through the `nx_filtered_*`, `nx_fallback_data*`, `nx_notification_link*`, and `nx_notification_image*` filters, the same way free extensions do.
5. **Render in the browser**: Pro claims the templates, theme parts and link buttons of its own notifications through the JavaScript filters in [frontend-js-hooks.md](frontend-js-hooks.md), and renders with `window.nxFrontendRuntime.React`.

**Do not add Pro-only logic to this repo.** If Pro needs a new seam, add a `do_action` / `apply_filters` here and consume it from `notificationx-pro`.

---

## Source

- Enumerate with: `grep -rn "do_action(\|apply_filters(" includes/ --include="*.php"`.
- Registration flow: [includes/Extensions/ExtensionFactory.php](../../includes/Extensions/ExtensionFactory.php), [includes/Types/TypesFactory.php](../../includes/Types/TypesFactory.php).
- Render pipeline: [includes/FrontEnd/FrontEnd.php](../../includes/FrontEnd/FrontEnd.php), [includes/FrontEnd/Preview.php](../../includes/FrontEnd/Preview.php).
- [../../CLAUDE.md](../../CLAUDE.md) — conventions, including the Pro-separation rule.
