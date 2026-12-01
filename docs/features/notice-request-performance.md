# Frontend `/notice` request performance (issue #214)

What issue #214 reported, what was measured, what has been fixed, and what is still open. Written 2026-11-12, updated 2026-12-01.

Short version:

- Free 3.4.0 (branch `fix/214-builder-field-names-cache`) fixed three causes of slowness inside the request handler.
- A second measurement on 2026-12-01 showed that the handler is not what a visitor of a Cross Domain Notice page waits for. The wait is two full WordPress requests: the browser's CORS preflight and the POST.
- Branch `fix/214-notice-get-cross-domain` removes the preflight: a page on another origin sends one GET. See [Step 1](#step-1-one-get-for-pages-on-another-origin).
- Caching of the response and the server-side proxy from the issue are not built. See [What is left](#what-is-left).

## The issue

Every frontend page with active notifications sends:

```
POST /wp-json/notificationx/v1/notice/?frontend=true
```

Issue [#214](https://github.com/WPDevelopers/notificationx/issues/214) reported two problems:

1. **No caching.** `FrontEnd::get_notifications_data()` runs the notification and entries queries on every call, and the route is POST only, so browsers and CDNs cannot cache it.
2. **Cross Domain Notice exposes the source site.** With the Pro cross-domain snippet each visitor's browser calls the source site's REST API directly. Visitors can see the source domain and the request payload, and every page view on every consuming site reaches the source site.

The reported impact was one uncached PHP + MySQL request on the source site per page view, with a time to first byte of about 0.85 s.

The issue proposed three changes:

1. Make the request a GET with `Cache-Control` headers.
2. Cache the response internally (transient or object cache) with a TTL per type, a "last good" copy, cache clearing and a rebuild lock.
3. In Pro, fetch Cross Domain notices on the consuming site's server and serve them from its own domain.

## What was measured

### Production

Requests to a production source site from outside, on 2026-11-12, alternating between the two kinds, time to first byte:

| Request | Median | Range |
| --- | --- | --- |
| Empty (no IDs, so NotificationX runs no queries) | 0.64 s | 0.50–0.91 s |
| Full (`all_active`, as the Cross Domain snippet sends it) | 1.61 s | 1.05–2.30 s |

- The request is slower than the issue said: about 1.6 s, not 0.85 s.
- The NotificationX handler costs about 1 s (60%). WordPress boot costs about 0.64 s (40%).
- The response is 106 KB uncompressed. Most of it is notification settings; the entries are small.
- The responses were the same from one request to the next, apart from one field: `expire_time` moved forward with each request and always equalled the request time plus 7 days. That field's default is computed when the builder fields are built, so the builder fields were being rebuilt on every request there. See [fix 1](#fix-1-the-field-list-no-longer-depends-on-the-large-builder-cache).

### Production, second measurement (2026-12-01)

The source site still ran free 3.3.5, so these numbers are from before the fixes of 3.4.0.

**What the consuming sites really send.** None of the eight consuming sites sends `all_active`. Each asks for one notification ID. So the "Full" row above is the worst case, not what a visitor triggers.

One notification ID, ten pairs alternating with the empty request, time to first byte:

| Request | Median | Range |
| --- | --- | --- |
| Empty | 0.71 s | 0.57–1.17 s |
| One ID | 0.73 s | 0.64–1.82 s |

- The handler costs about 0.1 s or less for one notification. The response is 19 to 28 KB.
- The measurement is noisy (single requests ranged from 0.6 to 2.2 s), so "0.1 s or less" is as exact as it gets from outside.

**Where the 0.7 s of an empty request goes.** Probes on one reused connection, six rounds, medians:

| Probe | What runs | Time |
| --- | --- | --- |
| Static file from the CDN cache | Edge only | 0.065 s |
| Static file with a cache-busting query | Origin web server, no PHP | 0.344 s |
| A PHP file that does not load WordPress | PHP | 0.343 s |
| Empty `/notice` POST | Full WordPress request | 0.584 s |

- About 0.13 s is the TCP and TLS handshake of a new connection.
- About 0.28 s is the trip from the load balancer edge to the origin server. This depends on where the visitor is.
- About 0.24 s is WordPress boot plus REST. Starting PHP costs nothing measurable.

**The preflight.** The runtime sent the request as a POST with `Content-Type: application/json`. From a page on another origin the browser must first ask permission with an `OPTIONS` request (a CORS preflight). The source site answered it in 0.59 s, the same as an empty POST: a second full WordPress request. Its answer had no `Access-Control-Max-Age`, so browsers repeated it after 5 seconds. A visitor therefore waited for about 1.2 to 1.4 s, not 0.7 s.

### Local

Copy of a development database, WooCommerce sales notifications, median of 40 requests, milliseconds:

| Data | Total | WP boot | Handler | Entries SQL | Per-entry loop |
| --- | --- | --- | --- | --- | --- |
| Empty request | 74 | 72 | 0 | 0 | 0 |
| 1 notification × 20 entries | 114 | 74 | 37 | 0.9 | 28 |
| 5 × 100 | 193 | 75 | 116 | 6.5 | 92 |
| 10 × 100 | 301 | 81 | 213 | 12.7 | 168 |

- The entries query that the issue blamed is cheap: 1 to 13 ms.
- For WooCommerce sources the time went into a product check that ran for every stored entry. See [fix 3](#fix-3-woocommerce-entries-load-each-product-once-per-request).
- The same handler and boot are far slower on production than the code alone explains, which pointed to something specific to that server. That turned out to be the builder field cache.

## What this branch fixes

Three commits, each with its own tests, end-to-end script, QA guide and docs. None of them changes what a visitor sees.

| Commit | Fix | Who benefits |
| --- | --- | --- |
| `f0826a3a` | The field list no longer depends on the large builder cache | Sites whose cache cannot keep a value of about 840 KB. This is the likely cause of the 1 s on production. |
| `0c6fd9bf` | No views are written while analytics is off | Sites with **Enable Analytics** off |
| `d3b54348` | WooCommerce entries load each product once per request | Sites with WooCommerce sources |

### Fix 1: the field list no longer depends on the large builder cache

**Cause.** `normalize_post()` runs for every notification that is read. It needs the builder's field list (name, type, default), which it took from the `nx_builder_fields` transient: the whole builder config, about 840 KB serialized. A store that cannot keep a value that large, for example an object cache with a 1 MB item limit, returns nothing, and the whole config was then rebuilt **for each notification on each request**.

**Change.** The field list has its own transient, `nx_builder_field_names` (about 90 KB), written together with the builder fields so both expire together. It is loaded once per request and kept in memory per site ID. The frontend no longer reads `nx_builder_fields`. The list is dropped whenever `nx_builder_fields` is deleted or replaced, so existing code that clears the cache needs no change.

**Effect**, `/notice` handler with 3 notifications, local:

| State of the cache | Before | After |
| --- | --- | --- |
| Working | 10 ms | 3 ms |
| The large value is not kept | 579 ms | 3 ms |
| Nothing is kept | 579 ms | 114 ms |

The response, the field list and the normalized notifications are identical to before.

**Limit.** A site where no cache value is kept at all still rebuilds the config once per request (114 ms above). That is a broken object cache and is outside the plugin.

Details: [../architecture/data-storage.md](../architecture/data-storage.md#the-field-list-cache). Code: `NotificationX::get_field_names()`, `get_tab()`, `forget_field_names()` in [includes/NotificationX.php](../../includes/NotificationX.php).

### Fix 2: no views are written while analytics is off

**Cause.** Views are counted on the server inside the `/notice` request. With **Enable Analytics** off, the Analytics page, the dashboard widget, the report email and the click route are all off, so nothing reads the stats. Views were written anyway: one row update per notification on every request.

**Change.** `Analytics::insert_analytics()` writes nothing when the setting is off.

**Behaviour change.** A site that turns analytics off and later on again no longer has views for the time it was off. Before, that period held views with no clicks.

Code: [includes/Core/Analytics.php](../../includes/Core/Analytics.php).

### Fix 3: WooCommerce entries load each product once per request

**Cause.** `WooCommerce::entry_display()` hides an entry whose product is gone or not published. It runs for every stored entry of a notification, before `display_last` cuts the list, and it called `wc_get_product()` each time. A notification stores up to 100 entries, usually of the same few products. With 5 notifications of 100 entries that was about 85 ms of a 117 ms handler.

**Change.** The answer is kept per product ID for the rest of the request, in a static shared by every WooCommerce source, and cleared when a post changes status or is deleted. `wc_get_product()` still decides, so which entries are hidden does not change.

**Effect.** On a real site a request with 40 entries went from 35 product loads to 3. In a prototype with the same logic the handler for 5 × 100 went from 117 ms to 56 ms with the same response.

**Not taken.** Checking with `get_post_status()` in place of `wc_get_product()` is faster still (31 ms), but it bypasses WooCommerce's own filters and product classes, so it was left out.

Code: [includes/Extensions/WooCommerce/WooCommerce.php](../../includes/Extensions/WooCommerce/WooCommerce.php). Details: [../extensions/woocommerce.md](../extensions/woocommerce.md).

## Step 1: one GET for pages on another origin

Branch `fix/214-notice-get-cross-domain`. It removes the preflight and changes nothing else.

**Server** ([includes/Core/REST.php](../../includes/Core/REST.php)):

- The `/notice` route also accepts GET. `REST::notice_get_params()` gives the query string the types that the JSON body has (`global=12,15` becomes a list of integers, `all_active=false` becomes `false`), so a GET returns what the same POST returns.
- A GET counts views inside the request, as the POST does.
- A GET answer carries WordPress's no-cache headers (`Cache-Control: no-cache, must-revalidate, max-age=0, no-store, private`). A cached copy would lose views and show old entries.
- The preflight answer for `/notice` and `/analytics` carries `Access-Control-Max-Age: 600` (filter `nx_rest_preflight_max_age`). This helps the requests that are still POSTs: clicks, and runtimes older than this change.
- The POST route, and what it returns, is unchanged. Origin handling is unchanged: every request still reaches PHP, so an origin allow list on the source site keeps working.

**Runtime** ([nxdev/notificationx/frontend/core/noticeRequest.ts](../../nxdev/notificationx/frontend/core/noticeRequest.ts)):

- When the REST root is on another origin than the page, the request is a GET with the data in the query string and no custom header. The browser sends that without a preflight.
- On the site itself the request stays a POST. There is no preflight to save there, and a POST is never cached by a host or a cache plugin.
- A source site that runs an older NotificationX answers the GET with 404. The runtime then sends the POST and remembers that for a day in `localStorage` (`nx_notice_post:<REST root>`). Any other failed GET also falls back to the POST, without being remembered.
- A URL longer than 1,900 characters (a very long page title) goes by POST.
- `rest.notice_method` set to `"POST"` or `"GET"` overrides the choice: through the `nx_rest_data` filter, or edited into a pasted snippet.

**Expected effect on a Cross Domain Notice page:** one full WordPress request per page view in place of two. On the measured source site that is about 0.7 s in place of 1.2 to 1.4 s. Not yet measured on production.

**Order of updates.** Consuming sites and the source site may update in any order. A new runtime against an old source site costs one extra request per visitor per day (the 404).

**Known limit.** A host or plugin that caches REST GET answers in spite of `no-store` would lose views and show old entries on consuming pages. Set `notice_method` to `POST` there.

QA guide: [../qa-guide/notice-get-cross-domain.md](../qa-guide/notice-get-cross-domain.md).

### Decisions already taken for the next step

Asked on 2026-12-01, to be built when a cache in front of the source site can cache REST GET answers. Until then they do not apply.

- **Views** move to their own request and are counted when the notifications are fetched, as today.
- **Origin** stays restricted: the answer names the calling origin with `Vary: Origin`, and the cache must key on `Origin`.
- **Lifetime** of a cached answer: 60 seconds.

## How much of the issue is fixed

| From the issue | Status |
| --- | --- |
| The request is slow on the source site | **Partly fixed.** 3.4.0 fixed the handler for requests with many notifications (`all_active`). Step 1 removes one of the two WordPress requests a cross-domain page view costs. |
| WordPress boot (about 0.24 s) and the trip to the origin (about 0.28 s) | **Not fixed.** Only a cache in front of PHP removes them. |
| No caching of the response | **Not done.** |
| Route is POST only | **Done in step 1** for pages on another origin; without cache headers. |
| Cross Domain exposes the source site and its payload | **Not done.** |
| Every page view reaches the source site | **Not done.** |

Acceptance criteria of the issue:

| # | Criterion | Status |
| --- | --- | --- |
| 1 | The frontend notice request is a GET with cache headers | Half done in step 1: a GET for pages on another origin, marked "do not cache" |
| 2 | Repeated identical requests within the TTL do not run the entries query | Not done |
| 3 | A new conversion shows within about 1 minute; edited or disabled notifications show on the next request | Still true as today (no cache yet). With HTTP caching the second half cannot hold; see below. |
| 4 | If a rebuild fails, the last valid data is served | Not done |
| 5 | Only one rebuild per key runs at a time under load | Not done |
| 6 | With remote-source mode the browser only calls its own domain, and the source URL and payload don't appear in DevTools | Not done. The second half cannot hold; see below. |

## What is left

In the order it should be decided:

1. **Update the source site and measure again.** Run the requests from [Verifying on production](#verifying-on-production). The source site needs free 3.4.0 for the handler fixes and the release with step 1 for the GET route.
2. **Internal cache (point 2 of the proposal).** Probably not needed: one notification costs the handler about 0.1 s. If it is built, cache the built entries per notification, and keep view counting and notification selection outside the cache so analytics and targeting behave as they do now. The entries query has no hook for bulk inserts or deletes (`Entries::insert_entries()`, `delete_entries()`), so cache clearing needs those added.
3. **Cache headers on the GET (point 1).** The only plugin change that removes the boot and the trip to the origin, and only on a cache hit. It needs a cache in front of the source site that caches REST GET answers and keys on `Origin`, and the three problems under [What the proposal breaks as written](#what-the-proposal-breaks-as-written) solved. The decisions for it are recorded under [Step 1](#decisions-already-taken-for-the-next-step).
4. **Trim the notification settings in the response.** They are most of the 106 KB. Each field has to be checked against the frontend runtime before it is removed.
5. **Server-side proxy for Cross Domain (point 3, Pro).** A separate issue. It needs its own decisions: a token, forwarding the visitor's country and device to the source, a path for views and clicks, and what happens when the two sites run different versions.

Needed from other people before items 3 and 5:

- **From the source site's server:** a cache in front of the site that caches a REST GET route and keys on `Origin`. On 2026-12-01 the answer was that this will not be set up for now.
- **From the issue's author:** new wording for criteria 3 and 6.

### What the proposal breaks as written

These apply to items 2 and 3 above and are the reason they were not built in this branch.

1. **View analytics.** Views are counted inside the `/notice` request (`Analytics::insert_views` on `nx_filtered_data`). A response served from a CDN or browser cache never reaches PHP, so those views are lost. A server-side cache of the whole response skips the filter too. View counting has to move to a separate request from the browser first, and that request still costs one PHP request per page view unless views are counted less often.
2. **The response is not the same for every visitor on every site.** In `all_active` mode the server picks the notifications, and that uses country targeting. With country targeting on, a shared cache serves the wrong notifications. The cache key also needs `shortcode`, `inline_shortcode`, `addon_scripts` and, for the Google Analytics source, the page URL and title.
3. **CORS behind a shared cache.** WordPress answers with the request's `Origin` in `Access-Control-Allow-Origin` plus `Vary: Origin`. A cache that does not key on `Origin` would serve a response stored for one consuming site to another, and the browser would block it.

Two acceptance criteria cannot be met as written:

- **Criterion 3, "edited or disabled notifications show on the next request".** With `Cache-Control: public, max-age=60`, browser and CDN copies cannot be purged by a version counter. The real bound is the TTL.
- **Criterion 6, "the source URL and payload don't appear in DevTools".** Even with a server-side proxy, the entries carry image URLs and product links on the source domain, and the browser loads them. What can be hidden is the API call and the request payload.

## Tests

| Fix | PHPUnit | End-to-end (real requests, no browser) | QA guide |
| --- | --- | --- | --- |
| 1 | [tests/test-builder-field-names-cache.php](../../tests/test-builder-field-names-cache.php) (12 tests, 2 for networks), [tests/test-builder-fields-cache.php](../../tests/test-builder-fields-cache.php) | [tests/e2e/builder-field-names-cache.js](../../tests/e2e/builder-field-names-cache.js) (13 checks) | [../qa-guide/builder-field-list-cache.md](../qa-guide/builder-field-list-cache.md) |
| 2 | [tests/test-analytics-disabled.php](../../tests/test-analytics-disabled.php) (8 tests) | [tests/e2e/analytics-disabled.js](../../tests/e2e/analytics-disabled.js) (8 checks) | [../qa-guide/analytics-off-no-views.md](../qa-guide/analytics-off-no-views.md) |
| 3 | [tests/test-woocommerce-entry-visibility.php](../../tests/test-woocommerce-entry-visibility.php) (15 tests) | [tests/e2e/woocommerce-entry-visibility.js](../../tests/e2e/woocommerce-entry-visibility.js) (9 checks) | [../qa-guide/woocommerce-entry-visibility.md](../qa-guide/woocommerce-entry-visibility.md) |
| Step 1 | [tests/test-notice-get-route.php](../../tests/test-notice-get-route.php) (12 tests), Jest [tests/js/frontend/notice-request.test.js](../../tests/js/frontend/notice-request.test.js) (25 tests) | [tests/e2e/notice-get-cross-domain.js](../../tests/e2e/notice-get-cross-domain.js) (27 checks, real requests and Chrome) | [../qa-guide/notice-get-cross-domain.md](../qa-guide/notice-get-cross-domain.md) |

How to run the end-to-end scripts: [../../tests/e2e/README.md](../../tests/e2e/README.md).

Results for step 1 on 2026-12-01:

- PHPUnit, free: 517 tests pass (one is for networks only and is skipped on a single site). 11 of the 12 new tests fail against the code before the change; the twelfth guards that the POST is untouched.
- PHPUnit, Pro: 301 tests pass. Pro is not changed.
- Jest: 39 suites, 1,079 tests pass. `npm run check:bundle` passes (`frontend.js` 479.7 KB).
- [tests/e2e/notice-get-cross-domain.js](../../tests/e2e/notice-get-cross-domain.js): 27 checks pass. In Chrome a page on another origin sends one GET and no preflight.

Results for the three fixes on 2026-11-12:

- PHPUnit, free: 337 tests pass (one is for networks only and is skipped on a single site).
- PHPUnit, free, as a network (`WP_MULTISITE=1`): 5 failures, the same 5 that `dev` has (4 in `Test_Activation_Insights`, 1 in `Test_Security_Settings_Boundary`). None is new.
- PHPUnit, Pro: 68 tests pass. Pro is not changed.
- The three end-to-end scripts pass, and each fails against the code before its fix (per-entry product loads, views written with analytics off).
- [tests/e2e/release-smoke.js](../../tests/e2e/release-smoke.js): 57 sources, no failed check.

Not tested, and covered by the QA guides: a real Redis or Memcached object cache, and a running network.

`WooCommerce` is not loaded in the PHPUnit suite, so the fix 3 unit tests use a stand-in for `wc_get_product()`. The end-to-end script uses real products.

## Verifying on production

After the release is on the source site. Replace `SITE`.

**Time of the two requests.** Run each five times and take the middle value.

```sh
# Empty: WordPress boot only.
curl -s -o /dev/null -w '%{time_starttransfer}\n' -X POST -H 'Content-Type: application/json' \
  -d '{"deviceType":"desktop"}' 'https://SITE/wp-json/notificationx/v1/notice/?frontend=true'

# Full: what the Cross Domain snippet sends. Counts one view per notification when analytics is on.
curl -s -o /dev/null -w '%{time_starttransfer}\n' -X POST -H 'Content-Type: application/json' \
  -d '{"all_active":true,"deviceType":"desktop","addon_scripts":true}' 'https://SITE/wp-json/notificationx/v1/notice/?frontend=true'
```

Before the release these were 0.64 s and 1.61 s. The difference between them is the handler.

**One notification, as a consuming site asks for it.** Replace `ID` with a notification ID and `ORIGIN` with the address of a consuming site. Each request counts one view when analytics is on.

```sh
# Step 1: one GET. Must answer 200 with the notification, and "Cache-Control: ... no-store".
curl -s -D - -o /dev/null -w '%{time_starttransfer}\n' -H 'Origin: ORIGIN' \
  'https://SITE/wp-json/notificationx/v1/notice/?frontend=true&global=ID&deviceType=desktop&addon_scripts=1'

# The preflight a POST still needs. Must answer with "Access-Control-Max-Age: 600".
curl -s -D - -o /dev/null -X OPTIONS -H 'Origin: ORIGIN' -H 'Access-Control-Request-Method: POST' \
  -H 'Access-Control-Request-Headers: content-type' 'https://SITE/wp-json/notificationx/v1/notice/?frontend=true'
```

A source site that answers the preflight in its own code or in the web server may not show the `Access-Control-Max-Age` header; add it there.

**Is the builder config still rebuilt on every request?** Send the full request twice, a few seconds apart, and compare `expire_time` in the two responses:

```sh
curl -s -X POST -H 'Content-Type: application/json' -d '{"all_active":true,"deviceType":"desktop"}' \
  'https://SITE/wp-json/notificationx/v1/notice/?frontend=true' | grep -o '"expire_time":"[^"]*"' | sort -u
```

Before the release the value moved with every request. After it, the value must stay the same from one request to the next (it changes about once a day, when the cache expires).
