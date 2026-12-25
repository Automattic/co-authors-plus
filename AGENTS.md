# Co-Authors Plus

Multiple byline management for WordPress, supporting both WordPress users and guest authors.

## Project Knowledge

| Property | Value |
|----------|-------|
| **Main file** | `co-authors-plus.php` |
| **Text domain** | `co-authors-plus` |
| **Class prefix** | `CoAuthors_` (legacy), `CoAuthors\` / `Automattic\CoAuthorsPlus\` (namespaced) |
| **Function prefix** | `cap_` (helpers), `coauthors*` (template tags) |
| **Source directory** | `php/` (PHP classes), `src/` (JS/blocks) |
| **Version** | 4.2.4 |
| **Requires PHP** | 7.4+ |
| **Requires WP** | 6.4+ |

### Directory Structure

```
co-authors-plus/
├── co-authors-plus.php                # Main plugin file (includes, globals, bootstrap)
├── template-tags.php                  # Template tag functions (coauthors(), get_coauthors(), etc.)
├── php/
│   ├── class-coauthors-plus.php       # Main plugin class (taxonomy, meta boxes, AJAX)
│   ├── class-coauthors-guest-authors.php  # Guest author CPT management
│   ├── class-coauthors-template-filters.php # Frontend template filters
│   ├── class-coauthors-feed-filters.php # Feed byline filters
│   ├── class-coauthors-wp-list-table.php   # Admin list table
│   ├── class-coauthors-iterator.php   # Iterator for looping through coauthors
│   ├── cli/                           # WP-CLI commands, one class each
│   ├── api/endpoints/                 # REST API controller (CoAuthors\API\Endpoints)
│   ├── blocks/                        # Gutenberg blocks (CoAuthors\Blocks)
│   └── integrations/                  # AMP, Yoast, WordPress Importer, Jetpack
├── src/                               # JavaScript/React source (blocks, store)
├── build/                             # Compiled JavaScript output
├── tests/
│   ├── Unit/                          # PHP unit tests (no WordPress; Brain Monkey)
│   ├── Integration/                   # Integration tests (requires wp-env)
│   ├── Behat/                         # Behat context (FeatureContext)
│   └── e2e/                           # Playwright E2E specs (requires wp-env)
├── features/                          # Behat acceptance tests
├── .github/workflows/                 # CI: cs-lint, unit, integration, behat, lint, js-test, build, e2e, release, deploy
└── .phpcs.xml.dist                    # PHPCS configuration
```

### Key Classes and Files

- `php/class-coauthors-plus.php` — Main `CoAuthors_Plus` class: `author` taxonomy, meta boxes, post author filtering, AJAX search, caching
- `php/class-coauthors-guest-authors.php` — `CoAuthors_Guest_Authors`: guest author CPT (`guest-author`), admin UI, avatar handling, privacy export
- `template-tags.php` — Template functions: `coauthors()`, `get_coauthors()`, `is_coauthor_for_post()`, `coauthors_posts_links()`, etc.
- `php/class-coauthors-iterator.php` — Enables looping through coauthors; modifies global `$authordata`
- `php/class-coauthors-template-filters.php` — Frontend filters for `the_author`, `the_author_posts_link`; opt-in via `coauthors_auto_apply_template_tags`
- `php/class-coauthors-feed-filters.php` — `CoAuthors_Feed_Filters`: co-author bylines in feeds (`the_author` and `get_the_author_user_url` under `is_feed()`, extra `dc:creator` elements on `rss2_item`); on by default, opt out via `coauthors_filter_feed_authors`
- `php/api/endpoints/class-coauthors-controller.php` — REST API controller (`coauthors/v1`)
- `php/blocks/` — Five Gutenberg blocks for displaying coauthor information
- `php/cli/` — WP-CLI commands, one class per subcommand, registered in `register-commands.php`
- `php/services/` — Domain services the commands and other entry points can share
- `php/integrations/` — Integrations with AMP, Yoast SEO, WordPress Importer, Jetpack

Read `docs/identity-model.md` before changing how co-authors are looked up or matched to users: `$coauthor->ID` is a user ID or a post ID, and login, nicename and slug are different values. Don't change a function's lookup order. See `docs/identity-model.md#changing-how-co-authors-are-found`.

### Dependencies

- **Dev**: `automattic/vipwpcs`, `yoast/wp-test-utils`, `phpunit/phpunit`, `behat/behat`, `automattic/behat-wp-env-context`

## Commands

