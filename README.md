# KitMage WC Memberships Extension

KitMage adds a shared six-week release schedule to one WooCommerce Memberships plan. It requires WooCommerce and WooCommerce Memberships.

## Set up Held by Winter

1. Use a location-based WordPress timezone, such as Chicago, and enable pretty permalinks. Create a WooCommerce virtual product for enrollment. Create a WooCommerce Memberships plan that grants access when that product is purchased. Use fixed dates, starting January 24 and ending March 14, 2027. KitMage enforces the exact end time of midnight Central on March 14.
2. Create a hub and six weekly WordPress pages. Put `[kitmage_wcmx_hub]` in a Shortcode block on the hub. Add the writing to the normal page editor. Enable Discussion on the weeks that should have moderated member comments, and use a page template that includes comments.
3. In the Memberships plan, restrict the seven pages to that plan with **Immediately** access and leave restricted excerpts disabled. KitMage applies the weekly dates on top of those rules. Configure these rules before publishing course content. You can set them from each page or from the plan.
4. Go to **WooCommerce → KitMage Experience** and enter the enrollment product ID and membership plan ID. Select the seven pages. The first Sunday defaults to January 24, 2027. Save before you publish the pages and open enrollment.
5. Add the hub URL to the product purchase note so buyers can find it after checkout. Tell buyers that Saturday, January 30 is the final enrollment day and Saturday, March 13 is the final day to revisit material or save PDFs, both in Central time. If the plan uses the native Members Area, disable its Content listing so members follow the hub’s release links. Review any Memberships email copy that refers to renewals.
6. Exclude the hub, weekly pages, and requests with the `kitmage_wcmx_media` query parameter from full-page and CDN caching. If your CDN ignores query strings by default, add an explicit bypass for these requests.

Week 1 opens on January 24. Week 2 opens and enrollment closes on January 31. The next releases are February 7, 14, 21 and 28. All six weeks stay open through March 13. Each change occurs at 12:00 a.m. in `America/Chicago`. The date calculation uses local calendar weeks, including across daylight saving changes.

## Add private audio and PDFs

Create a PHP-readable directory outside the web document root. It must have no public URL, including through server aliases or symlinks. Define its absolute path in `wp-config.php` before WordPress loads:

```php
define( 'KITMAGE_WCMX_MEDIA_DIR', '/absolute/path/to/held-by-winter-media' );
```

Use your host's file manager or SFTP to put MP3, M4A, OGG, WAV, and PDF files there. Use letters, digits, dashes, underscores, and periods in filenames. Enter each filename on the KitMage settings screen. The inline player and PDF link appear below the writing. Audio omits a download button, and file requests check the member and release dates. PDF downloads that members have saved remain usable.

## Verify on staging

- Test a buyer before kickoff and a buyer during Week 1. Both should see all six tiles once Week 1 opens, with only released, published pages clickable.
- Check a locked tile's page link and media URL directly. Repeat while logged out, after a membership is cancelled, and after the cohort closes. Check that private files have no public URL. Confirm MP3 playback and seeking on a phone.
- Test checkout just before and after the enrollment cutoff, including with the enrollment product already in the cart. Test a payment submitted before cutoff that clears afterward using your actual gateway.
- Confirm a member can submit a comment for moderation on an open week, and that comments are unavailable to guests and expired members.
