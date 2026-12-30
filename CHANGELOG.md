# Changelog

All notable changes to Nibbly are documented in this file. The project follows
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

Release dates use Europe/Vienna calendar dates. Historical 1.x dates are retained
as originally recorded; see [release history and policy](RELEASES.md) for verified
Git milestones and the gaps in publication records.

## [Unreleased]

## [2.19.1] – 2026-12-30

### Fixed

- Polish now covers the starter pages, contact forms, navigation, footer, news and event dates, visitor messages and element template controls. Thanks to Leszek for contributing translations and reporting the subdirectory issues.
- When Nibbly runs in a subdirectory, the dashboard link in the visual editor and the logout link keep the installation path. Both dashboard aliases retain the query string. Preview images, editor API requests and login links now resolve inside the installation.

## [2.19.0] – 2026-12-29

### Added

- **Editorial backups** cover supported content with optional media. The dashboard previews sizes, checks local and uploaded archives against the target, and creates a full safety ZIP before applying reviewed changes. Later pages, posts and media are retained by default.
- **Exact editorial restore** previews additional files for removal and shared records for replacement. Applying that plan requires a separate confirmation.
- A shared project ID allows transfers between compatible staging and live installations. Remote folders remain site-specific.
- An optional editorial schedule shares the cron trigger and has separate retention, storage, status and explicit selection of remote destinations. It starts disabled. Manual and scheduled editorial uploads support Dropbox, Google Drive, OneDrive, FTP/FTPS, SFTP/SCP, S3 and WebDAV.
- The dashboard post editor suggests existing tags as you type. Editors can remove individual tags, paste lists and undo changes without altering the shared tag names.
- Sites can register **mega menus** with shared groups and columns. Administrators can edit them in Menus & Footer or open the visual editor from the menu icon between New and Page Tools on sites with a preview template. Page edits stay open while editing a menu.
- **Local AI** on localhost has its own settings and credentials. Administrators can discover LM Studio, Ollama and Draw Things and choose which connection runs locally. The live site keeps its provider settings.
- **Draw Things** supports local generation, reference images and, over gRPC, flexible or exact mask selections. The dashboard can suggest a short image filename using the configured text model.
- Editors can copy, duplicate and paste elements, review changes and save reusable templates. Text and code fields adapt to the length of their content.
- Sharing a page with a WebP or GIF Open Graph image uses a separate JPEG preview. The editor retains the original image path.
- Site administrators can save **Image Styles** with reference images in Settings → AI. Choose a style under the image prompt or type its `@shortcut`. Styles can request a transparent background, trim transparent margins and save WebP files.

### Changed

- Stored backups now show local and remote locations together. Refresh on demand, upload missing copies and retrieve checked ZIPs before downloading or restoring. Editorial destinations still require separate approval.
- Scheduled uploads support all enabled destinations, a primary with a fallback, or local storage only. Settings are independent for full and editorial backups. Cron reports unsuccessful delivery.
- Full backups remain the default. Automatic remote cleanup now requires evidence of a matching local deletion in the same run. Dashboard warnings explain the scope of the legacy content restore.
- Dialogs in the visual editor and the media library opened from it have a tinted header that matches the footer, in light and dark mode. The close button is easier to see.

### Fixed

- OneDrive uploads now reuse existing backup folders and create only missing folders. This fixes HTTP 400 errors during connection tests and uploads.
- In the visual editor, the toolbar and add button now follow floated images and galleries when earlier blocks push them down. The toolbar leaves room for the previous caption.
- Image blocks on pages and posts use 100%, 50%, 33% or 25% of the text column. The editors show these same widths, and text wraps around left- and right-aligned images, including on mobile.
- Warnings at the top of the dashboard keep their distance from the edge, line up with the lists below and have an opaque background that stays clean on coloured dashboard backgrounds.
- Menus & Footer no longer lists the SEO block the visual editor saves with the footer as an unassigned field.

## [2.18.0] – 2026-12-26

### Added

- **Create Slug from Post Title** fills the slug in Post Settings and the visual editor’s Page Tools. New drafts and duplicates follow title changes until the slug is edited manually or the post is published. Published addresses stay unchanged on title edits.
- Post lists now offer **Duplicate**. It opens an independent draft in the same section and language, retaining the original blocks and media.
- On supported servers, PDF uploads and PDFs imported from ZIPs get a local first-page WebP preview up to 800 px on the longest side. The Media Library shows it in the grid, list and enlarged view. Editors can create missing covers or regenerate them. A failed refresh keeps the previous cover and the PDF remains available.
- Templates can use `nibblyPdfPreviewUrl($pdfUrl)` from `includes/pdf-preview.php` to look up an existing cover for a local PDF. The helper returns an empty string when no cover is available.
- **PDF preview** processes selected PDFs one at a time, skips other files and reports failures. The library refreshes once if any preview succeeds. The action also works without ZIP support.

### Changed

- The Media Library selection toolbar labels the archive action **ZIP** and shows tooltips for **ZIP** and **PDF preview**.
- New and changed post slugs cannot reuse reserved aliases. Editors see a warning before saving a different address for a published post.

### Fixed

- Selection circles and zoom controls in the Media Library grid and list stay below the sticky upload bar while scrolling.

## [2.17.4] — 2026-12-11

### Added

- Newsletter settings follow Email in Settings. Selecting a mailing list enables manual delivery of published posts from both editors, with preview, editable introduction and footer, recipient history and individual resends.
- Completed newsletter campaigns support follow-up delivery to newly confirmed subscribers and explicit individual resends. Imported editions can use the same report once an editor supplies the original send date and audience.
- Notifications persist per account for 24 hours, up to 50 entries, with individual deletion and a clear-all action.
- Gallery grids support optional two-to-five-column layouts. The editor toolbar compacts earlier and long tooltips wrap. Galleries preserve credits in the lightbox, and title images can carry their own credit. YouTube blocks can display locally cached thumbnails before activation.
- Settings → Design lets administrators set the dashboard content width to any whole number from 800 to 1400 px or choose Full Width. The default is 1200 px. Overview pages align to the left, and Pages and Media Library allow extra room for their navigation columns.
- Signed-in editors can use **+ New** on the website to create a page or post draft. Enabled modules also offer newsletters, events and people. Newsletter drafts open in a private preview and can be reopened from the dashboard.

### Changed

- English dashboard navigation and corresponding page titles use consistent title case, including Media Library, Post Settings and System Status.
- The frontend toolbar groups **+ New** with the editing actions, between **Content Editor** and **Page Tools**. As the toolbar narrows, it switches to the site icon, shortens the backup selector and SEO label, and shows Dashboard and Handbook as labelled icons. The SEO score stays visible.

### Fixed

- Backup downloads show a success message. The restore screen lists recovery instructions and reports upload limits.
- The AI configuration warning waits for the dashboard status response. Newsletter editor blocks display their titles once.

- The **+ New** dialog on the website and in the newsletter draft preview now follows the dashboard’s colours, typography, spacing and button styling. The heading has less space above it. **Create Draft** and **Back** use the dashboard’s primary and secondary hover effects and respect reduced-motion preferences.

## [2.17.3] — 2026-12-07

### Added

- The bell in the dashboard and visual editor opens the last 30 notifications from the current login session. Errors and warnings are marked as unread. Dismissed toasts and feedback from email, AI and form settings remain available after navigating or switching tabs.
- Kie.ai chat and text settings now have separate model pickers with filtered provider lists, caching and manual refresh. A failed refresh keeps the last successful list. Requests use the selected model’s Chat Completions, Responses or Messages endpoint.
- The image generator lists compatible Kie.ai models for both inherited and separately configured providers. Adding or removing reference images selects the matching generation or editing variant. Each request uses that variant’s input fields and reference-image limits.
- The Kie.ai model picker previews support for custom functions from the published model schema. The agent uses the saved model when support is verified and sends tool calls and results in its protocol. The Classic chat switch and fallback respect the administrator’s setting.

### Fixed

- SMTP, AI and form feedback now uses the full width below the sticky action buttons. On narrow screens the buttons stack at the same compact width, and the floating assistant moves clear of the message.
- Toasts have opaque backgrounds and legible status icons across all six themes in light and dark mode. The bell matches the size, colour and stroke of its neighbouring toolbar icons.
- Text and card blocks accept an empty optional image without showing a missing media warning in the dashboard.
- In the post editor, publication options and category labels use the same font size as text fields. Checkboxes and radio buttons sit closer to their labels and stay centred on the first line when the text wraps.

Existing installations can update the core files in place. Model caches are created on demand, and the notification history uses the existing login session.

## [2.17.2] — 2026-12-06

### Fixed

- Development router (`router.php`): signed-in editors got a 404 for posts and pages of secondary languages on PHP's built-in server. The maintenance check validated the session before the configuration was loaded, so `admin/config.php` was included inside a function and `$SITE_LANGUAGES` never reached the global scope; `route.php` then knew only the primary language. The router now loads the configuration in the global scope first. Apache installations were not affected, because `route.php` loads the configuration itself. Covered by `tests/news-routing-smoke.py`.

## [2.17.1] — 2026-12-06

### Changed

- Editorial handbook (`includes/handbook/`): updated the German and English chapters for `v2.17.0`, including page drafts and private-page controls in the save box, Page Tools and Undo/Redo in the sidebar, **Detect blocks**, Vimeo/SoundCloud/Spotify/Mixcloud/Dailymotion embeds, post title-image layout names and side-column controls without the removed core issue cover, list min/max item limits, post settings (`Settings → Post settings`), AI image-label language and remembered public theme settings, form filtering/sorting and **Comments & guestbook** moderation, WebDAV remote backups, page history retention defaults, and icon manager field order. Added the `comment` icon to `NibblyHandbook::svg()` and aligned default handbook module flags (`comments`, `newsletter`) with the dashboard.
- AI dashboard navigation map (`includes/ai/nibbly-map.php`): updated area and settings-tab descriptions for `area_pages`, `area_media`, `area_icons`, `area_backup`, `tab_modules` and `tab_language` to reflect `v2.17.0` capabilities.

### Fixed

- Content-only backup restore (`includes/backup-helper.php`, `tests/backup-restore-policy-smoke.php`): allow the documented site-owned files `includes/site-media-states.php`, `includes/site-media-hooks.php` and `css/lock.css` in `backupRestoreContentEntryAllowed()`.
- Dashboard translations (`admin/dashboard.php`, `admin/dashboard/scripts/page-actions.php`, `admin/lang/*.json`): removed the untranslated English suffix in the weak-password warning banner and localized the empty backup-preview notice via `backups.preview_empty` across all 9 dashboard languages (`cs`, `de`, `en`, `es`, `fr`, `it`, `pl`, `pt`, `tr`).
- Tests: the test server checks PHP files for changes on every request (`opcache.revalidate_freq=0` in `tests/support.py`). Tests that rewrite a PHP file while the server runs could be served the cached previous version for up to two seconds, which made `news-post-supports-browser-check.py` fail now and then and `news-backups-media-folders-smoke.py` fail on sites that already have an `includes/site-news.php`.
- Tests (`tests/server-lifecycle-smoke.py`): reset inherited `SIGINT`, `SIGTERM` and `SIGHUP` dispositions to `SIG_DFL` at the start of `main()` so spawned test owners do not inherit `SIG_IGN` from non-interactive parent shells.

## [2.17.0] — 2026-12-05

### Added

- **Detect blocks** turns a long imported text block into separate blocks. One click in the text toolbar of the dashboard or the Visual Editor moves images, galleries, videos, players, headings, quotes, lists and dividers into blocks of their own; everything it does not recognise stays in the text, and the step can be undone. Sites register further providers with `NbBlockDetect.register()`.
- The video block accepts Vimeo links as well as YouTube IDs and links.
- A new block embeds Spotify, Mixcloud and Dailymotion. Like videos, the player loads only after a click.
- News posts accept SoundCloud and the new embed block in the dashboard.
- **Two more animated icon libraries.** The icon manager bundles 20 Material Line Icons (drawing, loop and transition animations such as menu to close or play to pause) and 20 Lucide Animated icons (hover motion for actions such as copy, download or search). They are local SVG timelines under `js/icon-animations/`, played by `js/svg-icon-player.js` with the same playback settings per library icon and per placement as the Lottie icons; nothing is loaded from other servers. Sources and licences are listed in `THIRD-PARTY-NOTICES.md`.
- **Post fields of the site.** A site declares data only it needs (for example the cover of a magazine issue) in `includes/site-news.php` under `post.fields` (`image` with text sub-fields, or `text`). The dashboard shows a panel per field, `save-news` cleans and stores the value, the post index carries it, and the Visual Editor replaces a declared image marked with `data-news-field="<key>"` in the site's post template.

### Removed

- **The issue cover (`cover`) is no longer a core post field.** The dashboard panel "Issue cover", the cover figure in `includes/news-post.php`, the `.news-post-page__cover*` styles in `css/components.css` and the `news.post_cover*` translations are gone. A stored `cover` stays in the post file and survives saves. **Sites that show a cover declare it as a post field in `includes/site-news.php`, render it in their own `{lang}/news-post.php` and carry the styles in their own stylesheet.** The switch "Show sidebar" moved into the side column panel.

### Changed

- The news editor offers the side column and the title image layouts only where the post template shows them. The core template shows both. **Sites with their own `{lang}/news-post.php` declare what it implements in `includes/site-news.php`**; without a declaration the dashboard, the Visual Editor and Page Tools offer only to show or hide the title image. Stored posts are not changed.
- The title image layout "In the image column" is now called "Narrow, text flows around" in the dashboard, the Visual Editor and Page Tools, so it is no longer confused with the side column.
- Website admin bar appears at once. It used to wait for every content request of the page and then for a settings request (only for its logo and name), so a busy server or a session held by another request (for example a long dashboard action in another tab) kept the bar away for seconds. The bar is drawn right away with logo and name delivered by the page (`window.NB_ADMIN_BRANDING`); "Edit" is enabled once the content is loaded. Site footers without `NB_ADMIN_BRANDING` keep the settings request as before.

## [2.16.1] — 2026-12-05

### Added

- The dashboard news list shows a spinner and a status message in a separate row below the column headings while posts are loading.
- Review pasted WordPress and Office formatting in visual and HTML editors. Clean the pasted fragment or review the full field. A yellow notice keeps cleanup actions within reach in long fields. Clearing all classes and inline styles takes one click and can be undone.
- Choose the link target in rich text, teasers and HTML source. External web links default to a new tab with referrer suppression. Internal links and explicit same-tab choices are respected.

## [2.16.0] — 2026-12-04

### Added

- Schedule news to the minute in the website’s publication time zone. The dashboard shows the release date and time, offers a **Schedule** action and lists upcoming posts under **Scheduled**.
- Edit the slug, publication date and time, author, categories, tags and internal flags in the Visual Editor’s Page Tools. The address preview updates as the slug changes.

### Changed

- Future-dated posts become public at the scheduled time across article pages, archives, search, RSS, the sitemap and content references. Signed-in editors can preview upcoming posts.
- The news editor shares the page editor’s toolbar, including undo and redo. Category filters sit alongside the news search field.
- AI Assistant chat bubbles and the message field stay readable with strongly rounded themes. Action buttons follow the current dashboard or Visual Editor theme.

### Fixed

- Opening a custom page after a block-based news post could trigger `Cannot read properties of undefined (reading '0')`. The page editor now reads only its own fields. A browser regression test covers opening, saving and reopening the page.

## [2.15.0] — 2026-12-04

### Added

- Optional HTML formatting review (`js/format-review.js`, `css/rich-editor.css`, `includes/handbook/chapters/texts.*.php`) in rich-text fields and the Visual Editor: document/magnifier action, non-blocking cleanup/keep notice, repeat checks, and undoable cleanup preserving semantic formatting (`<strong>`, `<em>`, links) and custom classes. Page tools list affected fields, including collapsed dashboard blocks; no AI or automatic saves.
- Help hint (`editor.seo_answer_summary_hint` / `page_tools.seo_answerSummary_hint`) beneath the `seo.answerSummary` field in both the page editor and Page Tools, plus complete translations across all 9 dashboard and editor languages (`en`, `de`, `cs`, `es`, `fr`, `it`, `pl`, `pt`, `tr`).

### Changed

- Newsletter dashboard module (`admin/dashboard/scripts/newsletter.php`, `admin/style.css`): aligned tabs with the Page Tools tab bar appearance and wrapped tab content in `.nl-tab-panel`.

### Fixed

- Dashboard editor SEO badges now include template-rendered `H1` headings on load and after saving, and stay synchronized with Page Tools. Late async responses cannot overwrite another page’s assessment.
- Background dashboard SEO heading probes (`X-Nibbly-Readonly: 1`) now run in read-only content mode (`nibblyContentReadonly()`), preventing `autoGenerateContentField()` from rewriting page JSON files behind the editor and causing false `409 Conflict` errors on save.

## [2.14.0] — 2026-12-03

### Added

- Configurable editorial page directory (`includes/page-directory.php`, `admin/dashboard/scripts/page-directory.php`) with stable page identities, parent hierarchies, additional parent assignments (including leaf sections), custom content types, compact tree controls, scoped/global search, and direct entity routes (`#page/<key>`, `#news/<id>`, `#events/<id>`, `#people/<id>`).
- Writing-focused page inspector sidebar (`admin/dashboard/scripts/page-writing.php`) with unified save/publication controls, independent `published: false` page drafts (alongside immediate inline private-page fields), list filtering by status, and full exclusion of drafts from public search, sitemap, menus, and content references.
- Shared editorial page tools (`js/page-tools.js`, `admin/api/page-tools.php`) for proofreading, live rendered H1/SEO score health checks synced with the visual editor toolbar, SEO metadata editing, and featured image management—keeping local SEO assessment and image settings usable even when the AI module is disabled.
- Resumable AI bulk SEO and content review (`js/seo-bulk.js`, `includes/ai/seo-bulk*.php`, `admin/api/seo-bulk.php`) restricted to administrators, with draft status classification, pre-write SHA-256 verification and per-file backups, conflict detection, and honest partial/error reporting.
- Universal content-reference block and picker: filter pages/posts by type and sections/categories, inherit destination title/image, or override them per reference.
- Site-owned `site-*` blocks with nested editable data, optional layout renderer, and neutral download/form examples. Content editor list reordering supports arrays and numbered objects while preserving pending edits. See `examples/site-modules/README.md`.
- Click-to-activate embeds (`js/video-player.js`, `css/video-player.css`, YouTube/Vimeo/SoundCloud): external iframes and cookies load only after explicit visitor activation.
- Activity-aware session renewal (`js/session-activity.js`) keeping long editing sessions alive across dashboard and visual editor while honoring configured idle expiry and rolling cookies.
- Configurable thumbnails (`NbListThumbnails`) in pages, news, events, and people lists, plus complete translations across all 9 dashboard and editor languages (`en`, `de`, `cs`, `es`, `fr`, `it`, `pl`, `pt`, `tr`).

### Changed

- Content-reference picker: page areas follow an expandable hierarchy, separately from post categories. An optional direct-children filter includes additional parent assignments; existing destinations remain intact when filters change.
- Dashboard navigation and dirty-state protection: unified `switchTab()` prompts before discarding unsaved page, news, or event changes; contextual single frontend link (`#topbarWebsiteView` / content preview) opens in the same tab with save/discard protection.
- Dashboard disclosures use right/down chevrons consistently across list items, sections, and native details panels, with keyboard-accessible controls.
- News: large archives load via metadata index (`nibblyNewsPostMetaIndex()`, cached in `content/news/.index-cache.json`) without unnecessary cache rewrites on read-only listing; search indexing excludes posts marked `seo.sitemap: false`, `seo.searchable: false`, or `noindex`.
- Media library: fast single-scan directory listing with `content/.media-listing-cache.json` invalidated automatically on writes, and verified backup creation before file replacement.
- Editorial handbook: updated German/English instructions and screenshots for the page tree, search scope, content-type assignment, live content references, and sortable lists.

### Security

- **XSS & escaping:** `escapeHtml()` now escapes double and single quotes (`"` and `'`), form submission validation rejects quotes/angle brackets in `tel` fields, and `mailto:`/`tel:` dashboard links are sanitized before rendering.
- **Draft & private page protection:** Prevented reentrant 404 recursion on `published: false` pages, enforced `Cache-Control: private, no-store` and `X-Robots-Tag: noindex, nofollow` on unlocked private pages and signed-in previews (pages and hidden news), sanitized post-unlock `Location` redirects, and throttled repeated page-password attempts.
- **Settings & secrets redaction:** `load-settings` and `save-settings` never return `email.smtpPassword` or `backup.web_cron_token` in plaintext (exposing boolean indicators `hasSmtpPassword` and `hasWebCronToken` instead).
- **Backup & concurrency integrity:** Enforced pre-restore safety backups for `restore_mode=content` as well as `full`; added locks, backups, and optimistic revisions to `save-news`, `toggle-news-status`, `save-event`, `delete-event`, and `move-page` link rewrites; guaranteed unique event IDs for non-ASCII titles; removed plaintext `.orig`/`.bak`/`.old`/`.swp` and `local-only/` web exposure in `.htaccess` and `router.php`.
- **Host/URI & SVG hardening:** Hardened `nibblySeoBaseUrl()` and backup OAuth callbacks against arbitrary `Host` header reflection, restricted `seo.canonical` to `http`/`https` schemes, stripped `@import`/external `url()`/`<style>` injection and external `<image>`/`<use>` `href` references from uploaded SVGs, required CSRF tokens on authenticated logout (`?logout=1`), changed `NIBBLY_DEV_LOGIN` and `NIBBLY_LOCAL_TOOLS` defaults in `admin/config.example.php` to `false`, and released session locks before `seo-bulk-batch` worker execution.

### Fixed

- Dashboard icon actions: square list/section controls matching button radius; shared trash icon on neutral surface.
- Existing imported news posts without dates remain editable in the news editor; news gallery edits no longer pollute the page editor's `isDirty` flag.
- Loading `includes/header.php` before `admin/config.php` now loads site config before initializing the session so custom `SESSION_LIFETIME` is respected on frontend pages.
- Fixed PHP 8.5 null-offset deprecation in `nibblyPagePrepareNew()`, HTML entity corruption in `nibblySearchHighlight()`, missing `#siteHeader` null guard in `includes/footer.php`, and empty leaf section visibility in `relatedParents` selection.
- Fixed `historyPresent` load-order dependency between `pages.php` and `media.php`, stale visual-editor dialog contrast on `color-scheme: dark` sites, and block picker z-index above fixed headers.
- Media library rename reference scan skips generated cache files (`search-index.json`, `media-dimensions.json`, hidden index caches).