```bash
composer cs                # Check code standards (PHPCS)
composer cs-fix            # Auto-fix code standard violations
composer lint              # PHP syntax lint
composer test:unit         # Run PHP unit tests (no WordPress or wp-env needed)
composer test:integration  # Run integration tests (requires wp-env)
composer test:integration-ms  # Run multisite integration tests
composer coverage          # Run tests with HTML coverage report
composer behat             # Run Behat acceptance tests
npm run build              # Build JavaScript/block assets
npm run lint:js            # Lint JavaScript (ESLint)
npm run lint:css           # Lint CSS (Stylelint)
npm run test:unit          # Run JS unit tests (Vitest, src/**/*.test.js)
npm run test:e2e           # Run Playwright E2E tests (requires wp-env and npm run build)
```

**Note:** The test suites are PHP unit (`tests/Unit`), PHP integration (`tests/Integration`), Behat (`features/`), JS unit (Vitest) and E2E (Playwright, `tests/e2e`). Only the PHP and JS unit suites run without wp-env.

**Note:** `composer test:integration` (`--env-cwd=wp-content/plugins/co-authors-plus`) and Behat's `FeatureContext::get_plugin_slug()` assume the checkout directory is named `co-authors-plus`, because wp-env mounts the plugin under the directory's name.

## Conventions

See `CONTRIBUTING.md` for setup, checks and the contribution workflow. Key points:

- **Commits**: Every commit must be signed; `develop` and `main` reject unsigned commits. Use a [Conventional Commits](https://www.conventionalcommits.org/) prefix (`fix:`, `feat:`, `test:`, `docs:`, `ci:`, `chore:` and so on) with an imperative subject of about 50 characters, and a body that explains why the change was needed rather than what changed. One concern per commit.
- **PRs**: Open against `develop`. The title describes the outcome in sentence case, without a conventional commit prefix. The description explains the problem first, then how the PR solves it. PRs land as merge commits (squash and rebase merging are disabled), so every commit message reaches `develop` as written.
- **Testing**: Unit tests for logic that doesn't need WordPress, using the `TestCase` base class in `tests/Unit/`. Integration tests for WordPress-dependent behavior, using the `TestCase` base class in `tests/Integration/`. Behat for WP-CLI acceptance testing.
- **Code style**: WordPress coding standards via PHPCS. Tabs for indentation.
- **i18n**: All user-facing strings must use the `co-authors-plus` text domain.

## Architectural Decisions

- **Taxonomy-based storage**: Coauthor relationships are stored via the `author` taxonomy, with term slugs in the format `cap-{user_nicename}`. This leverages WordPress's taxonomy infrastructure for queries and caching. Do not switch to post meta or custom tables.
- **Guest author CPT**: Guest authors are a custom post type (`guest-author`) allowing bylines without WordPress user accounts. This is a core feature — do not remove or replace it.
- **Post author field sync**: The plugin syncs `wp_posts.post_author` via the `coauthors_set_post_author_field` filter to maintain backward compatibility with queries expecting a single author. Do not break this sync.
- **SQL query filters**: Author queries are modified via `posts_where`, `posts_join`, and `posts_groupby` filters. Changes to these filters can break archive pages and author queries site-wide.
- **Block system**: Five Gutenberg blocks use `co-authors-plus/author` block context. The blocks are in `php/blocks/` with React source in `src/blocks/`.
- **Releases**: Pushing a version tag publishes the GitHub release (`release.yml`) and deploys to WordPress.org SVN (`deploy.yml`). Do not publish the release by hand or manually modify SVN assets. See `CONTRIBUTING.md#releases`.

## Common Pitfalls

- Do not edit WordPress core files or bundled dependencies in `vendor/`.
- Run `composer cs` before committing. CI will reject code standard violations.
- Integration tests require `npx --no wp-env start` running first. Run `npm ci` before it, so `npx` uses the `@wordpress/env` pinned in `package.json`. Always keep `--no`: without an installed `@wordpress/env`, plain `npx wp-env` fetches the unrelated `wp-env` package from npm.
- **Template tags are public API**: Functions in `template-tags.php` (`coauthors()`, `get_coauthors()`, `coauthors_posts_links()`, etc.) are used by themes in production. Do not rename, remove, or change their signatures without a deprecation cycle.
- **Coauthor term ordering is significant**: The plugin maintains term order for coauthors. Bulk edits or direct term manipulation can reset ordering.
- **Guest author deletion**: When a guest author is deleted, posts need reassignment. The plugin handles this via `delete_user_action`, but test carefully.
- **`post_author` sync**: Misalignment between the `author` taxonomy terms and `wp_posts.post_author` can cause issues. Always use plugin functions to modify coauthors, not direct database updates.
- **Custom `wp_notify_postauthor()`**: The plugin overrides the core function to notify all coauthors of comments. This can conflict with other plugins that also override this function.
- **Author archive pages**: Guest authors use a different URL structure. The `fix_author_page` hook handles this — do not remove it or archive pages will break.
- **Two version locations**: Version is defined in `co-authors-plus.php` (header + constant) and `package.json`. Both must be kept in sync.
