# Entries Mail Receiver

**NotificationX → Settings → Analytics & Reporting → Entries Mail Receiver** sends an email every time a new NotificationX entry is
stored (a popup or form submission, for example). The settings page also has a **Send Test Email** button.

Code: [`includes/Admin/EntriesMailReceiver.php`](../../includes/Admin/EntriesMailReceiver.php). Settings fields:
[`includes/Admin/Settings.php`](../../includes/Admin/Settings.php) (`entries_mail_receiver` section). Tests:
[`tests/test-entries-mail-headers.php`](../../tests/test-entries-mail-headers.php).

## Settings

| Setting | Key | Notes |
| --- | --- | --- |
| Enable Entries Mail Receiver | `enable_entries_mail` | Off by default. When off, nothing is hooked. |
| Entry Recipient Email | `entries_mail_email` | One or more addresses; invalid ones are skipped. None left: the site admin email. |
| Email Subject | `entries_mail_subject` | Empty: `New Entry Received on "<site name>"`. |

Only users with `edit_notificationx_settings` can change these or press **Send Test Email**
(`POST notificationx/v1/entries-mail-test`).

## Who the mail is from

Both the entry mail and the test mail are sent as **`<site name> <wordpress@<site host>>`**:

- **Name:** the site name (Settings → General → Site Title) as plain text, so `&` stays `&`. Line breaks, other control
  characters, `<`, `>` and `"` are replaced by a space (runs of spaces become one) so the header stays well formed. An empty name falls back to `WordPress`.
- **Address:** the same address WordPress (5.5 and later) uses for its own mail: `wordpress@` and the host of the home
  URL, without `www.`. On multisite this is the network's main home URL, as in core.
- **Filters:** the core `wp_mail_from` and `wp_mail_from_name` filters run afterwards, so an SMTP plugin or site code
  that sets the sender still decides. NotificationX has no setting or filter of its own for the sender.

Before this, every site sent these mails as `NotificationX <support@wpdeveloper.com>`, which mail servers often treat
as spam because the site is not allowed to send for that domain. Replies to it also went to WPDeveloper support.

## Subject

The subject is cleaned the same way for the entry mail and the test mail (`EntriesMailReceiver::clean_subject()`):

1. Line breaks, tabs and other control characters become a space.
2. Runs of spaces become one space, and the ends are trimmed.
3. The subject is cut to 200 characters (`SUBJECT_MAX_LENGTH`, counted in characters, not bytes; in bytes on a site
   whose charset is not UTF-8).

Everything else is sent exactly as typed: quotes, `&`, `<`, `%`, backslashes and non-breaking spaces. Earlier versions ran the subject
through `stripcslashes()`, so a subject such as `Path C:\new\table` arrived with a line break and a tab in it.

Empty after cleaning: the default subject. A settings page saved without editing the subject stored the default
built from the HTML-escaped site name (`Tom &amp; Jerry`); that value is treated as the default too, and the default
now uses the plain site name.

**Send Test Email** uses the subject in the form, cleaned as above. When the form has no subject, it uses the saved
one, so the test mail matches what an entry would send.

## Body

An HTML table of the entry's data; every value is escaped. The body text is in English and is not translated yet.
