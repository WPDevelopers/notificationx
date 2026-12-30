# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

NotificationX is a WordPress plugin (FOMO / social proof / sales popup / notification bar) by WPDeveloper. The plugin slug is `notificationx`, text domain `notificationx`, main entry `notificationx.php`. The free plugin lives here; the paid features live in a sibling plugin directory `notificationx-pro` and hook in via the same Extension/Type system.

PHP namespace root: `NotificationX\` → `includes/` (PSR-style classmap autoload via Composer; see [composer.json](composer.json)).

## Commands

All JS/asset builds use `@wordpress/scripts` (wp-scripts). Node version pinned in [.nvmrc](.nvmrc).

- `npm run start` — watch admin (`nxdev/`) **and** frontend bundles in parallel.
- `npm run admin-watch` / `npm run admin` — admin React app only ([webpack.config.js](webpack.config.js), entry [nxdev/index.tsx](nxdev/index.tsx)).
- `npm run frontend-watch` / `npm run frontend` — frontend popup/bar bundles ([webpack.frontend.config.js](webpack.frontend.config.js)).
- `npm run blocks` / `npm run bb` — Gutenberg blocks ([webpack.blocks.config.js](webpack.blocks.config.js), source in [blocks/](blocks/)).
- `npm run build` — admin + frontend production build (does NOT build blocks; use `npm run bb` separately, or `npm run release` which does both + POT).
- `npm run release` — `build` + `check:bundle` + `bb` + `cd` + `pot`. `npm run zip` adds `wp dist-archive` for distribution.
- `npm run pot` — regenerate `languages/notificationx.pot` (excludes `nxbuild/`).
- `npm run test:js` — JS unit tests in [tests/js/](tests/js/), including the frontend import-boundary test.
- `npm run check:bundle` — checks the built `frontend.js`/`crossSite.js` for size and admin-only code; `npm run release` runs it after `build`.
- `npm run up` — reinstall the `quickbuilder` dependency from the `notificationx` branch on GitHub. The `quickbuilder` package is sourced from `github:WPDevelopers/quickbuilder#notificationx` — do not bump it from npm.

The `admin` step exceeds Node's default ~2 GB heap and dies with `FATAL ERROR: Ineffective mark-compacts near heap limit Allocation failed - JavaScript heap out of memory`. Raise it:

```
NODE_OPTIONS="--max-old-space-size=8192" npm run build
```

PHP / tests:
- `composer install` — installs PHP libs (`lib-settings`, `query-builder`, `wp-notice`) from VCS repos declared in [composer.json](composer.json).
- `vendor/bin/phpunit` — runs the suite in [tests/](tests/) (config: [phpunit.xml.dist](phpunit.xml.dist), bootstrap: [tests/bootstrap.php](tests/bootstrap.php)). `tests/test-sample.php` is excluded.
- `vendor/bin/phpcs --standard=phpcs.xml` — coding standards ([phpcs.xml](phpcs.xml), stricter dist version: [.phpcs.xml.dist](.phpcs.xml.dist)).
- `npm run test:js` — Jest unit tests for the frontend runtime in [tests/js/](tests/js/).

Build outputs land in `nxbuild/` (referenced via the `NOTIFICATIONX_DEV_ASSETS` constant defined in [notificationx.php](notificationx.php)). `assets/` is committed source/static assets, not the build target.

## Architecture

### Bootstrap chain
[notificationx.php](notificationx.php) defines path constants and loads `vendor/autoload.php`, then instantiates `\NotificationX\NotificationX` ([includes/NotificationX.php](includes/NotificationX.php)). That singleton wires up everything else: `Settings`, `Upgrader`, `Admin`, `FrontEnd`, `REST`, `Cron`, `QuickBuild`, `TypeFactory`, `ExtensionFactory`, plus third-party shims (WPML, VisualPortfolio). Most subsystems use the `GetInstance` trait ([includes/GetInstance.php](includes/GetInstance.php)) — call `Foo::get_instance()` rather than `new Foo()`.

