=== WM LLM File Generator ===
Contributors: workingmodel
Tags: llms.txt, ai, llm, seo, content discovery
Requires at least: 6.4
Tested up to: 6.7
Stable tag: 1.0.1
Requires PHP: 8.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Generates and maintains an /llms.txt file that helps AI language models understand your site's content and structure.

== Description ==

WM LLM File Generator automatically produces a spec-compliant `/llms.txt` file at your site root — a machine-readable index designed to help AI language models discover and understand your content. Based on the [llms.txt specification](https://llmstxt.org/).

**Features:**

* Generates `/llms.txt` with your site name, tagline, description, and links to all published content
* Optionally generates `/llms-full.txt` with complete page body text for deep LLM indexing
* Auto-regenerates on publish, update, delete, theme change, and permalink structure change
* Works on managed/restricted hosting — serves the file via PHP if filesystem writes aren't possible
* Respects noindex settings from Yoast SEO and RankMath
* Supports all public post types and taxonomy archives
* Configurable exclude list (post IDs)
* 5-second debounce prevents thrash during bulk operations
* WP-Cron daily regeneration as a safety net
* Full PHPUnit test coverage

**What is llms.txt?**

An emerging standard (similar to `robots.txt`) that gives AI assistants a concise, curated overview of your site — what it's about, what content exists, and where to find it. See [llmstxt.org](https://llmstxt.org/) for the full specification.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`
2. Activate via **Plugins → Installed Plugins**
3. Go to **Settings → LLM File** to configure
4. Click **Generate Now** to create your first `llms.txt`

The plugin will then keep the file up to date automatically as you publish content.

== Frequently Asked Questions ==

= Where is the file written? =

To your WordPress webroot (the same folder as `wp-config.php`). It's publicly accessible at `yourdomain.com/llms.txt`. If the filesystem is read-only, the plugin serves it dynamically via a WordPress rewrite rule instead — no server configuration required.

= Will this slow down my site? =

No. File regeneration runs asynchronously via WP-Cron, triggered 5 seconds after a content change. A transient lock prevents multiple writes during bulk operations.

= Does it work with Yoast SEO or RankMath? =

Yes. Posts marked as noindex in either plugin are automatically excluded from the file.

= What content is included? =

All published posts and pages of the enabled post types, excluding password-protected posts and noindex posts. You can also include taxonomy archive URLs (categories, tags, custom taxonomies) and exclude specific posts by ID.

= What is llms-full.txt? =

An optional companion file containing the full body text of each page — useful for AI tools that need complete content rather than just URLs and excerpts. Enable it in Settings → LLM File. Content is stripped of HTML, shortcodes, and Gutenberg block markup before output.

= What happens when I deactivate the plugin? =

The rewrite rules are removed and the daily cron job is cancelled. The generated files remain in the webroot. Uninstalling the plugin removes the files and all stored options.

= Does it support multisite? =

Not in v1.0. Multisite support is planned for a future release.

== Screenshots ==

1. Settings page — configure post types, description, taxonomy archives, and auto-regeneration
2. Generated llms.txt viewed in browser

== Changelog ==

= 1.0.1 =
* Fix: truncation notice in llms-full.txt now correctly reports omitted entry count (not total entry count)
* Fix: per-file access warning options so llms.txt and llms-full.txt warnings no longer overwrite each other
* Fix: admin Generate Now button label on reset now uses translated string
* Add: phpcs.xml ruleset + WordPress Coding Standards to dev dependencies
* Add: declare(strict_types=1) to all PHP files
* Refactor: extract require_dependencies() in main plugin class to eliminate duplicate require_once calls

= 1.0.0 =
* Initial release
* llms.txt generation with post types, taxonomy archives, and configurable exclude list
* llms-full.txt optional variant with cleaned full page body content
* Atomic file writes with virtual PHP fallback for restricted hosting
* Yoast SEO and RankMath noindex detection
* Auto-regeneration via save_post, transition_post_status, wp_trash_post, switch_theme, permalink_structure_changed
* WP-Cron daily regeneration fallback
* DISABLE_WP_CRON admin warning
* Post-write HTTP access verification with admin notice on failure
* 57 PHPUnit tests

== Upgrade Notice ==

= 1.0.0 =
Initial release — no upgrade steps required.
