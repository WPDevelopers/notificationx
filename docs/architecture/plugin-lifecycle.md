# Plugin Lifecycle

How NotificationX boots, activates, and upgrades.

## Bootstrap chain

[../../notificationx.php](../../notificationx.php) is the entry point. It:

1. Bails if `WPINC` is not defined (direct-access guard).
2. Defines path/URL constants — `NOTIFICATIONX_FILE`, `NOTIFICATIONX_VERSION` (currently `3.2.10`), `NOTIFICATIONX_PATH`, `NOTIFICATIONX_URL`, `NOTIFICATIONX_BASENAME`, `NOTIFICATIONX_ASSETS` (`assets/`), `NOTIFICATIONX_DEV_ASSETS` (`nxbuild/`), `NOTIFICATIONX_INCLUDES`, and the admin/public/common URL constants.
3. Loads `vendor/autoload.php` (Composer classmap — see [folder-reference.md](folder-reference.md)).
4. If `notificationx-pro` is active, prints a compatibility notice and, when present, requires the Pro entry file.
5. Registers the activation hook (`register_activation_hook( NOTIFICATIONX_FILE, 'notificationx_activate' )`).
6. Instantiates the root singleton: `\NotificationX\NotificationX::get_instance()`.

The root singleton constructor ([../../includes/NotificationX.php](../../includes/NotificationX.php)) wires up the rest, in order:

- `Settings::get_instance([...])` — the `wpdeveloper/lib-settings` store (`key=notificationx`, `store=options`, `auto_commit=true`).
- `WPDRoleManagement` — the capability runtime, built from the fixed `WPDRoleManagement::fixed_cap_map()`: administrators hold the custom capabilities (`read_notificationx`, `edit_notificationx`, etc.), and each edit / analytics capability also grants `read_notificationx`. Writing the chosen roles into WordPress (Role Management settings, on `wpd_add_cap`) is NotificationX Pro's (#242, G-6).
- `Upgrader::get_instance()` — runs the DB/version checks on every load (see below).
- `Admin::get_instance()` — only when in admin (or `?frontend` is not set).
- `FrontEnd::get_instance()`.
- Hooks: `admin_init → maybe_redirect`, `init → init`, `plugins_loaded → init_extension`, filter `nx_pro_alert_popup`, `init → register_custom_image_size`.
- `REST`, `Cron`, `QuickBuild`, `Blocks`, `CoreInstaller`. (`ShortcodeInline` moved to NotificationX Pro in free 3.3.4; the Pro engine boots it.)
- Third-party shims: `WPML`, `VisualPortfolio`, and `ElementorManager` (deferred to `elementor/loaded`), plus `EntriesMailReceiver`.

`init_extension()` (on `plugins_loaded`) calls `ExtensionFactory::get_instance()`, which registers every enabled Extension.

## Singletons: the GetInstance trait

Almost every subsystem uses the `GetInstance` trait ([../../includes/GetInstance.php](../../includes/GetInstance.php)). Call `Foo::get_instance()`, never `new Foo()`.

The trait also implements the free↔Pro swap: when resolving `NotificationX\Foo`, if a subclass `NotificationXPro\Foo` exists and extends it, the Pro subclass is instantiated instead. That is how Pro overrides free behaviour without the free plugin knowing about it. The trait caches a single instance per class in a static `$instance`.

## Activation / deactivation / uninstall

- **Activation** — `notificationx_activate()` → `NotificationX::get_instance()->activator()`:
  - `Database::get_instance()->Create_DB()` creates the three custom tables via `dbDelta` (see [data-storage.md](data-storage.md)).
  - Sets the `nx_activated` transient (30 s) for users who can `delete_users` (skipped under WP-CLI).
  - `Upgrader::get_instance()->clear_transient()` clears the cached builder fields.
  - On the next `admin_init`, `maybe_redirect()` consumes the `nx_activated` transient and redirects to the Setup Wizard (`nx-setup-wizard`) on first activation, or the dashboard (`nx-dashboard`) if the wizard is already completed. Skipped on multisite.
- **Deactivation** — there is no `register_deactivation_hook`; nothing special runs on deactivate.
- **Uninstall** — [../../uninstall.php](../../uninstall.php) is the WordPress uninstall entry point, but it is currently a boilerplate stub: it only guards against direct access (`WP_UNINSTALL_PLUGIN`) and performs **no** data cleanup. Deleting the plugin therefore leaves the custom tables and options in place.

## Version & upgrade path

`NOTIFICATIONX_VERSION` in [../../notificationx.php](../../notificationx.php) must move together with `version` in [../../package.json](../../package.json) when shipping.

`Upgrader` ([../../includes/Core/Upgrader.php](../../includes/Core/Upgrader.php)) runs in its constructor on every load and drives upgrades off options stored in the WP options table:

- `nx_db_version` — compared against `Database::$version` (currently `2.1`). When it is missing or older, `Create_DB()` runs again and the option is updated.
- `nx_free_installed_version` (`Upgrader::VERSION_OPTION`) — the newest plugin version that has run on the site. If no version is stored, or one `< 2.0.0`, and the tables were just created, `Migration::get_instance()` runs the legacy-CPT migration once (see [data-storage.md](data-storage.md)). A `<= 2.8.0` check runs `migrate_for_donation()`. A stored version older than the running one is raised to it.
- `nx_free_version` (`Upgrader::LEGACY_VERSION_OPTION`) — the same marker under the name used before `nx_free_installed_version` existed. It is read when the new option is missing, so a site updated from such a version runs no upgrade step twice, and written only when it is missing itself.

**A marker only moves forward.** Every comparison is "stored is older than mine". While an update is rolled out across several servers, old and new versions share the database; a marker that each version overwrites with its own number never settles, and the upgrade steps then run on almost every request. Releases from before this rule still overwrite `nx_free_version` whenever it differs from their own version, which is why the marker moved to a name they do not know. See [../features/rolling-updates.md](../features/rolling-updates.md) before changing anything here.

Updating does not clear the builder cache: its key holds the plugin version ([data-storage.md](data-storage.md#the-field-list-cache)).

Existing users updating the plugin are intentionally **not** sent back through the Setup Wizard — only the stored version is bumped. The wizard fires only on fresh activation via the activation transient.

## Scheduled tasks (Cron)

Pull-based sources (WP.org reviews/stats, MailChimp, ConvertKit, Freemius, Envato, Google Analytics) refresh their data via WP-Cron. `Cron` ([../../includes/Admin/Cron.php](../../includes/Admin/Cron.php)) registers custom recurring schedules (`nx_wp_stats_interval`, `nx_wp_review_interval`, plus anything added through the `nx_cron_schedules` filter) whose intervals come from settings. `Cron::set_cron( $post_id, $interval_key )` schedules the shared `nx_cron_update_data` hook per notification; when it fires, `update_data()` dispatches `nx_cron_update_data_{source}` so the owning Extension can fetch fresh entries. Deleting a notification (`nx_delete_post`) clears its scheduled event.

## Source
- [../../notificationx.php](../../notificationx.php)
- [../../includes/NotificationX.php](../../includes/NotificationX.php)
- [../../includes/GetInstance.php](../../includes/GetInstance.php)
- [../../includes/Core/Upgrader.php](../../includes/Core/Upgrader.php)
- [../../includes/Admin/Cron.php](../../includes/Admin/Cron.php)
