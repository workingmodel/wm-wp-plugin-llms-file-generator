# WM WP Plugin — LLM File Generator: Build Plan

_Created: 2026-06-03_

## What This Plugin Does

Generates and maintains a `/llms.txt` (and optionally `/llms-full.txt`) file for a WordPress site — a machine-readable index that helps LLMs understand the site's content and structure. Based on the emerging [llms.txt spec](https://llmstxt.org/).

---

## Sprint Overview

| Sprint | Focus | Output |
|--------|-------|--------|
| 1 | Plugin scaffold + settings UI | Activatable plugin, admin settings page |
| 2 | Content discovery | Queries posts, pages, CPTs; builds content map |
| 3 | File generation | Writes `/llms.txt` to webroot; formats per spec |
| 4 | Auto-regeneration | Hook-based triggers on publish/update/delete |
| 5 | Full-text variant | Optional `/llms-full.txt` with page body content |
| 6 | Polish + release | README, banner, tested on WP.org spec |

---

## Sprint 1 — Plugin Scaffold + Settings UI

**Goal:** Installable, activatable WP plugin with a settings page.

### Tasks
- [ ] Create plugin root file (`wm-llm-file-generator.php`) with standard WP plugin header
- [ ] Register plugin activation/deactivation hooks
- [ ] Create admin menu page under Settings → LLM File
- [ ] Settings fields:
  - Enable/disable file generation (toggle)
  - Site description (textarea — used in llms.txt header)
  - Include post types (checkboxes — Pages, Posts, CPTs)
  - Exclude specific pages/posts (comma-separated IDs or slugs)
  - Include `/llms-full.txt` (toggle)
- [ ] Store settings in `wp_options` via `register_setting()`
- [ ] Add "Generate Now" button with nonce-protected AJAX handler
- [ ] Basic plugin file structure (see Architecture below)

---

## Sprint 2 — Content Discovery

**Goal:** Query and map the site's published content into a structured array.

### Tasks
- [ ] `class-content-collector.php` — collects all publishable content
  - Query all enabled post types, status = `publish`
  - For each entry: title, permalink, excerpt/description, last modified date
  - Respect the exclude list from settings
  - Support pagination for large sites (batch in groups of 200)
- [ ] `class-taxonomy-collector.php` — optionally include category/tag archive URLs
- [ ] Unit tests for collector output shape (PHPUnit)
- [ ] Handle edge cases: password-protected posts, private posts, noindex posts

---

## Sprint 3 — File Generation

**Goal:** Write a spec-compliant `/llms.txt` to the WordPress webroot.

### Tasks
- [ ] `class-file-writer.php` — handles file I/O
  - Determine webroot path via `ABSPATH`
  - Write atomically (write to temp file, rename)
  - Verify file is publicly accessible after write
- [ ] `class-llms-formatter.php` — formats content per spec
  - Header block: `# Site Name`, `> tagline`, description paragraph
  - Sections by post type: `## Pages`, `## Posts`, etc.
  - Each entry: `- [Title](URL): excerpt`
- [ ] Serve via virtual file (rewrite rule) as fallback if direct write fails
- [ ] Add "Last generated" timestamp to settings page

**llms.txt format target:**
```
# Site Name

> Site tagline

One-paragraph site description from settings.

## Pages

- [About](https://example.com/about/): Brief description.
- [Contact](https://example.com/contact/): Brief description.

## Posts

- [Post Title](https://example.com/post-slug/): Post excerpt.
```

---

## Sprint 4 — Auto-Regeneration

**Goal:** Keep the file fresh without manual intervention.

### Tasks
- [ ] Hook into `save_post` — regenerate on publish/update
- [ ] Hook into `before_delete_post` — regenerate after delete
- [ ] Hook into `wp_update_nav_menu` — regenerate if menus change
- [ ] Debounce: use a transient (5-second lock) to prevent thrash on bulk operations
- [ ] WP-Cron fallback: scheduled regeneration every 24h regardless of hooks
- [ ] Settings toggle: "Auto-regenerate on content change" (default on)

---

## Sprint 5 — Full-Text Variant (`llms-full.txt`)

**Goal:** Optional extended file with full page body content for deep LLM indexing.

### Tasks
- [ ] `class-full-content-formatter.php`
  - Same header as `llms.txt`
  - Each page gets a full content block: URL, title, full `post_content` stripped of shortcodes/HTML
- [ ] Strip shortcodes, Gutenberg block comments, and inline styles before output
- [ ] Respect content length cap (configurable, default 100k chars per file)
- [ ] Add route `/llms-full.txt` via rewrite rules (same write/serve pattern as Sprint 3)
- [ ] Settings toggle: "Generate llms-full.txt" (default off)

---

## Sprint 6 — Polish + Release

**Goal:** Production-quality plugin ready for WP.org submission or private distribution.

### Tasks
- [ ] Full README.md (user-facing) and `readme.txt` (WP.org format)
- [ ] Tested on: WordPress 6.4+, PHP 8.1+, common page builders (Elementor, ACF)
- [ ] Add `uninstall.php` — cleans up options and generated files on uninstall
- [ ] Inline help text on settings page
- [ ] Escaping/sanitization audit on all output and inputs
- [ ] Internationalization: all strings run through `__()` / `esc_html__()`
- [ ] Plugin banner and icon assets (if distributing publicly)
- [ ] Tag v1.0.0

---

## Architecture

```
wm-llm-file-generator/
├── wm-llm-file-generator.php   # Plugin header, bootstrap
├── uninstall.php               # Cleanup on uninstall
├── includes/
│   ├── class-plugin.php        # Main plugin class, hooks registration
│   ├── class-settings.php      # Admin page + options
│   ├── class-content-collector.php
│   ├── class-taxonomy-collector.php
│   ├── class-llms-formatter.php
│   ├── class-full-content-formatter.php
│   └── class-file-writer.php
├── assets/
│   ├── css/
│   │   └── admin.css
│   └── js/
│       └── admin.js            # "Generate Now" AJAX handler
├── languages/                  # i18n .pot file
├── tests/
│   └── phpunit/
└── docs/
    ├── build-plan.md           # This file
    └── spec-reference.md       # llms.txt spec notes
```

---

## Key Decisions

| Decision | Choice | Rationale |
|----------|--------|-----------|
| File write method | Direct `ABSPATH` write + atomic rename | Simplest; fallback to rewrite if filesystem restricted |
| Settings storage | `wp_options` | Standard WP pattern; no custom tables needed |
| Regeneration strategy | Hook-based + WP-Cron fallback | Balances freshness with performance |
| PHP minimum | 8.1 | Matches WM-WP-base-theme baseline |
| Testing | PHPUnit via `wp-env` | Standard WP plugin testing setup |
| Distribution | Private first, WP.org ready | Can publish to WP.org with minimal extra work |

---

## Open Questions

- Should excluded posts respect the WP `noindex` meta (Yoast/RankMath)? — likely yes, Sprint 2 follow-up
- Is there a need for a REST API endpoint to trigger regeneration externally? — defer to v1.1
- Multisite support? — out of scope for v1.0
