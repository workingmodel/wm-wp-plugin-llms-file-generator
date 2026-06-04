# WM LLM File Generator

A WordPress plugin that automatically generates and maintains an `/llms.txt` file for your site — a machine-readable index that helps AI language models understand your content.

Based on the emerging [llms.txt specification](https://llmstxt.org/).

---

## What It Does

- Generates a spec-compliant `/llms.txt` at your site root
- Optionally generates `/llms-full.txt` with full page body content
- Auto-regenerates whenever you publish, update, or delete content
- Works on restricted hosting — serves the file virtually via WordPress if filesystem writes aren't possible

---

## Installation

1. Upload the `wm-llm-file-generator` folder to `/wp-content/plugins/`
2. Activate the plugin via **Plugins → Installed Plugins**
3. Go to **Settings → LLM File** to configure

The file is generated on first save after activation. You can also click **Generate Now** to create it immediately.

---

## Settings

| Setting | Description |
|---------|-------------|
| **Enable** | Master on/off switch for file generation |
| **Site Description** | A paragraph describing your site, included at the top of `llms.txt`. Falls back to your WP tagline if left blank. |
| **Include Post Types** | Which post types (Pages, Posts, custom types) appear in the file |
| **Include Taxonomy Archives** | Optionally include category, tag, and custom taxonomy archive URLs |
| **Exclude Posts / Pages** | Comma-separated post IDs to omit |
| **Auto-Regenerate** | Regenerate automatically on publish, update, delete, theme switch, or permalink change |
| **Generate llms-full.txt** | Also produce `/llms-full.txt` with complete page body text |
| **Max File Length** | Character cap for `llms-full.txt` (default: 100,000) |

---

## How It Works

### File generation
The plugin writes `llms.txt` (and optionally `llms-full.txt`) directly to your WordPress webroot using an atomic write (temp file → rename). If the filesystem is read-only, it registers a rewrite rule and serves the file content dynamically via PHP instead — no server configuration required.

### Auto-regeneration
Hooks into `save_post`, `transition_post_status`, `wp_trash_post`, `before_delete_post`, `wp_update_nav_menu`, `switch_theme`, and `permalink_structure_changed`. A 5-second debounce transient prevents excessive writes during bulk operations. A WP-Cron job runs daily as a safety net.

### Noindex respect
Posts marked as noindex in **Yoast SEO** or **RankMath** are automatically excluded from the file.

### Content cleaning (`llms-full.txt`)
Full page content is cleaned before output: Gutenberg block comments, shortcodes, `<style>` and `<script>` blocks, and all HTML tags are stripped. Content is truncated with a notice if it exceeds the configured character cap.

---

## Output Format

```
# Site Name

> Site tagline

Optional site description paragraph.

## Pages

- [About](https://example.com/about/): Brief description.
- [Contact](https://example.com/contact/): Get in touch.

## Posts

- [Post Title](https://example.com/post-slug/): Post excerpt.

## Categories

- [News](https://example.com/category/news/): Latest news articles.
```

---

## Requirements

- WordPress 6.4+
- PHP 8.1+

---

## Running Tests

Requires [wp-env](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/) and Composer.

```bash
npx wp-env start
composer install
composer test
```

---

## Changelog

### 1.0.0
- Initial release
- `llms.txt` generation with post types and taxonomy archives
- `llms-full.txt` optional variant with full body content
- Atomic file writes with virtual PHP fallback
- Yoast SEO and RankMath noindex support
- Auto-regeneration hooks + WP-Cron daily fallback
- 57 PHPUnit tests

---

## License

GPL-2.0-or-later — see [LICENSE](https://www.gnu.org/licenses/gpl-2.0.html).
