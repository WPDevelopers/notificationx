# Test Plan: Order Status moved to Pro

**Audience:** QA tester running the NotificationX (free) and NotificationX Pro release candidates that carry this change.
**Release under test:** free from branch `fix/242-g5-2-order-status` (cut from `fix/242-g5-4-bar-schedule`, which adds the Pro gate), Pro from branch `fix/242-g5-2-order-status` (cut from `dev`). Release Pro first.

## What changed

The Order Status field (Content tab, for the WooCommerce, WooCommerce Sales, their Growth Alert (inline) sources, SureCart and FluentCart) is applied by NotificationX Pro now; free keeps the fields and the saved values and counts its default statuses (issue #242, G-5.2). See [../architecture/pro-free-relationship.md](../architecture/pro-free-relationship.md), key `order_status`.

| Source | Free's default statuses |
|---|---|
| WooCommerce, WooCommerce Sales and their Growth Alert sources | Completed, Processing |
| SureCart | Processing, Fulfilled |
| FluentCart | On Hold, Completed, Processing |

The FluentCart field's help now names these defaults (it said Processing & Fulfilled before). These are the fields' defaults, which is what free alone counted before for any notification whose Order Status was never changed. With Pro, an Order Status that was cleared (nothing selected) also counts these defaults; before, SureCart counted Processing only and FluentCart Paid and Processing in that case.

| Setup | Order Status field | A notification with Order Status = Completed only |
|---|---|---|
| New free alone | Locked, shows the saved value; its help starts "Order Status needs NotificationX Pro, so a saved choice is not used until Pro is active." | Counts Completed and Processing orders (the saved value is not used) |
| New free + new Pro | Unlocked | Counts Completed orders only |
| New free + older Pro | Hidden | Counts Completed and Processing orders |
| Older free + new Pro | Unlocked (as before) | Counts Completed orders only (older free reads the field itself) |

## Setup

1. WooCommerce with one Completed and one Processing order for two different products.
2. A WooCommerce sales notification with Order Status set to Completed only (set it while Pro is active), then Regenerate.
3. Builds: new free and new Pro; for the mixed rows, the previous release of the other plugin.

## Cases

| # | Steps | Expected |
|---|---|---|
| 1 | New free + new Pro: open the home page | Only the Completed order's product shows |
| 2 | Same: open the notification in the builder, Content tab | Order Status unlocked, "Completed" selected; the help names the default statuses only (no "needs NotificationX Pro" note) |
| 3 | Deactivate Pro, Regenerate the notification, open the home page | Both orders show |
| 4 | Same: the builder | Order Status locked with the Pro label; "Completed" still saved; the help under it says a saved choice is not used until Pro is active, then names the default statuses |
| 5 | Reactivate Pro, Regenerate | As case 1 (the saved value applies again) |
| 6 | New free + previous Pro release: the builder | No Order Status field; Regenerate shows both orders |
| 7 | Previous free release + new Pro | As cases 1 and 2 |
| 8 | SureCart and FluentCart (if available): repeat cases 1–4 with their Order Status fields | Same pattern; free alone counts the defaults in the table above |

## Note for test builds

The builder caches its field list per free and Pro version. When a test build has the same version number as the build installed before it, clear the cache (save the settings once, or deactivate and reactivate NotificationX) before checking which Order Status fields show and what their help says.
