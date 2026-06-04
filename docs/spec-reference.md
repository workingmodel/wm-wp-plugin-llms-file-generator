# llms.txt Spec Reference

_Source: https://llmstxt.org/ — captured 2026-06-03_

## What is llms.txt?

A markdown file served at `/llms.txt` that gives LLMs a structured, human-curated overview of a website — its purpose, key sections, and important URLs. Analogous to `robots.txt` for crawlers, but designed for AI context windows.

## Required Structure

```
# Site or Project Name

> One-line tagline or description (blockquote)

Optional prose paragraph(s) describing the site.

## Section Name

- [Link Text](URL): Optional description of this page.
- [Link Text](URL): Optional description of this page.
```

## Rules

- File must be plain UTF-8 markdown
- First line must be `# Name` (H1)
- Tagline is a blockquote (`>`) immediately after H1
- Sections are H2 (`##`) — group related links under a heading
- Each link line: `- [Title](URL): description` — description is optional
- No requirement on number of sections or links
- File should be as short as useful — not a full sitemap

## llms-full.txt

An optional companion file at `/llms-full.txt` containing the full text of pages. Same header format, but each entry includes the complete page body:

```
# Site Name

> Tagline

---

## Page Title

URL: https://example.com/page/

Full page content here...

---
```

## Relationship to robots.txt / sitemap.xml

- `robots.txt` — tells crawlers what NOT to index
- `sitemap.xml` — tells crawlers what exists (machine format, exhaustive)
- `llms.txt` — tells LLMs what matters (human-curated, concise, markdown)

These are complementary. A site should have all three.

## Notes for This Plugin

- Exclude password-protected and private posts
- Respect noindex signals from Yoast/RankMath (Sprint 2 follow-up)
- Excerpt field takes priority over auto-generated excerpt
- If no excerpt exists, use first 160 chars of stripped content
