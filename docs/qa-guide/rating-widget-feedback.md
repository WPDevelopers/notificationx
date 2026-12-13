# Test Plan: "Rate NotificationX" box and review notice

**Audience:** QA tester running the NotificationX (free) release candidate that carries this change.
**Release under test:** the next free release built from branch `fix/242-g10-rating` (cut from `dev`). NotificationX Pro is not changed.

## What changed

WordPress.org asks that a rating prompt sends nothing on its own, treats every rating the same and asks for an honest review (issue #242, G-10).

| Before | After |
|---|---|
| Five stars emailed WPDeveloper at once | A star click sends nothing |
| Only five stars got the WordPress.org review link | Every rating gets the same thanks and the same review link |
| One to four stars opened a form that emailed the site URL, the admin email and the name of user 1 with the message | Private feedback is its own step: a message, an optional contact email, a line saying what is sent, and "Send feedback" |
| No way to hide the box without sending | "Hide" (before or after choosing a star) hides it and sends nothing; opening the review link hides it from the next load |
| Review notice asked for "a 5-star rating" ("Ok, you deserve it!") | It asks for an honest review ("Write a review") |

The email holds only the rating, the message, the contact email if typed (also as Reply-To), and the WordPress and NotificationX versions. The readme has a new "External services" section for it.

Automated coverage: `tests/js/admin/rating-widget.test.js` (Jest), `tests/test-rating-feedback.php`, `tests/test-security-send-rating.php`, `tests/test-wporg-compliance.php` (PHPUnit).

## Setup

1. Test site with the free release candidate; a mail catcher (for example a "log emails" plugin or a local mail trap) so you can see what is sent.
2. Reset the box: `wp option delete nx_feedback_shared`.
3. Open **NotificationX → Add New** (the box is in the right sidebar of the builder). Browser developer tools, **Network** tab, filter `send-rating`.

## Cases

| # | Steps | Expected |
|---|---|---|
| 1 | Click each star from 1 to 5 (reset between) | No `send-rating` request. "Thanks for rating NotificationX!", the same text and the same "Write a review on WordPress.org" link for every rating |
| 2 | Click the review link | wordpress.org NotificationX reviews open in a new tab; nothing is sent |
| 3 | Click "Send private feedback instead" | A message box, an optional email box and the line "Sent to WPDeveloper by email: your rating, this message, the email above if you enter one, and your WordPress and NotificationX versions. Nothing else." "Send feedback" is disabled while the message is empty or only spaces |
| 4 | Type a message, leave the email empty, click "Send feedback" | One request; "Your feedback was sent to WPDeveloper."; the email has the rating, the message and the versions only (no site URL, site name, admin email or user name) |
| 5 | Reset, repeat with a contact email | The email also shows it under "Reply to:", and its Reply-To header is that address |
| 6 | Reset, click a star, then "Hide" | The box disappears; one `send-rating` request with `dismiss` only; no email |
| 7 | Reload the builder after 4 or 6 | The rating box stays hidden; the support chat block is still there |
| 8 | Make sending fail (for example a mail plugin that refuses), send feedback | "The feedback could not be sent. Please try again."; the message stays in the box |
| 9 | Show the review notice (or read it in `includes/Admin/Admin.php`) | It asks for an honest review; the button reads "Write a review" and opens the WordPress.org review page |
| 10 | Reset. Use only the keyboard: Tab to the stars, press Enter (or Space) on one | Same as case 1; focus moves to "Thanks for rating NotificationX!" |
| 11 | Reset. Before choosing a star, click "Hide" under the stars | The box disappears; one `send-rating` request with `dismiss` only |
| 12 | Reset. Choose a star, click the review link, then reload the builder | The review page opens; one `send-rating` request with `dismiss` only; after the reload the rating box is gone |
| 13 | In the feedback step, type `name@localhost` or `not an address` as email and send | "Enter a valid email address, or leave it empty."; nothing is sent |
| 14 | Send feedback, then (as the same user, within 10 minutes) send again from another browser tab | The second send fails with "The feedback could not be sent"; only one email arrives |
