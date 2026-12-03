# Site modules and content references

Nibbly owns the editor and storage; the site owns its module definitions, PHP renderers and appearance. These examples contain no customer taxonomy or assets.

## Install the examples

1. Copy `site-block-types.php` to `includes/site-block-types.php`.
2. Copy `templates/blocks/` into the site's `templates/blocks/`.
3. Merge `website.css` into the site-owned `css/website.css`.

The block picker then offers a download card and a form. The form uses the existing form system; choose a form ID configured in `content/forms/`. The download's cover, text and destination are editable. Supply your own cover and document.

Definitions must use a `site-` prefix and only lowercase letters, digits and hyphens. Content cannot provide a PHP path. Only registered types load `templates/blocks/{type}.php`. Custom definitions cannot replace built-in types.

## Shared editing contract

Each block stores its payload in `sections[].data`. The content editor recursively exposes that data; the visual block dialog infers text, HTML, image, URL, boolean and numeric fields. Explicit registry fields can provide labels and controls; matching paths take precedence over inference in the visual dialog. Render fields using `editableText()`, `editableHtml()`, `editableImageSplit()` and `editableLink()` with paths such as `sections.0.data.title`. Call `renderSection()` for wrappers and `renderAllSections()` for the enclosing editor area. Keep IDs stable when rearranging blocks.

The ordinary section layout works without additional hooks. For a site with named layout regions, `includes/site-sections.php` can return rendered HTML, or `null` to use the standard renderer. It receives `$page` and `$content`; it is responsible for preserving the editor area/section wrappers and rendering each section once. Setting the page's `editorLayout` to `native` causes the visual editor to save and reload after changes, and lets moved blocks adopt the destination’s `display` metadata. New blocks inherit it from their neighbor. Use this only when the site's renderer interprets that metadata. The hook changes rendering, not the storage format or editor.

Existing custom PHP templates are not converted automatically. Adapt them to render the shared sections, preserving their design and functional modules.

## Live content links

The built-in **Content reference** block is available without installing these examples. It stores a reference rather than a copied URL:

```json
{
  "type": "content-reference",
  "reference": {
    "type": "content-reference",
    "target": "page:stable-page-id",
    "kind": "page",
    "pageType": "section",
    "categories": [],
    "titleOverride": "",
    "imageOverride": { "src": "", "alt": "" }
  }
}
```

The authenticated picker filters by pages/posts, page type, and one or more sections/categories. Selected categories are combined with OR. A filter change never silently replaces the selected target. Title and image come from the destination unless overridden; resetting an override restores inheritance. Missing or unpublished targets produce a warning in the editor and no visitor card. This is an editorial catalog, not an access-control mechanism for destination pages.

Pages use their stable `siteId` (or legacy content key); the page move API preserves that identity. Posts use their existing record ID. A site adapter at `includes/site-content-references.php` may return a callable accepting `($item, $pageData, &$categories)` and returning the adapted item, for example to derive an image from a site's custom fields. Do not copy customer-specific mappings into Core.

References may also be nested in module data or editable lists. The object must have `type: content-reference`. `nibblyResolveContentReference()` resolves it server-side. The optional DOM hooks `data-nb-reference-field`, `data-reference-link`, `data-reference-title` and `data-reference-image` let the visual editor refresh a custom card after edits. The container also needs `data-page`.

## Existing sites and upgrades

The stock footer loads `js/content-reference-picker.js`, `css/content-reference-picker.css` and `NB_REFERENCE_STRINGS` before `inline-editor.js`, only for editors. Sites with a custom footer must merge that small asset-loading addition; never overwrite their footer wholesale. The picker has English fallbacks; translated strings come from the Core admin dictionary.

The three `includes/site-*.php` hooks and `templates/blocks/` are site-owned. Backups preserve them and content-only restores allow them. Core upgrades must leave them intact, along with content, images, fonts and `css/website.css`.

## Verification

- `python3 tests/run-smoke.py`: syntax, storage, permissions, references, module rendering, list ordering and existing regression suites.
- `python3 tests/page-directory-browser-check.py`: tree navigation and search scope.
- `python3 tests/site-modules-browser-check.py`: editing modules and reference overrides in both editors.
- `python3 tests/visual-editor-check.py`: existing page/post visual editing, split/merge, images and dragging.

All fixtures are disposable and use neutral content.
