# Privacy Policy Guide text

> NotificationX's section in **Settings → Privacy → Policy Guide** (`options-privacy.php?tab=policyguide`): suggested text a site owner can copy into their privacy policy.

## Where it comes from

`NotificationX\Admin\PrivacyPolicy` (`includes/Admin/PrivacyPolicy.php`), booted from `Admin::init()`.

- It hooks `admin_init` (default priority 10) and calls `wp_add_privacy_policy_content( 'NotificationX', wp_kses_post( PrivacyPolicy::policy_text() ) )`. WordPress requires `admin_init` or later, and compares the texts for changes on `admin_init` at priority 100.
- WordPress prints the text as given and escapes only the title, so the text goes through `wp_kses_post()` first, translations included.
- The text is fixed. It doesn't depend on settings, modules or Pro, because WordPress marks a section "Updated" whenever its text changes.
- No `wpautop()` and no JavaScript: the HTML is already in paragraphs.

## What it contains

1. **A guidance note for the site owner** (`<p class="privacy-policy-tutorial">`; the guide's "Copy suggested policy text" button leaves these out):
   - what the text covers, and that it is a starting point, not legal advice;
   - the defaults: the latest 100 entries per notification (Settings → Cache Settings → Cache Limit) and 30 days for the cookie notice's choices (Consent Expiry). The numbers come from `DEFAULT_ENTRY_LIMIT` and `DEFAULT_CONSENT_DAYS`;
   - admin-only services, which are not in the suggested text: usage data the owner may share, the cookie scanner, and the rating or feedback message; entry emails and the MCP server, if turned on;
   - WordPress's Export Personal Data and Erase Personal Data tools don't include NotificationX's data yet, and how to handle a request until they do.
2. **"Suggested text:"**, then seven `<h3>` sections in neutral words, with no numbers:
   - Notifications about recent activity
   - Forms in popups
   - Statistics
   - Cookies and browser storage
   - Who we share data with (Gravatar, WordPress.org, content embedded in notifications)
   - How long we keep it
   - Your rights

Cookie names (`notificationx_`, `nx_exit_intent_`, `pressbar-evergreen-`, `nx_cookie_manager`) and numbers are passed into the strings through `sprintf()`, so translators can't change them.

The text makes no compliance claim and no legal promise.

## Not in this section

- **NotificationX Pro** adds its own section for its own features (for example Country Targeting, the map image and Google Fonts), with its own title.
- **Exporters and erasers** for NotificationX data are not registered yet ([#143](https://github.com/WPDevelopers/notificationx/issues/143)). When they are, update the guidance note about the export and erase tools.
- **Consent for browser storage** ([#245](https://github.com/WPDevelopers/notificationx/issues/245)): if the cookies start waiting for consent, update the "Cookies and browser storage" paragraph.

## Changing the text

Every change to the text, including a fixed typo, shows admins WordPress's "Updated" badge on the section, and WordPress may show a notice that the policy needs a review. Change it when what NotificationX stores or sends changes, and keep the suggested text free of defaults and admin-only services.

## Tests

- `tests/test-privacy-policy.php` (PHPUnit, group `privacy-policy`):
  - one section named "NotificationX", registered on `admin_init` before priority 100, and nothing else registered with Free alone;
  - the seven headings and no Pro wording;
  - what may be shown publicly (name, location, product, comment or review text and rating, profile picture), and that email and IP addresses are not;
  - the guidance note comes first and holds the defaults, the admin-only services and the export and erase gap;
  - the suggested text is neutral: no numbers, admin-only services, compliance claims or export tools;
  - cookie names shown in `<code>`, never inside a translatable string;
  - cookie lifetimes as the front end sets them: one day or one year for countdown cookies and for notifications closed for good (fixed in the front end), or the number of days saved in the notification for "Don't show again" and exit-intent cookies (used as saved; the builder's 365-day field maximum is not enforced elsewhere, so the text names no cap); and no email sentence in the popup paragraph (entry emails are in the guidance note);
  - nothing for `wp_kses_post()` to remove, no `<br>`, and the same text after a setting changes.
- Manual check: on **Settings → Privacy → Policy Guide**, open "NotificationX". Then check that the note and the suggested text show, and that "Copy suggested policy text to clipboard" copies the text without the note.
