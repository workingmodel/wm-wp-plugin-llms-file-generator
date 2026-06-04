# WM WP Plugin — LLM File Generator: Build Plan

_Created: 2026-06-03 — Updated: 2026-06-03_

## What This Plugin Does

Generates and maintains a `/llms.txt` (and optionally `/llms-full.txt`) file for a WordPress site — a machine-readable index that helps LLMs understand the site's content and structure. Based on the emerging [llms.txt spec](https://llmstxt.org/).

---

## Sprint Overview

| Sprint | Focus | Output | Status |
|--------|-------|--------|--------|
| 1 | Plugin scaffold + settings UI | Activatable plugin, admin settings page | ✅ Done — `d97fbbf` |
| 2 | Content discovery | Queries posts, pages, CPTs; builds content map | ✅ Done — `e729810` |
| 3 | File generation | Writes `/llms.txt` to webroot; formats per spec | ✅ Done — `77de7b8` |
| 4 | Auto-regeneration | Hook-based triggers on publish/update/delete | ✅ Done — `e6d822d` |
| 5 | Full-text variant | Optional `/llms-full.txt` with page body content | ✅ Done — `bef27ee` |
| 6 | Polish + release | README, banner, tested on WP.org spec | ✅ Done — `82ed260` / `v1.0.0` |

---

## Sprint 1 — Plugin Scaffold + Settings UI ✅

**Goal:** Installable, activatable WP plugin with a settings page.

### Tasks
- [x] Create plugin root file (`wm-llm-file-generator.php`) with standard WP plugin header
- [x] Register plugin activation/deactivation hooks
- [x] Create admin menu page under Settings → LLM File
- [x] Settings fields:
  - Enable/disable file generation (toggle)
  - Site description (textarea — used in llms.txt header)
  - Include post types (checkboxes — Pages, Posts, CPTs)
  - Exclude specific pages/posts (comma-separated IDs)
  - Include `/llms-full.txt` (toggle)
- [x] Store settings in `wp_options` via `register_setting()`
- [x] Add "Generate Now" button with nonce-protected AJAX handler
- [x] Basic plugin file structure

---

## Sprint 2 — Content Discovery ✅

**Goal:** Query and map the site's published content into a structured array.

### Tasks
- [x] `class-content-collector.php` — collects all publishable content
  - Query all enabled post types, status = `publish`
  - For each entry: title, permalink, excerpt/description, last modified date
  - Respect the exclude list from settings
  - Batch queries in groups of 200 (large-site safe)
- [x] `class-taxonomy-collector.php` — optionally include category/tag archive URLs
- [x] Unit tests for collector output shape (PHPUnit) — 24 tests across 3 classes
- [x] Handle edge cases: password-protected posts, Yoast SEO noindex, RankMath noindex

---

## Sprint 3 — File Generation ✅

**Goal:** Write a spec-compliant `/llms.txt` to the WordPress webroot.

### Tasks
- [x] `class-file-writer.php` — atomic write via temp file + rename
- [x] `class-llms-formatter.php` — spec-compliant markdown output
  - Header block: `# Site Name`, `> tagline`, description paragraph
  - Sections by post type and taxonomy
  - Each entry: `- [Title](URL): excerpt`
- [x] Serve via virtual file (rewrite rule fallback) if direct write fails
- [x] POST-write HTTP HEAD check — stores access warning in options if file not reachable
- [x] "Last generated" timestamp persisted to `wp_options`, shown on settings page
- [x] Physical vs virtual source labelled on settings page
- [x] `flush_rewrite_rules()` on plugin activate/deactivate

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
- [x] Hook into `save_post` — regenerate on publish/update _(landed in Sprint 3)_
- [x] Hook into `before_delete_post` — regenerate after delete _(landed in Sprint 3)_
- [x] Hook into `wp_update_nav_menu` — regenerate if menus change _(landed in Sprint 3)_
- [x] Debounce: 5-second transient lock prevents thrash on bulk operations _(landed in Sprint 3)_
- [x] WP-Cron fallback: daily scheduled regeneration _(landed in Sprint 3)_
- [x] Settings toggle: "Auto-regenerate on content change" _(landed in Sprint 3)_
- [x] Handle post status transitions (draft→publish, publish→draft/trash) via `transition_post_status`
- [x] Hook into `wp_trash_post` — ensure trashed posts trigger regeneration
- [x] Hook into `switch_theme` — regenerate on theme change (may affect permalinks)
- [x] Hook into `permalink_structure_changed` — regenerate when permalink structure changes
- [x] Extract `is_tracked_post_type()` helper — DRY guard used by all content-change hooks
- [x] Admin notice on settings page when `DISABLE_WP_CRON` is true
- [x] Tests for all hook triggers — 13 tests in `test-auto-regeneration.php`

