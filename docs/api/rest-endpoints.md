# REST Endpoints

The admin SPA, the public popup runtime, and third-party integrations all talk to the server over the WordPress REST API. This page enumerates every route registered by the plugin.

## Namespace & registration

The base namespace is **`notificationx/v1`** (`notificationx` + version `1`, from `REST::_namespace()` in [../../includes/Core/REST.php](../../includes/Core/REST.php)).

`REST` is instantiated from the root singleton. Its constructor spins up the per-area controllers in [../../includes/Core/Rest/](../../includes/Core/Rest/) — `Posts`, `Integration`, `Entries`, `Analytics`, `BulkAction`, `Popup`, `PreviewPages` — and registers its own routes on `rest_api_init`. Each controller registers its own routes on `rest_api_init` as well. One legacy route also registers under the un-versioned `notificationx` namespace as a Zapier fallback.

Method mapping (WordPress `WP_REST_Server` constants): `READABLE` = GET, `CREATABLE` = POST, `EDITABLE` = POST/PUT/PATCH, `DELETABLE` = DELETE.

## Endpoints

All routes below are under `/notificationx/v1` unless noted. Permission column names the `permission_callback`; the underlying capability is in parentheses (see [Auth & nonces](#auth--nonces)).

### Core — `includes/Core/REST.php`

| Method | Route | Permission | Purpose |
| --- | --- | --- | --- |
| GET | `/builder` | `read_permission` (`read_notificationx`) | Builder field schema (`PostType::get_localize_scripts()`). |
| POST | `/core-install` | `activate_plugin_permission` (`install_plugins`/`activate_plugins`) | Install/activate a companion plugin. |
| POST/PUT/PATCH | `/elementor/import` | `edit_permission` (`edit_notificationx`) | Create an Elementor bar design (`nx_bar`). |
| POST/PUT/PATCH | `/elementor/remove` | `edit_permission` | Delete the linked Elementor bar post. |
| POST/PUT/PATCH | `/gutenberg/import` | `edit_permission` | Create a Gutenberg bar design. |
| POST/PUT/PATCH | `/gutenberg/remove` | `edit_permission` | Delete the linked Gutenberg bar post. |
| POST/PUT/PATCH | `/exit-intent/elementor/import` | `edit_permission` | Create an Elementor exit-intent design (`nx_exit_intent`). |
| POST/PUT/PATCH | `/exit-intent/elementor/remove` | `edit_permission` | Delete the linked exit-intent post. |
| POST/PUT/PATCH | `/reporting-test` | `settings_permission` (`edit_notificationx_settings`) | Send a test analytics report email. |
| POST/PUT/PATCH | `/entries-mail-test` | `settings_permission` | Send a test entries-mail-receiver email. |
| POST/PUT/PATCH | `/settings` | `settings_permission` | Save plugin settings. |
| POST/PUT/PATCH | `/miscellaneous` | `settings_permission` | Misc settings hook (`nx_rest_miscellaneous`). |
| POST/PUT/PATCH | `/get-data` | `read_permission` | AJAX-select / source data lookup (`get_data`). |
| POST/PUT/PATCH | `/notice` | `__return_true` (public) | **Frontend**: returns resolved notifications for the current page (`FrontEnd::get_notifications_data()`). Each requested ID is checked first and only ever removed (`Core\NoticeAccess`); notifications with page or login rules need `nx_token`. `all_active` (Cross Domain Notice settings snippet) gets the server's own list. See [notice request checks](../features/notice-request-checks.md). |
| POST | `/notice-token` | `edit_permission` (`edit_notificationx`) | **Admin**: `{ "token": "…" }` signing exactly the given `ids` that exist; used by the row and bulk Cross Domain Notice copy actions. |
| GET | `/delete-cookies` | `__return_true` (public) | Clears server-side cookies. |
| POST/PUT/PATCH | `/import` | `edit_permission` | Import notifications (`ImportExport::import`). |
| POST/PUT/PATCH | `/export` | `edit_permission` | Export notifications (`ImportExport::export`). |
| POST/PUT/PATCH | `/admin-notice-close` | `read_permission` | Persist dismissal of a dashboard admin notice. |

### Notifications CRUD — `includes/Core/Rest/Posts.php` (base `nx`)

| Method | Route | Permission | Purpose |
| --- | --- | --- | --- |
| GET | `/nx` | `read_notificationx` | List notifications (paginated, searchable, with view/click totals). |
| POST | `/nx` | `edit_notificationx` | Create a notification. |
| GET | `/nx/(?P<id>\d+)` | `read_notificationx` | Get a single notification (edit context). 404 for a missing ID. Adds `type_unavailable` (bool, not stored): true when the saved type is not registered on the site (Pro missing or older than 3.2.4, or its module off). |
| POST/PUT/PATCH | `/nx/(?P<id>\d+)` | `edit_notificationx` | Update a notification (`PostType::save_post`). `409 nx_type_unavailable` when the request changes the type of a notification whose saved type is not registered (`PostType::check_type_change()`, since 3.3.4). |
| DELETE | `/nx/(?P<id>\d+)` | `edit_notificationx` | Delete a notification. |

### Integrations — `includes/Core/Rest/Integration.php` (base `notification`)

| Method | Route | Permission | Purpose |
| --- | --- | --- | --- |
| POST/PUT/PATCH | `/api-connect` | `settings_permission` | Connect an integration (routes to `Extension::connect()` / `nx_api_connect_{source}`). |
| GET | `/notification/(?P<id>\d+)` | `__return_true` (validates `api_key`) | Verify a notification exists for the given site key. |
| POST | `/notification/(?P<id>\d+)` | `__return_true` (validates `api_key`) | Receive an integration webhook (`nx_api_response_success[_{source}]`). |
| GET/POST | `notificationx/notification/(?P<id>\d+)` | `__return_true` | Legacy un-versioned Zapier fallback (same handlers). |

`api_key` must equal the site's random integration key (`Integration::get_api_key()`, option `nx_integration_api_key`, shown in the Zapier / IFTTT settings) — this is how webhook sources (Zapier and similar) authenticate without a WP login. The old `md5(home_url())` key is accepted only for 14 days after the upgrade that introduced the random key, and only on sites that had Zapier / IFTTT notifications then (`Integration::maybe_seed_from_upgrade()`); a window opened by an earlier version is closed on the next update; every accepted legacy request is recorded in `nx_integration_legacy_key_last_used_at` and shown in an admin notice. `save_response()` strips `api_key` from the payload, runs `sanitize_text_field()` over every value, fires `nx_api_response_success_{source}` only when the id resolves to a notification, and always fires the generic `nx_api_response_success` (IFTTT listens there), so an unknown id is not an error. Tests: `tests/test-security-integration-key.php` (seeding rules), `tests/test-security-integration-key-rest.php` (dispatched requests on both routes); manual plan in [../qa-guide/integration-legacy-key.md](../qa-guide/integration-legacy-key.md).

### Entries — `includes/Core/Rest/Entries.php`

| Method | Route | Permission | Purpose |
| --- | --- | --- | --- |
| GET | `/regenerate/(?P<nx_id>[0-9]+)` | `check_permission` (`edit_notificationx`) | Regenerate a notification's entries. |
| GET | `/reset/(?P<nx_id>[0-9]+)` | `check_permission` | Reset a notification's analytics. |

### Analytics — `includes/Core/Rest/Analytics.php` (base `analytics`)

| Method | Route | Permission | Purpose |
| --- | --- | --- | --- |
| POST/PUT/PATCH | `/analytics` | `can_insert_analytics` (setting `enable_analytics`) | **Frontend**: record a click or view. Counted only for an ID that passes the same check as `/notice` (no token needed) and at most 20 times a minute per visitor and notification (`nx_analytics_rate_limit`); the reply is the same either way. |
| POST/PUT/PATCH | `/analytics/get` | `can_read_analytics` (`read_notificationx_analytics` + setting) | Fetch aggregated stats for a date range. |

### Bulk actions — `includes/Core/Rest/BulkAction.php` (base `bulk-action`)

| Method | Route | Permission | Purpose |
| --- | --- | --- | --- |
| POST/PUT/PATCH | `/bulk-action/delete` | `edit_notificationx` | Delete many by `ids`. |
| POST/PUT/PATCH | `/bulk-action/regenerate` | `read_notificationx` | Regenerate many. |
| POST/PUT/PATCH | `/bulk-action/enable` | `edit_notificationx` | Enable many. |
| POST/PUT/PATCH | `/bulk-action/disable` | `edit_notificationx` | Disable many. |
| POST/PUT/PATCH | `/bulk-action/reset` | `edit_notificationx` | Reset analytics for many. |

### Popup / Feedback entries — `includes/Core/Rest/Popup.php`

These handle popup **and** exit-intent form submissions (`source IN ('popup_notification','exit_intent_custom')`), stored in `nx_entries`.

| Method | Route | Permission | Purpose |
| --- | --- | --- | --- |
| POST | `/popup-submit` | `__return_true` (public) | **Frontend**: accept a popup/exit-intent form submission. Only for a notification whose source is in `Popup::form_sources()` (`popup_notification`, `exit_intent_custom`), enabled or disabled; any other ID gets `404`. Rate-limited per visitor address and popup: over the limit the reply is `429` with the same `{success, message}` body and a `Retry-After` header, and nothing is saved. Submissions don't count toward the Cache Limit. |
| GET | `/feedback-entries` | `read_notificationx` | List submissions (paginated, searchable). |
| DELETE | `/feedback-entries/(?P<id>\d+)` | `edit_notificationx` | Delete one submission. |
| POST | `/feedback-entries/bulk-delete` | `edit_notificationx` | Delete many submissions by `ids`. |
| POST | `/feedback-entries/export` | `read_notificationx` | Export submissions as CSV. |
### Builder Preview pages — `includes/Core/Rest/PreviewPages.php` (base `preview/pages`)

| Method | Route | Permission | Purpose |
| --- | --- | --- | --- |
| GET | `/preview/pages` | `can_search` (`edit_notificationx`) | Available from Free 3.4.0. The Preview's page picker. `search` (optional) matches titles; `url` (optional) names that page (the Preview's default page) in `current`. Returns `items`: `id`, `title`, `type`, `type_label`, `status`, `password`, `public` (published, no password, viewable type), `front`, `url` (the permalink, or the preview link for drafts, scheduled and pending posts). Up to 8 per post type; the front page first when there's no search. Drafts, scheduled, pending and private posts only when the user can `read_post` each one. Post types: public and searchable, no attachments; filter `nx_preview_page_post_types`. It lists pages only: the preview itself is still the nonce-checked POST. |

### Why isn't it showing? — `includes/Core/WhyNotShowing.php`

| Method | Route | Permission | Purpose |
| --- | --- | --- | --- |
| GET | `/why-not-showing/(?P<id>\d+)` | `edit_notificationx` | The reasons one notification may not appear: `{ id, title, reasons[], browser }`. Each reason has `key`, `level` (`blocked`, `limited`, `note`, `ok`), `title`, `detail`, `fix` (`{label, url}` or `null`). `browser` lists the cookie, localStorage and sessionStorage keys the front end writes when this notification is closed, so the admin screen can check the admin's own browser. Read-only, `Cache-Control: no-store`, `404` for an unknown id. See [../features/why-not-showing.md](../features/why-not-showing.md). |

## Auth & nonces

**Custom capabilities.** Permission callbacks check NotificationX-specific caps rather than raw WP caps: `read_notificationx`, `edit_notificationx`, `edit_notificationx_settings`, and `read_notificationx_analytics`. These are mapped onto roles by `WPDRoleManagement` using the settings role map (see [../architecture/plugin-lifecycle.md](../architecture/plugin-lifecycle.md)). A few endpoints instead require core WP caps (`install_plugins` / `activate_plugins` for `/core-install`).

**Public endpoints.** `/notice`, `/analytics`, `/delete-cookies`, `/popup-submit`, and the `/notification/{id}` integration routes use `permission_callback => '__return_true'` because they serve unauthenticated visitors. The integration routes compensate with the random `api_key` check (see above); `/popup-submit` sanitizes each input field and accepts entries only for `popup_notification` / `exit_intent_custom` notifications. Before that check, anyone could post an entry into any campaign (for example a WordPress.org Reviews campaign), and the inline shortcode rendered it as HTML (Wordfence report against <= 3.3.3). Keep the route public: restrict it by source, never by capability. Do not add an enabled-status check: the Elementor "NX Form" widget can be bound to a disabled popup, and form-source entries are never rendered on the public site.

**`/popup-submit` limits** (`PopupNotification`, free x.x.x):
- **Rate limit.** At most `SUBMIT_RATE_LIMIT` (30) submissions per `SUBMIT_RATE_WINDOW` (600 s) from one visitor address to one popup; the window starts with the first submission. It only counts requests that pass the not-found and source checks. Refused submissions count too, but don't make the window longer.
  - The counter is atomic, so submissions sent at the same moment can't get past the limit: with a persistent object cache it uses `wp_cache_add()` / `wp_cache_incr()`; otherwise one SQL statement in the options table (`INSERT … ON DUPLICATE KEY UPDATE` with `LAST_INSERT_ID(expr)`), in rows named like transients so WordPress' expired-transient clean-up removes them. If the database refuses that statement, a plain transient counter (not atomic) is used.
  - Over the limit: `429` with `{success: false, message}` and `Retry-After`. No entry is saved and no Entries mail is sent.
  - The address is `REMOTE_ADDR` only (forwarded headers can be set by anyone). An IPv6 address counts by its /64; an IPv4-mapped one counts as IPv4.
  - Filters: `nx_popup_submit_rate_limit` (`$limit, $nx_id`; 0 or less turns the limit off), `nx_popup_submit_rate_window` (`$seconds, $nx_id`), `nx_popup_submit_client_ip` (for sites behind a proxy or CDN that doesn't pass the real address on).
- **Lengths.** `message` 5000, `name` 255, `title` 500, `theme` 100 characters; longer values are cut, never refused. An `email` over 254 characters is dropped and the rest of the submission kept. Filter: `nx_popup_submit_max_lengths`.
- **Cache Limit.** Submissions are leads, saved through `save_submission()` (the `nx_can_entry_popup_notification` filter still decides) without the `Limiter` clean-up, so the Cache Limit never removes them. Owners delete or export them on the Feedback Entries screen. For display entries, the Cache Limit clean-up removes the oldest by the entry's own time (`ORDER BY created_at, entry_id`); a first load can insert the newest entry first, so `entry_id` alone isn't the age.

**Nonces & localized data.** The admin SPA authenticates with a standard `wp_rest` nonce. `REST::rest_data()` supplies the client with `root` (REST URL), `namespace`, `nonce` (`wp_create_nonce('wp_rest')`), and `omit_credentials`, filtered through `nx_rest_data`.

**Optional REST hardening.** When the `enable_rest_api` setting is on, `REST` hooks `rest_authentication_errors` (999) to still allow the public `/notice`, `/analytics`, and `/delete-cookies` routes through even if the site otherwise restricts REST access, and excludes those (plus `/send-rating`) from bbPress restriction. A `jwt_auth_whitelist` filter lists the plugin's own routes for the JWT Auth plugin, plus four `license/*` routes that are **transitional**. Those routes are registered by Pro (into this namespace) and Pro now whitelists all six itself in `NotificationXPro\Core\REST::jwt_whitelist()`. Free keeps its four for one release only, because Free auto-updates from wp.org while Pro updates through the licensed channel — so a site normally runs new Free against old Pro, which has no override. Remove them from here once that Pro release has propagated.

## Source
- [../../includes/Core/REST.php](../../includes/Core/REST.php)
- [../../includes/Core/Rest/Posts.php](../../includes/Core/Rest/Posts.php)
- [../../includes/Core/Rest/Integration.php](../../includes/Core/Rest/Integration.php)
- [../../includes/Core/Rest/Entries.php](../../includes/Core/Rest/Entries.php)
- [../../includes/Core/Rest/Analytics.php](../../includes/Core/Rest/Analytics.php)
- [../../includes/Core/Rest/BulkAction.php](../../includes/Core/Rest/BulkAction.php)
- [../../includes/Core/Rest/Popup.php](../../includes/Core/Rest/Popup.php)
- [../../includes/Core/Rest/PreviewPages.php](../../includes/Core/Rest/PreviewPages.php)
- [../../includes/Core/WhyNotShowing.php](../../includes/Core/WhyNotShowing.php)
