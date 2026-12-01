# Test Plan: Cross Domain Notice loads with one GET request

**Audience:** QA tester running the NotificationX (free) release candidate that carries this change.
**Release under test:** the next free release built from branch `fix/214-notice-get-cross-domain` (cut from `master`). NotificationX Pro is not changed, but Pro is needed for the Cross Domain Notice setting.

## What changed

A page asks the site that owns the notifications for them with one request to `/wp-json/notificationx/v1/notice`.

When the page is on **another domain** (Pro's Cross Domain Notice), the browser used to send two requests for that: a permission request (`OPTIONS`, called a preflight) and then the `POST`. Each one is a full WordPress request on the source site, so the visitor waited for both.

| | Before | After |
|---|---|---|
| Page on another domain | `OPTIONS`, then `POST` | One `GET`, no `OPTIONS` |
| Page on the site itself | `POST` | Unchanged: `POST` |
| Source site runs an older NotificationX | `OPTIONS`, then `POST` | `GET` (answered 404), then `OPTIONS` and `POST`; the following page views skip the `GET` for a day |
| The browser's memory of the permission answer | 5 seconds | 10 minutes (`Access-Control-Max-Age: 600`) |

Nothing a visitor sees changes: the same notifications show, at the same time, and each page view still counts one view.

The page of the other domain keeps one entry in the browser's `localStorage` (`nx_notice_post:<REST URL>`) only when the source site has no GET route. It holds a time, nothing about the visitor.

Automated coverage: `tests/test-notice-get-route.php` (PHPUnit), `tests/js/frontend/notice-request.test.js` (Jest), `tests/e2e/notice-get-cross-domain.js` (real requests and Chrome). The change is tracked in issue #214.

Background, measurements and what is still open for issue #214: [../features/notice-request-performance.md](../features/notice-request-performance.md).

## Setup

1. **Source site** `S`: a WordPress site with the free release candidate and NotificationX Pro. Turn on `WP_DEBUG` and `WP_DEBUG_LOG`, and empty `wp-content/debug.log`.
2. On `S`, three enabled notifications: a Notification Bar, a Sales Notification with entries, and one more of any type with entries. In **Settings → General → Analytics**: **Enable Analytics** on, **Analytics From** = Everyone, **Exclude Bot Analytics** off.
3. **Consumer page** `C`: a page on a different domain (or the same host on another port). A plain HTML file served by any web server is enough. Paste the code from `S` → **NotificationX → Settings → Miscellaneous → Cross Domain Notice** before `</body>`.
4. Chrome with DevTools open on the **Network** tab, filter `notice`, **Preserve log** on, **Disable cache** off.
5. WP-CLI on `S`. This prints today's views for a notification; replace `ID`:
   ```
   wp eval 'echo (int) \NotificationX\Core\Analytics::get_instance()->get_count( ID, "views" ), "\n";'
   ```
   Below this is called the **view count**.

## Cases

### Page on another domain

**T1. One GET, no preflight.** Open `C` in a new private window.
Expected: the Network tab shows exactly one `notice` request, method `GET`, status 200. There is no `OPTIONS` (shown as "preflight") and no `POST`.
Fails when: an `OPTIONS` or `POST` row appears, or the `GET` is not 200.

**T2. The notifications show as before.** Compare `C` with the same page on the previous release (or with a second consumer page that still uses the previous release's source site).
Expected: the same notifications, in the same positions, with the same text, images, links and timing. The bar's countdown and close button work.
Fails when: a notification is missing, late or looks different, or the browser console has a new error.

**T3. Views are counted once per page view.** Note the view count of each notification. Reload `C` three times.
Expected: each view count went up by 3.
Fails when: a count went up by less (a cached answer) or by more.

**T4. The answer is not cached.** Click the `GET` row, **Headers → Response Headers**.
Expected: `Cache-Control` contains `no-store`. In the **Size** column no reload shows "(disk cache)" or "(memory cache)".

**T5. Clicks are counted.** Click a notification on `C`. Open **NotificationX → Analytics** on `S`.
Expected: the click shows. (The click request is still a `POST` with a preflight; that is not changed.)

**T6. Device rules.** Give one notification **Hide on Mobile**. Open `C` in DevTools device mode as a phone and reload.
Expected: that notification is missing on the phone and shows on desktop. The `GET` URL contains `deviceType=mobile`.

**T7. A long page title.** Give the page `C` a title of about 2,500 characters and reload.
Expected: the notifications show. The request is a `POST` (with its `OPTIONS`), because the address would be too long for a `GET`.

**T8. Page-specific source (Pro).** If `S` has a **Page Analytics → Google Analytics** notification, open a consumer page whose path matches a page with data.
Expected: it shows the same numbers as on the previous release.

### Source site on an older version

Use a second source site `S-old` with the previous free release, and a consumer page `C-old` with its snippet. The consumer page must load `frontend.js` from the release candidate: change the `frontend.js` and `frontend.css` addresses in the pasted code to those of `S`.

**T9. Fallback.** Open `C-old` in a new private window.
Expected: the Network tab shows `GET` 404, then `OPTIONS`, then `POST` 200. The notifications show.
Fails when: nothing shows, or the console reports an uncaught error.

**T10. The fallback is remembered.** Reload `C-old`.
Expected: no `GET` this time, only the `POST` (and its `OPTIONS`). In **Application → Local Storage** there is one key that starts with `nx_notice_post:`.

**T11. The GET comes back after the update.** Delete that Local Storage key (this stands in for waiting a day), update `S-old` to the release candidate, and reload `C-old`.
Expected: as T1.

### Page on the site itself

**T12. Unchanged.** Open the home page of `S`, logged out.
Expected: one `notice` request, method `POST`, status 200, no `OPTIONS`. All notifications show, and each view count goes up by 1.

**T13. Other types.** On `S`, check one page each with a popup, an Exit Intent popup, a cookie notice (GDPR) and a shortcode or inline notification, if the site has them.
Expected: each works as on the previous release.

### Switches

**T14. Keep the POST on a consumer page.** In the pasted code on `C`, change `"rest":{` to `"rest":{"notice_method":"POST",` and reload.
Expected: `OPTIONS` and `POST`, no `GET`. The notifications show. Remove the change afterwards.

**T15. Preflight memory.** With the change from T14 still in place, reload `C` twice within a minute.
Expected: the first load has an `OPTIONS` row; the second has only the `POST`. The `OPTIONS` response has the header `Access-Control-Max-Age: 600`.

### Site health

**T16. No errors.** After all cases, open `wp-content/debug.log` on `S`.
Expected: no new entry.

**T17. A security or cache plugin in front.** If the release is also tested on a site with a page cache or firewall plugin, repeat T1 and T3 there.
Expected: as T1 and T3.
Fails when: the view counts stop rising after the first load (something caches the `GET` in spite of `no-store`). Report the plugin and its settings; the workaround is T14.

## Automated checks

Run these on the development site, not on the QA site:

```
vendor/bin/phpunit --filter 'Test_Notice_Get_Route'
npm run test:js -- tests/js/frontend/notice-request.test.js
npm run frontend && node tests/e2e/notice-get-cross-domain.js
```

Expected: PHPUnit and Jest report no failures; the e2e script prints `All checks passed.` It creates one temporary Notification Bar and deletes it, and puts **Enable Analytics** back to its original value.

## Reporting

Report results as a list of case ids (`T1 pass, T3 fail: bar went from 12 to 13 after three reloads`).
