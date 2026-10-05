# TFP Insights

Ads and reader numbers for The Fishing Paper in one place, replacing AdSanity.

- **Ads**: one record per ad (image + link + optional dates). When an advertiser sends new artwork, replace the image on their existing ad; the numbers stay together, and published posts the ad is placed in keep the artwork they were published with.
- **Active or Archived**: an active ad shows in its groups (sidebar, banners, directory, Our Advertisers). An archived ad is out of all of them but stays, for good, in every post it is placed in.
- **Counting**, done in the reader's browser so it works with Cloudflare caching:
  - page views of every post and page
  - ad views, counted when at least half the ad (or half the screen, for tall ads) has been showing for a second
  - every link click on every page: links in articles, linked images, ads, email links
- **Not counted**: logged-in staff, known bots and crawlers. No IP address, cookie or visitor ID is stored.
- **Reports** (Insights → Reports), for any date range, with CSV download:
  - **Posts**: views, clicks, and each link clicked on each post
  - **Ads**: views, clicks, click rate
  - **Advertisers**: every visit sent to them, from their ads and from any link to their web addresses
  - **Links**: the most-clicked addresses across the site
- **Share links**: from an advertiser's report you can create a private link to a read-only page of that report, to send to the advertiser.

Ad links are ordinary links straight to the advertiser. Clicks are recorded alongside the link rather than through a redirect, so archiving or deleting an ad never breaks a link on an old page.

## Placing ads

- **Every post** ends with an **Ad / sponsor** block. It says who sponsors the post, and holds the ad artwork if there is any:
  - advertorial with artwork: choose the sponsor (or add a new one: business name and web address), then upload the ad image and its link (**Create the ad**), or pick an ad that already exists;
  - sponsored, no artwork: choose the sponsor only (this replaces the old transparent tracking ad);
  - editorial: **No sponsor (editorial post)**.
- The sponsor is set only in this block (the post editor has no separate Advertisers box). The post then appears in the advertiser's report with its page views, ad views and clicks.
- Artwork added in the block becomes an ad in no group: it shows only in posts. It is listed under **Insights → Ads**, can be used in later posts, and can be put into a group to run in the sidebar or directory.
- **Size** (in the block's settings on the right, once it holds an ad): Small 300px, Medium 430px (the default, AdSanity's usual 430x400), Large 600px, or the full width of the article. On phones the ad always shrinks to fit. The page tells the browser the size, so it loads a smaller copy of the image.
- Until a post is published, the block shows the ad's current artwork (so a post copied from last month's shows this month's). From publishing on, the post keeps that artwork for good: archived or not, whatever its dates.
- **Current locations** (sidebar, banners, the directory, Our Advertisers, issue pages) show the active ads in an **ad group**. The JetEngine listings and the `[tfp_ads]` shortcode / **Ad group** block / Elementor **TFP Ad** widget read the groups.
- **Shortcodes**: `[tfp_ad id="123"]` (shows only while the ad is active and inside its dates; for listings and templates, not posts), `[tfp_ads group="sidebar-short" display="slider|stack|random" interval="6"]`.

## Each new issue

1. **Insights → This issue**, choose the new issue. Its list starts with the previous issue's ads ticked: untick the advertisers who aren't in this issue, tick the new ones, **Save**. Nothing changes on the site yet.
2. Publish the issue as usual. At that moment its ads replace the previous issue's in every position; the previous issue's ads are archived (they stay in the posts they are placed in). A scheduled issue switches when it goes live. Setting the issue back to draft brings back the previous issue's ads.
3. New artwork from an existing advertiser: open their ad and **replace the image** (published posts that show the old artwork keep it).
4. A new ad for the sidebar, banners or directory: **Add ad** (image, link, advertiser, groups) and choose its **Issue** (the upcoming one is picked already; **This issue** has an **Add ad for this issue** button too). Saving puts it in that issue's ads (and in the ads already chosen for later issues). It stays hidden until that issue is published, or shows straight away if it is the live issue. A new advertiser can be added under **Insights → Advertisers** first, with their web address.

