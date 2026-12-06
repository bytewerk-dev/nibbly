<?php defined('NIBBLY_HANDBOOK') || exit; ?>
<div class="hb-prose">
  <p>Under <?php echo $hb->nav('Pages', 'pages'); ?>, the page tree is on the left and the selected content is listed on the right. The list shows title, address, SEO rating, content type and modification date. On multilingual websites, choose the language above the list; further language versions have their own columns.</p>
</div>
<h3>Finding your way around the tree</h3>
<dl class="hb-fields">
  <div><dt>Folders and pages</dt><dd>A folder icon marks a page with child pages; a page icon marks a single entry. Children are indented. Clicking a name filters the list on the right: a folder shows its contents, a single page shows just that entry. This does not open the editor yet.</dd></div>
  <div><dt>Expand and collapse</dt><dd>The small arrow before a folder opens or closes its children. The name beside it selects the section. <?php echo $hb->ui('Expand all'); ?> and <?php echo $hb->ui('Collapse all'); ?> control the whole tree.</dd></div>
  <div><dt>Back to the full list</dt><dd>The trail directly above the table shows your current selection. Click <?php echo $hb->ui('All content'); ?> in the trail to reset the selection and filters. Clicking a parent section in the trail shows its contents.</dd></div>
  <div><dt>Edit a page</dt><dd>Click its title or <?php echo $hb->ui('Edit'); ?> in the list on the right. To edit the selected folder page itself, use <?php echo $hb->ui('Edit section page'); ?> above the list.</dd></div>
</dl>
<h3>Searching and filtering</h3>
<div class="hb-prose">
  <p>The search field finds pages by title. Switch to <?php echo $hb->ui('Content'); ?> beside it to also search descriptions, texts, sections and captions.</p>
  <p>When a page or section is selected, <?php echo $hb->ui('Limit search to the current selection'); ?> appears between the search field and the toggle. Checked, it keeps the search within that selection. Unchecked, it searches across all sections in the selected language. This setting takes effect when a search term is entered; content-type and status filters still apply.</p>
  <p>The <?php echo $hb->ui('Content type'); ?> filter narrows the list further, for example to pages or section pages. Your website may offer additional types. Section and content type are independent: the section determines where an entry belongs, while the type describes what kind of content it is.</p>
</div>
<?php echo $hb->shot('pages.webp', 'Page tree with Guides selected, its child pages and the search limit beside the search field', '<b>Page directory.</b> Select on the left, see the results on the right. The search limit and the trail back to “All content” are marked.'); ?>
<dl class="hb-fields">
  <div><dt>Edit</dt><dd>Opens the page in the dashboard's Content Editor (see below).</dd></div>
  <div><dt>View</dt><dd>Opens the page on the website in a new tab. There you edit it with the Visual Editor.</dd></div>
  <div><dt>Duplicate</dt><dd>Creates a copy, handy as a template for a similar page.</dd></div>
  <div><dt>Trash</dt><dd>Moves the page to the trash, without asking. Via the <?php echo $hb->ui('Trash'); ?> filter at the top you bring it back with <?php echo $hb->ui('Restore'); ?>.</dd></div>
  <div><dt>+ Create</dt><dd>In the column of another language: creates the translation as a copy, which you then translate.</dd></div>
</dl>

<h3>Adding a page</h3>
<ol class="hb-steps">
  <li><span>Click <?php echo $hb->btn('New Page', 'primary', 'plus'); ?> at the top right.</span></li>
  <li><span>Enter a <b>title</b>. For a subpage, choose the <b>parent page</b>. Also choose the appropriate <b>content type</b> if several are available. nibbly fills in the <b>slug</b>, the last part of the address, from the title; the resulting address is shown below, such as <code>/services/consulting</code>.</span></li>
  <li><span><?php echo $hb->btn('Create Page', 'primary'); ?>. The new page is publicly reachable right away. Which menu it appears in you set in the Content Editor under <b>Navigation</b><?php if ($hb->module('menus') && $hb->isAdmin): ?> or under <?php echo $hb->ref('menus'); ?><?php endif; ?>.</span></li>
</ol>
<?php echo $hb->note('Drafts and private pages', 'Tick <b>Draft</b> under “Save page” to keep a page hidden while it is still being written; in the page list you can filter by ' . $hb->ui('Draft') . '. For published pages protected by a page password, tick <b>Private</b> right next to it. Signed-in users see drafts and private pages without a password.'); ?>

<h3>The Content Editor</h3>
<div class="hb-prose">
  <p>The Content Editor shows a page as a form: title at the top, navigation and breadcrumb collapsible below it, then the sections, the description, and at the very bottom, set apart by a line, the SEO fields. On the right are <?php echo $hb->ui('Page tools…'); ?> and Undo/Redo at the top, then the <b>Save page</b> box with <?php echo $hb->btn('Save', 'primary'); ?>, <?php echo $hb->ui('View'); ?>, the languages, and the <b>Draft</b> and <b>Private</b> options, followed by page image, page settings and backups. Changes in the Content Editor apply only after saving.</p>
