# Test Plan: daily and monthly email reports moved to Pro

**Audience:** QA tester running the NotificationX (free) and NotificationX Pro release candidates that carry this change.
**Release under test:** free from branch `fix/242-g7-2-reports` (cut from `fix/242-g5-4-bar-schedule`, which adds the Pro gate), Pro from branch `fix/242-g7-2-reports` (cut from `dev`). Release Pro first.

## What changed

Free sends the weekly email report. The daily and monthly reports (their date ranges and cron schedules) are NotificationX Pro's now; free keeps the Reporting Frequency field and its saved value (issue #242, G-7.2). See [../architecture/pro-free-relationship.md](../architecture/pro-free-relationship.md), key `report_frequency`.

| Setup | Reporting Frequency field | Report sent | "Select Reporting Day" | Test Report button |
|---|---|---|---|---|
| New free alone | Locked, shows the saved value; with Once Daily or Once Monthly saved, a note under it: "Daily and monthly reports need NotificationX Pro. The weekly report is sent until Pro is active." | Weekly, whatever is saved | Shown whenever reporting is on | Sends the weekly report |
| New free + new Pro | Unlocked | As chosen | Only for Once Weekly (as before) | Sends the chosen frequency |
| New free + older Pro | Hidden | Weekly | Shown whenever reporting is on | Sends the weekly report |
| Older free + new Pro | Unlocked (as before) | As chosen | As before | As before |

A site that saved Once Daily or Once Monthly while Pro was active and then runs free alone now gets the weekly report (free's default) on the chosen day; before, it got none. While reporting is on, leftover daily and monthly events are cleared on the next admin page load (and when Pro is deactivated).

## Setup

1. Settings → Analytics & Reporting: reporting on, a reporting email you can read (or a mail catcher).
2. Builds: new free and new Pro; for the mixed rows, the previous release of the other plugin.

## Cases

| # | Steps | Expected |
|---|---|---|
| 1 | New free + new Pro: set Once Daily, save | Field unlocked; day picker hidden; cron has `daily_email_reporting` (WP Crontrol or `wp cron event list`) |
| 2 | Same: Test Report | Email says "Yesterday" |
| 3 | Deactivate Pro, open the settings | Field locked, still showing Once Daily, with the "need NotificationX Pro" note visible under it (check it on screen, not only in the page source); day picker shown; no monthly note |
| 4 | Same: open any admin page, check the cron | `daily_email_reporting` gone, `weekly_email_reporting` scheduled |
| 5 | Same: Test Report | Email says "In the last 7 Days" |
| 6 | Reactivate Pro | Daily report scheduled again; saved value unchanged |
| 7 | New free + previous Pro release: the settings | No Reporting Frequency field; Test Report sends the weekly report |
| 8 | Previous free release + new Pro | As cases 1 and 2 |

The settings form is built on every load, so the fields follow the active Pro at once.
