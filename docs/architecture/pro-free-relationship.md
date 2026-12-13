# Free ⇄ Pro: features moved to Pro (issue #242)

WordPress.org asks that the free plugin has no code that only works with the paid one (Guideline 5). Issue #242 moves such features to NotificationX Pro. For each one:

- **Free keeps** only the hook point, a locked control (lock icon and "Pro" label, the field's `is_pro`) and the default behaviour.
- **Pro holds** the logic and answers for the feature on one filter.
- **One gate:** free asks `Admin::pro_supports( $feature )`, which is `NotificationX::is_pro() && true === apply_filters( 'nx_pro_supports', false, $feature )`. No `class_exists` checks or other filters.
- **Saved values** are kept and ignored while Pro is off; they are never deleted.
- **Release order:** Pro first, then free. An older free never asks, and Pro still works with it; a newer free with an older Pro treats the feature as not supported.

## Pro feature keys

The keys are the same in free and Pro. Add a row here with each move.

| Key | Feature | Free alone | Free + a Pro that answers | Free + a Pro that does not answer (older Pro) | Pro class that answers |
|---|---|---|---|---|---|
| `bar_schedule` | Notification Bar schedule (Customize → Schedule) | Fields locked; `NotificationBar::schedule_excludes()` answers false, so bars always show | Fields unlocked; Pro's `schedule_excludes()` applies the schedule; "Why isn't it showing?" gets Pro's schedule reason | Fields hidden (decision D5); bars always show | `NotificationXPro\Types\NotificationBar` |
| `role_management` | Role Management (Settings → Advanced: who can view, create, edit settings, check analytics) | Section locked; the capability runtime uses `WPDRoleManagement::fixed_cap_map()`; nothing writes roles, so capabilities roles already hold are kept and nothing changes them | Section shown to users who can `delete_users` (Pro's `tab_advanced()`); on save Pro fires `wpd_add_cap` and its `write_role_caps()` writes the roles | Section hidden; nothing writes roles until Pro is updated; capabilities already held are kept; the stored role settings can't be changed (even by a direct post) | `NotificationXPro\Core\RoleManagement` |