</div>
<div class="hb-prose">
  <p>The section list on the left collapses with the symbol beside its heading, which gives the fields the full width. Pages with their own template show their field groups instead of sections; fields that allow formatting on the website get the same text toolbar as a text section.</p>
</div>
<?php echo $hb->shot('page-editor.webp', 'Content Editor of a child page with text sections and Section and content type on the right', '<b>Content Editor.</b> Sections on the left, their fields in the middle, assignment and page settings on the right.'); ?>
<dl class="hb-fields">
  <div><dt>Sections</dt><dd>Expand to edit, drag the handle to sort, <?php echo $hb->ui('Insert here'); ?> to add a new section at a spot. Hints such as “alt text missing” show where something is missing.</dd></div>
  <div><dt>Section list</dt><dd>Left of the sections, with a search field and a filter. The icon in its header collapses it so the fields use the full width; nibbly remembers this in the browser. <?php echo $hb->ui('Expand All'); ?> opens every section at once.</dd></div>
  <div><dt>Pages with their own template</dt><dd>Some pages have field groups of their own, such as “hero” or “content”, instead of sections. Custom modules can also appear as ordinary sections. They all use the same view; fields that show formatted text on the website get a toolbar and the <?php echo $hb->ui('Visual'); ?> / <?php echo $hb->ui('Code'); ?> switch.</dd></div>
  <div><dt>Navigation, breadcrumb</dt><dd>Two expandable rows right below the title: which menus the page appears in, and the breadcrumb.</dd></div>
  <div><dt>Section &amp; content type</dt><dd>Choose the parent page or section in the searchable tree picker on the right. Content type is a separate choice. Reassigning a page does not change its address. Use “Move / rename …” in page settings for that. Navigation and visible content are still edited separately.</dd></div>
  <div><dt>Page image</dt><dd>In the sidebar: the page's title image with alt text. It also appears on the overview cards of the parent page.</dd></div>
  <div><dt>Description</dt><dd>Below the sections, ahead of SEO / AEO: the card text on the parent page and the meta description at once. The field takes bold, italic and links, but no paragraphs; <?php echo $hb->ui('Code'); ?> shows the HTML. The meta tags get the plain text.</dd></div>
  <div><dt>Page settings</dt><dd>In the sidebar: the address. <?php echo $hb->ui('Move / rename …'); ?> gives the page a new address or moves it below another page: subpages move along, internal links are rewritten, and the old address redirects permanently to the new one.</dd></div>
  <div><dt>Draft and Private</dt><dd>In the sidebar right under “Save page”: <b>Draft</b> hides unfinished pages from visitors. <b>Private</b> reveals the fields for a page-specific password and the text on the password page.</dd></div>
  <div><dt>SEO / AEO</dt><dd>At the end of the page, below the sections: SEO title, meta description (the text below the link in Google), a short answer for AI search and the image for shared links. The SEO rating at the top shows what's missing.</dd></div>
</dl>

<h3>Sorting lists and cards</h3>
<div class="hb-prose">
  <p>Repeated entries, such as recommended content or cards, appear as a numbered list in the Content Editor. Drag an entry by the handle on the left to its new position. Alternatively, use the arrows on the right to move it one place. Click the small arrow or entry title to expand its fields.</p>
  <p>Each entry stays together when moved: its text, image and link move with it. <?php echo $hb->ui('Add item'); ?> adds an entry; the trash button removes one. Changes apply after <?php echo $hb->btn('Save', 'primary'); ?>. Lists configured for visual editing can also be reordered on the website using each entry’s handle.</p>
</div>
<?php echo $hb->shot('sortable-list.webp', 'Numbered list of recommended content with handles on the left and arrows on the right', '<b>Change the order.</b> Drag the marked handle or use the arrows on the right.'); ?>
<div class="hb-prose"><p>Cards linking to pages or posts can inherit their titles and images. See <?php echo $hb->ref('links'); ?> for the content picker.</p></div>

<h3>SEO rating</h3>
<div class="hb-prose">
  <p>The rating next to each page title and in the bar on the website reads <?php echo $hb->ui('SEO looks good'); ?>, <?php echo $hb->ui('Review SEO'); ?> or <?php echo $hb->ui('SEO needs attention'); ?>, with points up to 100. Move the mouse over it on the website to see the list of hints, such as a missing meta description or images without alt text. A click in the website bar opens the Content Editor; there, clicking the rating opens Page tools at SEO.</p>
</div>
