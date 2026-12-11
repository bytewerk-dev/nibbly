<?php defined('NIBBLY_HANDBOOK') || exit; ?>
<div class="hb-prose">
  <p>In edit mode the bar at the top holds four tools. Changes to texts, images and links go online only when you save. Until then only you see them.</p>
</div>
<dl class="hb-fields">
  <div><dt><?php echo $hb->icon('undo', 'Undo'); ?> <?php echo $hb->icon('redo', 'Redo'); ?></dt><dd>Undo and redo, step by step. Keyboard: <?php echo $hb->key('⌘ Z', 'Ctrl Z'); ?> and <?php echo $hb->key('⌘ ⇧ Z', 'Ctrl ⇧ Z'); ?>. While you're typing in a text, the keys only affect that text.</dd></div>
  <div><dt><?php echo $hb->bar('Cancel'); ?></dt><dd>Discards all changes since the last save, without asking, and reloads the page.</dd></div>
  <div><dt><?php echo $hb->bar('Save', 'save', 'check'); ?></dt><dd>Saves and keeps edit mode on. Good in between, during longer work. Keyboard: <?php echo $hb->key('⌘ S', 'Ctrl S'); ?>.</dd></div>
  <div><dt><?php echo $hb->bar('Save & Exit', 'primary', 'check'); ?></dt><dd>Saves and shows the page again the way visitors see it.</dd></div>
</dl>
<?php echo $hb->shot('undo.webp', 'The bar in edit mode after a change; Undo, Cancel and the save buttons are marked', '<b>After a change.</b> Undo is now active. On the right, the two save buttons.'); ?>

<?php echo $hb->note('Don’t forget', 'If you click a link to another page in edit mode, nibbly asks whether you want to leave edit mode. When you close the tab, the browser warns you. Adding or deleting sections and list items, on the other hand, nibbly saves at once.'); ?>

<div class="hb-prose">
  <p>The bell at the top right of the dashboard and visual editor shows the 50 newest notifications for your account. They remain available after logout and expire after 24 hours. Use the trash button to delete an entry or “Delete all notifications” in the footer to clear your history. A dot on the bell marks new warnings or errors. The × on a toast dismisses the pop-up and keeps its history entry.</p>
</div>

<h3>When two people work at the same time</h3>
<div class="hb-prose">
  <p>If someone else edits the same page and saves before you, nibbly doesn't silently overwrite their work. The window <?php echo $hb->ui('Changed in the meantime'); ?> appears with your unsaved version and the currently saved version side by side. You can <?php echo $hb->ui('Keep editing'); ?>, save your changes as a file (<?php echo $hb->ui('Download my changes'); ?>) or discard them and load the new version. The easiest way: copy your text from the left box, reload and paste it again.</p>
</div>

<h3>Bringing back earlier versions</h3>
<div class="hb-prose">
  <p>Every time you save, nibbly keeps the previous version of the page or post; by default, the last 30 versions are kept (depending on the retention policy and protected versions). So even after saving you can go back to an earlier version, see <?php echo $hb->ref('backups'); ?>.</p>
</div>

<h3>View the content you are editing</h3>
<div class="hb-prose"><p>The dashboard top bar shows one frontend link. In an editor it reads <b>View page</b>, <b>View post</b> or <b>View event</b> and opens the current content in the same tab. The same link is available in the save area. In lists and settings it reads <b>Go to website</b> and opens the homepage. New unsaved content and global elements without their own public address also use the website link.</p><p>With unsaved changes, choose <b>Save and view</b>, <b>Discard and view</b> or <b>Cancel</b>. If saving fails, the editor stays open.</p><p>Use <b>⌘-click on Mac</b>, <b>Ctrl-click on Windows</b> or the <b>middle mouse button</b> to open the last saved version in a new tab without a save prompt. Your changes remain in the open editor.</p></div>

<h3>Undo in the content editor</h3>
<div class="hb-prose"><p>Page tools and the Undo/Redo buttons sit above the Save page box. The buttons and ⌘Z/Ctrl+Z use the same history for text, form fields and added, removed or moved blocks. Continuous typing is grouped into one step. Redo uses ⇧⌘Z/Ctrl+Shift+Z, or Ctrl+Y on Windows. New edits replace the redo history. Loading another page starts a new history.</p></div>
