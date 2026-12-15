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
| `targeting` | Country and user-role targeting (Customize → Targeting: Country Targeting, Set Target Audience) | Section locked; free applies no targeting (its `nx_show_on_exclude` hook acts only with a Pro that does not answer `targeting`), so the notification shows to everyone; `Helper::nx_get_visitor_country_code()` makes no request; no role or country reasons | Section unlocked; Pro's `Targeting` (free's mirror) applies it, looks the country up and adds the reasons to "Why isn't it showing?" | Section hidden (decision D5); a notification with a saved country or role restriction is not shown at all (fail closed, `Targeting::exclude_restricted_without_pro_targeting()`) and "Why isn't it showing?" says it needs NotificationX Pro or a newer version; one without a restriction shows as before | `NotificationXPro\Core\Targeting` |
