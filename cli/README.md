# Nibbly CLI Tools

## make.php — Page Scaffolding

Generates page boilerplate files with a single command.

### Usage

```bash
# Run from project root
php cli/make.php --slug=about --lang=en [options]
```

### Options

| Option | Default | Description |
|---|---|---|
| `--slug=PATH` | *(required)* | Public page path; slashes create nested pages |
| `--lang=CODE` | `en` | Language code |
| `--type=TYPE` | `standard` | `standard` (JSON only) or `custom` (PHP + JSON) |
| `--title=TEXT` | From slug | Page title |
| `--description=TEXT` | *(empty)* | SEO meta description |
| `--hide-nav` | | Hide page from auto-discovered navigation |
| `--dry-run` | | Show output without writing files |
| `--force` | | Overwrite existing files |

### Examples

```bash
# Standard page — creates JSON only, front controller serves it
php cli/make.php --slug=about --lang=en --title="About Us"

# Nested SEO path → content/pages/en_products__vitamin-d.json
php cli/make.php --slug=products/vitamin-d --lang=en --title="Vitamin D"

# Custom layout page — creates PHP template + JSON
php cli/make.php --slug=services --lang=de --type=custom --title="Unsere Dienste"

# Preview what would be generated
php cli/make.php --slug=pricing --lang=en --type=custom --dry-run

# Page hidden from navigation (e.g. terms of service)
php cli/make.php --slug=terms --lang=en --hide-nav
```

### What it generates

**Standard pages** (`--type=standard`, default):
- `content/pages/{lang}_{slug}.json` — content file with heading + text section

Nested paths stay flat on disk: `/` in the public path becomes `__` in the
content key and filename (`products/vitamin-d` →
`en_products__vitamin-d.json`).
- The front controller (`includes/page.php`) serves it automatically
- Navigation auto-discovery adds it to the menu

**Custom layout pages** (`--type=custom`):
- `{lang}/{slug}.php` — PHP template with `editableText()` / `editableHtml()` calls
- `content/pages/{lang}_{slug}.json` — matching content file with hero + content keys

---

## convert.php — HTML to Nibbly Converter

Converts a static HTML page into a Nibbly-editable PHP template + JSON content file.

The converter's job is to preserve the source page and make content editable.
For an existing designed page, do not use conversion as a redesign pass: keep
the original CSS, JavaScript, assets, class names, layout wrappers, animation
hooks, and responsive behavior, then replace only text, images, links, and
repeaters with Nibbly helpers.

### Usage

```bash
# Run from project root
php cli/convert.php <input.html> [options]
```

### Options

| Option | Default | Description |
|---|---|---|
| `--slug=PATH` | From filename | Public page path; slashes create nested pages |
| `--lang=CODE` | `en` | Language code |
| `--title=TEXT` | From `<title>` or `<h1>` | Page title |
| `--description=TEXT` | From `<meta description>` | SEO description |
| `--dry-run` | | Show output without writing files |
| `--json-only` | | Only generate JSON, no PHP template |
| `--no-css` | | Skip CSS extraction |
| `--force` | | Overwrite existing files |

### Examples

```bash
# Preview what would be generated
php cli/convert.php my-page.html --dry-run

# Convert with custom slug and language
php cli/convert.php landing.html --slug=home --lang=de --title="Startseite"

# Only generate the JSON content file
php cli/convert.php about.html --json-only

# Convert without CSS extraction
php cli/convert.php page.html --slug=about --no-css
```

### What it does

1. Parses the HTML and identifies content sections (`<section>`, `<article>`, semantic `<div>`s)
2. Recognizes content elements: headings, text, images, links, blockquotes, lists
3. Detects repeating patterns (e.g. feature cards, testimonials) → editable lists
4. **Extracts CSS** from `<style>` blocks, linked local stylesheets, and inline `style` attributes
5. Generates a PHP template with `editableText()`, `editableImage()`, `editableLink()` calls
6. Generates a JSON content file with all extracted text and media

### CSS extraction

The converter preserves the visual design of the source HTML by extracting all CSS:

- **`<style>` blocks** — embedded CSS is extracted verbatim
- **Linked local stylesheets** (`<link rel="stylesheet" href="styles.css">`) — file contents are read and included
- **Inline styles** (`style="..."` attributes) — converted to named CSS classes (`.converted-style-1`, etc.) and the class is added to the element
- **External CDN stylesheets** (e.g. Google Fonts) — referenced via `$pageExternalStyles` array, auto-loaded by `header.php`

The extracted CSS is saved to `css/page-{slug}.css` and automatically linked via the `$pageStylesheet` variable in the generated template.

**After conversion**, review the CSS file against the original page. For
customer/site migrations, preserving the original visual behavior comes before
tokenization or cleanup:

- Keep original local stylesheets verbatim when possible, especially for
  hand-tuned layouts, animations, image crops, gradients, and responsive rules.
- Put site-owned CSS in `css/website.css` or `css/page-{slug}.css`; do not move
  customer design rules into Nibbly core `css/style.css` or `css/components.css`.