## [2.13.3] — 2026-11-30

### Added

- Editable lists can set how many items they need: `editableListAttrs($page, $key, $defaults, ['min' => 4, 'max' => 8])`. The visual editor hides "add" at the maximum and "delete" at the minimum (hidden items count) and refuses both with a notice. Footer link groups take the same limits as `supports` (`'min'`, `'max'`) in `nibblyRegisterFooterField()`: Menus & Footer shows the allowed range, hides add/remove at the limits, and saving refuses a list outside it.

### Changed

- Visual editor: items of a list that sit side by side (a row, or the rows of a grid) are reordered by the horizontal position of the pointer, with the drop marker on the left or right edge. Columns keep the vertical behaviour.

## [2.13.2] — 2026-11-29

### Fixed

- Feature grid icons were black since 2.13.0: passing extra attributes to `renderIconSvg()` (here `aria-hidden`) replaced the icon's stroke and fill. The icon's own presentation now applies unless the caller sets `fill` or `stroke`.

## [2.13.1] — 2026-11-28

### Fixed

- AI disclosure label: a site rule that stretches every image of a container (for example `.hero img { width: 100% }`) no longer enlarges the label. Its size stays adjustable with `--nb-ai-label-height`.

## [2.13.0] — 2026-11-28

### Added

- 29 useAnimations icons render their original local Lottie timelines and stroke widths in the
  dashboard and on the website. The Icon Manager previews the original interaction and lets
  editors choose playback, direction and single-play or loop behaviour, or combine an entrance,
  hover, exit and click clip with their own sections of the timeline.
- Editors can override playback per placement in the inline editor and the page editor. The
  icon key in the content stays a string; the override is a sibling `iconPlayback` object.
- The Icon Manager supports categories and library names, with count links for category,
  library and animation that combine with search.
- Page history can keep calendar milestones and individually protected versions with optional
  labels. The Backup tab previews both retention modes. Existing sites keep their configured
  count by default.
- Small motion in the dashboard and the editor: icon nudges on hover and focus, a drawn check
  mark in success messages, rotating carets and add buttons. All of it respects reduced motion.

### Changed

- The Lottie player (49 KB compressed) and an icon's animation data load when the icon first
  has to move, not with the page.
- Animated icons outside a button or link stay decorative for keyboard and screen reader users.
  Toggle icons follow their control's `aria-pressed`, `aria-checked` or `aria-expanded` state.
- `css/icon-motion.css` is a separate stylesheet, linked by the shared footer and the dashboard.
- `data-nb-icon-host` lets a surrounding element trigger an icon's hover. `renderFeatureGrid()`
  sets it on each card.

### Fixed

- Page edits, including AI edits, now prune only backups with the exact page and language key.
  Saving a parent page preserves its subpages' history.
- An AI change set stops cleanly, with nothing changed, when a page backup cannot be written.
- The mobile sidebar button reports its open state to assistive technology.

## [2.12.0] — 2026-11-26

### Changed

- Media library opens faster with large libraries. Measured on a site with 6,500 images over a 20 Mbit connection: list ready after 0.33 s instead of 1.3 s, visible thumbnails after 0.43 s instead of 1.9 s.
  - Admin API answers of 32 KB and more go out gzip-compressed when the browser accepts it and PHP does not compress already (the media list of 6,500 files: 2.4 MB → 250 KB). Many hosts send PHP output uncompressed.
  - Grid and list show the smallest responsive size (640 px WebP, new `thumb` in `list-media`) instead of the full file; preview, download and copied paths keep the file. Libraries imported before responsive sizes existed get them with `php cli/media-sizes.php --action=generate`.
  - `list-media` only checks whether size files exist instead of reading each one's pixel size (`nibblyMediaSizeWidthsOnDisk()`).
  - The core `.htaccess` enables `mod_deflate` for HTML, CSS, JavaScript, JSON, XML and SVG where the module exists.

## [2.11.1] — 2026-11-26

### Fixed

- Media library: a large image uploaded into a folder (for example `2026/live`) kept its original in the root of `assets/images-originals/` instead of `assets/images-originals/2026/live/`. The library showed no "Original" badge for it, rename, move, trash and delete left the original behind, and images with the same name in different folders shared one original path. Originals now go to the folder of their web version (upload and ZIP import).
- New `cli/media-originals.php` finds originals that older versions misplaced and moves them to the folder of their web version (`--action=status`, `--action=repair [--dry-run]`); unclear cases are only reported.

## [2.11.0] — 2026-11-26

### Added

- Shared project file rules, a publication preview and a webroot package with separate
  initial content. FTPS previews existing remote files and preserves server-owned data.
- Full-site backups support customer paths, CSV and ZIP downloads, empty directories
  and recovery notes. Sites can keep AI credentials in an external private directory.

## [2.10.0] — 2026-11-26

### Added

- **Media library: batch actions.** Files can be selected several at a time (circle on each tile or row, Shift for a range, "All on this page" / "Select all", Esc clears). A bar above the files moves the selection into an existing or a new folder, downloads it as one ZIP archive, or moves it to the trash; in the trash it restores or deletes for good. Each file is handled on its own: the response names files that failed, and they stay selected. New API actions `bulk-media` (`op` = `trash` | `move` | `restore` | `purge`, `items` = JSON list of `{type, name}`, at most 500 per request) and `zip-media`.
- **Media library: unpack ZIP archives** (`unzip-media`): button next to Upload, or drop a `.zip` onto the upload area. Target folder, keep the archive's folders or not, optional new folder named after the archive. Every entry is checked before anything is written: no absolute or `..` paths, no links or devices, no encrypted entries, only extensions of the media types, real content checked with finfo, per-type size limits, at most 2000 entries / 500 files / 1 GB expanded, and an expansion-ratio check against ZIP bombs (rejects the whole archive). `__MACOSX`, hidden and system files are ignored. Imported files take the normal upload path (safe names, SVG sanitizing, web version, AI label, responsive sizes) and never overwrite existing files. The dialog lists skipped entries with the reason.
- Media library: `list-media` reports `zip` (PHP zip extension present). Without it the library hides "Download as ZIP" and "Unpack ZIP"; the other batch actions stay.
- Lock pages: an optional `css/lock.css` restyles the maintenance and password pages (fonts, colours), so they can match the design of the site. Without the file nothing changes.

### Fixed

- Maintenance and password pages are shown in the language of the page (English, German, Spanish; English otherwise) instead of always in German: label, default title and text, password field, button, error message and countdown units.
- The SEO hint in the page list is no longer covered by the badge of the next row.
- Setup wizard: more space and a compact button on the "Setup complete" view.
- Forms: select fields draw their own caret with a fixed distance from the edge. The browser's arrow sat flush with the border, and site styles that set `padding` or `background` on the fields removed the reserved space.
- AI assistant: the text typed into the image prompt field is no longer bold (it inherited the weight of its label).
- AI assistant: applying a generated image no longer fails with "AI proposal signature is missing or invalid". The image job runs without the browser session; its result is now signed for the session that receives it.

## [2.9.0] — 2026-11-16

### Added

- **Newsletter module** (optional, switched off by default; Settings → Modules). A new dashboard
  area with five tabs:
  - **Subscribers** with the states awaiting confirmation, subscribed, unsubscribed and
    undeliverable, lists, tags and own fields; CSV import (header detection, skip or update
    existing addresses) and CSV export.
  - **Sign-up** through `nibblyNewsletterForm()` or the block "Newsletter sign-up", protected by
    the existing form protection (one-time token, honeypot, rate limit), with double opt-in,
    automatic reminders and a stored consent text. An address that is already subscribed gets the
    same answer as a new one.
  - **Campaigns** built from blocks (heading, text, image, button, divider, spacer, news post) with
    placeholders such as `{firstname|reader}`, a live preview for desktop and phone, test mail,
    duplicate, send now or at a set time.
  - **Sending** in batches with a limit per 24 hours, three attempts per recipient, an automatic
    pause after repeated connection errors and "undeliverable" for refused addresses. The queue
    runs while the dashboard is open, through `cli/newsletter.php` (server cron) or the
    token-protected web cron `api/newsletter.php?a=cron`.
  - **Delivery** through the website's mail setup, Gmail (SMTP with an app password) or an own
    SMTP server.
  - **Mails** carry `List-Unsubscribe` and `List-Unsubscribe-Post` (one-click, RFC 8058), an
    unsubscribe link (a GET only shows a confirm button) and an optional browser version.
  - **Statistics**: sent, failed and unsubscribed per campaign; opens and clicks only when
    switched on (off by default). Tracking and browser links are HMAC-signed, so the click
    redirect only follows targets this installation wrote itself.
  - **Mail log** (tab "Log"): recipient, subject, type (campaign, confirmation, test) and result of
    every outgoing mail, with the mail server's answer on failure; the newest 2,000 entries of the
    last 30 days, filter for errors, search, clearing for admins; can be switched off.
  - Data lives in `content/newsletter/` (never public); links in mails use the configured website
    address, never the Host header (`includes/newsletter.php`, `api/newsletter.php`,
    `admin/api/newsletter.php`, `admin/dashboard/scripts/newsletter.php`).
- Handbook chapter "Newsletter" (de/en), shown while the module is on.

### Changed

- `SmtpMailer::send()` accepts extra headers (`SmtpMailer::cleanHeaders()` strips line breaks).

## [2.8.5] — 2026-11-12

### Added

- **Dashboard banner for a missing site address.** Admins on a public address see a warning while
  neither the site address (Settings → Branding → Search engines) nor `NIBBLY_SITE_URL` is set:
  without it, password reset mails are not sent (2.8.4) and canonical links, hreflang and the
  sitemap follow whichever host is visited. "Use https://…" saves the address the admin is
  logged in under with one click, "Enter address" opens the field, "Later" hides the banner for
  the browser session (`admin/dashboard.php`, `admin/dashboard/scripts/settings.php`).

### Changed

- The search engine check reports an empty site address as a warning instead of "ok".
- `NIBBLY_SITE_URL` also serves as the base for canonical links, hreflang and the sitemap when the
  site address setting is empty (`includes/seo-helper.php`).
- The site address setting only accepts `http://` and `https://` addresses; its hint mentions the
  password reset mails.
- **Dashboard warning banners:** the icon is larger (22 px) and sits at the top next to the title,
  the text stays indented beside it; the banners get their inner padding back, so icon and buttons
  no longer touch the border. The "email address missing" banner uses the same layout, and the two
  buttons of the search engine banner form one group instead of breaking the grid
  (`admin/style.css`, `admin/dashboard.php`).
- Handbook: the website address is described under Settings → Branding, as a condition for
  password reset mails under Signing in, and as part of the system status under Security.

## [2.8.4] — 2026-11-12

### Security

- **Password reset links no longer follow the Host header (CWE-640, CWE-346).** The link in the
  reset mail used to be built from `$_SERVER['HTTP_HOST']`, so a forged `Host` header on the
  "forgot password" form could send a valid reset token to a foreign domain. The link now uses
  only a configured address: `NIBBLY_SITE_URL` in `admin/config.php` (new, optional) or the site
  address under Settings → Branding → Search engines (`seo.siteUrl`). Without either, the mail is
  not sent and the reason is written to the PHP error log; only a purely local request (loopback
  client and loopback host) may still use its own host. The system check gains a "Links in
  password mails" item (`includes/site-url.php`, `includes/security-check.php`).
- **Login and reset throttling is atomic (CWE-362).** Check and count of the IP-based login lockout
  and the reset rate limit used to be separate read/write steps without a lock, so parallel
  requests all passed the check and lost each other's counter updates. Both now run as one locked
  transaction (`flock` plus atomic write via `includes/json-store.php`); a login attempt is counted
  before the password is checked and cleared again after success. A damaged counter file is
  replaced; a counter file that can not be written refuses the login instead of skipping the limit
  (`includes/login-throttle.php`, `tests/login-security-smoke.php`).

## [2.8.3] — 2026-11-07

### Changed

- **Label in every block bar of the Visual Editor.** The bar of a page section or post block starts
  with the type name in small capitals and, below it, a short hint: the title or first words of a
  text block, the chosen width of an image block. Two bars close together, such as a floated image
  and the text beside it, are told apart at a glance; the bar keeps its height. The layout bar of a
  post's cover image says "Cover image" (`blockBarLabel()` in `js/inline-editor.js`,
  `.nibbly-editor-bar-label` in `css/inline-editor.css`). The browser check reads the labels, and
  the handbook's section-bar screenshot and caption show them.

### Fixed

- **Bar of a floated image block.** A page section holding only a floated figure (an image block
  "half" in running text) has no height, so its bar lay exactly on the bar of the following text
  block and was covered by it. The editor marks such a section (`editable-section-floated`) and
  moves its bar to the left edge; the bar of the section under the pointer now also paints over a
  neighbour's bar that is still fading out.

## [2.8.2] — 2026-11-07

### Changed

- **HTML dialog of the Visual Editor's text toolbar.** The dialog behind the toolbar's "HTML" button
  was a bare textarea. It now has the same frame as the content field of the block dialog and the
  dashboard (`js/rich-editor.js`): Visual / Code tabs, the formatting toolbar in Visual, highlighted
  source with the tag bar and "Format" in Code. It opens in Code, since the button says HTML; the
  textarea stays the value the dialog returns. `richEditor()`'s API gains `setMode(html)`.

- **Comment list grouped by post or page.** The dashboard shows one table per target with its
  linked title and a count; entries are compact, long ones fold with "show more", and a reply
  shows its parent. `load-comments` returns `targetTitle` and `targetUrl` for every entry
  (`admin/api/comments.php`).
- **Handbook.** The pages chapter mentions the collapsible section list and template pages in the
  writing view; the screenshots of the section bar, the text toolbar and the page editor show the
  current bars.

### Added

- **Browser check of the Visual Editor.** `tests/visual-editor-check.py` drives the block tools of
  pages and posts, the link and image dialogs, the comment list and the content editor in Chromium;
  CI runs it with the other browser checks.

### Fixed

- **"Save & exit" from a post text.** With the caret in a post text, the Visual Editor closed that
  always-editable field like a page field and called `saveField()` without a field key; the error
  stopped the first click, left the floating text toolbar on screen and needed a second click.
  Post texts are now skipped there (they are collected on save), the toolbar is hidden, and
  leaving edit mode without changes switches the fields and block tools off as well, since no
  reload follows in that case.

- **Nested editable lists.** Lists can be nested, for example rows inside a card of an outer list.
  Each list now takes only its own items, a drag inside the inner list is no longer cancelled by
  the outer item, and hovering an item shows only that item's controls and add button instead of
  those of every nested item.

- **"Saved" instead of "no changes" after a block or section change.** A layout, order, new-block or
  split change saves every open edit at once and reloads the page; "Save & exit" afterwards then
  reported "No changes to save", and the confirmation of the change itself was shown 300 ms before the
  reload (pages) or not at all (posts). The "Saved" toast now appears after the reload, and saving
  again without new changes repeats it instead of "no changes".

- **"Image generator" button shown although hidden.** The media manager hides the button with the
  `hidden` attribute when no image generation is configured, but the button's class set `display`
  and overrode the browser's `display: none` for `[hidden]`, so the button always sat in the drop
  zone. A `[hidden]` rule like the one of the other media manager controls fixes it.

## [2.8.1] — 2026-11-06

### Fixed

- **Large images got no responsive sizes.** `nibblyMediaImageFitsMemory()` raised `memory_limit`
  to the bare need of the image, which its own 10 % safety margin then rejected, so images of
  roughly 30 megapixels and more (scans, large photos) were skipped on upload and by
  `cli/media-sizes.php --action=generate` with a `memory_limit` of 128M. The new limit now
  covers the margin.

### Added

- JSON form notifications send formatted HTML and plain text through SMTP and PHP mail().
  Each answer has a labeled row, message paragraphs keep their line breaks, and sites can
  supply a custom layout in `templates/contact-email.php`.
- **Dashboard search for posts, title or content scope.** The post list gets the search field of the
  page list (title and kicker, umlauts folded). A toggle beside both fields switches to *Content*:
  the read actions `list-page-matches` and `list-news-matches` return the pages and posts whose text
  contains the words (blocks, sidebar, captions, photo credit, author, tags), via the new
  `nibblySearchContains()`. Empty results name the scope.
- **Photo credit for the whole post.** The post field `photoCredit` (plain text) covers the title image
  and every image without a credit of its own. It is edited below the excerpt in the dashboard and in
  place in the Visual Editor; `includes/news-post.php` prints it below the body as “Photo:” or
  “Photos:” (`nibblyNewsImageCount()`).
- **Site maintenance tasks in the system status.** A site file `includes/site-maintenance.php` returns
  jobs (`label`, `description`, `run`); the system tab lists them with a *Run* button (POST
  `run-site-task`, admins only, up to ten minutes). Loader: `includes/site-tasks.php`. The file is
  site-owned and restored by the content-only backup mode.

### Changed

- **Pages with a custom template in the writing view.** Pages without `sections` now open in the
  content editor's sidebar layout as well; their field groups stay the main content. Fields the
  template prints with `editableHtml()` get the rich-text toolbar and Visual/Code, detected from the
  rendered page. The section list can be collapsed (remembered in the browser), *Expand all* sits in
  the header of the field groups, and *View* of the start page opens `/` instead of `/home`. The
  `path` key is no longer shown as an editable field group.
- **Sidebar colour checked against its real text.** In Classic and Pop, whose light-mode sidebar carries
  light text, the sidebar colour is now checked for contrast against light text (browser and server),
  so dark colours can be saved. New token `--nb-topbar-text-hover` keeps *View site* and the handbook
  link readable on a dark top bar.
- **Hidden content stays out of search.** `nibblySearchPageText()` skips blocks, sections and items
  marked `hidden`. Delete `content/search-index.json` once (or save any content) to rebuild the index.
- **Pagination arrows in their own element.** `nibblyNewsPagination()` wraps ← and → in
  `<span class="pagination__arrow" aria-hidden="true">`, so a site can replace them with CSS.
- **Media library everywhere.** Every button and dialog that opens the media manager is labelled
  “Mediathek” / “Media library” (previously “Durchsuchen”/“Browse”, “Bildverwaltung”, “Bild Manager”).
- **Audio player only where needed.** `includes/footer.php` loads `js/audio-player.js` only when an
  audio block was rendered (`$GLOBALS['nibblyAudioRendered']`) or an admin is logged in. Existing sites
  keep their own `includes/footer.php`; copy the condition there to benefit.

### Changed

- **Block tools for page sections.** The Visual Editor offers text sections of a page what post
  blocks already had: "Split block here" and the style menu in the floating toolbar, "Merge with
  next block" in the section bar. Image and gallery sections carry the hooks of post blocks in
  edit mode (`data-news-block`, `data-block-type`) and are edited in place: the image opens the
  library, captions are typed into, the bar offers the gallery layouts and "Convert to gallery" /
  "Convert to image". These changes save at once and reload in edit mode, like adding and
  deleting sections. Dragging a section renumbers the hooks.
- **One bar for pages and posts.** Both block bars have the same order and sit above the block:
  edit, hide, arrows, merge and type tools, delete, drag handle. Post blocks gain the drag handle
  (saves and reloads like the arrows; `sections` and `aside` stay apart), the edit dialog for every
  type with fields, and hiding; `nibblyNewsRenderBlocks()` renders hidden blocks for logged-in
  admins marked `data-hidden="true"`, visitors still never see them. The image dialog knows
  credit, half width and alignment. The floating text toolbar starts at the field's left edge and
  moves out of the block bar's way on narrow fields. The drop line while dragging is a `::before`
  element, so it is no longer hidden behind images.
- **Frames and bars in two colours.** Blocks, groups and cards use `--editor-block` (green),
  fields and list items `--editor-field` (blue); the block frame of a page section stays visible
  while editing inside it. Section, block, group and event bars are green, the text toolbar with
  its menus, gallery image and list item bars blue.
- **Link dialog in text fields repaired.** The field stays in edit mode while the dialog is open,
  so the link is inserted again. The link text is editable, a click with the caret in an existing
  link loads its values, an empty target removes the link. Both sanitizers keep `download`; the
  browser one respects the dialog's target (an external link without "new tab" gets
  `target="_self"`, otherwise `_blank` stays automatic). The toolbars have "Remove link", which
  also removes a link that only holds the caret; the dashboard editors use the same line icons as
  the Visual Editor.
- **Scrolling at the window edge while dragging.** All three drag functions (page sections, list
  items, post blocks) scroll the page when the pointer nears the top or bottom edge: a zone of
  80 px below the fixed bars and above the bottom edge, faster the closer to the edge (120 to
  1000 px/s, independent of the frame rate). Elements taller than 240 px are dragged as a small
  label with the start of their text.
- **Text block with an optional image.** The text block has the fields `image`, `imageAlt`,
  `imagePosition` (`right`, `left`, `end`), `imageSize` (`medium`, `small`, `hang`) and
  `imageStyle` (`shadow`, `plain`). The renderer outputs the figure after the title and before the
  content as `.block-text__image` with one modifier class per option (base rules in
  `css/style.css`); a site can supply its own markup through `siteTextBlockFigure(array $section,
  string $position, string $img)`. Dashboard and block dialog show the fields automatically; the
  Visual Editor swaps the image in place when the dialog is saved.
- **Gallery layout "grid, uncropped".** Gallery blocks know `natural` beside `column`, `grid` and
  `full`: tiles like the grid, every image in its own aspect ratio (covers, portraits).
- **Shared rich-text module.** The Visual / Code editor of block content (`richEditor`), the
  one-line teaser variant (`inlineEditor`), the HTML code field with colours and line numbers and
  the sanitizer in front of the editing surface moved from `page-writing.php` to `js/rich-editor.js`
  (`window.NbRichEditor`) with their styles in `css/rich-editor.css`; `page-writing.php` keeps the
  writing view and still hands `richEditor` / `inlineEditor` on through `window.NbPageEditor`.
  `richEditor()` returns an API (`setValue`, `getValue`, `focus`, also as `field._nbRich`). The
  block dialog of the Visual Editor uses the same editor for its text field instead of its own
  toolbar and HTML toggle; dashboard and site load both files.
