# Test Plan: the Analytics chart without Pro

**Audience:** QA tester running the NotificationX (free) release candidate that carries this change.
**Release under test:** the next free release built from branch `fix/242-g7-1-chart` (cut from `dev`). NotificationX Pro is not changed.

## What changed

The Analytics page and the dashboard's analytics block showed a "Get PRO to Unlock" picture instead of the chart when Pro was not active, and the Total Views, Total Clicks and Click-Through-Rate cards could not be clicked (issue #242, G-7.1). The numbers are the free plugin's own views and clicks, so the chart is now free.

| Before (free only) | After (free only) |
|---|---|
| Teaser picture with "Get PRO to Unlock" | The chart with its filters (notifications, comparison, date range) |
| Counter cards greyed out and not clickable | Cards open the Analytics page on views, clicks or CTR |
| With Pro: chart and cards | Unchanged |

Automated coverage: `tests/js/admin/analytics-chart.test.js` (Jest).

## Setup

1. Test site with the free release candidate and **Settings → General → Analytics → Enable Analytics** on.
2. Two enabled notifications that show on the front end; open a few front-end pages and click a notification so views and clicks exist for today.

## Cases

| # | Steps | Expected |
|---|---|---|
| 1 | Pro off. Open **NotificationX → Analytics** | Three counter cards, then the filters and the chart with today's views. No "Get PRO to Unlock" picture |
| 2 | Change the comparison to clicks, then CTR; pick one notification; change the date range | The chart follows each change |
| 3 | Pick a date range with no data | The chart is empty; no error |
| 4 | Click **Total Clicks** | The Analytics page opens with the clicks comparison |
| 5 | Open **NotificationX → Dashboard** | The analytics block shows the chart (300 px high) instead of the teaser |
| 6 | Turn **Enable Analytics** off | The Analytics menu item is gone as before; nothing else changes |
| 7 | Activate Pro and repeat 1–5 | Same as before this change |
