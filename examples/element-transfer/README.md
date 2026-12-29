# Editing and reusing a publication

This example adds a publication list to the existing section editor. The site owns the renderer, schema and visual design. The Core owns the editor tools, insertion rules and template library.

## Trying the example

1. Use a disposable installation. Merge the returned block definition in `site-block-types.php` into `includes/site-block-types.php` and copy `templates/blocks/site-editions.php` to the corresponding location.
2. Add a Publications section to a standard page. Style `.edition-grid` in the site stylesheet with a grid and `grid-template-columns: repeat(var(--columns), minmax(0, 1fr))`. The renderer supplies the column count.
3. Edit a publication to choose the cover, its click action, the title, text, PDF and link label. The section editor changes the column count for the whole list.
4. Use **Duplicate**, **Copy**, **Paste** or **{}** on a publication or its parent list. The **{}** dialog combines **Paste JSON**, **Save as template** and **Insert from template**. Switching views preserves the pasted text. Copy writes editable JSON to the system clipboard.
5. On another page, choose the element that should precede the copy and click **Paste**. A confirmed insertion always goes immediately after that element. At a separate plus button the chosen gap is the destination. Review the target, position, visibility and media paths. Pasting one publication beside a block offers a new list only when the receiving definition permits it. The inline editor saves confirmed insertions immediately. The dashboard keeps them in the draft until Save.

When the browser asks for clipboard access, allow it to continue to the preview. If the first read fails while access is being granted, the editor retries once on grant. If access is blocked, use the native paste shortcut in the prompt, try again or choose **Paste JSON**.

With an element action focused, use Cmd+C and Cmd+V on macOS, Ctrl+C and Ctrl+V elsewhere. Normal selections and text fields retain their text shortcuts. Nibbly keeps no timed clipboard cache. The operating system or a clipboard manager can retain copied content.

## Contract

- A section uses the usual `id`, `type` and `data` keys. Its list is `data.items`. Set `layoutFields` relative to the section and `itemList.fields` relative to one row. The site declares each transferable item type once. Both the registration and the PHP renderer must exist.
- This module uses the unique type `publication`, one to six rows including hidden entries, and `allowWrap` for explicitly confirmed placement as a new section. The wrapper starts from the module defaults. Existing lists retain their columns. Gallery images can go into galleries. Native layouts, fixed fields, references and undeclared site blocks have no general insertion rule.
- The exchange format is a JSON object with `format` set to `nibbly`, `version` and `typeVersion` set to 1, `kind` set to `block` or `item`, plus `type`, `language` and `data`. Only the element data is stored in the destination. A block gets a new ID. The server checks supported fields, HTML, paths, limits and allowed areas. Edited JSON is checked again. The payload limit is 512 KiB.
- Local media paths refer to files on the destination installation. Check the preview and paths before accepting. There is no media upload, file identity check across installations or automatic reassignment of dependencies. Unsupported structures stay in their original documents. Private pages suppress copy and template export in the editor.

## Templates and installation settings

Personal templates belong to an account. Admins can share their templates with the installation. Recipients can insert copies. Only the owner can change a template or delete it. Updating or deleting it leaves previous copies unchanged. JSON exports contain the element alone.

The authenticated API stores a JSON file per template in `content/element-templates/`. Keep the site's denial of direct web access to `content/` in place. The project file policy treats templates as server data for backup and restore, outside publish and seed packages. If an owner is missing after restore, their templates remain inaccessible.

In `admin/config.php` set `NIBBLY_ELEMENT_TRANSFER` to false to disable all tools. Individual editor actions can be switched off with `NIBBLY_ELEMENT_DUPLICATE`, `NIBBLY_ELEMENT_CLIPBOARD` and `NIBBLY_ELEMENT_TEMPLATES`. Existing inserted blocks render without these tools. Sites with customized footers need the same editor-only script, options and stylesheet as the stock footer.

## Checks

Run `python3 tests/element-transfer-check.py` with the browser dependencies from `tests/` available. Set `API_ONLY=1` for just the server checks. The browser test uses a disposable installation and a simulated clipboard. Run `php tests/backup-restore-policy-smoke.php` to verify package and restore classification.
