# Co-Authors Plus

Stable tag: 4.2.4  
Requires at least: 6.4  
Tested up to: 7.1  
Requires PHP: 7.4  
License: GPLv2 or later  
License URI: https://www.gnu.org/licenses/gpl-2.0.html  
Tags: authors, users, multiple authors, co-authors, multi-author  
Contributors: batmoo, danielbachhuber, automattic, GaryJ  

Assign multiple bylines to posts, pages, and custom post types with a search-as-you-type input box.

## Description

Assign multiple bylines to posts, pages, and custom post types via a search-as-you-type input box. Co-authored posts appear on a co-author's archive page and in their feed. Co-authors may edit the posts they are associated with, and co-authors who are contributors may only edit posts if they have not been published (as is core behavior).

Add writers as bylines without creating WordPress user accounts. Simply [create a guest author profile](https://github.com/Automattic/co-authors-plus/blob/main/docs/guest-authors.md) for the writer and assign the byline as you normally would.

On the frontend, use the [Co-Authors Plus template tags](https://github.com/Automattic/co-authors-plus/blob/main/docs/template-tags.md) or the [block editor blocks](https://github.com/Automattic/co-authors-plus/blob/main/docs/blocks.md) to list co-authors anywhere you'd normally list the author.

## Documentation

Guides for site owners, themers and developers live in the [`docs/` directory on GitHub](https://github.com/Automattic/co-authors-plus/blob/main/docs/README.md) (they are not bundled in the distribution ZIP):

- [Guest authors](https://github.com/Automattic/co-authors-plus/blob/main/docs/guest-authors.md) and [roles and capabilities](https://github.com/Automattic/co-authors-plus/blob/main/docs/roles-and-capabilities.md)
- [Template tags](https://github.com/Automattic/co-authors-plus/blob/main/docs/template-tags.md) and [blocks](https://github.com/Automattic/co-authors-plus/blob/main/docs/blocks.md)
- [Querying posts by author or co-author](https://github.com/Automattic/co-authors-plus/blob/main/docs/querying-posts.md)
- [Customizing Co-Authors Plus](https://github.com/Automattic/co-authors-plus/blob/main/docs/customizing.md): recipes for the most common filters
- [Filters and actions](https://github.com/Automattic/co-authors-plus/blob/main/docs/filters.md) and the [REST API](https://github.com/Automattic/co-authors-plus/blob/main/docs/rest-api.md)
- [WP-CLI commands](https://github.com/Automattic/co-authors-plus/blob/main/docs/wp-cli.md)
- [Upgrading to 4.0](https://github.com/Automattic/co-authors-plus/blob/main/docs/upgrading-to-4.0.md)

Co-Authors Plus is an almost complete rewrite of the [Co-Authors](https://wordpress.org/plugins/co-authors/) plugin originally developed by Weston Ruter (2007). The original plugin was inspired by the '[Multiple Authors](https://txfx.net/2005/08/16/new-plugin-multiple-authors/)' plugin by Mark Jaquith (2005).

## Installation

1. IMPORTANT: If you are using the original Co-Authors plugin, disable it before installing Co-Authors Plus.
2. Extract the co-authors-plus.zip file and upload its contents to the `/wp-content/plugins/` directory. Alternately, you can install directly from the Plugin directory within your WordPress Install.
3. Activate the plugin through the "Plugins" menu in WordPress.
4. Place [co-authors template tags](https://github.com/Automattic/co-authors-plus/blob/main/docs/template-tags.md) in your template.
5. Add co-authors to your posts and pages.

## Screenshots

1. Multiple authors can be added to a Post, Page, or Custom Post Type using an auto-complete interface.
2. Guest authors allow you to assign bylines without creating WordPress user accounts. You can also override existing WordPress account meta by mapping a guest author to a WordPress user.

## Frequently Asked Questions

### How do I add Co-Authors Plus support to my theme?

If you've just installed Co-Authors Plus, you might notice that the bylines are being added in the backend but aren't appearing on the front end. You'll need to [add the template tags to your theme](https://github.com/Automattic/co-authors-plus/blob/main/docs/template-tags.md) before the bylines will appear.

### What happens to posts and pages when I delete a user assigned to a post or page as a co-author?

When a user is deleted from WordPress, they will be removed from all posts for which they are co-authors. If you reassign their posts to another user, that user takes their place on each of those bylines, in the same position. If you delete their content instead, posts they share with another co-author who has an account are kept and handed to that co-author.

### Can I use Co-Authors Plus with WordPress multisite?

Yes! You can [use Co-Authors Plus on WordPress multisite](https://github.com/Automattic/co-authors-plus/blob/main/docs/guest-authors.md#multisite). Co-Authors Plus can be activated on a site-by-site basis or network-activated. If you create guest authors, however, those guest authors will exist on a site-by-site basis.

### Who needs permission to do what?

By default, a WordPress user needs the `edit_others_posts` capability to assign co-authors to posts, or the equivalent for other post types, such as `edit_others_pages` for pages. This is typically granted to the Editor role but can be altered with the `coauthors_plus_edit_authors` filter. The [roles and capabilities guide](https://github.com/Automattic/co-authors-plus/blob/main/docs/roles-and-capabilities.md#assigning-co-authors) has an example that lets the Author role assign co-authors.

A WordPress user will need the `list_users` capability to open the Guest Authors screen. This is typically granted to the Administrator role but can be altered with the `coauthors_guest_author_manage_cap` filter. The [roles and capabilities guide](https://github.com/Automattic/co-authors-plus/blob/main/docs/roles-and-capabilities.md) covers every permission check in detail.

### Can I easily create a list of all co-authors?

Yes! You can [create a list of all co-authors with a template tag](https://github.com/Automattic/co-authors-plus/blob/main/docs/template-tags.md#create-a-list-of-all-co-authors) `coauthors_wp_list_authors()` template tag. This template tag accepts many of the same arguments as `wp_list_authors()`. Look in `template-tags.php` for more details.

### Can I disable Guest Authors?

Yes! You can disable guest authors entirely through a filter. Having the following line load before `init` (for example in your theme's `functions.php` or in a plugin) will do the trick:
`add_filter( 'coauthors_guest_authors_enabled', '__return_false' )`

### Can I change how bylines and author archives work?

Yes. Many parts of Co-Authors Plus can be changed with a filter, for example making every byline come from guest authors, or stopping author archives from matching on the post's WordPress author. See [Customizing Co-Authors Plus](https://github.com/Automattic/co-authors-plus/blob/main/docs/customizing.md) for recipes, and the [filters and actions reference](https://github.com/Automattic/co-authors-plus/blob/main/docs/filters.md) for the full list.

## Changelog

The highlights of recent releases are below. Every change, including older releases, is listed in [CHANGELOG.md](https://github.com/Automattic/co-authors-plus/blob/main/CHANGELOG.md).

### 4.2.4

- **Fixed:** Users' author archives no longer show a critical error when another plugin, such as WooCommerce One Page Checkout, looks up the page early.
- **Fixed:** In feeds that list co-authors as links, each link shows its own co-author's name.

### 4.2.3

- **Changed:** Author terms can only be changed by Co-Authors Plus and its WP-CLI commands, and guest author profile fields only on the guest author screen.
- **Changed:** `wp co-authors-plus export-coauthors` refuses to write inside the web root.
- **Changed:** A user whose nicename matches a guest author they aren't linked to gets their own byline on new posts.
- **Fixed:** Other loops on an author archive, such as a Latest Posts block, show each post's own author.
- **Fixed:** Saving a post or adding a co-author keeps the co-authors already on it.
- **Fixed:** Author search handles names with `&`, percent signs and non-ASCII characters.
- **Fixed:** Deleting a guest author moves their posts to the co-author you choose, and deletes nothing if it can't.
- **Security:** Tighten who can change author terms and guest author profiles, how names are shown, and how multisite users are linked and cleaned up.

### 4.2.2

- **Changed:** Guest authors without a linked user no longer receive comment moderation emails, and Contributors no longer receive them for published posts.
- **Security:** Co-authors only receive comment emails for posts and comments they can access.
- **Security:** Tighten how guest author profiles are looked up, who can see co-authors' email addresses, how private posts are counted, and who can change a post's author.

### 4.2.1

- **Changed:** `wp co-authors-plus export-coauthors` now requires `--file`. If you ran it without `--file` on 4.2.0, delete `wp-content/cap-coauthors-export.json`.
- **Changed:** A Query Loop containing Co-Authors Plus blocks no longer forces "Reload full page".
- **Fixed:** Author archive URLs for a slug that matches no one return a 404, instead of listing posts.
- **Fixed:** The Authors panel and blocks load in the block editor on WordPress 6.4 and 6.5.
- **Fixed:** Post counts and author lists treat a linked user and guest author as one person, so posts aren't counted twice and guest authors don't go missing from lists.
- **Fixed:** Authors whose nicename isn't a clean slug, as some SSO and sync plugins write them, appear in the author search and in bylines.
- **Fixed:** Yoast SEO's structured data stays valid on posts with co-authors.
- **Fixed:** `wp co-authors-plus create-guest-authors` accepts `--role` and other user query arguments again.
- **Security:** Tighten how co-authors and author queries are matched.

### 4.2.0

- **Changed:** RSS feeds credit each item's co-authors on every site. To keep the old feed bylines, return `false` from the `coauthors_filter_feed_authors` filter.
- **Changed:** Creating, listing and editing guest authors needs the guest author manage capability (Administrators by default) everywhere, including WordPress's own post screens, so Editors can no longer edit guest authors there. Change this with the `coauthors_guest_author_manage_cap` filter.
- **Changed:** Setting co-authors on pages and custom post types checks that post type's own edit-others capability.
- **Changed:** Core's `/wp/v2/coauthors` REST route needs the `edit_posts` capability, and `/wp/v2/guest-author` is gone. Read co-authors through the plugin's `coauthors/v1` endpoints, which now return unescaped values.
- **Changed:** The plain byline template tags, such as `coauthors()`, escape their output.
- **New:** WP-CLI commands to move guest authors and their bylines between sites (`export-coauthors`, `import-coauthors`) and to list a post's co-authors (`list-authors`).
- **New:** Filters to change the author data in the editors' author search, for example to hide email addresses.
- **Fixed:** Co-author names with apostrophes display correctly in the block editor, and the Authors panel fills in on sites that override the `coauthors` REST field.
- **Fixed:** Trashing a guest author no longer drops them from bylines.
- **Fixed:** Many WP-CLI commands now do what they report, including `swap-coauthors --dry-run`, `reassign-terms` and the author term backfills.
- **Security:** Tighter permission checks for managing guest authors, and no more user logins in public REST responses.

## Upgrade Notice

### 4.2.4

Bug fix release. If users' author archives show a critical error on 4.2.3, for example on a site running WooCommerce One Page Checkout, this fixes it.

### 4.2.3

Security and bug fix release. Author terms and guest author profile fields can now only be changed through Co-Authors Plus. Code that removes the fix_author_page action from the_post must now remove fix_author_page_for_main_query_post. Update soon.

### 4.2.2

Security release that tightens co-author permission checks and comment emails. Unlinked guest authors no longer receive moderation emails. Update soon.

### 4.2.1

Security and bug fix release that tightens how co-authors and author queries are matched. export-coauthors now requires --file. If you ran it without --file on 4.2.0, delete wp-content/cap-coauthors-export.json. Update soon.

### 4.2.0

Includes behaviour changes: feeds now credit co-authors, managing guest authors needs the manage capability on every screen, and core REST author routes need edit_posts. If you customise permissions, feeds or REST, read the changelog first.
