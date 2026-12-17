# WP Consent API: no stored values without consent

Free issue [#245](https://github.com/WPDevelopers/notificationx/issues/245). Test the free and Pro branches `fix/245-consent-storage` together, except where a case says otherwise. Developer notes: [features/wp-consent-api.md](../features/wp-consent-api.md).

## What changed

- With the WP Consent API plugin active and a visitor who has not consented to **preferences**, NotificationX keeps nothing in the browser beyond the visit: no close cookies, evergreen timer cookies, exit-intent cookies, form-submit or countdown localStorage values. Within the visit everything behaves as before; on the next visit (or in a new tab) the notification shows again.
- Withdrawing consent removes the values already stored.
- NotificationX's cookies are listed for consent plugins (WP Consent API cookie information).
- Without the WP Consent API, or with it but no consent plugin, nothing changes.

## Setup

1. Install and activate **WP Consent API** (wordpress.org plugin `wp-consent-api`).
2. To make consent "opt-in" without a consent plugin, add this mu-plugin as `wp-content/mu-plugins/nx-qa-consent-optin.php`. Delete it after testing.

   ```php
   <?php
   // QA only: visitors must opt in before WP Consent API reports consent.
   add_filter( 'wp_get_consent_type', function () {
   	return 'optin';
   } );
   ```

3. In the browser console of the front end: `wp_set_consent('preferences', 'allow')` gives consent, `wp_set_consent('preferences', 'deny')` withdraws it. A new private window starts with no consent.
4. Notifications: a bar with **Don't show again**, a bar with an evergreen timer, a notification with "close forever" auto-hide, an Exit Intent popup with a cookie duration, a Popup with a form and the "After a form submit" rule set to days, and a page with the countdown block in evergreen mode.

Check stored values in DevTools → Application → Cookies, Local Storage and Session Storage. Session copies are named `nx_session:<name>`.

## Cases

| Case | Steps | Expected |
| --- | --- | --- |
| T1 | WP Consent API **off**. Close the bar (Don't show again), reload, open a new window. | As before: cookie `notificationx_<id>` set; the bar stays hidden in the new window. |
| T2 | API on, **no** mu-plugin (no consent type). Repeat T1. | As before (the API allows everything). |
| T3 | API on, mu-plugin on, no consent. Close the bar, reload. | No `notificationx_<id>` cookie; `nx_session:notificationx_<id>` in Session Storage; the bar stays hidden on reload and on other pages, with no jump at the top. Close the tab, open the site again: the bar shows. |
| T4 | As T3, give consent (`allow`), close another bar. | The second bar's cookie is set. The first bar's session copy stays, and is not turned into a cookie. |
| T5 | Consent given and cookies stored (as T1). Withdraw (`deny`) without reloading. | The `notificationx_*`, `nx_exit_intent_*`, `pressbar-evergreen-*`, `randomNumber*` cookies and `notificationx_submitted_*` / `nx_countdown_evergreen_*` localStorage keys are gone, with `nx_session:` copies instead. Nothing visible changes. `nx_cookie_manager` and other plugins' cookies stay. |
| T6 | No consent. Evergreen bar timer: reload twice. | The timer keeps counting down within the visit; no `pressbar-evergreen-*` cookie. A new visit starts a fresh timer. |
| T7 | No consent. Exit Intent popup: close it, leave the page again. | It doesn't open again in this visit; no `notificationx_exit_intent_*` cookie. |
| T8 | No consent. Popup with a form, rule "days": submit, reload. | Hidden in this visit; no `notificationx_submitted_*` in Local Storage. |
| T9 | No consent. Countdown block, evergreen: reload. | Counts on within the visit; no `nx_countdown_evergreen_*` in Local Storage. |
| T10 | Tools → Site Health → Status, with the API on. | NotificationX is not listed under "One or more plugins are not conforming to the Consent API". With Pro, NotificationX Pro is not listed either. |
| T11 | A consent plugin that lists registered cookies (if one is available). | The NotificationX cookies appear with their purpose and lifetime. |
| T12 | Cookie Notice on, API on: Accept All, then Reject All. | Unchanged: `wp_set_consent` still receives the choices. |
| T13 | Pro: an inline (product page) notification with `{{random:10-20}}`, no consent. | No `randomNumber_<product>` cookie; the number still shows. With consent the cookie is set. |
| T14 | Free branch with Pro 3.3.2, and Pro branch with the previous Free release. | No errors. Each plugin checks only its own values. |

## Known limits

- With the Cookie Notice as the only consent tool, the API answers "allowed", so values are stored as before.
- A visitor without consent sees "Don't show again" last for one visit. That is expected.