- **Block dialog.** The path fields of image and audio pickers can be typed into, the preview
  follows; a trash button beside the library button empties path, preview and alt text so a block
  can be saved without an image. The dialog is titled "Edit section" (`edit_section_title`) since
  it holds title, text and image, not one field.
- **Agent scanner.** `nibblyAgentScanHtml()` reads image sections of a page from their block hooks
  (`sections.N.src`, `sections.N.caption`), so capability scans and render checks keep working.
- **Responsive image sizes and one place for public `<img>` tags.** Every JPEG, PNG or WebP in the
  library gets two smaller WebP copies, 640 and 1280 px wide, in `assets/images-sizes/` (made on
  upload, moved with rename, move, trash and restore, deleted with the image; `includes/media-sizes.php`).
  `php cli/media-sizes.php --action=generate|status|prune` handles existing libraries.
  `nibblyImageTag($src, $alt, $options)` renders visitor images with `width`/`height`, lazy loading
  (or `fetchpriority="high"` for hero images) and `srcset`/`sizes` when sizes exist; `editableImage()`
  and `editableImageSplit()` take its options as a new last parameter, and the image and card
  blocks, news cards, timeline, events, people and the post, event and person pages use it.
  `nibblyImageHtmlEnrich()` completes images inside stored HTML (`editableHtml()` for visitors).
- **Media states.** Files in the media library carry flags and properties, several at once
  (`includes/media-states.php`). The AI disclosure label is the core state `ai`; a site registers
  more in `includes/site-media-states.php`. The library replaces the AI label button and dialog with
  a "Properties" button and panel, saves each change at once and shows active states as badges.
  New API action `set-media-states`; `list-media` returns the registry and each file's states;
  the library dispatches `nibbly:media-state-change`.
- **Media hooks.** `includes/site-media-hooks.php` (site file) returns `event => callable`;
  `nibblyMediaEvent('uploaded', $type, $name)` runs after uploads in the media library, AI agent
  imports and AI image generation. Hook errors are logged and never break the request.
- **Local tools in the media library.** On loopback requests the library offers "Show in Finder"
  (Explorer, file manager), "Open with default application" and "Copy local path"
  (`includes/media-local-tools.php`, API action `local-media`). New constant `NIBBLY_LOCAL_TOOLS`
  (default `true`) in `admin/config.example.php` and the setup template; it has no effect on a web host.
- **Media library listing.** The list view shows square 92 px thumbnails and the pixel size under
  the file size; the grid view shows size, pixel size and date under each file name. Pixel sizes
  are cached in `content/media-dimensions.json` (not versioned).
- Media paths with combining characters (file names in NFD, as macOS stores them) are resolved
  correctly; `nibblyMediaRefFromSrc()` no longer uses `parse_url()`, which mangled them.

## [2.8.0] — 2026-11-02

### Added

- **Block format in the floating text toolbar.** The toolbar of an inline-edited HTML field starts
  with a format menu (Paragraph, Heading 2–4, Quote) that shows the element at the caret and
  switches it; it is a custom dark menu, since a native `<select>` is painted by the browser.
- **Posts built from blocks.** A post stores its body as `sections` (text, image, gallery, YouTube,
  audio, divider, spacer) and an optional `aside` for the sidebar; `content` remains for older posts.
  The dashboard editor and the Visual Editor both edit the blocks, the Visual Editor with a floating
  toolbar per block. `nibblyNewsRenderBlocks()` renders a block list, `nibblyNewsBodyHtml()` either
  form; `nibblyNewsSanitizeBlocks()` cleans saved blocks.
- **Gallery block and image options.** The new `gallery` block holds `images[]` (src, alt, caption,
  credit) in the layouts `column` (a column the text flows around, a swipeable strip on phones),
  `grid` and `full`. The image block gains `width` `half`, `align` (right, left, center), `credit`
  and `lightbox`; `js/lightbox.js` opens links marked `data-lightbox` in an overlay with previous
  and next.
- **Text block styles as a registry.** `includes/text-styles.php` lists the core styles; a site adds
  its own in `content/text-styles.json` (label per language, CSS class) without touching the core.
  `getTextStyles()`, `textStyleClass()` and `textStyleOptions()` resolve them for the renderer and
  both editors; in the Visual Editor a post's text block picks its style from the floating toolbar.
- **Post kicker, cover and sidebar.** A post carries a `subtitle` (kicker above the title, shown in
  cards and the timeline), a `cover` image for the sidebar (with a label, opens in the lightbox), a
  `sidebar` flag, an `imageLayout` for the hero image (`column`, `full`, `hidden`) and a `comments`
  flag that switches comments off for a single post. Excerpts keep inline markup, but links are
  stripped in cards and lists.
- **Category pages at their own base.** `news.archive.categoryBase` (for example `/rubrik`) serves
  category pages below a path of their own; `nibblyNewsCategoryBaseUrl()` builds the links.
- **Footnotes as tooltips.** `<span class="footnote">` in running text becomes a numbered mark with
  a tooltip (hover, focus, tap); both editors insert and remove it with a toolbar button. The
  inline sanitizer keeps `class`, `title`, `lang` and `dir` on inline elements.
- **Backups per post.** Every save of a post keeps the previous JSON in `backups/` (API actions
  `list-news-backups`, `load-news-backup`, `restore-news-backup`, `delete-news-backup`). Pages and
  posts share one backups panel at the bottom of the dashboard sidebar and the Visual Editor's
  history menu.
- **Nested folders in the media library.** Folders may contain folders (up to five levels, for
  example `2000/10`); the tree collapses and expands, a new folder is created inside the selected
  one, and move and rename accept paths.
- **Moving pages.** The dashboard's `New Page` dialog picks the parent page from a list and takes
  only the last part of the address; the Page Settings show the address with `Move / rename …`,
  which opens the same choice for an existing page. The API action `move-page` renames the page
  and its subpages (backups first), rewrites internal links in pages, posts, footer and sidebar,
  updates managed menus, puts a 301 rule for the old address at the top of `content/redirects.json`
  and rebuilds the search index. The page image (`image`, `imageAlt`) is edited in the Page
  Settings and appears in the sidebar of the writing view.
- **Rich-text teaser fields.** The post excerpt and the page description are one-line rich-text
  fields (bold, italic, link, Visual / Code view) that keep `strong`, `em`, `a`, `sub` and `sup`
  and turn block elements into spaces. The meta description takes the plain text of the page
  description.

### Changed

- **Page editor without tabs.** The writing view places the page image, address and access in
  sidebar panels, folds navigation and breadcrumb out under the title, puts the description after
  the blocks and closes the page with the SEO section behind a divider, two fields per row. The
  plain editor for custom JSON pages keeps its tabs. Settings cards stack in one column.

- **Monochrome stroke icons.** Block pickers, dashboard actions, the AI copilot and the menu editor
  use one set of line icons instead of emoji and mixed glyphs; the YouTube block shows the
  play-button logo.
- **Image manager: click selects, magnifier previews.** In the picker (Visual Editor, settings
  and content fields) a click on a thumbnail now toggles the selection instead of opening the
  lightbox; the lightbox opens through a round magnifier button that appears over the thumbnail
  (top left in the grid, centred in the list). The selection circle grew to the same 26 px. The
  eye button "Image preview" in the action rows of grid and list is gone; outside the picker
  (library tab in the dashboard, trash) the thumbnail still opens the preview.

### Fixed

- Dashboard sidebar keeps its width when a panel holds long content; sub-page deep links
  (`parent__child`) resolve in the page tree; the people tab only binds its click handler when
  its mount point exists; the local development login (loopback only) comes prefilled; `.mjs`
  files are served with the JavaScript MIME type.

## [2.7.0] — 2026-10-30

### Added

- **Post URLs, categories, tags and archive pages for News.** The URL of a post follows the setting
  `news.urlPattern` (default `/news/{slug}`, for example `/{yyyy}/{mm}/{dd}/{slug}`); a wrong date
  part, an old slug from `content/news-aliases.json` or a trailing slash redirects (301) to the
  canonical URL, and a page at a date-like path keeps working. Posts carry `categories` (slugs from
  `content/news-categories.json`), `tags` (names kept in `content/news-tags.json`) and `flags`
  (internal markers for sub-lists). Archive pages below `news.archive.base` (default `/news`) list
  all posts, one category, one tag, one year or one decade, with category chips and pagination
  (`news.perPage`, `news.pageParam`); a site template `{lang}/news-archive.php` replaces the core
  page `includes/news-archive.php`. `loadNewsPosts()` and `renderNewsList()` take filter and paging
  options (`category`, `tag`, `flag`, `flagNot`, `year`, `decade`, `page`, `perPage`, `paginate`,
  `withTotal`), the post page shows category and tag chips and gets a correct canonical URL, the
  sitemap lists posts under their pattern URL plus the category archives. Settings → Post settings (shown
  with the News module) edits the pattern, the archive base and segments, posts per page and the
  categories; the post editor has panels for categories, tags and flags and shows the address.
  New helper `includes/news-helper.php`; `sanitizeNewsSettings()` validates the settings.
- **Full-text search.** `includes/search-helper.php` builds an index of public pages and published
  posts (`content/search-index.json`, rebuilt after saving and when a content file is newer) and
  answers queries with ranking (title before excerpt and labels before text, all words required,
  phrase bonus, umlaut folding), paging and `<mark>` snippets. The search page lives at
  `search.base` (default `/search`; a template or JSON page at that path wins) with a site override
  `{lang}/search.php`; the header shows a search form (`nibblySearchForm()`) while `search.enabled`
  is on. Pages with `seo.searchable: false`, `noindex` or private visibility stay out.
  `php cli/search-index.php --action=rebuild|status|query` manages the index from the shell.
- **RSS feed.** `/feed.xml` (and `/{lang}/feed.xml`) lists the latest posts (`news.feed`, default on;
  `news.feedItems`, default 20) with categories and the post image as enclosure; the header links it
  as alternate.
- **Timeline component.** `renderNewsTimeline($lang, $options)` renders posts as an ordered timeline,
  oldest first, grouped by year or decade with a jump bar, post image with caption or gallery
  thumbnails from the optional post field `gallery`, excerpt and link.
- **Site override for the post page.** A template `{lang}/news-post.php` replaces
  `includes/news-post.php` (it receives `$post`, `$currentLang`, `$basePath`); the inline editor
  finds the editable parts of such a template through `data-news-field="title|content|author|image"`.
- **Comments and guestbook module.** `includes/comments.php` stores comments per post or page
  (`content/comments/`), renders the thread with a reply form (`nibblyCommentsRender()`; pages opt in
  with the field `"comments": "guestbook"`) and protects the form without an external service:
  one-time token with minimum age, honeypot, arithmetic question signed with a local secret,
  heuristics (links, markup, script, word list `content/comments-blocklist.json`, repeats), rate
  limit and duplicate check. Moderation is the default (`comments.moderation`), known name and
  e-mail pairs can be approved automatically, the form recipient is notified by e-mail. Public
  endpoint `api/comment-submit.php` with `js/comments.js` (reply in place, result inline, works
  without JavaScript). Dashboard tab "Comments & guestbook" with status filter, approve, hold, spam
  and delete, a badge with the number of waiting entries, and a module switch under Settings →
  Modules (`modules.comments`, on by default; without a template call nothing is shown).
- **Template hook `$pageHeadExtra`.** A template can add `<link>` or `<meta>` tags before `</head>`
  (the archive pages use it for `rel="prev"`/`rel="next"`).
- **Tests.** `news-routing-smoke.py`, `news-filter-smoke.php`, `search-smoke.php`,
  `news-timeline-smoke.php`, `search-feed-smoke.py`, `comments-smoke.php`; `nibbly-map-smoke.php`
  knows the comments module.

### Changed

- **Sanitizer allowlist.** `nibblySanitizeRichHtml()` keeps `figure`, `figcaption`, `img`, tables,
  `sup`/`sub`, `hr`, `pre`/`code`, `small`, `cite`, `q`, `mark`, `s`/`del`/`ins`, `abbr`, `dl`,
  `details`/`summary`, `video`/`audio`/`source` and the attributes they need (`id`, image sizes,
  `colspan`/`rowspan`/`scope`, media controls). Media sources must be http(s) or site-relative
  (`nibblySanitizeMediaSrc()`); `img` and `source` without a valid `src` are removed, `iframe` stays
  forbidden. The visual editor's `cleanHtml()` mirrors the list, so posts keep their images when
  edited.
- **Lean news list in the dashboard.** `load-news` returns list metadata only (excerpt shortened to
  160 characters); the new action `load-news-post` loads one post for the editor and for
  translations. Language versions are grouped by date and slug, so posts that share a slug on
  different dates no longer disappear from the list.
- **Session lock released for read actions.** `admin/api/contracts.php` calls `session_write_close()`
  after authentication and role checks for read-only GET actions (except the backup download, `ai-*`
  actions and OAuth callbacks), so parallel dashboard requests no longer wait for each other.
  The dashboard scripts read every response of a `Promise.all` at once.
- **`.htaccess`.** Date-based post URLs (`/2026/08/17/slug`) are routed before physical year folders.
  `/news/{slug}/` with a trailing slash answers 301 instead of 200.

### Fixed

- **Empty band below the header for signed-in users.** With the admin bar shown, the page was moved
  down by the bar's height twice: once through the body padding and once more in the content
  area's top padding. Signed-in editors saw a large gap between header and content, most visibly on
  phones where the bar wraps to several lines. The content padding no longer adds the bar height.

## [2.6.0] — 2026-10-28

### Added

- **Icon style and stroke width in the Icon Manager.** The style of an icon (line or solid) is
  detected from its SVG markup and can be set in the edit form ("Style"). A global stroke width
  (default 2, saved as `_settings` in `content/settings/iconset.json`) sits in the toolbar, and each
  icon can have its own optional stroke width (empty = global, 0.25 to 6). A uniform stroke width in
  the SVG code moves into that field on save; icons with deliberately mixed widths stay unchanged.
  Imports from the icon library use the global stroke width, so icons from different sets look
  alike. Style and licence source are kept on save. The guide's Icon Manager chapter describes all
  of this, with a new screenshot.
- **Editorial guide in the dashboard.** `/admin/handbook` explains editing a nibbly site step by step
  for people who know WordPress: signing in, edit mode, saving and undo, texts, links, images and
  the media library, pages, menus, news, events, people, messages, Icon Manager, AI, settings,
  users, backups and security, in German and English (it follows the admin language). Chapters of
  switched-off modules are left out, and editors do not see chapters about areas only admins can
  open. Small interface elements in the text (buttons, the admin bar, switches, icons) are drawn
  live with the dashboard's styles, so they match each installation's theme, colour and light or
  dark mode; the screenshots are one set per language in Pop. The page has its own light/dark
  switch, the site's favicon and `noindex`. Signed out, it goes to the login and comes back to the
  guide afterwards. Links: in the dashboard's top bar after the site name, and in the admin bar on
  the website after "Dashboard" (new tab). Settings → Modules → Handbuch turns the guide and both
  links off (`modules.handbook`, on by default); the address then answers 404.
- **Own chapters for a site.** `includes/site-handbook/chapters.php` (site-owned, kept on updates
  and restored with "content only" backups) adds chapters at a chosen position, hides core
  chapters and adds a contact line. See "Editorial Guide" in `AI-AGENT-GUIDE.md`.
- **Screenshot script.** `python3 tests/handbook-screenshots.py` retakes every screenshot of the
  guide in a disposable installation with the starter content (Playwright, WebP via PHP's GD).

### Changed

- **Pop is the default dashboard theme for new installations,** with its own colours (base
  `#3d8ee9`, danger `#f0625d`, notice `#ef9524`, success `#27b39a`), Atkinson Hyperlegible and
  round buttons (24 px). The setup wizard now writes the full theme. Installations whose saved
  theme has no preset (set up with an earlier version and never saved under Design) keep Soft,
  `#3858e9`, the system font and 6 px buttons, so an update changes nothing. All defaults come from
  one place, `includes/theme-defaults.php`.

### Fixed

- **The dashboard works for editors again.** The settings script bound its listeners to design,
  branding, language, email, user and reset fields that are only rendered for admins; for editors
  it stopped there, so People, Events and "My account" never started, and opening the settings
  showed "Error loading settings". These bindings now skip missing fields, and the admin settings
  forms are only filled for admins.
- **People works for editors and without the Menus module.** The People area was only rendered for
  admins with Menus switched on, so for editors (and for everyone with Menus off) it stayed empty
  and every later switch between dashboard areas failed. It now follows the People module alone.
- **Untranslated labels.** The dialog for leaving edit mode (title and buttons), the alt text prompt
  after choosing an image, the placeholders in the group editor (image and audio path, alt text,
  link text, icon search), the login countdown ("s remaining"), "Clean up" in the Icon Manager,
  "AI Features" and "AI Image Generator" now come from the language files; German says
  "KI-Funktionen" and "KI-Bildgenerator" like the rest of the dashboard. The countdown shows its
  unit (seconds, minutes, hours).
- **Image hints in the media library on the website.** They listed only JPG, PNG and WebP with
  "max. 5 MB", next to the real limit (20 MB by default). The format list now includes GIF and SVG,
  and the video and document hints no longer repeat a fixed size; the limit shown is the one that
  applies.
- **`includes/site-menus.php` restores with "content only" backups,** like the other site-owned
  files in `includes/`.
- **Czech, Spanish, French, Italian, Polish, Portuguese and Turkish are complete.** About 850
  dashboard texts per language were still English and 184 newer ones were missing (they fell back
  to English); the website editor had about 70 per language. All are translated now.
- **The dialog for leaving edit mode follows the theme.** It used its own fixed white and teal
  styles; it is now the editor's regular confirmation dialog, with the theme's button colour and
  dark mode. The input dialog (alt text, for example) and the HTML source dialog no longer show
  "Cancel" and "OK" in English.
- **"1 missing fields".** The notice about fields added with their default text has a singular now.

## [2.5.1] — 2026-10-26

### Changed

- **Settings navigation as a second sidebar.** Opening the settings collapses the main sidebar to its
  icons (the settings icon stays highlighted; the saved collapse preference is not changed and comes
  back when you leave) and shows the settings sections in a second sidebar beside it, in the colours
  and item style of the main menu in every theme, each section with its own icon. Below 1100 px it
  is a slim icon bar: a tap slides the full menu out over the content, choosing a section closes it
  again (also Escape or a tap beside it). On phones the slim bar sits at the left edge. The box with
  the section list in the content area and the select menu on narrow screens are gone, with their
  styles.
- **Settings sub-navigation refined.** A search field at the top finds sections by their name and by
  the headings and fields inside them (Enter opens the first hit). In the slim bar a mouse click opens
  the section directly, with its name as a tooltip; only touch opens the full menu first. On phones a
  row above the settings shows the current section and opens the menu from the left instead of the
  slim bar, so the content keeps the full width. While the menu lies over the page, the page behind it
  is inert and the focus moves into the menu and back. Entering and leaving the settings animates the
  width of the main sidebar (not with reduced motion). In the Pop theme the group headings are
  coloured text instead of pills. A second click on the settings button closes the settings and
  returns to the area they were opened from.
- **Total reset moved to the backup page.** Backup is no longer listed in the settings (it stays in
  the main menu), and the rarely needed total reset is no longer a red settings section of its own:
  it sits folded away at the end of the backup page.
- **Clearer actions in the user list.** The actions start under their column heading. Other accounts
  get a "Password" text button instead of a lock icon; your own row links to My account, where the
  password change asks for the current one. The generate button next to password fields is as tall
  as the field.
- **Settings layout details.** In every theme the section line runs above the section heading
  instead of through it; descriptions inside a section have no divider of their own; segmented
  controls keep a gap to the hint above them; the SMTP heading is a pill like the other section
  headings, with one divider above it; the privacy toggles share one row rhythm; a button that stands
  in for a field keeps its own width. The sidebar label is "Menu/Footer" and Backup has its own icon.

## [2.5.0] — 2026-10-26

### Added

- **One language switch in every editor, and language filters in every list.**
  - **Editors:** pages, news, events and people show the same language choice top right in the
    (sticky) editor header, level with the heading and ending with the main column (on phones it
    moves under the heading); a segmented control like the density and font-size options. A language without content
    reads "+ English". This replaces the language and page selects in the page editor's top bar (and
    their mobile twins), the language select in the news post settings, the person's language
    dropdown and the events' tab bar.
  - **Pages and news** (one version per language): the switch opens the other version, asking first
    when there are unsaved changes (save and switch, switch without saving, cancel). A missing version
    is created on click, as a copy and, with AI text generation set up, optionally translated right
    away; new news versions start as drafts, so untranslated text never goes live. In another
    language's version, "Translate from German" (the primary language) fills in the translated title,
    texts and SEO texts as a change still to be saved; page sections are matched by position and type.
  - **Events and people** (translations inside one entry): the switch changes the fields shown, and
    "Translate from active language" fills the other languages, as events did before, now for people
    too. All translate buttons appear only while AI text generation is set up.
  - **Icons:** "Language" carries a globe-on-a-stand icon in the editors and in all list filters
    (new icon "language" in the icon set, so it is also available in the Icon Manager), and the
    people list's "Groups" carries the people icon. The icons sit inline on the text's baseline, so
    the labels stay level with the links beside them.
  - **Lists:** news, events and people get "Language: …" in their filter line like pages. News lists
    the posts of the chosen language with the other languages as columns; events and people show their
    titles, locations and roles in the chosen language, count the translated entries and mark the
    others "not translated".
- **HTML code view with highlighting, line numbers and auto-indent.** The "Code" mode of the text
  editors (pages, news, person biography) colours tags, attributes, values, comments and entities,
  numbers the lines and keeps line wrapping: a wrapped line keeps one number beside its start.
  Enter keeps the indentation and adds a step after an opening tag (and opens `<ul></ul>` onto
  its own lines), Tab and Shift+Tab indent or outdent the selected lines, and Escape followed by
  Tab leaves the field. No external library: a small built-in tokenizer draws a layer behind the
  textarea, which stays the real field, so saving, unsaved-change detection and undo are
  unchanged. Distinct colours (tag names and their brackets blue and bold, attributes purple,
  values orange, entities red) meet WCAG contrast in light and dark themes.
- **Toolbar for the code view, after WordPress's text editor.** Above the code field sits a toolbar
  as high as the visual one, with buttons that wrap the selection in tags: bold, italic, link (with
  its own panel for the target and "open in a new tab"; unsafe targets are refused), quote, bulleted
  and numbered list (several selected lines become list items), list item and inline code. "Close
  tags" closes every tag still open before the cursor, and "Format" (a standard secondary button) rewrites the code with one block
  element per line and indentation for nested blocks, leaving inline markup in the text. All
  insertions can be undone with Cmd/Ctrl+Z.
