<?php defined('NIBBLY_HANDBOOK') || exit; ?>
<div class="hb-prose">
  <p>nibbly can work with an AI service such as OpenAI, Anthropic (Claude) or OpenRouter. This needs your own account with that service and an API key<?php echo $hb->isAdmin ? ', which you enter under Settings › ' . $hb->ui('AI Settings') : ', which an admin enters'; ?>. Without a key, the dashboard shows the notice that AI isn't configured.</p>
</div>
<div class="hb-cards">
  <div class="hb-card"><h4>Assistant</h4><p>A chat on the dashboard's start page and, if switched on, in the Visual Editor. It answers questions and prepares changes that you review and release with “Apply changes”. “Undo” takes them back.</p></div>
  <div class="hb-card"><h4>Text and SEO</h4><p>Fills in a page's SEO title, meta description and short answer, suggests texts and translates pages, news, events and profiles into another language.</p></div>
  <div class="hb-card"><h4>Image generator</h4><p>Creates images from a description, in the dashboard and in the media library. AI images get a label as EU law requires.</p></div>
</div>
<h3>Page tools: proofreading, SEO and featured image</h3>
<div class="hb-prose">
  <p>Open a page or news post and choose <b>Page tools</b>: beside the save actions in the content editor, or beside Visual Editor in the website toolbar. Both open the same tools. Clicking the website toolbar's SEO status opens the SEO settings directly.</p>
  <p>Save pending editor changes first. Tools work on the saved version. If someone changes it meanwhile, applying changes is blocked to prevent overwrites. Successful writes create a backup; closing the tools refreshes the editor.</p>
</div>
<dl class="hb-fields">
  <div><dt>Proofreading</dt><dd>Reviews the current page's text, including nested content blocks. Long pages use several requests. Corrections and optional wording suggestions show the original, replacement and reason. Corrections start selected; wording suggestions do not. Review the selection and choose <b>Apply selected changes</b>. Links and HTML structure are preserved. Global elements, linked pages and technical fields are not included. This uses the configured Text/SEO model; each batch counts toward AI usage.</dd></div>
  <div><dt>SEO</dt><dd>Shows the technical SEO check and, when a page preview is available, also checks the actual rendered main heading. AI suggests a title, meta description, short answer and sharing metadata, alongside concrete content improvements. <b>Copy suggestions into fields</b> only fills the form; <b>Save settings</b> writes the data. Advanced settings include sharing image, canonical URL and indexing. AI never changes indexing settings. Scores do not guarantee rankings; noindex may be intentional on an unpublished prototype.</dd></div>
  <div><dt>Featured image</dt><dd>Choose an image from the media library and edit its alternative text. News also provides photo credit and lead image display settings. Content images remain editable in their blocks. Suitable entry types get a hint when a featured image is missing. <b>Develop an image idea with AI</b> first suggests an editable prompt. Only <b>Generate image</b> starts an image job. Select the result as the featured image and save separately. Verify the suggested alternative text against the finished image. Closing the tools does not cancel an active job; its result remains available in the media library.</dd></div>
</dl>

<h3>Edit SEO for multiple entries</h3>
<div class="hb-prose">
  <p>In the <b>Pages</b> and <b>News</b> lists, choose <b>Edit SEO in bulk</b>. The first 25 matches in the current list are initially selected, including matches from subsequent pages. Deselect individual entries, or switch to all pages or news and filter by content type, language and status. Custom page types are included in the content type filter.</p>
  <p>The default fills missing SEO titles and descriptions only. You can include social sharing text and answer summaries, or choose to suggest replacements for existing fields. <b>Prepare job</b> saves the selection only. <b>Generate / resume suggestions</b> starts requests using the configured Text/SEO model and its usage limits.</p>
  <p>Review old and proposed values together, then deselect unwanted entries. Content advice appears separately. <b>Apply selected changes</b> saves the SEO fields. Each changed file gets its own verified backup immediately before saving. A failed backup prevents that file from being changed. Backups are available in the normal page or news history, with the configured retention policy.</p>
  <p>Individual errors do not stop the remaining entries. A concurrent content change causes a conflict; prepare a new job for that entry. Pausing or closing stops after the active requests. <b>Resume saved jobs</b> lists your recent jobs. They do not continue by themselves while the window is closed. Retrying an interrupted AI request is explicit and may incur another charge.</p>
  <p>The general chat can prepare the same workflow, for example: “Fill missing SEO settings for all news posts.” Its link opens the preselected form without starting generation or saving content. Bulk SEO preserves content, URLs, publication and indexing settings.</p>
  <p>Large jobs show 20 results at a time. Actions at the bottom of the window remain accessible while scrolling. Use <b>Errors and conflicts</b> to find problematic entries. <b>Retry saving</b> applies existing proposals without new AI requests.</p>
  <p><b>Batch size:</b> Select 25 entries by default or optionally 50. New jobs are limited to 50 entries. Up to ten AI requests run concurrently; servers without PHP worker support process them sequentially. Usage limits include running requests. Pause takes effect after active requests finish. Older, larger jobs remain available and continue in runs of at most 50 entries.</p>
  <p><b>Act on content notes:</b> Select notes in a saved SEO job or use <b>Select next notes</b>. <b>Prepare text changes</b> creates a separate job based on current page revisions. Generation only starts when explicitly requested. Compare original and suggested text with the explanation, and deselect individual edits. Applying selected changes saves only reviewed text with a verified backup per file. Concurrent page edits prevent overwriting.</p>
  <p>The AI can revise existing text. Missing facts, images, links, layout and structural tasks may remain under <b>Still requires editorial work</b>. Truncated context is identified. Original notes remain in the SEO job; <b>Open text review</b> opens the associated text job. Notes can also be exported as a text task list.</p>
</div>

<?php if ($hb->isAdmin): ?>
<?php echo $hb->shot('settings-ai.webp', 'AI settings with provider, API key, features and limits', '<b>AI settings.</b> Provider and key, which features are active, monthly budget and what editors may do.'); ?>
<dl class="hb-fields">
  <div><dt>Model list</dt><dd>For OpenRouter, available text and image models are loaded from the provider and cached for up to 24 hours, grouped by provider, with newer models first in each group. Click a provider row to expand or collapse its models. Initially only the selected model’s group is open; search results expand their groups automatically. Arrow keys navigate; Right/Left expand or collapse groups, and Enter selects a model or toggles a provider group. The <b>Main providers only</b> checkbox is enabled by default and shows Anthropic, OpenAI, Google and Mistral. Uncheck it to see all providers; an already selected model ID stays unchanged. <b>Fetch current list</b> refreshes it immediately; the count and timestamp appear underneath. Your selected models stay unchanged. If loading fails, previous suggestions remain available and a message explains the error.</dd></div>
  <div><dt>Features</dt><dd>Assistant, text and SEO generation, image generation, and whether the chat appears in the Visual Editor and in the dashboard.</dd></div>
  <div><dt>Limits</dt><dd>A monthly budget and requests per day protect against unexpected costs. <?php echo $hb->ui('Usage this month'); ?> shows where you stand.</dd></div>
  <div><dt>What editors may do</dt><dd>Sets what the assistant may do for editors, such as publishing, generating images or creating new pages.</dd></div>
</dl>
<?php echo $hb->note('Privacy', 'Texts and images you send to the AI go to the chosen provider. Don’t include confidential or personal data that doesn’t belong there.'); ?>
<?php endif; ?>
