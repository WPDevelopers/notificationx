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
| `lead_fields` | Lead Name and Email: the Elementor "NotificationX Form" widget's Name and Email fields, storing them on `popup-submit`, and showing them in Feedback Entries and the MCP entry abilities | The widget shows the two "available in NotificationX Pro" notices and collects the Message only; `popup-submit` stores no name or email; the Feedback Entries list, screen and MCP list carry none (saved values stay in the database) | Pro injects the widget controls and prints the fields (`nx_form_widget_lead_fields`), stores them (`nx_popup_submission_data`) and lists them (`nx_feedback_entries_item`, the JS filters `nx_feedback_entries_columns` / `nx_feedback_entry_details`); the CSV and MCP export columns come from `nx_feedback_entries_csv_headers` / `_cells` | Widget fields, screen columns and MCP list fields gone until Pro is updated (decision 1); free still stores name and email (temporary branch in `PopupNotification::handle_popup_submission()`, decision 2), so no lead is lost; CSV and MCP export columns as before | `NotificationXPro\Feature\LeadFields`, `NotificationXPro\Extensions\Elementor\ElementorManager` |
