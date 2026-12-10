# Test Plan: Setup Wizard usage-data consent

**Audience:** QA tester running the NotificationX (free) release candidate that carries this change.
**Release under test:** the next free release built from branch `fix/242-g13-setup-consent` (cut from `dev`). NotificationX Pro is not changed.

## What changed

The Setup Wizard's Welcome step used to opt the site into usage tracking when the user clicked **Get My Recommendations**: the same button that starts the wizard. WordPress.org asks for a separate, explicit choice (issue #242, G-13).

| Before | After |
|---|---|
| "Get My Recommendations" starts the wizard **and** sends usage data to WPDeveloper | "Get My Recommendations" only starts the wizard |
| No checkbox; the fine print says the button shares data | A **Share usage data** checkbox, unticked by default; data is sent only when it is ticked |
| Any user who can use NotificationX could opt the site in | Only a user with `manage_options` (an administrator) sees the checkbox, and the server refuses anyone else |

"I'll do this Manually" is unchanged: it sends nothing. The "Find out what we collect." modal is unchanged, apart from its first line.

Automated coverage: `tests/test-setup-wizard-consent.php` (PHPUnit), `tests/js/admin/setup-wizard-consent.test.js` (Jest).

## Setup

1. Test site with the free release candidate, NotificationX Pro off or on (no difference).
2. Two users: an **Administrator**, and an **Editor** who has been given access to NotificationX and its settings (with Pro's Role Management, or `wp cap add`).
3. Browser developer tools open on the **Network** tab, filtered on `miscellaneous`.
4. Before each case, reset consent and the wizard:
   ```
   wp option delete wpins_allow_tracking wpins_block_notice nx_onboarding_completed
   ```
5. Open the wizard at **NotificationX → Setup Wizard** (`wp-admin/admin.php?page=nx-setup-wizard`).

## Cases

| # | Steps | Expected |
|---|---|---|
| 1 | As the Administrator, open the wizard | **Above** the two buttons: a **Share usage data with WPDeveloper…** checkbox, **not ticked**, whose text says data is sent once now, then once a day, and once on deactivation; under it "We never track your site visitors or content. Find out what we collect." |
| 2 | Leave the box unticked, click **Get My Recommendations** | Step 2 (Business Details) opens. **No** `miscellaneous` request with `setup_wizard_optin`. `wp option get wpins_allow_tracking` → not found |
| 3 | Reset, tick the box, click **Get My Recommendations** | Step 2 opens. One `miscellaneous` request with `action: setup_wizard_optin`. `wpins_allow_tracking` contains `notificationx` |
| 4 | Reset, tick the box, untick it, click **Get My Recommendations** | As case 2: nothing sent |
| 5 | Reset, click **I'll do this Manually** | Dashboard opens; nothing sent (unchanged) |
| 6 | Click **Find out what we collect.** | The modal opens. Its first line says data is sent only if you allow it (this checkbox or "Allow" in the opt-in notice), once right away, once a day, and once on deactivation. The rows list system details, plugins and theme with the NotificationX version and notification counts, and site URL and name, your email, a site ID and the deactivation reason. Esc, ×, "Got it" and a backdrop click close it, and focus returns to the link |
| 7 | As the Editor, open the wizard | **No** checkbox and no "Find out what we collect." line. **Get My Recommendations** opens step 2 and sends nothing |
| 8 | As the Editor, send the opt-in by hand from the browser console on the wizard page: `wp.apiFetch({ path: '/notificationx/v1/miscellaneous', method: 'POST', data: { action: 'setup_wizard_optin' } })` | `wpins_allow_tracking` stays not found. (The reply still says `{"success": true}`: the route reports success for any handled action, refused or not; known, not changed here) |
| 9 | Finish the wizard after case 3 and after case 2 | Both finish normally; recommendations are the same with or without the box |

## Not affected

- The opt-in notice ("Allow") on other admin pages: unchanged, also `manage_options`.
- What is sent after opting in, and when: unchanged.
