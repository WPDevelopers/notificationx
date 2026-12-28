# Personal data export and erase

NotificationX appears in WordPress's **Tools → Export Personal Data** and **Tools → Erase Personal Data**, so a site can answer a person's data request for the entries NotificationX keeps. Code: [`includes/Admin/PrivacyData.php`](../../includes/Admin/PrivacyData.php), started from `Admin`.

## What is covered

Every source keeps its entries in one table, `{prefix}nx_entries`, with the entry's fields serialized in `data`. Pro's sources and the integration sources (Zapier and similar) use the same table, so one exporter and one eraser cover all of them. Counts (`nx_stats`) and notification settings (`nx_posts`) are not touched; see "Not covered here" for what settings can hold.

## Which entries belong to a person

For the email address of the request:

1. **Any field with that email.** An entry counts if any text value in its data, at any depth and under any field name (`email`, `customer_email`, `Email`, `buyer.contact`, ...), equals the email. The comparison ignores case and spaces around the value. An email that only appears inside other text (a message mentioning it) doesn't count.
2. **The WordPress user with that email.** If a user has that email, entries saved with that user's `user_id` count too.

The database first narrows the rows (`data` contains the email, or that user ID), then each row is checked exactly in PHP.

## Export

One group, **NotificationX entries**, one item per entry:

- the notification's title, the source and the date the entry was saved;
- the known fields under readable labels (Name, First name, Last name, Email, Username, Display name, IP address, City, State, Country, Postal code, Phone, Message, User ID);
- every other field under its stored name, nested ones as `parent.field`. Empty fields are left out.

## Erase

The entry is kept and anonymized, so counts and campaign history stay right:

- the name fields `name`, `first_name`, `full_name` (FluentCart), `display_name` and `username` become "Someone", the word sources already store for anonymous entries, so a popup reads "Someone just purchased ..." instead of starting with an empty name;
- the other personal fields are emptied: `last_name`, `email`, `ip`, `city`, `state`, `country`, `postcode`, `postal_code`, `zip`, `address`, `address_1`, `address_2`, `line_1`, `line_2`, `phone`, `message`, `avatar`, `user_id`, `lat`, `lon`, `latitude`, `longitude`, and `map_url` (Pro's map image, named after the IP or location) (`PrivacyData::PERSONAL_KEYS`). A field holding a list keeps its keys with empty values;
- every other field whose value is that email is emptied too, at any depth;
- everything else (product, course, time, links) stays, and so do the entry's dates, so it keeps its place in the list.

**Contact forms are stricter.** These sources save whatever the form asks for under the form's own field names (`your-name`, `1_name`, `el_message`, ...), so a list of known names can't cover them. In their entries every field is emptied except what the source itself writes about the form (`PrivacyData::FORM_KEEP_KEYS`):

| Source | Kept |
|---|---|
| Contact Form 7 (`cf7`) | `title`, `id` (the form's ID), `timestamp` |
| WPForms (`wpf`) | `title`, `id`, `timestamp`, `entry__id` |
| Fluent Forms (`fluentform`) | `title`, `timestamp`, `submission_id` |
| Ninja Forms (`njf`), Gravity Forms (`grvf`, Pro), Other Forms (`form_webhook`, Pro) | `title`, `timestamp` |
| Elementor forms (`elementor_form`, Pro) | `title`, `form_id`, `timestamp` |

`entry__id` and `submission_id` are the form plugin's own submission numbers. NotificationX uses them to see that a submission is already imported, so an erased one isn't imported again when the notification is saved.

The entry's `entry_key` column still names the form. Plain name fields (`name`, `first_name`, ...) become "Someone" here too; so does the form's own field that the notification's text starts with (`first_param`, and `res_first_param` on mobile), so a popup reads "Someone recently contacted via ...". If the notification is changed later to start with another field, that field is empty for an erased entry. A new contact form source has to be added to `FORM_KEEP_KEYS`; a test fails when a registered one is missing.

If the database refuses the write, the entry is reported as not erased (WordPress shows that some data was not erased).

**Keeping an entry:** the `nx_privacy_erase_entry` filter can return `false` for an entry a site must keep (a legal hold, for example). WordPress then reports it as retained, with the message "Some NotificationX entries were kept by a site setting."

```php
add_filter( 'nx_privacy_erase_entry', function ( $erase, $entry, $email ) {
	return 'my_source' === $entry['source'] ? false : $erase;
}, 10, 3 );
```

Pages that a page cache saved before the erase can still show the old text until the cache refreshes.

## Paging

WordPress calls the exporter and the eraser page by page. Each call covers one window of 20,000 entry IDs (`PrivacyData::WINDOW`), counted from the person's first entry (found on page 1 and kept in a transient for a day; without it, counting starts at 0, which is slower but complete). A call reports `done` when no entry of the person lies above its window. Windows by ID don't shift when erased rows stop matching or kept rows still match, so no entry is skipped or handled twice, and a person with no entries needs one call.

## Not covered here

- Removing NotificationX's tables when the plugin is deleted (`uninstall.php`).
- What integrations send (Zapier and similar): an integration request is stored with the sender's field names. This feature finds the entry by the email in any field and empties that email, but a name under the sender's own field name (for example `Full Name`) stays; the export lists it so the person can see it.
- Entries rebuilt from their source: when a notification is saved or re-synced, sources such as WooCommerce, MailChimp, ConvertKit Ninja Forms, Gravity Forms or Elementor forms fetch their records again, and an erased name comes back if the source still has it. Erase the person in that source too (WooCommerce's own order eraser is off by default).
- Rows an admin types into NotificationX Pro's Custom Notification are stored with the notification's settings (`nx_posts`), not as entries.
- NotificationX Pro's map data (the `nx_maps` table and the map image files).
- The suggested privacy-policy text still says the tools don't cover NotificationX until that text is updated.

## Tests

[`tests/test-privacy-data.php`](../../tests/test-privacy-data.php): registration; matching under `email`, other keys, nested, mixed case and spaces; no match inside other text; user ID as number and as text; export labels and stored names; paging across windows; paging from the first entry, done on the first page with no entries, done after the person's last entry, pages that never shift while rows are kept; erase of personal fields ("Someone" for names, lists keep their keys, `map_url`) and the email anywhere, other people untouched, user ID link, kept entries, dates written back unchanged, a failed write reported as retained, broken data.

[`tests/test-privacy-form-sources.php`](../../tests/test-privacy-form-sources.php): for each contact form source, an entry in the shape that source saves is erased down to the form and the time, and exported in full; other people's form entries untouched; the field a notification starts with reads "Someone"; an erased WPForms or Fluent Forms submission is still known; FluentCart's `full_name`; every registered contact form source is covered. It goes through WordPress's own list of tools, so it also runs (and fails) on a version without them.
