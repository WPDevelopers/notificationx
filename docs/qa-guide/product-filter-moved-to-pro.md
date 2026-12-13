# Test Plan: "Show Purchase Of" moved to Pro for four sources

**Audience:** QA tester running the NotificationX (free) and NotificationX Pro release candidates that carry this change.
**Release under test:** free from branch `fix/242-g5-10-product-filter` (built on `fix/242-g5-4-bar-schedule`, merge that first), Pro from branch `fix/242-g5-10-product-filter` (cut from `dev`). Release Pro first.

## What changed

"Show Purchase Of" and "Exclude By" (Content tab) filter notifications by product. For EDD, WooCommerce reviews, WooCommerce sales reviews and ReviewX, that filter is done by NotificationX Pro now (issue #242, G-5.10, key `product_filter`; see [../architecture/pro-free-relationship.md](../architecture/pro-free-relationship.md)). Free keeps its own filter for WooCommerce, WooCommerce Sales, SureCart and FluentCart. Saved values are kept in every setup.

| Setup | Fields for the four sources | Entries of the four sources | WooCommerce / Sales / SureCart / FluentCart |
|---|---|---|---|
| New free alone | Locked (lock icon, "Pro") | Not filtered by product | Fields unlocked, filtered as before |
| New free + new Pro | Unlocked | Filtered (all four) | As before |
| New free + older Pro | EDD and WooCommerce reviews: editable. ReviewX and WooCommerce sales reviews: disabled (greyed out) | EDD and WooCommerce reviews filtered by the saved values; ReviewX and WooCommerce sales reviews not filtered | As before |
| Older free + new Pro | Unlocked (as before) | Filtered (all four; ReviewX filter kept once) | As before |

## Setup

1. WooCommerce with two products, **P1** and **P2**, each with one approved review; Easy Digital Downloads with two downloads, **D1** and **D2**, each with one completed payment; ReviewX active.
2. Builds: new free and new Pro; for the mixed rows, the previous release of the other plugin.

## Cases

| # | Steps | Expected |
|---|---|---|
| 1 | New free + new Pro: new notification, source ReviewX, Content → "Show Purchase Of" = Selected Product, P1; save | Field unlocked; only the P1 review shows on the site |
| 2 | Same with source WooCommerce reviews, then WooCommerce sales reviews (type WooCommerce, source Reviews) | Field unlocked; only P1 shows |
| 3 | Same with source EDD, D1 | Field unlocked; only D1 shows |
| 4 | "Exclude By" = Selected Product, P1, for each of the sources in 1–3 | P1 / D1 never shows |
| 5 | Deactivate Pro; open the notifications from 1–4 in the builder | Fields locked for the four sources; saved values still there (reactivate Pro: they apply again) |
| 6 | Same: open the site | Entries of those notifications not filtered by product |
| 7 | Free alone: WooCommerce sales notification with "Show Purchase Of" = P1 | Field unlocked, only P1 shows (free's own filter) |
| 8 | New free + previous Pro release: open the notifications from 1–3 | EDD and WooCommerce reviews: fields editable, filtered as saved; setting "Show Purchase Of" to "All" clears the filter. ReviewX and WooCommerce sales reviews: fields disabled with the saved value, not filtered |
| 9 | Previous free release + new Pro: case 1 | As case 1; one ReviewX entry is not checked twice (no visible difference) |