---

## Sprint 5 — Full-Text Variant (`llms-full.txt`)

**Goal:** Optional extended file with full page body content for deep LLM indexing.

### Tasks
- [x] `class-full-content-formatter.php`
  - Same header as `llms.txt`
  - Each page: `---` separator, `## Title`, `URL:` line, full cleaned body
- [x] Strip shortcodes, Gutenberg block comments (`<!-- wp:... -->`), inline `<style>/<script>` blocks, and all HTML tags
- [x] Content length cap — configurable `full_max_length` setting (default 100,000 chars); truncation notice appended when limit hit
- [x] `raw_content` field added to `WM_LLM_Content_Collector` output
- [x] `regenerate()` writes `llms-full.txt` when `generate_full` is enabled
- [x] Settings: max-length number field shown/hidden via JS toggle alongside the generate_full checkbox
- [x] Rewrite rule + virtual-serve fallback already registered (Sprint 3)
- [x] 14 tests in `test-full-content-formatter.php`

---

## Sprint 6 — Polish + Release

**Goal:** Production-quality plugin ready for WP.org submission or private distribution.

### Tasks
- [x] `README.md` — user-facing docs with installation, settings reference, output format, test instructions
- [x] `readme.txt` — WP.org format with description, FAQ, changelog, upgrade notice
- [x] Escaping/sanitization audit — all HTML output uses `esc_html__()`, `esc_attr()`, `esc_url()`, `esc_textarea()`; boolean inline toggles annotated with phpcs ignore; plain-text file output annotated
- [x] i18n audit — all user-facing strings wrapped in `__()` / `esc_html__()`; text domain `wm-llm` consistent throughout
- [x] `.gitignore` — vendor, OS, IDE, log artefacts
- [x] `assets/images/BANNERS.md` — banner/icon spec for WP.org submission
- [x] Tag `v1.0.0`
- [ ] Tested on: WordPress 6.4+, PHP 8.1+, Elementor, ACF — _manual QA on live install_

---

## Architecture

```
wm-llm-file-generator/
├── wm-llm-file-generator.php      # Plugin header, bootstrap
├── uninstall.php                  # Cleanup on uninstall
├── composer.json                  # Dev deps (PHPUnit)
├── phpunit.xml
├── includes/
│   ├── class-plugin.php           # Main plugin class, hooks, activation
│   ├── class-settings.php         # Admin page + options + AJAX handler
│   ├── class-content-collector.php
│   ├── class-taxonomy-collector.php
│   ├── class-llms-formatter.php
│   ├── class-full-content-formatter.php  # Sprint 5
│   └── class-file-writer.php
├── assets/
│   ├── css/admin.css
│   └── js/admin.js
├── languages/
├── tests/
│   ├── bootstrap.php
│   └── phpunit/
│       ├── test-content-collector.php
│       ├── test-taxonomy-collector.php
│       ├── test-llms-formatter.php
│       └── test-file-writer.php
└── _docs/
    ├── build-plan.md
    └── spec-reference.md
```

---

## Key Decisions

| Decision | Choice | Rationale |
|----------|--------|-----------|
| File write method | Direct `ABSPATH` write + atomic rename | Simplest; rewrite-rule fallback if filesystem restricted |
| Fallback serving | `template_redirect` + WP rewrite rules | No `.htaccess` edits required; works on Nginx too |
| Settings storage | `wp_options` | Standard WP pattern; no custom tables needed |
| Regeneration strategy | Hook-based + WP-Cron fallback | Balances freshness with performance |
| Noindex handling | Detect Yoast `_yoast_wpseo_meta-robots-noindex` + RankMath `rank_math_robots` | Respects SEO intent without a hard dep on either plugin |
| PHP minimum | 8.1 | Matches WM-WP-base-theme baseline |
| Testing | PHPUnit via `wp-env` | Standard WP plugin testing setup |
| Distribution | Private first, WP.org ready | Can publish to WP.org with minimal extra work |

---

## Open Questions

- ~~Should excluded posts respect the WP `noindex` meta (Yoast/RankMath)?~~ ✅ Resolved — yes, implemented in Sprint 2
- Is there a need for a REST API endpoint to trigger regeneration externally? — defer to v1.1
- Multisite support? — out of scope for v1.0
