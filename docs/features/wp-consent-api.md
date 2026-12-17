# WP Consent API

NotificationX declares itself to the [WP Consent API](https://wordpress.org/plugins/wp-consent-api/) (`notificationx.php`, the `wp_consent_api_registered_{basename}` filter), so the API's Site Health test counts it as following the API. Issue [#245](https://github.com/WPDevelopers/notificationx/issues/245): until now nothing checked consent before storing anything. This page describes what does now.

## What is checked

NotificationX keeps a few values in the visitor's browser beyond the visit. When the WP Consent API is on the page, each of them is kept only if the visitor consented to the **consent category** (`preferences` by default):

| Value | Name | Set by |
| --- | --- | --- |
| "Don't show again" close, and auto-hide with "close forever" | cookie `notificationx_<id>[-<rand>]` | `frontend/core/functions.ts`, `useNotificationX.ts` |
| Bar evergreen timer | cookies `pressbar-evergreen-started-at-<id>`, `pressbar-evergreen-random-expire-<id>` | `frontend/core/Pressbar.tsx` |
| Exit-intent popup closed | cookie `notificationx_exit_intent_<id>_<theme>` | `frontend/core/ExitIntentPopup.tsx` |
| Popup exit-intent trigger | cookie `nx_exit_intent_<id>` | `frontend/core/Popup.tsx` |
| Form submitted ("After a form submit") | localStorage `notificationx_submitted_<site>_<id>` | `frontend/core/submitRule.ts` |
| `{{random:…}}` placeholder (Advanced Template) | cookie `randomNumber` | `frontend/themes/Theme.tsx` |
| Countdown block and Elementor countdown, evergreen | localStorage `nx_countdown_evergreen_time_<id>`, `nx_countdown_evergreen_interval_<id>` | `blocks/countdown/frontend.js`, `assets/public/js/nx-countdown.js` |

The Cookie Notice's own record, `nx_cookie_manager`, is the visitor's consent choice itself and is not checked. Values that already end with the visit (sessionStorage, `window.notificationXClosed`) are not checked either.

## How it decides

`canStore()` in [`frontend/core/consent.ts`](../../nxdev/notificationx/frontend/core/consent.ts):

- No `wp_has_consent` on the page (no WP Consent API): store, exactly as before.
- The consent plugin asked other plugins to wait (`waitfor_consent_hook`) and has not set `wp_consent_type` yet: don't store yet.
- Otherwise `wp_has_consent( category )`. With the API but no consent plugin, the API answers yes, so nothing changes on those sites.

Without consent, the value is kept as a **session copy**: sessionStorage under `nx_session:` + its name. The readers look at the cookie or localStorage value first, then the session copy (the exit-intent close keeps using the `sessionStorage` marker `ExitIntentPopup` already writes on every close), so the notification behaves the same within the visit and shows again on the next one (or in a new tab). The pre-paint scripts that keep a closed top bar from reserving space ([`FrontEnd/BarSpace.php`](../../includes/FrontEnd/BarSpace.php)) read the session copies too.

**Consent changes** (`watchConsent()`, once per page):

- Withdrawn (`wp_listen_for_consent_change` with the category set to `deny`), or no consent when the page loads (not while the consent plugin is still deciding, so a visitor who consented earlier keeps their values): NotificationX's own cookies and localStorage values (the names above) are moved to session copies and deleted. What the visitor sees doesn't change; nothing outlives the visit.
- Given later: nothing is moved back; the next value is stored normally. Session copies stay until the tab closes.
- The consent plugin settles on its consent type (`wp_consent_type_defined`): checked again.

The two countdown scripts load without the frontend bundle, so they carry their own copy of the check (Jest keeps the two copies identical).

## Category

```php
add_filter( 'nx_consent_category', function () {
	return 'functional';
} );
```

`FrontEnd\Consent::category()` ([`includes/FrontEnd/Consent.php`](../../includes/FrontEnd/Consent.php)) accepts the API's five categories (`functional`, `preferences`, `statistics`, `statistics-anonymous`, `marketing`); anything else gives `preferences`. The frontend gets it as `notificationxPublic.consent_category`. A filtered category is also printed before the countdown scripts as `window.nxConsentCategory`; the default prints nothing. NotificationX Pro reads the same filter for its own cookie.

## Cookie information

When the API is active, `Consent::register_cookie_info()` (on `init`) registers each name above with `wp_add_cookie_info()`, so consent plugins can list them: `notificationx_*`, `notificationx_exit_intent_*`, `nx_exit_intent_*`, `pressbar-evergreen-*`, `nx_countdown_evergreen_*` and `notificationx_submitted_*` in the consent category, and `nx_cookie_manager` as `functional`. NotificationX Pro registers `randomNumber` (only its Advanced Template uses it) and its own `randomNumber_*` cookie.

## Limits

- **The Cookie Notice alone.** The Cookie Notice passes the visitor's choices to the API (`wp_set_consent`), but it does not set a consent type. When it is the site's only consent tool, the API answers yes, and these values are stored as before.
- **Visitors without consent** see "Don't show again", evergreen timers and form-submit rules last for one visit. That is the expected result of the visitor's choice.
- **`{{random:…}}` without consent.** The session copy of `randomNumber` has no expiry, so the number stays the same for the whole visit instead of changing after the template's expiry.
- **Server side.** The PHP check for a closed notification (`FrontEnd.php`, the `notificationx_<id>` cookie) doesn't see session copies, so the notification is sent and the browser hides it, as it already does for "show on next visit".

## Tests

- Jest: [`tests/js/frontend/consent.test.js`](../../tests/js/frontend/consent.test.js), and the session cases in [`tests/js/frontend/bar-reserve-script.test.js`](../../tests/js/frontend/bar-reserve-script.test.js).
- PHPUnit: [`tests/test-consent.php`](../../tests/test-consent.php), and [`tests/test-bar-space.php`](../../tests/test-bar-space.php) for the pre-paint script.
- Manual: [../qa-guide/wp-consent-api.md](../qa-guide/wp-consent-api.md).
