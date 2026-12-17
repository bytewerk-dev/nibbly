<?php
/** The frontend and dashboard create the same records through the existing domain writers. */
if (!defined('NIBBLY_ADMIN_DIR')) { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/page-directory.php';
require_once dirname(__DIR__, 2) . '/includes/news-helper.php';

$settings = is_file(SETTINGS_PATH) ? json_decode((string)file_get_contents(SETTINGS_PATH), true) : [];
$modules = $settings['modules'] ?? [];
$types = ['page' => ['kind' => 'page', 'label' => t('directory.page')]];
$sections = nibblyNewsSiteDeclarations()['sections'] ?? [];
if (($modules['news'] ?? true) !== false) {
    foreach ((array)$sections as $slug => $label) {
        if (is_string($slug) && preg_match('/^' . nibblyNewsSlugPattern() . '$/D', $slug) && is_string($label)) {
            $types['news/' . $slug] = ['kind' => 'news', 'label' => $label, 'category' => $slug];
        }
    }
    if (count($types) === 1) $types['news'] = ['kind' => 'news', 'label' => t('create.post')];
}
foreach (['newsletter' => 'nav.newsletter', 'events' => 'create.event', 'people' => 'create.person'] as $kind => $label) {
    if ($modules[$kind] ?? ($kind !== 'newsletter')) $types[$kind] = ['kind' => $kind, 'label' => t($label)];
}
if (isAdmin() && ($modules['forms'] ?? true)) {
    $types['form'] = ['kind' => 'editor', 'label' => t('create.form'), 'href' => 'dashboard.php?newForm=1#settings/forms'];
}
// Site-owned modules can register a dashboard creation destination for the current role.
$extension = dirname(__DIR__, 2) . '/includes/site-create-actions.php';
if (is_file($extension)) {
    foreach ((array)(require $extension) as $key => $entry) {
        if (!is_string($key) || isset($types[$key]) || !is_array($entry) || empty($entry['label'])
            || !preg_match('/^dashboard\.php#[a-z0-9_\/-]+$/Di', $entry['href'] ?? '')) continue;
        if (!empty($entry['adminOnly']) && !isAdmin()) continue;
        if (isset($entry['module']) && empty($modules[$entry['module']])) continue;
        $types[$key] = ['kind' => 'editor', 'label' => nibblyDirectoryLabel($entry['label']), 'href' => $entry['href']];
    }
}
if ($action === 'load-create-options') {
    $directory = [];
    foreach (nibblyPageDirectory() as $node) {
        $directory[] = array_intersect_key($node, array_flip(['id','page','slug','lang','label','parent','contentType','childType']));
    }
    jsonResponse(true, [
        'types' => $types, 'directory' => $directory, 'pageTypes' => array_map(static fn($v) => $v['label'], nibblyPageTypes()),
        'languages' => $SITE_LANGUAGES, 'defaultLang' => SITE_LANG_DEFAULT,
        'categories' => isset($types['news']) ? nibblyNewsCategories() : [],
    ]);
}

foreach (['type','requestId','lang','title','parentId','segment','contentType','category','date'] as $field) {
    if (isset($_POST[$field]) && !is_string($_POST[$field])) jsonResponse(false, null, t('api.invalid_json'));
}
$type = $types[$_POST['type'] ?? ''] ?? null;
if (!$type || $type['kind'] === 'editor') jsonResponse(false, null, 'Forbidden');
$token = (string)($_POST['requestId'] ?? '');
if (!preg_match('/^[a-f0-9-]{32,40}$/D', $token)) jsonResponse(false, null, t('api.invalid_json'));
$input = array_intersect_key($_POST, array_flip(['type','lang','title','parentId','segment','contentType','category','date']));
ksort($input);
$fingerprint = hash('sha256', serialize($input));
$previous = $_SESSION['visualCreates'][$token] ?? null;
if ($previous) {
    if (!hash_equals($previous['input'], $fingerprint)) jsonResponse(false, null, t('conflict.changed'));
    jsonResponse(true, $previous['result']);
}
$lang = (string)($input['lang'] ?? SITE_LANG_DEFAULT);
$title = trim((string)($input['title'] ?? ''));
if ($title === '' || !isset($SITE_LANGUAGES[$lang])) jsonResponse(false, null, t('create.required'));
$kind = $type['kind'];
// The public router resolves migration redirects before it looks for content.
$checkRedirect = static function (string $url): void {
    require_once dirname(__DIR__, 2) . '/includes/redirect-helper.php';
    foreach (loadRedirects() as $rule) {
        if (matchRedirect($rule, $url) !== null) jsonResponse(false, null, t('create.invalid_address'));
    }
};
// Forward only the inputs belonging to this creation. No existing record can become the target.
$_POST = ['csrf_token' => $_POST['csrf_token']];
switch ($kind) {
    case 'page':
        $parentId = (string)($input['parentId'] ?? '');
        $nodes = nibblyPageDirectory($lang);
        if ($parentId !== '' && !isset($nodes[$parentId])) jsonResponse(false, null, t('directory.missing_parent'));
        $segment = (string)($input['segment'] ?? '');
        if (!preg_match('/^' . nibblyPagePathSegmentPattern() . '$/D', $segment)) jsonResponse(false, null, t('create.invalid_address'));
        $slug = ($parentId !== '' && $nodes[$parentId]['slug'] !== 'home' ? $nodes[$parentId]['slug'] . '/' : '') . $segment;
        $root = dirname(__DIR__, 2);
        $first = explode('/', $slug)[0];
        if (strlen(nibblyPageContentKey($lang, $slug)) > 240 || is_dir($root . '/' . $first)
            || isset($SITE_LANGUAGES[$first]) || is_file($root . '/' . $slug . '.php')
            || is_file(nibblyPageTemplatePath($root, $lang, $slug)) || in_array($first, ['admin','login','home','index'], true)) {
            jsonResponse(false, null, t('create.invalid_address'));
        }
        $url = nibblyPageUrlPath($lang, $slug);
        $checkRedirect($url);
        $archive = nibblyNewsMatchArchiveUrl(trim($url, '/'));
        if (($archive && $archive['type'] !== 'list') || nibblyNewsRoute(trim($url, '/'), $url)) {
            jsonResponse(false, null, t('create.invalid_address'));
        }
        $_POST += compact('title', 'lang', 'slug', 'parentId') + ['contentType' => $input['contentType'] ?? 'page', 'asDraft' => '1'];
        $action = 'create-page';
        break;
    case 'news':
        $category = $type['category'] ?? (string)($input['category'] ?? '');
        if (!isset($type['category']) && $category !== '' && !in_array($category, array_column(nibblyNewsCategories(), 'slug'), true)) jsonResponse(false, null, t('create.required'));
        $date = (new DateTimeImmutable('now', nibblyNewsTimezone()))->format('Y-m-d');
        $slug = rtrim(substr(nibblyNewsSlugify($title), 0, 180), '-') ?: 'post-' . substr($token, 0, 8);
        $post = compact('title', 'lang', 'slug', 'date') + ['hidden' => true, 'slugFollowsTitle' => true, 'sections' => [], 'categories' => $category === '' ? [] : [$category]];
        $url = nibblyNewsUrl($post);
        $checkRedirect($url);
        $path = trim($url, '/');
        if ($lang !== SITE_LANG_DEFAULT) $path = substr($path, strlen($lang) + 1);
        $root = dirname(__DIR__, 2);
        if (is_file(nibblyPageJsonPath($root, $lang, $path)) || is_file(nibblyPageTemplatePath($root, $lang, $path))) {
            jsonResponse(false, null, t('create.invalid_address'));
        }
        $_POST['post'] = json_encode($post);
        $action = 'save-news';
        break;
    case 'events':
        $date = (string)($input['date'] ?? '');
        if (!nibblyNewsPublicationTime($date, '00:00')) jsonResponse(false, null, t('news.invalid_schedule'));
        $_POST['event'] = json_encode(['title' => [$lang => $title], 'date' => $date, 'hidden' => true]);
        $action = 'save-event';
        break;
    case 'people':
        require_once dirname(__DIR__, 2) . '/includes/people.php';
        $_POST['revision'] = nibblyJsonRevision(nibblyPeoplePath());
        $_POST['person'] = json_encode(['name' => $title, 'status' => 'draft']);
        $action = 'save-person';
        break;
    case 'newsletter':
        $_POST['campaign'] = json_encode(['subject' => $title, 'blocks' => []]);
        $action = 'newsletter-save-campaign';
        break;
}

// The session lock serializes submissions of the same form, including network retries.
$GLOBALS['nibblyCreateResult'] = static function (array $data) use ($kind, $lang, $fingerprint, $token): array {
    $result = match ($kind) {
        'page' => ['url' => nibblyPageUrlPath($lang, nibblyPageParseContentKey($data['page'])['path'])],
        'news' => ['url' => nibblyNewsUrl($data)],
        'events' => ['url' => nibblyPageUrlPath($lang, 'events/' . $data['id']) . '#edit-event'],
        'people' => ['admin' => 'dashboard.php#people/' . $data['person']['id']],
        'newsletter' => ['admin' => 'newsletter-draft.php?id=' . rawurlencode($data['campaign']['id'])],
    };
    $_SESSION['visualCreates'][$token] = ['input' => $fingerprint, 'result' => $result];
    // Keep the receipt for this login so revisiting an older submission cannot create a duplicate.
    return $result;
};
$_POST['action'] = $action;
require __DIR__ . '/' . $routes[$action] . '.php';
