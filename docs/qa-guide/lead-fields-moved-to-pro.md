# Test Plan: Lead Name and Email moved to Pro

**Audience:** QA tester running the NotificationX (free) and NotificationX Pro release candidates that carry this change.
**Release under test:** free and Pro from branch `fix/242-g4-lead-fields`. Release Pro first.

## What changed

The visitor's Name and Email on Popup and Exit Intent forms and on the Elementor "NotificationX Form" widget belong to NotificationX Pro now; free keeps only the hook points (issue #242, G-4). See [../architecture/pro-free-relationship.md](../architecture/pro-free-relationship.md), key `lead_fields`. The Popup and Exit Intent name and email inputs already came from Pro; this change moves the rest: the widget's Name and Email fields, storing them, and showing them in Feedback Entries and the MCP entry abilities. Saved values are never deleted.

| Setup | Widget Name/Email | Stored on submit | Feedback Entries Name/Email | CSV / MCP export | MCP list |
|---|---|---|---|---|---|
| New free alone | Two "available in NotificationX Pro" notices; form has the Message only | Not stored | No columns, no stand-in values, no blur, no upgrade alert | No columns | No fields |
| New free + new Pro | Controls and fields as before | Stored as before | Columns and details as before | Columns as before | Fields as before |
| New free + older Pro | Notices; fields gone from live forms until Pro is updated (decision 1) | Stored as before (temporary free branch) | No columns | Columns as before | No fields |
| Older free + new Pro | As before | As before | As before | As before | As before |

## Setup

1. Elementor active. One Popup notification with theme five (name, email and message fields) and a page with the "NotificationX Form" widget bound to it, Name and Email switched on (with Pro).
2. Builds: new free and new Pro; for the mixed rows, the previous release of the other plugin.

## Cases

| # | Steps | Expected |
|---|---|---|
| 1 | New free + new Pro: Elementor editor, the widget's Form Settings | Name Field and Email Field headings, each followed by Show, Column Width, Label, Placeholder, Required, as before |
| 2 | Same: submit the widget form and the Popup form on the site | Both succeed; Feedback Entries lists name, email and message |
| 3 | Same: Feedback Entries | Columns Email Address (before Message) and Name (after Message) with the real values; View shows Name and Email before Message; Export CSV has Name and Email Address |
| 4 | Deactivate Pro: the widget in the editor | The two notices under the headings; no Name/Email controls |
| 5 | Same: the page with the widget | Form shows the Message field only |
| 6 | Same: Feedback Entries | No Email Address or Name column, no "example@mail.com" or "John Doe", no blur, nothing opens on click; the entries from case 2 are still listed with their messages |
| 7 | Reactivate Pro | Name and email from case 2 show again (nothing was deleted) |
| 8 | New free + previous Pro release: submit the Popup form | Saved with name and email (Export CSV shows them); the widget's fields are gone until Pro is updated |
| 9 | Previous free release + new Pro | As cases 1–3; no control or field appears twice |
