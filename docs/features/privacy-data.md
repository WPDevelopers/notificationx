# Personal data export and erase

NotificationX appears in WordPress's **Tools → Export Personal Data** and **Tools → Erase Personal Data**, so a site can answer a person's data request for the entries NotificationX keeps. Code: [`includes/Admin/PrivacyData.php`](../../includes/Admin/PrivacyData.php), started from `Admin`.

## What is covered

Every source keeps its entries in one table, `{prefix}nx_entries`, with the entry's fields serialized in `data`. Pro's sources and the integration sources (Zapier and similar) use the same table, so one exporter and one eraser cover all of them. Notification settings (`nx_posts`) and counts (`nx_stats`) hold no personal data and are not touched.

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

The entry is kept and anonymized, so counts and campaign history stay right and the notification shows its usual fallback text instead of the name:

- the personal fields are emptied: `name`, `first_name`, `last_name`, `email`, `username`, `display_name`, `ip`, `city`, `state`, `country`, `postcode`, `postal_code`, `zip`, `address`, `address_1`, `address_2`, `line_1`, `line_2`, `phone`, `message`, `avatar`, `user_id`, `lat`, `lon`, `latitude`, `longitude` (`PrivacyData::PERSONAL_KEYS`);
- every other field whose value is that email is emptied too, at any depth;
- everything else (product, course, time, links) stays.

**Keeping an entry:** the `nx_privacy_erase_entry` filter can return `false` for an entry a site must keep (a legal hold, for example). WordPress then reports it as retained, with the message "Some NotificationX entries were kept by a site setting."

```php
add_filter( 'nx_privacy_erase_entry', function ( $erase, $entry, $email ) {
	return 'my_source' === $entry['source'] ? false : $erase;
}, 10, 3 );
```

Pages that a page cache saved before the erase can still show the old text until the cache refreshes.

## Paging

WordPress calls the exporter and the eraser page by page. Each call covers one window of 2,000 entry IDs (`PrivacyData::WINDOW`) and reports `done` once its window reaches the highest entry ID. Windows by ID don't shift when erased rows stop matching or kept rows still match, so no entry is skipped or handled twice.

## Not covered here

- Removing NotificationX's tables when the plugin is deleted (`uninstall.php`).
- What integrations send: an integration request is stored with the sender's field names; this feature finds and erases the email in it, but doesn't change what is stored.
- The suggested privacy-policy text still says the tools don't cover NotificationX until that text is updated.

## Tests

[`tests/test-privacy-data.php`](../../tests/test-privacy-data.php): registration; matching under `email`, other keys, nested, mixed case and spaces; no match inside other text; user ID as number and as text; export labels and stored names; paging across windows; erase of personal fields and the email anywhere, other people untouched, user ID link, kept entries, broken data.
