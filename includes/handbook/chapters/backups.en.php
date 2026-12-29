<?php defined('NIBBLY_HANDBOOK') || exit; ?>
<div class="hb-prose">
  <p>You can save a single revision or back up multiple items together.</p>
</div>
<div class="hb-cards">
  <div class="hb-card"><h4>Backups of a page or post</h4><p>Every time you save, nibbly keeps the previous version. By default, the last 30 versions are kept for each page and language, or for each post.</p></div>
  <?php if ($hb->isAdmin): ?><div class="hb-card"><h4>Website backup</h4><p>A ZIP file of the whole website or of editorial content with optional media.</p></div><?php endif; ?>
</div>

<h3>Bringing back an earlier version of a page or post</h3>
<ol class="hb-steps">
  <li><span>Open the page on the website. If it has backups, a select with date and time appears in the middle of the bar.</span></li>
  <li><span>Pick the version you want and click <?php echo $hb->bar('Apply'); ?>.</span></li>
  <li><span>After confirming, the page reloads with the old version. The version it replaces is backed up first, so you can always go back.</span></li>
</ol>
<div class="hb-prose">
  <p>In the dashboard you find the same backups in a page's Content Editor and in the sidebar of the post editor, with <?php echo $hb->ui('View'); ?> to compare first.<?php if ($hb->module('menus') && $hb->isAdmin): ?> Menus and footer have their own backups, see <?php echo $hb->ref('menus'); ?>.<?php endif; ?></p>
</div>

<h3>Keep a page version</h3>
<ol class="hb-steps">
  <li><span>Open the page in the Content Editor and select its language. Under <?php echo $hb->ui('Backups'); ?>, find the version by date and time. Use <?php echo $hb->ui('View'); ?> to check its contents.</span></li>
  <li><span>Click the <?php echo $hb->ui('Keep this version'); ?> bookmark beside the version. Give it a label such as “Before the relaunch” if you wish, then click <?php echo $hb->ui('Save'); ?>. Protected versions are kept in addition to those retained automatically.</span></li>
  <li><span>To change the label, open <?php echo $hb->ui('Edit protection'); ?> beside the same version. If you choose <?php echo $hb->ui('Remove protection'); ?>, the usual retention rule applies to that version at the next cleanup.</span></li>
</ol>

<?php if ($hb->isAdmin): ?>
<h3>Page history retention</h3>
<p>In the dashboard, open <?php echo $hb->ui('Backup'); ?> and expand <?php echo $hb->ui('Page history retention'); ?>. The policy applies across the site. Each page, subpage and language version has its own history.</p>
<dl class="hb-fields">
  <div><dt>Latest versions</dt><dd>Keep the most recent unprotected versions. The default is 30. The dropdown shows the number configured for your site.</dd></div>
  <div><dt>Calendar tiers</dt><dd>Keep the five most recent unprotected versions. Also keep the newest unprotected version from each of the last seven days, four calendar weeks, twelve months and two years with edits. One version can cover a day, a week and a month. Periods without edits use no slots.</dd></div>
</dl>
<p>Choose a policy, then pick a page that has backups under <?php echo $hb->ui('Preview for a page'); ?>. The list shows which existing versions would be kept or removed. Click <?php echo $hb->ui('Save'); ?> to apply the policy. Cleanup takes place the next time someone saves that page, after nibbly has backed up its previous version.</p>

<h3>Website backup</h3>
<?php echo $hb->shot('backups.webp', 'Backup area with Create Backup, restore and stored backups', '<b>Backup.</b> Create and restore at the top, below the stored backups and the schedule.'); ?>
<dl class="hb-fields">
  <div><dt>Full website</dt><dd>The default for upgrades and moves. Check file counts and uncompressed sizes before creating the ZIP. A copy stays on the server after download. Manual backups remain until you delete them.</dd></div>
  <div><dt>Editorial content</dt><dd>Choose this profile before editing text. It covers supported pages, posts and shared content such as menus, people and events. Forms, submissions, accounts, settings, templates and custom extensions are excluded. Check warnings about omitted records such as password-protected pages.</dd></div>
  <div><dt>Include media</dt><dd>Selected initially. Keep it selected to recover deleted images, originals, variants and documents. When you clear it, media files and metadata stay unchanged on the target. Check that the required images are already there.</dd></div>
  <div><dt>Restore editorial content</dt><dd>Select a stored backup or upload your own trusted ZIP. Check new and changed files and missing references. By default, later additions stay in place. The default mode blocks losses in shared records.</dd></div>
  <div><dt>Preview exact restore</dt><dd>This second preview applies to the whole supported profile. Check deletions and shared records. Only tick the confirmation box if you want to remove later additions. With media this includes extra images, documents and active metadata. Text-only archives leave media alone. Omitted files and trash are excluded.</dd></div>
  <div><dt>Staging and live</dt><dd>Under Editorial content → Scheduled backups, save the same project ID on both sites before backing up. Scheduling can stay off. Create the ZIP on the source and upload it on the target. The ID must still match when restoring. Without a project ID the archive remains bound to the original site. Nibbly version, languages and templates must match. Absolute links remain unchanged.</dd></div>
  <div><dt>Confirm</dt><dd>Confirm within five minutes. Uploaded ZIPs are transferred again. A manual full backup is created before changes. Entire files are replaced. Check affected pages afterwards and keep the indicated safety copy.</dd></div>
  <div><dt>Restore a full archive</dt><dd>Full restore includes program files. Content only from a full archive can replace accounts, settings, submissions and templates and delete pages and posts missing from the archive. Back up private files outside the website separately, including external AI keys and hosting credentials. Provision these separately on a new host.</dd></div>
  <div><dt>Automatic backups</dt><dd>The editorial schedule starts disabled. Choose media, the interval in days, retention and storage limit separately. The existing cron trigger checks the full backup first.</dd></div>
  <div><dt>Remote copies</dt><dd>Select and save active destinations separately for editorial backups. The selection applies to manual and scheduled uploads. Supported destinations include Dropbox, Google Drive, OneDrive, FTP/FTPS, SFTP/SCP, S3 and WebDAV. Use encrypted connections and create the displayed subfolder first for WebDAV. Manage retention of remote editorial copies at the provider.</dd></div>
  <div><dt>Refresh locations</dt><dd>Scan enabled destinations to see remote-only backups. A check mark means that the file appeared in the last listing. A question mark indicates an unchecked location. An exclamation mark indicates an error or conflict.</dd></div>
  <div><dt>Transfer copies</dt><dd>Choose ↑ to upload a missing copy or ↓ to copy an archive to the Nibbly server. Download saves the ZIP to your device. For remote-only archives, choose a source first. Restoration requires separate confirmation. The trash icon in the list removes only the local copy.</dd></div>
  <div><dt>Automatic upload</dt><dd>Choose a rule for each profile. By default every enabled destination selected for the profile gets a copy. With a primary and fallback, the fallback receives the ZIP only if the primary fails. Local only still allows manual transfers.</dd></div>
</dl>
<?php echo $hb->note('Careful', 'At the very bottom of the Backup area is “Full reset”. It deletes the whole website and can’t be undone. Download a current backup first.'); ?>
<?php endif; ?>
