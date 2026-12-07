<?php
/**
 * Standard page template (Front Controller).
 *
 * Renders any page that has a JSON content file but no custom PHP template.
 * Expects the following variables to be set by the router:
 *   $lang     — language code (e.g. 'en')
 *   $slug     — page slug (e.g. 'example')
 *   $basePath — '' for root URLs, '../' for language-prefixed URLs
 */

if (!isset($lang) || !isset($slug)) {
    http_response_code(500);
    echo 'Missing $lang or $slug';
    return;
}

$_includeBase = dirname(__DIR__) . '/';
require_once $_includeBase . 'includes/page-path.php';
$contentPage = nibblyPageContentKey($lang, $slug);
if ($contentPage === '') {
    http_response_code(404);
    include $_includeBase . '404.php';
    return;
}

// Load config if not already loaded
if (!defined('SITE_LANG_DEFAULT')) {
    require_once $_includeBase . 'admin/config.php';
}

if (isset($_GET['nb_agent_preview']) && is_file($_includeBase . 'includes/ai/agent/preview.php')) {
    require_once $_includeBase . 'includes/ai/agent/preview.php'; // owner-only preview of an AI change set
    nibblyAgentPreviewBoot();
}
$_previewData = function_exists('nibblyContentOverlayFor') ? nibblyContentOverlayFor($contentPage) : null;

$jsonPath = nibblyPageJsonPath(dirname(__DIR__), $lang, $slug);
if (!file_exists($jsonPath) && $_previewData === null) {
    http_response_code(404);
    include $_includeBase . '404.php';
    return;
}

$data = $_previewData ?? json_decode(file_get_contents($jsonPath), true);
if (!$data) {
    http_response_code(500);
    echo 'Failed to parse content file';
    return;
}

require_once $_includeBase . 'includes/access-guard.php';
nibblyAccessEnforceMaintenance();
nibblyAccessEnforcePage($contentPage, $data);

// Set template variables from JSON
$pageTitle = $data['title'] ?? ucfirst(str_replace('-', ' ', $slug));
$pageDescription = $data['description'] ?? '';
$currentLang = $lang;
$currentPage = $slug;

if (!isset($basePath)) {
    $basePath = '../';
}

// Site-specific page customizations (survives core updates).
// Use this to set $pageExternalStyles, $pageExternalScripts, $pageClass, etc.
$_sitePageHook = $_includeBase . 'includes/site-page-hook.php';
if (file_exists($_sitePageHook)) {
    include $_sitePageHook;
}

// Render page
include $_includeBase . 'includes/header.php';
include $_includeBase . 'includes/content-loader.php';
?>

    <!-- Main Content -->
    <main class="main-content" id="main-content">
        <div class="content-inner">
            <?php echo renderBreadcrumb($contentPage, $basePath); ?>
            <?php if (!empty($data['showPageTitle'])): ?><h1><?= editableText($contentPage, 'title') ?></h1><?php endif; ?>
            <?php echo renderAllSections($contentPage); ?>
            <?php if (!empty($data['form']) && is_string($data['form'])): ?>
                <?php require_once $_includeBase . 'includes/forms.php'; ?>
                <?php echo nibblyFormRender($data['form'], ['basePath' => $basePath, 'lang' => $currentLang]); ?>
            <?php endif; ?>
        </div>
    </main>

<?php
include $_includeBase . 'includes/sidebar.php';
include $_includeBase . 'includes/footer.php';