- **Trash for news and people.** Deleting a news post now moves it to `content/news-trash/`
  instead of removing the file; the new news trash view (button in the news list, like events)
  restores posts, deletes them permanently or empties the trash. A restore is refused while
  another post uses the same address. In the People module, trashed profiles can now also be
  deleted permanently or the trash emptied. Events already had a trash.
- **WordPress-style filter links in all lists.** Pages, news, events and people show their filters
  as one line of text links with counts above the table, instead of select boxes and a Trash
  button: pages "All | Published | Private | Trash" plus "Language: …" (replacing the language
  select), news "All | Published | Draft | Trash", events "All | Upcoming | Past | Hidden | Trash",
  people "All | Published | Draft | Trash" plus "Groups: …". Only filters with entries appear; the
  current one is bold. The trash keeps the same title and filter line ("Trash" highlighted) with
  "Empty trash" on the right, instead of a separate heading and a Back button. Shared helper:
  `renderFilterLinks()`. In the people list, "Reload" is gone and "Add person" is now "+ New Person".
- **Own pages for events and people.** Every event has a page at `/events/{id}` and every
  published profile one at `/people/{slug}` (with a language prefix for other languages), laid
  out like a news post: image or portrait, date and location or role and organization, the texts,
  admission and website link, contact details and quote. Event and person cards link to them,
  "View" in the dashboard opens them, the language switcher stays on the same event or profile,
  and the back link leads to the page that lists the events or shows the team. Profiles get a
  stable URL slug from the name on their first save (kept when the name changes). Hidden events
  are visible to logged-in editors only; drafts and trashed profiles have no page. Both appear in
  the sitemap.
- **Demo people in new installations.** The setup creates three published demo profiles (Alex
  Demo, Jordan Beispiel, Sam Platzhalter with the origami team portraits, texts in English, German
  and Spanish), and the about page shows them with an "Our Team" heading and a Team block.
- **"View" keeps unsaved changes.** "View" in the page and news editors opens the page in a new
  tab, so the editor stays open. With unsaved changes it first asks: save and view, view the last
  saved version, or cancel.

- **WordPress-style page writing view.** Standard pages place the title and visual HTML
  editor in the main column, with Save, preview, undo/redo and page settings in a right
  sidebar. Text blocks offer Visual / HTML modes, paragraph and heading formats, accessible
  formatting and list icons, and a link editor. Additional block options and fields collapse
  out of the writing area. Multi-block pages retain block navigation and ordering; custom
  JSON pages retain the field editor. The layout follows the selected theme and adapts to
  small screens. Native JSON collection, revision conflict checks and server sanitization
  remain authoritative; switching views alone does not rewrite stored HTML.

- **News and event editors in the writing view.** Like pages, a news post opens with the title,
  the Visual / HTML text editor (shared with the page editor) and the excerpt in the main column,
  and Save, view, trash, the draft switch, post settings (slug, date, author, language) and the
  cover image in sidebar panels. The event editor keeps its language tabs and texts (title,
  location, description, admission) in the main column and moves Save, Cancel, trash, date and
  time, link and image into the sidebar; its labels ("Title", "Location", "Image", "Browse", …)
  are translated in all nine admin languages instead of fixed English. Both follow the theme and
  stack on small screens.

- **Shared block-picker icons.** Dashboard “Add section” buttons now use the same monochrome
  glyphs as the visual inline editor, including the new Person and Team blocks. Labels stay visible.

- **Reusable people profiles and Person / Team blocks.** The new optional People dashboard
  module manages team members, speakers and contacts with stable ids, names, translated role,
  organization, short description, formatted biography and quote, portrait from the media
  library, alternative text, photo credit, public contact details, groups and sort order.
  Editors can save drafts, publish, move profiles to Trash and restore them as drafts.
  Person blocks reference one profile; Team blocks show all published profiles or a named
  group, with 2–4 responsive columns and short or full biographies. Updates apply everywhere;
  drafts and trashed profiles never render publicly. The store `content/people.json` uses
  native locked, atomic JSON writes, revision conflicts, CSRF and automatic pre-write backups.
  Settings → Modules can hide the editor and disable its API without changing published
  output. `nibblyPeople()`, `nibblyPersonText()` and `nibblyRenderPerson()` support custom
  templates. Existing site-specific speaker records are not automatically imported.

- **Menus & Footer in the dashboard.** A new sidebar item (administrators, `#menus`) edits every
  menu and the footer in one place, with the native list style of the dashboard: expandable
  entries with chevron and visibility switch, reorder by drag and drop, arrow buttons or the
  keyboard (arrow keys on the handle; right/left change the level), "Add entry" for an existing
  page or a free link, label, link target, new window and `rel`, sub-entries where the menu
  allows them, unsaved-changes marker and a save bar that only darkens while pinned.
  Menus are detected from their real sources and shown with origin and output (`file:line`):
  until the first save they are derived as before (`$NAV_ITEMS`, page `"nav"` fields, menu
  order, or a template's own links); saving adopts them into `content/menus.json` →
  `menus.{id}.items.{lang}` with stable ids and page references by slug, "Reset to source" goes
  back to the untouched derivation, and every write is backed up (`backups/menus-registry_*`,
  restorable in the tab). Footer fields are edited in place in `content/pages/footer.json` as
  text, link, link group, image/logo or contact details; unknown keys and the stored shape stay.
  Other footer keys and hard-coded `<nav>` blocks in templates are listed with their origin for
  assignment; nothing rewrites a template, and detecting again never duplicates anything.
  Custom templates register menus and footer fields in `includes/site-menus.php`
  (`nibblyRegisterMenu()`, `nibblyRegisterFooterField()`) and render with `nibblyMenuItems()`,
  `nibblyMenuHref()` and `nibblyMenuLinkAttrs()`. Saves are revision-checked per store (409 on
  parallel changes), sanitized (no `javascript:` links, known `rel` tokens, rich-text rules for
  HTML fields) and reach the site through the existing header and footer rendering. New actions
  `load-menus-footer`, `save-menus-footer`, `list-menus-backups`, `restore-menus-backup`;
  logic in `includes/menu-store.php`, adapters in `includes/menu-adapters.php`. The item sits
  between Events and Messages and can be switched off under Settings → Modules
  (`modules.menus`); the editor and its API are then unavailable, the site keeps its menus. The
  section titles match the other dashboard pages (pills in Pop), and the save bar, once pinned to
  the bottom edge, spans the whole content area in a tint of the base colour.
- **Add website languages in the dashboard.** Settings → Language → Website languages lists the
  site languages in switcher order, reorders them and adds a new one as a copy of an existing
  language: pages, news posts, the language templates under `/{code}/`, navigation items and page
  mapping (appended to `includes/nav-config.php`) and the footer, menu and event texts. Existing
  files are never overwritten; the new language goes to the end of the switcher. The language
  list is updated in `admin/config.php` and `includes/nav-config.php`
  (`includes/site-languages.php`, actions `add-site-language` and `reorder-site-languages`,
  administrators only). Setup and dashboard share one language catalog.
- **More than two languages at setup.** The setup wizard takes a list of site languages instead
  of one primary and one optional additional language: add, remove and reorder languages and mark
  one as primary. The order of the list is the order of the language switcher (e.g. EN | DE | ES
  with German as the primary language at the root URL). Setup writes `$SITE_LANGUAGES` in that
  order and generates starter pages, navigation, news, events and the contact form for every
  language. The form posts `languages[]` (switcher order) and `primary_lang`; the single
  `secondary_lang` field and its texts are gone.
- **Multilingual JSON forms.** Every visitor-facing text of a form in `content/forms/*.json`
  (label, description, success message, field label, placeholder and help, option labels) can be
  a map of language codes, e.g. `{"de": "Nachricht", "en": "Message"}`; plain strings still work
  and apply to every language. Forms render in the page language, falling back to the primary
  language and then to the first text (`nibblyFormLocalize()`, `nibblyFormText()`). The button,
  validation and error messages of forms and `api/form-submit.php` follow the page language in
  English, German and Spanish; stored messages and notification e-mails keep the primary-language
  field names. The form editor (Settings → Forms) has a language switch on multilingual sites: an
  empty translation shows the primary text as a hint, options are defined in the primary language
  and translated by label. Setup writes the starter contact form with its texts in the installed
  languages.

### Changed

- **Visual / Code switch as tabs.** The text editor's mode switch in the page, news and person
  editors is a radio group shown as two tabs sitting on the editor box, with "Code" instead of
  "</>". The chosen tab takes the colour of the box below (the toolbar in Visual, the source field
  in Code); it no longer turns white on hover.
- **Settings controls unified.** All option groups in the settings (header display, logo size,
  frontend login redirect, scheduled backups) use the same segmented control as density and font
  size; the old radio-button lists and their styles are gone. "Block the site for search engines"
  is a toggle like the other switches, and rows with a toggle keep the spacing and dividers of the
  other settings rows ("Show branding in admin" no longer sticks to the line above), in all themes.
- **No fold arrow for sections without fields.** Dividers (and any other block without fields)
  show no collapse arrow in the page editor, since there is nothing to fold.
- **One look for all editors and the People module.** The main column of the page, news,
  event and person editors no longer wraps its parts in extra boxes: blocks and sections sit
  directly on the page, divided by a thin line; only the sidebar panels (save, settings, image)
  stay cards. Title fields have a white background and the same label style everywhere, sidebar
  fields are white instead of grey, and the event editor gets the "All events" text link in place
  of the Back button. The People list now uses the page-list layout (search field, filters,
  table), shows a portrait thumbnail (or initials) per person and small icon links for Edit,
  Trash and Restore. The person editor follows the writing view with an "All people" link,
  the name as title, open "More details", the photo in the sidebar and the full Visual / HTML
  editor (with the eraser icon to remove formatting) for the biography.
- **Page sections: always collapsible, no Compact mode.** The arrow in each section header now
  folds and unfolds the section in every view (it only worked in Compact mode before). The
  Compact button is replaced by an "Expand all" / "Collapse all" text link. All sections start
  open; the chosen state is remembered per page for the browser session (by section id, so it
  follows moved sections), and jumping to a collapsed section from the list opens it. Sections
  are inserted with a round "+" button that opens the same grouped block picker with icons as
  the visual editor (in dashboard colours, opening upwards near the window bottom, closed with
  Escape or a click outside). The section list column has a light background, and left accent
  lines (active section, toasts) are no longer rounded. The visual editor's picker now shows
  the person icon for Person and Team blocks instead of a plus. The section delete
  button is a white button with a red trash icon, set slightly apart from the move arrows. The
  Visual / HTML editor uses the normal border colour. In the sidebar of all editors, "View" is a
  plain text button and the trash action reads "Move to trash" (news: "Delete post") in red.

- **Settings → Menus moved to Menus & Footer.** The order list in the settings is gone (old
  `#settings/menus` links open the new tab). `save-menu-order` still works and reorders a managed
  menu in place. Page Settings → menu checkboxes show and change the managed menus, and a new
  page joins the managed menus its `"nav"` lists, as auto-discovery did. A copied language takes
  managed menu items along, with site paths moved to the new language prefix.
- **Core footer reads its link row and summary from data.** `includes/footer.php` renders the
  links through the `footer-links` menu (same Docs, GitHub, Privacy and Imprint links until it is
  edited) and the summary from `footer.json → summary` with the previous text as fallback.
  Header and footer links render `target`, `rel` (a new window always gets `noopener`) and item
  classes; absolute and root-relative links no longer get the relative base path prefixed.
- **Softer hover on the site.** Menu items (header, dropdown, mobile) fade colour and background
  in over 0.45 s and out over 0.6 s on an even curve (`--transition-soft`,
  `--transition-soft-out`) instead of a 0.2 s `transition: all`; the hover pill of the header
  menu stays fully round at any size. The light/dark toggle in the header uses the same round
  hover, accent tint, fade and focus ring; the mobile theme buttons the same fade.
  Text links in the content get a hover and focus state: the underline drops from `0.15em` to
  `0.3em` below the text (about 2-3 px at body size, scaling with the font size), alongside the
  colour change. No movement with `prefers-reduced-motion`.
- **Dark footer takes a hint of the accent colour.** In dark mode the footer background mixes 10 %
  of `--color-primary` into the dark background, and the accent line above it shows at 0.75
  opacity (before 0.15).
- **Starter generator takes all site languages.** `generateStarterSite($primaryLang, $languages,
  …)` in `admin/setup.php` takes the full list in language-switcher order (e.g.
  `['en', 'de', 'es']`) instead of one secondary language; the switcher follows the order of
  `$SITE_LANGUAGES`, independent of the primary language.
- **Pages fill at least the viewport.** `body` is a column of at least `100vh`/`100dvh` and the
  content grows, so the footer sits at the bottom of short pages instead of halfway up.
- **Lazy forms hold their place while they load.** Until the spam-protected form arrives, its
  container shows a skeleton built from the form's own layout (section, heading, rows or grid
  spans, field boxes, a disabled button with the real label), so the page has its final height
  from the start and nothing jumps. The skeleton has no `<form>`, no inputs, no field names and no
  endpoint, so bots still see nothing to fill in. JSON forms get it from their field list
  (`nibblyFormSkeletonSpec()`), the built-in contact form from its fixed layout, whichever
  `api/form.php` will serve. The container is `aria-busy` until the form is in, and the "could
  not be loaded" message follows the page language.
- **Informal address on the contact page and in form messages.** The German starter contact page
  and the German messages of `api/contact.php` and `api/form-submit.php` use "du" like the rest
  of the starter content; the Spanish contact form says "tu mensaje" / "Inténtalo".
- **The site scales evenly on large screens.** Up to a 1600 px viewport the root size stays at
  the browser default; above it, it grows with the viewport (`html { font-size: max(100%, 1vw) }`).
  Type, spacing, sizes and containers in `css/style.css` and `css/components.css` are now in rem
  (borders, hairlines, shadows and media queries stay in px), so a page at 1920 or 2560 px looks
  like the 1600 px layout, only larger. The container tokens are rem as well (`--container-max:
  90rem`, `--container-standard: 80rem`, `--container-narrow: 50rem`, `--header-height: 5rem`).
- **Wider content column.** `.content-inner` uses the new `--container-content: 60rem` (960 px
  at the default size, before 800 px); the contact section keeps `--container-narrow`.
- **The admin bar on the website matches the dashboard.** It takes the dashboard's topbar from
  Settings → Design: preset, light/dark mode (System follows the operating system), font, text
  size, density, base colour and sidebar colour overrides, and the dashboard's fluid size. It
  spans the full width like the topbar: it starts at the left edge with the topbar's inset and
  ends where the dashboard's content column ends (expanded or collapsed sidebar). Logo,
  site name and divider sit as in the dashboard, a single-colour logo takes the primary colour,
  "Visual editor" and "Save & exit" are the dashboard's primary button and the other controls
  its outlined buttons, with the same hover. The SEO popover is a dashboard card. The tokens
  are scoped to the bar, so the website around it is unchanged. The unused "always dark"
  admin-bar tokens are gone from `css/nibbly-admin-tokens.css`.
- **Bundled starter images.** A fresh installation no longer loads demo images from
  picsum.photos and team portraits from pravatar.cc. Nibbly ships 21 AI-generated origami images
  (folded off-white paper with a cobalt accent) as WebP under `assets/images/starter/`, about
  320 KB in total: homepage, About, Block types, News, the team grid and the four demo events.
  Setup labels them as AI-generated in `content/media-meta.json`, so the disclosure label
  (EU AI Act, Art. 50) shows wherever they appear.
- **Starter content reads more like a site.** The homepage image caption no longer asks to
  replace a placeholder, the Block types cards carry real titles (The First Fold, Pleats, Facets,
  The Crane), and the starter images have descriptive alt texts in English, German and Spanish.
  The Components page shows the demo events with their images.

- **Semantic colours derive entirely from Settings → Design.** Danger, warning and success
  each have one token family in `css/nibbly-admin-tokens.css` — fill, hover, `-subtle`
  background, `-border`, `-ring`, `-text` / `-text-strong` (readable on light and on dark
  surfaces), `--nb-text-on-*` for text on the fill, button gradient (`-btn`, `-btn-hover`) and
  glow shadow (`-shadow`, `-shadow-hover`) — all computed from `dangerColor`, `warningColor` and
  `successColor` (OKLCH, with a `color-mix()` tier for browsers without relative colour syntax).
  The only fixed values left are the three default base colours. Buttons, alerts, badges,
  status dots, the media library, the Assistant and the inline editor use these tokens instead
  of fixed reds, greens and ambers; text on a light custom colour (e.g. a yellow warning, a
  lifted dark-mode fill) switches to dark. With the glow switched off, danger and success
  buttons drop gradient and shadow in the dashboard, its live preview and the admin bar. The
  frontend admin bar also puts the saved semantic colours on `:root`, so dialogs opened from
  the page (media library, confirmations) match the dashboard; the live preview rebuilds the
  `@supports not` fallback block that the saved page renders.

### Removed

- **The old built-in contact and pricing forms.** `includes/contact-form.php`,
  `includes/pricing-contact-form.php`, `api/contact.php` and `api/smtp-config.example.php` are
  gone; every public form is a JSON form. A JSON-only page shows a form below its sections when it
  names one: `"form": "contact"` (new in the page schema; setup writes it for the contact pages).
  Pages are no longer given a form because of their slug (`contact`, `kontakt`, `contacto`):
  existing contact pages need `"form": "contact"` in their JSON. `api/form.php` serves JSON forms
  only and answers 404 for anything else. `.htaccess` and the dev router still block requests
  for a leftover `smtp-config.php`.

### Fixed

- **Dashboard traffic chart scaled its text with the panel.** The chart was a fixed 720 × 220
  drawing stretched to the panel width, so on wide screens dates, numbers, line and points grew to
  almost twice their size. It is now drawn at the panel's real width (and redrawn when that changes),
  so labels stay at 11 px. The y-axis numbers no longer touch the line, and bare ISO dates are shown
  in the admin language's short format ("26. Sept.").
- **"Auto-wrote 4 missing fields" on the first visit of the components page.** The starter
  statistics items now include the description field that `renderStats()` asks for, so a new site
  no longer writes it on the first admin visit. When such default fields are still added (custom
  templates), the toast is translated and plain ("Added 4 missing fields with their default text,
  so you can edit them."); file and keys go to the browser console.
- **AI image hint only when image generation works.** "Need a new image for this field?" with the
  AI Image Generator button appeared beside image fields even without a usable image service,
  because its `display: flex` overrode `hidden`. The hint now shows only while AI is on and image
  generation is set up, in the news editor as well as on pages, and follows changes in the AI settings.
- **New people profiles could not be saved without a sort order.** The order field of a new
  profile showed empty instead of 0, and the server refused the empty value; an empty field
  now counts as 0.
- **People list row actions** (Edit, Trash, Restore) now appear on hover and keyboard focus,
  as in the page list.
- **Deleting a news post from the editor** sent the wrong field and never worked; it now moves
  the post to the trash.

- **Review of the People module.** Opening the page editor no longer fails when the writing
  view script is missing; only profiles in Trash can be restored; `content/people.json` is no
  longer tracked by Git; the content schema knows the Person and Team blocks; the new People,
  Menus and writing-view texts are translated into all nine admin languages.
- **Dropdowns on phones.** A dropdown list wider than its button (for example the people
  status filter) is shifted left so it stays inside the window.

- **Saving a starter news post no longer duplicates it.** The starter posts carried a language
  suffix also in the primary language and an id without the date, so the news API did not
  recognise the file and saved a second copy. They now follow the API's ids: date-slug, plus
  `-lang` for other languages.
- **The AI notice no longer contradicts itself.** Its title follows the same state as its text:
  "AI is switched off" (module off), "AI is not configured" (no provider) or "AI is disabled"
  (provider set, AI switched off). A missing provider is checked first, so the notice no longer
  claims a provider is configured when none is.
- **Pop pills sit centred.** The pill labels of the Pop preset (section titles, legends, stat
  labels) use a line height of `1.4rem` instead of `1.5rem`, so the capitals sit in the middle.
- **Pop status tiles match their strip.** The dashboard status strip in the Pop preset is a light
  card like the other sections (surface, subtle border, soft shadow); its tiles sit on the grouped
  surface used inside Pop cards, with a 27 px radius to match the strip, and their value is
  indented to line up with the text of the label pill.
- **Pop pills never wrap.** The stat-card and status-tile labels no longer break onto a second
  line in a squarer box: like every other Pop pill they stay on one line, fully round, and end in
  an ellipsis when the label does not fit (longer words in other languages). A truncated pill
  shows its full text as a tooltip; it disappears again once the pill has room.
- **Preset cards rounded like the mode choices.** The design preset cards in Settings → Design use
  the control radius (`--nb-radius-md`) like the light/dark/system choices below them instead of
  the large card radius; their preview takes a matching inner radius.
- **Pop settings navigation.** The group titles (Website, Funktionen, …) take the stronger primary
  tint (`--nb-primary-muted`), so they read apart from the active item, and the items are inset
  so their pill stays within the width of the group title.
- **Shorter statistic labels.** The dashboard stat cards read "Views (30 days)", "Visitors
  (12 months)", "Visits (all years)" and so on instead of "Views in the last 30 days", in all nine
  admin languages, so they fit their pill; the range labels behind them (`range_label_days`,
  `range_label_months`, `range_label_years`) are short as well, and the seven languages that
  still showed English here are translated.
- **Site logo on secondary-language pages.** The default logo is inlined as SVG so it takes the
  accent colour in light and dark mode; on pages under `/{lang}/` its `../` path was not found
  and it fell back to an `<img>`, which stayed black and disappeared in dark mode.
  `nibblyIconOrImg()` resolves page-relative paths from the project root (staying inside it),
  and drops an inlined file's own `:root` styles, which applied to the whole page.
- **The form editor kept field hints.** Saving a form in Settings → Forms no longer drops the
  `help` text of its fields.
- **Visitor-facing core strings follow the page language.** The skip link, the "form requires
  JavaScript" notice, the timeline's "upcoming" badge and the news dates (list and post) were
  English on every page; they now come from `includes/public-strings.php` in the page language
  (English, German, Spanish; English for other languages). German news dates read
  "23. Oktober 2026", like the event dates.
- **Starter Components page translated.** The events heading and its empty-state text are part
  of the page content (`events.heading`, `events.empty`) in English, German and Spanish instead of
  an English template default; the German timeline heading reads "Zeitleiste".
- **Event card icons sit on the first line.** The calendar and location icons are top-aligned,
  so a date or place that wraps keeps its icon next to the first line.
- **Admin bar on phones in edit mode.** Undo, redo, cancel and the save buttons wrap onto
  their own lines instead of running off the screen.
- **Card descriptions in the starter content.** The demo cards on the homepage and the Block
  types page stored their text under `description`, which the card block does not read, so it
  never appeared; it is now stored under `content`.
- **Warning texts share one colour.** The remote-backup beta note used the warning fill colour
  with `!important` while the media library's server-limit note used `--nb-warning-text`; both
  now use `--nb-warning-text`. The danger button's shadow and the pop preset's stat-tile numbers
  no longer fall back to fixed reds or to the fill colour as text colour.

## [2.4.3] — 2026-10-24

### Added

- **Web versions for large images.** An uploaded JPEG, PNG or WebP that is bigger than a page
  needs is re-encoded once on upload: scaled to the configured longest side (2000 px by default)
  and saved as WebP under the chosen name; pages embed that version. The file as uploaded moves to
  `assets/images-originals/` and shows in the media library as an "Original" badge; the badge opens
  a dialog with size, dimensions and path, a preview, "copy path" and the download, the download
  action hands out the original too, and it follows rename, move, trash, restore and permanent
  deletion. Small
  files stay as they are; GIF and SVG are never converted. Library images above 2 MB without an
  original carry a "large" badge.
- **Media settings** (Settings → Modules → Media library, `media` in `content/settings.json`):
  upload limit for images (`maxUploadMb`, default 20 instead of the former fixed 5 MB), web
  versions on or off (`webVersion`), longest side (`webMaxSide`) and WebP quality (`webQuality`).
- **The server's upload limit is visible.** The media library shows the limit that applies
  (Nibbly's, or PHP's `upload_max_filesize` / `post_max_size` when lower) next to the formats
  hint, checks files before sending and names the server limit when a file is above it; the API
  answers oversized requests with that limit instead of "Upload error" or "Unknown action". The
  system status lists the PHP limits, the image limit, the web-version state and `memory_limit`;
  `.htaccess` carries a commented example for raising the PHP limits.

### Changed

- **Media library grid** uses the icon manager's rhythm: 220 px columns that fill the row,
  one-pixel card frames, 140 px thumbnails, name and badge on one line.
- **Icon manager** shows the icon set's site-relative path (`content/settings/iconset.json`)
  instead of the server's absolute path.
- **Media library controls follow the design settings.** The type, library/trash and view
  toggles are drawn like the dashboard's segmented control (sunken tray, raised chosen option,
  round in Pop, crosshair in Console) on the toolbar's control height; the Upload and Image
  generator buttons take the button radius, glow and hover colours and share one height with the
  upload-type select.

