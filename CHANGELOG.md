# Changelog for Co-Authors Plus

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

* Add a Site Health check that reports published posts with no author term and shows the WP-CLI command that repairs them. Posts lose their author term whenever the plugin is inactive for a while, and until now the only sign was wrong bylines and wrong author counts by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/issues/1444

## [4.2.4] - 2026-12-18

### Fixed

* Stop a fatal error, new in 4.2.3, on users' author archives when another plugin, such as WooCommerce One Page Checkout, looks up the page's URL before Co-Authors Plus has finished loading by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1664
* In feeds, `coauthors_posts_links()` gives each link its own co-author's name, rather than the first co-author's name on every link by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1658

### Maintenance

* Test that a post shared by a user and a guest author is counted once after the two are linked by @sjinks in https://github.com/Automattic/Co-Authors-Plus/pull/1657

## [4.2.3] - 2026-12-11

**Author terms can now only be changed by Co-Authors Plus and its WP-CLI commands, not through WordPress's own term screens and APIs, and guest author profile fields can only be changed on the guest author screen. `wp co-authors-plus export-coauthors` refuses to write inside the web root. Developers: code that unhooks `fix_author_page` from `the_post` must now unhook `fix_author_page_for_main_query_post` instead.**

### Changed

* A post's default byline, and the byline given when a deleted user's posts are reassigned, comes from the user: the guest author linked to them, or else the user themselves. A user whose nicename matches a guest author they aren't linked to now gets an author term of their own, so their new posts show their own name by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1634
* `wp co-authors-plus export-coauthors` refuses a destination inside the web root before writing anything, rather than warning afterwards, and replaces an existing file with one only its owner can read by @sjinks in https://github.com/Automattic/Co-Authors-Plus/pull/1635

### Fixed

* On an author archive, other loops on the page, such as a Latest Posts block or a custom `WP_Query`, show each post's own author rather than the archive's by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1588
* Stop a fatal error when a request passes `user_nicename` as an array by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/pull/1609
* Saving a post through REST, `import-coauthors`, `swap-coauthors`, and adding a co-author to an existing byline keep the co-authors already on the post as they are, rather than looking them up again and sometimes finding someone else by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1631 and https://github.com/Automattic/Co-Authors-Plus/pull/1633
* Author search handles names with `&` and non-ASCII characters in the block editor, the classic editor, Quick Edit and Bulk Edit, and a selected co-author with a non-ASCII slug stays on the saved byline by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1630
* A co-author name containing a percent sign, such as "B 100%", no longer breaks the classic editor's Authors box or Quick Edit, where it could drop co-authors on save by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1629
* `wp co-authors-plus import-coauthors` skips, with a warning, a post whose slug matches more than one post, and post types Co-Authors Plus isn't enabled for, instead of adding the guest author to the wrong post by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1628
* The Co-Author Name block's editor preview uses only the elements its settings offer, so an empty or unsupported element no longer breaks the block by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1632
* Deleting a guest author moves their posts to the co-author you choose, including a user who shares the guest author's nicename or has never been a co-author. If the posts can't be moved, nothing is deleted and the screen says so by @GaryJones and @sjinks in https://github.com/Automattic/Co-Authors-Plus/pull/1648, https://github.com/Automattic/Co-Authors-Plus/pull/1651, https://github.com/Automattic/Co-Authors-Plus/pull/1653, and https://github.com/Automattic/Co-Authors-Plus/pull/1635
* Guest author lookups cached by earlier releases are refreshed after updating, and deleting a guest author in any way clears its cached lookups by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1641

### Security

* Leave author term changes to the plugin: no role can create, edit or delete author terms through WordPress's own term screens and APIs by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1646
* Keep guest author profile fields to the guest author screen, and show co-author names as text wherever they're displayed by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1647
* On multisite, create and link guest authors only from members of the current site. An existing link to another user is kept by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1644 and https://github.com/Automattic/Co-Authors-Plus/pull/1652
* On multisite, deleting a user from the network clears their author term and guest author link on every site by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1643
* Check each post's own post type when bulk editing co-authors by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1642
* Apply the author term description rule the same way in every response by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1627
* Email co-authors about notes only when they can edit the post, as core does, and email guest authors without a linked user only about comments visitors can see by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1626
* Escape names and links in the guest authors list by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1645

### Maintenance

* Bring the guides in line with 4.2.3, point `AGENTS.md` at the repo's own conventions, and correct which WordPress the local tests environment runs by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1654, https://github.com/Automattic/Co-Authors-Plus/pull/1616, and https://github.com/Automattic/Co-Authors-Plus/pull/1617
* Run the tests on WordPress 7.1 and trunk with PHP 8.5 and 8.6, including the Behat and E2E suites, and name the PHP version each job runs on by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1613, https://github.com/Automattic/Co-Authors-Plus/pull/1614, https://github.com/Automattic/Co-Authors-Plus/pull/1619, https://github.com/Automattic/Co-Authors-Plus/pull/1620, and https://github.com/Automattic/Co-Authors-Plus/pull/1621
* Pin wp-env as a development dependency, and stop the E2E tests wiping the local development site by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1615 and https://github.com/Automattic/Co-Authors-Plus/pull/1618
* Update development dependencies by @dependabot

## [4.2.2] - 2026-11-07

**Co-authors now only get comment emails they could act on: guest authors without a linked user no longer receive moderation emails, and Contributors no longer receive them for published posts.**

### Security

