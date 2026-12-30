# Upgrading Nibbly

Read every section between the installed version and the target version, oldest
first. Installations before 2.0.0 start with [Upgrading to 2.0.0](#upgrading-to-200).

## Upgrading from 2.19.0 to 2.19.1

Update the core together and merge the new root `.htaccess` rules with any
site-specific redirects and access restrictions. Keep the existing configuration,
content and media. No data migration is required.

For customized templates, merge the translated navigation labels in
`includes/header.php` and `includes/footer.php`. The footer should build
`NB_ADMIN_BASE_URL` from `$basePath . 'admin/'` and resolve the login URL
against `window.location.href`. Follow the [routing checks](ROUTING.md#required-verification)
under the actual installation path, including preview, dashboard return and logout.

New installations with Polish selected get Polish starter content. Existing
sites keep their own pages, menus and forms. Review their Polish text in the
dashboard and preserve any custom translations.

## Upgrading to 2.19.0

Check **System status** on the target site before uploading a backup ZIP.
The [recommended minimum for hosted sites](ROUTING.md#hosting-upload-limits)
is **256 MB per file** (`upload_max_filesize = 256M`, `post_max_size = 272M`).
Keep higher limits in place. Upgrading Nibbly leaves hosting settings unchanged.

Install the complete core together, including `includes/backup-archive.php`, `includes/backup-editorial.php`, `includes/backup-schedule.php`, `includes/media-config.php`, the shared helpers, dashboard, translations, handbook and both cron entry points. Preserve all site-owned files and existing backups. No migration or cron change is required. Leave the editorial schedule off until you have tested a restore on a copy. See [Editorial archives and recovery](AI-AGENT-GUIDE.md#editorial-archives-and-recovery).

Include the new dashboard scripts, image styles, menu and element transfer helpers, and the complete `includes/ai/drawthings/` folder. Keep `content/element-templates/` with the site's private editor data. For WebP or GIF sharing previews, enable PHP GD with the relevant decoder and JPEG support, and allow writes to `assets/images-sizes/`.

The existing provider remains the default. On localhost, set up and activate a local connection separately. The optional Draw Things gRPC bridge requires Python 3.10+, PHP `proc_open` and the [local setup steps](AI-AGENT-GUIDE.md#local-ai-connection). Recreate the virtual environment on each machine. Keep `local-only/`, credentials and model files out of uploads. Masked edits keep the original canvas in PNG, even if a style requests trimming, transparency or WebP.

Set the optional project ID on both sites before creating an archive for transfer. Use matching Nibbly versions, languages and templates. Select remote destinations separately. Exact restore removes later additions in the selected profile, including supported media only when present in the profile. Check the removal list and keep the full safety backup.

For rollback, disable the editorial schedule and restore the previous core as one unit. Preserve the current site data, private files and both backup pools. Version 2.18.0 ignores the editorial schedule and ZIP names. Keep the ZIPs for a matching profile-aware installation. Review the impact on newer live data before restoring any full archive.

## Upgrading from 2.17.4 to 2.18.0

1. **Back up and deploy the complete core together.** Keep a restorable copy of the current code, content, configuration and media. Preserve site-owned templates, hooks, styles, `admin/config.php`, `content/`, uploaded media and private credentials. Include the root `VERSION`, new `includes/pdf-preview.php`, updated `includes/project-files.php`, admin API and dashboard, all nine language files, handbook, core CSS, `js/image-manager.js` and `js/page-tools.js`. Refresh cached dashboard assets. Existing posts and PDFs need no manual conversion. PHP 8.1 remains the minimum.

2. **Choose a renderer if you want covers.** Check the PHP runtime serving the dashboard. A working command-line installation alone does not establish that the web process can render a PDF.

   - **Imagick** must be able to read PDFs and write WebP. Check that the PDF delegate is available and permitted under the host's policy.
   - **Poppler with GD** is the fallback. PHP needs `proc_open`, temporary files, PNG decoding and WebP encoding. Nibbly looks for an executable `pdftoppm` in `/usr/bin`, `/usr/local/bin` or `/opt/homebrew/bin`. The Poppler process has a ten-second timeout per PDF.
   - Without either renderer, uploads still work. A protected or unreadable PDF can also fail to render. Check the original and the host configuration before retrying. An unsuccessful refresh preserves the existing preview.

3. **Check storage and access.** PHP needs permission to create or write a real directory named `document-previews` beside the documents directory, normally `assets/document-previews/`. A symlink for the preview directory is rejected. Allow the web server to serve WebP files there. If document access is restricted, apply equivalent access rules to the covers. A first-page image can reveal document contents. The directory is ignored by Git and classified as seed media. Preserve it across deployments or regenerate missing covers.

4. **Backfill only the PDFs you need.** New uploads and PDFs imported from ZIPs attempt rendering automatically. For older files, open **Media Library** and choose **Create PDF preview** or **Regenerate PDF preview**. For several documents, select them and choose **PDF preview**. The batch also replaces existing covers, skips non-PDFs and works without ZIP support. ZIP import and download still require ZIP support. Confirm the cover and original link in the enlarged view.

5. **Use previews in site templates if desired.** For a template one directory below the project root, the following example keeps the PDF accessible when no cover exists. Adjust the include path and the example URL for the site.

   ```php
   <?php
   require_once __DIR__ . '/../includes/pdf-preview.php';
   $pdfUrl = $basePath . 'assets/documents/report.pdf';
   $cover = nibblyPdfPreviewUrl($pdfUrl);
   ?>
   <a href="<?= htmlspecialchars($pdfUrl, ENT_QUOTES, 'UTF-8') ?>">
       <?php if ($cover !== ''): ?>
           <img src="<?= htmlspecialchars($cover, ENT_QUOTES, 'UTF-8') ?>" alt="">
       <?php endif; ?>
       Open report (PDF)
   </a>
   ```

   Use a local path such as `assets/documents/report.pdf`, `../assets/documents/report.pdf` or `/assets/documents/report.pdf`. The helper looks up an existing cover and adds a cache version to the URL. It returns `''` for an unavailable cover, missing source or unsupported URL. Page views never trigger rendering.

6. **Review post workflows and integrations.** Duplicates are hidden drafts with independent IDs. Check the date, schedule, canonical URL and slug before publishing a copy. Editing a published title alone leaves its slug intact. If changing the address deliberately, check inbound links and arrange redirects where needed. Existing posts do not need a bulk rewrite.

   Custom dashboard clients can continue using the existing authenticated API. Use POST with the session and CSRF token for writes to `admin/api.php`.

   | Integration | What to handle |
   | --- | --- |
   | PDF upload and listing | A successful upload can return `pdfPreviewCreated: false`. Treat `thumb` as optional on PDF entries. Keep the original file link. |
   | `generate-pdf-preview` | Send `filename` relative to the documents directory. The toolbar sends one request per PDF. Handle each result independently. |
   | `duplicate-news` | Send `source` using the list item's `duplicateSource` when present, otherwise its `id`. Open the returned `id` and `slug` as a new draft. |
   | `load-news-config` and `save-news` | Respect `reservedSlugs`. New or changed slugs that collide with an alias are rejected. An omitted or empty slug uses the updated title conversion. Read back the saved address. Preserve `slugFollowsTitle` on automatic drafts and clear it for a manual override. |

7. **Verify staging before rollout.** Confirm that `nibblyVersion()` and the dashboard show `2.18.0`. Test a multi-page PDF, a mixed selection, a duplicated post and an existing published link. Check that a guest cannot open the duplicate. For rollback, restore the previous core as a unit and reconcile any content edited since the backup before restoring site data.

## Upgrading from 2.17.2 or 2.17.3 to 2.17.4

1. Deploy the complete core using your usual update procedure. Preserve site-owned templates, configuration, content, media and private credentials. Existing posts, galleries and newsletter lists require no manual conversion.
2. On sites with the Newsletter module enabled, its settings are now under **Settings → Newsletter**, directly after **Email**. To enable manual post delivery, select **Mailing list for individual posts** and save. Editors can then review a published post and approve delivery under **Page Tools → Newsletter Delivery**. Leaving the list empty keeps this feature off.
3. Notification history is stored per account in `content/notification-history.json` and is created on demand. PHP needs write access to `content/`. History is limited to 50 entries per account and expires after 24 hours.
4. To add local preview images to existing YouTube blocks, run `php cli/youtube-posters.php VIDEO_ID [VIDEO_ID ...]` with the desired video IDs. Include the resulting images under `assets/images/youtube/` when deploying the site's media.

## Upgrading from 2.17.1 to 2.17.2

Patch release. Deploy the complete core; the only runtime change is `router.php`, the router of PHP's built-in development server. Existing content, configuration, and backups require no migration.

## Upgrading from 2.17.0 to 2.17.1

Patch release. Deploy the complete core, including the updated handbook chapters under `includes/handbook/`, `includes/ai/nibbly-map.php`, `includes/backup-helper.php`, and all nine dashboard translation files under `admin/lang/`. Existing content, configuration, and backups require no migration.

## Upgrading from 2.16.1 to 2.17.0

Feature release. Sites on the core post template without issue covers only need step 1. Sites with their own post template, and sites that show an issue cover, have work to do in steps 2 and 3. Content files require no migration.

1. **Deploy the complete core**, including the new `js/block-detect.js`, `js/svg-icon-player.js`, `js/icon-animations/`, `includes/block-renderers/embed.php` and all nine language files under `admin/lang/`.
2. **Sites with their own `{lang}/news-post.php`:** the news editor now offers the side column and the title image layouts "Narrow, text flows around" and "Full width" only where the post template says it renders them. Without a declaration the dashboard, the Visual Editor and Page Tools only offer to show or hide the title image. Declare what your template implements in the new site-owned file `includes/site-news.php`:

   ```php
   <?php
   return ['post' => ['supports' => ['aside' => true, 'imageLayouts' => ['column', 'full']]]];
   ```

   Leave out what the template does not render. Stored `aside`, `sidebar` and `imageLayout` values are kept either way. The file is preserved by core updates and included in backups.
3. **Sites that show an issue cover (`cover`):** the cover is no longer a core post field. The core template `includes/news-post.php` no longer prints it, the `.news-post-page__cover*` rules left `css/components.css`, and the dashboard panel is gone. A stored `cover` stays in the post file and survives saves. To keep using it:
   - Declare it as a post field of the site in `includes/site-news.php` (next to `supports`, if present):

     ```php
     <?php
     return ['post' => [
         'supports' => ['aside' => true],
         'fields' => [
             ['key' => 'cover', 'type' => 'image', 'label' => ['en' => 'Issue cover', 'de' => 'Cover der Ausgabe'],
              'fields' => [['key' => 'label', 'label' => 'Issue', 'placeholder' => '2/2026'], ['key' => 'alt', 'label' => 'Alt text']]],
         ],
     ]];
     ```

   - Render it in your own `{lang}/news-post.php` and keep `data-news-field="cover"` on the image so the Visual Editor can replace it.
   - Copy the former `.news-post-page__cover*` rules from the 2.16.1 `css/components.css` into your own stylesheet if your template relied on them.

   Sites on the core template that stored covers need their own post template to show them again.
4. **Custom templates without `includes/footer.php`:** load `js/block-detect.js` before `js/inline-editor.js` if the Visual Editor should offer **Detect blocks**. To draw the website admin bar without waiting for the settings request, set `window.NB_ADMIN_BRANDING = {logo, name, showBranding}` as `includes/footer.php` does; without it the bar keeps the previous behaviour.
5. **Integrations using `save-news`:** `cover` is only accepted when the site declares it (step 3); other undeclared keys are dropped as before. Posts accept the block types `soundcloud` and `embed`. The index cache `content/news/.index-cache.json` is rebuilt on the first request.

New and optional: the `embed` block (Spotify, Mixcloud, Dailymotion; the player loads after a click, like videos), Vimeo links in the video block, and 40 bundled animated SVG icons. Their licences are listed in `THIRD-PARTY-NOTICES.md`.

## Upgrading from 2.16.0 to 2.16.1

Deploy the complete core, including its editor scripts, stylesheets and dashboard translations. Existing content can be used as stored.

External web links now open in a new tab by default and suppress the referrer, including when rendering older rich text. To keep an external link in the current tab, clear **Open in a new tab** in the link dialog and save. Formatting cleanup is an explicit editor action and can be undone.

## Upgrading from 2.15.0 to 2.16.0

1. Deploy the complete core and set **Settings → News → Publication time zone** to your editorial time zone. The default is UTC. Changing the zone reinterprets the stored local times.
2. Review existing future-dated posts. They now go online at their scheduled minute, including through direct links, search, feeds and the sitemap. A date without a time means local midnight. Undated imports keep their previous visibility. Drafts require an explicit publication or scheduling action.
3. For integrations, the new `publishTime` field uses local `HH:MM` and is optional. Existing clients can omit it when saving a post to preserve its stored time. Newly assigned slugs must be unique within the language of the post.

Existing content files require no migration. Scheduled posts are released on request without a cron job.

## Upgrading from 2.14.0 to 2.15.0

Backwards-compatible feature and UI release. Existing content and backups remain unchanged without manual migration.

1. **Deploy the complete core**, including the new [js/format-review.js](js/format-review.js), updated [css/rich-editor.css](css/rich-editor.css), [admin/dashboard.php](admin/dashboard.php), [includes/footer.php](includes/footer.php), and all 9 language files under `admin/lang/`.
2. **Custom templates without `includes/footer.php`:** Sites whose templates do not include `includes/footer.php` only need `<script src="<?php echo $basePath; ?>js/format-review.js"></script>` before `js/inline-editor.js` if they want the optional HTML formatting review inside the Visual Editor.

## Upgrading from 2.13.3 to 2.14.0

Feature, editor-workflow, and security hardening release. Existing content and backups remain compatible without manual migration.

1. **Deploy the complete core**, including the updated `.htaccess` and `router.php` rules blocking `local-only/` and plaintext backup extensions (`*.orig`, `*.bak`, `*.old`, `*.swp`) as well as all 9 completed language files under `admin/lang/`. Remove any leftover `*.orig` or temporary backup files from your webroot before deploying.
2. **Configuration defaults** — `admin/config.example.php` sets `NIBBLY_DEV_LOGIN` and `NIBBLY_LOCAL_TOOLS` to `false`. The setup wizard writes `true` for both. Preserve the existing `admin/config.php` during upgrades. For local development, keep [Local Dev Login](AI-AGENT-GUIDE.md#local-dev-login) enabled so `admin` / `dev` remains available alongside the regular admin password. The media library's local tools are optional. Keep both flags disabled in production. Ensure `NIBBLY_SITE_URL` or `Settings → Search engines → Site URL` is configured on live sites so sitemap, feed, and OAuth callback URLs never depend on request headers.
3. **Click-to-activate external embeds:** Custom templates that do not include `includes/footer.php` must include `css/video-player.css` and `js/video-player.js` so deferred YouTube, Vimeo, and SoundCloud placeholders activate on click.
4. **Admin API updates:**
   - `load-settings` and `save-settings` now omit plaintext `email.smtpPassword` and `backup.web_cron_token`, returning `email.hasSmtpPassword` and `backup.hasWebCronToken` booleans instead.
   - `load-news-post`, `save-news`, `toggle-news-status`, `load-events`, `save-event`, and `delete-event` now return `revision` hashes and validate posted `revision` tokens (`HTTP 409` on conflict).
   - Authenticated `?logout=1` requests now require a valid `csrf_token` query/POST parameter.
   - `seo-bulk-*` job creation/execution/application actions require administrator role (`editor` users retain read-only catalog visibility).
5. **Custom news templates:** Templates calling `nibblyNewsFindPost($slug, $lang)` directly can pass `, nibblyAccessIsLoggedIn()` as the third argument to allow signed-in administrators/editors to preview `hidden: true` draft posts.

## Upgrading from 2.13.2 to 2.13.3

Small release with editor additions; all of them are optional and backwards compatible. No data
migration.

1. Deploy the complete core. Changed: `includes/content-loader.php`, `includes/menu-adapters.php`,
   `includes/menu-store.php`, `js/inline-editor.js`, `css/inline-editor.css`,
   `admin/dashboard/scripts/menus.php`, `admin/lang/*.json`; new `tests/list-limits-smoke.php`,
   `tests/list-limits-check.py` and `tests/list-limits-check.js` (CI only).
2. `editableListAttrs()` takes an optional fourth argument `['min' => n, 'max' => m]`; existing
   calls are unchanged. Footer link groups accept `'min'` / `'max'` in `supports`.
3. Lists whose items sit side by side are now reordered by the horizontal pointer position.
   Sites that styled the drop markers can also style `.drag-over-left` / `.drag-over-right`.

## Upgrading from 2.13.1 to 2.13.2

Patch release, no API or data format changes.

1. Deploy the complete core. Changed: `includes/content-loader.php`;
   `tests/icon-placement-check.js` (CI only).
2. Sites on 2.13.0 or 2.13.1 showed the icons of `renderFeatureGrid()` in black. They pick up
   the text colour again after the update; no content change is needed.
3. `renderIconSvg($key, $attributes)` now keeps the icon's own `fill`, `stroke` and stroke
   width when `$attributes` holds other attributes such as `class` or `aria-hidden`. A
   template that relied on getting a bare `<svg>` this way passes `fill` or `stroke` itself.

## Upgrading from 2.13.0 to 2.13.1

Patch release, no API or data format changes.

1. Deploy the complete core. Changed: `css/components.css`; `tests/browser-check.js` (CI only).
2. The AI disclosure label now keeps its size when a site stylesheet stretches all images of
   a container. A site that resized the label with its own `width` or `height` rule sets
   `--nb-ai-label-height` on the label or one of its ancestors instead.

## Upgrading from 2.12.0 to 2.13.0

Feature release. Existing content and backups keep working without changes.

1. Deploy the complete core. New: `css/icon-motion.css`, `js/useanimations.js`,
   `js/useanimations/`, `js/vendor/lottie-web/`, `js/icon-placement.js`,
   `includes/page-history.php`. The bundled icon set (`includes/default-iconset.json`) gains
   29 `useanimations-*` icons; site icon sets in `content/settings/iconset.json` are untouched.
2. A template with its own footer instead of `includes/footer.php` needs two lines to animate
   icons: `<link rel="stylesheet" href="<?php echo $basePath; ?>css/icon-motion.css">` and
   `<script type="module" src="<?php echo $basePath; ?>js/useanimations.js"></script>`.
3. Custom templates that render icons can pass a placement's playback through:
   `renderIconSvg($item['icon'], 'aria-hidden="true"', $item['iconPlayback'] ?? [])`. Add
   `data-nb-icon-host` to a card if its whole area should trigger the icon's hover.
4. Page history keeps the configured `MAX_BACKUPS` count until an admin selects calendar tiers
   under **Backup**. Protected versions are recorded in `backups/page-history/`; include that
   folder wherever `backups/` is copied or restored. Each page is cleaned up on its next save.

## Upgrading from 2.11.1 to 2.12.0

Version 2.12.0 makes the media library faster with large libraries. No data migration.

1. Deploy the complete core. Changed: `.htaccess`, `admin/api/bootstrap.php`,
   `includes/media-sizes.php`, `js/image-manager.js`; new `tests/media-listing-smoke.py` (CI only).
2. Sites with their own `.htaccess`: merge the new `mod_deflate` block near the top. It is wrapped
   in `IfModule` and does nothing where the module is missing.
3. `list-media` items gain `thumb` (public path of the smallest responsive size); `sizes` keeps its
   meaning. Admin API answers of 32 KB and more may now arrive gzip-compressed
   (`Content-Encoding: gzip`), which browsers and HTTP clients that send `Accept-Encoding: gzip`
   handle themselves.
4. Libraries that were imported or filled before responsive sizes existed: run
   `php cli/media-sizes.php --action=status`, then `--action=generate`, and upload
   `assets/images-sizes/`. Without them the library shows the full files as before.

## Upgrading from 2.11.0 to 2.11.1

Patch release, no API or data format changes.

1. Deploy the complete core. Changed: `admin/api/media-operations.php`,
   `includes/media-web-version.php`. New: `cli/media-originals.php`,
   `tests/media-originals-smoke.py` (CI only).
2. Images uploaded into library folders with a web version before this release may have their
   original in the root of `assets/images-originals/`. Check and repair from the project root:
   `php cli/media-originals.php --action=status`, then
   `php cli/media-originals.php --action=repair`. Originals whose name exists in several
   folders are listed as "ambiguous" and stay where they are; move those by hand. On hosts
   without a shell, run the tool on a local copy and upload `assets/images-originals/`.

## Upgrading from 2.10.0 to 2.11.0

Install the complete updated core and merge the access rule for `local-only/` from
`.htaccess`. Existing installations keep their paths. Preserve any site-owned
`content/project-files.json` when updating Nibbly. Replace the logic of local copies of
`deploy.sh` with the new example and transfer their site-specific connection settings.
An old script continues to mirror the working copy. Start with the local and FTPS previews.
Use the host inventory to review files from older deployments before any manual removal.
Keep prior backups until a restore has been verified with the site's additional folders
and private files. See [Publication and recovery](AI-AGENT-GUIDE.md#publication-and-recovery).

## Upgrading from 2.9.0 to 2.10.0

Version 2.10.0 adds batch actions and ZIP archives to the media library and contains the fixes
listed in the changelog. All API changes are additions; no data migration is needed.

1. Deploy the complete core. New: `admin/api/media-operations.php`,
   `tests/media-bulk-zip-smoke.py` and `tests/media-bulk-check.js` (CI / local only). Changed:
   `admin/api/media.php`, `admin/api/routes.php`, `admin/lang/*.json`, `js/image-manager.js`,
   `css/image-manager.css`, `includes/handbook/chapters/images.*.php`, the handbook images
   `includes/handbook/img/{de,en}/media.webp`, and from the fixes `admin/api/ai.php`,
   `admin/setup.php`, `admin/style.css`, `css/ai-copilot.css`, `css/style.css`,
   `includes/access-guard.php`, `includes/ai/copilot-context.php`, `includes/public-strings.php`.
2. New API actions `bulk-media`, `zip-media` and `unzip-media` (POST with CSRF token, same rights
   as the single-file media actions). The single-file actions `move-media`, `delete-media`,
   `restore-media`, `delete-media-trash` and `upload-media` keep their requests and responses;
   they now refuse symbolic links and directories as source files.
3. ZIP download and import need the PHP extension `zip` (also used by backups). Without it the
   media library hides both ZIP actions; check with `php -m | grep zip`.
4. ZIP import writes into a private temporary folder (`sys_get_temp_dir()`, else `backups/`) and
   removes it after the request. Large archives need `upload_max_filesize` / `post_max_size` to
   match (Nibbly accepts archives up to 512 MB).

## Upgrading from 2.8.5 to 2.9.0

Version 2.9.0 adds the optional newsletter module. It is switched off by default; existing sites
change nothing until an admin switches it on under Settings → Modules. No data migration is needed.

1. Deploy the complete core. New: `includes/newsletter.php`, `api/newsletter.php`,
   `cli/newsletter.php`, `admin/api/newsletter.php`, `admin/dashboard/scripts/newsletter.php`,
   `includes/block-renderers/newsletter.php`, `includes/handbook/chapters/newsletter.*.php`,
   `tests/newsletter-smoke.py` (CI only). Changed: `admin/dashboard.php`, `admin/style.css`,
   `admin/api/routes.php`, `admin/api/bootstrap.php`, `admin/api/settings.php`,
   `admin/dashboard/scripts/{bootstrap,navigation,settings}.php`, `admin/lang/*.json`,
   `api/SmtpMailer.php`, `css/components.css`, `includes/block-types.php`,
   `includes/block-icons.php`, `includes/handbook.php`, `includes/ai/nibbly-map.php`.
2. To use it: switch the module on, set the website address (Settings → Branding → Search
   engines; links in mails need it) and choose the delivery under Settings → Newsletter.
3. Runtime data is written to `content/newsletter/`. The folder is covered by the existing
   protection of `content/` and by full backups; on nginx hosts check the security status as usual.
4. For scheduled campaigns and reminders set up one cron job per minute:
   `php /path/to/site/cli/newsletter.php`, or call the web cron address shown under Settings →
   Newsletter. Without it, campaigns are sent while the dashboard is open.
5. Sites with their own `css/` overrides: the sign-up form uses the classes
   `.nibbly-newsletter-form`, `-field`, `-consent`, `-actions`, `-message` (`css/components.css`).

## Upgrading from 2.8.4 to 2.8.5

Version 2.8.5 adds a dashboard banner for a missing website address and tidies the warning
banners. No data migration is needed.

1. Deploy the complete core. Changed: `admin/dashboard.php`, `admin/dashboard/scripts/settings.php`,
   `admin/api/settings.php`, `admin/style.css`, `admin/lang/*.json`, `includes/seo-check.php`,
   `includes/seo-helper.php`, `includes/handbook/chapters/{login,security,settings}.*.php`;
   `tests/seo-check-smoke.php` (CI only).
2. The website address setting now only accepts `http://` and `https://` addresses. A stored
   value is not checked again until it is changed.
3. `NIBBLY_SITE_URL` in `admin/config.php` now also serves as the base for canonical links,
   hreflang and the sitemap when the website address setting is empty.
4. The system status reports an empty website address as a warning; sites with search engine
   checks show it until the address is set.

## Upgrading from 2.8.3 to 2.8.4

Version 2.8.4 is a security release for the login page. No data migration is needed, but
**password reset mails now need a configured site address**.

1. Deploy the complete core. New: `includes/site-url.php`, `includes/login-throttle.php`,
   `tests/login-security-smoke.php` (CI only). Changed: `admin/index.php`, `admin/setup.php`,
   `admin/config.example.php`, `includes/security-check.php`, `admin/lang/*.json`, `.gitignore`.
2. Set the public address of every live site, either under Settings → Branding → Search engines
   ("Site address", e.g. `https://www.example.com`) or in `admin/config.php`:
   `define('NIBBLY_SITE_URL', 'https://www.example.com');`. Without it, "forgot password" mails are
   not sent (the system check shows a warning, the PHP error log names the reason).
3. `content/login_attempts.json.lock` is created next to the counter file; the `content/` folder
   is already protected.

## Upgrading from 2.8.2 to 2.8.3

Version 2.8.3 is a patch release for the Visual Editor: every block bar starts with a label (type
name and a short hint), and the bar of a page section holding only a floated image block is
reachable again. No data migration is needed.

1. Deploy the complete core. Changed: `js/inline-editor.js`, `css/inline-editor.css`,
   `includes/handbook/chapters/edit-mode.*.php` and the handbook screenshots in
   `includes/handbook/img/`; `tests/visual-editor-check.js` (CI only).
2. Sites whose CSS styles the editor bars: the label (`.nibbly-editor-bar-label`) is 28 px high
   like the buttons and is hardened with `!important` like the bar itself; the bar of a floated
   section carries `editable-section-floated` and sits at the left edge.

## Upgrading from 2.8.1 to 2.8.2

Version 2.8.2 is a patch release for the Visual Editor and the dashboard: the HTML dialog of the
text toolbar uses the shared rich-text module, the comment list is grouped by post or page, and
four editor fixes ("Save & exit" from a post text, nested editable lists, the "Saved" toast after
a block or section change, the hidden image generator button). All defaults reproduce the previous
behaviour; no data migration is needed.

1. Deploy the complete core. Changed: `js/inline-editor.js`, `js/rich-editor.js`,
   `css/inline-editor.css`, `css/image-manager.css`, `admin/api/comments.php`,
   `admin/dashboard.php`, `admin/dashboard/scripts/comments.php`, `admin/style.css`,
   `admin/lang/de.json`, `admin/lang/en.json`, `includes/handbook/chapters/pages.*.php` and
   the handbook screenshots in `includes/handbook/img/`. New: `tests/visual-editor-check.py`,
   `tests/visual-editor-check.js` (CI only).
2. Comment list: the dashboard reads `targetTitle` and `targetUrl` from `load-comments`; both
   come from the core API, site code needs no change. The four new strings
   (`comments.group_count`, `comments.show_more`, `comments.show_less`,
   `comments.target_missing`) exist in German and English; other admin languages fall back to
   English until translated.
3. Sites with their own `includes/footer.php` keep the lines from 2.8.1 (`js/rich-editor.js`,
   `css/rich-editor.css` for logged-in admins): the HTML dialog of the text toolbar needs the
   module; without it the dialog falls back to the plain textarea.

## Upgrading from 2.8.0 to 2.8.1

Version 2.8.1 brings responsive image sizes with one central `<img>` renderer, media states, media
hooks and local tools in the media library, the unified block tools of the Visual Editor, a shared
rich-text module, dashboard search for posts, a photo credit per post and site maintenance tasks in
the system status. All defaults reproduce the previous behaviour; no data migration is needed.

1. Deploy the complete core. New: `includes/media-sizes.php`, `includes/media-states.php`,
   `includes/media-local-tools.php`, `includes/site-tasks.php`, `js/rich-editor.js`,
   `css/rich-editor.css`, `cli/media-sizes.php`. Changed, among others: `includes/footer.php`,
   `includes/content-loader.php`, `includes/media-web-version.php`, `includes/search-helper.php`,
   `includes/news-helper.php`, `includes/news-post.php`, `includes/system-status.php`,
   `includes/block-types.php`, `includes/block-renderers/*.php`, `admin/api/*.php`,
   `admin/dashboard/scripts/*.php`, `admin/lang/*.json`, `admin/style.css`, `css/*.css`,
   `js/inline-editor.js`, `js/image-manager.js`.
2. Responsive sizes: run `php cli/media-sizes.php --action=generate` once on the server so the
   existing library gets its 640 and 1280 px WebP copies in `assets/images-sizes/` (new uploads
   get them automatically). The folder is not versioned; add `assets/images-sizes/` and
   `assets/images-sizes-trash/` to the site's `.gitignore` or deployment excludes, like
   `content/media-dimensions.json` (pixel-size cache).
3. Sites with their own `includes/footer.php`: the core footer loads `js/rich-editor.js` and
   `css/rich-editor.css` for logged-in admins, and `js/audio-player.js` only when an audio block
   was rendered (`$GLOBALS['nibblyAudioRendered']`) or an admin is logged in. Copy those lines.
4. Site templates that print images: `editableImage()` and `editableImageSplit()` take an options
   array as a new last parameter (`sizes`, `class`, `lazy`); existing calls keep working.
   `nibblyImageTag($src, $alt, $options)` renders visitor images with `srcset`/`sizes`.
5. Optional: `NIBBLY_LOCAL_TOOLS` in `admin/config.php` (default `true` when missing) enables the
   "Show in Finder" / "Open" / "Copy local path" buttons of the media library on loopback requests
   only; it has no effect on a web host. Sites may add `includes/site-media-states.php`,
   `includes/site-media-hooks.php` and `includes/site-maintenance.php` (all optional).


Version 2.8.0 builds posts from blocks (gallery, kicker, cover, sidebar, footnotes, backups per
post), lets pages be moved with their subpages, restructures the page editor and adds nested
folders to the media library. All defaults reproduce the previous behaviour; posts stored as an
HTML string keep working, existing sites need no data migration and no configuration.

1. Deploy the complete core. New: `includes/block-renderers/gallery.php`, `includes/text-styles.php`,
   `js/lightbox.js`, `js/footnotes.js`. Changed, among others: `.htaccess`, `includes/footer.php`,
   `includes/content-loader.php`, `includes/news-helper.php`, `includes/news-post.php`,
   `includes/seo-helper.php`, `includes/block-types.php`, `includes/block-renderers/*.php`,
   `admin/api/*.php`, `admin/dashboard/scripts/*.php`, `admin/lang/*.json`, `admin/style.css`,
   `css/*.css`, `js/inline-editor.js`, `js/image-manager.js`.
2. Sites with their own `includes/footer.php`: the core footer loads `js/lightbox.js` and
   `js/footnotes.js` (both `defer`, only when the file exists). Copy those two lines if the site
   uses galleries, image lightboxes or footnotes.
3. `.htaccess`: one new block serves `.mjs` files with the JavaScript MIME type. Nginx and other
   servers add the type themselves if they serve ES modules.
4. Posts: a post may now carry `sections` and `aside` (block lists) instead of `content`; the
   dashboard converts a post on its first save in the new editor, the renderer accepts both. Site
   templates that read `$post['content']` directly switch to `nibblyNewsBodyHtml($post)`. Optional
   fields `subtitle`, `cover`, `sidebar`, `imageLayout` and `comments` stay empty until set. Text
   block styles come from `includes/text-styles.php`; a site adds its own in
   `content/text-styles.json` (label per language, CSS class) and styles the classes in its CSS.
5. Backups: every save of a post keeps the previous JSON in `backups/` (`news__{id}_{date}.json`),
   trimmed like page backups. Deployments that exclude `backups/` from version control keep doing
   so.
6. Moving a page (`Move / rename …` in the Page Settings) writes a 301 rule to
   `content/redirects.json` (created when missing) and rewrites internal links in
   `content/pages/*.json`, `content/news/*.json`, `content/footer.json` and `content/sidebar.json`.
   Sites that keep `content/redirects.json` under version control commit the new rule.
7. Media library: folders may contain folders up to five levels. Site code that lists media
   through `list-media` receives folder paths such as `2000/10`; `create-media-folder`,
   `delete-media-folder` and `move-media` take paths.
8. Page description and post excerpt may contain inline markup (`strong`, `em`, `a`, `sub`,
   `sup`). Site templates that print `$page['description']` or `$post['excerpt']` with
   `htmlspecialchars()` show the tags as text; print the excerpt through the core helpers or
   strip the tags with `nibblySeoTextFromHtml()`. Meta tags already receive the plain text.

## Upgrading from 2.6.0 to 2.7.0

Version 2.7.0 extends the News module (URL patterns, categories, tags, archive pages), adds full-text
search, an RSS feed, a timeline component and a comments and guestbook module, and widens the HTML
sanitizer's allowlist. All defaults reproduce the previous behaviour; existing sites need no data
migration and no configuration.

1. Deploy the complete core. New: `includes/news-helper.php`, `includes/news-archive.php`,
   `includes/search-helper.php`, `includes/search.php`, `includes/feed.php`, `includes/comments.php`,
   `api/comment-submit.php`, `js/comments.js`, `admin/api/comments.php`,
   `admin/dashboard/scripts/comments.php`, `cli/search-index.php`. Changed, among others: `route.php`,
   `.htaccess`, `includes/header.php`, `includes/content-loader.php`, `includes/news-post.php`,
   `includes/seo-helper.php`, `includes/html-sanitizer.php`, `includes/public-strings.php`,
   `admin/dashboard.php`, `admin/api/*.php`, `admin/dashboard/scripts/*.php`, `admin/lang/de.json`,
   `admin/lang/en.json`, `css/components.css`, `css/inline-editor.css`, `js/inline-editor.js`.
2. Sites with their own `includes/header.php`: the core header gained three lines, the template hook
   `$pageHeadExtra` before `</head>`, the feed link `nibblyNewsFeedHeadLink()` and the search form
   `nibblySearchForm()` (desktop navigation and mobile overlay, shown while `search.enabled` is on).
   Copy what you want from the core version; without the search form the search page still answers
   at `/search`.
3. `.htaccess`: one new rule routes date-based post URLs (`/2026/08/17/slug`) to `route.php` before
   physical year folders. Apache installations verify the routing as described in `ROUTING.md`
   (`python3 tests/routing-smoke.py --apache` and `python3 tests/news-routing-smoke.py --apache`).
4. Visible without configuration: `/news/{slug}/` with a trailing slash answers 301 instead of 200;
   `/feed.xml` and `/search` are active (switch off with `news.feed: false` and
   `search.enabled: false` in `content/settings.json`; a template or JSON page at the same path
   wins); `/news/{category}` lists an archive once `content/news-categories.json` exists;
   `/news/tag/…`, `/news/year/…` and `/news/decade/…` are reserved below the archive base. The
   comments module is on (`modules.comments`) but renders nothing until a template calls
   `nibblyCommentsRender()`; `search.*` and `comments.*` have no settings panel yet and are edited
   in `content/settings.json`.
5. Generated files: `content/search-index.json` (rebuilt after saving and on demand) and
   `content/comments-secret.json` (created once) are not to be versioned; both are in `.gitignore`.
   `content/comments/` holds the comments and is covered by backups like the rest of `content/`.
6. The dashboard's news list no longer carries the post text (`load-news` returns metadata only).
   Site scripts that read `newsData[i].content` load the post through `load-news-post&id=…`.

## Upgrading from 2.5.1 to 2.6.0

Version 2.6.0 adds the editorial guide at `/admin/handbook` and makes Pop the default theme of
new installations. The Icon Manager gets an icon style and a stroke width (global and per icon);
existing icons are detected and shown as before. No manual step is needed; existing sites keep their look.

1. Deploy the complete core. New: `admin/handbook.php`, `includes/handbook.php`,
   `includes/handbook/` (chapters, styles, screenshots), `includes/theme-defaults.php`. Changed:
   the dashboard, the login page, the settings API, `admin/setup.php`, `includes/footer.php`,
   `includes/backup-helper.php`, `js/inline-editor.js`, `css/inline-editor.css`, `admin/style.css`
   and `admin/lang/*.json`. A site with its own `includes/footer.php` gets the admin-bar link to the
   guide only once its footer is updated from the core version.
2. Theme defaults. A saved `theme` with a `preset` key keeps everything it stores. A saved `theme`
   without `preset` (every installation set up before this release that never saved Settings →
   Design) keeps Soft and `#3858e9`; the first save under Settings writes `preset: "soft"`
   explicitly. Only installations without any saved theme now start with Pop.
3. The guide is on by default. To hide it, switch off Settings → Modules → Handbuch
   (`modules.handbook: false`). A site that had its own guide at `/admin/handbuch` (for example a
   site-specific `admin/handbuch.php`) can move its site-specific chapters to
   `includes/site-handbook/` (see `AI-AGENT-GUIDE.md`, "Editorial Guide") and drop the old files.
4. Developer tooling: `tests/handbook-screenshots.py` needs Playwright
   (`cd tests && npm install && npx playwright install chromium`).

## Upgrading from 2.5.0 to 2.5.1

Version 2.5.1 is a compatible release: the settings get their own second sidebar with a search
field, the total reset moves to the end of the backup page, and several settings layouts are
tidied. No manual step is needed.

1. Deploy the complete core. Changed: the dashboard (`admin/dashboard.php`,
   `admin/dashboard/scripts/*`, `admin/style.css`), `admin/setup.php`, `includes/ai/nibbly-map.php`
   and `admin/lang/*.json`.
2. The total reset is no longer a settings section; it is the folded section at the end of the
   backup page. Instructions for editors that point to "Settings → Danger zone" need updating.

## Upgrading from 2.4.3 to 2.5.0

Version 2.5.0 adds the People module with Person and Team blocks, a Menus & Footer editor, own
pages for events and people, trash for news and people, website languages in the dashboard, a
WordPress-style writing view for pages, news, events and people with a highlighted HTML code view,
and one language switch in every editor. Two steps need attention: contact pages (step 3) and the
new content folders (step 4).

1. Deploy the complete core. New files: `admin/api/people.php`,
   `admin/dashboard/scripts/{languages,menus,page-writing,people}.php`,
   `includes/{people,person-page,event-page,public-strings,site-languages,menu-store,menu-adapters,block-icons}.php`,
   `includes/block-renderers/{person,team}.php` and the starter images in
   `assets/images/starter/`. Changed: the dashboard, `admin/style.css`, `admin/api/*.php`,
   `includes/content-loader.php`, `includes/header.php`, `includes/footer.php`, `route.php`,
   `includes/seo-helper.php`, `includes/default-iconset.json`, `css/*.css`, `js/*.js` and
   `admin/lang/*.json`.
2. Removed files: `includes/contact-form.php`, `includes/pricing-contact-form.php`,
   `api/contact.php` and `api/smtp-config.example.php`. Delete them on the server if your
   deployment does not remove files. A leftover `smtp-config.php` stays blocked by `.htaccess`
   and the dev router.
3. Contact pages. Every public form is now a JSON form, and a page no longer gets a form because
   of its slug (`contact`, `kontakt`, `contacto`). Add `"form": "contact"` (or the id of your form
   in `content/forms/`) to the JSON of each page that should show a form below its sections.
   Custom templates that included `includes/contact-form.php` must render a JSON form instead.
4. New content stores appear on first use and must be writable by the web server and included in
   backups like the rest of `content/`: `content/people.json` (People module),
   `content/menus.json` (Menus & Footer, written on the first save) and `content/news-trash/`
   (deleted news posts). Deleting a news post now moves it there; the API action `delete-news`
   is replaced by `trash-news`, `list-news-trash`, `restore-news`, `delete-news-permanent` and
   `empty-news-trash`.
5. New URLs: `/events/{id}` and `/people/{slug}` (with a language prefix for other languages)
   show an event or a published profile. They only answer when the event or profile exists, so a
   page at such a path keeps working. Event card titles and person card names now link there
   (the external event link stays in the card footer); both appear in `sitemap.xml`. Templates
   with their own event or person markup can link to `nibblyEventPath()` and `nibblyPersonPath()`.
6. Dashboard. The People and Menus & Footer items can be switched off under Settings → Modules
   (`modules.people`, `modules.menus`). Settings → Menus moved to Menus & Footer (old links
   redirect). The page editor's language and page selects in the top bar are gone; every editor
   has a language switch top right instead. New news versions in another language start as
   drafts.
7. Site CSS. Text sizes, spacing and containers in `css/style.css` and `css/components.css` are now
   in rem and the root size grows above a 1600 px viewport; `.content-inner` is wider
   (`--container-content: 60rem`). Check site styles that relied on the old pixel values.

## Upgrading from 2.4.2 to 2.4.3

Version 2.4.3 is a compatible release: large image uploads get a web version, the image upload
limit is a setting, and the PHP upload limit is shown and named. No manual step is needed.

1. Deploy the complete core. New: `includes/media-web-version.php`; changed: `admin/api.php`,
   `admin/api/media.php`, `admin/api/bootstrap.php`, `admin/api/settings.php`,
   `js/image-manager.js`, `css/image-manager.css`, `includes/system-status.php`, the dashboard,
   `.htaccess` (a commented upload-limit example only) and `admin/lang/*.json`.
2. A new folder `assets/images-originals/` (and `assets/images-originals-trash/`) appears next
   to `assets/images/` when the first large image is uploaded; the web server must be able to
   create it (same rights as `assets/images/`). Include it in deployments and backups like the
   images folder; the `-trash` rule in `.htaccess` already keeps the trash folder private.
3. Uploads of JPEG, PNG or WebP files that are larger than 400 KB or wider than the configured
   longest side are stored as `<name>.webp`; the API's `upload-media` response and the library
   return that name, so code that assumed the uploaded extension must use the returned `name`
   and `path`. Files already in the library are not touched. Set `media.webVersion` to `false`
   to store uploads as they are.
4. The image limit defaults to 20 MB (was 5 MB). PHP still caps uploads through
   `upload_max_filesize` and `post_max_size` (often 2M/8M); the system status shows both, the
   library shows the lower one, and `.htaccess` has a commented `php_value` example for Apache
   module hosts (PHP-FPM hosts use `.user.ini` or the hosting panel). Re-encoding a 15 MB photo
   needs memory: Nibbly raises `memory_limit` for the request when the server allows it and
   otherwise stores the upload unchanged.
5. The development server uses the CLI `php.ini`. To test large uploads, run
   `php -d upload_max_filesize=256M -d post_max_size=272M -S localhost:3000 router.php`.

## Upgrading from 2.4.1 to 2.4.2

Version 2.4.2 is a compatible release: a sixth dashboard theme (Pop), three local fonts, a
text-size setting and two small admin fixes. No manual step is needed.

1. Deploy the complete core, including `admin/fonts/`. Three font files are new
   (`ibm-plex-sans-variable-*.woff2`, `atkinson-hyperlegible-next-variable-*.woff2`,
   `public-sans-variable-*.woff2`) and `admin/fonts/geist-variable.woff2` is gone; delete it on
   the server if your deployment does not remove files. `THIRD-PARTY-NOTICES.md` lists the
   licences (SIL Open Font License).
2. Theme settings. `theme.preset` accepts `pop` in addition to `soft`, `classic`, `paper`,
   `studio` and `console`; `theme.font` accepts `plex`, `atkinson` and `public` and no longer
   `geist` (a stored `geist` reads as `plex` until the settings are saved again); the new key
   `theme.fontSize` (`small`, `default`, `large`, default `default`) scales the dashboard's type
   steps through `--nb-font-scale`. An installation without the key keeps the default size.
3. Site CSS that targets admin chrome. The topbar breadcrumb now uses `--nb-topbar-text-muted`;
   the Pop theme paints the sidebar with `--nb-sidebar-gradient` (built from `--nb-sidebar-bg`,
   so a custom sidebar colour keeps the gradient). Nothing changes for the other themes.

## Upgrading from 2.4.0 to 2.4.1

Version 2.4.1 is a compatible release of fixes: visit counting no longer depends on a site's
`includes/header.php`, the media library preselects the clicked image, editable button links
keep their layout, the sidebar's collapse button got its panel icon, and the agent status in the
AI settings stays visible. No manual step is needed.

1. Deploy the complete core. `route.php`, `index.php`, `router.php` and
   `includes/analytics-helper.php` changed: the router schedules the visit count as a fallback at
   the end of the request, so a site whose header file lacks `nibblyAnalyticsTrack()` counts
   visits from now on. Nothing is counted twice; error pages (404) are no longer counted.
2. Sites that ship their own `includes/header.php` should still rebase it on the core file when
   convenient: the header also renders the SEO tags, the theme attributes and the admin bar.
3. Buttons. Primary buttons now carry their hover in the fill colour (a brief lift, then a settle)
   and the glow is a sheen over that colour, so "Glow" off removes sheen, shadows and text shadow
   from real buttons and the preview alike. Site CSS that set `background` on `.btn-primary` or
   `.nb-btn--primary` should set `background-color` instead and leave `background-image` to the
   sheen token (`--nb-primary-sheen`, `none` in Studio and Console). The hover colours and timing are
   tokens (`--nb-hover-lift`, `--nb-hover-settle`, `--nb-hover-tint`, `--nb-duration-hover-in`,
   `--nb-duration-hover-out`, `--nb-ease-overshoot`).

## Upgrading from 2.3.2 to 2.4.0

Version 2.4.0 is a compatible release: the dashboard got five themes, one base colour with
derived tints, density and font settings, a collapsible sidebar, editable semantic colours and
several bypass links for maintenance mode. The documented admin API is unchanged. No manual
step is needed; saved settings keep working.

1. Deploy the complete core. New core files: `admin/fonts.css`, `admin/fonts/*.woff2` (Geist,
   Geist Mono, Inter; see `THIRD-PARTY-NOTICES.md`), `css/nibbly-admin-tokens.css` (rewritten),
   `css/nb-select.css` (reads the control tokens). `admin/lang/*.json` gets new texts.
2. Theme settings. `theme.primaryColor` is the base colour; `theme.accentColor`, `theme.sidebarBg`
   and `theme.darkSidebarBg` are optional overrides (empty = derived), `theme.darkPrimaryColor` and
   `theme.darkAccentColor` are accepted but ignored (dark mode lifts the base colour itself). New
   keys: `theme.preset` (`soft`, `classic`, `paper`, `studio`, `console`), `theme.density`,
   `theme.font` (`system`, `geist`, `inter`, `geist-mono`), `theme.dangerColor`,
   `theme.warningColor`, `theme.successColor`. An installation without them gets Soft, auto density,
   the system font and the default semantic colours. A light base colour that an earlier version
   darkened on save keeps its stored value; set it again to get the chosen colour back.
3. Maintenance bypass. Links now live in `access.maintenance.bypassLinks` (`param` and `key`,
   stored as entered so the dashboard can show them). A key hashed by an earlier version
   (`bypassKeyHash`) keeps working until the Access page is saved once; that save replaces it with
   the visible links, so enter the keys you hand out before saving. The guard accepts any stored
   link; the bypass still sticks to the session.
4. Site CSS that styled admin elements through fixed pixel values or the old `--nb-*` colours
   should move to the tokens: radii (`--nb-radius-sm/md/lg/xl`), spacing (`--nb-space-*`), control
   heights (`--nb-control-h`, `--nb-control-h-sm`) and `--nb-text-on-primary` for text on the
   primary colour, which is dark on light primaries.

## Upgrading from 2.3.1 to 2.3.2

Version 2.3.2 is a compatible release: the AI agent can chat in the dashboard, the image models of
Kie.ai, fal.ai and Comet were renewed, and the image tool stays visible while its service cannot
work yet. No manual step is needed.

1. Deploy the complete core. `admin/lang/*.json` gets new texts; `js/ai-agent.js`, `js/ai-copilot.js`,
   `css/ai-copilot.css` and the dashboard scripts changed. A site that copies `js/ai-copilot.js` or
   `js/ai-agent.js` into its own template must take the new versions: the dashboard now loads both, and the
   agent registers in the dashboard mode as well.
2. Image models. Saved Kie.ai model ids are read through aliases (`gpt-image-2` becomes
   `gpt-image-2-5-flare`, `nano-banana-2` becomes `nano-banana-2-1`), so nothing needs saving again. A fal.ai
   or Comet model that is no longer listed (for example `fal-ai/nano-banana-2`, `fal-ai/flux/schnell`,
   `gemini-3.1-flash-image-preview`) keeps working as a typed model ID with the service defaults; choose one of the
   new models to get its exact parameters. Prices you entered for a model stay. Kie.ai prices come from its marketing
   pages, not from its API documentation, and may change: override them in the settings when they matter.
3. Custom code that calls `nibblyAiGenerateKieImages()` with the former model ids keeps working through the aliases.
   `nibblyAiKieProviderOutputFormat()` is gone (replaced by `nibblyAiKieTaskInput()`).
4. `nibblyAiImageServiceResolve()` now returns the adapter and address per model (`nibblyAiImageServiceWithModel()`);
   code that read `$service['adapter']` of a Comet service must resolve with the model in use.

## Upgrading from 2.3.0 to 2.3.1

Version 2.3.1 changes how the AI settings store models and prices, adds the safety check
of the AI agent, the Nibbly map and a separate image service. No manual step is needed for the settings: existing models,
credentials, limits and request behavior stay as they are. The documented admin API is unchanged.

1. Prepare as for any update (backup, preserve site-owned files) and deploy the
   complete core. New core files: `includes/ai/model-capabilities.json`,
   `includes/ai/model-capabilities.php`, `includes/ai/pricing-catalog.json` and
   `includes/ai/pricing.php`.
2. Models and reasoning effort. A saved `content/ai-settings.json` keeps its
   `chatModel` and `textModel`; they become the entry of the active provider in the new
   `providerModels`. The new presets only apply to installations without saved models
   and to a provider that has none saved yet. Without a stored `reasoning` section the
   installation runs in "legacy" mode: no effort parameter is sent, exactly as before,
   and the settings show the extra choice "Previous behavior (provider default)". Choose
   "Recommended" (or a level) per purpose to opt in. Note that Anthropic's own default
   effort on Sonnet 5.5 is `high`, so "Recommended" (medium) is cheaper than omitting
   the parameter.
3. Prices. The former global prices (`pricing.inputCentsPerMillion`,
   `outputCentsPerMillion`, euro cents per 1M tokens) become own prices for the chat
   and text model of the active provider, in EUR, marked "carried-over estimate", so
   the estimate for these models does not change. Delete such a price in the settings to
   use the catalog price. Other models use the catalog price or are shown as "Price not
   on file". Saving the settings once writes the new `pricing.models` section and drops
   the old pair. Older API callers that still send the pair keep working.
4. Costs are now stored with four decimals of a cent (`estimatedCostCents` in
   `content/ai-usage.json` and the audit log may be fractional; reservations too). Old
   whole-cent values stay valid. New ledger entries also carry `model`, `priced` and
   `priceBasis`; entries and buckets from before have none. Months of usage now count
   requests without a known price in `unpricedRequests`.
5. Code that calls the AI gateway can pass `purpose` (`chat` or `text`; text functions
   default to `text`, everything else to `chat`) to pick the reasoning level.
   `nibblyAiEstimateTextCost()` still exists, now with the price of the model.
6. `ai-settings.json` gains `reasoning`, `providerModels` and `pricing.models`. Keep
   them in version control and deployments with the file; keys stay in
   `content/ai-secrets.json`.
7. Safety check and Nibbly map. New core files: `includes/ai/agent/safety.php`,
   `includes/ai/agent/safety-patterns.php` and `includes/ai/nibbly-map.php`;
   `admin/lang/*.json` gets new texts.
8. `ai-agent-apply` takes an optional `confirmRisk=1`. A package with safety notes is
   refused (`needsRiskConfirm` in the response data) without it. Custom code that calls
   the endpoint for packages must show the notes and send the flag only after the
   person confirmed them.
9. The agent now refuses requests that would empty a page or the site and stops
   operations that remove, hide or empty a large share of a page. This is intended;
   work in smaller steps. The thresholds are the constant
   `NIBBLY_AGENT_SAFETY_LIMITS` in `includes/ai/agent/safety.php` and may be lowered,
   not raised, by site code. Suggestions and drafts of the classic Copilot go through the same
   text check: harmful text is dropped, odd text carries a safety note.
10. Image service. No manual step: `imageService.provider` defaults to `inherit`, which keeps
    the chat provider's own image models and the flat `imageModel`. New core files:
    `includes/ai/image-services.php` and `includes/ai/image-services.json`;
    `admin/lang/*.json` gets new texts. `content/ai-settings.json` gains `imageService`
    (choice, model per service, custom service) and `pricing.imageModels`; keys of image
    services go to `content/ai-secrets.json` under `imageServices` (owner-only, not in
    version control). The agent's image tool now needs a usable image service with a key;
    with Anthropic as chat provider, choose one under AI settings -> Images. fal.ai and Comet
    have no preset price: set a price per image for the model or keep the default price
    per image. Sites that replace `nibblyAiDownloadProviderImage()` or call it with one
    argument keep working (the second argument is optional).
11. Result images of providers are now fetched with the hardened fetch of `includes/ai/agent/net.php`:
    only public hosts and the ports 80, 443, 8080 and 8443 (new option `extraPorts` of
    `nibblyNetSafeFetch()`). A provider that serves its images from another port needs the
    image host on one of those ports. Model ids lose empty and `.`/`..` path segments when saved.
12. Image service extras. New: the agent's `generate_image` takes `references`; image prices may
    carry `byResolution` and `byQuality` tables (`pricing.imageModels` and the registry's `price`);
    `nibblyAiImagePrice()` takes an optional request array, and `nibblyAiImagePriceTable()` is the
    table behind it. The admin API gets `ai-image-models` (admin only, POST with CSRF token), which
    writes `content/ai-image-models-cache.json` (already in `.gitignore`, safe to delete). Ledger entries
    of images carry `priceBasis.centsPerImage` and `.basis` instead of `.perImage`.

### Supported models

| Provider (official host) | Models with a reasoning setting | Levels offered |
|---|---|---|
| OpenAI (`api.openai.com`) | `gpt-6.1-sol`, `gpt-6-luna` | Low, Medium, High |
| Anthropic (`api.anthropic.com`) | `claude-sonnet-5-5`, `claude-haiku-5-5` | Low, Medium, High |

Prices in the catalog were checked on 2026-10-16 against the providers' documentation
(see `includes/ai/pricing-catalog.json`). The exchange rate is the ECB reference rate
of 2026-10-15 and ages; set an own rate in the settings when it matters. Extend the
JSON files to add models. `none`, `minimal`, `xhigh` and `max` are not offered.

## Upgrading from 2.2.0 to 2.3.0

Version 2.3.0 adds compatible features and fixes: the optional AI agent in the
assistant, actions of the dashboard assistant, the search engine check in the
system status, and corrections to the page list and to saving settings. The
documented admin API, accounts and sessions are unchanged. New storage is created
on first use, and the AI API keys move to their own file (step 6). One behaviour
changes: `seo.noindexSite` now blocks the whole site (step 3).

1. Prepare as for any update: make and verify a full backup, pause editing and
   scheduled jobs, and preserve site-owned files (see
   [Before replacing files](#before-replacing-files)).
2. Deploy the complete core as described in
   [Deploy the complete core](#deploy-the-complete-core). New core files are
   `admin/api/agent.php`, the directory `includes/ai/agent/`,
   `includes/ai/dashboard-actions.php`, `includes/ai/settings-store.php`,
   `includes/seo-check.php` and `js/ai-agent.js`.
3. Check the search engine block before the update. Until 2.2.0, the setting
   "Block this website for search engines" (Settings → Branding → Search engines,
   `seo.noindexSite`) only emptied `robots.txt`; pages stayed indexable. Now it also
   sends `noindex, nofollow` in the robots meta tag and in an `X-Robots-Tag` header,
   empties `sitemap.xml` and leaves the sitemap out of `robots.txt`. Turn it off on
   a live site. After the update, the dashboard shows a banner while the live site
   blocks search engines, and System status → Search engines lists what the site
   really delivers (`robots.txt`, robots meta tag, `X-Robots-Tag`, `sitemap.xml`,
   the website address, maintenance mode).
4. If the site has its own copies of `includes/header.php`, `includes/footer.php`,
   `includes/page.php`, `includes/news-post.php` or `route.php`, merge the 2.3.0
   additions. Without them the site keeps working, but the agent is limited:
   - `header.php`, `page.php`, `news-post.php`, `route.php`: the block that loads
     `includes/ai/agent/preview.php` when `nb_agent_preview` is in the URL, and the
     preview bar in `header.php`. Without it, a preview of an unapplied package
     shows the stored page, and new pages are not found.
   - `footer.php`: the loader of `js/ai-agent.js` with `window.NB_AI_AGENT`, and the
     condition that keeps the inline editor and its CSRF token out of a package
     preview (`nibblyAgentPreview`). Without the loader, the agent mode is not
     offered.
5. New storage, created on first use. Keep it with `content/` in backups and
   deployments, and never in the web root's public files: `content/ai-agent/` (runs,
   change sets, staged images, snapshots, journal, rate limits and the page
   structure cache; `.secret` signs the undo tokens, so an open package cannot be
   undone without it), `content/ai-secrets.json` (the API keys, see step 6),
   `content/ai-model-quirks.json` (what a provider model accepts) and
   `content/seo-check.json` (result of the search engine check). Optional
   per-page restrictions for the agent live in `content/ai-schema/`. The shipped
   `content/.htaccess` denies direct access; on other servers confirm that
   `content/` cannot be fetched.
6. API keys now live in their own file. The provider keys, the Brave Search key and
   the Pexels key move from `content/ai-settings.json` to `content/ai-secrets.json`
   (owner-only, listed in `.gitignore`); the settings file then holds no key and can
   be committed. Nothing needs to be done: keys that the old file still holds move
   once when an administrator opens the dashboard or the AI settings. Afterwards,
   copy, deploy and back up the two files together; a copy of `ai-settings.json`
   alone no longer carries the keys, and `ai-secrets.json` must never be committed
   or served. A complete backup of `content/` contains both. Code that reads the
   settings file itself should call `nibblyAiReadStoredSettings()` instead.
7. The AI agent is off by default. To use it, enable it under Settings → AI Settings →
   "AI agent". It needs a provider with tool calling. OpenAI is addressed through the
   Responses API. Web research (Brave Search) and stock photos (Pexels) need their own
   keys and are optional. New default limits (64,000 input tokens, 16,000 output
   tokens, 300 requests and 250 text requests per day) apply to new installations;
   saved values are not changed, and "Use recommended limits" in the AI settings
   adopts them.
8. Sites that link language versions with different URL paths through `$PAGE_MAPPING`
   in `includes/nav-config.php` now see them as one page in Dashboard → Pages. Page
   files, slugs and public URLs are not touched, and `nav-config.php` needs no change.

After deployment, confirm that the Dashboard reports **2.3.0**, sign in through
`/admin/`, open Pages and check that translations with different paths show
"Edit", save colours in Settings → Dashboard, and run System status →
Search engines. If the agent is enabled, prepare a small change on a test page,
open its preview and undo it.

## Upgrading from 2.1.0 to 2.2.0

Version 2.2.0 is a compatible security release; install it promptly. The documented
API, storage formats, accounts and sessions are unchanged. It closes an upload
validation gap, a stored cross-site-scripting vector through uploaded SVG files and
dangerous link schemes in page content, and it adds a security check to System status.

1. Prepare as for any update: make and verify a full backup, pause editing and
   scheduled jobs, and preserve site-owned files (see
   [Before replacing files](#before-replacing-files)).
2. Deploy the complete core as described in
   [Deploy the complete core](#deploy-the-complete-core). New core files are
   `assets/.htaccess` (a hidden file: upload it, and keep it when you replace the
   `assets/` folder), `includes/security-check.php` and `includes/svg-sanitizer.php`.
   `router.php` changed as well. `SYSTEM-REVIEW.md`, `SYSTEM-IMPLEMENTATION.md` and
   `llms-full.txt` were removed and can be deleted.
3. Open System status after the update and run **Security → Check now**
   (administrators only). A proxy that serves static files itself, for example nginx on
   HestiaCP or Plesk with "Serve static files directly by nginx", ignores `.htaccess`
   and can expose `content/` (password hashes, the SMTP password, form submissions)
   and `backups/`. If the check reports exposed folders, add the nginx rules for
   `content/`, `backups/`, `cli/`, `tests/` and the media trash folders from
   [ROUTING.md](ROUTING.md), reload nginx and check again. The check stores its
   result in `content/security-check.json`; keep that file out of Git (it is in
   `.gitignore`).
4. Uploads are stricter. Images and audio whose filename extension is not an allowed
   media type are refused, even when the content looks valid, and uploaded SVG files
   are sanitised (scripts, `foreignObject`, event handlers and `javascript:` links are
   removed, SVGs with a DTD are refused). SVG files that already lie in `assets/` are
   not rewritten: replace any that came from an untrusted source.
5. Link targets in page content only keep `http(s)`, `mailto`, `tel`, relative and
   anchor addresses. A stored `javascript:`, `data:` or `vbscript:` link now renders
   without a target. Customized templates that print link targets themselves should
   use `nibblySanitizeHref()`.

After deployment, confirm that the Dashboard reports **2.2.0**, sign in through
`/admin/`, upload a PNG and an SVG in the media library, and read the result of the
security check in System status.

## Upgrading from 2.0.0 to 2.1.0

Version 2.1.0 adds compatible features and fixes. The documented API, storage
formats, accounts and sessions are unchanged.

1. Prepare as for any update: make and verify a full backup, pause editing and
   scheduled jobs, and preserve site-owned files (see
   [Before replacing files](#before-replacing-files)).
2. Deploy the complete core as described in
   [Deploy the complete core](#deploy-the-complete-core). New core files are
   `includes/ai-labels.php`, `includes/routing-helper.php`, `css/ai-labels/` and
   `js/ai-labels.js`.
3. Merge the updated `.htaccess` with any site-specific rules and upload it with
   the core, including hidden files. Routing now canonicalizes PHP directory
   entry points and file/directory name collisions (HTTP 308) and sends admin
   logins to `dashboard.php`. Run the Apache and post-upload checks in
   [ROUTING.md](ROUTING.md#required-verification).
4. If the site has a customized `includes/footer.php`, merge two additions from
   the 2.1.0 footer: the `js/ai-labels.js` loader (loaded only when
   `nibblyAiLabelsRendered()` is true) and `window.NB_AI_LABELS` in the editor
   script block. Without them, labels still render, but touch devices cannot
   reveal them and the visual editor updates them only after a reload.
5. AI disclosure labels are stored in the site-owned `content/media-meta.json`,
   created when the first label is set. Keep it with `content/` in backups and
   deployments. Existing images stay unlabelled until an editor marks them in
   the media library; uploads with embedded provenance are labelled
   automatically. The label artwork is English ("AI generated") on every page;
   for the German artwork on German pages, choose Settings → Language → AI
   labels on images → Page language. Labels are hidden at rest and shown when a
   visitor lingers; set `--nb-ai-label-rest` (for example `0.25`) to keep them
   visible. Labelled images need a positioned frame, see [AI Disclosure
   Labels](AI-AGENT-GUIDE.md#ai-disclosure-labels).

After deployment, confirm that the Dashboard reports **2.1.0**, sign in through
`/admin/`, save a page in both editors, open the saved backups in the admin bar,
and set and remove an AI label on a test image.

## Upgrading to 2.0.0

Version 2.0.0 changes the documented admin save API to prevent concurrent edits
from overwriting one another. Existing content and accounts remain supported,
but custom API clients and customized editor footers need attention.

### Before replacing files

1. PHP 8.1 or newer is required. CI covers PHP 8.1, 8.4 and 8.5; PHP 8.4/8.5
   are recommended for production. PHP 8.1 remains a compatibility target, but
   its [official security support ended on 2025-12-31](https://www.php.net/eol.php).
   Older documentation claiming PHP 7.4 support was incorrect. Check the
   extensions listed in [README.md](README.md#requirements).
2. Make and verify a full backup of code, configuration, content and assets.
   Keep it outside the installation being updated. Rehearse the update on a copy.
3. Pause scheduled jobs and editing during deployment. Let active AI image jobs
   finish and reconcile uncertain provider requests before upgrading. Do not
   delete pending budget reservations or submit an ambiguous paid request again.
4. Preserve site-owned files according to the
   [upgrade boundaries](AI-AGENT-GUIDE.md#upgrading-nibbly). In particular, keep
   `content/`, `assets/`, language templates, `admin/config.php`, custom
   header/footer/navigation files and site-owned CSS/JavaScript.

### Deploy the complete core

Replace the core as a complete version, including `VERSION`, the new nested
`admin/api/` and `admin/dashboard/scripts/` directories, `includes/ai/`, shared
helpers and core editor CSS/JavaScript. Copying only `admin/api.php` or
`admin/dashboard.php` is insufficient. Preserve the site-owned exceptions above;
do not unpack a release over a live installation without applying these rules.

Merge and upload `.htaccess` together with routing/login changes; confirm the
upload includes hidden files and preserve site-specific rules. The
`admin/dashboard/` fragment directory collides with the old clean login target:
the default destination must be `dashboard.php`, with both clean aliases handled
explicitly. Follow [ROUTING.md](ROUTING.md) for the required Apache and post-upload
checks. A successful `/admin/` login-page request alone does not verify login or
dashboard routing.

The bundled dashboard and inline editor already implement revision handling.
If your site has a customized `includes/footer.php`, merge the editor integration
from the 2.0.0 footer into it while preserving the site's layout:

- Use the shared session/access helpers to decide whether editor assets load.
- Set `window.NB_ADMIN_API_URL` to the correct admin endpoint, including any
  installation subdirectory, and load the translation data in `window.NB_LANG`.
- Load `css/revision-client.css` and `js/revision-client.js` before
  `js/inline-editor.js` and before code that loads or saves editable resources.
  Keep these assets restricted to authenticated editors, as in the bundled footer.
- Update the remaining core editor assets together and invalidate browser/CDN
  caches. Older cached editor code can otherwise fail to supply revisions.

Existing accounts and passwords remain valid. Users must sign in again because
sessions are now bound to the current account password and permissions.

### Custom API integrations

Use the same authenticated session and the existing CSRF protection. The request
sequence is:

| Resource | Load action | Save action | Save fields |
| --- | --- | --- | --- |
| Page | `load` with `page` | `save` | `page`, JSON `content`, `revision`, `csrf_token` |
| Settings | `load-settings` | `save-settings` | JSON `settings`, `revision`, `csrf_token` |

1. Read the top-level `revision` returned by the load response and retain it with
   that editable snapshot.
2. Send it in the save POST form. After a successful save, retain the returned
   revision for subsequent changes.
3. On HTTP 409, retain the user's pending content, load the current version for
   comparison and explicitly reconcile the changes before another save.
4. On HTTP 428, obtain a loaded snapshot before editing/saving. Never fetch a
   newer revision solely to force an old snapshot through.

State-changing admin actions require POST. Editor-role settings responses omit
SMTP, backup and AI credential groups; credential administration requires an
administrator. Rich-text rendering uses an HTML allowlist, so unsupported layout
markup belongs in site-owned templates.

### Data changes and verification

Analytics migrate automatically from `content/analytics.json` to daily records
and historical archives under `content/analytics/`. The retained legacy data and
historical summaries remove visitor/session identifiers while preserving totals.
No manual JSON conversion is necessary. AI usage now contains persistent budget
reservations; keep that state and image job files together when backing up.

After deployment, verify login, a page save in both editors, a two-tab editing
conflict, settings, media upload and backup creation. Review System status and
check public pages in each site language. Confirm Dashboard reports **2.0.0**.
Re-enable scheduled jobs and editing after these checks pass.

To roll back, stop writers and restore the matching pre-upgrade code and data
together. Downgrading only PHP does not reverse the analytics migration. Changes
made after the backup need separate recovery or reconciliation before rollback.
