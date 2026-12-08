<?php
/** Private visual editor for one existing newsletter draft. */
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: same-origin');
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/../includes/session-helper.php';
require_once __DIR__ . '/../includes/newsletter-draft.php';
nibblySessionStart();
$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
if (!nibblySessionValidate()) {
    if (nibblyNewsletterValidId($id)) $_SESSION['redirect_after_login'] = 'newsletter-draft.php?id=' . $id;
    header('Location: index.php');
    exit;
}
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) { http_response_code(405); header('Allow: GET, HEAD'); exit; }
if (!nibblyNewsletterModuleEnabled()) { http_response_code(403); exit; }
$campaign = nibblyNewsletterCampaign($id);
if (!$campaign || !empty($_SERVER['PATH_INFO'])) { http_response_code(404); exit; }
$dashboard = 'dashboard.php#newsletter/' . $id;
if (($campaign['status'] ?? '') !== 'draft') { header('Location: ' . $dashboard); exit; }

require_once __DIR__ . '/lang/i18n.php';
require_once __DIR__ . '/../includes/theme-defaults.php';
$theme = nibblyThemeSettings(nibblyNewsletterSiteSettings()['theme'] ?? []);
$editorTheme = nibblyEditorThemeOptions($theme);
$escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$settings = nibblyNewsletterSettings();
$lang = defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en';
$siteView = __DIR__ . '/../includes/site-newsletter-draft.php';
$view = is_file($siteView) ? require $siteView : [];
$blocks = $campaign['blocks'] ?? [];
$limitReached = defined('NIBBLY_NEWSLETTER_BLOCK_LIMIT') && count($blocks) >= NIBBLY_NEWSLETTER_BLOCK_LIMIT;
$tagValues = nibblyNewsletterTagValues(null, ['webUrl' => '#', 'unsubscribeUrl' => '#']);
$renderBlock = $view['renderBlock'] ?? static function ($block) use ($settings, $lang, $tagValues) {
    $html = nibblyNewsletterApplyTags(nibblyNewsletterBlocksHtml([$block], $settings['accentColor'], $lang), $tagValues, true);
    // Mail uses the public origin. Locally uploaded assets in a draft belong to this installation.
    $public = htmlspecialchars(nibblyNewsletterBaseUrl(), ENT_QUOTES, 'UTF-8');
    return str_replace(' src="' . $public . '/assets/', ' src="../assets/', $html);
};
$asset = static fn(string $file) => '../' . $file . '?v=' . filemtime(dirname(__DIR__) . '/' . $file);
$context = ['id' => $id, 'revision' => nibblyNewsletterContentRevision($campaign), 'subject' => $campaign['subject'],
    'csrfToken' => $_SESSION['csrf_token'], 'lang' => $lang, 'imageWidth' => !empty($view['imageWidth']), 'blocks' => []];
?>
<!doctype html>
<html lang="<?= $escape(_nbAdminLang()) ?>" data-site-theme="<?= $editorTheme['mode'] === 'dark' ? 'dark' : 'light' ?>"
      data-theme-preset="<?= $escape($editorTheme['preset']) ?>" data-density="<?= $escape($editorTheme['density']) ?>"
      data-font="<?= $escape($editorTheme['font']) ?>" data-font-size="<?= $escape($editorTheme['fontSize']) ?>"<?= empty($theme['buttonGlow']) ? ' class="editor-flat"' : '' ?>><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $escape($campaign['subject'] . ' · ' . t('newsletter.status_draft')) ?></title>
<?php foreach (array_merge(['admin/fonts.css', 'css/nibbly-admin-tokens.css', 'css/nibbly-admin-components.css', 'css/inline-editor.css', 'css/rich-editor.css', 'css/image-manager.css'], $view['styles'] ?? [], ['css/newsletter-draft.css']) as $style): ?>
<link rel="stylesheet" href="<?= $escape($asset($style)) ?>">
<?php endforeach; ?>
<?php if (is_file(dirname(__DIR__) . '/css/visual-create.css')): ?><link rel="stylesheet" href="<?= $escape($asset('css/visual-create.css')) ?>"><?php endif; ?>
<?= nibblyThemeServerStyle($theme) ?>
<style>:root { --editor-btn-radius: <?= max(0, min(24, (int)$theme['buttonRadius'])) ?>px; }</style>
<?php if ($editorTheme['mode'] === 'system'): ?>
<script>
const adminColorScheme = matchMedia('(prefers-color-scheme: dark)');
function syncDraftTheme() { document.documentElement.dataset.siteTheme = adminColorScheme.matches ? 'dark' : 'light'; }
syncDraftTheme();
adminColorScheme.addEventListener('change', syncDraftTheme);
</script>
<?php endif; ?>
</head><body class="nl-draft">
<nav class="nl-draft-nav" aria-label="<?= $escape(t('visual_editor')) ?>">
    <a href="dashboard.php"><?= $escape(t('dashboard')) ?></a>
    <button type="button" data-nb-create aria-haspopup="dialog"><?= $escape('+ ' . t('create.new')) ?></button>
    <a href="<?= $escape($dashboard) ?>" id="draft-content-editor"><?= $escape(t('newsletter.edit_campaign')) ?></a>
    <span><?= $escape(t('newsletter.status_draft')) ?></span>
