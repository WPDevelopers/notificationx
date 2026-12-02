# Test Plan: updating while two versions share one database

**Audience:** QA tester running the NotificationX (free) and NotificationX Pro release candidates that carry this change.
**Release under test:** the next free and Pro releases built from branch `fix/80-version-marker-flap` (both repositories, cut from `dev`). Test the two together, and each with the current release of the other (T11).

## What changed

A site that runs on several web servers is updated one server at a time. For a few minutes the old and the new plugin version answer requests against the same database. During that time almost every request altered the `nx_posts` table twice and deleted and rewrote the cached builder fields (about 1 MB), and the site stalled (NotificationX Pro issue #80).

| Before | After |
|---|---|
| Each version overwrote the stored version number with its own, so two versions kept undoing each other | A version only raises the stored number; an older version leaves it alone |
| The numbers were stored in `nx_free_version`, `nx_pro_version`, `nx_pro_db_verified` | They are stored in `nx_free_installed_version`, `nx_pro_installed_version`, `nx_pro_tables_version`. The old options stay as they are, for older versions |
| The table check altered `nx_posts` twice every time it ran | It changes nothing on tables that exist |
| A different plugin version deleted the cached builder fields | Each version keeps its own copy |

Nothing should look different on a site with one server: same notifications, same builder, same settings.

Background: [../features/rolling-updates.md](../features/rolling-updates.md).

## Setup

1. A test site running the **previous** free and Pro releases, with WP-CLI access. Turn on `WP_DEBUG` and `WP_DEBUG_LOG`, and empty `wp-content/debug.log`.
2. At least three enabled notifications of different types that show on the home page (for example a Notification Bar, a Sales Notification with entries, a Cookie Notice).
3. Add this file as `wp-content/mu-plugins/nx-qa-log-alter.php`. It writes every `ALTER TABLE` to `debug.log`. **Delete it when you are done.**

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

Below, "load the home page" means logged out, in a private window.

## Cases

### Update

**T1. Update both plugins.** Update free and Pro to the release candidates. Load the home page, then open **NotificationX → All NotificationX** and the builder for one notification.
Expected: every notification from setup step 2 shows as before. The builder opens with all its tabs. `debug.log` has no PHP error.

**T2. The version numbers.** Run:
```
wp option get nx_free_installed_version
wp option get nx_pro_installed_version
wp option get nx_pro_tables_version
wp option get nx_free_version
wp option get nx_pro_version
wp option get nx_pro_db_verified
```
Expected: the first three print the new free and Pro versions. The last three still print `OLD_FREE`, `OLD_PRO` and `OLD_PRO`: the update must not change them.

**T3. No table change after the update.** Search `debug.log` for `NX QA ALTER`.
Expected: no line for `nx_posts`, `nx_entries`, `nx_stats`, `nx_maps` or `nx_cart_peek_events`.
Then empty `debug.log`, load the home page five times and open wp-admin once.
Expected: no `NX QA ALTER` line at all.

**T4. The columns are unchanged.** Run (replace `wp_` with the site's prefix):
```
wp db query "SHOW COLUMNS FROM wp_nx_posts WHERE Field IN ('global_queue','enabled')"
```
Expected: both are `tinyint(1)`, default `0`. Turn a notification off and on in **All NotificationX**: the switch keeps its state after a reload.

### A server that still runs the older version

These cases put into the database what a server with the older version writes, then check that the new version does not answer it.

**T5. The older version writes its numbers.** Empty `debug.log`, then run:
```
wp option update nx_free_version OLD_FREE
wp option update nx_pro_version OLD_PRO
wp option update nx_pro_db_verified OLD_PRO
```
(use the real numbers). Load the home page three times. Run the six commands of T2 again.
Expected: the same six values as in T2. No `NX QA ALTER` line. Notifications show.

**T6. Repeat it ten times.** Run the three `wp option update` commands and load the home page, ten times in a row.
Expected: as T5 every time. The page does not get slower.

### A server that already runs a newer version

**T7. A newer number is left alone.** Run:
```
wp option update nx_free_installed_version 99.0.0
wp option update nx_pro_installed_version 99.0.0
wp option update nx_pro_tables_version 99.0.0
```
Load the home page three times and open the builder.
Expected: the three options still print `99.0.0`. No `NX QA ALTER` line. Notifications and the builder work.
Afterwards delete the three options (`wp option delete …`) and load the home page: they hold the release candidate's versions again.

### The builder cache

**T8. Settings still take effect.** In **NotificationX → Settings → General**, turn one module off and save. Open **Add New**.
Expected: the type or source of that module is gone or locked at once. Turn it back on and save: it is back.

**T9. Pro switched off and on.** Deactivate Pro, open the builder for a Sales Notification. Activate Pro, open it again.
Expected: Pro options are locked without Pro and available with it, without clearing any cache by hand.

**T10. Elementor switched off and on.** If Elementor is installed: deactivate it, open **Add New → Notification Bar**. Activate it, open the same screen.
Expected: the "Build with Elementor" option follows Elementor's state both times.

### Combinations

**T11. Each plugin with the current release of the other.**
- New free with the previous Pro: repeat T1 and T8.
- Previous free with the new Pro: repeat T1.

Expected: both pass. With the previous free and the new Pro, `debug.log` may show two `NX QA ALTER` lines for `nx_posts` once, on the first page load after the Pro update. More than once is a failure.

**T12. New install.** On a site that never had NotificationX, install and activate both release candidates. Create and enable a Notification Bar.
Expected: the bar shows. The first five options of T2 hold the new versions; `nx_pro_db_verified` does not exist (only older Pro versions write it). T4 passes.

**T13. Back to the previous release, and forward again.** On the updated site, install the previous free and Pro releases over the release candidates. Load the home page and open the builder. Then update to the release candidates again and repeat.
Expected: notifications and the builder work at each step, and `debug.log` has no PHP error. `NX QA ALTER` lines for `nx_posts` may appear once after going back (the previous release sends them whenever its table check runs); none after updating again.

**T14. Multisite (if available).** On a network with the plugins network-active and notifications on two sites, repeat T1, T2 and T8 on each site.
Expected: each site passes on its own; a settings change on one site does not change the builder of the other.

### Two servers (if the environment has them)

**T15.** On a site with two web servers behind a load balancer and one database, both on the previous releases: update free and Pro on **one** server only. Send traffic to both for five minutes (for example reload the home page from two browsers).
Expected: pages load as fast as before the update. `debug.log` on the updated server has no `NX QA ALTER` line after its first request. Run T2 on either server: the six values are as described there. Then update the second server: nothing changes for visitors.

If no such environment exists, `tests/e2e/rolling-update.js` (below) runs this case on a development machine.

Delete `wp-content/mu-plugins/nx-qa-log-alter.php` now.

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

`rolling-update.js` starts two PHP servers with different plugin versions against a copy of the database and fails when a request alters a table, writes a version number or rewrites the builder cache. See [../../tests/e2e/README.md](../../tests/e2e/README.md#two-versions-on-one-database).

## Report

List the case ids that failed, with the `debug.log` lines and the output of the T2 commands at that point.
