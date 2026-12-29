# Updating a site that runs on several servers

How NotificationX and NotificationX Pro behave while an update is rolled out across more than one web server, what went wrong before (NotificationX Pro issue #80), and the rules that keep it from coming back.

Free and Pro changed together. Pro's side is in Pro `docs/architecture/plugin-lifecycle.md`.

## The situation

A site behind a load balancer is usually updated one server at a time. For the minutes that takes, servers with the old plugin version and servers with the new one answer requests against **the same database**. The same happens when an autoscaling group still starts servers from an older image, and for as long as it does.

Anything a version stores about itself in that database is then read by the other version too.

## What went wrong

Three places compared a stored value with "my version" using `!==`, and wrote their own version back on a difference:

| Stored value | On a difference | Cost per request |
| --- | --- | --- |
| `nx_pro_db_verified` (Pro) | Run `Database::Create_DB()` | Two `ALTER TABLE` on `nx_posts` |
| `nx_free_version` (free) | Delete the cached builder fields | About 1 MB deleted, rebuilt and written to `wp_options` |
| `nx_builder_fields_pro` transient (free, holds the Pro version) | Delete the cached builder fields | The same |

With two versions live, each side saw the other's value as a difference, did the work and wrote its own value. The values never settled, so the work ran on almost every request.

`Create_DB()` was supposed to change nothing on existing tables. It did not: two columns were declared `BOOLEAN`, MySQL stores that as `tinyint(1)`, and `dbDelta()` saw a difference on every call. An `ALTER TABLE` waits for every running query on the table and blocks every new one while it waits.

Measured on one machine, two PHP servers and one database, 8 concurrent clients sending frontend `/notice` requests:

| | Requests per second | Median time |
| --- | --- | --- |
| Two versions without the fix | 25 | about 205 ms |
| The same older version with the fixed version | 67 | about 95 ms |

With more servers, more traffic and a database on another host the effect is far larger: the queue of requests waiting for the table grows faster than it drains, and the site stalls for as long as both versions are live.

## What changed

### 1. A version only ever moves a marker forward

The Upgrader compares with `version_compare( $stored, $mine, '<' )`. A server whose version is older than the stored one does nothing.

That alone does not help on the first update to a fixed version: the servers still on the previous release keep overwriting the marker. So the markers also moved to new option names that released versions never write:

| New option | Replaces | Written by |
| --- | --- | --- |
| `nx_free_installed_version` | `nx_free_version` | free `Core\Upgrader` |
| `nx_pro_installed_version` | `nx_pro_version` | Pro `Core\Upgrader` |
| `nx_pro_tables_version` | `nx_pro_db_verified` | Pro `Core\Upgrader::verify_pro_tables()` |

The old options are read to seed the new ones, so no upgrade step runs again. An existing old value is never changed. `nx_free_version` and `nx_pro_version` are written once when they are missing (a new install), so that a later downgrade to a release that reads them does not look like a first install; `nx_pro_db_verified` is never written.

`nx_db_version` kept its name; it is compared with `<` too.

### 2. `Create_DB()` changes nothing on existing tables

`global_queue` and `enabled` are declared `tinyint(1) default 0`, which is what MySQL reports back. No data changes. `Database::$version` was not raised, and must not be for a change `dbDelta()` applies by itself.

### 3. The builder cache is kept per version and environment

The cached builder fields and the field list are stored under a key that holds the free version, the environment (Pro version, Elementor, Essential Blocks) and a counter of cache clears. Two versions read two different keys; neither deletes the other's copy. Details: [../architecture/data-storage.md](../architecture/data-storage.md#the-field-list-cache).

Updating the plugin no longer clears the cache. The new version reads a key nobody has written yet and builds it once.

## Rules

- **Never compare a stored version with `!==` or `!=`.** Use `version_compare( $stored, $mine, '<' )`, and do the work only for an older stored value.
- **Never answer "the stored state is not mine" by deleting something shared.** Put the state into the key, so each version has its own copy.
- **A released version cannot be fixed.** If old code overwrites an option, new code must stop depending on that option, not just stop overwriting it.
- **Declare columns the way `SHOW COLUMNS` prints them** (`tinyint(1)`, not `BOOLEAN`; `int`, not `INTEGER`). `tests/test-database-schema.php` fails when `Create_DB()` would alter an existing table.
- **Test a change to upgrade code as "released version + new version"**, not only as "new + new". [tests/e2e/rolling-update.js](../../tests/e2e/rolling-update.js) does both.

## What still happens, by design

- Each server version builds the builder fields once and stores its own copy (about 1 MB each). Copies of versions that are gone expire after a day.
- The first request of the new version runs Pro's table check once. It sends no `ALTER TABLE` against a free version that has this change.
- A server on a release without this change still runs its own check, with the two `ALTER TABLE`, once: on its first request after its own update. The new version never writes the options that release reads, so it does not run again.
- Settings saved through a server on a release without this change clear only that release's copy of the builder cache. Servers on the new version keep theirs until it expires (a day at most), or until the cache is cleared from a server on the new version. This only matters while both versions are live.

`Core\Rest\Integration::maybe_seed_from_upgrade()` still compares `nx_integration_key_seeded_version` with `===`. It writes one small option per difference and runs no query on a plugin table; it was left as it is.

## Tests

| Test | Covers |
| --- | --- |
| [tests/test-version-markers.php](../../tests/test-version-markers.php) | The free markers: first run, seeding from the old option, a newer stored version, alternating with an older version, the schema version. |
| [tests/test-database-schema.php](../../tests/test-database-schema.php) | `Create_DB()` would change nothing on the existing tables. |
| [tests/test-builder-fields-cache.php](../../tests/test-builder-fields-cache.php), [tests/test-builder-field-names-cache.php](../../tests/test-builder-field-names-cache.php) | The cache key, two alternating environments, clearing. |
| Pro `tests/test-version-markers.php` | Pro's markers and the table check. |
| [tests/e2e/rolling-update.js](../../tests/e2e/rolling-update.js) | Two PHP servers with different plugin versions on one database. |

Manual plan: [../qa-guide/rolling-update.md](../qa-guide/rolling-update.md).
