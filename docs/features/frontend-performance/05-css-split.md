# Split frontend stylesheets (load only the type families a page uses)

`frontend.css` holds the styles of every notification type: bars, popups, Exit Intent, Verified Cards and all the classic designs. Most pages use one or two of these types, so the split serves the rest of the CSS only to the pages that need it. This version splits Free's CSS by **type family**; per-design splitting and NotificationX Pro's own `frontend.css` are later steps.

## Files

| File | Contents | Loaded |
| --- | --- | --- |
| `public/css/frontend.css` | Everything (unchanged, the full bundle) | Pages that are not fully known (below), the builder preview, Cross Domain Notice (`crossSite.css`) |
| `public/css/frontend-base.css` | Everything except the four families | Every page with a notification, as `notificationx-public` |
| `public/css/frontend-vc.css` | Verified Cards (`vc-*` designs) | `notificationx-public-vc` |
| `public/css/frontend-bar.css` | Notification Bar | `notificationx-public-bar` |
| `public/css/frontend-popup.css` | Popup | `notificationx-public-popup` |
| `public/css/frontend-exit-intent.css` | Exit Intent | `notificationx-public-exit-intent` |

The families load in this order, the order of their partials in `scss/theme.scss`, after the base. Every rule of `frontend.css` is in exactly one split file, unchanged; the only difference is that a family's rules now come after all base rules.

## How the files are built

- `scss/theme.scss` places a marker rule (`.nx-css-split-<family>-start` / `-end`) around each family's partials, but only when `$nx-css-split-markers` is true. It is false there, so `frontend.css`, `crossSite.css` and the admin preview CSS compile exactly as before.
- `scss/theme-split.scss` turns the markers on and is compiled by the CSS-only entry `frontend-split` (`frontend/css-split.ts`).
- `bin/css-split.js` (a webpack plugin in `webpack.frontend.config.js`) cuts that file at the markers with postcss: each family's top-level rules go to its file, the rest to `frontend-base.css`, in order. It drops the markers and the entry's own files, and appends a probe (`.nx-style-probe{--nx-css-<family>:1}`) to each family file. The build fails on a missing, nested or unknown marker.
- A family partial must not define a `%placeholder` or a class that base code `@extend`s: Sass would emit the extending base selector inside the family's rules.
- Every rule between a family's markers must be for that family only. `_popup.scss` starts with the corner spacing every notification container uses (`.nx-container` margins, the legacy spacing setting), so the popup marker sits inside that block, after those declarations.

## Which files a page gets

`FrontEnd::css_split_families()` reads the type, source and design of every notification `get_notifications_ids()` found for the page (`css_families_for()`):

| Notification | Families |
| --- | --- |
| Notification Bar (`notification_bar`, source `press_bar`) | bar |
| Popup (`popup`, source `popup_notification`) | popup |
| Exit Intent (`exit_intent`, source `exit_intent_custom`) | exit-intent |
| Any type with a `vc-*` design | vc |
| Other types in `FrontEnd::CSS_SPLIT_TYPES` | none (base only) |

The page loads the full `frontend.css`, as before, when any of these is true:
- a notification's type is not in `CSS_SPLIT_TYPES` (Pro types such as Growth Alert, Discount Alert or Cart Peek, and third-party types);
- a `get_notifications_ids` filter added an ID that the check did not see;
- the builder preview, the admin, or the `notificationx_frontend_css_split` filter returns false;
- a split file is missing.

`notificationx-public` keeps its handle with the base file, so stylesheets that depend on it (NotificationX Pro's) still load after the NotificationX styles. The per-notification custom CSS (Advanced Design) is added after the last family loaded, as it was after `frontend.css`.

## At render time

The `/notice` response carries each notification's type and design. Before rendering (`core/css-split.ts`, called from `useNotificationX.ts`), the runtime makes sure the families those notifications need are on the page:
- a family link PHP printed deferred is switched on and waited for until it loads or fails, as `notificationx-public` is;
- a missing family is added right after the base (or the last family before it), so the cascade order is the same as PHP's, and waited for at most 500 ms;
- a family with no link that already applies through a combined file (its probe applies) is left alone.

This covers shortcodes, notifications added or enabled after a page was cached, and types PHP did not see. It does nothing on pages with the full `frontend.css`, Cross Domain Notice pages and older free versions (no `css_split` in the config).

## CSS optimizers

The family handles get the same treatment as `notificationx-public` (#179): `FrontEnd::non_blocking_style_tag()` prints them deferred with `data-no-optimize="1"`, so optimizers don't combine or prune them, and the runtime switches them on if the inline `onload` was removed.

## Turning it off

```php
add_filter( 'notificationx_frontend_css_split', '__return_false' );
```

The filter also receives the page's notification IDs (`get_notifications_ids()`), so a site can keep the full stylesheet on chosen pages only.
