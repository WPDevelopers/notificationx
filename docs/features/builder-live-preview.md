# Builder live preview panel

A **Live preview** widget in the builder's sidebar, under Publish. It shows the real front-end card with the unsaved builder values and updates while you edit. The **Preview** button and its popup are unchanged ([builder-preview.md](builder-preview.md)).

## What the user sees

- **Where:** the right sidebar of the Add New and Edit pages, between Publish and the Instructions. The sidebar is sticky, so the panel stays in view while you scroll long Design fields.
- **When:** on the **Design**, **Content** and **Customize** steps (`design_tab`, `content_tab`, `customize_tab`). On other steps it is not shown and sends nothing.
- **Header:**
  - the title "Live preview" is also the show/hide button;
  - **Desktop** / **Mobile** change the frame width;
  - **Replay** plays the entrance animation again.
- **Body:** the card zoomed to the panel's width, never larger than its real size, with a little space around it.

| Screen | Panel |
| --- | --- |
| 1280px and wider | Open |
| 1024–1279px | Collapsed; one click opens it |
| Narrower than 1024px | Not shown (the Preview button stays) |

Whether it is open is not remembered.

## Which notifications have a panel

Floating corner cards only: the notifications the Preview puts in its `active` group. The panel is hidden for:

- bars (`notification_bar`, `press_bar`): they keep their own preview in the builder;
- popups (`popup`, `popup_notification`), exit intent (`exit_intent`) and the cookie notice (`gdpr`, `gdpr_notification`): too large to read in the sidebar;
- inline types (`inline`) and Flashing Tab (`flashing_tab`): no card to show;
- every inline source (`*_inline`);
- every source whose Preview opens its own page (`urls[source]` from `nx_preview_url`; NotificationX Pro's Free Shipping, Order Soon and inline sources).

The type and source list comes from the server, through the Preview button's config: `content_heading.preview.live_preview` (`Preview::live_preview_config()`). Add-ons can change it with the `nx_live_preview_excluded` filter ([Hooks & Filters](../api/hooks-filters.md#in-builder-preview)). The two source rules are always applied.

The panel is not shown when the builder config doesn't contain the list yet, for example a builder cache from before this feature. It appears once the cache is cleared (`delete_transient( 'nx_builder_fields' )`, or a plugin update).

With **Mobile** selected and **Notification Visibility → Mobile** unticked (the site hides the card on phones), the panel shows "This notification is hidden on mobile." instead of an empty frame, and sends nothing.

## How it works

The panel sends the **Preview request** into a frame: the base64 builder values and the per-user preview nonce ([fields/preview/form.ts](../../nxdev/notificationx/fields/preview/form.ts) `previewPayload()`), plus `nx-preview-mode=panel`. The frame is the real front end, so the card is the same as in the Preview popup. That includes:
- the site's theme CSS and the NotificationX CSS;
- NotificationX Pro's themes, animations and parts;
- the sample entries (`nx_preview_entry_*`);
- the phone layout, because the frame has its own width.

Files:
- [fields/preview/LivePreview.tsx](../../nxdev/notificationx/fields/preview/LivePreview.tsx): the widget and the frames;
- [fields/preview/live.ts](../../nxdev/notificationx/fields/preview/live.ts): rules and maths, tested in [live-preview.test.js](../../tests/js/admin/live-preview.test.js);
- [_live-preview.scss](../../nxdev/notificationx/scss/_live-preview.scss);
- [includes/FrontEnd/Preview.php](../../includes/FrontEnd/Preview.php): panel mode, tested in [test-preview-panel.php](../../tests/test-preview-panel.php).

### Updates

- A change is sent **600 ms after the last change** (`LIVE_DELAY`). Values that were already sent are not sent again.
- **When the panel opens,** the first request also waits until the values have not changed for 600 ms (the builder fills in values while it opens), so opening makes one request. That first render plays the entrance animation.
- A change waiting for the request in flight is dropped when the values go back to the ones loading, when the card becomes hidden on mobile, or when the tab is hidden. A waiting Replay is kept.
- **Desktop / Mobile** and **Replay** send at once. Replay always sends.
- **One request at a time.** A change during loading waits, and only the latest one is sent.
- **Two frames take turns.** The new render loads in the hidden frame and replaces the visible one when its card is there, so the panel never goes blank. A thin bar at the top shows that a render is loading.
- **Nothing is sent** while the panel is collapsed, on other steps, for hidden types, or in a hidden browser tab (it catches up when the tab is visible again).
- The frame takes no clicks or focus (`pointer-events: none`, `tabindex="-1"`). The preview page also blocks clicks and form submits.

### Panel mode on the server

`Preview::is_panel_request()` is true only for an **authorised preview POST** (`is_authorized_preview_request()`: nonce + `edit_notificationx`) with `nx-preview-mode=panel`. Pro share links and `nx_preview_trusted_settings` never get panel mode. In panel mode:

- `panel_notifications()` (on `get_notifications_ids`, priority 50, only for the preview's own list):
  - `delay_before` 0.1 s (the front end treats 0 as 5 s);
  - `display_for` a day;
  - `loop` off;
  - `sound` `none`.

  The same timing goes into `settings`, which global-queue notifications use. The site's own notification list is never changed.
- `panel_template()` (on `template_include`, priority 999) serves [views/preview-panel.php](../../includes/FrontEnd/views/preview-panel.php). It is a bare page with the site's `wp_head()` and `wp_footer()` and no page content, so each update is lighter than a full page.
- `panel_styles()` (inline CSS on the `notificationx-public` stylesheet, added in `enqueue_scripts()`) hides scrollbars and switches the entrance animation off (`.nx-notification`, and Pro's `.nx-res-notification`). It stays on for the first load and for Replay (`nx-preview-replay=1`).

### Nothing is counted

The panel's page prints the site's head and footer, so the site's live notifications can be on it too. `quiet_panel_frame()` (on `template_redirect`, priority 1) keeps it from counting views and clicks:

- `nx_ignore_analytics` stops the views that are counted while PHP builds the page;
- the `[notificationx]` and `[notificationx_inline]` shortcodes render nothing;
- Pro's Flashing Tab script and Google tag (`COUNTING_SCRIPTS`) are not loaded.

The same goes for a normal page that a redirect brings into a frame of the builder, for example a language's home page (`is_redirected_frame()`: a GET request for an iframe, sent from the builder). A refused request gets an empty page (see below).

Other plugins' own tracking scripts are not touched.

### Where the card is

When the frame is on the same origin as the admin (the normal case), the panel reads the card's box in the frame. It does this when the card appears, then again after 0.7 s and 1.6 s (images, a replayed entrance). It then zooms to the card.

On another origin it can't read the frame, so it shows the bottom corner of the card's position (the top corner for top positions), 560×260 frame pixels.

If the card doesn't appear within 4 s on a readable frame, the panel shows "The live preview couldn't load on this site. Use Preview instead." The next change tries again.

A card counts only on the panel's own page (`body.nx-preview-panel`). If the server doesn't accept the preview request, `Preview::refuse_panel_request()` (on `template_redirect`, priority 0) answers with an empty page and status 403. The site's own page would run in the hidden frame, where an inline shortcode or Flashing Tab counts views. This happens when the preview nonce is out of date: the user logged in again in the session dialog, or the builder tab is older than the nonce.

For any page that is not its own, the panel shows "The live preview couldn't load. Reload this page and try again.", because a reload of the builder brings a new nonce. It also empties both frames and sends nothing more until then.

If a frame doesn't finish loading within 20 s (`LOAD_TIMEOUT`), the panel stops waiting, shows the first note and sends the change that waited, if there is one.

| Device | Frame size | Theme styles |
| --- | --- | --- |
| Desktop | 1280×720 | desktop (wider than 768px) |
| Mobile | 390×720 | phone (narrower than 480px) |

## Data and privacy

- **Sample data only,** the same as the Preview button by default.
- **Nothing is written:**
  - analytics are off in every preview, and nothing on the panel's page counts;
  - no entries are created;
  - the preview's random `nx_id` means no closed-notification cookie matches a real notification.
- **Admin only:** the nonce and the capability are checked on every request.

## Free and Pro

- **Free only.** Pro needs no change: its code runs inside the frame as on the site.
- With NotificationX Pro 3.3.2 and later:
  - Free Shipping and Order Soon have no panel (their `nx_preview_url`);
  - Pro's sound is off through `sound = none`.

## Accessibility

- The widget is a `section` labelled by its title.
- The title holds a real `button` with `aria-expanded`, plus `aria-controls` while open.
- **Desktop** / **Mobile** are buttons with `aria-pressed`, in a `role="group"` labelled "Preview width". **Replay** is a text button, disabled while the notification is hidden on mobile.
- Both frames have the title "Live preview of this notification" and `tabindex="-1"`. The waiting frame is `aria-hidden`.
- The body sets `aria-busy` while a render loads. There are no live-region announcements: they would interrupt at every change.
- The loading bar and the caret respect `prefers-reduced-motion`. The card inside the frame follows the front end's own reduced-motion rules.

## QA checklist

1. On a comments or sales notification, go to the Design step at 1440px. The panel is open under Publish, and the card matches the Preview popup.
2. Change the theme, a colour (Advanced Design), the text and a font size. About 1 s after you stop, the panel shows the change with no blank moment.
3. Type quickly in a text field. The panel updates once, after you stop (Network tab: one request to the home page per pause).
4. **Mobile** shows the phone layout; **Desktop** goes back. **Replay** plays the entrance animation.
5. Untick **Notification Visibility → Mobile** (Customize step) and choose **Mobile**: you see the note and no request is sent.
6. Collapse the panel and edit: no requests. Open it again: one request with the current values.
7. The Source and Display steps have no panel. Customize does: change the Card size.
8. Bar, popup, exit intent, cookie notice, inline and Flashing Tab notifications have no panel. With Pro, Free Shipping and Order Soon have none either.
9. With Pro: a Pro theme and Cart Peek render in the panel, and a notification with a sound plays nothing.
10. At 1100px the panel starts collapsed; at 1000px it isn't there.
11. Keyboard: Tab reaches the title button, Desktop, Mobile and Replay (never the frame), with a visible focus ring. Space and Enter work. A screen reader announces "Live preview, collapsed/expanded" and "Desktop, toggle button, pressed".
12. Open the builder, log out in another tab and log in again in the session dialog. Change a field: the panel shows the "Reload this page" note and never one of the site's live notifications. Later changes, **Replay** and **Mobile** send no request (Network tab). After a reload it works again.
13. Entries, analytics counts and the notification's saved data are unchanged after editing with the panel open. With Pro, also with a live Flashing Tab (switch the browser tab away and back) and an inline shortcode in the site's footer.
