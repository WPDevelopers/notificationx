# Test Plan: Notification Bar schedule moved to Pro

**Audience:** QA tester running the NotificationX (free) and NotificationX Pro release candidates that carry this change.
**Release under test:** free from branch `fix/242-g5-4-bar-schedule`, Pro from branch `fix/242-g5-4-bar-schedule` (both cut from `dev`). Release Pro first.

## What changed

The bar schedule (Customize → Schedule: daily, weekly or custom dates with a time window) is checked by NotificationX Pro now; free keeps the fields and the saved values (issue #242, G-5.4). See [../architecture/pro-free-relationship.md](../architecture/pro-free-relationship.md), key `bar_schedule`.

| Setup | Schedule fields | A bar outside its schedule | "Why isn't it showing?" |
|---|---|---|---|
| New free alone | Locked | Shows (free ignores the schedule) | No schedule reason |
| New free + new Pro | Unlocked | Hidden | "It's outside its schedule right now" (from Pro) |
| New free + older Pro | Hidden (decision D5) | Shows | No schedule reason |
| Older free + new Pro | Unlocked (as before) | Hidden (older free checks it) | As before |

## Setup

1. Two bars on the home page: **A** with a daily window that contains now, **B** with a daily window that ends one hour ago (times are in UTC as before; "Why isn't it showing?" shows them in site time).
2. Builds: new free and new Pro; for the mixed rows, the previous release of the other plugin.

## Cases

| # | Steps | Expected |
|---|---|---|
| 1 | New free + new Pro: open the home page | A shows, B does not |
| 2 | Same: B → "Why isn't it showing?" | "It's outside its schedule right now" with the daily window |
| 3 | Same: open B in the builder, Customize | Schedule fields unlocked, values as saved |
| 4 | Deactivate Pro: home page | A and B both show |
| 5 | Same: B in the builder | Schedule section with a lock; values still saved (reactivate Pro: they apply again, case 1) |
| 6 | Same: "Why isn't it showing?" for B | No schedule reason |
| 7 | New free + previous Pro release | Schedule section not shown; A and B show |
| 8 | Previous free release + new Pro | As case 1 and 3 |