* Email new comments to each co-author only when they can read the post, and moderation requests only when they can edit the comment, as core does for the post author. Responsibly disclosed by [antaloaalonso](https://hackerone.com/antaloaalonso) on HackerOne. Fixed by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1589
* Read guest author profile data only from guest author posts, so another post can't be taken for a guest author by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1590
* Leave co-authors' email addresses and logins out of the posts list for users who can't set authors by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1591
* Count a user's private posts only for viewers who can read them, as core does by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1592
* Keep `post_author` on the first co-author on every save, and check the post type's own edit-others capability whenever co-authors are set. A REST request that sends `author` without `coauthors` now has `post_author` set from the byline by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1593 and https://github.com/Automattic/Co-Authors-Plus/pull/1595
* Filter the Co-Authors block's prefix and suffix with `wp_kses_post()` when it renders, including markup saved by users with `unfiltered_html` by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1594

## [4.2.1] - 2026-11-04

**`wp co-authors-plus export-coauthors` now requires `--file`. If you ran it without `--file` on 4.2.0, delete `wp-content/cap-coauthors-export.json`.**

### Changed

* Co-Authors Plus blocks declare client-side navigation support, so a Query Loop containing them no longer forces "Reload full page" on WordPress 6.5 and later by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/pull/1559

### Fixed

* An author archive for a slug that matches no user or guest author now returns a 404, instead of listing posts with no WordPress author on every possible URL. Its feed is empty by @adekbadek and @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1548
* Load the block editor scripts on WordPress 6.4 and 6.5, where the Authors panel was missing and the blocks weren't registered by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1579
* `count_user_posts()` counts a linked user and guest author's posts once, across both of their author terms. A post with a `post_author` but no author term is no longer counted for a linked user, and `wp co-authors-plus create-author-terms-for-posts` repairs those posts by @miyanialkesh7 and @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1447
* The guest authors list shows the right post count for linked guest authors, and the delete screen only reports posts on the guest author's own term by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1567
* `coauthors_get_users()` and `coauthors_wp_list_authors()` list a linked user and guest author once with all of their posts, so guest authors who share their user's term no longer go missing. Their count is set after the `coauthors_wp_list_authors_array` filter runs by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1568
* Find authors whose nicename isn't a clean slug, such as one written directly by an SSO or sync plugin, in the author search and in bylines by @faisalahammad and @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1528 and https://github.com/Automattic/Co-Authors-Plus/pull/1566
* The Users list's Linked Guest Author column no longer shows an unrelated guest author whose post ID matches the user's ID by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1561
* Keep Yoast SEO's schema graph valid on posts with co-authors: `@graph` stays a list, a post with no resolvable co-author keeps Yoast's author, each co-author gets their own Person node, and a WebPage author reference no longer points at a removed node by @faisalahammad and @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1432, https://github.com/Automattic/Co-Authors-Plus/pull/1560, https://github.com/Automattic/Co-Authors-Plus/pull/1572, and https://github.com/Automattic/Co-Authors-Plus/pull/1584
* `get_author_posts_url()` called with only a user ID keeps its working link on plain permalinks, rather than losing the author or linking to the current archive's author by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1569
* The archive of a guest author with a non-ASCII slug keeps its title by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1583
* Stop a fatal error when `jetpack_open_graph_tags` is applied with one argument, as older Jetpack Social releases do by @noruzzamans and @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1499
* `wp co-authors-plus create-guest-authors` accepts `--role` and other `WP_User_Query` arguments again, including comma-separated lists such as `--role__in` by @GaryJones and @montchr in https://github.com/Automattic/Co-Authors-Plus/pull/1554
* Selecting an author that isn't in the block editor's dropdown no longer adds `undefined` to the selected authors and crashes by @plell in https://github.com/Automattic/Co-Authors-Plus/pull/1557

### Security

* Match author terms to the co-author who owns them, so one co-author can't be mistaken for another. Responsibly disclosed by [0xdoubled](https://hackerone.com/0xdoubled) on HackerOne. Fixed by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1580
* Leave author queries that exclude authors, such as those using `author__not_in`, to core. The `coauthors_plus_is_author_query` filter can't opt them back in. Responsibly disclosed by [naoki_kawahigashi](https://hackerone.com/naoki_kawahigashi) on HackerOne. Fixed by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1581
* Require `--file` for `wp co-authors-plus export-coauthors`, warn when the path is inside the web root, and make exports readable only by the user who ran the command. Responsibly disclosed by [antaloaalonso](https://hackerone.com/antaloaalonso) on HackerOne. Fixed by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1586

### Maintenance

* Add a guide to how co-authors are identified, and show which queries find a guest author's posts by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1564
* Add a page explaining what Co-Authors Plus adds to WordPress core by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1563
* Correct the 4.0 upgrade guide by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1553
* Recommend `--capability=edit_posts` when limiting `create-guest-authors`, and explain what an unfiltered run means for Subscribers by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1574
* Pass the WordPress.org Plugin Check with no errors or warnings by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1555
* Run CI tests on the PHP versions the jobs name, and surface deprecations in the unit tests by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1582
* Update development dependencies by @dependabot

## [4.2.0] - 2026-10-30

**This release changes several behaviors that sites and extensions may rely on:**

* RSS feeds now credit each item's co-authors on every site, not only on sites that set `coauthors_auto_apply_template_tags`, so feed bylines change on upgrade. To keep the old behavior, add `add_filter( 'coauthors_filter_feed_authors', '__return_false' );`.
* `/wp/v2/coauthors` and `/wp/v2/coauthors/{id}` now need the `edit_posts` capability, and `/wp/v2/guest-author` has been removed. Front ends should read co-authors from the `coauthors/v1` endpoints instead.
* The `coauthors/v1` REST endpoints return raw, unescaped values, so code that prints them into HTML must escape them itself.
* The plain byline template tags, such as `coauthors()` and `coauthors_firstnames()`, now escape their output, so markup added through the `get_coauthors` or `get_the_author_{$field}` filters is printed as text.
* Setting co-authors on a post now needs that post type's own edit-others capability, such as `edit_others_pages` for pages, rather than always `edit_others_posts`.
* Creating, listing and editing guest authors needs the guest author manage capability (`list_users` by default) everywhere, including WordPress's own post screens for the `guest-author` post type, so Editors can no longer edit guest authors there. Use the `coauthors_guest_author_manage_cap` filter to let other roles manage guest authors.
* Co-author permissions go through `map_meta_cap`, so a co-author gets the rights the post's author would have under the co-author's own role. This was also released in 4.1.3.
* The `CoAuthorsPlus_Command` class is gone; every WP-CLI command keeps its name but is now a class of its own.

### Added

* Add `wp co-authors-plus export-coauthors` and `wp co-authors-plus import-coauthors` to move guest authors and their bylines between sites. Assignments are matched by post slug and type rather than ID, byline order is kept, and an interrupted import can safely be run again by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1400
* Add `wp co-authors-plus list-authors <post_id>` to read back the co-authors assigned to a post by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/pull/1343
* Add a `--post-statuses` flag to `wp co-authors-plus create-terms-for-posts`, so drafts and other statuses can be backfilled. The default stays `publish` by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1413
* Add the `rest_coauthors_prepare_items` filter to limit, reorder or replace the co-authors returned by the `coauthors/v1/coauthors` endpoint, which the Co-Authors block reads by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/pull/1347
* Add the `coauthors_rest_author_data` and `coauthors_ajax_suggest_author_data` filters to change the author data sent to the block editor and classic editor author search, for example to remove email addresses by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/pull/1480
* Show administrators an error notice when the plugin's `build/` directory is missing, as it is when the plugin is installed from Packagist, since the blocks and the block editor's Authors panel can't work without it. The upgrade guide now explains how to install with Composer from WP Packages (`wp-plugin/co-authors-plus`) or build from a Git checkout by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1535

### Changed

* The `coauthors/v1` endpoints return raw values instead of HTML-escaped ones, because a REST response can't know where it will be output by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1465
* Multi-author queries (`author__in`, or a comma-separated `author`) use a single indexable `IN (...)` clause, making them faster on large sites by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/pull/1326
* The guest author website field is now sanitized as a URL, so a value without a scheme gets one on save, and percent-encoded characters survive a second save. Stored values are unchanged until they are next saved by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1428
* Guest authors created through WP-CLI and the CSV and WXR importers are sanitized the same way as on the Edit Guest Author screen by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1427
* `wp co-authors-plus swap-coauthors` previews with `--dry-run`, and `wp co-authors-plus reassign-terms` takes `--old-term` and `--new-term` by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1372 and https://github.com/Automattic/Co-Authors-Plus/pull/1382
* `wp co-authors-plus list-posts-without-terms` lists posts in every status, not just published ones, and its output is valid CSV by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1410
* WP-CLI count messages are pluralized correctly and use localized number formatting by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1430
* Co-author permissions now use `map_meta_cap` instead of granting `edit_others_posts` through `user_has_cap`. A co-author gets the rights the post's author would have under the co-author's own role, so a Subscriber can no longer edit a post just because they are credited on it, and co-authors can trash and delete posts they are credited on. Also released in 4.1.3 by @faisalahammad, @miyanialkesh7, and @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1484 and https://github.com/Automattic/Co-Authors-Plus/pull/1519
* RSS feeds credit each item's co-authors in `<dc:creator>` on every site, rather than only when `coauthors_auto_apply_template_tags` is on. Opt out with the new `coauthors_filter_feed_authors` filter by @chris920 and @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1352
* Setting co-authors on a post checks the post type's own edit-others capability, such as `edit_others_pages`, instead of always `edit_others_posts`. `current_user_can_set_authors()` takes an optional post type by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1520

### Deprecated

* The `--dry` flag on `swap-coauthors`, and `--old_term` and `--new_term` on `reassign-terms`, still work but show a deprecation notice by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1372 and https://github.com/Automattic/Co-Authors-Plus/pull/1382
* `CoAuthors_Plus::filter_user_has_cap()` is now a no-op, and `CoAuthors_Plus::get_to_be_filtered_caps()` is deprecated. Also released in 4.1.3 by @faisalahammad and @miyanialkesh7 in https://github.com/Automattic/Co-Authors-Plus/pull/1484

### Removed

* Remove the `CoAuthorsPlus_Command` class. Each WP-CLI command now lives in its own class under `php/cli/`, with the same command names by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1402, https://github.com/Automattic/Co-Authors-Plus/pull/1403, https://github.com/Automattic/Co-Authors-Plus/pull/1405, https://github.com/Automattic/Co-Authors-Plus/pull/1406, and https://github.com/Automattic/Co-Authors-Plus/pull/1407
* Remove `CoAuthors_Guest_Authors::filter_wp_insert_post_empty_content()`, which could never take effect because guest authors don't support a title or editor by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1381

### Fixed

* Each field on the Edit Guest Author screen is associated with its label, so screen readers announce what each field is for, and clicking a label focuses its field by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1544
* Search in the block editor's author selector actually sends a request, so authors beyond the first page of results can be found by @davidsword in https://github.com/Automattic/Co-Authors-Plus/pull/1356
* The block editor's Authors panel is populated on sites that override the `coauthors` REST field, for example with a long-standing `register_rest_field()` snippet by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1363
* Co-author names with apostrophes or ampersands display correctly in the block editor by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1465
* The Co-Authors block no longer renders its inner blocks an extra time without an author, output WordPress then discarded by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/pull/1454
* The Co-Authors blocks no longer crash in the editor when the plugin runs as a must-use plugin or from a folder with a different name by @rubas in https://github.com/Automattic/Co-Authors-Plus/pull/1479
* Synced patterns (`wp_block`) stay out of the supported post types now that WordPress 7.2 gives them `author` support. Add them back with the `coauthors_supported_post_types` filter by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/pull/1481
* Fix a fatal error on category and tag archives when WordPress passes a `null` archive title by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1478
* Comment notifications now go through WordPress's `comment_notification_recipients` filter and related filters, while still notifying every co-author by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/pull/1350
* One author query no longer leaks its author terms into the next query in the same request, which could drop co-authored posts from the later query by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1378
* An author is no longer silently dropped from a byline when their author term can't be created by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1368
* Backslashes in guest author profile fields are no longer stripped on save by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1496
* Creating a guest author whose login belongs to an existing WordPress user is refused, unless the profile is being linked to that user. Previously it took over the user's byline by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1426
* The `coauthors/v1` read routes no longer rewrite author terms on every request by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1436
* Fix PHP warnings from the Yoast SEO integration on author and term archives when Slack enhanced sharing data is enabled by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1373
* `wp co-authors-plus swap-coauthors`: `--dry` no longer swaps for real when given without a value, the command can no longer loop forever when `--from` and `--to` match or differ only in case, and it warns about posts it can't see because they have no author term by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1372, https://github.com/Automattic/Co-Authors-Plus/pull/1376, and https://github.com/Automattic/Co-Authors-Plus/pull/1424
* `wp co-authors-plus reassign-terms` loads the `--author-mapping` file, refuses to merge a term into itself (which left posts with no author), and no longer reports renames that failed by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1382 and https://github.com/Automattic/Co-Authors-Plus/pull/1411
* `wp co-authors-plus assign-coauthors` no longer rewrites the same bylines on every run, and reports what it skipped by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1420
* `assign-coauthors` and `swap-coauthors` report posts whose `post_author` couldn't follow the byline because no co-author is a WordPress user by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1416
* `wp co-authors-plus create-author-terms-for-posts` validates its ID range, `--records-per-batch` and `--post-types`, reports skipped posts, and writes terms through the taxonomy API so persistent object caches are cleared. Scripts that passed an invalid value and were told the run succeeded now get an error by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1419, https://github.com/Automattic/Co-Authors-Plus/pull/1425, and https://github.com/Automattic/Co-Authors-Plus/pull/1509
* `wp co-authors-plus create-terms-for-posts` no longer counts posts with a missing author as updated by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1412
* `wp co-authors-plus update-author-terms` includes draft guest authors and reports the corrected term counts by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1409
* `wp co-authors-plus migrate-author-terms` only counts and iterates the terms it actually migrates by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1414
* `wp co-authors-plus remove-terms-from-revisions` clears the configured author taxonomy rather than always `author` by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1408
* `wp co-authors-plus delete-postmeta-that-skip-author-term-backfill` deletes the marker on every post, not just the first ten published posts, and carries on past a post that doesn't have it by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1379 and https://github.com/Automattic/Co-Authors-Plus/pull/1415
* The guest author importers record `_original_author_id`, no longer emit undefined-key warnings, and handle a CSV row with only a first or last name. `create-author` now exits with an error when validation fails, instead of exiting 0 by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1418
* `wp co-authors-plus create-guest-authors-from-wxr` reports a missing WordPress Importer, or a file that isn't valid WXR, instead of a fatal error by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1423 and https://github.com/Automattic/Co-Authors-Plus/pull/1429
* Trashing a guest author outside the Guest Authors screen, for example from the post list, the REST API or `wp post delete`, no longer drops them from every byline. A new guest author can no longer take the display name of one in the trash by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1512
* Deleting a user credits the user chosen for reassignment, whether from the Users screen, `wp user delete --reassign` or `wp_delete_user()`, no longer re-adds the deleted user to their trashed posts, and removing a user from a multisite site with their content reassigned updates bylines there too by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1518
* Guest author slugs that match any network user's login or nicename are refused on every path, unless the profile is linked to that user, so a guest author can't take over a user's byline. Existing profiles can still be saved after a matching user appears; the guest authors guide explains how to resolve the clash by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1522
* Blocks in a Query Loop post template keep their post context on author archives, and blocks inside the Co-Authors block can now see the post it belongs to by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1506
* The Co-Author Avatar block's image has alt text, matching core's Avatar block, and falls back to the nearest available size when its saved size is no longer offered, instead of warning and leaving out the `src` by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1510
* `coauthors_posts_links_single()` labels each link with that co-author's name when `coauthors_auto_apply_template_tags` is on, instead of the whole byline by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1504
* `coauthors_wp_list_authors()` lists authors with any `style`, not just `list`, when `hide_empty` is on by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1502
* The guest author personal data export follows the current profile fields, so it includes custom fields and the linked account, and no longer lists the removed AIM, Yahoo IM and Jabber fields. Some labels change to match the edit screen, for example "Login Name" becomes "Slug" by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1521
* The reassignment search when deleting a guest author leaves out the guest author being deleted, even when their login has spaces or capitals by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1507
* `add_coauthors()` returns `false` for a post that doesn't exist, instead of attaching author terms to it by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1539
* Stop logging block registration notices on every request when the `build/` directory is missing by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1537
* `wp co-authors-plus swap-coauthors` and `assign-user-to-coauthor` work for co-authors whose login and nicename differ, instead of finding no posts or adding a stray term by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1541
* `wp co-authors-plus import-coauthors --dry-run` reports the same counts a real run would by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1503
* `wp co-authors-plus create-guest-authors-from-csv` stops with an error naming any missing required column, and treats missing optional columns as empty instead of warning on every row by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1505
* `wp co-authors-plus create-guest-authors` reports each profile it fails to create, with the reason, instead of counting it as already having a profile, and no longer creates a second linked profile for a user whose display name changed by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1508

### Security

* Apply the guest author manage capability to the `guest-author` post type, so creating, listing and editing guest authors through WordPress's own post screens or XML-RPC needs it too, and deleting a guest author needs it alongside the usual delete rights. `CoAuthors_Guest_Authors::$add_guest_author_cap` is deprecated by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1549
* Stop `/wp/v2/coauthors` exposing co-authors' user logins, as term names, to visitors who aren't logged in: reading author terms through core's REST API now needs `edit_posts`. `/wp/v2/guest-author` is removed, as nothing used it; restore it with core's `register_post_type_args` filter if you need it by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1531
* Escape co-author names and fields in `coauthors()`, `coauthors_firstnames()`, `coauthors_lastnames()`, `coauthors_nicknames()`, `coauthors_emails()` and `coauthors_ids()`, as the linked tags already did. Guest author fields could otherwise print markup by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1517
* Require the `delete_post` capability on a guest author profile to delete it, not just the capability to manage guest authors. Sites using the default `coauthors_guest_author_manage_cap` won't notice a difference by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1511

### Maintenance

* Add Playwright end-to-end tests for managing co-authors in the block editor by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1324 and https://github.com/Automattic/Co-Authors-Plus/pull/1357
* Add characterization and regression tests ahead of the WP-CLI refactor, and speed up the Behat suite by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1365, https://github.com/Automattic/Co-Authors-Plus/pull/1367, https://github.com/Automattic/Co-Authors-Plus/pull/1375, https://github.com/Automattic/Co-Authors-Plus/pull/1396, https://github.com/Automattic/Co-Authors-Plus/pull/1398, https://github.com/Automattic/Co-Authors-Plus/pull/1401, https://github.com/Automattic/Co-Authors-Plus/pull/1421, https://github.com/Automattic/Co-Authors-Plus/pull/1422, and https://github.com/Automattic/Co-Authors-Plus/pull/1466
* Simplify internals with no change in behavior: one owner for the `cap-` prefix rules, a shared post-type guard for the author query filters, WP-CLI's own object cache flush, unconditional Bulk Edit hooks, and tidier block editor code by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1384, https://github.com/Automattic/Co-Authors-Plus/pull/1385, https://github.com/Automattic/Co-Authors-Plus/pull/1386, https://github.com/Automattic/Co-Authors-Plus/pull/1387, https://github.com/Automattic/Co-Authors-Plus/pull/1388, https://github.com/Automattic/Co-Authors-Plus/pull/1389, https://github.com/Automattic/Co-Authors-Plus/pull/1390, https://github.com/Automattic/Co-Authors-Plus/pull/1391, https://github.com/Automattic/Co-Authors-Plus/pull/1392, https://github.com/Automattic/Co-Authors-Plus/pull/1393, https://github.com/Automattic/Co-Authors-Plus/pull/1394, https://github.com/Automattic/Co-Authors-Plus/pull/1395, and https://github.com/Automattic/Co-Authors-Plus/pull/1399
* Remove the orphaned `upgrade.php` 1.x-to-2.0 migration routine, which was never loaded by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1404
* Keep development config files out of the released plugin by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1383
* Upgrade `@wordpress/scripts` to 36, move JavaScript tests to Vitest, absorb formatting and coding standards drift, and remove the unused version bump scripts by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1361, https://github.com/Automattic/Co-Authors-Plus/pull/1364, https://github.com/Automattic/Co-Authors-Plus/pull/1464, and https://github.com/Automattic/Co-Authors-Plus/pull/1472
* Add a guide to querying posts by author or co-author, document the `create()` sanitization contract, correct the documented default for `coauthors_supported_post_types`, add a security policy, and note that commits must be signed by @faisalahammad and @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1345, https://github.com/Automattic/Co-Authors-Plus/pull/1442, https://github.com/Automattic/Co-Authors-Plus/pull/1374, https://github.com/Automattic/Co-Authors-Plus/pull/1458, and https://github.com/Automattic/Co-Authors-Plus/pull/1459
* Move the GitHub wiki's guides into `docs/`, checked against the current code, and point the readme there by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1501
* Document common filters in the FAQ, how to let Authors assign co-authors, and publishing as a co-author, and correct several docs and docblocks by @faisalahammad and @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1483, https://github.com/Automattic/Co-Authors-Plus/pull/1497, https://github.com/Automattic/Co-Authors-Plus/pull/1524, https://github.com/Automattic/Co-Authors-Plus/pull/1513, https://github.com/Automattic/Co-Authors-Plus/pull/1514, and https://github.com/Automattic/Co-Authors-Plus/pull/1523
* Remove a check in `add_coauthors()` that almost never matched, so `post_author` follows one rule: the first co-author with a WordPress account by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1516
* Add unit tests for `CoAuthorsIterator`, flag an outdated `build/` in the Co-Authors block tests, and bring the developer instructions up to date by @noruzzamans and @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1449, https://github.com/Automattic/Co-Authors-Plus/pull/1540, and https://github.com/Automattic/Co-Authors-Plus/pull/1515
* Update development dependencies and GitHub Actions by @dependabot

## [4.1.3] - 2026-10-26

**This release changes who can do some things with co-authors.** Co-author permissions now go through `map_meta_cap`, so a co-author gets the rights the post's author would have under the co-author's own role: a Subscriber can no longer edit a post just because they are credited on it, co-authors can trash and delete posts they are credited on within what their own role allows for their own posts, and `current_user_can( 'edit_others_posts' )` is no longer true for co-authors. Only users who can manage guest authors, Administrators by default, can link a guest author to a WordPress account. Author term descriptions in core's `/wp/v2/coauthors` responses are only shown to users who can list users, also Administrators by default.

### Security

* Check that the user can set authors when a post's co-authors are changed through core's REST API, the classic editor, Quick Edit or XML-RPC by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1532
* Apply co-author permissions only to the post being checked, by moving them to `map_meta_cap` by @faisalahammad, @miyanialkesh7 and @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1484, https://github.com/Automattic/Co-Authors-Plus/pull/1519 and https://github.com/Automattic/Co-Authors-Plus/pull/1532
* Only let users who can manage guest authors link a guest author to a WordPress account by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1532
* Only show author term descriptions in `/wp/v2/coauthors` to users who can list users. Change this with the `coauthors_rest_view_description_cap` filter by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1532

### Deprecated

* `CoAuthors_Plus::filter_user_has_cap()` is now a no-op, and `CoAuthors_Plus::get_to_be_filtered_caps()` is deprecated by @faisalahammad and @miyanialkesh7 in https://github.com/Automattic/Co-Authors-Plus/pull/1484

## [4.1.2] - 2026-10-21

### Security

* Require the `edit_post` capability on each post when changing its co-authors through the REST API or Bulk Edit. Responsibly disclosed by @faisalahammad. Fixed by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1492

## [4.1.1] - 2026-06-26

### Fixed

* Restore the Authors box on custom post types, which 4.1.0 hid by caching the supported-post-type list too early — before custom post types had registered — so multiple authors can be assigned on custom post types again by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1322

### Maintenance

* Seed demo data on local wp-env start to ease plugin development by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1320

## [4.1.0] - 2026-06-24

### Added

* Add an `--append_coauthors` flag to the `wp co-authors-plus assign-user-to-coauthor` WP-CLI command, allowing the new co-author to be appended rather than skipping any post that already has co-authors assigned by @RobjS and @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1264 and https://github.com/Automattic/Co-Authors-Plus/pull/1267
* Accept `--user_id` as an alternative to `--user_login` on `wp co-authors-plus assign-user-to-coauthor`, so posts whose `post_author` references a user that no longer exists (orphaned posts) can be reassigned to a co-author by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1266
* Add `--offset` and `--number` parameters to the `wp co-authors-plus create-guest-authors` WP-CLI command, so guest-author creation can be run in resumable chunks across large user bases by @aaronjorbin in https://github.com/Automattic/Co-Authors-Plus/pull/378
* Add a column to the Users list table showing each user's linked guest author, clarifying why a linked account's post count differs by @jeherve in https://github.com/Automattic/Co-Authors-Plus/pull/502
* Add contextual Screen Help tabs to the Guest Author admin screens, explaining linked accounts, slugs, the Posts column, and the delete reassignment options by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1272
* Honour Yoast SEO's author-archive indexing setting (`noindex-author-wpseo`), so toggling "Show author archives in search results" off is respected on co-author archive pages by @mchanDev in https://github.com/Automattic/Co-Authors-Plus/pull/1062
* Add a `coauthors_plus_is_author_query` filter so a specific `WP_Query` can opt out of the co-author taxonomy rewrite and run as a standard `post_author` query by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/pull/1304

### Changed

* Memoise `supported_post_types()` so the supported-post-type list is computed once per request rather than rebuilt on each of its many calls by @douglas-johnson and @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1307

### Fixed

* Honour the Archive Title block's `showPrefix` toggle on author archive pages so the "Author:" prefix can be hidden in block themes by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1259
* Restrict the guest-author "Linked Account" dropdown to users with the `edit_posts` capability, preventing the dropdown from rendering hundreds of thousands of subscribers and crashing the browser on large sites by @leogermani in https://github.com/Automattic/Co-Authors-Plus/pull/941
* Guard `get_current_screen()` calls to prevent a fatal error when admin code runs in early-init contexts where the current screen has not yet been set by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/pull/1260
* Sync `post_author` to the assigned co-author on REST save before `wp_insert_post` fires, so the value Jetpack Sync ships is correct on the first save and the newsletter preview no longer shows the post creator until a second save by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1273
* Keep `post_author` pointing at the first co-author after reordering co-authors in the block editor, so `the_author()`, the REST `author` field, and author archives reflect the new order by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1298
* Normalise the block editor's co-author entity-store values to term IDs, fixing the empty `/authors-by-term-ids` responses and permanent sidebar spinner that appeared where the store returned full author objects by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/pull/1283
* Keep the block editor's "Select An Author" combobox populated with the alphabetical author list before a search is typed, so it no longer shows "No items found" on focus or after clearing the query by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/pull/1305
* Preserve feed query flags when clearing conflicting flags on guest-author pages, so author feed URLs like `/author/USERNAME/feed/` are served as feeds rather than the HTML archive by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/pull/1303
* Render the posts list table's Authors column from the row's post ID rather than the global `$post`, fixing a warning and blank column when the list is built from a programmatic `WP_Query` (for example Admin Columns exports) by @justinmaurerdotdev and @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1309
* Refresh a co-author's search term and clear its cached author term when the linked user's profile changes, so author search stays current on sites with a persistent object cache by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1312
* Guard against `get_post_type_object()` returning `null` when the `coauthors_supported_post_types` filter restricts the plugin to a single custom post type, avoiding PHP warnings by @garubi in https://github.com/Automattic/Co-Authors-Plus/pull/1114
* Guard against a missing post or ID in Yoast's `filter_graph` context, preventing PHP warnings when a post type is excluded from the Yoast index by @mattwatsoncodes in https://github.com/Automattic/Co-Authors-Plus/pull/1125

### Maintenance

* Move hook registration out of the plugin's class constructors, so instantiating `CoAuthors_Plus`, `CoAuthors_Guest_Authors`, the REST endpoints, and the template filters no longer mutates the global hook registry as a side effect by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1316
* Resolve Plugin Check (PCP) violations across the codebase: add `ABSPATH` direct-access guards, escape `_deprecated_hook()` message strings, add translator comments for block `sprintf()` calls, migrate `get_terms()` to the single-array signature, and harden input sanitisation by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/pull/1284, https://github.com/Automattic/Co-Authors-Plus/pull/1285, https://github.com/Automattic/Co-Authors-Plus/pull/1286, https://github.com/Automattic/Co-Authors-Plus/pull/1287, https://github.com/Automattic/Co-Authors-Plus/pull/1288 and https://github.com/Automattic/Co-Authors-Plus/pull/1289
* Restructure the PHP test suite into feature-focused files and sub-directories, and add a WordPress-free unit test layer by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1317 and https://github.com/Automattic/Co-Authors-Plus/pull/1319
* Fix and enforce the JS and CSS lint baseline so ESLint and Stylelint can fail CI again by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1318
* Update development dependencies by @dependabot

### Documentation

* Add missing PHPDocs to four legacy template-tag and upgrade functions by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1265

## [4.0.2] - 2026-04-29

### Changed

* `coauthors_links_single()` now reads `display_name`, `website`, and `user_url` directly from the passed `$author` object rather than via `get_the_author()` / `get_the_author_meta()`. This fixes the long-standing bug where every byline rendered as the first author's name and where guest-author websites never linked, but it does mean `the_author`, `the_author_meta`, and `author_meta` filters no longer apply when the function is called. Plugins that previously hooked those filters to amend bylines will need to filter at a different layer by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/pull/1255

### Fixed

* Stop the editor dropping the current user when a co-author term can't be resolved, and never persist a termless post on REST save by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1253
* Render each guest author's own name and website on bylines emitted via `coauthors_links()` / `coauthors_links_single()` (was duplicating the first author and dropping guest-author website links), fixing #1131 by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/pull/1255
* Extend author SQL filters to support `author__in` and comma-separated author IDs by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/pull/1249
* Clear conflicting `WP_Query` flags on guest author pages to prevent PHP warnings and category-query conflicts by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/pull/1250

### Maintenance

* Extract shared taxonomy clause helpers in `posts_where_filter()` to deduplicate the multi-author query path by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/pull/1251
* Tear down `CoAuthors_Template_Filters` registrations between test cases to stop them leaking into other suites by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1256
* Exclude `AGENTS.md` and `CONTRIBUTING.md` from the distribution ZIP by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1246

### Documentation

* Use an absolute GitHub link for the changelog URL in the README by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/pull/1247
* Correct the plugin ZIP filename in the installation guide by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/pull/1248

## [4.0.1] - 2026-04-24

### Fixed

* Remove dynamic term backfill on the REST API read path, which could clear co-author assignments on posts whose author terms had not yet been materialised by @claudiulodro in https://github.com/Automattic/Co-Authors-Plus/pull/1242
* Restore guest-author avatars on admin screens, threading `user_type` through the `/coauthors` REST endpoint so the correct avatar is resolved by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1240

### Security

* Verify nonce and capability before overriding `post_author` in `coauthors_set_post_author_field`, closing an authorship-falsification path usable by Author-level users by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1243
* Require the `edit_post` capability when saving guest author post data and meta fields by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1243
* Escape the Co-Author Image block `href` with `esc_url` to strip unsafe URL schemes that could otherwise be surfaced via the `rest_prepare_coauthor` filter by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1243

### Maintenance

* Exclude `/docs/` from the distribution ZIP by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1238
* Silence a WPVIP users-table sniff in the avatar-collision test helper by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1240

### Documentation

* Split the developer reference from user guides into `/docs/` by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1238

## [4.0.0] - 2026-04-22

**Breaking changes:**

* **Block editor data store replaced.** The custom `cap/authors` Redux store has been removed. Third-party JavaScript that calls `select( 'cap/authors' )` must migrate to WordPress's core entity store (`getEditedPostAttribute( 'coauthors' )` / `editPost( { coauthors: [...] } )`). This change is what makes Co-Authors Plus compatible with real-time collaboration.
* **Deprecated filter hooks.** `coauthors_post_list_pluck_field` and `coauthors_post_get_coauthor_by_field` are deprecated when saving via the REST API. Use the `set_object_terms` action for the author taxonomy instead. Both filters still fire for now but emit a `_deprecated_hook` notice and will be removed in a future release.
* **Guest-author post type is now private.** The `guest-author` CPT is now registered with `public => false` (with `show_ui => true` to preserve the admin editor). Any front-end queries for `?post_type=guest-author` will stop resolving. This was never a supported path, but the change makes the intent explicit and closes a long-standing leak into plugins like Yoast SEO that scan for public post types.
* **`COAUTHORS_PLUS_PATH` and `COAUTHORS_PLUS_URL` constants removed.** The long-dead `deprecated.php` file has been deleted. These constants were moved there in 2013 and have been unreferenced ever since. Any third-party code still relying on them must switch to WordPress's `plugin_dir_path()` and `plugin_dir_url()`.
* **Minimum WordPress version is now 6.4** (previously 5.9).

### Added

* Real-time collaboration compatibility via the core entity store by @smithjw1 in https://github.com/Automattic/Co-Authors-Plus/pull/1217
* New `authors-by-term-ids` REST endpoint for resolving term IDs to rich author data by @smithjw1 in https://github.com/Automattic/Co-Authors-Plus/pull/1217
* Jetpack Subscriber Emails integration for co-authors by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1183
* WordPress Playground blueprint for Live Preview by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1184
* Show user count before creating guest authors by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1195

### Changed

* Make guest-author CPT private by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1232
* Replace `suggest` library with jQuery UI autocomplete by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1187
* Raise minimum supported WordPress version to 6.4 by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1152

### Deprecated

* Filters `coauthors_post_list_pluck_field` and `coauthors_post_get_coauthor_by_field` when saving via REST — use the `set_object_terms` action for the author taxonomy instead by @smithjw1 in https://github.com/Automattic/Co-Authors-Plus/pull/1217

### Removed

* `cap/authors` custom Redux store by @smithjw1 in https://github.com/Automattic/Co-Authors-Plus/pull/1217
* Long-dead `deprecated.php` file and its unused `COAUTHORS_PLUS_PATH` / `COAUTHORS_PLUS_URL` constants by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1233

### Fixed

* Fix SQL syntax error in CLI command when migrating users to guest authors by @NateWr in https://github.com/Automattic/Co-Authors-Plus/pull/1162
* Prevent PHP warning when deleting users without co-author terms by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1166
* Fix PHP warning when post has no author by @shakyjake in https://github.com/Automattic/Co-Authors-Plus/pull/1133
* Simplify guest author lookup in `delete_user_action()` to prevent warnings by @faisalahammad in https://github.com/Automattic/Co-Authors-Plus/pull/1209
* Prevent duplicate guest-authors during import by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1181
* Support custom post types in `count_user_posts` filter by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1182
* Remove deprecated jQuery `ready()` call on element selector by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1186
* Prevent fatal error when guest author slug conflicts with existing user by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1190
* `create-guest-authors` CLI command now accepts required arguments by @NateWr in https://github.com/Automattic/Co-Authors-Plus/pull/1164
* Fix `ComboboxControl` deprecation warnings by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1193
* Prevent fatal error when `author_name` is an array by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1196
* Fix avatar collision on profile, post and edit screens by @katag9k in https://github.com/Automattic/Co-Authors-Plus/pull/996
* Adjust import of `PluginDocumentSettingPanel` to resolve deprecation notice by @kadamwhite in https://github.com/Automattic/Co-Authors-Plus/pull/1108
* Allow guest author creation on WordPress 7.0 by @smithjw1 in https://github.com/Automattic/Co-Authors-Plus/pull/1206

### Security

* Gate `CoAuthors_Controller` REST endpoints on post visibility by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1234

### Maintenance

* Add wp-env configuration for local development by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1151
* Update composer.json for consistency by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1153
* Migrate integration tests to use wp-env by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1155
* Replace undefined `WP_TESTS_DOMAIN` constant with `home_url()` by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1158
* Migrate Behat tests to wp-env and modernise CI workflows by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1167, https://github.com/Automattic/Co-Authors-Plus/pull/1168, and https://github.com/Automattic/Co-Authors-Plus/pull/1169
* Migrate dependabot reviewers to CODEOWNERS by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1172
* Standardise test matrix and update readme by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1173
* Add JS build and lint workflows for npm updates by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1175
* Enable WordPress-Extra and WordPress-Docs PHPCS rulesets with test exclusions by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1176
* Automate deployment with build step and security hardening by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1177
* Exclude build directory from git tracking by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1180
* Use real WordPress image path in feed image test by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1189
* Guard guest-author CPT visibility properties with an integration test by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1232
* Bump wp-env dev PHP to 8.2 to restore local development by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1235
* Keep multiple npm and GitHub Actions dependencies up to date via Dependabot

### Documentation

* Reduce readme tags to WordPress.org limit of 5 by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1188
* Add AGENTS.md and Claude Code config by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1207

## [3.7.0] - 2025-10-20

### Added

* Add bulk editing support for Co-Authors in the admin interface by @mattradford-sage in https://github.com/Automattic/Co-Authors-Plus/pull/1120
* Filter author label during selection by @Ritesh-patel in https://github.com/Automattic/Co-Authors-Plus/pull/1121

### Fixed

* fix: avoid posts without authors on CLI and REST by @leogermani in https://github.com/Automattic/Co-Authors-Plus/pull/1137

### Maintenance

* refactor: Update create_post method to allow nullable WP_User parameter by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1122

### Documentation

* Update README.md by @GaryJones in https://github.com/Automattic/Co-Authors-Plus/pull/1130

## [3.6.6] - 2025-05-27

### Fixed
* Prevent the wrong title on author archives on Yoast's Title_Presenter by @justinmaurerdotdev and eddiesshop https://github.com/Automattic/Co-Authors-Plus/pull/1116

## [3.6.5] - 2025-04-15

### Changed
* Add id and user type to store formatted author data by @miguelpeixe in https://github.com/Automattic/Co-Authors-Plus/pull/1110

## [3.6.4] - 2025-03-25

### Changed
* Use WordPress 6.8 filter to skip heavy, unnecessary query by @ethitter in https://github.com/Automattic/Co-Authors-Plus/pull/1098

### Fixed
* Protect against pattern edits by @NickGreen in https://github.com/Automattic/Co-Authors-Plus/pull/1103

### Maintenance
* Increase composer/installers version by @NickGreen in https://github.com/Automattic/Co-Authors-Plus/pull/1104
* Add SVN install to integrate workflow by @NickGreen in https://github.com/Automattic/Co-Authors-Plus/pull/1105
* Update GitHub action to install SVN before deploy to WordPress.org by @raamdev in https://github.com/Automattic/Co-Authors-Plus/pull/1077
* Update WP_CLI::line() to WP_CLI::log() by @raamdev in https://github.com/Automattic/Co-Authors-Plus/pull/1089

## [3.6.3] - 2024-10-25

### Fixed

* Prevent terms backfill CLI command to enter an infinite loop when a post is assigned to a user that no longer exists #1065

## [3.6.2] - 2024-10-10

### Added

* Support for Yoast Name variable #1046
* New CLI cmd to backfill missing author terms for posts #1060

### Fixed

* Correctly populates the post_author column for linked authors #988

### Maintenance
* Increase minimum supported WordPress version to 5.9 #1035

## [3.6.1] - 2024-04-25

### Fixed

* Fix missing author column in wp-admin Posts table #1038

## [3.6.0] - 2024-04-22

### Added
* Blocks for Co-Authors #997

### Fixed
* Improve alignment in author-selection component #990
* Fix admin notice positions #1002
* UI: Add capability check to Add New button #1003
* i18n: set script translations and refresh language files #1007

### Maintenance
* Docs: Consolidate and refresh README.md #992
* Refresh package.json #993
* NPM: Add version-bump-prompt #994
* Fix/general code tidy #995
* Composer: Use 4-space tab indentation #999
* Improve tests structure #1000
* Extract iterator class from template-tags.php #1005
* Add supported_post_types() method #1006
* Tests improvements #1008
* Bump postcss from 8.4.19 to 8.4.31 #1009
* Create co-authors-plus-da_DK.po #1013
* Increase minimum supported PHP version to 7.4 #954
* Increase minimum supported WordPress version to 5.7 #955

## [3.5.15] - 2023-08-28

### Fixed
* Incorrect Contributor name
* Incorrect change log date

## [3.5.14] - 2023-08-28

### Fixed
* Check `get_current_screen()` exists #973
* Fix Ajax-suggested user and guest author ID collision #974
* Fix PHP Warnings on accessing `$coauthor` instance #975
* i18n: Add text domain header #984

### Maintenance
* CI: Update integration tests environments #979
* CLI: Add Behat functional tests #980
* Create LICENSE file #985
* Refresh plugin headers #986

## [3.5.13] - 2023-07-31

### Fixed
* Reverted "Fix Co-Authors Plus & Elementor Archive Pages conflict" #970

## [3.5.12] - 2023-07-30

### Fixed

* Author archive: ensure queried object ID is an int
 #966
* Ensure 'nickname' is created to prevent is_author() PHP notice with Guest Author #939
* Refreshing meta box nonce after re-authenticating following a wp_auth_check() #670
* Fix Co-Authors Plus & Elementor Archive Pages conflict #926
* Fix broken link in readme #957
* Unable to change avatar image sizes #959
* Fix avatar id collision between user id and guest-author post type #960
* Add i18n string for PluginDocumentSettingPanel title ##961
* Improve I18n strings #963
* Fix notification to post co-authors #964
* UI: Fix admin headings #965

### Added
* Add: List Co Authors Plus authors in the Slack social share #953

### Maintenance
* Add .gitattributes file #951.
* Tests: Add previously deleted test back in #967
* Refresh screenshots, add banner and icon images #956


### Removed
* Removed deprecated social media fields #830

## [3.5.11] - 2023-07-24

* Author select improvements #924
* Show author taxonomy in REST API, hide description based on capabilities #931
  * The author taxonomy was first added to the REST API in CAP 3.5.0, then removed in 3.5.2 over concerns of author email addresses being visible in the description. This adds it back but with the description hidden by default (filterable).
* Guest Authors: Add labels property #942
* Define dynamic guest_authors property #947
* Bump NPM dependencies #927 #933 #943 #944
* Workflows: Fix runner image and matrix #946
* CI: Split out CS and update integration tests workflow #948
* Improve tests setup #949

## [3.5.10] - 2023-01-24

* Fix: Authors not being updated properly in the editor #920

## [3.5.9] - 2023-01-19

* Fix: Avoid Fatal errors reported in the Nav menu filters for Guest Authors #917

## [3.5.8] - 2023-01-18

* Make CoAuthors_Plus::get_coauthor_by() compatible with unicode author usernames #909
* Yoast: Prevent no-indexing of guest authors' archive pages by @adekbadek #912
* Refactors Gutenberg Feature #870
* Fixes guest author menu item to display accurate URL #913
* Only update authors on Gutenberg post save #914

## [3.5.7] - 2023-01-05

* Remove Composer autoloader dependency #898
* Fixes Yoast deprecated warning for get_article_type_options_values() #901

## [3.5.6] - 2022-11-16

* CI: Add new deployment workflow #890
* Dependency update #891

## [3.5.5] - 2022-11-16

* Add Yoast integration #877
* CI: Add WP 6.1 #886 #887

## [3.5.4] - 2022-11-04

* Handle `WP_Error` on failed guest author creation for method `create_guest_author()` #879
* Only use `pre_handle_404` filter in non-paged result #874
* Add CLI create-author command #880
* Add template tag `co_authors_get_users()` #862
* Change permission callback for authors and search endpoint and improve `current_user_can_set_authors()` #883
* Fix tests and add IDE files #882
* Bump dependencies #866 #865 #864

## [3.5.3] - 2022-10-24

* Add author taxonomy labels #860
* Add check for empty author in Jetpack Open Graph tags #861
* Improve performance of search_authors() #872
* Update WP versions in tests and grant permission to composer-installer packages #863

## [3.5.2] - 2022-06-01

* Remove the `/wp/v2/coauthors` endpoint #851
* Remove CSS hack that hides the add author box from core in the block editor #847

## [3.5.1] - 2022-04-25

* Fix error for undefined `use_block_editor_for_post` #843

## [3.5] - 2022-04-21

* Add Block Editor integration #790
* Fix issues with cache key `id` not being deleted #832
* Fix broken SQL query caused by wpdb->prepare() escaping quotes #831
* Fix `_update_users_posts_count` function to recount Guest Author's shadow taxonomy term count #829
* Update dependencies #833 #834 #835 #836 #837 #838

**3.4.92 (Oct 14, 2021)**
* Fix admin posts view for contributors #823

**3.4.91 (Aug 12, 2021)**
* Revert change with #686 regex change #816

**3.4.9 (Aug 11, 2021)**
* Fix clash on updating guest author with same slug as a WP_User #748
* Resolve warning from fix_author_page() when called too early #801
* Adjust regex on posts_where_filter to be less greedy #686
* Update deprecated GitHub hosted runner #808
* Replace deprecated jQuery shorthand methods #812
* Switch guest author meta box to aside context #746

**3.4.8 (June 15, 2021)**
* Fix AJAX author autocomplete when no author to post in author selector #803

**3.4.7 (May 31, 2021)**
* Fix accidental escaping introduced to `coauthors_posts_links()` #797

**3.4.6 (May 28, 2021)**
* Gravatars for guest authors now display in author select box #767
* Fix non-functional filter button on Guest Author listing page #768
* Added Hebrew translation strings #772
* Improve code style via PHPCBF #771 and .editorconfig #773
* Fix bug where guest author with pipe character in name is not rendered in author select box #775
* Fix `get_coauthor_by()` for correct return of users prefixed with "Cap" in name #778
* Correct failing unit tests under WP 5.7 #774
* Linked accounts display more accurate counts #776
* Switch to GitHub Actions from TravisCI #784
* Update .gitignore to exclude composer lock file and vendor dir #787
* Hide author section in Gutenberg for WP 5.7+ #793
* Delete correct CAP associated term on user delete #792
* Move changelog out of readme #768

**3.4.5 (Mar. 28, 2021)**
* Fixed bug where guest authors with spaces in names were not showing when queried in AJAX suggest box #764

**3.4.4 (Mar. 26, 2021)**
* Fixed bug where author with slug beginning with "cap" does not appear in bylines AJAX suggest box when queried #744
* Travis for Xenial build no longer fails #751
* Unit tests no longer fail #752
* Fixed REST permissions bug where co-author cannot view post assigned to them in Gutenberg #757

**3.4.3 (Apr. 20, 2020)**
* Added author support to CPT instructions in readme FAQ #720
* Added object check for user in `coauthors_set_post_author_field()` #721
* Fix inefficient user query in avatar url hook #724
* Fix operand typo in `get_guest_author_thumbnail()` for adding custom classes #725
* Remove hardcoded default avatar and use default option #728

**3.4.2 (Dec. 16, 2019)**
* Fix incorrect user avatar being displayed from featured post image #706
* Add check for `filter_get_avatar_url` to ensure valid second parameter #707
* `add_coauthors()` accepts ID parameter now #685 and ensures valid term slug used #708
* `filter_count_user_posts` checks that user ID returns valid user object #714
* Added post count instructions in readme FAQ for CPTs #713

**3.4.1 (Aug. 19, 2019)**
* Fix an issue that may arise in bulk edit #700

**3.4 (May 6, 2019)**
* New filter `get_coauthors` for modifying coauthor data returned in `get_coauthors()` #646
* New filter `coauthors_guest_authors_exported_extra_data` to allow guest author to export data as regular author #528
* New filter `get_avatar_url()` to show avatar in JS selection #621
* New parameter in `coauthors_wp_list_authors()` to only query authors with posts #496
* Add internationalization support to title and name in author archives #516
* Add safe list to skip irrelevant capabilities during permission checks #543
* Add helper function `get_guest_author_post_count()` #605
* Add parameter for outputting HTML classes in `coauthors_get_avatar()` template tag #610
* Add `--append_coauthors` flag to synopsis of CLI `assign-coauthors` #600
* Adjust CLI command `create-guest-authors-from-csv` to import website, avatar and description (#603 and #619)
* Post type of "any" can be used in filters #617
* Remove unnecessary `is_array()` check #471
* Remove unnecessary `action_pre_user_query()` #531
* Use correct args in `search_authors()` #519
* Have `filter_author_archive_title()` run on author archives only #535
* Improve tests coverage (#529, #540, #546, #576 and #569)
* Change `posts_selection` to action from filter #563
* Fix number of args expected for `get_the_archive_title` callback #657
* Fix spelling, update FAQ for disabling guest authors and credits in readme (#656, #523 and #501)
* Output `coauthors_links_single()` template tag correctly when guest author has no website #504
* Number by "Mine" link shows correct listing of posts #663
* Linked guest authors show accurate post counts #674
* Can no longer add co-author more than once #532
* No more overwriting posts with current user in `add_coauthors()` #545
* Accurate post count for user when using different login #558
* No more double post count for users with linked accounts #567
* Fix SQL error (#593 and #628)
* Fix "Mine" link href for Pages #547
* Can delete users when guest authors functionality disabled #602
* Fix incompatibility issue with Yoast of missing posts in author pages #624
* Resolve undefined index warnings on author archives #521
* Resolve warnings when current user has no term assigned #517

Props: [TheCrowned](https://github.com/TheCrowned), [shantanu2704](https://github.com/shantanu2704), [WPprodigy](https://github.com/WPprodigy), [blunce24](https://github.com/blunce24), [rebeccahum](https://github.com/rebeccahum), [andrewfleming](https://github.com/andrewfleming), [justnorris](https://github.com/justnorris), [sboisvert](https://github.com/sboisvert), [jasonbahl](https://github.com/jasonbahl), [mariovalney](https://github.com/mariovalney), [RoyTheRoyalBoy](https://github.com/RoyTheRoyalBoy), [jacobarriola](https://github.com/jacobarriola), [smistephen](https://github.com/smistephen), [manzoorwanijk](https://github.com/manzoorwanijk), [kodemonster](https://github.com/kodemonster), [westonruter](https://github.com/westonruter), [binodkalathil](https://github.com/binodkalathil), [scofennell](https://github.com/scofennell), [hyperionjrw](https://github.com/hyperionjrw), [pdemarte](https://github.com/pdemarte), [mostafaabd](https://github.com/mostafaabd), [paulschreiber](https://github.com/paulschreiber)

**3.3.1 "Gutentag" (Dec. 7, 2018)**
* 5.0 Compat: Hide core author inputs when using the Block Editor to limit confusion (h/t jonathanstegall).

**3.3.0 "Rebecca" (Apr. 16, 2018)**
* Fix private post viewing on front-end #386
* Reduce amount of sleep #400
* Author search UX issues #407
* Remove associated guest user when mapped user id deleted. #414
* Removed double left join on posts_join_filter #419
* Fixed WP CLI create-terms-for-posts if no co-authors found #420
* Pages archive now displays co-authors and quick edit works #422
* Terminology updated throughout #423
* Replace hardcoded 'author' with $this->$coauthor_taxonomy #426
* Move parenthesis to fix esc_html and sprintf #430
* Added progress to create-guest-authors so users have an idea of how long it will take #431
* Deleting guest authors is less confusing #432
* Guest author's featured image is avatar now #433
* Removed extra image sizing #434
* Remove duplicated byline #435
* coauthors_wp_list_authors() has option to list only guest authors now #436
* remove duplicates from linked accounts on coauthors_wp_list_authors() #437
* Accurate Guest Author post count on linked accounts #438
* New README.md #439
* Filter author archive #441
* Fix coauthors_links_single() #444
* Added guest author hooks for create/delete #446
* Fixes logic for DOING_AUTOSAVE check #450
* user_login spaces problem when using add_coauthors #453
* Adding details of filter for slow performance #456
* Remove redundant test for 404 on Author Archive #457
* Guest Author Counts are more accurate #461
* Set $coauthors_loading #468
* Fix the issue where guest authors with non-ASCII characters can't be used as co-authors #473
* Fix the issue where incompatibility when `coauthors_auto_apply_template_tags` set to true #474
* Unit tests/Fix warnings for template tags #475
* Review and improve test coverage #476
* Update class-wp-cli.php #480
* Update .travis.yml file for PHPUnit tests #482
* Changes to resolve issue #332 about missing coauthor meta #484

Props to the many people who helped make this release possible: [catchmyfame](https://github.com/catchmyfame), [danielbachhuber](https://github.com/danielbachhuber), [david-binda](https://github.com/david-binda), [douglas-johnson](https://github.com/douglas-johnson), [castlehouse](https://github.com/castlehouse), [frankar](https://github.com/frankar), [haleeben](https://github.com/haleeben), [jjeaton](https://github.com/jjeaton), [johnbillion](https://github.com/johnbillion), [kevinlisota](https://github.com/kevinlisota), [mattoperry](https://github.com/mattoperry), [mdbitz](https://github.com/mdbitz), [mdchiragpatel](https://github.com/mdchiragpatel), [megfh](https://github.com/megfh), [mjangda](https://github.com/mjangda), [mslinnea](https://github.com/mslinnea), [natebot](https://github.com/natebot), [nickdaugherty](https://github.com/nickdaugherty), [nilzari](https://github.com/nilzari), [philipjohn](https://github.com/philipjohn), [pkevan](https://github.com/pkevan), [rebeccahum](https://github.com/rebeccahum), [ryanmarkel](https://github.com/ryanmarkel), [sanketio](https://github.com/sanketio), [sboisvert](https://github.com/sboisvert), [Spongsta](https://github.com/Spongsta), [srguglielmo](https://github.com/srguglielmo), [timburden](https://github.com/timburden), [trepmal](https://github.com/trepmal), [TylerDurdon](https://github.com/TylerDurdon)

**3.2.2 (Apr. 3, 2017)**
* Fix broken author ordering in 4.7+ (props mslinnea)
* Fix no moderation e-mail bug (props RobjS)
* Cached functions in CLI commands (props jasonbahl)
* Fix missing echos (props trepmal)
* Add `coauthors_guest_author_query_args` filter (props trepmal)

**3.2.1 (May 16, 2016)**
* Hotfix for broken Guest Author bio metabox (props JS Morisset)

**3.2 (May 12, 2016)**
* Various minor bug and security fixes

**3.1.2 (Aug. 31, 2015)**
* Minor bug fixes and coding standards changes.
* The author's display name is now filtered through `the_author` in `coauthors_posts_links_single()`
* New Russian and Ukrainian translations, courtesy of [Jurko Chervony](http://skinik.name/).

**3.1.1 (Mar. 20, 2014)**
* Bug fix: Co-authors selection UI should appear when creating a new post too.

**3.1 (Mar. 17, 2014)**
* Manage co-authors from Quick Edit. Props [mpatek](https://github.com/mpatek).
* Updated Spanish translation, courtesy of [sergiomajluf](https://github.com/sergiomajluf).
* Now matches core behavior when displaying author archive on multisite: user of the blog, or previously published author on the blog.
* Breaking change: "Create Profile" link is no longer shown by default on the Manage Users screen. Instead, it can be enabled with the `coauthors_show_create_profile_user_link` filter.
* Guest authors work properly with Jetpack Open Graph tags. Props [hibernation](https://github.com/hibernation).
* Guest author profile editor now supports a few different fields. Props [alpha1](https://github.com/alpha1).
* New `coauthors_count_published_post_types` filter for specifying the post type(s) used when calculating the user's number of published posts.
* Bug fix: Ensure `post_author` is set to one of the co-authors assigned to a post.
* Bug fix: Filter author feed link for guest authors on the author page. Props [hibernation](https://github.com/hibernation).
* Packages a composer.json file for those using Composer.
* Beginnings of unit test coverage for core features. Increased minimum required WordPress version to 3.7 because WordPress.org unit testing framework doesn't work reliabilty below that.

**3.0.7 (Jan. 27, 2014)**
* Better support for installing Co-Authors Plus as a symlinked directory. [Follow these instructions](http://kaspars.net/blog/wordpress/plugins-via-symlinks) to filter `plugins_url`.
* Links to authors' posts pages to comply to hCard microformat, which Google depends on.
* New `coauthors_emails()` template tag to list email addresses of the co-authors. Props [benlk](https://github.com/benlk).
* Bug fix: Remove extraneous space between last two co-authors output. Props [johnciacia](https://github.com/johnciacia).
* Updated French translation, courtesy of Jojaba (via email).

**3.0.6 (Dec. 9, 2013)**
* New Swedish translation, courtesy of [alundstroem](https://github.com/alundstroem)
* Updated German translation, courtesy of [krafit](https://github.com/krafit).
* New Dutch translation, courtesy of [kardotim](https://github.com/kardotim)
* New filter for specifying the default author assigned to a post. Props [tannerm](https://github.com/tannerm)
* Bug fix: When filtering a user's published post count, use the value of their guest author profile if one is mapped.
* Added support for checkboxes in Guest Author profiles
* Fix Strict warnings from CPT's that don't define all capabilities
* New swap-coauthors CLI command for replacing one co-author with another

**3.0.5 (Feb. 18, 2013)**
* New filter `coauthors_search_authors_get_terms_args` allows you to increase the number of matches returned with AJAX co-author selection
* Bug fix: If there isn't an author term yet for a co-author, avoid an erroneous join that caused duplicate posts to appear.

**3.0.4 (Jan. 6, 2013)** =
* Support for automatically adding co-authors to your feeds. Props [cfg](https://github.com/cfg).
* Bug fix: No Co-Authors Plus on attachments. For now.
* Bug fix: Better support for co-authors with non-standard user_nicenames. Props [STRML](https://github.com/STRML).

**3.0.3 (Dec. 3, 2012)**
* Bug fix: The default order for the 'author' taxonomy should be `term_order`, in order for the author positions to stick. Props [lgedeon](https://github.com/lgedeon)

**3.0.2 (Nov. 23, 2012)**
* Bug fix: Fall back to non-pretty permalinks when the author permastruct is empty, so that `coauthors_posts_links()` doesn't link to the homepage

**3.0.1 (Nov. 21, 2012)**
* Add your own custom columns to the guest authors table using filters. Props [cfg](https://github.com/cfg)
* A new wp-cli subcommand for renaming co-authors and another for removing author terms mistakenly assigned to revisions
* Bug fix: Using a featured image for a guest author avatar didn't work. Now it does.
* Bug fix: Don't assign author terms to revisions to avoid unnecessary database bloat
* Bug fix: Make the `coauthors_wp_list_authors()` template tag work again
* Bug fix: Improve capability filtering by properly handling super admin access and situations where `user_id = 0`
* Minor UI enhancements for guest authors

**3.0 (Nov. 12, 2012)**
* Create guest author profiles for bylines you'd like to assign without creating WordPress user accounts. Guest authors can have all the same fields as normal users including display name, biography, and avatars.
* Support for non-Latin characters in usernames and guest author names
* wp-cli subcommands for creating, assigning, and reassigning co-authors
* For themes using core template tags like `the_author()` or `the_author_posts_link()`, you enable Co-Authors Plus support with a simple filter
* New author terms are now prefixed with `cap-` to avoid collisions with global scope
* Bug fix: Apply query filters to only `post_types` registered with the taxonomy. Props [Tom Ransom](https://github.com/1bigidea)
* Filter `coauthors_posts_link_single()` with `coauthors_posts_link`. Also adds `rel="author"`. Props [Amit Sannad](https://github.com/asannad) and [Gabriel Koen](https://github.com/mintindeed)
* Filter for the context and priorities of the Co-Authors meta boxes. Props [Tomáš Kapler](https://github.com/tkapler)
* Renamed the post meta box for selecting authors, so it applies to many post types. Props [John Blackbourn](https://github.com/johnbillion)

**2.6.4 (May 7, 2012)**
* Bug fix: Properly filter the user query so users can AJAX search against the display name field again
* If https is used for the admin, also use the secure Gravatar URL. Props [rmcfrazier](https://github.com/rmcfrazier)

**2.6.3 (Apr. 30, 2012)**
* AJAX user search is back to searching against user login, display name, email address and user ID. The method introduced in v2.6.2 didn't scale well
* French translation courtesy of Sylvain Bérubé
* Spanish translation courtesy of Alejandro Arcos
* Bug fix: Resolved incorrect caps check against user editing an already published post. [See forum thread](http://wordpress.org/support/topic/multiple-authors-cant-edit-pages?replies=17#post-2741243)

**2.6.2 (Mar. 6, 2012)**
* AJAX user search matches against first name, last name, and nickname fields too, in addition to display name, user login, and email address
* Comment moderation and approved notifications are properly sent to all co-authors with the correct caps
* Filter required capability for user to be returned in an AJAX search with `coauthors_edit_author_cap`
* Filter out administrators and other non-authors from AJAX search with `coauthors_edit_ignored_authors`
* Automatically adds co-authors to Edit Flow's story budget and calendar views
* Bug fix: Don't set post_author value to current user when quick editing a post. This doesn't appear in the UI anywhere, but adds the post to the current user's list of posts
* Bug fix: Properly cc other co-authors on new comment email notifications
* Bug fix: If a user has already been added as an author to a post, don't show them in the AJAX search again
* Bug fix: Allow output constants to be defined in a theme's functions.php file and include filters you can use instead

**2.6.1 (Dec. 30, 2011)**
* Fix mangled usernames because of sanitize_key http://wordpress.org/support/topic/plugin-co-authors-plus-26-not-working-with-wp-33

**2.6 (Dec. 22, 2011)**
* Sortable authors: Drag and drop the order of the authors as you'd like them to appear ([props kingkool68](http://profiles.wordpress.org/users/kingkool68/))
* Search for authors by display name (instead of nicename which was essentially the same as user_login)
* Option to remove the first author when there are two or more, so it's less confusing
* Bumped requirements to WordPress 3.1
* Bug fix: Update the published post count for each user more reliably

**2.5.3 (Aug. 14, 2011)**
* Bug fix: Removed extra comma when only two authors were listed. If you used the `COAUTHORS_DEFAULT_BETWEEN_LAST` constant, double-check what you have

**2.5.2 (Apr. 23, 2011)**
* Bug: Couldn't query terms and authors at the same time (props nbaxley)
* Bug: Authors with empty fields (e.g. first name) were displaying blank in some cases
* Bug: authors with spaces in usernames not getting saved (props MLmsw, Ruben S. and others!)
* Bug: revisions getting wrong user attached (props cliquenoir!)

**2.5.1 (Mar. 26, 2011)**
* Fix with author post count (throwing errors)

**2.5 (Mar. 26, 2011)**
* Custom Post Type Support
* Compatibility with WP 3.0 and 3.1
* Gravatars
* Lots and lots and lots of bug fixes
* Thanks to everyone who submitted bugs, fixes, and suggestions! And for your patience!

**2.1.1 (Oct. 16, 2009)**
* Fix for co-authors not being added if their username is different from display name
* Fixes to readme.txt (fixes for textual and punctuation errors, language clarification, minor formatting changes) courtesy of [Waldo Jaquith](http://www.vqronline.org)

**2.1 (Oct. 11, 2009)**
* Fixed issues related to localization. Thanks to Jan Zombik <zombik@students.uni-mainz.de> for the fixes.
* Added `set_time_limit` to update function to get around timeout issues when upgrading plugin

**2.0 (Oct. 11, 2009)**
* Plugin mostly rewritten to make use of taxonomy instead of `post_meta`
* Can now see all authors of a post under the author column from Edit Posts page
* All authors of a post are now notified on a new comment
* Various javascript enhancements
* New option to allow subscribers to be added as authors
* All Authors can edit the posts of which they are co-authors
* FIX: Issues with `wp_coauthors_list` function
* FIX: Issues with coauthored posts not showing up on author archives

**1.2.0 (Jun. 16, 2012)**
* FIX: Added compatibility for WordPress 2.8
* FIX: Added new template tags (`get_the_coauthor_meta` & `the_coauthor_meta`) to fix issues related to displaying author info on author archive pages. See [Other Notes](http://wordpress.org/extend/plugins/co-authors-plus/other_notes/) for details.
* FIX: Plugin should now work for plugins not using the `wp_` DB prefix
* FIX: Coauthors should no longer be alphabetically reordered when the post is updated
* FIX: Plugin now used WordPress native AJAX calls to tighten security
* DOCS: Added details about the new template tags

**1.1.5 (Apr. 26, 2009)**
* FIX: Not searching Updated SQL query for autosuggest to search through first name, last name, and nickname
* FIX: When editing an author, and clicking on a suggested author, the original author was not be removed
* DOCS: Added code comments to javascript; more still to be added
* DOCS: Updated readme information

**1.1.4 (Apr. 25, 2009)**
* Disabled "New Author" output in suggest box, for now
* Hopefully fixed SVN issue (if you're having trouble with the plugin, please delete the plugin and reinstall)

**1.1.3 (Apr. 23, 2009)**
* Add blur event to disable input box
* Limit only one edit at a time.
* Checked basic cross-browser compatibility (Firefox 3 OS X, Safari 3 OS X, IE7 Vista).
* Add suggest javascript plugin to Edit Page.

**1.1.2 (Apr. 19, 2009)**
* Disabled form submit when enter pressed.

**1.1.1 (Apr. 15, 2009)**
* Changed SQL query to return only contributor-level and above users.

**1.1.0 (Apr. 14, 2009)**
* Initial beta release.

[4.2.4]: https://github.com/automattic/co-authors-plus/compare/4.2.3...4.2.4
[4.2.3]: https://github.com/automattic/co-authors-plus/compare/4.2.2...4.2.3
[4.2.2]: https://github.com/automattic/co-authors-plus/compare/4.2.1...4.2.2
[4.2.1]: https://github.com/automattic/co-authors-plus/compare/4.2.0...4.2.1
[4.2.0]: https://github.com/automattic/co-authors-plus/compare/4.1.3...4.2.0
[4.1.3]: https://github.com/automattic/co-authors-plus/compare/4.1.2...4.1.3
[4.1.2]: https://github.com/automattic/co-authors-plus/compare/4.1.1...4.1.2
[4.1.1]: https://github.com/automattic/co-authors-plus/compare/4.1.0...4.1.1
[4.1.0]: https://github.com/automattic/co-authors-plus/compare/4.0.2...4.1.0
[4.0.2]: https://github.com/automattic/co-authors-plus/compare/4.0.1...4.0.2
[4.0.1]: https://github.com/automattic/co-authors-plus/compare/4.0.0...4.0.1
[4.0.0]: https://github.com/automattic/co-authors-plus/compare/3.7.0...4.0.0
[3.7.0]: https://github.com/automattic/co-authors-plus/compare/3.6.6...3.7.0
[3.6.6]: https://github.com/automattic/co-authors-plus/compare/3.6.5...3.6.6
[3.6.5]: https://github.com/automattic/co-authors-plus/compare/3.6.4...3.6.5
[3.6.4]: https://github.com/automattic/co-authors-plus/compare/3.6.3...3.6.4
[3.6.3]: https://github.com/automattic/co-authors-plus/compare/3.6.2...3.6.3
[3.6.2]: https://github.com/automattic/co-authors-plus/compare/3.6.1...3.6.2
[3.6.1]: https://github.com/automattic/co-authors-plus/compare/3.6.0...3.6.1
[3.6.0]: https://github.com/automattic/co-authors-plus/compare/3.5.15...3.6.0
[3.5.15]: https://github.com/automattic/co-authors-plus/compare/3.5.14...3.5.15
[3.5.14]: https://github.com/automattic/co-authors-plus/compare/3.5.13...3.5.14
[3.5.13]: https://github.com/automattic/co-authors-plus/compare/3.5.12...3.5.13
[3.5.12]: https://github.com/automattic/co-authors-plus/compare/3.5.11...3.5.12
[3.5.11]: https://github.com/automattic/co-authors-plus/compare/3.5.10...3.5.11
[3.5.10]: https://github.com/automattic/co-authors-plus/compare/3.5.9...3.5.10
[3.5.9]: https://github.com/automattic/co-authors-plus/compare/3.5.8...3.5.9
[3.5.8]: https://github.com/automattic/co-authors-plus/compare/3.5.7...3.5.8
[3.5.7]: https://github.com/automattic/co-authors-plus/compare/3.5.6...3.5.7
[3.5.6]: https://github.com/automattic/co-authors-plus/compare/3.5.5...3.5.6
[3.5.5]: https://github.com/automattic/co-authors-plus/compare/3.5.4...3.5.5
[3.5.4]: https://github.com/automattic/co-authors-plus/compare/3.5.3...3.5.4
[3.5.3]: https://github.com/automattic/co-authors-plus/compare/3.5.2...3.5.3
[3.5.2]: https://github.com/automattic/co-authors-plus/compare/3.5.1...3.5.2
[3.5.1]: https://github.com/automattic/co-authors-plus/compare/3.5...3.5.1
[3.5]: https://github.com/automattic/co-authors-plus/compare/3.4.92...3.5