Settings storage is delegated to the `wpdeveloper/lib-settings` package; `key=notificationx`, store=`options`, `auto_commit=true`.

### The Type ↔ Extension model (the core abstraction)
A NotificationX notification is a (Type, Extension) pair:

- **Types** ([includes/Types/](includes/Types/)) describe *what kind of notification* it is — Sales (`Conversions`), `Reviews`, `Comments`, `EmailSubscription`, `NotificationBar`, `Popup`, `ExitIntent`, `FlashingTab`, etc. Registered via `TypesFactory`. Each type extends `Types` and declares its display templates and field schema.
- **Extensions** ([includes/Extensions/](includes/Extensions/)) are *data sources / integrations* for a Type — e.g. `WooCommerce`, `EDD`, `Freemius`, `MailChimp`, `Zapier`, `BitIntegrations`, `CF7`, `FluentForm`. Registered via `ExtensionFactory`. Each extends [Extensions/Extension.php](includes/Extensions/Extension.php) and declares which `$types` (Type IDs) and `$module` (settings key) it belongs to.

When adding a new integration: pick the matching Type, create a class under `includes/Extensions/<Name>/<Name><Type>.php` extending `Extension`, set `$types`, `$module`, `$id`, implement `init_extension()` (UI/popup config) and `get_data()` (data fetching). Module activation is gated by the settings key in `$module` — disabled modules are not loaded. See existing extensions like [includes/Extensions/WooCommerce/](includes/Extensions/WooCommerce/) for the canonical pattern; [docs/development/adding-a-notification-type.md](docs/development/adding-a-notification-type.md) walks through adding a brand-new Type.

`GlobalFields` ([includes/Extensions/GlobalFields.php](includes/Extensions/GlobalFields.php)) holds the cross-extension form field registry that the QuickBuilder UI consumes.

### Storage
Notifications are a custom post type (`nx_bar` / handled by [includes/Core/PostType.php](includes/Core/PostType.php)) plus a custom analytics/entries table ([includes/Core/Database.php](includes/Core/Database.php), [includes/Admin/Entries.php](includes/Admin/Entries.php)). [includes/Core/Migration.php](includes/Core/Migration.php) and [includes/Core/Upgrader.php](includes/Core/Upgrader.php) handle schema/version transitions — bump version in [notificationx.php](notificationx.php) (`NOTIFICATIONX_VERSION`) and `package.json` together when shipping.

### REST + Admin UI
REST endpoints register through [includes/Core/REST.php](includes/Core/REST.php) and `includes/Core/Rest/`. The admin SPA is React + TypeScript in [nxdev/notificationx/](nxdev/notificationx/) (entry [nxdev/index.tsx](nxdev/index.tsx)) using `react-router` v5, the `quickbuilder` form engine from WPDevelopers, and `@wordpress/components`. Admin views consumed by PHP live in [includes/Admin/views/](includes/Admin/views/).

### Frontend
[includes/FrontEnd/FrontEnd.php](includes/FrontEnd/FrontEnd.php) renders/enqueues the popup runtime; the React-driven popup/bar/exit-intent runtime is built from [nxdev/notificationx/frontend/](nxdev/notificationx/frontend/) via `webpack.frontend.config.js`. [Preview.php](includes/FrontEnd/Preview.php) powers the in-builder preview.

### Frontend import boundary
Frontend code (`nxdev/notificationx/frontend/`) may import only from `frontend/`, `shared/` and `icons/` — never from admin `core/` or `hooks/`. Shared helpers go in the dependency-free [nxdev/notificationx/shared/helpers.ts](nxdev/notificationx/shared/helpers.ts). One admin import once added ~900 KB to `frontend.js`; see [docs/features/frontend-performance/](docs/features/frontend-performance/).

