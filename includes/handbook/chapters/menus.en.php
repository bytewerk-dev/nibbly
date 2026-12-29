<?php defined('NIBBLY_HANDBOOK') || exit; ?>
<div class="hb-prose">
  <p>Under <?php echo $hb->nav('Menu/Footer', 'menu'); ?> you edit the website's menus, such as the main navigation at the top, and below them the details in the footer. On multilingual websites you pick the language at the top.</p>
</div>
<?php echo $hb->shot('menus.webp', 'Menus and footer with the main navigation and its entries', '<b>Menus &amp; Footer.</b> Each entry has a handle for moving on the left and the “Visible” switch on the right.'); ?>
<dl class="hb-fields">
  <div><dt>Editing an entry</dt><dd>Expand the entry, then change the <b>label</b> (the text in the menu) and the <b>link target</b>. Under <b>Open in</b> you choose whether the link opens in the same or a new window.</dd></div>
  <div><dt>Show and hide</dt><dd>The <?php echo $hb->toggle(true, 'Visible'); ?> <b>Visible</b> switch hides a menu item without deleting it.</dd></div>
  <div><dt>Order</dt><dd>Drag the handle <?php echo $hb->icon('grip', 'Handle'); ?> or click <?php echo $hb->ui('Move up'); ?> and <?php echo $hb->ui('Move down'); ?> in the expanded entry. <?php echo $hb->ui('Sub-entry'); ?> indents an item below the previous one, <?php echo $hb->ui('Up a level'); ?> brings it back.</dd></div>
  <div><dt>New menu item</dt><dd><?php echo $hb->btn('Add entry', 'secondary', 'plus'); ?>, then pick an <b>existing page</b> or enter a <b>free link</b> and <?php echo $hb->ui('Add'); ?>.</dd></div>
  <div><dt>Deleting</dt><dd><?php echo $hb->ui('Remove'); ?> in the expanded entry. The page itself stays.</dd></div>
</dl>

<h3>Edit a mega menu</h3>
<div class="hb-prose">
  <p>A mega menu can show several groups of links under one main item. In this example, <b>Guides</b> opens two columns headed <b>Tutorials</b> and <b>Resources</b>.</p>
  <p>If your site has a visual preview, find the menu in the dashboard and click <b>Edit visually</b>. You can also use the <b>Edit menu</b> icon next to <b>+ New</b> if your site includes it in the toolbar.</p>
</div>
<?php echo $hb->shot('mega-overview.webp', 'Two-column mega menu in the dashboard with Edit visually highlighted'); ?>
<div class="hb-prose">
  <p>Choose a main item and click the link you want to change in the preview. Use <b>Structure</b> to show or hide the list of columns, groups and links. Drag an item to its new position or choose <b>Move</b> in the edit dialog.</p>
</div>
<?php echo $hb->shot('mega-visual.webp', 'Menu structure on the left and the rendered menu on the right with Getting started highlighted', 'Switch between <b>Desktop</b> and <b>Mobile</b> to check how the menu adapts to different screen sizes.'); ?>
<div class="hb-prose">
  <p>To rename “Getting started” to “Quick start” while keeping the same destination, change only the <b>Label</b>. Leave it blank to follow the title of the linked page. Use <b>Subtitle</b> for a short explanation if your layout displays one.</p>
</div>
<?php echo $hb->shot('mega-entry.webp', 'Edit dialog for Getting started with destination, label, subtitle and visibility'); ?>
<div class="hb-prose">
  <p>Click <b>Apply</b> to return to the preview. Check the result and click <b>Save changes</b>. The first time you save a detected menu, review the changes in the <b>Adopt menu</b> dialog and click <b>Save</b>. The original template stays available.</p>
</div>
<?php echo $hb->note('Shared groups', 'Editing a shared group updates every place it appears. To change only one instance, open that group first and choose “Create independent copy”.'); ?>

<h3>Footer</h3>
<div class="hb-prose">
  <p>Below the menus are the footer's fields: texts, links, link groups, logo and contact details such as phone, email and address. What's here appears on every page.</p>
</div>
<?php echo $hb->note('Don’t forget to save', 'nibbly applies changes to menus and footer only with “Save changes” in the bar at the bottom. “Discard” undoes everything since the last save. Before every change nibbly makes a backup; under “Backups” you bring back earlier versions.'); ?>