</nav>
<main id="draft-reader" lang="<?= $escape($lang) ?>" class="<?= $escape($view['mainClass'] ?? '') ?>">
    <header class="nl-draft-heading <?= $escape($view['headingClass'] ?? '') ?>">
        <?php if (!empty($view['logo'])): ?><img class="nl-draft-brand" src="<?= $escape($view['logo']) ?>" alt="<?= $escape($view['brand'] ?? '') ?>"><?php endif; ?>
        <h1><?= $escape(nibblyNewsletterApplyTags((string)$campaign['subject'], $tagValues, false)) ?></h1>
        <button type="button" data-draft-action="subject"><?= $escape(t('newsletter.subject') . ' · ' . t('edit')) ?></button>
    </header>
    <div class="nl-draft-blocks <?= $escape($view['bodyClass'] ?? '') ?>" style="<?= $escape($view['style'] ?? '') ?>">
        <button class="nl-draft-first" type="button" data-draft-action="first" <?= $limitReached ? 'disabled' : '' ?>>+ <?= $escape(t($blocks ? 'newsletter.draft_add' : 'newsletter.draft_first')) ?></button>
        <?php if ($limitReached): ?><p><?= $escape(t('newsletter.draft_limit')) ?></p><?php endif; ?>
        <?php foreach ($blocks as $index => $stored):
            $block = nibblyNewsletterCleanBlocks([$stored])[0] ?? null;
            if (!$block) continue;
            $context['blocks'][$index] = $block;
        ?>
        <section class="nl-draft-block" data-block-index="<?= (int)$index ?>">
            <div class="nl-draft-content" inert><?= $renderBlock($block) ?></div>
            <div class="nl-draft-tools" lang="<?= $escape(_nbAdminLang()) ?>">
                <button type="button" data-draft-action="edit"<?= $block['type'] === 'divider' ? ' hidden' : '' ?>><?= $escape(t('newsletter.type_' . $block['type']) . ' · ' . t('edit')) ?></button>
                <button type="button" data-draft-action="up" aria-label="<?= $escape(t('newsletter.move_up')) ?>" title="<?= $escape(t('newsletter.move_up')) ?>" <?= $index === 0 ? 'disabled' : '' ?>>↑</button>
                <button type="button" data-draft-action="down" aria-label="<?= $escape(t('newsletter.move_down')) ?>" title="<?= $escape(t('newsletter.move_down')) ?>" <?= $index === count($blocks) - 1 ? 'disabled' : '' ?>>↓</button>
                <button type="button" data-draft-action="delete"><?= $escape(t('btn.delete')) ?></button>
                <button type="button" data-draft-action="insert" <?= $limitReached ? 'disabled' : '' ?>>+ <?= $escape(t('newsletter.draft_add')) ?></button>
            </div>
        </section>
        <?php endforeach; ?>
    </div>
</main>
<p id="draft-error" role="alert"></p>
<script type="application/json" id="draft-context"><?= json_encode($context, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
<script>
window.NB_LANG = <?= json_encode(array_merge(tAll(), tEditorAll()), JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
function t(key, params) {
    let value = window.NB_LANG[key] || key;
    for (const [name, text] of Object.entries(params || {})) value = value.replace('{' + name + '}', text);
    return value;
}
</script>
<?php foreach (['js/rich-editor.js','js/image-manager.js','js/newsletter-block-fields.js','js/visual-create.js','js/newsletter-draft.js'] as $script): ?>
<script src="<?= $escape($asset($script)) ?>" <?= $script === 'js/rich-editor.js' ? 'data-site-host="' . $escape(nibblyEditorialSiteHost()) . '"' : '' ?>></script>
<?php endforeach; ?>
</body></html>
