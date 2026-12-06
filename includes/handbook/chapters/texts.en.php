<?php defined('NIBBLY_HANDBOOK') || exit; ?>
<div class="hb-prose">
  <p>In edit mode you click into a text and start typing, as in a word processor. There are two kinds of text fields:</p>
  <ul>
    <li><b>Short texts</b> such as headings, captions or labels. They are plain text without formatting. <?php echo $hb->key('Enter'); ?> finishes the field. If you empty a field completely, nibbly restores the old text.</li>
    <li><b>Body text</b> such as paragraphs. As soon as you click into it, a small toolbar appears above it.</li>
  </ul>
</div>
<?php echo $hb->shot('text-toolbar.webp', 'A paragraph in edit mode with the formatting toolbar above it', '<b>Toolbar for body text.</b> Block format, bold, italic, insert and remove link, footnote, clean formatting, the HTML view and, for text blocks, split and style.'); ?>
<dl class="hb-fields">
  <div><dt>Paragraph ▾</dt><dd>The block format of the element at the caret: paragraph, heading 2 to 4 or quote. One click opens the list, a second one changes the format of that paragraph only.</dd></div>
  <div><dt>B / I</dt><dd>Bold and italic for the selected text. Keyboard: <?php echo $hb->key('⌘ B', 'Ctrl B'); ?> and <?php echo $hb->key('⌘ I', 'Ctrl I'); ?>.</dd></div>
  <div><dt><?php echo $hb->icon('link', 'Insert link'); ?> Insert link</dt><dd>Select a word or phrase first, then click; without a selection you get a hint. You pick a page of the website or enter an address, see <?php echo $hb->ref('links'); ?>. With the caret inside an existing link the button opens that link: text, target and “Open in new tab” can be changed, an empty target removes the link.</dd></div>
  <div><dt>Remove link</dt><dd>Turns the link at the caret or in the selection back into plain text.</dd></div>
  <div><dt>Footnote</dt><dd>Select the text of the note and click the footnote symbol. Visitors see a small number there; the text appears on hover or tap. A second click on an existing footnote turns it back into normal text.</dd></div>
  <div><dt>Split block here</dt><dd>In text blocks of pages and posts: splits the block in two at the caret. The way back is “Merge with next block” in the block’s toolbar. Both save at once and reload the page.</dd></div>
  <div><dt>Detect blocks</dt><dd>In text blocks of pages and posts: turns recognised headings, quotes, lists, images and audio, video (YouTube / Vimeo), SoundCloud or embed links (Spotify, Mixcloud, Dailymotion) inside one text block into separate blocks on click, leaving all other text in the block untouched.</dd></div>
  <div><dt>Text box style</dt><dd>In text blocks of pages and posts: a menu with the looks your website knows for a text block, for example “Highlight”. It applies to the whole block, not to selected text, and saves at once. Which styles exist is defined by the website in <code>content/text-styles.json</code>.</dd></div>
  <div><dt>Clean formatting</dt><dd>Removes bold, italic and other markup from the selected text.</dd></div>
  <div><dt>&lt;/&gt; HTML</dt><dd>Shows the paragraph as HTML code. Only needed if you know exactly what you're doing.</dd></div>
</dl>

<h3>Tips</h3>
<div class="hb-prose">
  <ul>
    <li><b>Pasting text from Word or an email:</b> nibbly checks pasted HTML for unsafe content. Use the cleanup notice or the magnifier to review remaining imported formatting.</li>
    <li><b>Cancel a single field:</b> <?php echo $hb->key('Esc'); ?> discards the change in the field you're typing in.</li>
    <li><b>Multilingual websites:</b> each language has its own version of the page. Switch the language on the website and edit the translation there.</li>
    <li><b>Image in a text block:</b> Through <?php echo $hb->icon('edit', 'Edit'); ?> in the block’s toolbar a text block gets an image the text flows around: image, alt text, position (right, left, bottom right), size and frame. The trash button beside the image path removes the image again.</li>
    <li><b>Fields you can't see:</b> some texts only appear in a certain state, for example on a phone. You find them via <?php echo $hb->icon('edit', 'Edit'); ?> in the section's toolbar or in the Content Editor.</li>
  </ul>
</div>

<h3>Check imported formatting</h3>
<div class="hb-prose"><p>When you paste formatted HTML, <b>Clean up</b> cleans the pasted fragment. It removes WordPress layout wrappers, known import classes and inline styles while keeping images, captions, links and paragraphs. Use the magnifier to check the whole field, including in Code view. <b>Clear all styles</b> immediately removes all classes and inline styles. This turns footnotes into ordinary text. Undo restores the previous content in one step.</p><p>Use <b>Open in a new tab</b> when editing a link to choose its target. Web links to another domain open in a new tab by default and suppress the referrer.</p><p><b>Keep</b> hides the notice for that unchanged content. Use the magnifier to check again at any time, including older text. <b>Page tools → Formatting</b> lists affected HTML fields with <b>Go to field</b>. The magnifier next to Page tools opens this check even with unsaved edits. In the Visual Editor the notice appears while editing the text field. The check requires neither AI nor an API key.</p></div>
