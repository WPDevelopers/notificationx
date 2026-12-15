# Test Plan: "update NotificationX Pro" notice for a Pro without the feature gate

**Audience:** QA tester running the NotificationX (free) and NotificationX Pro release candidates that carry this change.
**Release under test:** free from branch `fix/242-older-pro-notice` (cut from `fix/242-g5-4-bar-schedule`, which adds the Pro gate). Pro: the release candidate and the previous Pro release. Release Pro first.

## What changed

With a new free and a Pro from before the feature gate (it does not answer `nx_pro_supports`), the features moved to Pro stop working and their fields are hidden (see [../architecture/pro-free-relationship.md](../architecture/pro-free-relationship.md)). Free now tells the site owner: the existing "update NotificationX Pro" admin notice shows in that case too, without a version number (that Pro already meets the minimum version the notice names). It is decided by `Admin::pro_misses_gate()`, not by a version number.

| Setup | Notice |
|---|---|
| New free alone | None |
| New free + new Pro | None (also with every module off; needs a Pro that has at least one always-loaded answer, see the release dependency in the architecture doc) |
| New free + previous Pro release | "NotificationX Pro needs a compatibility update." with an Update link to the Plugins screen; no dismiss button |
| Older free + new Pro | None (older free has no such check) |
| New free + a Pro older than the minimum version | Unchanged: "NotificationX Pro needs a compatibility update. Please update to the v… or later version." |

## Cases

| # | Steps | Expected |
|---|---|---|
| 1 | New free + previous Pro release, as an administrator: open the Dashboard, the Plugins screen and NotificationX → All NotificationX | The notice on each page; Update opens the Plugins screen; it cannot be dismissed |
| 2 | Same, as an Editor | No notice |
| 3 | Update Pro to the release candidate, reload | No notice |
| 4 | Deactivate Pro (free alone), reload | No notice |
| 5 | Previous free release + new Pro | No notice |
| 6 | New free + new Pro: Settings → Modules, turn every module off, save, reload | No notice |