- Add only minimal compatibility CSS when editable helper wrappers affect
  existing selectors or spacing.
- Rename `.converted-style-*` classes or replace hardcoded values only after
  screenshot comparison confirms the page still matches the source.
- Do not replace the original design system with Nibbly theme variables unless
  the user explicitly requested that refactor.

### After conversion

1. Review the generated files (template, JSON, CSS) and adjust as needed
2. The page appears in navigation automatically via auto-discovery. To control ordering or labels, add it to `includes/nav-config.php` (`$PAGE_MAPPING` + `$NAV_ITEMS`)
3. Copy images to `assets/images/` and update paths if needed
4. Test with `php -S localhost:3000 router.php`
5. Run the original and converted pages locally and compare screenshots for the
   hero, every section, footer, mobile breakpoints, hover/open states, and
   scroll/animation states. Treat visual drift as a conversion bug.

---

## media-sizes.php — Responsive Image Sizes

Makes the 640 and 1280 px sizes (`includes/media-sizes.php`) for images that were in the
library before uploads started making them, reports the state, and removes orphaned sizes.

```bash
php cli/media-sizes.php --action=status
php cli/media-sizes.php --action=generate --dry-run      # list what would be made
php cli/media-sizes.php --action=generate [--folder=2019] [--limit=200] [--force]
php cli/media-sizes.php --action=prune [--dry-run]       # sizes whose image is gone
```

`--images=PATH` works on another images folder (tests, a copy); its sizes folder sits next to it.
Exit codes: 0 success, 1 failure (or at least one image that could not be encoded), 2 invalid arguments.

## media-originals.php — Misplaced Originals

Before 2.11.1 an image uploaded into a library folder kept its original in the root of
`assets/images-originals/`. This tool moves such originals to the folder of their web version.

```bash
php cli/media-originals.php --action=status              # list what is misplaced
php cli/media-originals.php --action=repair --dry-run    # show the moves
php cli/media-originals.php --action=repair              # move them
```

Originals with no web version (orphaned), with web versions of the same name in several folders
(ambiguous) or whose target exists already (conflict) are only reported; nothing is overwritten.
The trash (`images-originals-trash/`) is handled the same way. `--images=PATH` works on another
images folder. Exit codes: 0 success, 1 a move failed, 2 invalid arguments.

## backup.php — Site Backup Runner

Creates full-site and editorial ZIP backups for cron jobs and ad-hoc maintenance. The dashboard writes backup policy to `content/settings.json`; the CLI reads the same settings. If a hosting plan does not allow server cron jobs, the dashboard can also generate a secret web-cron URL for external schedulers.

### Usage

```bash
# Run from project root
php cli/backup.php --action=run
```

### Actions

| Action | Description |
|---|---|
| `run` | Check enabled schedules, full first. Use a manual tier for an immediate protected ZIP |
| `prune` | Apply retention and storage limits without creating a new backup |
| `status` | Print schedule, retention, storage, and remote-target status |
| `list` | List stored backup ZIP files |
| `upload-remote` | Upload an existing backup ZIP to enabled remote targets |

### Examples

```bash
# Nightly cron job in shell/cPanel. In Plesk, prefer "Run a PHP script":
# script path: /path/to/site/cli/backup.php
# arguments:   --action=run
0 3 * * * php /path/to/site/cli/backup.php --action=run

# Web-cron fallback for external schedulers such as cron-job.org or EasyCron:
# https://example.com/api/backup-cron.php?token=<secret-token>

# Manual protected snapshot
php cli/backup.php --action=run --tier=manual

# Protected editorial snapshot without media. Omit --include-media to include media.
php cli/backup.php --action=run --tier=manual --profile=editorial --include-media=false
php cli/backup.php --profile=editorial --action=list
php cli/backup.php --profile=editorial --action=status
php cli/backup.php --profile=editorial --action=prune
php cli/backup.php --profile=editorial --action=upload-remote --file=EDITORIAL_FILENAME.zip

# Local ZIP only, no remote upload
php cli/backup.php --action=run --skip-remote

# Retry remote upload for an existing backup
php cli/backup.php --action=upload-remote --file=example.com-backup-2026-05-02_030000-daily.zip
```

The optional editorial schedule starts disabled. List, status, prune and upload default to the full pool. Manual editorial creation stays local. Select active targets separately under the editorial schedule before uploading manually or automatically. Use `--target=ID` to narrow the selection. Editorial uploads go under `editorial/<site fingerprint>` independently of a shared staging/live project ID. Pre-create this directory for WebDAV. Manage remote editorial retention directly at the provider.

The dashboard supports Dropbox, Google Drive, Microsoft OneDrive, FTP/FTPS, SFTP/SCP, S3-compatible storage and WebDAV. Dropbox, Google Drive, and OneDrive include browser-based OAuth connect flows for refresh-token based cron uploads. Remote uploads are placed in a per-site subfolder below the configured remote path.
