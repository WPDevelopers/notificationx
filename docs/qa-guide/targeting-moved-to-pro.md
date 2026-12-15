# Test Plan: country and user-role targeting moved to Pro

**Audience:** QA tester running the NotificationX (free) and NotificationX Pro release candidates that carry this change.
**Release under test:** free from branch `fix/242-g2-targeting` (cut from `fix/242-g5-4-bar-schedule`, which adds the Pro gate) with `fix/242-g2-older-pro-fail-closed` on top, Pro from branch `fix/242-g2-targeting` (cut from `dev`). Release Pro first.

## What changed

The Targeting section (Customize → Targeting: Country Targeting, Set Target Audience) is applied by NotificationX Pro now; free keeps the section and the saved values (issue #242, G-2). Free alone no longer looks the visitor's country up (no request to api.country.is). See [../architecture/pro-free-relationship.md](../architecture/pro-free-relationship.md), key `targeting`.

| Setup | Targeting section | A notification for Editors only, seen logged out | A notification for one other country | "Why isn't it showing?" |
|---|---|---|---|---|
| New free alone | Locked, shows the saved values | Shows | Shows; no country request | "Every visitor can see it" |
| New free + new Pro | Unlocked | Hidden | Hidden | "Only some user roles see it" / "Only visitors from some countries see it" (from Pro) |
| New free + older Pro | Hidden (decision D5) | Hidden, also for Editors (fail closed: that Pro cannot check it) | Hidden, in every country | "It needs NotificationX Pro, or a newer version of it" with Open Plugins |
| Older free + new Pro | Unlocked (as before) | Hidden | Hidden | As before (from older free) |

## Setup

1. Two notifications on the home page: **R** with Set Target Audience = Editor, **C** with Country Targeting = a country other than yours.
2. To fix the visitor's country on a local site, a temporary mu-plugin: `add_filter( 'nx_visitor_country_code', function () { return 'BD'; } );` (remove it after testing).
3. Builds: new free and new Pro; for the mixed rows, the previous release of the other plugin.

## Cases

| # | Steps | Expected |
|---|---|---|
| 1 | New free + new Pro: home page, logged out | R and C do not show |
| 2 | Same, logged in as an Editor | R shows; C does not |
| 3 | Same: R and C → "Why isn't it showing?" | The role and country reasons, with "Change the target audience" / "Change the countries" |
| 4 | Deactivate Pro: home page, logged out | R and C show |
| 5 | Same: R in the builder, Customize | Targeting section locked; Editor still saved |
| 6 | Same: no mu-plugin, any page with C (Query Monitor HTTP panel or a request log) | No request to api.country.is |
| 7 | Reactivate Pro | As case 1 (the saved values apply again) |
| 8 | New free + previous Pro release: the builder, then the home page (logged out, then as an Editor and as an administrator) | No Targeting section; R and C do not show for anyone; a notification without a restriction still shows; the "update NotificationX Pro" notice explains it to administrators (free branch `fix/242-older-pro-notice`) |
| 9 | Previous free release + new Pro | As cases 1–3; one country request per visitor IP at most (12-hour cache) |

Fail closed covers notifications placed automatically (Display → where they show). A notification placed with the `[notificationx id=…]` shortcode is loaded by ID and skips that check, with any Pro, as before #242: with a previous Pro release it still shows.

The builder caches its field list per free and Pro version: with a Pro test build that has the same version number as the one installed before, save the settings once before checking the fields.
