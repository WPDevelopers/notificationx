# Test Plan: Role Management moved to Pro

**Audience:** QA tester running the NotificationX (free) and NotificationX Pro release candidates that carry this change.
**Release under test:** free from branch `fix/242-g6-roles` (cut from `fix/242-g5-4-bar-schedule`, which adds the Pro gate), Pro from branch `fix/242-g6-roles` (cut from `dev`). Release Pro first.

## What changed

Role Management (Settings → Advanced: Who Can View Notification, Create Notification, Edit Settings, Check Analytics) is applied by NotificationX Pro now: Pro writes the chosen roles into the WordPress roles when the settings are saved (issue #242, G-6). Free keeps the section, the saved settings and the capability runtime: administrators always hold every NotificationX capability, and each edit or analytics capability also grants view. See [../architecture/pro-free-relationship.md](../architecture/pro-free-relationship.md), key `role_management`.

Access is stored in the WordPress roles, so a role granted access earlier keeps it in every setup until a Pro save changes it.

| Setup | Role Management section | Saving a change to the roles | An Editor granted "Create" earlier |
|---|---|---|---|
| New free alone | Locked | Not possible (as before: free alone never wrote roles) | Keeps access |
| New free + new Pro | Shown to users who can delete users (as before) | Written to the roles | As saved |
| New free + older Pro | Hidden | Nothing writes roles until Pro is updated | Keeps access |
| Older free + new Pro | As before | Written once (older free writes them) | As saved |

## Setup

1. An administrator and an Editor account.
2. Builds: new free and new Pro; for the mixed rows, the previous release of the other plugin.

## Cases

| # | Steps | Expected |
|---|---|---|
| 1 | New free + new Pro, as the administrator: Who Can Create Notification = Editor, save | The Editor can open NotificationX → All Notifications and create one |
| 2 | Same: remove Editor, save | The Editor loses access (no NotificationX menu) |
| 3 | Add Editor again, save; deactivate Pro | The Editor keeps access; the section is locked for the administrator |
| 4 | Same: as a settings-only user (Edit Settings granted, cannot delete users), post the role keys to the settings | Role settings unchanged (as before) |
| 5 | New free + previous Pro release: the Advanced tab | No Role Management section; the Editor's access unchanged |
| 6 | Same: save the settings; also post `notification_roles` straight to the settings REST route as an administrator | No role changes; the stored role settings stay as they were |
| 7 | Previous free release + new Pro | As cases 1 and 2 |
| 8 | Any setup, as the administrator | Every NotificationX screen opens |
