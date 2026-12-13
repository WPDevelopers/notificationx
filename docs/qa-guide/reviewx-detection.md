# Test Plan: ReviewX detected on current and older ReviewX

**Audience:** QA tester running the NotificationX (free) release candidate that carries this change.
**Release under test:** free from branch `fix/ct37-reviewx-detection` (cut from `dev`). No Pro change.

## What changed

NotificationX looked for a function that only ReviewX 2.0.0 – 2.1.5 define, so with current ReviewX (and 1.x, 2.1.6 and later) the ReviewX source was treated as not installed: no reviews were picked up. It now accepts the marker each ReviewX line defines (see [../extensions/reviewx.md](../extensions/reviewx.md), "Dependency & detection"). WooCommerce is still required.

| Setup | Builder, source ReviewX | Reviews picked up |
|---|---|---|
| WooCommerce + current ReviewX | No install message | Yes |
| WooCommerce, ReviewX not installed | "You have to install ReviewX plugin." (before this change: no message) | No |
| ReviewX without WooCommerce | Install message, as before | No |

Automated: `tests/test-reviewx-detection.php`.

## Setup

1. WooCommerce with one product and one approved product review.
2. ReviewX from wordpress.org (current version).

## Cases

| # | Steps | Expected |
|---|---|---|
| 1 | Free alone, WooCommerce + ReviewX active: Add New → Reviews → ReviewX, save | No "install ReviewX" message; the notification lists the product review (entries in the notification's analytics / on the site) |
| 2 | Same with NotificationX Pro active | As case 1 |
| 3 | Deactivate ReviewX, open the notification | "You have to install ReviewX plugin."; "Why isn't it showing?" says "ReviewX isn't active"; no PHP warning or error |
| 4 | Reactivate ReviewX, write a new product review on the product page, then NotificationX → All NotificationX → Regenerate on the notification | The new review is in the notification. (ReviewX's own review form saves without the hooks NotificationX listens to, so a review written there is not added until the notification is regenerated or saved.) |
| 5 | Deactivate WooCommerce (ReviewX stays) | Install message; no PHP warning or error |