## [2.4.2] — 2026-10-23

### Added

- **Pop theme** (Settings → Design, `theme.preset: pop`), the sixth preset: a deep slate
  sidebar and topbar drawn from the base hue as a vertical gradient, a light stage with
  rounded white cards and soft shadows, legends, panel titles, stat and status labels in
  pill-shaped chips (stat tiles take turns through base, danger, warning, success and accent),
  round navigation with a glowing active pill, round colour swatches and tinted table heads.
  Picking the card brings Atkinson Hyperlegible Next, 24 px button radius, glow and its own
  four-colour palette; every field stays free to change.
  Light and dark variants; the dark one lifts the colours and darkens the pill text.
- **Text size** (Settings → Design, `theme.fontSize`: small, default, large). Scales the
  dashboard's type steps only; spacing, controls and the sidebar keep their size, so the
  relation between text and elements stays as it is.
- **Three new local fonts**: IBM Plex Sans, Atkinson Hyperlegible Next and Public Sans
  (variable, latin and latin-ext, SIL Open Font License, shipped in `admin/fonts/`). Each
  theme brings its own: Soft Inter, Classic Public Sans, Paper Atkinson Hyperlegible, Studio
  IBM Plex Sans, Console Geist Mono, Pop Atkinson Hyperlegible. The text size steps also scale
  the dashboard menu, the topbar and the settings sub-navigation.

### Fixed

- The breadcrumb in the topbar took the stage's muted text colour and was hard to read on
  the dark topbars of Classic and Pop; it now uses the topbar's own muted colour.
- The collapsible boxes in the AI agent settings keep their bottom padding when open, and the
  hover surface of their heading stays inside the rounded frame.

### Removed

- The Geist sans font. It was hardly distinguishable from Inter; a stored `geist` setting
  reads as IBM Plex Sans. Geist Mono stays for the Console theme.

## [2.4.1] — 2026-10-23

### Changed

- **Hover on primary buttons brightens briefly, then settles.** The fill colour lifts
  (lighter, a touch more saturated, derived in OKLCH from the effective primary colour) and eases
  to a calmer hover tone; leaving returns the rest colour; pressing answers at once. Secondary
  buttons, the floating AI button and the button preview share the same timing through tokens;
  the dashboard menu and the settings sub-navigation brighten monochrome, not in the accent,
  and keep their own text colour (white in Classic). Tokens (`--nb-hover-lift`, `--nb-hover-settle`,
  `--nb-hover-tint`, `--nb-duration-hover-in/out`, `--nb-ease-overshoot`); active menu items,
  disabled and loading buttons are left alone, and reduced-motion settings skip the overshoot.

### Fixed

