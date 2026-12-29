<?php defined('NIBBLY_HANDBOOK') || exit; ?>
<div class="hb-prose">
  <p>While you're signed in, you see a bar at the top of every page of the website. With it you edit exactly the page you're on. Visitors don't see this bar.</p>
</div>
<?php echo $hb->shot('adminbar.webp', 'Home page with the bar for signed-in users; Visual Editor and Handbook are marked', '<b>The bar for signed-in users.</b> In the middle, “Visual Editor” switches on edit mode; on the left, Dashboard and Handbook lead on.'); ?>

<div class="hb-prose"><p>The toolbar’s <b>Page tools</b> also provides proofreading, SEO settings and the featured image with alternative text. Save pending editor changes first. See <?php echo $hb->ref('ai'); ?>.</p></div>

<?php if ($hb->isAdmin && $hb->has('menus')): ?>
<h3>Edit the menu from a page</h3>
<div class="hb-prose">
  <p>If your site provides a toolbar shortcut for the visual mega menu editor, look for three lines and a pencil between <b>+ New</b> and <b>Page tools</b>. Hover over the icon to see <b>Edit menu</b>.</p>
</div>
<?php echo $hb->shot('mega-toolbar.webp', 'Edit menu icon highlighted between + New and Page tools'); ?>
<div class="hb-prose">
  <p>The menu editor opens over the page. Your unsaved page edits stay in place when you open and close it. Save the menu and the page separately, then reload the page to see the updated menu. For step-by-step instructions, see <?php echo $hb->ref('menus'); ?>.</p>
</div>
<?php endif; ?>

<h3>Create a draft</h3>
<div class="hb-prose"><p>Choose <b>+ New</b> beside <b>Content Editor</b>, pick the content type, fill in its starting details and select <b>Create Draft</b>. Pages and posts open in the Visual Editor. The first block can be added directly on the draft. Save your work as a draft or choose <b>Publish</b> when it is ready.</p>
<?php if ($hb->module('newsletter')): ?><p>For a newsletter, enter its subject to open a private campaign editor. Add and arrange blocks there. Open the campaign in the dashboard to choose recipients and prepare delivery.</p><?php endif; ?></div>

<h3>Switching on edit mode</h3>
<ol class="hb-steps">
  <li><span>On the website, go to the page you want to change and click <?php echo $hb->bar('Visual Editor', 'primary'); ?> at the top.</span></li>
  <li><span>Move the mouse over the page. Everything you can edit gets a frame: texts, images, links and whole sections.</span></li>
  <li><span>Click and change what you want. The next chapters show how this works for <?php echo $hb->ref('texts'); ?>, <?php echo $hb->ref('links'); ?> and <?php echo $hb->ref('images'); ?>.</span></li>
  <li><span>Finally <?php echo $hb->bar('Save & Exit', 'primary', 'check'); ?>. More on this in <?php echo $hb->ref('saving'); ?>.</span></li>
</ol>
<?php echo $hb->shot('edit-mode.webp', 'Edit mode with framed texts; Save and Save & Exit are marked', '<b>Edit mode.</b> Editable parts are framed; at the top are Undo, Cancel and the two save buttons.'); ?>

<h3>Sections</h3>
<div class="hb-prose">
  <p>A page is made of sections (blocks): a text block, an image, a row of cards and so on. When you move over a section in edit mode, a small toolbar appears at its top right:</p>
</div>
<dl class="hb-fields">
  <div><dt><?php echo $hb->icon('edit', 'Edit'); ?> Edit</dt><dd>Opens all fields of the section in a form, including those you can't click directly on the page.</dd></div>
  <div><dt><?php echo $hb->icon('eye', 'Hide'); ?> Hide</dt><dd>Hides the section from visitors without deleting it. A second click shows it again. Single fields and list items have the same eye.</dd></div>
  <div><dt>↑ ↓ Arrows</dt><dd>Move the section one place up or down.</dd></div>
  <div><dt>Merge with next block</dt><dd>Text blocks only: appends the next text block, heading included, to this one. Splitting is done from the toolbar in the text, see <?php echo $hb->ref('texts'); ?>.</dd></div>
  <div><dt>Image and gallery tools</dt><dd>Image and gallery sections are edited right on the page: a click on the image opens the media library, captions are typed in. The bar offers the gallery layout (image column, grid, grid uncropped, full width), turns an image into a gallery and a gallery with one image back into an image.</dd></div>
  <div><dt><?php echo $hb->icon('trash', 'Delete'); ?> Delete</dt><dd>Removes the section after asking.</dd></div>
  <div><dt><?php echo $hb->icon('grip', 'Drag to reorder'); ?> Move</dt><dd>Drag the handle to move the section up or down.</dd></div>
  <div><dt><?php echo $hb->icon('plus', 'Add block'); ?> Add block</dt><dd>The plus below a section inserts a new block at that point. You pick the type from a list with a search field, such as text, heading, image, gallery, Video (YouTube / Vimeo), SoundCloud, Spotify / Mixcloud / Dailymotion, list or card.</dd></div>
</dl>
<?php echo $hb->shot('sections.webp', 'An image section in edit mode with its toolbar at the top right', '<b>A section’s toolbar.</b> The bar starts with the type name and a short hint (the title or first words of a text, the width of an image), then Edit, Hide, arrows, Merge or image tools, Delete and the handle for moving; post blocks have the same bar.'); ?>
<?php echo $hb->note('Saved at once', 'When you add or delete a section or list item, split or merge a text block or change its style, or use the image and gallery tools, nibbly saves immediately, together with all your other open changes, and reloads the page. Everything else, including moving and hiding, waits for Save.'); ?>

<h3>Lists and custom modules</h3>
<div class="hb-prose"><p>Each entry in an editable card list has its own drag handle. Drag it to the desired position, including left or right for cards arranged side by side. In the Content Editor, numbered entries and arrows change the same order; see <?php echo $hb->ref('pages'); ?>. Templates can define a minimum and maximum number of items for a list: once the maximum is reached, no more items can be added, and entries cannot be deleted below the minimum.</p><p>Custom sections can be offered as modules, such as a download card or a form. Their toolbar works like other sections. Edit opens their available fields. Some custom layouts reload the page after saving so the display reflects the change.</p></div>

<h3>Content Editor</h3>
<div class="hb-prose">
  <p>Next to the Visual Editor is <?php echo $hb->bar('Content Editor'); ?>. It shows the same content as a form in the dashboard, field by field. That's handy for fields you can't see on the page, such as the description for search engines. For normal changes, editing right on the page is usually easier.</p>
</div>

<h3>Footer</h3>
<div class="hb-prose">
  <p>The footer is the same on every page, so changes to it apply to the whole website. In edit mode, clicking a footer entry opens the <?php echo $hb->ui('Edit footer'); ?> window with link text and address, per language. This, too, is applied only when you save.<?php if ($hb->module('menus') && $hb->isAdmin): ?> You also manage the footer's links and contact details together under <?php echo $hb->ref('menus'); ?>.<?php endif; ?></p>
</div>

<h3>External videos and players</h3>
<div class="hb-prose"><p>Blocks for Video (YouTube / Vimeo), SoundCloud, and Spotify, Mixcloud and Dailymotion initially show a local placeholder. A connection to the provider is made only after clicking the load button. This also applies to the Visual Editor preview. No remote thumbnails or players load beforehand. Activation applies only to the selected block and is not stored; reloading the page requires another click. Without JavaScript, a link opens the content on the provider’s website.</p></div>