The site always shows the ads of the newest published issue. Ads in no group (placed in posts only) are not part of any issue. Archive / Restore in the Ads list still work, but publishing or unpublishing an issue sets the ads in groups to that issue's list again.

Articles can be linked to an issue while both are drafts: the JetEngine relation picker lists draft issues and draft posts (marked "(draft)"), so the issue no longer needs publishing to link them.

Each ad's **In posts** box lists the posts it is placed in. Its **Also show this ad's image in these posts** option puts the current image into all of them, e.g. to correct a mistake in the artwork. Retire an ad by leaving it out of the next issue, not by deleting it: a deleted ad disappears from every post that shows it.

## Sponsored posts

A post's sponsor is the advertiser chosen in its **Ad / sponsor** block (with an ad, the ad's advertiser). The advertiser's report, and the page shared with them, list every post they sponsor with its page views, ad views and clicks on any link in it. The Posts list has an **Advertisers** column showing each post's sponsor.

For posts published before the block chose sponsors: `wp tfp-insights suggest-sponsors` lists a suggested sponsor per post from its ads, `--apply` (optionally with `--only=<post ids>`) sets them.

## Links in articles

Every link click on the site is counted. A click on a link (or a linked image) to an advertiser's web address counts in that advertiser's report, so there is no need to make an ad for a link in an article. Make sure the advertiser lists the web address under **Insights → Advertisers** (once per advertiser, not per link). Use the **Ad** block instead of a plain linked image when the advertiser should also see how often it was viewed, and choose them as the sponsor in the post's Ad / sponsor block when the whole post is theirs.

## Moving off AdSanity (WP-CLI, on the server)

Take a backup first (UpdraftPlus).

1. Install and activate this plugin with AdSanity still active. Counting starts straight away, next to AdSanity's.
2. Import: `wp tfp-insights import-adsanity --dry-run`, check the list, then run it without `--dry-run`.
   - The import creates ads, advertisers (one per web address) and groups, and copies all AdSanity history.
   - It is safe to run again.
   - History is copied only for days before Insights started counting (`tfp_ins_live_since`), so no day is counted twice.
   - AdSanity's per-post tracking ads become page views on their posts.
   - Ads that aren't in a group and weren't used in the last 120 days are archived.
3. Rename advertisers from web addresses to business names, and merge any that belong together (e.g. MPI and Fisheries NZ). Do this under Insights → Advertisers.
4. Rebuild the JetEngine listing **"Ads - Card"** (and its Directory, Sidebar and banner placements) with the **TFP Ad** widget or the `[tfp_ads]` shortcode.
5. Convert old posts: `wp tfp-insights convert-posts --dry-run`, then without `--dry-run`.
   - AdSanity blocks become Ad blocks, and tracking ads are removed.
   - The original content is saved, and `wp tfp-insights restore-posts` puts it back.
   - Old posts show the right ads even before this step, once AdSanity is off.
   - Then run `wp tfp-insights pin-images` once (1.0.2 and later): converted posts keep the ad images they show now.
   - And `wp tfp-insights ad-sizes` once (1.0.6 and later): Ad blocks show each ad at the width AdSanity used for it (its ad size; 1160 wide and up = full width). `--dry-run` counts first, `--undo` puts the content back.
6. Deactivate AdSanity.
   - AdSanity's ad addresses (`/ads/<name>/`, used in printed QR codes and emails) keep working: Insights counts the click on the ad that replaced it and sends the reader on to the advertiser.
   - Leftover AdSanity blocks and shortcodes in posts show the replacement ads.

`wp tfp-insights summary` prints totals for the last 30 days.

History imported from AdSanity has no page for ad views and clicks, and it includes bot traffic. Reports say so wherever those days are included.

## Local testing

`../dev/docker-compose.yml` runs a local WordPress at http://localhost:8088 (admin / admin) with this plugin mounted. `../dev/wp.sh` runs WP-CLI against it.
