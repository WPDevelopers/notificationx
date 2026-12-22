# Test Plan: Zapier / IFTTT webhook key

**Audience:** QA tester running the next NotificationX free release candidate, with NotificationX Pro for the Zapier and IFTTT settings screens.

## What changed

`POST /wp-json/notificationx/v1/notification/{id}` (and the same route under `/wp-json/notificationx/`) is the webhook Zapier and IFTTT call to add an entry. It now accepts only the random key shown in **NotificationX → Settings → API Integration**. The old key, `md5(home_url())`, is refused in every case; earlier versions still accepted it for 14 days after the update that created the random key.

| Change | What you can see |
|---|---|
| Only the random key is accepted | A Zap or applet still using the old key gets an error; nothing is stored |
| Checking a key never writes anything | Options stay the same after a refused call |
| One admin notice for sites set up with the old key | Shown to settings editors on sites that had Zapier / IFTTT notifications when the random key was created, whose 14-day window was still open, or where an earlier version recorded a use of the old key; it goes away with **Dismiss** or after the first call with the random key |
| The window options are deleted on update | `nx_integration_api_key_grace_started_at`, `nx_integration_api_key_grace_first_seed` and `nx_integration_legacy_key_last_used_at` no longer exist |

**Release note:** "Zapier and IFTTT: only the API key shown in NotificationX → Settings → API Integration is accepted. Integrations still using the old key must be updated with it."

Automated coverage: `tests/test-security-integration-key.php` (key check, seeding and notice rules) and `tests/test-security-integration-key-rest.php` (real REST requests on both routes, Zapier and IFTTT sources).

## Setup

1. Test site with the release candidate and NotificationX Pro, `WP_DEBUG` and `WP_DEBUG_LOG` on.
2. Turn on the **Zapier** module in **NotificationX → Settings → Modules** and create an enabled **Sales → Zapier** notification. Note its id as `Z`.
3. Compute the old key: `wp eval 'echo md5( home_url( "", "http" ) ), PHP_EOL;'` → `OLD`; and with `"https"` → `OLD_S`.
4. Copy the random key from **Settings → API Integration** → `NEW`.

```
POST() { curl -s -X POST "https://site.test/wp-json/notificationx/v1/notification/Z" \
  -H 'Content-Type: application/json' \
  -d "{\"api_key\":\"$1\",\"name\":\"QA\",\"title\":\"QA product $2\"}"; echo; }
```

## Cases

**T1. Old key refused.** `POST OLD t1` and `POST OLD_S t1`. Expected: `{"data":"","error":"Error: Invalid API key."}` and no new entry.

**T2. New key works.** `POST NEW t2`. Expected: `error:false`, the entry is stored.

**T3. Un-versioned route.** Repeat T1 and T2 against `https://site.test/wp-json/notificationx/notification/Z`. Same results.

**T4. Site that comes from before the random key.** Simulate it:
```
wp option delete nx_integration_api_key nx_integration_key_seeded_version nx_integration_legacy_key_notice
```
Load any admin page as an administrator, then copy the new random key from **Settings → API Integration** again as `NEW` (the old one was deleted). Expected: the red notice "A Zapier (or other webhook) integration is still calling NotificationX with the legacy API key. Those calls are now being rejected …" with **Get the new key** and **Dismiss**. `POST OLD t4` is refused.

**T5. Notice goes away.** Click **Dismiss**: the notice is gone on reload. Repeat T4, then `POST NEW t5` instead: the notice is gone on the next admin page.

**T6. No notice on other sites.** On a fresh install, or a site that already had the random key and adds a Zapier notification later (`wp option update nx_integration_key_seeded_version 0.0.1`, load an admin page): no notice.

**T7. Unknown notification id.** `POST NEW` against `/notification/999999`. Expected: `error:false`, nothing stored, no PHP warning in `debug.log`.

**T8. Settings screens and Brevo (Pro).** The Zapier and IFTTT API key fields show `NEW`. A Brevo webhook set up with `NEW` still stores contacts.

## Cleanup

Delete the QA entries and the Zapier notification.
