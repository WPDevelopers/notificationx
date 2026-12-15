# Free ⇄ Pro: features moved to Pro (issue #242)

WordPress.org asks that the free plugin has no code that only works with the paid one (Guideline 5). Issue #242 moves such features to NotificationX Pro. For each one:

- **Free keeps** only the hook point, a locked control (lock icon and "Pro" label, the field's `is_pro`) and the default behaviour.
- **Pro holds** the logic and answers for the feature on one filter.
- **One gate:** free asks `Admin::pro_supports( $feature )`, which is `NotificationX::is_pro() && true === apply_filters( 'nx_pro_supports', false, $feature )`. No `class_exists` checks or other filters.
- **Saved values** are kept and ignored while Pro is off; they are never deleted.
- **Release order:** Pro first, then free. An older free never asks, and Pro still works with it; a newer free with an older Pro treats the feature as not supported.
- **Older Pro notice:** `Admin::pro_misses_gate()` is true when Pro is active but nothing hooks `nx_pro_supports` (a Pro from before the gate). The existing non-dismissible "NotificationX Pro needs a compatibility update." notice then shows, without a version number, to users who can update plugins. No version number decides it, so every Pro that has the gate must hook `nx_pro_supports` from a class that always loads. These do: `Feature\SalesFeatures` (`order_status`), `Core\RoleManagement` (`role_management`), `Admin\Settings` (`report_frequency`), `Core\Targeting` (`targeting`) and `Feature\LeadFields` (`lead_fields`). Type and Extension classes do not count: they load only while their module is on, so `Types\NotificationBar` (`bar_schedule`) and `Types\Conversions` (`product_filter`) answer only then. Release dependency: free with this notice ships with a Pro that has at least one of the always-loaded answers; a Pro with only `bar_schedule` or `product_filter` would get the notice while those modules are off.

## Pro feature keys

The keys are the same in free and Pro. Add a row here with each move.

| Key | Feature | Free alone | Free + a Pro that answers | Free + a Pro that does not answer (older Pro) | Pro class that answers |
|---|---|---|---|---|---|
| `bar_schedule` | Notification Bar schedule (Customize → Schedule) | Fields locked; `NotificationBar::schedule_excludes()` answers false, so bars always show | Fields unlocked; Pro's `schedule_excludes()` applies the schedule; "Why isn't it showing?" gets Pro's schedule reason | Fields hidden (decision D5); bars always show | `NotificationXPro\Types\NotificationBar` |
