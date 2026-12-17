# Features

Deep dives on specific NotificationX product features — the cross-cutting flows and design systems that don't map one-to-one to a single Type or Extension. For the per-category reference see [../types/](../types/); for data-source integrations see [../extensions/](../extensions/).

## Feature docs

| Feature | What's inside |
| --- | --- |
| [setup-wizard/](setup-wizard/) | First-run onboarding wizard flow. |
| [exit-intent/](exit-intent/) | Exit-intent popup — built-in themes, add-new-design flow, and the Elementor custom-design task breakdown. |
| [notification-bar/](notification-bar/) | Notification bar (PressBar) reference. |
| [sales-notification/](sales-notification/) | Sales/Conversions notification design authoring. |
| [card-size.md](card-size.md) | Card Size presets (Compact / Default / Large): the setting, the supported themes, `nx_card_size_themes` for add-ons and Pro themes, and what Default guarantees. |
| [mcp/](mcp/) | MCP server — ability registration and the WordPress Abilities API bridge. |
| [frontend-performance/](frontend-performance/) | Public bundle size: the xSpeed report, root causes, what changed in B1, guardrails, and the B2/B3 roadmap. Also optimizer (Delay JS) compatibility. |
| [offer-campaign.md](offer-campaign.md) | Seasonal sale campaign (currently Black Friday / Cyber Monday 2026): the offer notice on the WordPress Dashboard and the pointer beside the NotificationX menu item, the shared WPDeveloper notice and pointer slots, dismissal, and how to start the next campaign. |
| [deactivation-feedback-form.md](deactivation-feedback-form.md) | The "Sorry to see you go" dialog on the Plugins screen: markup, stacking above the admin menu and admin bar, shared ids with other WPDeveloper plugins, fix history. |
| [builder-preview.md](builder-preview.md) | The builder Preview popup: page picker, open in new tab, the add-on toolbar slot, trusted server-side settings, preview analytics. |
| [why-not-showing.md](why-not-showing.md) | "Why isn't it showing?" in the All NotificationX row menu: the checks, their levels and fix links, the admin's own browser check, the REST route and the add-on filter. |
| [click-open-popup.md](click-open-popup.md) | Click-open popup: an Announcement opens on a visitor's click (When to Open, Click Target, `#nx-popup-<id>` links), even if closed before; keyboard, focus, Show On. |
| [wp-consent-api.md](wp-consent-api.md) | WP Consent API: which values NotificationX keeps in the visitor's browser, the consent check before storing them, session copies without consent, consent withdrawn or given later, the `nx_consent_category` filter and the cookie information for consent plugins. |
| [rolling-updates.md](rolling-updates.md) | Updating a site that runs on several servers: why two plugin versions on one database altered `nx_posts` and rewrote the builder cache on every request (Pro issue #80), the version markers that only move forward, the per-version cache key, and the rules for upgrade code. |
