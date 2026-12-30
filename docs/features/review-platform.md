# Review platform line

A review notification can add a short line such as **"on Google"** or **"on WordPress.org"** to its card, so visitors see where the review was posted. It is plain text in one of the card's rows, away from the stars. No logo and no colour change. Free offers WordPress.org; NotificationX Pro adds Google for its Google Reviews source (see [Adding a platform](#adding-a-platform)).

## The setting

- **Where:** builder → **Content** → **Review Platform**, right after the Notification Template ([GlobalFields.php:1013](../../includes/Extensions/GlobalFields.php#L1013)). Not in Quick Builder.
- **Stored as:** `review_platform` in the notification's settings: `none` (the field default), `wordpress_org` or, with Pro, `google`.
- **Who sees it:** only these sources, each with its own platform (`ReviewPlatform::platforms()`, [ReviewPlatform.php](../../includes/Core/ReviewPlatform.php)):

| Source | Options |
| --- | --- |
| WordPress.org (`wp_reviews`) | None, WordPress.org |
| Google Reviews (`google_reviews`, added by Pro) | None, Google |

  Every other source (WooCommerce, ReviewX, Freemius, Zapier, Bit Integrations, Custom Notification) never shows the field and never sends a value.
- **Existing notifications:** they have no key; `normalize_post()` fills `none` on read and nothing is written, so their cards look exactly as before.

## How it works

1. **Server guard.** `ReviewPlatform::normalize()` keeps `review_platform` only when the platform is offered to the notification's source; otherwise it removes the key. It runs on `nx_filtered_post` (the frontend, Cross Domain Notice and shortcodes) and on `nx_preview_settings_{source}` of each source that offers a platform (the builder Preview).
2. **Frontend check.** `getReviewPlatform()` ([ReviewPlatform.tsx](../../nxdev/notificationx/frontend/themes/helpers/ReviewPlatform.tsx)) checks the same pair again and returns the platform's name from its own list. The saved value is never printed.
3. **Which row.** `pickReviewPlatformRow()` reads the rows' template text before the tags are filled in, so edited templates and Advanced Templates work too:
   1. the row with `{{time}}`;
   2. else the row with the plugin, place or product name;
   3. else the first row.

   If that row holds the stars (`{{rating}}`), no line is shown.
4. **Markup.** At the end of the row, before the "by NotificationX" credit. The dot ends the row's own text, and the line follows it:

   ```html
   <span>2 days ago<bdi class="nx-review-platform-sep" aria-hidden="true">&nbsp;·</bdi></span> <bdi class="nx-review-platform nx-review-platform-google">on Google</bdi>
   ```

   The line takes the row's font size and colour (Advanced Design text colour and Card Size included). The line and the dot are `<bdi>`, not `<span>`, so the theme rules that style the template's own spans by position (`p > span`, `> span span`) don't reach them. The line wraps like the rest of its row, so it never makes a narrow card wider (on phones the card has a fixed width). The rows are flex boxes, so when the line doesn't fit it moves to a new row as a whole; the dot stays at the end of the text before it (joined by the no-break space inside the dot's `<bdi>`, which hides with it), and the new row starts with "on", never "·". Only the Verified Cards Scorecard corner keeps the line on one line, cut with an ellipsis; Verified Cards show no dot.

   At 576px and below, total-rated, reviewed, review_saying and the Google map theme hide the name in row 2; the line is hidden with it (the map theme's rule is in Pro's `_map-theme.scss`).

| Layout | WordPress.org | Google |
| --- | --- | --- |
| total-rated, reviewed | row 2, after the plugin name | not shown (row 2 is right above the stars) |
| Google map theme | — | not shown (row 2 is right above the stars) |
| review_saying | row 2 | — |
| review-comment, review-comment-2 | row 1, after "just reviewed" | row 3, after the time (no stars) |
| review-comment-3 | row 3, after the time | row 3, after the time (no stars) |
| Verified Card Scorecard | top right, under the time, on its own line | not shown when the card has a rating (the corner is right above the stars) |
| Verified Card Ratings | left column, under "people rated" | not shown (the column is beside the stars) |

**Google: never next to the stars.** Google's brand rule says not to put stars by the Google name. Pro registers Google with `apartFromStars`, so its line is also left out when the chosen row is right above or below the star row (edited templates and Advanced Templates too), and on Verified Cards that show stars. The saved value is kept; only the card leaves the line out.

**Never shown:** on Pro's one-line mobile card (`is_mobile`) and on the slim Verified Card (480px and below). Both have one line that already holds the stars.

## Translation

- "on %s" is one string with the context "review platform: on Google", so translators can move or change the words around the name ("auf %s", "%s'da").
- Platform names ("Google", "WordPress.org") are brand names and are not translated.
- The dot is decoration: `aria-hidden`, so screen readers read "NotificationX on WordPress.org".

## Adding a platform

Add it with two filters, which must match. A platform for a source that only Pro has belongs in Pro.

```php
add_filter( 'nx_review_platforms', function ( $platforms ) {
    $platforms['example'] = [ 'name' => 'Example', 'sources' => [ 'example_reviews' ] ];
    return $platforms;
} );
```

```js
wp.hooks.addFilter( 'nx_frontend_review_platforms', 'my-addon', ( platforms ) => ( {
    ...platforms,
    example: { name: 'Example', sources: [ 'example_reviews' ] },
} ) );
```

- The id is `a-z`, `0-9` and `_`. Each entry has the name and the sources that offer it; an entry without them is dropped. A built-in platform can't be changed or removed.
- Add the PHP filter before `init`, so the builder Preview gets the guard for the new source.
- Set `apartFromStars: true` (JS) when the platform's brand rules don't allow its name next to the stars.
- Pro's Google is in its `includes/Extensions/Google/GoogleReviews.php` (`review_platform()`) and `nxdev/frontend-themes/features/reviewPlatform.ts`.
- A platform built into Free goes in `ReviewPlatform::PLATFORMS` (PHP) and `REVIEW_PLATFORMS` (TS).

## Tests

- PHP: `tests/test-review-platform.php` (field, options per source, guard, preview, existing notifications, the filter). Google: `tests/test-review-platform-google.php` in Pro.
- Jest: `tests/js/frontend/review-platform.test.js` (row choice per layout, Verified Cards, mobile and slim cards, None and invalid values give the same markup, Card Size, translation, RTL, the filter).
- The golden suites (`golden-render`, `card-size-golden`) pass unchanged: None adds no markup.

## QA checklist

1. WordPress.org source, each classic layout: choose **WordPress.org**; the line shows in the row in the table; set **None** again; the card is as before.
2. Google Reviews (Pro): the comment layouts show "on Google" after the time; total-rated, reviewed, the map theme, Scorecard (with a rating) and Ratings show no line and look exactly as with None.
3. Card Size Compact and Large: the line scales with the card.
4. Phone width with Pro's mobile layout on: no line. Slim Verified Card (≤480px): no line.
5. RTL site language: the line sits at the row's end on the left.
6. Advanced Design with a dark background and text colour: the line uses the text colour.
7. Switch the source after choosing a platform: the other source never shows the line.