### Frontend templating quirk
There are two frontend builds in this repo (admin + frontend webpack configs) and three runtime contexts (admin builder, frontend popup runtime, Gutenberg blocks). Changes to popup display logic frequently need updates in both `nxdev/notificationx/frontend/` and the corresponding PHP Type class — design field changes only update one without the other will silently desync.

## Conventions worth knowing

- Singletons via the `GetInstance` trait — never instantiate core classes directly.
- The admin app runs on WordPress core React, which is React 16/17 before WP 6.2. A component must return `null`, never `undefined` (React 17 throws error #152 and unmounts the whole app), and must not use React 18-only APIs (`useSyncExternalStore`, `useId`, `createRoot`). Wrap UI that Pro renders through a filter in `components/ErrorBoundary`. See [docs/qa-guide/old-wp-react17.md](docs/qa-guide/old-wp-react17.md).
- Module/extension activation is settings-driven (`modules_*` keys). A module turned off in settings will not register, and nothing will run for it.
- Pro features live in the separate `notificationx-pro` plugin and integrate via the same Extension system + WP filters/actions exposed from the free plugin (e.g. `nx_pro_alert_popup`). Don't add Pro-only logic into this repo.
- The constant `NOTIFICATIONX_DEV_ASSETS` points at `nxbuild/` — when wiring up new bundles, register handles against this path, not `assets/`.
- Distribution exclusions live in [.distignore](.distignore); `.gitattributes` controls `git archive`. Update both if you add top-level dev-only files.
- WPML strings are declared in [wpml-config.xml](wpml-config.xml).
- WordPress.org rules (issue #184): usage tracking (`Admin/PluginInsights.php`) sends nothing until the user opts in — never collect or schedule without `has_user_consented()`. Load no font, icon, script or image from a third party or from notificationx.com on site pages: bundle it (`assets/public/vendor/`, `assets/admin/vendor/`). Every external service the free plugin calls is listed under "External services" in [README.txt](README.txt) — update it with any new one. "Powered by" stays opt-in.
- Builder preview (`includes/FrontEnd/Preview.php`) renders a POSTed `nx-preview` payload server-side, including shortcodes. Read it only through `Preview::get_settings()`, which requires the `nx-preview-nonce` nonce and `edit_notificationx`. Anything that POSTs a preview (free `PreviewModal.tsx`, Pro `LivePresetPreview.jsx`) must send `notificationxTabs.preview_nonce`. See [docs/architecture/frontend-runtime.md](docs/architecture/frontend-runtime.md#in-builder-preview).
- Settings in the builder payload: `/builder` (and `notificationxTabs`) is readable with `read_notificationx`. Users without `edit_notificationx_settings` get `settings.tabs = []` and only the values on the `nx_builder_public_settings` allowlist (`Settings::public_builder_settings()`). Register every stored credential in `nx_secret_settings` (export, import and save preservation, MCP `GetSettings` use it), and never put a credential in a field default or an extension `doc()` panel (the panel is cached for all users in the `nx_builder_fields` transient). See [docs/qa-guide/builder-settings-redaction.md](docs/qa-guide/builder-settings-redaction.md).
- Field list cache: `NotificationX::get_field_names()` runs for every notification read, on the frontend too. It reads the small field list transient once per request, never the large builder fields one (about 840 KB, which some object caches cannot keep). Both are stored under a key that holds the plugin version and environment (`builder_fields_key()`, `field_names_key()`); never use a fixed name. Clear the cache only with `delete_transient( 'nx_builder_fields' )` or `clear_builder_cache()`. Don't call `get_tab()` or `GlobalFields::tabs()` from frontend code. See [docs/architecture/data-storage.md](docs/architecture/data-storage.md#the-field-list-cache).
- Two plugin versions share one database while a site is updated one server at a time (Pro issue #80). In upgrade code never compare a stored version with `!==`: use `version_compare( $stored, $mine, '<' )` and never write a lower version back. Never answer "the stored state is not mine" by deleting something shared: put the state in the key. Released versions keep overwriting `nx_free_version`, so the marker is `Upgrader::VERSION_OPTION`. Declare table columns as `SHOW COLUMNS` prints them (`tinyint(1)`, not `BOOLEAN`), or `Create_DB()` alters the table on every run. Check with `node tests/e2e/rolling-update.js`. See [docs/features/rolling-updates.md](docs/features/rolling-updates.md).
- Analytics: views are counted on the server inside the frontend `notice` request (`Analytics::insert_views()` on `nx_filtered_data`), clicks come through the `/analytics` route. Record either only through `Analytics::insert_analytics()`: it writes nothing when `settings.enable_analytics` is off and applies `analytics_from` and the bot filter.
- Per-entry frontend filters (`nx_entry_show_on_frontend_{source}`, `nx_filtered_entry_*`, `nx_notification_image_*`, `nx_notification_link_*`) run for every stored entry on every `notice` request, before `display_last` cuts the list. Don't load a product or post per entry there; remember the answer per ID for the request, as `WooCommerce::entry_display()` does.
- Frontend runtime filters go through `nxApplyFilters()` in [nxdev/notificationx/frontend/core/hooks.ts](nxdev/notificationx/frontend/core/hooks.ts). Never import `@wordpress/hooks` in the frontend runtime and never add it to the frontend webpack `externals`. On pages without WordPress script loading (Cross Domain Notice sites) [core/addons.ts](nxdev/notificationx/frontend/core/addons.ts) creates a small registry and loads add-on scripts from the `notice` response (PHP filter `nx_frontend_addon_scripts`). See [docs/api/frontend-js-hooks.md](docs/api/frontend-js-hooks.md).
- Seasonal sale campaigns have two free-only surfaces that share dates and link: the offer notice in `Admin::notices()` and the pointer beside the menu item (`Admin\OfferPointer`, constants `ID` / `START` / `EXPIRE` / `URL`). The notice CSS is keyed on the notice id, the pointer shares the WPDeveloper slot option `_wpdeveloper_plugin_pointer_priority` (NotificationX is 5), and `assets/admin/js/offer-pointer.js` is plain JavaScript with no build step. Start a new campaign from [docs/features/offer-campaign.md](docs/features/offer-campaign.md#starting-the-next-campaign).
- Since 3.3.4 free has no Discount Alert, Cart Peek, Inline or Flashing Tab code, and since 3.3.5 no Exit Intent Pro themes (two, five, six, seven) or YouTube subscribe button; NotificationX Pro owns it. Keep only upsell stubs here. When removing a Type, delete the class and its `TypesFactory::$types` entry in the same change (`TypeFactory` has no `class_exists()` guard), and run `composer dump-autoload --no-dev -o` (the classmap is committed).

## Reference docs in-repo
- [docs/development/adding-a-notification-type.md](docs/development/adding-a-notification-type.md) — adding a new Type end-to-end.
- [docs/features/exit-intent/00-overview.md](docs/features/exit-intent/00-overview.md), [docs/features/exit-intent/add-new-design.md](docs/features/exit-intent/add-new-design.md) — Exit Intent specifics.
- [docs/features/mcp/README.md](docs/features/mcp/README.md) — MCP server: ability registration and the WordPress Abilities API bridge (register the ability category before the abilities).
- [docs/features/notice-request-performance.md](docs/features/notice-request-performance.md) — the frontend `/notice` request (issue #214): measurements, the three fixes shipped, what the GET/cache/proxy proposal would break, and what is left.
- [docs/features/rolling-updates.md](docs/features/rolling-updates.md) — updating a site that runs on several servers (Pro issue #80): version markers, the table check, the per-version builder cache, rules for upgrade code.
- [docs/features/frontend-performance/](docs/features/frontend-performance/) — bundle size history, guardrails, optimizer (Delay JS) compatibility, B2/B3 roadmap.
- [@todo.md](@todo.md) — author's running TODO; not authoritative roadmap.
