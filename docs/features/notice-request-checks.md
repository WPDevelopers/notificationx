# Notice request checks (`notice`, `analytics`, `nx_token`)

The front end, on the site itself or on another site through Cross Domain Notice, asks the public `notice` route for the notifications it should show, by ID. The page render chose those IDs with the page's own context (location rules, login state, roles). A REST request doesn't have that context, so the route checks each requested ID against the notification's own settings, and uses a signed ID list for the rules only the page render can check.

## The check (`Core\NoticeAccess`)

| Step | Rule |
| --- | --- |
| Every requested ID | Kept only when the notification exists, is enabled, is published (its scheduled time has come), is inside its **Schedule** (daily, weekly or custom; `NotificationBar::outside_schedule()`), its source and theme can be rendered (Pro sources need Pro), an Exit Intent popup is not past its end date, and the visitor's country matches its **Country Targeting** (`Targeting::country_excluded()`, the same rule as the page). |
| Page or login rules | A notification whose **Show On** is not "Show Everywhere", whose **Display For** is logged-in or logged-out users, or whose **Set Target Audience** names roles, is kept only when the request's `nx_token` covers its ID and was made after those rules last changed (saved in `nx_rules_changed_at` when a save changes them). |
| Never added | The check only removes IDs. A missing, empty or invalid token removes the notifications with page or login rules and nothing else; it never makes the route serve more than was asked for. |
| `all_active` | The Cross Domain Notice settings snippet asks for `all_active`; the server picks the list itself, as before. |

## The signed ID list (`Core\AudienceToken`)

The sorted, de-duplicated IDs and the time the token was made, as base64url JSON, a dot, and an HMAC-SHA256 of that text with a key derived from `wp_salt( 'nonce' )`. It names no visitor, so full-page caches keep working, and it does not expire. It stops covering a notification whose page or login rules change after it was made (the page or snippet then needs a refresh or a new copy), and changing the site's salts invalidates all tokens.

| Where the token comes from | How |
| --- | --- |
| Page render | `FrontEnd::sign_localize_data()` runs last on `nx_frontend_localize_data` (`PHP_INT_MAX`) and adds `rest.nx_token` for the page's ID groups (`global`, `active`, `pressbar`, `gdpr`, `popup`, `exit_intent`, `shortcode`), so IDs Pro adds are covered. Data without ID lists, and `all_active` data, get no token. |
| Row and bulk **Cross Domain Notice** copy actions | The admin asks `POST /notice-token` (needs `edit_notificationx`) for a token for exactly the copied IDs and puts it in the snippet's `rest.nx_token`. The row action asks when its menu opens and the bulk action while "Cross Domain Notice" is the chosen action and for the selected rows, so the copy itself stays in the click (the bulk action asks again only if the selection just changed). Without the right, or if the request fails, the snippet is copied without a token. |
| Front-end requests | `nxHelper.getPath()` adds `nx_token` to every request URL. |

## `analytics`

`POST /analytics` counts a click or view only for an ID that passes the check above; no token is needed, so cached pages and old snippets keep counting. `type` is `clicks` or `views` (missing means clicks, as before); other values are not counted. Each visitor (address, IPv6 by /64) is counted at most 20 times a minute per notification (`nx_analytics_rate_limit`, `nx_analytics_rate_window`, `nx_analytics_client_ip`). Requests the **Analytics** settings would not count (bots, excluded users) are skipped before the limit. With a persistent object cache the limit uses one atomic counter per visitor and notification; without one, one short-lived transient per visitor holds all its counts (not atomic, so a burst of parallel requests can pass the limit slightly). The reply is `{"success":true}` in every case, and **Enable Analytics** still turns the route off.

## After updating

| What | Result |
| --- | --- |
| Pages on the site | Work as before. **Pages cached before the update** have no token: notifications with page or login rules show again once the page cache is refreshed. |
| Cross Domain Notice settings snippet (`all_active`) | Works as before. |
| Row or bulk snippets copied before the update | Notifications without page or login rules work as before. **Notifications with page or login rules need the snippet copied again.** |
| Analytics | Counted as before, within the limit. |

**Release note:** "Notifications with page, login or role rules: Cross Domain Notice snippets copied before this update need to be copied again from NotificationX, and pages cached before the update show them again once the page cache is cleared. Other notifications and the settings-page snippet keep working."

## Tests

- `tests/test-notice-analytics-checks.php`: plain, disabled, unknown, scheduled, out-of-schedule and country-targeted IDs; tokens made before a rules change; each page or login rule with no, empty, foreign, altered and covering tokens; IDs never added; `all_active`; the page data; the token route (rights, existing IDs only); analytics (no token, failed checks, types, the limit, its storage and its filter, uncounted requests, analytics off).
- `tests/test-audience-token.php`: the token (round trip, order, malformed or altered tokens).
- `tests/js/frontend/request-token.test.js`, `tests/js/admin/notice-token.test.js`: `getPath()` adds the token; the copy actions fetch and place it.
