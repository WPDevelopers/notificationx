# Data & Storage

Where NotificationX keeps its data. As of the current schema (`Database::$version = 2.1`) notifications are **not** stored as a WordPress custom post type — they live in three custom tables created by [../../includes/Core/Database.php](../../includes/Core/Database.php). A legacy `notificationx` CPT existed in older versions and is migrated into these tables on upgrade (see [Migrations & upgrades](#migrations--upgrades)).

## Custom tables (`nx_posts`, `nx_entries`, `nx_stats`)

`Database::Create_DB()` builds three tables via `dbDelta`, each prefixed with the site's `$wpdb->prefix`. It runs again on updates, so it must change nothing on tables that already exist: declare every column the way `SHOW COLUMNS` prints it (`tinyint(1)`, not `BOOLEAN`), or `dbDelta` sends an `ALTER TABLE` on every call. [tests/test-database-schema.php](../../tests/test-database-schema.php) checks this; background in [../features/rolling-updates.md](../features/rolling-updates.md).

### `{prefix}nx_posts` — the notifications

One row per notification. Read/written through `PostType` ([../../includes/Core/PostType.php](../../includes/Core/PostType.php)); the full builder config is JSON/serialized into the `data` column, while a few hot columns are denormalized for querying.

| Column | Type | Notes |
| --- | --- | --- |
| `nx_id` | bigint unsigned, PK, auto_increment | Primary key used everywhere as the notification ID. |
| `title` | text | Notification title. |
| `type` | varchar(55) | The Type `$id` (e.g. `conversions`, `notification_bar`). Indexed. |
| `source` | varchar(55) | The Extension `$id` / `source` (e.g. `woocommerce`, `press_bar`). Indexed. |
| `theme` | varchar(55) | Selected theme slug. Indexed. |
| `is_inline` | varchar(255) | Inline-shortcode marker. |
| `global_queue` | boolean (default false) | Whether it joins the global notification queue. |
| `enabled` | boolean (default false) | Active/inactive. |
| `data` | longtext | Serialized full builder settings. |
| `created_at` / `updated_at` | timestamp | |

The column-format map (used on insert/update) is `PostType::$format`.

#### Field types in `data`

`data` holds whatever JSON the caller sent. The admin builder always sends the right shapes, but MCP `create-notification` / `update-notification` and the REST save pass caller JSON straight through, and many list fields declare `'default' => ''`. Front-end code then passes these values to `explode()`, `array_diff()`, `array_map()`, `shuffle()` and similar, which throw a `TypeError` on PHP 8. Because `FrontEnd::get_notifications_ids()` loops over every enabled notification on every page, one bad row returned a 500 for the whole site.

[`NotificationX::normalize_field_types()`](../../includes/NotificationX.php) coerces each field to the shape its consumers expect. It runs in two places:

- **On save:** in `PostType::save_post()`, before the row is stored and before the `nx_get_post` filters that `save_post()` fires.
- **On read:** in `normalize_post()`, which every `PostType::get_posts()` call with `select = '*'` uses. This also repairs rows stored before the fix.

| Field | Coerced to | Rule |
| --- | --- | --- |
| `'multiple' => true` (`select`, `select-async`, `better-select`) | array | `''`/`null`/`false` becomes `[]`; a scalar becomes `[ scalar ]` |
| `text`, `textarea`, `date`, `timepicker`, `advanced-codeviewer` | string | A list of scalars is joined with `,`; any other array becomes `''` |
| `repeater`, `advanced-repeater` | list of array rows | Non-array rows are dropped; a non-array value becomes `[]` |
| `notification-template` | array | A non-array value becomes `[]` |
| `custom_contents` | list of array rows | As for repeaters |
| `custom_ids`, `taxonomy_ids` | string | As for text fields |

The field types come from the cached builder config (see [the field list cache](#the-field-list-cache), cleared on settings save). The last four keys are in `NotificationX::GUARDED_FIELDS` and are coerced even when a module that declares them was off when the cache was built.

Tests: [tests/test-field-type-normalization.php](../../tests/test-field-type-normalization.php), [tests/test-inline-location.php](../../tests/test-inline-location.php).

#### Settings from users without `unfiltered_html`

Several settings are shown as HTML (bar content, popup content, the advanced template), used as links, or added to the page's CSS. WordPress lets only users with the `unfiltered_html` capability store raw markup. Others can still have the NotificationX capabilities: site administrators on a multisite network, roles given "Who can create notification" in Pro, and every user when `DISALLOW_UNFILTERED_HTML` is set.

[`Core\SettingsSanitizer`](../../includes/Core/SettingsSanitizer.php) handles their saves. `PostType::save_post()` calls it right after `normalize_field_types()`, before the `nx_save_post` filters, so REST, the builder, Import and MCP saves are all covered.

| Values | Rule |
| --- | --- |
| Any string in which a `<` starts a tag (followed by a letter, `/`, `!` or `?`), at any depth (HTML fields, repeater rows, unknown keys) | `wp_kses()` with the post-content HTML plus `iframe`. An iframe is then kept only when it has exactly one `src` (any case) and no `srcdoc`, and the `src` is https or protocol-relative with the host right after `//` (no user name, optional port) on the video host allowlist (`www.youtube.com`, `youtube.com`, `www.youtube-nocookie.com`, `youtube-nocookie.com`, `player.vimeo.com`; exact host, any case; filter `nx_allowed_iframe_hosts`). Any other iframe is removed: with its closing tag when nothing but plain content lies between them, otherwise only its opening tag, so comments stay balanced. Popup theme two's default video is on the list. Other text, such as "Orders <$50" or "Tom & Jerry", is stored as typed. |
| Link keys (`button_url`, `popup_button_url`, `exit_intent_button_url`, `link`, `custom_url`, `gdpr_cookies_policy_link_url`, `preference_google_Link_url`, `exit_intent_t4_video_url`), at any depth, and the `url` of the media keys `exit_intent_image_url` and `image_url` | Kept only when the URL scheme is in `wp_allowed_protocols()`, is a common app link scheme (`whatsapp`, `viber`, `tg`, `skype`, `fb-messenger`; filter `nx_allowed_app_url_schemes`, never a blocked scheme), or there is none (relative, protocol-relative, `#`, `?`, bare domain); otherwise emptied. The scheme is read at least as strictly as browsers read it (any case, entities decoded, spaces, Unicode spaces, invisible format and control characters ignored; text that is not valid UTF-8 is emptied). The URL is not rewritten. A list or object under a link key keeps its `url` child, checked the same way, and its other children follow their own key rules; without a `url` child it is emptied. |
| `add_custom_css` | Every `<` is removed. |
| GDPR cookie list `script_url_pattern` | Emptied, except on an update: a script identical to one already stored at the same field path of the same notification (for example `necessary_cookie_lists[*].script_url_pattern`) is kept. Rows are matched by content, not position, so reordering, deleting or duplicating rows inside one list keeps the administrator's scripts; a script that is new, changed, or moved to another list, field or notification is emptied. The stored row is read raw (no read filters), and only when the update's `nx_id` is exactly an integer id; otherwise nothing is kept. Field paths are matched internally with each key encoded, so a key cannot imitate another path. Create, Import and Duplicate have no stored row, so their scripts are emptied. |
| Colour fields (`colorpicker`, `gradientpicker`, keys ending in `_color`) | `{ } ; < >` are removed. |
| The title | Tags are removed. |

- Users with `unfiltered_html` and saves without a logged-in user (cron, WP-CLI) are stored as sent.
- Every save is checked, like WordPress core does for post content: when such a user re-saves a notification an administrator wrote, the administrator's markup is filtered too. Only unchanged GDPR scripts are kept (see the table).
- Values saved before this check are not cleaned: they stay as stored, and an unchanged GDPR script saved before the check also survives a restricted re-save.
- For everyone, `FrontEnd::filtered_post()` runs `SettingsSanitizer::guard_url()` on the link keys in the settings the browser receives. This check is lenient: it removes only links whose scheme is on the blocked list (`javascript`, `vbscript`, `data`, `livescript`, `mocha`; filter `nx_blocked_url_schemes`, which can add schemes but not remove the first three), and fails closed when the text before the first colon of a non-relative link spells a blocked scheme once other characters are dropped. Links that are not valid UTF-8 are removed too (for everyone), which matters only on sites whose charset is not UTF-8. Links to apps saved by administrators (`whatsapp:`, `viber:`, `tg:`, `intent:` and the like) still reach the browser. The notification bar's own handling is unchanged: it puts `//` in front of a `button_url` that contains neither `//` nor `./`, so `skype:`, `tel:` or `mailto:` bar links without `//` don't open as expected. The strict list above (`wp_allowed_protocols()`, filterable with core's `kses_allowed_protocols`, plus the app link schemes; `intent:` is not on it) applies only when a user without `unfiltered_html` saves. Both use one scheme parser, `SettingsSanitizer::url_scheme()`.
- Card links get the same check in `FrontEnd::link_url()`, after the `nx_notification_link` filters, so the Custom URL that Pro puts into each entry's `link` is covered. Pro's inline shortcode escapes its own links.
- Placeholders (`{{…}}`) and shortcodes are filled in after the save, so the save also covers what they could complete: a `<` right before one gets a space, and a link attribute such as `href="{{title}}"` is emptied unless its scheme is written out, it is relative, or it starts with `{{link}}` (`SettingsSanitizer::placeholder_link_allowed()`). For everyone, the front end escapes quotes in placeholder values (`Theme.tsx`).
- WPML translations never pass through `save_post()`; `ThirdParty\WPML::translate_values()` gives a translated value the save-time HTML and title rules; a translated iframe whose `src` is also in the original value is kept, so an administrator's embeds survive translation. A translated link keeps a scheme allowed for saves (`SettingsSanitizer::save_url_schemes()`) or the original link's own scheme, and never a blocked one (`SettingsSanitizer::clean_translated_url()`).
- Filters: `nx_settings_sanitize_rules` (add link, CSS or code keys), `nx_settings_allowed_html` (the allowed HTML), `nx_allowed_iframe_hosts` (video hosts allowed in iframes), `nx_allowed_app_url_schemes` (app link schemes these users may save) and `nx_blocked_url_schemes` (schemes the front end removes).

Tests: [tests/test-settings-sanitizer.php](../../tests/test-settings-sanitizer.php).

#### The field list cache

`normalize_post()` runs for every notification that is read, on the front end too (each `/notice` request and each page that lists active notifications). It needs the name, type, default and `multiple` flag of every builder field: `NotificationX::get_field_names()`.

That list comes from the builder fields, which are large: about 840 KB serialized. They are cached in two transients, written together so they expire together:

| Transient | Holds | Size | Read by |
| --- | --- | --- | --- |
| `nx_builder_fields_<key>` | The whole builder config (`GlobalFields::tabs()`) | about 840 KB | The admin builder, through `NotificationX::get_tab()` |
| `nx_builder_field_names_<key>` | The field list derived from it | about 90 KB | `get_field_names()`, so every notification read |

`<key>` is 12 hex characters made from what the config was built from: the free plugin version, the environment (NotificationX Pro version, whether Elementor and Essential Blocks are installed and active) and the option `nx_builder_cache_generation`, which counts how often the cache was cleared. `NotificationX::builder_fields_key()` and `field_names_key()` return the two names.

The state is part of the name on purpose. A site that is being updated one server at a time has two plugin versions answering against one database. Each version reads and writes its own pair; neither deletes the other's. Before, a different version or environment was answered by deleting the cache, and two versions then deleted and rewrote about 1 MB on every request for as long as both were live ([../features/rolling-updates.md](../features/rolling-updates.md)). A pair that no version reads any more expires after a day.

`get_field_names()` loads the list once per request and keeps it in memory, per site ID so a request that switches sites on a network never mixes lists, and only while the key is unchanged. The front end never reads the large value.

This matters when a store cannot keep the large value, for example an object cache with a 1 MB item limit. `set_transient()` then fails silently and every read finds nothing. Before the split, each notification read rebuilt the whole builder config: in a local test with 3 notifications the `/notice` handler took 579 ms instead of 10 ms. Now the small list is kept, and when nothing can be kept at all the config is rebuilt once per request, not once per notification.

Rules when you touch this:

- Clear the cache with `delete_transient( 'nx_builder_fields' )`, as before, or with `NotificationX::get_instance()->clear_builder_cache()`. Nothing is stored under the bare name; `clear_builder_cache()` is hooked to the `delete_transient_nx_builder_fields` action that WordPress fires for it. It deletes the current pair and raises `nx_builder_cache_generation`, so a pair kept for another version or environment is not served again either.
- Clear it when something the config is built from changes that is **not** part of the key: stored settings, module toggles. Do not clear it because the plugin version or the environment differs from last time; that is what the key is for.
- Never read or write the two transients by a fixed name. Ask for the key.
- Some field defaults hold the time the config was built (`expire_time`, the countdown dates: "in 7 days"). A notification with no stored value for them gets the default, so those values change whenever the config is rebuilt. A response whose `expire_time` moves on every request is a sign that the cache is not being kept.
- `NX_DEBUG` rebuilds the config on every call and skips both the in-memory copy and the field list transient.

Tests: [tests/test-builder-field-names-cache.php](../../tests/test-builder-field-names-cache.php), [tests/test-builder-fields-cache.php](../../tests/test-builder-fields-cache.php), and [tests/e2e/builder-field-names-cache.js](../../tests/e2e/builder-field-names-cache.js) against a real site. Manual checks: [docs/qa-guide/builder-field-list-cache.md](../qa-guide/builder-field-list-cache.md).

### `{prefix}nx_entries` — per-item data

The individual items a notification cycles through — each sale, review, comment, form submission, or popup/exit-intent form entry.

| Column | Type | Notes |
| --- | --- | --- |
| `entry_id` | bigint unsigned, PK, auto_increment | |
| `nx_id` | bigint unsigned, nullable | Owning notification. Indexed. |
| `source` | varchar(55) | Extension source. Indexed. |
| `entry_key` | varchar(255) | Dedup key (order id, username, timestamp, …). |
| `data` | longtext | Serialized entry payload. |
| `created_at` / `updated_at` | timestamp | |

Popup and exit-intent form submissions (`source IN ('popup_notification','exit_intent_custom')`) are stored here too and surfaced in the admin Feedback Entries screen — see `Core\Rest\Popup` and [../api/rest-endpoints.md](../api/rest-endpoints.md).

### `{prefix}nx_stats` — analytics

Daily view/click counters per notification.

| Column | Type | Notes |
| --- | --- | --- |
| `stat_id` | bigint unsigned, PK, auto_increment | |
| `nx_id` | bigint unsigned, nullable | Owning notification. Indexed. |
| `views` | varchar(55) (default 0) | View count for the day. |
| `clicks` | varchar(55) (default 0) | Click count for the day. |
| `created_at` | date | The day the row aggregates. |

Counters are bumped by `Database::update_analytics()` / `Core\Analytics`; the analytics REST endpoints read and reset them.

Views are counted on the server, inside the front-end `notice` request: `Analytics::insert_views()` runs on `nx_filtered_data` (and on `nx_filtered_data_press_bar` for bars) and updates one row per notification shown. Clicks come from the browser through the `/analytics` route. Both go through `Analytics::insert_analytics()`, which writes nothing when **Enable Analytics** (`settings.enable_analytics`) is off. In that state the Analytics page, the dashboard widget, the report email and the click route are off too, so nothing reads the rows. Before this, views were still written with analytics off: one update per notification on every `notice` request.

Record analytics only through `insert_analytics()`, so the setting, `analytics_from` and the bot filter keep applying. Tests: [tests/test-analytics-disabled.php](../../tests/test-analytics-disabled.php), [tests/e2e/analytics-disabled.js](../../tests/e2e/analytics-disabled.js).

`Database` also exposes generic helpers (`insert_post`, `update_post`, `get_posts`, `delete_posts`, `get_where_query`, `serialize_data`/`unserialize_data`) that operate on these tables and are used throughout the plugin. Query building also uses the `wpdeveloper/query-builder` package (`Database::query()`).

## Auxiliary post types (Elementor / Gutenberg bodies)

Some Types let you design the notification body in Elementor or the block editor. Those designs are stored as small, non-public CPTs — they are *not* the notification records themselves:

- `nx_bar` and `nx_bar_eb` (Gutenberg) — registered by `Extensions\PressBar\PressBar::register_post_type()` for the Notification Bar.
- `nx_exit_intent` — registered by `Extensions\ExitIntent\ExitIntentNotification::register_post_type()` for the Exit Intent popup.

Each notification row references its design post via an `elementor_id` (or similar) stored in the `nx_posts` `data` column.

## Settings storage

Plugin settings are delegated to the `wpdeveloper/lib-settings` package, initialized in the root singleton with `key=notificationx`, `store=options`, `auto_commit=true` ([../../includes/NotificationX.php](../../includes/NotificationX.php)). Settings therefore live in the standard `wp_options` table under the `notificationx` option, accessed via `Settings::get_instance()->get('settings.…')` / `->set(…)`.

Module activation is settings-driven: each Type/Extension declares a `$module` key, and a module toggled off in settings is never registered. A handful of bookkeeping options are also written directly to `wp_options` — `nx_db_version`, `nx_free_installed_version` (and `nx_free_version`, the same marker under the name older versions use), `nx_builder_cache_generation`, `nx_admin_notice_close`, `notificationx_milestone_level`, `nx_initial_popup_dismissed`, and the legacy `notificationx_settings` / `notificationx_data` (pre-migration).

## Migrations & upgrades

Two classes handle schema and data transitions, both driven by [../../includes/Core/Upgrader.php](../../includes/Core/Upgrader.php) on every load (see [plugin-lifecycle.md](plugin-lifecycle.md)):

- **Schema** — when `nx_db_version` is missing or older than `Database::$version`, `Create_DB()` re-runs and the option is updated. A newer stored value is left alone: it means a server with a newer plugin version shares this database.
- **Legacy data** — [../../includes/Core/Migration.php](../../includes/Core/Migration.php) runs once for sites coming from `< 2.0.0`. It reads the old `post_type = 'notificationx'` rows and their `_nx_meta_*` post meta, maps each legacy Type (`conversions`, `comments`, `reviews`, `download_stats`, `press_bar`, `form`, `email_subscription`, `page_analytics`, `custom`, …) into the new `nx_posts`/`nx_entries`/`nx_stats` shape, and re-schedules crons for pull-based sources. Old options (`notificationx_settings`, `notificationx_data`) are migrated into the new settings store; the destructive delete of the old CPT rows is currently left commented out.
- **Point fixes** — e.g. `Upgrader::migrate_for_donation()` rewrites a donation template tag for sites `<= 2.8.0`.

## Source
- [../../includes/Core/PostType.php](../../includes/Core/PostType.php)
- [../../includes/Core/Database.php](../../includes/Core/Database.php)
- [../../includes/Core/Migration.php](../../includes/Core/Migration.php)
- [../../includes/Core/Upgrader.php](../../includes/Core/Upgrader.php)
- [../../includes/Admin/Entries.php](../../includes/Admin/Entries.php)