- **"Glow" off is honoured everywhere.** With the glow disabled, real primary buttons (`.btn-primary`,
  `.nb-btn--primary`, the inline editor's buttons) lose their sheen, shadows and text shadow in every
  state, as the preview already did; keyboard focus rings stay. The glow itself is now a sheen
  over the button colour, so the hover colour animation works with and without it.

- Clicking an image in the visual editor opens the media library with that image selected
  (also the image field of the group dialog and the news cover), on the page that holds it and
  scrolled into view. Before, the library opened without a selection.
- Editable links keep their own display in the visual editor. The editor set every editable
  field to `display: inline`, so button links lost their width and top margin and slid over
  the text above them.
- The sidebar's collapse button shows the panel symbol that has become the convention for
  toggling navigation bars, without rotating when collapsed, and sits apart from the
  navigation under a divider in the sidebar's line style.
- The agent status in the AI settings no longer disappears for a moment when the dashboard
  overview fills the form before the full AI settings arrive.
- **Visits are counted even when a site's `includes/header.php` lacks the tracking call.**
  The router schedules the count as a fallback at the end of the request; whichever runs first
  counts, so nothing is counted twice. Sites with an older or customised header file showed
  "no page views yet" although the storage worked. Error pages (404) no longer count as views.

## [2.4.0] — 2026-10-20

### Added

- **Five dashboard themes instead of one look.** Settings → Design offers Soft (the
  default, measured after the shadcn/ui dashboard blocks), Classic (WordPress-like
  chrome), Paper (white with hairlines), Studio (monochrome after the Vercel dashboard
  and Geist: black buttons, the base colour as accent only) and the new **Console**
  (ops-console look: Geist Mono, caps with tracking, square corners, dashed group
  dividers, a crosshair on selected elements). Every theme has a light and a dark
  variant. Picking a theme card also sets its font, button radius and glow, and
  Console its palette; every field stays free to change afterwards
  (`theme.preset`, `theme.font` now also `geist-mono`).
- **One base colour.** Primary colour, tints, hover states and the shell derive from
  `theme.primaryColor` in OKLCH; "Erweitert" holds the accent, the sidebar colours and
  now the **danger, notice and success colours** (`theme.dangerColor`,
  `theme.warningColor`, `theme.successColor`, empty = default; success follows the base
  colour). Light base colours such as orange are no longer darkened on save: the
  stylesheet puts dark text on light primaries instead.
- **Density and fonts.** "Dichte" (`theme.density`: auto, compact, comfortable) scales
  spacing and control heights; the root font size follows the viewport. Fonts are local:
  System, Geist, Inter and Geist Mono from `admin/fonts/`, no external request.
- **Collapsible sidebar.** A button at the sidebar's foot shrinks it to its icons
  (tooltips from the labels, badges in the corner); the choice is remembered per browser.
- **Several bypass links for maintenance mode.** Settings → Access holds any number of
  URL parameter / key pairs (`access.maintenance.bypassLinks`), shows each finished link,
  and removes a link with its bin; hand different links to different people and revoke
  them one by one.
- Breadcrumb in the topbar instead of a repeated page title; settings forms as
  label-left tables on wide panels; a sticky save bar at the foot of every settings form;
  shared date formatting and empty-row rendering in the lists.

### Changed

- Admin, Copilot and image manager stylesheets read one token set
  (`css/nibbly-admin-tokens.css`): spacing, type scale, control heights, radii and the
  divider style (`--nb-divider-style`, dashed in Console). Custom selects (`css/nb-select.css`)
  take the same control height and type as the text inputs beside them; icon buttons,
  path fields and dropdowns in one row share one height.
- The AI settings, access, e-mail (SMTP in two columns), backup, system status, icon
  manager and forms pages were laid out on consistent grids: the enable switch sits level
  with its row, the four limit fields take equal columns, the budget bar and the image
  service select take half the width, the maintenance fields sit on a four-column grid.
- The contrast feedback under a colour field reports the contrast to the text the
  stylesheet will use (white or dark), not only to white.

### Fixed

- Direct loads of `#news` and `#events` no longer show empty lists (initial route deferred
  past the script's declarations).
- Status chips and highlighted cards lost their left accent line; the assistant card on
  the home tab gets its divider in visual order; hints sit 8px below their field in every
  layout; date and time fields in the event editor keep their full width.

## [2.3.2] — 2026-10-17

### Added

- **The AI agent also chats in the dashboard.** The "Assistant" card on the home tab now
  holds the same chat as the website (Agent | Classic switch, attachments, review cards)
  instead of a separate classic form; on every other tab it is the floating bubble as
  before. With "Offer the classic mode in the chat" off, the card shows the agent alone
  and says so; without the agent it shows the classic chat, labelled "Classic". The chat
  stays open as the panel when a card sends you to a settings page. The mode is remembered
  apart for the website and the dashboard (the dashboard's own actions, such as the theme
  or the language, are the classic assistant's). `NibblyAiCopilot.embed(host)` puts the chat
  into a container; `registerAgent()` no longer refuses the dashboard.
- **Animated feedback while the AI works:** a ring spinner in the image jobs panel while
  jobs are queued or running, a "thinking" bubble in the classic chat of the card, and a ring
  in the running indicator.
- **Image models of Kie.ai, fal.ai and Comet API reduced to five:** Nano Banana Pro,
  Nano Banana 2.1, GPT Image 2.5 Flare, GPT Image 2.5 Sunburst and Seedream 5.0 Pro
  (the live model lists still add what the services report). Parameters, ids and reference
  image support come from the providers' documentation and schemas (checked 2026-10-17;
  Comet's Seedream and a few parameters are marked unverified). The Kie.ai adapter is now driven
  by the registry (`includes/ai/image-services.json`) like the others; Comet routes by model
  (Gemini route for Nano Banana, OpenAI images route for GPT Image 2.5, an asynchronous route for
  Seedream). Prices by resolution of the Kie.ai models and of fal.ai's Nano Banana Pro are
  in the registry with source and date.
- Option "Offer the classic mode in the chat" (Settings → AI Settings → AI agent,
  `agent.classicMode`, on by default). Off, the chat shows the agent only, without
  the mode switch.
- Messages page: a notice appears when no enabled form stores messages locally
  ("Store locally" off everywhere) or when no form is enabled at all, with a button
  to the form settings.

### Changed

- The former Kie.ai image models lead to their successors: `gpt-image-2` becomes
  `gpt-image-2-5-flare`, `nano-banana-2` becomes `nano-banana-2-1`; Seedream is unchanged.
  Saved settings keep working through these aliases.
- fal.ai and Comet no longer list their earlier presets (Nano Banana 2, FLUX.1 schnell, Gemini 3.1
  Flash Image); any model ID can still be typed and is sent with the service's defaults.

### Fixed

- **The image tool no longer disappears** when an image service other than "Same as chat provider"
  is chosen and cannot work yet (no key, no model): the tab stays and says what is missing.

## [2.3.1] — 2026-10-17

### Added

- **An image service of its own, apart from the chat provider.** The AI settings
  have a new section "Images". The agent, the assistant and the image generator
  now take images from the service chosen there: "Same as chat provider" (as
  before), OpenAI, OpenRouter, Kie.ai, **fal.ai**, **Comet API** or a custom
  OpenAI-compatible service (base URL, model, size parameter, authentication,
  optional extra parameters). With Anthropic as chat provider, which has no
  image API, the agent can now create images through any of them. Each service has
  its own API key in `content/ai-secrets.json` (`imageServices.<id>.apiKey`); a
  service of OpenAI, OpenRouter or Kie.ai without an own key uses the chat key of the
  same provider, but only when that chat provider talks to the service's own host (a key for
  Groq, Mistral or a local gateway is never sent to api.openai.com). Keys are masked in the form and can be removed with the x button
  (`ai-clear-secret`, target `image:<id>`). Adapters (`includes/ai/image-services.php`)
  map one input (prompt, count, aspect ratio or size, scale, format, reference
  images) to each provider's parameters and run its queue or synchronous call; the
  registry `includes/ai/image-services.json` describes services and models and
  marks parameters that were not checked against the provider's documentation
  (`verified: false`, shown in the settings). Existing OpenAI, OpenRouter and Kie.ai
  paths, image jobs, the request ledger and resume are unchanged.
- **Prices per image model.** `pricing.imageModels` holds a price per image for a
  service and model (USD or EUR); the registry can carry one with source and date.
  Without either, the flat price per image (`pricing.imageCentsPerRequest`) applies as
  the default price; with that at 0 too the price is "not on file": the request counts
  against the daily limit but not the budget, and is tallied as
  `unpricedImageRequests`. Ledger entries record service, model and price basis.
- The agent can ask for the aspect ratios 4:3, 3:4 and 9:16 as well.
- **Reference images in the agent's `generate_image`.** The new parameter `references`
  (up to three) takes a `mediaRef` of the run or a `libraryPath` from `list_media`, to
  build on existing pictures (a style, a product photo). Wrong references fail the tool
  call at once; an image service without reference support (a fal.ai model without an
  edit endpoint, a custom service without it) says so. A picture made from references is
  labelled "AI-modified", one made from the description alone "AI-generated".
- **Prices by resolution and quality.** A price for an image model can carry tables by
  resolution step (`byResolution`: 1K, 2K, 4K) and by quality (`byQuality`: low, medium,
  high) next to the price for any image, in the settings (under the image price, "Prices
  by resolution and quality") and in the registry. A request uses the price of its
  resolution, then of its quality, then the price for any image, then the default price per
  image. Ledger entries record which one applied (`priceBasis.basis`), and the cost estimate
  of the image generator follows the chosen resolution and quality.
- **Live model lists for fal.ai and Comet API.** The model field suggests the models the
  service lists itself (`ai-image-models`, admin only): fal.ai's public model search
  (`text-to-image`, active) and Comet's public catalog (`model_type` image), fetched through
  the server, cached for a day in `content/ai-image-models-cache.json`, served stale when the
  service does not answer. Any model ID can still be typed.

### Changed

- Result images that a provider returns as an address are now downloaded through the
  hardened fetch used for web reading (public addresses only, pinned DNS, size and
  type limits, redirects checked; ports 80, 443, 8080 and 8443); only a provider that the administrator explicitly
  allowed as local is contacted directly. The agent's image tool is offered when the
  image service is usable (it needs a key), not when the chat provider has images.
- The copilot context reports `ai.imageUsable`; the assistant offers image drafts
  by the image service, not by the chat key.

- **Safety check for the AI agent, enforced on the server.** What a change set
  would do to the site is judged on the replayed content, not on the tool
  arguments or the model's words, in `includes/ai/agent/safety.php`: removing,
  hiding or emptying a large share of a page (or more than a handful of parts in
  one package, summed over all operations), losing most of a page's text,
  creating or touching many pages, news posts or events, and changing menus of
  many pages are stopped (`block`) or need an extra confirmation (`caution`). New
  text is checked for scams, phishing and requests for passwords or payment
  details, malware and script injection, hate, adult and illegal content, short
  or deceptive links, text aimed at an AI, and swapped contact or bank details.
  The check runs when an operation is staged, when the package is validated and
  again when it is applied, so a tampered change set cannot get through. `block`
  cannot be overridden, not even by administrators; `caution` is shown in the
  review and the package is applied only with a second confirmation
  (`confirmRisk`). The word lists cover the nine admin languages
  (`includes/ai/agent/safety-patterns.php`).
- **Harmful requests are refused before the model is asked** ("delete everything
  on the home page", building phishing or malware pages, hate): in the agent (start
  and replies) and in the assistant chat. The answer explains why and what to do
  instead (name a few specific sections). Refusals are audited by category only.
- **Nibbly map** (`includes/ai/nibbly-map.php`): one maintained table from a
  function or setting to dashboard area, settings tab, deep link and name in all
  admin languages. The assistants use it as knowledge and build links from it;
  a test fails when the dashboard has an area or tab the map does not know.
- **Concrete help when something cannot be done.** The dashboard assistant has a
  new tool `show_location`, and when it cannot or may not do a request (no tool
  calling, a value it could not use, an editor asking for an administrator
  setting, a switched-off module) the server adds a card with the exact place
  (for example Settings › Language › Admin Language) and a link that opens in a
  new tab. The agent has a new tool `find_in_dashboard` and shows the same cards
  with its answer.
- **Models, reasoning effort and costs in the AI settings.**
  - New installations start with provider-dependent models: OpenAI `gpt-6.1-sol`
    (chat/agent) and `gpt-6-luna` (text/SEO), Anthropic `claude-sonnet-5-5` and
    `claude-haiku-5-5`. Models and effort are remembered per provider and restored
    when the provider is switched back. A custom OpenAI-compatible endpoint gets no
    preset; OpenRouter and Kie.ai keep theirs.
  - "Reasoning effort" per purpose (chat/agent and text/SEO): Recommended, Low,
    Medium, High. "Recommended" is medium for chat/agent and low for text/SEO and is
    always sent explicitly. A central registry (`includes/ai/model-capabilities.json`)
    decides per provider, host and model whether a level exists and which API
    parameter carries it (`reasoning.effort` on the Responses API, `reasoning_effort`
    on Chat Completions, `output_config.effort` at Anthropic). Unknown models and
    custom endpoints get no parameter, and the settings say so. Unsupported levels
    are reset to "Recommended" and refused on the server. `temperature` is left out
    for the models that reject it. Thinking counts toward the output limit, so calls
    with an effort level get extra output headroom (inside the configured limit).
  - Costs per provider and model instead of one global pair: a central price catalog
    (`includes/ai/pricing-catalog.json`, USD per 1M tokens, source and date) with
    context tiers (OpenAI above 272,000 input tokens, Haiku 5.5 above 100,000), cache
    reads and writes, own prices in USD or EUR for other models and an exchange rate
    shown with its date (own rate possible). A model without a price is shown as
    "Price not on file", is never counted as 0 or with another model's price, and is
    tallied apart in the usage figures. Costs are kept with four decimals of a cent and
    rounded only for display. Cached and reasoning tokens are read from the provider
    reports without double counting; there is no surcharge for the effort level.
    Every settled request stores the model and the price basis it was priced with.
  - After saving a powerful chat model (Sol, Sonnet) the dashboard asks once whether
    the AI agent should be enabled.
- API keys: a saved key is shown by a masked placeholder and a hint, never as a value;
  a small x with confirmation removes it at once (`ai-clear-secret`). The same for the
  Brave Search and Pexels keys. Mask characters are never saved as a key.

### Changed

- The AI settings: the "Models" section has two columns (Chat/Agent, Text/SEO); the
  organization field is labelled "OpenAI organization ID (optional)" with an explanation
  and only shown for providers that take it; the checkboxes for removing keys are gone.
- The collapsible groups of the AI agent settings look like the other cards of the
  dashboard (smaller summary, +/- marker, separator).
- Existing installations keep their models and credentials. They keep their request
  behavior (no reasoning parameter is sent until a level is chosen), and the former
  global input/output price pair carries over as marked estimates for the models in use.
  See UPGRADING.md.

- **Safety check for the classic Copilot.** Suggestions (including translations) and
  content drafts are judged with the same word lists as the agent: harmful text
  (scams, phishing, malware, hate, adult or illegal content) is dropped before
  anything is signed or shown, and the person is told why; odd text (asks for
  passwords or payment details, short or deceptive links, text aimed at an AI)
  stays signed but carries a visible safety note. Dropped suggestions are audited
  by category only.

### Fixed

- The agent question after saving AI settings is now asked whenever a key is newly
  added for a powerful model, not only once per model in the browser.
- The assistant button in the dashboard appears right after the first key is saved
  (script and styles are loaded then) and disappears when the key is removed,
  instead of needing a page reload.
- Dropdown lists (`nb-select`, also the mobile settings navigation and the editor)
  squeezed their rows and cut off the text when the list was higher than the room
  below the field; the rows now keep their height and the list scrolls. A browser
  check (`tests/dropdown-check.js`) opens every dropdown of the dashboard at four
  window sizes and fails on squeezed rows.
- Form field cards in Settings → Forms: the delete button sits in the corner of its
  card level with the first input, and the "Required" checkbox is a normal box at the
  left of its cell instead of a stretched, centered control.

- "Set the system language to English/German" failed when the model sent a
  language name ("English", "Englisch", "Français") instead of the code, and the
  assistant then only pointed at "the settings". Language names in any admin
  language, theme words ("dunkel", "hell", "auto") and the synonyms "system
  language" and "interface language" are understood now.

## [2.3.0] — 2026-10-16

### Added

- **AI agent in the frontend Copilot (off by default).** An optional agent mode
  works through a request with a fixed set of tools, stages all changes in a
  change set and presents it for review: before/after per operation, images with
  credit and AI badge, sources with warnings, validation and render checks, a
  preview on the real page (owner only), one confirmed click to apply, a backup
  and journal for every apply, undo, and a separate publish step. New news,
  events and pages stay hidden or private until published. A chat "yes" never
  applies anything.
- Page structure is learned from the rendered template (capability map with a
  cache) plus optional restricting overrides in `content/ai-schema/`.
- Web research with the Brave Search API: the server fetches pages through the
  new safe fetch, extracts text, and a separate tool-less model call returns
  only validated facts; the agent never sees a web page. Sources are kept with
  the change set and can be appended to news posts.
- `read_url`: the agent can read web addresses the user writes in the chat, with
  or without a Brave key. Only addresses typed by the user are accepted; the
  same protections as for search results apply.
- Images for the agent: upload by button or drag and drop (re-encoded without
  metadata), Pexels stock photos with credit, generated images with the AI
  label. Images stay in a staging folder until a package that uses them is
  applied.
- Settings in Dashboard → Settings → AI Settings → "AI agent": enable, limits
  per run, what editors may do, Brave and Pexels keys (masked, kept when empty),
  media folder, credits and sources in news, clearing the scan cache. System
  status shows what the agent needs (tool calling, GD and WebP, keys, storage).
- Texts for the agent and the search engine check in all nine admin languages.
- **Search engine check in the system status.** A staging site is blocked for
  search engines on purpose, and the block is easily forgotten at go-live. The
  new panel "Search engines" next to the security check reads what the live
  site really delivers (`robots.txt`, robots meta tag and `X-Robots-Tag` of the
  home page, `sitemap.xml`) and compares it with the SEO settings: a site-wide
  block, a static `robots.txt` that replaces Nibbly's, a sitemap or `siteUrl`
  on another domain or `http://`, a redirect to another domain, maintenance
  mode and single `noindex` pages. A banner on the dashboard shows whenever the
  live site blocks search engines, with a one-click "Allow indexing" and the
  fix for each finding. Nothing is changed automatically; local hosts are not
  checked. The check runs in the background at most once an hour while
  something is wrong (12 hours when clean) and on demand.
- Settings → Branding → Search engines: switches for the site-wide block
  (`seo.noindexSite`) and the public website address (`seo.siteUrl`), which had
  no interface before.
- Dashboard assistant: it can offer actions as cards the person confirms: open a
  dashboard area or settings tab, and (administrators only) change the dashboard
  theme (light/dark/system), main and accent colour and language. The model only
  picks from a fixed catalogue (`includes/ai/dashboard-actions.php`), the server
  validates every call against the role, and the dashboard performs the change
  through its own settings form, so contrast rules, rights and CSRF still apply.
  Needs a provider with tool calling; the frontend assistant is unchanged.
- Agent: administrators can have a page shown in a menu or taken out again
  (`stage_set_page_menus`, e.g. "put the page into the main menu"). Only
  administrators get the tool; the menus must exist in `content/menus.json`, and the
  review lists what changes. A private page in the main menu is flagged.

### Changed

- `seo.noindexSite` now blocks the whole site consistently: besides `Disallow: /`
  in `robots.txt` it sets `noindex, nofollow` in the robots meta tag and in an
  `X-Robots-Tag` header, empties `sitemap.xml` and leaves the sitemap line out of
  `robots.txt`. Before, only `robots.txt` was affected and the pages stayed
  indexable.
- The HTTP requests of the security check identify as a bot (`Nibbly-Security-Check-Bot`),
  so the statistics do not count them as visitors.
- AI limits are guides: a request that starts below a daily request limit or the
  monthly budget may finish, and a request of an agent run already under way
  (second turn on, reading steps) may use up to 10 % more before it is stopped.
  The first request of a run, standalone requests and the image limit stay strict.
- Warning bars appear in the dashboard, the AI settings and the assistant when a
  limit (monthly budget, daily requests, text or image requests) is 80 % used or
  reached; admins can raise the limits from there.
- Default limits fit the agent: 64,000 input tokens, 16,000 output tokens, 300
  requests and 250 text requests per day. Saved values are not changed.
- Newer OpenAI models: `max_completion_tokens` is sent to api.openai.com, and a
  provider that rejects `max_tokens`, `max_completion_tokens` or a custom
  `temperature` is asked again without it; the finding is remembered per model.
- Agent review: changes are named in plain words ("Change “Text” in section 14
  (text): “Loslegen”" instead of `sections.14.content`), in the admin language. The
  apply dialog and the note after applying say that changes to existing content are
  live at once and only new pages, posts, events, sections and list items stay
  hidden until published (it used to say this for every package).
- Agent review: a package of up to four changes shows its before and after right
  away; block ends in rich text no longer run together.
- Agent preview: it opens in the same tab and the bar (in the admin language) has two
  plain links back to the page the assistant was on: "Back to the assistant" and
  "Apply changes", which opens the assistant's own confirmation there. The preview
  itself writes nothing and needs no second tab or cross-tab message.
- Agent: the summary of a prepared package is also written into the chat, so the
  history keeps it. A new tab finds the open package again (only the run id is kept
  in local storage, for 48 hours).
- The agent talks to api.openai.com through the Responses API (`/v1/responses`):
  reasoning models cannot combine function tools with reasoning on
  chat/completions. Reasoning comes back encrypted (`store: false`, nothing is kept
  at OpenAI) and goes into the next turn. Other OpenAI-compatible hosts keep
  chat/completions and switch to `/responses` for a model whose request was refused
  with "use /v1/responses" (remembered per model).
- The AI settings load the provider's model list for the model fields, keep the
  save bar in view and fold the rarely used agent groups; long model lists in
  the dropdown stay readable.
- AI API keys (provider, Brave Search, Pexels) are stored in `content/ai-secrets.json`
  (owner-only, in `.gitignore`) instead of `content/ai-settings.json`, which can now be
  committed. Keys that an older version left in the settings file move there when an
  administrator next opens the dashboard or the AI settings. Code reads the settings
  through `nibblyAiReadStoredSettings()` (`includes/ai/settings-store.php`).
- `nibblyNetSafeFetch()` (`includes/ai/agent/net.php`) is now the only way to
  fetch external URLs: public addresses only (IPv4 and IPv6 ranges), DNS pinning,
  manual redirects, size and content-type limits. Existing external fetches use it.
- Generated images get the AI label automatically; events are written through
  the locked JSON update; a file-based rate limiter backs the agent's limits.
- Saving the AI settings keeps the `agent`, `research` and `stock` sections when
  a caller does not send them.

### Fixed

- Dashboard → Pages: language versions with translated URL paths (de `leistungen`,
  en `services`, linked in `$PAGE_MAPPING`) are one page again, aliases of one page
  give one row, and "Edit" instead of "Create" is shown. Every language version
  carries its own slug (`languages[lang].slug`), used by editor links, the view link,
  the language select, duplicate, trash and the SEO badges. A missing translation is
  created under the path the mapping intends (`targetSlugs`). Pages with identical
  slugs are grouped as before; existing files and public URLs are untouched.
- Saving settings: an old invalid path (favicon, logos, Open Graph image, site URL)
  no longer blocks saving other settings such as colours and radius; only changed
  values are validated.
- Agent: a run that finished while the page was closed or the session had expired
  (answer or prepared package) shows its answer in the chat again after the next
  login or reload, and the chat history saves it.
- Agent: the heading that opens a new page is its title (h1), not an h2.
- The "Skip to main content" link of the website and of the dashboard is moved fully
  off screen until it is focused; before, its shadow showed at the top left.

### Security

- External links written by the agent must come from the user or from a fetched
  source of the run, also inside rich text.
- The status of a foreign change set is no longer revealed by `ai-agent-revalidate`.
- Added `agent-security-smoke.py`, `agent-api-smoke.js` and a Chromium check
  (`tests/agent-browser-check.py`, also run in CI).

## [2.2.0] — 2026-09-27

### Security

- Reject uploads whose filename extension is not an allowed media type in
  `upload-image` and `upload-audio`, matching `upload-media`. These handlers
  previously trusted only the detected MIME type, which a polyglot file can
  forge (valid image/audio magic bytes plus a `.php` name), letting an
  authenticated editor write an executable script into the web-served
  `assets/` tree. As defense in depth, `assets/.htaccess` and `router.php`
  now refuse to execute code files (`.php`, `.phtml`, `.phar`, `.cgi`, …) from
  `assets/`.
- Sanitise uploaded SVG files (`includes/svg-sanitizer.php`): remove
  `<script>`, `<foreignObject>`, event-handler attributes, `javascript:` links
  and `url(javascript:/data:)` in paint/style, and refuse SVGs with an inline
  DTD (XXE and entity expansion). SVG is served inline as `image/svg+xml`, so
  an unsanitised upload was a stored cross-site-scripting vector.
- Block dangerous URL schemes (`javascript:`, `data:`, `vbscript:`, …) in link
  targets stored in page content. `editableLink()` and the gallery and event
  card renderers output the target through a shared allowlist
  (`nibblySanitizeHref()`); safe `http(s)`, `mailto`, `tel`, relative and
  anchor links are unchanged.
- Strip control characters from the SMTP `EHLO` hostname so a spoofed
  `SERVER_NAME` cannot inject SMTP commands.
- Extend `tests/security-smoke.php` with SVG-sanitiser and link-allowlist
  checks, and add `tests/upload-security-smoke.py` (polyglot rejection, SVG
  sanitisation, real media still accepted).

### Removed

- Remove the point-in-time audit records `SYSTEM-REVIEW.md` and
  `SYSTEM-IMPLEMENTATION.md` and the redundant `llms-full.txt` (its content is
  covered by `architecture.md` and `AI-AGENT-GUIDE.md`; `llms.txt` remains).
  Updated the backup manifest and `llms.txt` accordingly.

### Added

- Add a security self-check to System status (administrators only). It creates
  short-lived probe files with random names in `content/` (`.json`), `backups/`
  (`.zip`) and the existing media trash folders, requests them through the
  site's own public address and evaluates only the HTTP status. A public control
  file must be reachable, so a wrong address cannot pass as protected. An nginx
  proxy that serves static files itself (HestiaCP, or Plesk with "Serve static
  files directly by nginx") bypasses `.htaccess` and exposes password hashes,
  the SMTP password, form submissions and backups. A public `content/` or
  `backups/` shows a warning banner on every dashboard page; public media trash
  folders alone are a warning in System status. Both list the affected folders
  with ready-to-copy nginx rules and HestiaCP/Plesk instructions. The check runs in
  the background after the dashboard loads (short timeouts, session lock
  released, probe files always removed), caches its result per address in
  `content/security-check.json` (12 hours when protected, 10 minutes when
  exposed) and can be repeated with "Check now". Local and intranet addresses
  are checked only on request; the PHP development server is skipped.
- Report further security findings in the same panel: dashboard use without
  HTTPS, plain `http://` without a redirect to `https://`, HTTPS not recognised
  by PHP (session cookie without `Secure`), a reverse proxy that hides visitor
  IP addresses (login lockout, form rate limits and statistics then treat all
  visitors as one), `display_errors` on public pages, the development login on
  public servers and PHP branches without upstream security support. The
  System status menu item shows the number of warnings.
- Add `tests/security-check-smoke.py`: an nginx-like static-file proxy in front
  of the development server or, with `--apache`, Apache/PHP-FPM with the real
  `.htaccess` (also run in the Apache CI job), with and without the documented
  rules, plus self-signed TLS, HTTP redirect, cleanup, cache and API checks.

### Changed

- Documented nginx rules for Nibbly's internal folders (`content/`, `backups/`,
  `cli/`, `tests/` and the media trash folders) for HestiaCP
  (`/home/<user>/conf/web/<domain>/nginx.ssl.conf_nibbly`, then
  `nginx -t && systemctl reload nginx`) and Plesk ("Additional nginx
  directives", or keep "Serve static files directly by nginx" switched off) in
  `ROUTING.md`, `README.md`, `architecture.md`, `AI-AGENT-GUIDE.md` and
  `deploy.example.sh`.

### Fixed

- Refuse web requests to `cli/backup.php`, `cli/convert.php` and `cli/make.php`
  with HTTP 404 where a server ignores `.htaccess`; cron jobs and shell use are
  unchanged.
- Keep the dashboard's security warning banners readable on narrow screens: the
  title wraps and the call to action moves below the text.
- Keep site icons visible in the frontend admin bar. The bar turned every logo
  at `assets/images/favicon.svg` white to suit the default Nibbly icon, which
  erased multi-coloured site icons stored at that path. It now decides from the
  rendered pixels: only dark single-colour logos are shown in white.

## [2.1.0] — 2026-09-26

Compatible features and fixes. The documented API, storage formats, accounts
and sessions are unchanged.

### Added

- Add AI disclosure labels for images (EU AI Act, Art. 50). Editors mark files
  as AI-generated or AI-modified in the media library; uploads with embedded
  provenance (IPTC digital source type in XMP or C2PA) are labelled
  automatically. Labels are stored in `content/media-meta.json`, follow renames,
  moves, trash and restore, and are rendered automatically by editable images
  and the image, card, news and event output: a small "AI generated"/"AI
  modified" label in the bottom-right corner with a localized alt text, hidden at
  rest and shown after lingering (600 ms hover, or `js/ai-labels.js` on touch
  devices). German pages can show the German "KI" artwork instead (Settings →
  Language → AI labels on images). In the visual
  editor, labels follow image swaps, undo/redo and label changes in the media
  library right away (`window.NB_AI_LABELS`).
- Add `contentBindAttrs()` for elements that repeat a field shown elsewhere,
  such as image previews or table-of-contents labels. The visual editor now
  refreshes these bound elements live after group edits, undo and redo.
- Show saved backups for the current page in the frontend admin bar, in both
  browse and visual-edit modes. The compact dropdown uses local dates, refreshes
  after saving, and provides a confirmed Apply action with an unsaved-change
  warning. Remove the reorder instruction from the toolbar hint.
- Guard frontend backup restores against concurrent page changes, require a
  successful safety backup, and keep the previous editing mode after reloading.
  Backup lists now exclude similarly named and nested pages. Add isolated API
  and toolbar regression coverage for restoration, image references and errors.
- Offer to activate the visual editor after two clicks on non-interactive page
  content while logged in. The accessible dialog appears once per page load;
  links, controls, existing dialogs and active editing are excluded.

### Changed

- Added a routing regression suite for both the PHP development server and
  an isolated Apache/PHP-FPM server using the actual `.htaccess`, with a separate
  Apache CI job. Checks cover login settings, relative CSS, POST redirects,
  future directory collisions, public pages, API access and protected paths.
- Documented routing collision prevention and required Apache/post-upload
  verification in `ROUTING.md`, linked from agent, contributor, upgrade and
  release guidance. PHP development-server tests are not Apache coverage.
- Added PHP 8.1 to the CI compatibility matrix alongside PHP 8.4/8.5.
- Clarified that PHP 8.1 is the minimum requirement, while PHP 8.4/8.5 are
  recommended for production. PHP 8.1 compatibility testing does not extend its
  expired upstream security support.

### Fixed

- Keep SEO fields without a form control, such as the sitemap `priority` read
  by the sitemap or site-specific keys, when saving a page in the content
  editor; the dashboard and the save API previously dropped them.
- Align the image manager with the dashboard typography when it opens over a
  website: base size and line height, centred radio buttons and spacing in the
  replace dialog.
- Show replaced images immediately in the media library and lightbox: previews
  carry the file's modification time, so the browser no longer shows the
  cached old file.
- Use the editor font for toast notifications on websites.
- Show the link icon in link fields of the group editor instead of `undefined`.
- Keep editable images filling their frame in edit mode. The editor's image
  wrapper is styled in CSS instead of inline styles, so sites can adapt it, and
  follows images that fill a container via `object-fit` or absolute positioning.
- Use the admin font in the image manager, its dialogs and the leave-edit-mode
  confirmation when they open over a website; site heading styles no longer
  apply to their titles.
- Open the linked settings tab when the dashboard loads on a settings address
  (`#settings/…`, also after saving the language). A script error previously
  left the panel unloaded and blocked back/forward navigation in the dashboard.
- Separate backup restore controls from visual/content editor actions with
  more spacing and a divider; use a separate row on narrow screens.
- Load shared content referenced by standalone editable text, links, images,
  icons and lists before opening the visual editor, including its save revision.
  This prevents missing-revision conflicts and preserves unrelated shared fields.
- Update list visibility button labels and tooltips immediately after hiding or
  showing an item.
- Preserve the current page when the content editor refreshes its page list.
  Opening the editor from the frontend now keeps the requested page, heading,
  and desktop/mobile selectors in sync instead of resetting to the first entry.
  The admin-bar content and SEO links share the encoded page destination using
  the explicit `dashboard.php` endpoint. Regression tests cover query/hash links,
  multiple languages, and both page-list/content response orders.
- Use a shared caret inset for admin/editor dropdowns, including native-picker
  controls. Reserve text space, support RTL and retain system arrows in
  forced-colors mode.
- Canonicalize PHP directory entry points and file/directory name collisions
  before generic routing. `/admin` gets its directory slash, `/login` and
  `/login/` reach the styled login form, and PHP endpoints with an extra slash
  reach their real handler. HTTP 308 preserves query strings and POST bodies.
- Share local canonicalization between the development router and front
  controller; directory handlers receive their actual PHP script identity.
- Send admin logins directly to `dashboard.php` so Apache cannot redirect them
  into the dashboard fragment directory and return 404. Both clean dashboard
  URL variants redirect to `dashboard.php`, preserving query parameters and
  relative asset paths in Apache and the local PHP router.

### Upgrade notes

- Deploy the complete core, including the new `includes/ai-labels.php`,
  `includes/routing-helper.php`, `css/ai-labels/` and `js/ai-labels.js`.
- Merge the updated `.htaccess` with site-specific rules, upload it with the core
  and run the Apache and post-upload checks in
  [ROUTING.md](ROUTING.md#required-verification).
- Sites with a customized `includes/footer.php` add the `js/ai-labels.js` loader
  and `window.NB_AI_LABELS` from the 2.1.0 footer. Without them, labels still
  render, but touch devices cannot reveal them and the visual editor updates
  them only after a reload.
- AI labels are stored in the site-owned `content/media-meta.json`; keep it with
  `content/` in backups and deployments. Existing images stay unlabelled until
  an editor marks them in the media library.
- Follow the [upgrade guide](UPGRADING.md#upgrading-from-200-to-210) for the
  complete steps and post-upgrade checks.

## [2.0.0] — 2026-09-06

### Breaking changes

- The documented admin API actions `save` and `save-settings` now require the
  `revision` returned by the corresponding load request. Missing revisions return
  HTTP 428; stale revisions return HTTP 409. Existing custom integrations must be
  updated. This API incompatibility is the reason for the major version bump.
- Update the PHP API and editor assets together. Sites with a customized footer
  must integrate the shared revision client before using the inline editor.
  See [Upgrading to 2.0.0](UPGRADING.md) for deployment and recovery steps.

### Added

- Added revision checks for page/settings saves with HTTP 409 conflicts, HTTP 428
  for missing revisions, and a shared comparison/download/reload dialog in the
  dashboard and inline editor. Direct API integrations must send the revision
  returned by their load request.
- Added persistent AI budget reservations, idempotent usage settlement, Kie task
  recovery and administrative reconciliation of uncertain provider outcomes.
  Model presets, image aliases and capabilities share one server-owned catalog.
- Added a System status view for PHP extensions, writable storage, the latest
  successful backup, failed image jobs and open AI reservations.
- Added GitHub Actions for PHP 8.4/8.5 and Chromium, with reproducible browser
  tooling and integration coverage for setup, SMTP, media lifecycle, revisions,
  fallback generation, budget concurrency, Kie recovery and analytics migration.
  All three successful checks are required by the existing main branch ruleset.
- Added an analytics privacy toggle and distinct disabled, empty and failed states.
- Added an offline system test runner and regression suites for authentication,
  HTTP endpoints, concurrent storage, password resets and mocked AI providers;
  an optional Chromium check covers dashboard navigation and mobile editing.
- Added the public MingCute Core Regular/Core Filled collection to the Iconify
  import dialog under Apache License 2.0, with source and license metadata
  retained for imported icons.

### Changed

- Split the stable admin API into twelve domain handlers and extracted dashboard
  scripts by workflow, keeping public URLs and the no-build PHP installation.
- Partitioned analytics into daily records and compact monthly archives. Existing
  totals migrate automatically; historical summaries are cached and current-day
  writes invalidate the cache. Legacy migration data is retained without hashes.
- Routed SEO diagnostics, conflict/status messages and previously mixed-language
  editor controls through the shared translation layer; SEO length checks count
  Unicode characters. New detailed copy is available in German and English,
  with the established English fallback for other dashboard languages.

### Fixed

- Fixed dashboard field and action wrapping across phone/tablet/desktop sizes,
  including backup retention, remote targets, settings, forms, image uploads,
  color controls, menu ordering and page filters. Narrow settings views use a
  compact selector.
  Hidden native select fields no longer expand the page invisibly.
- Partial settings updates preserve unrelated privacy, module, maintenance and
  login values. Editor settings responses omit SMTP, backup and AI credentials.
- Automatic fallback fields merge transactionally without overwriting edits.
  Page backups have collision-resistant names understood by list/restore actions.
- Ambiguous AI POST failures no longer trigger automatic duplicate submissions.
  Explicitly enabled local image providers may download from their configured
  origin only; redirects cannot escape the download URL validation.
- Added setup CSRF validation and atomic backup configuration updates.
- Unified dashboard, API and inline-editor session validation. Deleted accounts,
  changed passwords and changed roles now take effect on existing sessions;
  login rotates the session ID, local dev sessions remain loopback-only, and
  login/logout destinations reject unsafe URLs.
- Password-protected pages revoke previous unlocks when their password changes.
- News IDs can no longer escape the news directory. Renaming a post preserves
  the original if saving fails, and duplicate slugs cannot overwrite other posts.
- Replaced regex-only rich-text filtering with an HTML allowlist that rejects
  encoded script URLs and active markup. Existing news content is filtered when
  rendered, and inline-editor branding is escaped in HTML attributes.
- Added atomic JSON transactions for form tokens, submission limits, inbox
  writes, user changes, AI usage/history and analytics. Concurrent requests no
  longer lose records; damaged stores are preserved instead of overwritten.
- Password-reset tokens are consumed atomically, password changes revoke reset
  links, and concurrent role changes cannot remove the last administrator.
- Forms now return a failure when neither email delivery nor local storage
  succeeds, and distinguish failed delivery from intentionally local storage.
- Kie chat uses the correct provider adapter for streaming callers without an
  extra failed request. GPT requests include the configured output-token cap.
- Kie image requests derive the aspect ratio from explicit image dimensions.
  AI chat, image prompts and image history preserve UTF-8 at length limits;
  malformed request JSON fails before reaching a provider.
- Only one worker can claim a queued image-generation job, preventing duplicate
  provider requests from concurrent workers.
- Restores now include supported video, audio and document formats, stage and
  validate archive data before replacing content, reject symbolic-link targets,
  and roll back ordinary write failures. Full restores abort if the safety
  backup fails. Process termination or machine failure still requires recovery
  from a backup.
- Backups created in the same second no longer overwrite each other. Backup
  locks keep a stable inode; runtime locks and restore staging files are excluded.
- Development and production routing share the same front controller. Language
  homepages and nested URLs retain working asset paths with trailing slashes;
  trash, hidden files, tests and CLI paths are blocked from HTTP access.
- CLI tools also work in deployed copies without the development router.
  Empty byte-range requests now return HTTP 416.
- Mobile editor layout and notifications follow the actual admin-bar height;
  informational notifications have a readable background and fit the viewport.
  Analytics charts use distinct integer ticks when traffic is low or zero.
- Removed obsolete PHP resource cleanup calls that produce PHP 8.5 deprecation
  output. Corrected the documented minimum PHP version to 8.1 and updated stale
  tests to the current theme and shared session validation.
- Hide the Dashboard AI section and setup notice when the AI module is disabled,
  including for administrators.
- Full-site backups now omit local QA evidence, development tests and examples,
  agent instructions, and other internal root documentation. Product, version,
  and third-party license documents remain included.
- Restoring older full-site backups no longer fails when they contain PHP smoke
  tests: legacy `tests/` entries are accepted for compatibility but skipped
  during extraction.

### Upgrade notes

- Existing administrator sessions require one fresh sign-in after this update
  so they can be bound to the current account password. No account migration
  or password change is required.
- PHP 8.1 is the actual language minimum; PHP 8.4/8.5 are the tested production
  targets. The former PHP 7.4 claim was incorrect.
- Analytics storage migrates automatically on first access. Keep a full pre-upgrade
  backup for rollback; do not downgrade only the PHP files after migration.
- Rich text uses an HTML allowlist. Check custom content and move unsupported
  layout markup into site-owned templates.
- Follow the complete [upgrade guide](UPGRADING.md), including custom footer
  integration, provider job handling and post-upgrade checks.

## [1.6.1] — 2026-08-05

### Added

- Kie.ai as a configurable AI provider with independently stored credentials.
- Kie chat/text model presets for GPT-5.6, Claude Sonnet 5 and Gemini 3.5 Flash.
- Kie image generation support for GPT Image 2, Nano Banana 2 and Seedream 5.0 Pro, including asynchronous job polling and reference images.

## [1.6.0] — 2026-08-04

### Added
- Added first-class nested page paths for SEO-preserving site structures such
  as `/produkte/rokivit-d3` and `/studien-vitamin-d/vitamin-d`. Nested pages
  work in the Apache and development routers, custom templates, the Dashboard,
  automatic navigation, language switching, Canonical and hreflang metadata,
  link pickers, sitemap generation, access protection, backups, and AI tools.
- Added nested-path support to `cli/make.php` and `cli/convert.php`. Public path
  segments are stored in flat JSON filenames with a reserved `__` separator;
  for example `de_produkte__rokivit-d3.json` serves
  `/produkte/rokivit-d3` when German is the default language.
- Added a nested-page-path smoke test covering validation, path/key conversion,
  navigation auto-discovery, sitemap URLs, and CLI scaffolding.

### Changed
- Page JSON generated by the Dashboard and CLI tools now records its public
  `path` explicitly while retaining the existing `page` content identifier for
  backward compatibility with flat pages.

### Fixed
- Canonical sitemap entries for clean page routes now consistently use a
  trailing slash, avoiding a redirect between the sitemap URL and the page's
  canonical URL.
- Media Library thumbnails and image previews now show the checkerboard only
  when the rendered image contains transparent pixels; opaque images use the
  same neutral background as document previews.
- Media Library folder counters are calculated after the current file list has
  loaded, so the sidebar no longer reports zero for populated folders.
- Saving branding settings no longer drops the configured SEO site URL,
  organization name, or site-wide robots setting.
- The PHP development router now serves video and audio byte ranges correctly,
  allowing scroll-scrubbed and seeked media to work on localhost.

## [1.5.4] — 2026-06-18

### Added
- Added the polished Dashboard and Visual Editor refinements from the active
  site build: structured backup previews, a wider AI tools layout with image
  compression grouped by output format, separate save/save-and-exit editor
  actions, scoped visual-editing highlights, and responsive admin-bar behavior.
- Added a live title search field to the dashboard page list so editors can
  filter pages immediately by typing part of a page title.
- Added `Cmd+S` / `Ctrl+S` as a save shortcut in the Visual Editor and
  Dashboard, matching the existing save-button behavior.
- Added an optional filename field to the AI image generator so editors can set
  the generated media filename before running the request, with a prompt-based
  filename suggestion button as a lightweight fallback.
- Added Media Library file renaming with extension-safety checks, including an
  optional JSON content scan that warns editors when the old filename appears in
  page/content files before the rename is confirmed.
- Added a localhost-friendly AI image job worker path for PHP's built-in
  development server so queued image jobs can be handed off to a CLI worker
  instead of keeping the dashboard request open for the whole generation.
- Added dashboard list summaries and pagination for pages, news, events,
  messages, trash views, the Icon Manager, and the Media Library, with separate
  configurable per-page limits for regular dashboard lists, the Icon Manager,
  and the Media Library.
- Added multi-file uploads to the Media Library so editors can select or drop
  several files at once.

### Changed
- Replaced the Dashboard's wrapping status pills with a responsive segmented
  status strip. Labels and values now use a clearer hierarchy, recent edits get
  additional width, and long titles truncate cleanly with their full value
  available as a tooltip.
- Clarified the mutually exclusive backup restore modes with an explicit choice
  prompt, visible radio/check indicators, a stronger selected state, and a
  single-column mobile layout.
- Centralized release metadata in the root `VERSION` file. Runtime displays now
  read through `includes/version.php`, and setup/config templates no longer
  define their own release numbers.
- Cleaned up Markdown documentation: removed duplicate local front-end agent
  rules from `.claude/CLAUDE.md` and clarified which root documents are
  canonical.
- Refined the Dashboard settings layout for list pagination and editor button
  styling with grouped fieldsets and a three-column pagination settings row.
- Added stronger agent and converter documentation for existing-site
  migrations: preserve the original visual system, keep CSS/JS/assets/class
  hooks intact, and verify converted pages section by section with screenshots
  or computed-style comparisons.

### Fixed
- Backup restore now accepts production archives that omit the development-only
  `router.php`, allows documented site template locations, and restores all
  site-owned templates, styles, and navigation files in content-only mode.
- Corrected the core version metadata so the Dashboard and login screen report
  1.5.4 instead of the stale 1.5.2 value.
- Dashboard editor section navigation now lists top-level field groups on
  custom-layout pages that do not use a `sections[]` array.
- Visual Editor sessions now use sliding activity refreshes and a CSRF-protected
  keepalive request so long editing sessions stay authenticated while editors
  interact with fields before saving.
- Visual Editor repeatable lists can now add scalar string defaults without
  converting them into character-indexed objects.
- OpenRouter image generation now restricts GPT Image 2 models such as
  `openai/gpt-5.4-image-2-20260421` to the supported `1K`/`2K` image-size
  values in both the dashboard dropdown and server-side request config.

## [1.5.3] — 2026-06-17

### Changed
- Replaced remaining native browser `alert()`, `confirm()`, and `prompt()`
  flows in dashboard/editor UI with Nibbly modal dialogs, including backup
  previews, WYSIWYG link insertion, AI audit confirmation, image history
  clearing, backup restore mode selection, image-manager confirmation fallback,
  and the visual editor navigation guard.
- Extended the shared dashboard confirmation modal so it can safely render
  structured form and preview content, while preserving the existing text-only
  confirm behavior.
- Standard JSON pages continue to render through the shared header/footer and
  global style pipeline so site navigation, footer, fonts, colors, and theme
  variables stay consistent with the homepage.
- Editor dropdowns, inline editor modal saves, editor toasts, and stale login
  timeout notices now use the shared Nibbly UI behavior: dropdowns render above
  modals, section edits patch the DOM immediately after modal save, toasts use
  the top-right branded placement, and old `?timeout=...` URLs no longer show a
  stale session-expired notice.

## [1.5.2] — 2026-06-15

### Added
- **More icon libraries**: Phosphor, Iconoir, Ionicons, Myna UI, and TDesign Icons
  added to the Icon Library import dialog (all MIT-licensed, via Iconify).
- **Custom icon-set picker**: replaced the native `<select>` in the import modal
  with a custom dropdown so it renders correctly above the modal overlay in all
  browsers.

### Fixed
- Icon-set dropdown was clipped by the modal's `overflow-y: auto` container;
  now uses `position: fixed` so it is never cut off.
- `nb-combobox__list` z-index raised to `--nb-z-dropdown` (1000); all modal
  open calls now close any open combobox first.

## [1.5.1] — 2026-06-14

### Added
- **Server-side image conversion**: OpenRouter image jobs now convert the
  returned PNG to the selected format (JPEG / WebP) server-side using GD, with
  a 0–100 % quality slider (default 70 %) in the image generator UI.
- **Estimated cost per image**: the image generator shows an estimated cost next
  to the computed image size — live pricing from the OpenRouter Models API for
  OpenRouter, curated defaults for OpenAI-compatible providers, hidden for
  Anthropic (no image support).
- **Multi-thumbnail history**: Recent Generations cards now show all thumbnails
  side by side when more than one image was generated in a single request.
- **Dev login fallback**: on localhost, `admin` / `dev` always grants access
  even if no user named "admin" exists in `users.json`.

### Fixed
- Fill-slider thumb now spans the full height of the field.
- JS error on load when `AI_OPENAI_IMAGE_COST_CENTS` was referenced before
  declaration.

## [1.5.0] — 2026-06-13

### Added
- **Frontend AI Assistant (Copilot)**: logged-in editors get a page-aware chat
  widget in the visual editor and dashboard. It builds a safe, server-generated
  page context, proposes structured field changes, and applies them only after
  explicit confirmation. The AI is treated as untrusted: every write runs
  through server-side validation, HMAC-signed proposals, a strict HTML/link
  allowlist, per-user chat history, role permissions, burst limits, and audit
  logging. New API actions cover context, chat, suggestions, HTML formatting,
  visibility toggles, apply/undo, content drafting/creation/publishing, and
  image generation (`ai-copilot-*`).
- **Streaming Copilot chat**: assistant replies stream token-by-token over
  Server-Sent Events (`ai-copilot-chat-stream`), with an automatic fallback to
  the buffered JSON endpoint when streaming is unavailable.
- **Anthropic (Claude) provider**: AI settings add Anthropic alongside the
  OpenAI-compatible and OpenRouter providers. Requests are translated to and
  from the Messages API, including streaming; image generation remains on the
  image-capable providers.
- **Per-feature model routing**: full content drafts use the quality chat model
  while field suggestions and SEO text can use a cheaper, faster text model;
  the AI settings hint explains the split.
- **Live OpenRouter model list**: a server-side, 24h-cached `ai-openrouter-models`
  action feeds the model suggestions and image-model options, and can pre-fill
  the cost-estimate fields from real OpenRouter pricing.
- **Translate field action**: the Copilot can translate a page into another
  configured language (`ai-copilot-translate`), detecting the target language
  from the instruction and proposing signed, reviewable field updates on the
  counterpart page.
- **Content audit**: a dashboard tool scans all pages for missing/weak SEO
  descriptions and images without alt text, then offers AI-suggested
  descriptions that are applied with a backup
  (`ai-content-audit`, `-suggest`, `-apply`).
- **Background image jobs**: AI image generation runs as tracked jobs
  (`ai-image-jobs`, `ai-image-job-run`) and detaches via
  `fastcgi_finish_request()` where available, so generation survives page
  navigation without requiring server cron; it falls back to synchronous
  execution otherwise.
- **AI usage panel**: AI settings show this month's requests, estimated cost,
  token totals, and a monthly-budget progress bar.
- **Finder-style media library**: the media manager gains a folder sidebar that
  drives both grid and list views consistently, with per-folder counts and
  inline folder create/delete; an in-app folder-name prompt replaces the native
  browser prompt so it also works in embedded webviews.
- **Custom select component (`nb-select`)**: native `<select>` dropdowns across
  the dashboard and visual editor are progressively enhanced into token-styled,
  keyboard-accessible comboboxes that render identically in all browsers,
  including Safari and embedded webviews.
- **Test suite**: added smoke tests for the Copilot API surface, Copilot JS,
  Copilot i18n coverage, the i18n catalog, and the media manager (`tests/`).

### Changed
- **License file**: the `LICENSE` file now contains the Mozilla Public License
  2.0 text. The relicensing was announced in the 1.4.0 notes; this release ships
  the actual license file.
- **Self-healing AI requests**: the gateway reassembles unexpected streaming
  (SSE) responses into the expected JSON and retries once instead of failing,
  so a provider that ignores `stream:false` no longer breaks a request.
- **Reference image handling**: AI image generation passes uploaded/library
  reference images to OpenRouter in the documented `image_url` data-URL format,
  and reinforces the requested aspect ratio (both via `image_config` and a
  prompt instruction) so the user's selection is respected over the reference's
  framing.
- **Admin UI consistency**: unified control heights (40px in forms, 36px in
  modal rows, 32px in the media toolbar, 30px in list headers and the editor
  topbar), provider settings that wrap cleanly on narrow viewports, list-row
  action icons grouped as a tidy grid, dropdown options spaced so hover states
  do not merge, and SEO tooltips fixed for dark mode.

### Fixed
- **News post `</script>` breakout**: admin-only inline news JSON and the public
  JSON-LD block are encoded with `JSON_HEX_TAG`/`JSON_HEX_AMP` so content cannot
  terminate the surrounding script tag.
- **Leaked cURL handle**: the streaming provider request now closes its cURL
  handle on every retry iteration.
- **Empty media folder deletion**: folders containing only OS metadata files
  (`.DS_Store`, `Thumbs.db`, `desktop.ini`) can be deleted; the metadata is
  cleaned up with the folder.
- **Media folder filtering**: selecting a folder now filters both grid and list
  views, and the "Main folder" (root) option is no longer coerced to "All".

## [1.4.1] — 2026-06-02

### Added
- **JSON-backed forms**: public form definitions can now live in
  `content/forms/*.json`, render through `includes/forms.php`, lazy-load through
  `api/form.php`, and submit through the new `api/form-submit.php` endpoint.
- **Forms settings panel**: admins can manage simple forms under
  **Settings -> Forms**, including label, description, active state, local
  storage, email notification, subject template, success text, field type, key,
  label, placeholder, required state, width, and select/radio options.
- **Multiple form inbox support**: messages now carry `formId`, `formLabel`, and
  structured `fields[]` metadata; the inbox can filter by form and shows the
  source form in the list and detail view.
- **Admin UX documentation**: README, architecture reference, AI agent guide,
  and skills docs now describe JSON forms and the recent dashboard interaction
  patterns.

### Changed
- **Legacy contact submissions**: `api/contact.php` now stores compatible form
  metadata so old and new submissions can be shown consistently in the inbox.
- **Form lazy endpoint**: `api/form.php` renders JSON forms when a matching
  definition exists before falling back to whitelisted legacy form partials.
- **Admin forms UI**: the Forms panel now uses a clear select control for form
  switching, compact non-overflowing field rows, normal label casing, aligned
  checkboxes, and consistent delete icon buttons.
- **Admin stylesheet loading**: `admin/dashboard.php` cache-busts
  `admin/style.css` with `filemtime()` so CSS fixes appear after reload.
- **Content editor usability**: the sections jump menu is sticky, wraps/clamps
  long labels, supports search/type filtering, greys out filtered items, and
  keeps keyboard section navigation more stable.
- **Dashboard and settings polish**: branding/media transparent previews are
  easier to see in dark mode, primary-button preview shows the configured glow,
  dashboard analytics numbers align at the bottom of cards, and the messages
  page explains that entries come from public forms.
- **AI dashboard visibility**: disabled AI features no longer show inactive
  tools; unconfigured/disabled AI can be represented by a small dismissible
  notice instead of a full unusable panel.

### Fixed
- **Forms reload state**: directly loading or refreshing
  `#settings/forms` keeps the selected form and its field rows visible.
- **Filtered section inserts**: filtering section types no longer leaves
  unrelated insert controls taking space between visible blocks.

## [1.4.0] — 2026-05-23

### Added
- **Multiple contact recipients**: contact form delivery now accepts comma-separated
  recipient lists for primary recipients.
- **BCC contact recipients**: email settings include optional blind-copy
  recipients, with matching SMTP and PHP mail delivery support.
- **Shared news post renderer**: language news detail pages now use a single
  reusable Core renderer instead of duplicating post template logic into every
  generated language wrapper.

### Changed
- **Project license**: Nibbly is now licensed under the Mozilla Public License
  2.0 starting with this release. Earlier releases up to and including 1.3.2
  remain available under the MIT License.
- **News routing**: Apache and the PHP development router now route news detail
  URLs through the shared renderer before language-local listing templates can
  intercept them.
- **Email settings validation**: recipient and BCC fields now normalize
  comma-separated address lists, reject invalid addresses, and keep the sender
  address validation separate.
- **Starter content**: generated news-post wrappers now delegate to the shared
  Core renderer, reducing duplicated update-sensitive code in site templates.

### Fixed
- **SMTP delivery**: the SMTP mailer now sends one envelope recipient per
  primary/BCC address and omits BCC recipients from message headers.
- **Sendmail BCC fallback**: PHP mail delivery now sends configured BCC copies
  alongside the primary contact form message.
- **Admin footer dependencies**: logged-in admin pages now load block rendering
  helpers when the footer needs editor metadata.

### Migration notes
- Existing `admin/config.php` files keep their current `NIBBLY_VERSION` value
  until manually updated or regenerated by setup.
- Existing releases through 1.3.2 remain MIT licensed. From 1.4.0 onward,
  modified Nibbly Core files distributed by third parties must follow MPL-2.0.
- Existing single-recipient email settings remain valid. Multiple primary and
  BCC recipients can be added as comma-separated lists.
- Existing generated language news-post wrappers continue to work, but newly
  generated wrappers delegate to `includes/news-post.php`.

### Changed files
- `.htaccess`
- `CHANGELOG.md`
- `LICENSE`
- `README.md`
- `admin/api.php`
- `admin/config.example.php`
- `admin/dashboard.php`
- `admin/lang/*.json`
- `admin/setup.php`
- `admin/starter-content.php`
- `api/SmtpMailer.php`
- `api/contact.php`
- `includes/footer.php`
- `includes/news-post.php`
- `includes/version.php`
- `route.php`
- `router.php`
- `website/content/news/*.json`
- `website/en/docs.php`

## [1.3.2] — 2026-05-22

### Added
- **Multilingual editor field tabs**: Core editor dialogs can now group
  language-specific fields such as `title.de` / `title.en` or fields marked
  `localized: true` into per-language tabs while keeping non-language fields
  outside the tab group.
- **AI-assisted dialog translation**: When the AI module is enabled,
  multilingual editor tabs include a translate action that uses the currently
  active language as the source and fills the other language fields inside the
  open dialog only.
- **Editor field documentation**: The AI agent guide now documents the
  declarative multilingual field metadata and language-suffixed path
  conventions for reusable Core editor dialogs.

### Changed
- **Dashboard event editor**: Event translation fields now use the generic
  language-tab UI, support keyboard-accessible tabs, hide tabs on one-language
  sites, and include an explicit cancel button beside Save.
- **AI module handling**: Dashboard and editor AI settings/translation requests
  now respect the global AI module flag and avoid background AI settings loads
  when the module is disabled.

### Fixed
- **Dashboard AI visibility**: The dashboard home AI section is no longer
  rendered at all when `settings.modules.ai=false`, preventing disabled AI tools
  and configuration warnings from appearing.
- **Hidden dashboard sections**: Admin CSS now defensively preserves
  `[hidden]` behavior for dashboard sections even when component display rules
  set flex layouts.

### Migration notes
- Existing `admin/config.php` files keep their current `NIBBLY_VERSION` value
  until manually updated or regenerated by setup.
- Existing editor schemas continue to render unchanged unless they use
  language-object values, language-suffixed field paths, or opt into
  `localized: true` / `multilingual: true` / `translatable: true`.
- AI translation buttons appear only when the AI module is enabled. Generated
  translations are persisted only after the normal dialog Save action.

### Changed files
- `AI-AGENT-GUIDE.md`
- `CHANGELOG.md`
- `README.md`
- `admin/api.php`
- `admin/config.example.php`
- `admin/dashboard.php`
- `admin/lang/de.json`
- `admin/lang/editor-de.json`
- `admin/lang/editor-en.json`
- `admin/lang/en.json`
- `admin/setup.php`
- `admin/style.css`
- `css/inline-editor.css`
- `includes/content-loader.php`
- `includes/footer.php`
- `includes/version.php`
- `js/inline-editor.js`

## [1.3.1] — 2026-05-19

### Added
- **Login page visual controls**: Admin login settings now support optional
  favicon/logo branding, background/left/right image layouts, background
  overlays with adjustable opacity, optional login box rendering, and custom
  login box background and text colors.
- **Maintenance/coming soon visual controls**: Maintenance mode now supports
  favicon/logo branding plus background, left-image, and right-image layouts
  with configurable overlay color and opacity.

### Changed
- **Password warning banner**: The weak-password warning now uses the same
  compact banner pattern as email and AI settings warnings, with dashboard
  content-aligned spacing and a shorter action label.
- **Login visual polish**: The login version label follows the configured login
  text color at 80% opacity, and overlay color controls keep the opacity slider
  on the same row as the color picker.
- **Documentation**: README, architecture notes, schema, and the AI agent guide
  document the new login and maintenance visual settings.

### Fixed
- **Maintenance expiry**: Maintenance mode continues to be evaluated on each
  frontend request, so an expired `until` time stops blocking the public site
  without requiring an admin save.

### Migration notes
- Existing `admin/config.php` files keep their current `NIBBLY_VERSION` value
  until manually updated or regenerated by setup.
- Existing login and maintenance settings remain valid. New visual fields use
  conservative defaults when absent.

### Changed files
- `AI-AGENT-GUIDE.md`
- `CHANGELOG.md`
- `README.md`
- `admin/api.php`
- `admin/config.example.php`
- `admin/dashboard.php`
- `admin/index.php`
- `admin/lang/de.json`
- `admin/lang/en.json`
- `admin/setup.php`
- `admin/style.css`
- `architecture.md`
- `content/schema.json`
- `includes/access-guard.php`
- `includes/version.php`

## [1.3.0] — 2026-05-19

### Added
- **AI gateway and provider settings**: Nibbly now has a server-side AI gateway
  with provider-specific credentials, OpenAI-compatible endpoints, OpenAI and
  OpenRouter presets, optional local/private provider URLs, feature flags,
  quotas, token caps, cost estimates, usage counters, and audit logging.
- **Dashboard AI tools**: the dashboard includes an assistant, text generator,
  image generator, image-to-image support with multiple reference images, prompt
  improvement, selectable image models, resolution/orientation controls, and
  recent image-generation history.
- **Generated image storage**: generated images are saved into
  `assets/images/generated/`, indexed in `content/ai-image-history.json`, and
  available through the Media Library.
- **Privacy-friendly analytics dashboard**: site analytics now include compact
  dashboard summaries, charts, daily/hourly/monthly/yearly views, bot filtering,
  and automatic aggregation of detailed records after 90 days.
- **Dashboard module controls**: News, Events, Messages, Icon Manager, and AI
  features can be disabled from Settings so their admin UI is hidden.
- **Media Library folders**: the Media Library is now a dashboard panel with
  one-level folders, folder move controls, list/grid views, and keyboard-aware
  lightbox navigation.

### Changed
- **Dashboard home**: the login landing view now combines status chips, AI
  tools, analytics, and recent site information in a clearer dashboard layout.
- **Settings navigation**: settings are grouped into Site, Features, Users, and
  System sections with a dedicated Modules panel and renamed Reset area.
- **Admin theming**: the default admin theme is dark, color tokens are more
  consistent across light/dark mode, hints have stronger contrast, and badge
  indicators use the configured primary color.
- **AI image provider handling**: OpenAI image edits use multipart image
  uploads, OpenRouter image models are selected with provider-specific model
  IDs, and transient TLS/read errors are retried only when no response bytes were
  received.
- **Localization coverage**: all backend language files now share the same key
  set as English, and editor language files are aligned with `editor-en.json`.
- **Documentation**: README, architecture notes, and the AI agent guide now
  document AI providers, safeguards, generated image storage, usage/audit files,
  and the required gateway usage pattern.

### Fixed
- **AI image errors**: provider failures in the image generator now render as
  readable status banners instead of raw inline text.
- **OpenAI image-to-image**: reference images are sent in the expected multipart
  structure instead of JSON string payloads.
- **Generated image previews**: dashboard image previews and Media Library
  lightbox handling preserve image aspect ratios more reliably.
- **Admin UI polish**: several spacing, dark-mode contrast, field alignment,
  textarea resizing, date-picker icon, and AI control layout issues were
  corrected across dashboard, content, news, events, messages, and settings.

### Migration notes
- Existing `admin/config.php` files keep their current `NIBBLY_VERSION` value
  until manually updated or regenerated by setup.
- AI configuration is stored in `content/ai-settings.json`; API keys are kept
  server-side and are not returned by `load-ai-settings`.
- Generated image metadata is stored in `content/ai-image-history.json`; request
  usage and audit data live in `content/ai-usage.json` and
  `content/ai-audit/YYYY-MM-DD.jsonl`.
- Local/self-hosted AI provider URLs require the explicit local-provider setting
  before they are accepted.

### Changed files
- `AI-AGENT-GUIDE.md`
- `CHANGELOG.md`
- `README.md`
- `admin/api.php`
- `admin/config.example.php`
- `admin/dashboard.php`
- `admin/index.php`
- `admin/lang/*.json`
- `admin/setup.php`
- `admin/style.css`
- `architecture.md`
- `css/image-manager.css`
- `css/nibbly-admin-tokens.css`
- `includes/access-guard.php`
- `includes/ai/ai-helper.php`
- `includes/analytics-helper.php`
- `includes/content-loader.php`
- `includes/email-obfuscator.php`
- `includes/footer.php`
- `includes/header.php`
- `includes/version.php`
- `js/image-manager.js`
- `js/inline-editor.js`

## [1.2.5] — 2026-05-16

### Added
- **Frontend access controls**: maintenance mode, launch/back-soon messaging,
  countdown support, session-based preview bypass links, and per-page password
  protection are now enforced server-side.
- **Email obfuscation**: public email addresses can be replaced with
  JavaScript-decoded placeholders to reduce simple bot harvesting.
- **SEO/AEO/GEO tooling**: per-page metadata, answer summaries, canonical URLs,
  robots settings, Open Graph metadata, default Open Graph image fallback,
  sitemap/robots output, and SEO health indicators are now available in the
  editor and frontend admin bar.
- **Accessibility foundation**: skip links, landmark/navigation ARIA labels,
  reduced-motion handling, dialog semantics, focus handling, live regions, and
  alt-text health checks improve keyboard and screen-reader behaviour.

### Changed
- **Content Editor page settings**: basics, access, navigation, and SEO/AEO
  controls are grouped into clearer cards with a more compact, scan-friendly
  layout.
- **Section editing UX**: standard sections are open by default, image sections
  use a two-column layout with larger thumbnails, and text heading-level
  controls are aligned next to titles.
- **Access settings UX**: maintenance, bypass, and privacy controls have a more
  compact layout with localized English defaults and clearer spacing.
- **Branding settings**: favicon, PNG fallback, frontend logos, admin logo, and
  default Open Graph image fields now show recommended image dimensions.
- **Documentation**: README, AI agent guide, architecture reference, and the
  presentation website docs now document access controls and accessibility best
  practices.

### Fixed
- **Admin login warning noise**: session cookie handling no longer emits visible
  warnings when the login page is opened with an existing session.
- **Password page theme**: password-protected page screens now respect the
  visitor's light/dark theme preference.
- **SEO navigation**: frontend SEO health badges link directly to the matching
  Content Editor page, and SEO health is also shown in the editor and page list.
- **Accessibility status output**: editor/dashboard toasts and SEO health badges
  now expose status details to assistive technologies.

### Migration notes
- Existing `admin/config.php` files keep their current `NIBBLY_VERSION` value
  until manually updated or regenerated by setup.
- To enforce private access on custom PHP templates, set `$contentPage` before
  including `includes/header.php` so the access guard can load the matching page
  JSON.
- Maintenance bypass keys and page passwords are stored as hashes. Do not write
  plaintext secrets directly into JSON files.
- Custom templates should preserve the new accessibility hooks: one `<main>`
  target, meaningful heading order, visible focus states, useful alt text, and
  reduced-motion fallbacks for custom animations.

### Changed files
- `AI-AGENT-GUIDE.md`
- `CHANGELOG.md`
- `README.md`
- `admin/api.php`
- `admin/config.example.php`
- `admin/dashboard.php`
- `admin/lang/de.json`
- `admin/lang/en.json`
- `admin/setup.php`
- `admin/style.css`
- `architecture.md`
- `css/inline-editor.css`
- `css/style.css`
- `includes/access-guard.php`
- `includes/email-obfuscator.php`
- `includes/footer.php`
- `includes/header.php`
- `includes/page.php`
- `includes/seo-helper.php`
- `includes/version.php`
- `index.php`
- `js/email-obfuscator.js`
- `js/image-manager.js`
- `js/inline-editor.js`
- `route.php`
- `router.php`
- `website/en/docs.php`

## [1.2.4] — 2026-05-15

### Added
- **Structured group editor fields**: inferred link, image, textarea, and icon
  field types now receive purpose-built controls in grouped editing modals.
- **One-page menu mode**: menus can opt into one-page navigation with normalized
  hash links on language subpages and client-side active section tracking.
- **Local development login**: loopback-only `admin` / `dev` login is available
  for existing admin users and can be disabled via `NIBBLY_DEV_LOGIN`.

### Changed
- **Editable group helpers**: structured frontend lists can now use shared
  group metadata helpers so cards, links, images, and multi-field items open the
  right editor without custom attribute wiring.
- **Inline editor targeting**: grouped cards and link-heavy content now use
  clearer block hitboxes, unified selection highlighting, and stricter click
  priority between inline fields, links, and group modals.
- **Single-field list items**: plain single-field items stay inline-editable
  without forcing unnecessary modal editing.

### Fixed
- **Visual Editor controls**: overlay toolbar hover states, editor tooltips, and
  add-section feedback are more consistent across editor surfaces.
- **Inserted block visibility**: newly inserted blocks now start with visible
  placeholder content instead of rendering as empty, hard-to-find sections.
- **Event editing**: event item edit buttons now open the event modal directly.
- **Toast fallback**: missing editor translations no longer expose raw toast
  keys for section insertion.

### Migration notes
- Existing `admin/config.php` files keep their current `NIBBLY_VERSION` value
  until manually updated or regenerated by setup.
- `NIBBLY_DEV_LOGIN` is guarded by loopback host and client checks. Set it to
  `false` in local config files when the fallback login should be disabled.
- Custom structured lists should prefer `editableListGroupItemAttrs()` for
  grouped item editing; plain single-field lists can remain inline-only.

### Changed files
- `AI-AGENT-GUIDE.md`
- `CHANGELOG.md`
- `README.md`
- `SKILLS.md`
- `admin/config.example.php`
- `admin/index.php`
- `admin/setup.php`
- `admin/starter-content.php`
- `cli/convert.php`
- `content/menus.json`
- `css/inline-editor.css`
- `css/style.css`
- `includes/block-types.php`
- `includes/content-loader.php`
- `includes/footer.php`
- `includes/header.php`
- `includes/menu-helpers.php`
- `includes/version.php`
- `js/inline-editor.js`

## [1.2.3] — 2026-05-12

### Added
- **Icon Manager**: dashboard section for browsing, editing, renaming,
  deleting, validating, cleaning up, and importing SVG icons from a whitelisted
  Iconify source list.
- **Editable group controls**: optional grouped editing for custom frontend
  structures such as feature cards, icon/title/text/link groups, and similar
  composite content.
- **Media Library foundation**: the former image manager now supports media
  categories for images, audio, video, documents, and PDFs while existing image
  picker workflows can still restrict the dialog to images.
- **Media trash folders**: deleted media can be moved to type-specific trash
  folders before permanent deletion.
- **Bot-protected forms**: contact forms can lazy-load their submit endpoint and
  use one-time, file-backed form tokens without third-party tracking services.

### Changed
- **Dashboard navigation**: added dedicated entries for the Image Manager and
  Icon Manager, and made the displayed Nibbly version come from the shared core
  version helper.
- **Icon rendering**: icon keys resolve through an upgrade-safe iconset JSON
  with a default fallback when a referenced icon does not exist.
- **Editor UX**: group and section taskbars use a more consistent icon-only
  control layout while preserving direct inline editing of grouped fields.
- **Starter/demo content**: component and block showcase text now references the
  current render helper names and includes fuller examples for list, audio, and
  SoundCloud blocks.
- **Footer defaults**: new setups no longer duplicate the site name as the
  default footer tagline; the footer layout now treats the site name as its own
  brand element.

### Fixed
- **Image manager trash view**: trash previews and lightbox previews resolve
  trashed assets correctly, and selection-only controls are hidden where they do
  not apply.
- **Media manager colors**: manager buttons and active states use the configured
  primary color instead of hard-coded blue accents.
- **SVG cleanup**: cleanup removes unsupported wrappers, empty definitions, and
  unsafe SVG parts more reliably while preserving the required viewBox metadata.
- **Bootstrap Icon imports**: imported SVGs keep usable sizing/viewBox data so
  icons no longer render as tiny fragments in the preview.
- **Base theme polish**: component buttons, testimonials, event cards, quote
  blocks, list blocks, and compact audio embeds have more consistent spacing and
  hover states.

### Migration notes
- Existing `admin/config.php` files keep their current `NIBBLY_VERSION` value
  until manually updated or regenerated by setup.
- Custom icon sets live in `content/settings/iconset.json`; if an icon key is
  renamed or deleted, existing content that still references the old key falls
  back to the default icon.
- Media trash folders are created under `assets/*-trash/` for supported media
  types. Permanent deletion from the trash remains destructive.

### Changed files
- `.gitignore`
- `AI-AGENT-GUIDE.md`
- `CHANGELOG.md`
- `README.md`
- `admin/api.php`
- `admin/config.example.php`
- `admin/dashboard.php`
- `admin/index.php`
- `admin/lang/*.json`
- `admin/lang/editor-*.json`
- `admin/setup.php`
- `admin/starter-content.php`
- `admin/style.css`
- `api/contact.php`
- `api/form.php`
- `assets/documents/.gitkeep`
- `assets/documents-trash/.gitkeep`
- `assets/videos/.gitkeep`
- `assets/videos-trash/.gitkeep`
- `content/settings/iconset.json`
- `css/components.css`
- `css/image-manager.css`
- `css/inline-editor.css`
- `css/style.css`
- `includes/block-renderers/list.php`
- `includes/block-renderers/soundcloud.php`
- `includes/contact-form.php`
- `includes/content-loader.php`
- `includes/default-iconset.json`
- `includes/footer.php`
- `includes/form-protection.php`
- `includes/header.php`
- `includes/pricing-contact-form.php`
- `includes/version.php`
- `js/image-manager.js`
- `js/inline-editor.js`

## [1.2.2] — 2026-05-07

### Fixed
- **Visual Editor overlay controls**: section and list item toolbars now stay
  reachable when they are positioned above small editable areas.
- **Visual Editor block defaults**: editor select fields now use
  `BlockTypeRegistry` defaults when older JSON sections omit optional fields,
  so missing `text.titleTag` and `heading.level` open as `h2` instead of `h1`.
- **Inline rich-text link insertion**: saving a link from the floating toolbar
  now preserves the inline insert state instead of falling through to the
  editable-link save path.
- **Visual Editor undo/redo**: section reorder undo and redo now apply the
  correct inverse/forward directions.
- **Visual Editor structural undo**: adding sections now records the undo
  snapshot before mutating the sections array.
- **Editable list insertion**: adding an item after an existing array-backed
  list item now keeps the list as an array instead of converting it to a
  numbered object.

### Migration notes
- Existing `admin/config.php` files keep their current `NIBBLY_VERSION` value
  until manually updated or regenerated by setup.

### Changed files
- `CHANGELOG.md`
- `README.md`
- `admin/config.example.php`
- `admin/setup.php`
- `css/inline-editor.css`
- `js/inline-editor.js`

## [1.2.1] — 2026-05-06

### Added
- **Web-cron trigger**: hosts without server cron support can call a secret
  dashboard-generated URL through services such as cron-job.org or EasyCron.
- **Scheduled backup execution mode**: the dashboard can now choose between
  server cron and web cron, and shows a copyable web-cron URL in the cron setup.

### Fixed
- **Contact form Reply-To handling**: submitted sender addresses are validated
  before being used as Reply-To headers, and invalid addresses are omitted.

### Changed
- **Backup documentation**: README, CLI documentation, and migration notes now
  describe the web-cron fallback for hostings without real cron jobs.

### Migration notes
- Installations that cannot use server cron can enable Web-Cron in the Backup
  settings and call `/api/backup-cron.php?token=...` once per day through an
  external scheduler.
- Existing `admin/config.php` files keep their current `NIBBLY_VERSION` value
  until manually updated or regenerated by setup.

### Changed files
- `CHANGELOG.md`
- `README.md`
- `admin/api.php`
- `admin/config.example.php`
- `admin/dashboard.php`
- `admin/lang/de.json`
- `admin/lang/en.json`
- `admin/setup.php`
- `admin/style.css`
- `api/backup-cron.php`
- `api/contact.php`
- `cli/README.md`
- `includes/backup-helper.php`

## [1.2.0] — 2026-05-06

### Added
- **Scheduled full-site backups**: cron-ready backup runner with lock file,
  status reporting, manual runs, tiered daily/weekly/monthly/yearly retention,
  and a storage limit for non-manual backups.
- **Remote backup targets**: upload scheduled or manual ZIP backups to Dropbox,
  Google Drive, Microsoft OneDrive, FTP/FTPS, SFTP/SCP, S3-compatible storage,
  and WebDAV.
- **OAuth broker support**: browser-based connect flows for Dropbox, Google
  Drive, and Microsoft OneDrive via a configurable Nibbly auth broker. These
  providers are marked as beta while provider approval status may limit
  availability for third-party users.
- **Remote backup management**: list, import, and delete remote backups where
  the provider supports it, plus per-row loading state for manual remote uploads.
- **Backup restore workflow**: upload a Nibbly backup ZIP and restore it from
  the dashboard.
- **Clean dashboard routes**: dashboard navigation now uses clean `/admin/dashboard`
  URLs with hash routes for tabs and settings subtabs.
- **FTP/FTPS support**: remote target for classic hosting FTP users, including
  passive mode and FTPS toggle.

### Changed
- **Backup archive naming**: generated ZIP filenames now include the site domain
  directly, without the previous `site-` prefix.
- **Remote storage layout**: remote uploads are placed in a per-site subfolder
  under the configured remote path to avoid collisions between multiple sites.
- **Backup settings UI**: local backups are shown directly below the manual
  backup/restore actions; scheduled backup settings, remote targets, and cron
  setup are grouped more clearly and respect light/dark mode.
- **Settings navigation**: the password tab is now "My Account" / "Mein Konto";
  settings subtabs no longer wrap and have stable hash routes.
- **Admin translations**: backup/remote strings and selected error messages are
  available across all bundled admin languages.
- **Deploy behavior**: website mirrors use the documented `--only-newer` option
  for "local newer wins" behavior.

### Migration notes
- Existing `admin/config.php` files keep their current `NIBBLY_VERSION` value
  until manually updated or regenerated by setup.
- Installations that use scheduled backups need a real server cron task pointing
  at `cli/backup.php --action=run`.
- SFTP/SCP targets require the PHP `ssh2` extension on the hosting server.
- FTP/FTPS targets require the PHP FTP extension.
- Dropbox, Google Drive, and Microsoft OneDrive one-click connection flows may
  be limited while the central OAuth apps are still in provider beta/testing or
  unverified-publisher status. Other remote target types do not depend on those
  provider approvals.

### Changed files
- `.gitignore`
- `AI-AGENT-GUIDE.md`
- `README.md`
- `admin/api.php`
- `admin/config.example.php`
- `admin/dashboard.php`
- `admin/index.php`
- `admin/setup.php`
- `admin/style.css`
- `admin/lang/cs.json`
- `admin/lang/de.json`
- `admin/lang/en.json`
- `admin/lang/es.json`
- `admin/lang/fr.json`
- `admin/lang/it.json`
- `admin/lang/pl.json`
- `admin/lang/pt.json`
- `admin/lang/tr.json`
- `architecture.md`
- `cli/README.md`
- `cli/backup.php`
- `css/nibbly-admin-components.css`
- `includes/backup-helper.php`

## [1.1.0] — 2026-04-27

### Added
- **Events trash**: events are now moved to a trash collection inside
  `content/events.json` instead of being deleted immediately. Restore or empty
  via the new trash view (mirrors the Pages trash workflow).
- **Branding settings**: separate Favicon and Logo fields, plus a 3-way header
  display selector (favicon / site name / both) shown when no custom logo is
  set. Sectioned form layout (Site identity / Admin interface).
- **Image manager — drag-and-drop upload**: a footer dropzone with explicit
  upload button, replacing the toolbar-only button. Drop a file anywhere in
  the dropzone or click to browse.
- **Image manager — pre-selection**: opening the image manager from a field
  with an existing value pre-selects that image automatically.
- **Clear-X on image-path inputs**: every image path input (favicon, logo)
  now has a small × at the right edge to empty the field with one click.
- **Events list**: Title / Date / Location / Status table with hover actions
  (Edit / View / Duplicate / Trash). Status auto-derived from the event date
  (Upcoming / Today / Past / Draft).
- **Messages list**: Sender / Subject / Received table with hover actions
  (View / Delete). Unread messages rendered in bold.
- **Per-event editor view**: editing a single event now opens a dedicated
  view with Back / Save / Move-to-Trash, parallel to the Pages editor.
- **Inline mail-detail view**: replaces the modal dialog; consistent with
  the Pages and Events editor pattern.
- **Setup wizard**: writes the extended settings schema (top-level `favicon`,
  `branding.logoDisplay`).
- **CLAUDE.md rule**: page-specific styles must live in `css/page-{slug}.css`;
  `.page-*` selectors are no longer allowed in `style.css` / `components.css`.

### Changed
- **Site header**: site name is shown next to the logo when no custom logo
  is set; CSS truncation handles long names. A `branding.logo` value pointing
  at the favicon is treated as "no logo set" for migration safety.
- **Topbar layout**: on wide viewports the `View Site` button is right-
  aligned with `.admin-container`'s inner edge instead of floating at the
  far edge of the screen.
- **Admin sidebar**: sticky to the viewport bottom so the bottom block
  (Settings / Backup / Logout) sits at the bottom on tall screens.
- **Sidebar nav hover**: now uses `--nb-primary-subtle` for clear contrast
  on the blue sidebar background.
- **Admin lang files**: synchronised to 443 keys across all 9 languages
  (en / de / es / fr / it / pt / pl / cs / tr).

### Removed
- Dead `.mail-item*`, `.mails-header`, `.mails-actions` CSS (~90 lines).
- Obsolete `events.confirm_delete` translation key (replaced by the
  trash workflow, no confirm needed).

### Migration notes
- Existing installations keep working unchanged. If `content/settings.json`
  has `branding.logo` pointing at the favicon path, it is treated as "no
  logo set" and the new 3-way display selector takes effect.
- The `NIBBLY_VERSION` constant is set in the generated `admin/config.php`.
  Existing installations from 1.0.0 will still show "1.0.0" until the
  `config.php` is regenerated or the line manually updated to `1.1.0`.

## [1.0.0] — Initial release

- Flat-file PHP CMS with inline editing, no database, no build tools.
- Page templates with `editableText()`, `editableHtml()`, `editableImage()`,
  `editableLink()` helpers.
- Admin dashboard with Pages, News, Events, Messages, Settings, Backup tabs.
- Multi-language support (9 admin languages).
- Page scaffolding CLI (`cli/make.php`) and HTML-to-Nibbly converter
  (`cli/convert.php`).
