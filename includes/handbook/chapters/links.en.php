<?php defined('NIBBLY_HANDBOOK') || exit; ?>
<div class="hb-prose">
  <p>In edit mode you simply click buttons and standalone links (such as “Learn more” or links in the footer). The <?php echo $hb->ui('Edit Link'); ?> window opens. Links inside body text are set via the toolbar, see <?php echo $hb->ref('texts'); ?>.</p>
</div>
<?php echo $hb->shot('link-editor.webp', 'The Edit Link window with text, link target, address and the options Open in new tab and Offer as download', '<b>Edit Link.</b> At the top the visible text, below it the target.'); ?>
<dl class="hb-fields">
  <div><dt>Text</dt><dd>What the button or link says.</dd></div>
  <div><dt>Link target</dt><dd>The select lists all pages of the website under <b>Site pages</b>. <b>Custom</b> takes any address, such as another website (with <code>https://</code>), an email address (<code>mailto:</code>) or a phone number (<code>tel:</code>).</dd></div>
  <div><dt>Open in new tab</dt><dd>Useful for links to other websites, so your page stays open.</dd></div>
  <div><dt>Offer as download</dt><dd>For files such as PDFs, Office documents or ZIP archives: the browser downloads the file instead of showing it. For other targets the option is greyed out.</dd></div>
</dl>
<div class="hb-prose">
  <p><?php echo $hb->btn('Save', 'primary'); ?> in the window applies the link to the page. Like all other changes, it goes online only when you save in the bar at the top.</p>
</div>
<?php echo $hb->note('Testing a link', 'In edit mode, clicking a link opens the window instead of the target page. To try it out, leave edit mode and then click the link.'); ?>

<h3>Linking cards to existing content</h3>
<div class="hb-prose">
  <p>A <b>Content reference</b> links a card to an existing page or post. Its title and image are inherited from the destination. Add this block using the plus between sections. Some websites also use the same picker in their card lists.</p>
</div>
<ol class="hb-steps">
  <li><span>In the Visual Editor, open the card with <b>Edit</b> in its toolbar. In the Content Editor, expand the corresponding section or list entry.</span></li>
  <li><span>Choose the <b>Content kind</b>: pages or posts. For pages, select a <b>Page section</b> in the expandable tree and optionally a <b>Page type</b>. Descendants are included; <b>Direct children only</b> restricts the choices to immediately assigned pages. For posts, choose a <b>Post category</b> instead. Selecting several sections or categories combines their matching content.</span></li>
  <li><span>Select the destination under <b>Page or post</b>. Only matching, available content is listed.</span></li>
  <li><span>Leave <b>Title</b> empty to inherit the destination’s title. Your own text applies only to this card. The card image is inherited too; <b>Choose another image</b> lets you use your own and enter its description.</span></li>
  <li><span><b>Use original title</b> and <b>Use original image</b> remove an override. Subsequent changes to the destination are then inherited again. In the Visual Editor, apply the dialog first, then save in the top bar; in the Content Editor, save the page.</span></li>
</ol>
<?php echo $hb->shot('content-reference.webp', 'Content picker with page-section tree, destination page, custom card title and inherited image', '<b>Content reference.</b> This card has its own title; its image still comes from the linked page.'); ?>
<?php echo $hb->note('Your selection is retained', 'Changing the filters never silently replaces an existing destination. If it falls outside the filters, a notice appears. If it is no longer available, choose another destination; visitors will not see an empty reference card.'); ?>
