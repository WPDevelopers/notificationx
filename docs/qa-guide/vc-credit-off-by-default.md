# Test Plan: "Verified by NotificationX" off by default

**Audience:** QA tester running the NotificationX (free) release candidate that carries this change.
**Release under test:** the next free release built from branch `fix/242-g11-credit-off` (cut from `dev`). NotificationX Pro is not changed; its Verified Cards follow the same switch.

## What changed

WordPress.org asks that a plugin's credit link on the front end is opt-in (issue #242, G-11).

| Before | After |
|---|---|
| A new Verified Card showed "Verified by NotificationX" with a link | Off until the owner turns on **Design → Verified by NotificationX** |
| Notifications saved earlier showed it (saved "on" by default) | A one-time upgrade step turns it off on those; turning it on again afterwards sticks |
| The default credit and "Powered by" link carried the site's address (`utm_source=<site URL>`) | Only `utm_medium=notificationx`; an affiliate link set in Settings is used as before |

Automated coverage: `tests/test-vc-credit-default.php`, `tests/test-branding-link.php`, `tests/test-vc-credit-upgrade.php`, `tests/test-vc-themes.php` (PHPUnit).

## Setup

1. Test site on the **previous** free release, with one Verified Card notification (for example Sales Notification → Receipt) that shows on the home page, created without touching the "Verified by NotificationX" switch.
2. Update to the release candidate (replace the plugin files; the upgrade step runs on the next page load).

## Cases

| # | Steps | Expected |
|---|---|---|
| 1 | Open the home page | The existing Verified Card shows no "Verified by NotificationX" line |
| 2 | `wp option get nx_vc_credit_default_off_done` | A timestamp (the step ran) |
| 3 | Edit that notification, open the Design tab, then turn **Verified by NotificationX** on, save and reload the home page | The switch was off before you changed it; now the line shows |
| 4 | Reload any admin page a few times, then the home page | The line still shows (the step does not run again) |
| 5 | Create a new Verified Card notification | The switch is off; no credit on the front end |
| 6 | With the credit on, hover its link (or a "Powered by" link on another theme with **Settings → Disable Powered By** off) | The address has no `utm_source` and no part of the site's URL |
| 7 | Set an affiliate link in Settings | The credit links to exactly that affiliate link |
| 8 | Activate Pro and repeat 1, 3 and 5 on a Pro Verified Card | Same as without Pro |
