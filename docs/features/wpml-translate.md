# WPML: the Translate row action

With WPML Multilingual CMS and WPML String Translation active, each row in **All NotificationX** has a **Translate** action. It marks the notification as translated, registers its texts as a WPML string package and opens WPML's String Translation screen for it. A Notification Bar built with Elementor opens WPML's Translation Dashboard instead.

Code: [`includes/ThirdParty/WPML.php`](../../includes/ThirdParty/WPML.php) (hooked on `wpml_st_loaded`), the row menu in [`nxdev/notificationx/admin/SingleNotificationAction.tsx`](../../nxdev/notificationx/admin/SingleNotificationAction.tsx) and the link helper [`nxdev/notificationx/admin/translateLink.ts`](../../nxdev/notificationx/admin/translateLink.ts).

## Who can use it

| Check | Where |
| --- | --- |
| The user can edit notifications (`edit_notificationx`) **and** manage WPML string translations (`wpml_manage_string_translation`) | `WPML::can_translate()` |
| The builder shows the Translate action only to those users (`can_translate` in the builder config) | `WPML::builder_configs()` |
| The link carries a nonce for the `nx-translate` action (`translate_nonce` in the builder config, sent only to those users) | `WPML::builder_configs()`, `translateLink()` |
| The AJAX action `wp_ajax_nx-translate` checks both rights, then the nonce, then that the notification exists | `WPML::translate()` |

A request that fails the rights check ends with WordPress's `-1` (HTTP 403); one without a valid nonce ends with WordPress's "The link you followed has expired." message (HTTP 403). Neither changes the notification. An unknown or missing ID changes nothing.

## Upgrade note

A Translate link saved or bookmarked before this change has no nonce, so it no longer works. Opening Translate from the row menu works as before.

## Tests

- PHP: [`tests/test-wpml-translate-access.php`](../../tests/test-wpml-translate-access.php) (WPML not loaded; the class is called directly).
- JS: [`tests/js/admin/translate-link.test.js`](../../tests/js/admin/translate-link.test.js).
