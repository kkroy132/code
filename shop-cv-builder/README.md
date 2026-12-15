# Shop CV Builder (WordPress plugin)

Make modern CVs for walk-in customers. Admin-only: nothing is visible to site visitors.

- **Import** an old CV from a photo, scan or PDF (AI via OpenRouter), or start from a blank form
- **Edit** every detail with a live preview; 9 templates (incl. Glossy 3D), accent colour, font, text size, photo shape
- **Save** CVs, search, duplicate, delete; see price / paid / unpaid and income (today, this month)
- **Export** to PDF (identical to the preview) and DOCX (single clean layout that follows the colour and font)
- **Privacy**: photos live in a closed folder; optional auto-delete after N days; uploaded files for AI import are never stored

## Install
1. Build the zip (needs `php`, `composer`, `zip`, `rsync`): `./bin/build-zip.sh` → `dist/shop-cv-builder.zip`
2. WordPress → Plugins → Add New → Upload Plugin → activate.
3. CV Builder → Settings → paste your OpenRouter API key (or define `SCB_OPENROUTER_KEY` in `wp-config.php`).

Requires PHP 7.4+ with `mbstring`, `gd`, `zip`/`xml` (standard on most hosts); the PDF step needs about 128 MB of memory.

## Adding a template
Drop a file in `templates/cv/` that returns `label`, `order`, `margin` and two closures (`css`, `body`) – copy `modern.php`.
mPDF quirks to remember: use tables (no flex/grid) and `$v->blk()` / `$v->heading()` for vertical spacing, because
mPDF ignores margins/padding on `div`/`p` inside table cells.

## Hooks
- `scb_capability` – capability needed to use the plugin (default `manage_options`)
- `scb_openrouter_endpoint` – override the API URL
