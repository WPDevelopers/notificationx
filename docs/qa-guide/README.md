# QA Guides

Manual test plans for NotificationX (free) releases. Each guide says what changed, how to set up the site, and the expected result for each case. They complement the automated tests: PHPUnit in [../../tests/](../../tests/) and Jest in [../../tests/js/](../../tests/js/) (`npm run test:js`).

| Guide | Covers |
| --- | --- |
| [free-3.3.3-frontend-hooks.md](free-3.3.3-frontend-hooks.md) | Step 4 of the free/Pro code separation: the `wp-hooks` dependency, frontend JS hooks around Discount Alert / Cart Peek / CTA buttons / mobile layout, `window.nxFrontendRuntime`, the Cross Domain Notice, and the old-Pro update notice. Nothing should change visibly. |
| [free-3.3.4-pro-3.2.4-code-separation.md](free-3.3.4-pro-3.2.4-code-separation.md) | Steps 5 and 7 of the free/Pro code separation: Pro renders Discount Alert, Cart Peek, Inline and Flashing Tab, free no longer contains that code, the Cross Domain Notice loads Pro's script, and free with no Pro or an older Pro. |
| [popup-submit-stored-xss.md](popup-submit-stored-xss.md) | Security fix for the unauthenticated stored XSS through `popup-submit` (Wordfence, <= 3.3.3): the submission gate, inline shortcode / block escaping, Reviews name decoding, and no regressions for Popup, Exit Intent and the Elementor form. |
| [integration-legacy-key.md](integration-legacy-key.md) | Security fix for the Zapier / IFTTT webhook route: the `md5(home_url())` legacy key is accepted only during the window that follows the update introducing the random key, windows left open by 3.2.11 – 3.3.5 are closed on update, both REST routes, the admin notice, and no PHP warning for an unknown notification id. |
| [old-wp-react17.md](old-wp-react17.md) | Admin on WordPress < 6.2 (core React 16/17) with Pro active: the builder no longer goes blank (`ProWidget`), Pro's Build With AI panel sits in an error boundary, and the Pro License tab and toasts work with react-toastify v9. Free + Pro branches together. |
| [preview-access-gate.md](preview-access-gate.md) | Security fix for the builder preview (Patchstack): preview requests need a nonce and the `edit_notificationx` capability, the builder and Pro's Build with AI send it, Gutenberg / Elementor bars render only from their own published posts, and the Inline block in a block template. |
| [exit-intent-hide-after-end.md](exit-intent-hide-after-end.md) | Exit Intent "Stop Showing After End Date" (free #211, Pro #65): expired popups do not open and an open one closes at the end time, for built-in themes and Elementor designs; the 7-day default end date; the Pro Theme Five / Six timer uses the server end time. Free + Pro branches together. |
| [builder-settings-redaction.md](builder-settings-redaction.md) | Security fix for credentials in the builder payload: View / Create roles get no settings form and no credential (YouTube token, Freemius secret key, integration API key in field defaults), admins unchanged, settings export / import, Zapier and Brevo webhooks with the existing key, free × Pro version matrix. |
| [deactivation-feedback-form.md](deactivation-feedback-form.md) | Layout and behaviour fix for the "Sorry to see you go" dialog: overlay above the admin menu and admin bar, Better Payment look, no loading state on submit, redirect when the request fails, narrow screens. |
| [builder-preview-pages.md](builder-preview-pages.md) | Free 3.4.0: builder Preview on another page and in a new tab: the popup's top bar unchanged apart from the page picker and the new-tab icon (1440 / 820px, device buttons), drafts and roles in the picker, the preview gate on any page, preview clicks not counted, free without Pro. |
| [builder-field-list-cache.md](builder-field-list-cache.md) | Performance fix for the frontend `/notice` request: the field list is cached apart from the large builder fields and read once per request. Nothing should change visibly; covers a site whose cache cannot keep the large value, cache clearing on settings save and plugin changes, and the builder. |
| [analytics-off-no-views.md](analytics-off-no-views.md) | With **Enable Analytics** off the frontend no longer writes views. Notifications show as before; analytics on is unchanged; turning it off and on again. |
| [woocommerce-entry-visibility.md](woocommerce-entry-visibility.md) | Performance fix for WooCommerce sales notifications: the "is the product still published" check runs once per product per request. Entries of draft, trashed and deleted products stay hidden; nothing else should change. |
| [bfcm-2026-offer-campaign.md](bfcm-2026-offer-campaign.md) | Black Friday / Cyber Monday 2026 campaign: the offer notice on the WordPress Dashboard and the pointer beside the NotificationX menu item, their copy, link and dates, dismissal per user, admin colour schemes, Pro active, and other WPDeveloper plugins' notices and pointers. |
| [why-not-showing.md](why-not-showing.md) | "Why isn't it showing?": the row menu item, the modal, each reason with its fix link (switched off, no data, the chosen period, Show On, audience, devices, close rules, bar schedule and countdown, a source this site doesn't have, Pro sources), the admin's own browser, the tab deep link, phones, admin-only REST. Free + Pro. |
| [click-open-popup.md](click-open-popup.md) | Click-open popup: the builder setting, click / link / keyboard / elements added later, opening after being closed, Show On, automatic popups unchanged, "both", Preview, phones, target cleaning. |

## Conventions

- One guide per release or feature area. Name the file `<plugin>-<version>-<area>.md`.
- Number every case (`T1`, `T2`, …) so the tester can report results as a list of case ids.
- Each case gives the starting state, the steps, the expected result, and when it fails.
- Put any temporary test code (for example an mu-plugin) in the guide in full, and say when to delete it.
- Add a row to the table above when you add a guide.
