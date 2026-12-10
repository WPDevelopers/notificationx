# Test Plan: updating while two versions share one database

**Audience:** QA tester running the NotificationX (free) and NotificationX Pro release candidates that carry this change.
**Release under test:** the next free and Pro releases built from branch `fix/80-version-marker-flap` (both repositories, cut from `dev`). Test the two together, and each one with the previous release of the other (T23, T24).
**Time:** about 2 hours for all cases; T1–T12 (about 40 minutes) are the minimum for a release.

## What changed

A site that runs on several web servers is updated one server at a time. For a few minutes the old and the new plugin version answer requests against the same database. During that time almost every request altered the `nx_posts` table twice and deleted and rewrote the cached builder fields (about 1 MB), and the site stalled (NotificationX Pro issue #80).

| Before | After |
|---|---|
| Each version overwrote the stored version number with its own, so two versions kept undoing each other | A version only raises the stored number; an older version leaves it alone |
| The numbers were stored in `nx_free_version`, `nx_pro_version`, `nx_pro_db_verified` | They are stored in `nx_free_installed_version`, `nx_pro_installed_version`, `nx_pro_tables_version`. The old options stay as they are, for older versions |
| The table check altered `nx_posts` twice every time it ran | It changes nothing on tables that exist |
| A different plugin version deleted the cached builder fields | Each version keeps its own copy, under a name that ends in a key |
| Updating the plugin cleared the cached builder fields | Updating reads a new key; nothing is cleared |

**Nothing should look different** on a site with one server: same notifications, same builder, same settings, same speed.

Background: [../features/rolling-updates.md](../features/rolling-updates.md).

## What a failure looks like

Any of these, in any case, is a failure. Report it even when the case's own expectation passed.

- An `NX QA ALTER` line in `debug.log` that the case does not announce.
- A PHP error, warning or "table doesn't exist" line in `debug.log`.
- One of the three old options changing to the new version number.
- A notification, a builder tab or a builder option that was there before the update and is missing after it.
- Page loads that get slower the more often you repeat a case.

## Setup

1. A test site running the **previous** free and Pro releases, with WP-CLI access. Turn on `WP_DEBUG` and `WP_DEBUG_LOG`, and empty `wp-content/debug.log`.
2. At least three enabled notifications of different types that show on the home page: a Notification Bar, a Sales Notification with entries, a Cookie Notice. If WooCommerce is active, add a Cart Peek notification (it uses one of Pro's own tables).
3. Add this file as `wp-content/mu-plugins/nx-qa-log-alter.php`. It writes every `ALTER TABLE` the site sends to `debug.log`. **Delete it when you are done** (last step of this plan).

```php
<?php
// Temporary, for QA only: log every ALTER TABLE the site sends.
add_filter(
	'query',
	function ( $query ) {
		if ( 0 === stripos( ltrim( $query ), 'ALTER TABLE' ) ) {
			error_log( 'NX QA ALTER: ' . preg_replace( '/\s+/', ' ', $query ) );
		}
		return $query;
	}
);
```

4. Note the two version numbers before the update, as `OLD_FREE` and `OLD_PRO`:
   ```
   wp option get nx_free_version
   wp option get nx_pro_version
   ```
5. Note the request time before the update, as `A`. This prints the time of one frontend request in seconds; replace the site address, run it five times and take the middle value:
   ```
   curl -sk -o /dev/null -w '%{time_total}\n' -X POST -H 'Content-Type: application/json' \
     -d '{"all_active":true,"deviceType":"desktop"}' \
     'https://SITE/wp-json/notificationx/v1/notice/?frontend=true'
   ```

Terms used below:

- **Load the home page** means logged out, in a private window.
- **The six options** are the output of these commands, in this order:
  ```
  wp option get nx_free_installed_version
  wp option get nx_pro_installed_version
  wp option get nx_pro_tables_version
  wp option get nx_free_version
  wp option get nx_pro_version
  wp option get nx_pro_db_verified
  ```
- **The cache rows** are the output of this command (replace `wp_` with the site's table prefix, here and everywhere below):
  ```
  wp db query "SELECT option_name, LENGTH(option_value) AS bytes FROM wp_options WHERE option_name LIKE '\_transient\_nx\_builder%'"
  ```
  On a site with a persistent object cache (Redis, Memcached) this prints nothing; use T22 there.
- **`NEW_FREE`, `NEW_PRO`** are the version numbers of the two release candidates.

### When the build has the same Pro version number as the site

This plan expects `NEW_PRO` to be higher than `OLD_PRO`. A build made from the branch before the version bump can carry the same number (`NEW_PRO` equals `OLD_PRO`). Compare the two before you start. If they are equal, these differences are expected and are not failures:

- **T2:** `nx_pro_tables_version` does not exist. The tables were already checked for this number, so Pro runs no check and has nothing to store. `nx_free_installed_version` and `nx_pro_installed_version` exist as the case says.
- **T11, T12:** `nx_pro_tables_version` still does not exist, because the commands write the number that is already stored.
- **T13**, or any earlier step that puts a number lower than `NEW_PRO` into `nx_pro_db_verified`: the first page load after it runs Pro's table check once and creates `nx_pro_tables_version` with `NEW_PRO`. There is still no `NX QA ALTER` line, and the check does not run on the next load.
- **From then on** every case behaves as written.

With a higher `NEW_PRO` (every real release) the check runs on the first request after the update, and neither difference appears.

## Cases

### A. The update

**T1. Update both plugins.** Update free first, then Pro. Load the home page, then open **NotificationX → All NotificationX** and the builder for one notification.
Expected: every notification from setup step 2 shows as before. The builder opens with all its tabs. You are not sent to the Setup Wizard. `debug.log` has no PHP error.

**T2. The version numbers.** Print the six options.
Expected: the first three print `NEW_FREE`, `NEW_PRO`, `NEW_PRO`. The last three still print `OLD_FREE`, `OLD_PRO`, `OLD_PRO`: the update must not change them.

**T3. No table change by the update.** Search `debug.log` for `NX QA ALTER`.
Expected: no line that names `nx_posts`, `nx_entries`, `nx_stats`, `nx_maps` or `nx_cart_peek_events`.
(If Pro was updated before free, two lines for `nx_posts` from the one request in between are not a failure. Lines from other plugins' tables are not part of this test.)

**T4. No table change afterwards.** Empty `debug.log`. Load the home page five times, open wp-admin, open the builder.
Expected: no `NX QA ALTER` line at all.

**T5. The columns are unchanged.** Run:
```
wp db query "SHOW COLUMNS FROM wp_nx_posts WHERE Field IN ('global_queue','enabled')"
```
Expected: both are `tinyint(1)`, `Null` is `YES`, `Default` is `0`.

**T6. The request is not slower.** Measure the request time as in setup step 5, as `B`.
Expected: `B` is close to `A` (within normal variation).

### B. Everyday use still works

These touch the two columns of T5 and the upgrade path; nothing here should differ from the previous release.

**T7. Switch a notification off and on.** In **All NotificationX**, turn one notification off. Reload the list, load the home page. Turn it on again, reload both.
Expected: the switch keeps its state after each reload, and the notification is gone and back on the home page.

**T8. Global Queue.** Edit a Sales Notification, turn on **Customize → Queue Management → Enable Global Queue**, save, reload the builder. Turn it off, save, reload.
Expected: the option keeps its state both times. `debug.log` stays clean.

**T9. Create, edit, delete.** Create a Notification Bar, enable it, load the home page. Change its text, save, reload the home page. Delete it.
Expected: the bar shows, then shows the new text, and is gone from the list and the page after deleting.

**T10. Entries and analytics.** Load the home page three times. Open **NotificationX → Analytics**.
Expected: the Sales Notification still shows its entries on the page, and views are counted as before (if **Enable Analytics** is on).

### C. A server that still runs the older version

These cases put into the database what a server with the older version writes, then check that the new version does not answer it. This is the situation of issue #80.

**T11. The older version writes its numbers.** Empty `debug.log`, then run (with the real numbers):
```
wp option update nx_free_version OLD_FREE
wp option update nx_pro_version OLD_PRO
wp option update nx_pro_db_verified OLD_PRO
```
Load the home page three times. Print the six options.
Expected: the same six values as in T2. No `NX QA ALTER` line. Notifications show.

**T12. Ten times in a row.** Run the three `wp option update` commands and load the home page, ten times. Then print the cache rows.
Expected: as T11 every time, and the page does not get slower. The cache rows list the same names before and after (see T17 for which names).

**T13. An even older version.** Run:
```
wp option update nx_free_version 3.0.0
wp option update nx_pro_version 3.0.0
wp option update nx_pro_db_verified 3.0.0
```
Load the home page twice, open the builder.
Expected: the first three of the six options are unchanged, the last three print `3.0.0`. No `NX QA ALTER` line. Nothing is migrated again: notifications, their settings and the role settings are as before.
Afterwards put `OLD_FREE` and `OLD_PRO` back with the commands of T11.

### D. A server that already runs a newer version

**T14. A newer number is left alone.** Run:
```
wp option update nx_free_installed_version 99.0.0
wp option update nx_pro_installed_version 99.0.0
wp option update nx_pro_tables_version 99.0.0
```
Load the home page three times and open the builder.
Expected: the three options still print `99.0.0`. No `NX QA ALTER` line. Notifications and the builder work.

**T15. The numbers come back by themselves.** Run:
```
wp option delete nx_free_installed_version
wp option delete nx_pro_installed_version
wp option delete nx_pro_tables_version
```
Load the home page.
Expected: the six options are as in T2 again. No `NX QA ALTER` line.

### E. Pro's table check

The check that creates Pro's tables still runs once for every update to a newer Pro version. Skip this section if Pro is not part of the test.

**T16. A missing Pro table is created by an update.** This simulates a site that updates to the release candidate without one of Pro's tables. Run:
```
wp db query "DROP TABLE wp_nx_cart_peek_events"
wp option update nx_pro_tables_version 3.0.0
```
Load the home page.
Expected: the table is back (`wp db query "SHOW TABLES LIKE 'wp_nx_cart_peek_events'"` prints it), `wp option get nx_pro_tables_version` prints `NEW_PRO`, and there is no `NX QA ALTER` line and no "table doesn't exist" line in `debug.log`. If WooCommerce is active: add a product to the cart, and the Cart Peek notification works.

### F. The builder cache

**T17. The cache rows.** Load the home page, then print the cache rows.
Expected: one row `_transient_nx_builder_fields_` followed by 12 letters and digits (about 800,000 to 1,100,000 bytes) and one row `_transient_nx_builder_field_names_` followed by the same 12 characters (about 100,000 bytes).
Rows named exactly `_transient_nx_builder_fields`, `_transient_nx_builder_field_names` or `_transient_nx_builder_fields_pro` may also be listed. They belong to the previous release and disappear within a day; they are not a failure.

**T18. Settings still take effect.** In **NotificationX → Settings → General**, turn one module off and save. Open **Add New**.
Expected: the type or source of that module is gone or locked at once.
Print the cache rows: the two rows of T17 are gone or have another 12-character ending. Load the home page and print them again: there is exactly one pair with the new ending, not two.
Turn the module back on and save: it is back in **Add New**.

**T19. Clearing by hand still works.** Note the 12-character ending from the cache rows. Run `wp transient delete nx_builder_fields` (the message "does not appear to exist" is expected: nothing is stored under that exact name). Load the home page and print the cache rows.
Expected: one pair with a different ending; the pair with the old ending is gone.

**T20. Pro switched off and on.** Deactivate Pro, open the builder for a Sales Notification. Activate Pro, open it again.
Expected: Pro options are locked without Pro and available with it, without clearing any cache by hand. The cache rows may now list two pairs with two different endings (with Pro, without Pro); that is expected.

**T21. Elementor switched off and on.** If Elementor is installed: deactivate it, open **Add New → Notification Bar**. Activate it, open the same screen.
Expected: the "Build with Elementor" option follows Elementor's state both times.

**T22. Persistent object cache (if the site has one).** On a site with Redis or Memcached object cache, repeat T1, T4, T18 and T20. In place of the cache rows, run:
```
wp eval '$nx = \NotificationX\NotificationX::get_instance(); echo $nx->builder_fields_key(), get_transient( $nx->builder_fields_key() ) ? " present" : " MISSING", "\n", $nx->field_names_key(), get_transient( $nx->field_names_key() ) ? " present" : " MISSING", "\n";'
```
Expected: the cases pass. After loading the home page the second line says `present`. `MISSING` on the first line is not a failure of this change: it means the cache cannot keep a value of that size (see [builder-field-list-cache.md](builder-field-list-cache.md)); report it with the cache type.

### G. Combinations

**T23. New free with the previous Pro.** On a site with the previous releases, update only free. Repeat T1, T4, T7 and T18.
Expected: all pass. Of the six options, `nx_free_installed_version` prints `NEW_FREE`; `nx_pro_installed_version` and `nx_pro_tables_version` do not exist yet.

**T24. Previous free with the new Pro.** On a site with the previous releases, update only Pro. Repeat T1 and T7. Then load the home page ten times.
Expected: all pass. `debug.log` shows two `NX QA ALTER` lines for `nx_posts` **once**, from the first request after the Pro update (the previous free still declares the two columns the old way). A second pair is a failure.

**T25. New install.** On a site that never had NotificationX, install and activate both release candidates. Create and enable a Notification Bar.
Expected: the bar shows. The first five of the six options print the new versions; `nx_pro_db_verified` does not exist (only older Pro versions write it). T5 passes. `wp db query "SHOW TABLES LIKE 'wp_nx_%'"` lists `nx_posts`, `nx_entries`, `nx_stats`, `nx_maps` and `nx_cart_peek_events`.

**T26. Back to the previous release, and forward again.** On the updated site, install the previous free and Pro releases over the release candidates. Load the home page and open the builder. Then update to the release candidates again and repeat.
Expected: notifications and the builder work at each step, and `debug.log` has no PHP error. `NX QA ALTER` lines for `nx_posts` may appear once after going back (the previous release sends them whenever its table check runs); none after updating again. After updating again the six options are as in T2.

**T27. Multisite (if available).** On a network with the plugins network-active and notifications on two sites, repeat T1, T2 and T18 on each site (add `--url=SITE` to the WP-CLI commands).
Expected: each site passes on its own. A settings change on one site does not change the builder or the cache rows of the other.

### H. Two servers (if the environment has them)

**T28.** On a site with two web servers behind a load balancer and one database, both on the previous releases, with the mu-plugin of setup step 3 on both:
1. Note the request time `A` through the load balancer.
2. Update free and Pro on **one** server only.
3. Send traffic to both for five minutes (reload the home page from two browsers, or run the `curl` command of setup step 5 in a loop).
4. Note the request time `B` during those five minutes.
5. Print the six options on either server.
6. Update the second server. Load the home page.

Expected: `B` is close to `A`. `debug.log` has no `NX QA ALTER` line on either server. The six options are as in T2 (the last three hold the old numbers). After step 6 nothing changes for visitors.
For comparison, without this change step 3 produces `NX QA ALTER` lines on both servers for as long as it runs, and `B` is several times `A`.

If no such environment exists, `tests/e2e/rolling-update.js` (below) runs this case on a development machine with two PHP servers.

### Clean up

Delete `wp-content/mu-plugins/nx-qa-log-alter.php`. Turn the module of T18 back on if it is still off. Turn `WP_DEBUG` off if the site had it off.

## Automated checks

Run these on the development site, not on the QA site:

```bash
# free
vendor/bin/phpunit --filter 'Test_Version_Markers|Test_Database_Schema|Test_Builder_Fields_Cache|Test_Builder_Field_Names_Cache'
node tests/e2e/rolling-update.js
node tests/e2e/builder-field-names-cache.js

# Pro
vendor/bin/phpunit --filter Test_Pro_Version_Markers
```

`rolling-update.js` starts two PHP servers with different plugin versions against a copy of the database. It fails when a request alters a table, writes a version number or rewrites the builder cache, and it first proves that two releases without the change do all three. See [../../tests/e2e/README.md](../../tests/e2e/README.md#two-versions-on-one-database).

`builder-field-names-cache.js` has one check that fails without this change too ("response is unchanged with neither value cached"). It is not part of this test.

## Report

For each case write `pass`, `fail` or `skipped` (with the reason: no Pro, no WooCommerce, no object cache, no network, no second server).

For a failure add:

- the case id and the step,
- the lines added to `debug.log` during the case,
- the six options and the cache rows at that point,
- the free and Pro versions that were active.
