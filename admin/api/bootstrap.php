<?php
if (!defined('NIBBLY_ADMIN_DIR')) { http_response_code(404); exit; }

/**
 * API endpoint for Content Management
 * Actions: load, save, backups, restore, delete-backup, events, images, audio, mails
 */

require_once NIBBLY_ADMIN_DIR . '/config.php';
require_once NIBBLY_ADMIN_DIR . '/users.php';
require_once NIBBLY_ADMIN_DIR . '/lang/i18n.php';
require_once NIBBLY_ADMIN_DIR . '/../includes/content-loader.php';
require_once NIBBLY_ADMIN_DIR . '/../includes/page-history.php';
require_once NIBBLY_ADMIN_DIR . '/../includes/seo-helper.php';
require_once NIBBLY_ADMIN_DIR . '/../includes/ai/ai-helper.php';
require_once NIBBLY_ADMIN_DIR . '/../includes/ai/copilot-context.php';
require_once NIBBLY_ADMIN_DIR . '/../includes/ai/image-job-runner.php';
require_once NIBBLY_ADMIN_DIR . '/../includes/analytics-helper.php';
require_once NIBBLY_ADMIN_DIR . '/../includes/forms.php';
require_once NIBBLY_ADMIN_DIR . '/../includes/media-web-version.php';
require_once NIBBLY_ADMIN_DIR . '/../includes/media-sizes.php';
require_once NIBBLY_ADMIN_DIR . '/../includes/pdf-preview.php';
require_once NIBBLY_ADMIN_DIR . '/../includes/media-states.php';
ensureUsersFile();

// Prevent PHP HTML error output from corrupting JSON responses. The security
// check reports the configured value that public pages still use.
define('NIBBLY_INITIAL_DISPLAY_ERRORS', (string)ini_get('display_errors'));
ini_set('html_errors', '0');
ini_set('display_errors', '0');

require_once NIBBLY_ADMIN_DIR . '/../includes/session-helper.php';
nibblySessionStart();

header('Content-Type: application/json; charset=utf-8');

function isAuthenticated() {
    // A forged heartbeat must not extend an existing session.
    $action = $_GET['action'] ?? $_POST['action'] ?? '';
    return nibblySessionValidate(false, $action !== 'keepalive' || validateCsrfToken());
}

// CSRF token validation
function validateCsrfToken() {
    $token = $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? '';
    return is_string($token) && isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// JSON response helper
function jsonResponse($success, $data = null, $message = '') {
    if ($success && isset($GLOBALS['nibblyCreateResult'])) $data = ($GLOBALS['nibblyCreateResult'])($data);
    if (!$success && http_response_code() < 400) {
        http_response_code($message === 'Forbidden' ? 403 : 400);
    }
    $messageKeys = ['Forbidden' => 'api.forbidden', 'Invalid CSRF token' => 'api.csrf', 'Invalid JSON format' => 'api.invalid_json', 'Error saving' => 'api.storage', 'Error saving settings' => 'api.storage'];
    $message = isset($messageKeys[$message]) ? t($messageKeys[$message]) : $message;
    nibblyEmitJson((string)json_encode([
        'revision' => isset($GLOBALS['nibblyRevisionPath']) ? nibblyJsonRevision($GLOBALS['nibblyRevisionPath']) : null,
        'success' => $success,
        'data' => $data,
        'message' => $message
    ], JSON_UNESCAPED_UNICODE));
    exit;
}

/** Whether an Accept-Encoding header allows gzip: named with q > 0, or "*" with q > 0 when gzip is not named. */
function nibblyAcceptsGzip(string $header): bool {
    $gzip = null;
    $any = null;
    foreach (explode(',', strtolower($header)) as $part) {
        $pieces = array_map('trim', explode(';', $part));
        $q = 1.0;
        foreach (array_slice($pieces, 1) as $param) {
            if (preg_match('/^q\s*=\s*([0-9.]+)$/', $param, $m)) $q = (float)$m[1];
        }
        if ($pieces[0] === 'gzip') $gzip = $q;
        elseif ($pieces[0] === '*') $any = $q;
    }
    return $gzip !== null ? $gzip > 0 : ($any !== null && $any > 0);
}

/** Whether PHP compresses output itself already (zlib.output_compression or an output handler). */
function nibblyPhpCompressesOutput(): bool {
    $zlib = strtolower(trim((string)ini_get('zlib.output_compression')));
    if ($zlib !== '' && $zlib !== '0' && $zlib !== 'off' && $zlib !== 'false') return true;
    if (trim((string)ini_get('output_handler')) !== '') return true;
    foreach (ob_list_handlers() as $handler) {
        if (stripos($handler, 'gzhandler') !== false || stripos($handler, 'zlib') !== false) return true;
    }
    return false;
}

/**
 * Send a JSON body. Large ones (the media list of a big library runs to megabytes) go out
 * gzip-compressed when the browser accepts it and nothing else compresses: many hosts send
 * PHP output uncompressed. A server compressor (mod_deflate) skips an encoded response.
 */
function nibblyEmitJson(string $json): void {
    $compress = strlen($json) >= 32768
        && function_exists('gzencode')
        && !headers_sent()
        && !nibblyPhpCompressesOutput()
        && (ob_get_level() === 0 || ob_get_length() === 0)
        && nibblyAcceptsGzip((string)($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''));
    if ($compress) {
        $encoded = gzencode($json, 5);
        if ($encoded !== false) {
            header('Content-Encoding: gzip');
            header('Vary: Accept-Encoding');
            header('Content-Length: ' . strlen($encoded));
            echo $encoded;
            return;
        }
    }
    echo $json;
}

function nibblyParseEmailList($value): array {
    $rawItems = is_array($value) ? $value : explode(',', (string)$value);
    $emails = [];

    foreach ($rawItems as $item) {
        foreach (explode(',', (string)$item) as $email) {
            $email = trim(str_replace(["\r", "\n", "\t"], '', (string)$email));
            if ($email !== '') {
                $emails[] = $email;
            }
        }
    }

    return array_values(array_unique($emails));
}

function nibblyNormalizeEmailList($value): string {
    return implode(', ', nibblyParseEmailList($value));
}

function nibblyValidateEmailList($value): bool {
    foreach (nibblyParseEmailList($value) as $email) {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
    }

    return true;
}

function nibblyApiCurrentAiUser(): string {
    return (string)($_SESSION['admin_username'] ?? ($_SESSION['admin_user_id'] ?? ''));
}

function nibblyApiCanUseImageJobs(): bool {
    if (isAdmin()) {
        return true;
    }
    if (!dashboardAiModuleEnabled()) {
        return false;
    }
    if (nibblyCopilotCan('generateImage')) {
        return true;
    }
    // Editors whose AI agent may generate images run and poll their own agent jobs.
    $agent = NIBBLY_ADMIN_DIR . '/../includes/ai/agent/agent-config.php';
    if (!function_exists('nibblyAgentCan') && is_file($agent)) {
        require_once $agent;
    }
    return function_exists('nibblyAgentCan') && nibblyAgentCan('generateImages');
}

function nibblyApiAssertImageJobAccess(array $job): void {
    if (isAdmin()) {
        return;
    }
    if ((string)($job['user'] ?? '') !== nibblyApiCurrentAiUser()) {
        throw new RuntimeException('Forbidden');
    }
}

/**
 * Send the JSON response now and keep this PHP process alive to finish work
 * in the background. Works on PHP-FPM (most shared hosting) without cron;
 * returns false when detaching is unavailable so callers run synchronously.
 */
function nibblyApiDetachResponse(array $payload): bool {
    if (!function_exists('fastcgi_finish_request')) {
        return false;
    }
    ignore_user_abort(true);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    fastcgi_finish_request();
    return true;
}

function nibblyApiRunImageJob(string $jobId): array {
    return nibblyAiRunImageJobCore($jobId, 'nibblyApiAssertImageJobAccess');
}

function nibblyApiTrySpawnLocalImageJobWorker(string $jobId): bool {
    if (PHP_SAPI !== 'cli-server') {
        return false;
    }
    if (!preg_match('/^[a-zA-Z0-9_-]+$/', $jobId)) {
        return false;
    }
    $php = PHP_BINARY;
    $script = dirname(NIBBLY_ADMIN_DIR) . '/cli/ai-image-job-worker.php';
    if (!is_file($script) || $php === '') {
        return false;
    }
    if (stripos(PHP_OS_FAMILY, 'Windows') !== false) {
        $command = 'start /B "" ' . escapeshellarg($php) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg($jobId);
        pclose(popen($command, 'r'));
    } else {
        $command = escapeshellarg($php) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg($jobId) . ' > /dev/null 2>&1 &';
        exec($command);
    }
    nibblyAiAudit('image-job-worker-spawned', true, ['jobId' => $jobId, 'sapi' => PHP_SAPI]);
    return true;
}

function nibblyNormalizeHexColor(string $value): string {
    return strtolower(trim($value));
}

function nibblyHexToRgb(string $hex): array {
    $hex = ltrim(nibblyNormalizeHexColor($hex), '#');
    return [
        hexdec(substr($hex, 0, 2)),
        hexdec(substr($hex, 2, 2)),
        hexdec(substr($hex, 4, 2))
    ];
}

function nibblyRgbToHex(array $rgb): string {
    return sprintf(
        '#%02x%02x%02x',
        max(0, min(255, (int)round($rgb[0]))),
        max(0, min(255, (int)round($rgb[1]))),
        max(0, min(255, (int)round($rgb[2])))
    );
}

function nibblyRelativeLuminance(string $hex): float {
    $channels = array_map(function ($channel) {
        $value = $channel / 255;
        return $value <= 0.03928
            ? $value / 12.92
            : (($value + 0.055) / 1.055) ** 2.4;
    }, nibblyHexToRgb($hex));

    return ($channels[0] * 0.2126) + ($channels[1] * 0.7152) + ($channels[2] * 0.0722);
}

function nibblyContrastRatio(string $a, string $b): float {
    $l1 = nibblyRelativeLuminance($a);
    $l2 = nibblyRelativeLuminance($b);
    $lighter = max($l1, $l2);
    $darker = min($l1, $l2);
    return ($lighter + 0.05) / ($darker + 0.05);
}

function nibblyMixHex(string $a, string $b, float $ratio): string {
    $ar = nibblyHexToRgb($a);
    $br = nibblyHexToRgb($b);
    return nibblyRgbToHex([
        ($ar[0] * $ratio) + ($br[0] * (1 - $ratio)),
        ($ar[1] * $ratio) + ($br[1] * (1 - $ratio)),
        ($ar[2] * $ratio) + ($br[2] * (1 - $ratio))
    ]);
}

function nibblyAdjustColorForContrast(string $hex, string $background, float $minimumRatio, string $direction): string {
    $hex = nibblyNormalizeHexColor($hex);
    if (nibblyContrastRatio($hex, $background) >= $minimumRatio) {
        return $hex;
    }

    $target = $direction === 'lighter' ? '#ffffff' : '#000000';
    for ($step = 1; $step <= 20; $step++) {
        $candidate = nibblyMixHex($hex, $target, 1 - ($step * 0.05));
        if (nibblyContrastRatio($candidate, $background) >= $minimumRatio) {
            return $candidate;
        }
    }

    return $target;
}

function nibblySanitizeThemeContrast(array $theme): array {
    $minReadable = 3.0;

    // The stylesheet picks white or dark text on the base colour by its
    // lightness, so a base colour only needs to carry one of the two. Light
    // colours such as orange stay as chosen instead of being darkened.
    foreach (['primaryColor', 'accentColor', 'dangerColor', 'warningColor', 'successColor'] as $key) {
        if (!empty($theme[$key])) {
            $hex = nibblyNormalizeHexColor((string)$theme[$key]);
            $best = max(nibblyContrastRatio($hex, '#ffffff'), nibblyContrastRatio($hex, '#111111'));
            $theme[$key] = $best >= $minReadable ? $hex : nibblyAdjustColorForContrast($hex, '#ffffff', $minReadable, 'darker');
        }
    }

    foreach (['darkPrimaryColor', 'darkAccentColor'] as $key) {
        if (!empty($theme[$key])) {
            $theme[$key] = nibblyAdjustColorForContrast((string)$theme[$key], '#0b0d12', $minReadable, 'lighter');
        }
    }

    if (empty($theme['darkPrimaryColor']) && !empty($theme['primaryColor']) && nibblyContrastRatio((string)$theme['primaryColor'], '#0b0d12') < $minReadable) {
        $theme['darkPrimaryColor'] = nibblyAdjustColorForContrast((string)$theme['primaryColor'], '#0b0d12', $minReadable, 'lighter');
    }

    if (empty($theme['darkAccentColor']) && !empty($theme['accentColor']) && nibblyContrastRatio((string)$theme['accentColor'], '#0b0d12') < $minReadable) {
        $theme['darkAccentColor'] = nibblyAdjustColorForContrast((string)$theme['accentColor'], '#0b0d12', $minReadable, 'lighter');
    }

    // Classic and Pop have dark chrome with light text in light mode (css/nibbly-admin-tokens.css);
    // same rule as sidebarContrastRule() in dashboard/scripts/settings.php
    if (!empty($theme['sidebarBg'])) {
        $theme['sidebarBg'] = in_array($theme['preset'] ?? '', ['classic', 'pop'], true)
            ? nibblyAdjustColorForContrast((string)$theme['sidebarBg'], '#e5e5e5', $minReadable, 'darker')
            : nibblyAdjustColorForContrast((string)$theme['sidebarBg'], '#1a1a1a', $minReadable, 'lighter');
    }

    if (!empty($theme['darkSidebarBg'])) {
        $theme['darkSidebarBg'] = nibblyAdjustColorForContrast((string)$theme['darkSidebarBg'], '#e5e5e5', $minReadable, 'darker');
    }

    return $theme;
}

function redirectHtml($title, $message, $url = 'dashboard') {
    header_remove('Content-Type');
    header('Content-Type: text/html; charset=utf-8');
    $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $safeMessage = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    echo "<!doctype html><html><head><meta charset=\"utf-8\"><meta http-equiv=\"refresh\" content=\"2;url={$safeUrl}\"><title>{$safeTitle}</title></head><body style=\"font-family:system-ui,sans-serif;padding:2rem\"><h1>{$safeTitle}</h1><p>{$safeMessage}</p><p><a href=\"{$safeUrl}\">Back to dashboard</a></p><script>if (window.opener) { window.opener.postMessage({type:'nibbly:backup-oauth', provider:'dropbox'}, window.location.origin); setTimeout(function(){ window.close(); }, 1200); }</script></body></html>";
    exit;
}

// Validate page name (lang_slug format, e.g. de_home, en_example)
function validatePageName($page) {
    return is_string($page) && NibblyPageHistory::validPage($page);
}

function dashboardCopilotAdminUrl(string $hash = ''): string {
    $hash = ltrim($hash, '#');
    return '/admin/dashboard' . ($hash !== '' ? '#' . $hash : '');
}

function dashboardCopilotPageUrl(string $pageName): string {
    $page = nibblyPageParseContentKey($pageName);
    if ($page === null) {
        return '';
    }
    return nibblySeoPageUrl($page['lang'], $page['path']);
}

function dashboardCopilotNewsUrl(string $id, string $lang): string {
    if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $id) || !preg_match('/^[a-z]{2}$/', $lang)) {
        return '';
    }
    require_once dirname(__DIR__, 2) . '/includes/news-helper.php';
    // The post URL follows settings news.urlPattern; the record is found by id, else the id is taken as slug
    foreach (nibblyNewsAllPosts() as $post) {
        if (($post['id'] ?? '') === $id) return nibblySeoBaseUrl() . nibblyNewsUrl($post, $lang);
    }
    return nibblySeoBaseUrl() . nibblyNewsUrl(['slug' => $id, 'date' => '', 'lang' => $lang], $lang);
}

function dashboardCopilotCreatePageBackup(string $contentPage, bool $cleanup = true): string {
    if (!validatePageName($contentPage)) {
        throw new RuntimeException('Invalid page name');
    }
    $filepath = CONTENT_PATH . $contentPage . '.json';
    if (!is_file($filepath)) {
        return '';
    }
    return dashboardPageHistory()->snapshot($filepath, $cleanup);
}

function dashboardCopilotConfirmed(): bool {
    return (string)($_POST['confirmed'] ?? '') === '1';
}

function nibblyApiHttpGetJson(string $url, int $timeout = 12): array {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_USERAGENT => 'nibbly-cms'
        ]);
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        unset($ch);
        if ($raw === false) {
            throw new RuntimeException($error !== '' ? $error : 'Request failed.');
        }
    } else {
        $context = stream_context_create(['http' => ['timeout' => $timeout, 'ignore_errors' => true, 'header' => "Accept: application/json\r\nUser-Agent: nibbly-cms"]]);
        $raw = @file_get_contents($url, false, $context);
        if ($raw === false) {
            throw new RuntimeException('Request failed.');
        }
        $status = 200;
        $responseHeaders = $http_response_header ?? [];
        if (isset($responseHeaders[0]) && preg_match('/\s(\d{3})\s/', $responseHeaders[0], $m)) {
            $status = (int)$m[1];
        }
    }
    if ($status < 200 || $status >= 300) {
        throw new RuntimeException('Request failed with status ' . $status . '.');
    }
    $data = json_decode((string)$raw, true);
    if (!is_array($data)) {
        throw new RuntimeException('Response is not valid JSON.');
    }
    return $data;
}

/**
 * Fetch the OpenRouter model catalog through the server (the browser never
 * talks to providers directly) with a 24h flat-file cache.
 */
function nibblyApiOpenRouterModels(bool $forceRefresh = false): array {
    $cachePath = dirname(rtrim(CONTENT_PATH, '/')) . '/openrouter-models-cache.json';
    if (!$forceRefresh && is_file($cachePath)) {
        $cache = json_decode((string)file_get_contents($cachePath), true);
        if (is_array($cache)
            && ($cache['catalogVersion'] ?? 0) === 3
            && (time() - (int)($cache['fetchedAt'] ?? 0)) < 86400
            && is_array($cache['textModels'] ?? null)) {
            return array_merge($cache, ['cached' => true]);
        }
    }

    $response = nibblyApiHttpGetJson('https://openrouter.ai/api/v1/models');
    if (!is_array($response['data'] ?? null) || !$response['data']) {
        throw new RuntimeException('OpenRouter returned an empty or invalid model catalog.');
    }
    $textModels = [];
    $imageModels = [];
    foreach ((is_array($response['data'] ?? null) ? $response['data'] : []) as $model) {
        if (!is_array($model)) {
            continue;
        }
        $id = trim((string)($model['id'] ?? ''));
        if ($id === '' || strlen($id) > 120) {
            continue;
        }
        $name = substr(trim((string)($model['name'] ?? $id)), 0, 120);
        $arch = is_array($model['architecture'] ?? null) ? $model['architecture'] : [];
        $outputs = is_array($arch['output_modalities'] ?? null) ? $arch['output_modalities'] : [];
        $modality = (string)($arch['modality'] ?? '');
        $outputPart = str_contains($modality, '->') ? explode('->', $modality, 2)[1] : '';
        $producesImages = in_array('image', $outputs, true) || str_contains($outputPart, 'image');
        // Auto routers advertise image output too, but are not concrete image models.
        $isAutoRouter = preg_match('~^openrouter/auto(?:$|[-:])~i', $id) === 1;
        if ($producesImages && !$isAutoRouter) {
            $pricing = is_array($model['pricing'] ?? null) ? $model['pricing'] : [];
            // Prefer an explicit per-output-image price (USD). Some models
            // report a per-image-token figure here that is far below a real
            // whole-image cost, so when it is implausibly tiny (< $0.001) fall
            // back to estimating from the completion (output token) price,
            // assuming a typical image is billed at ~1290 output tokens.
            $imageFieldUsd = (float)($pricing['image'] ?? 0);
            $completionUsd = (float)($pricing['completion'] ?? 0);
            $perImageUsd = 0.0;
            $estimated = false;
            if ($imageFieldUsd >= 0.001) {
                $perImageUsd = $imageFieldUsd;
            } elseif ($completionUsd > 0) {
                $perImageUsd = $completionUsd * 1290;
                $estimated = true;
            } elseif ($imageFieldUsd > 0) {
                $perImageUsd = $imageFieldUsd;
                $estimated = true;
            }
            // Store as a float of cents so sub-cent image prices survive
            // (e.g. $0.0004 -> 0.04 cents); the UI formats with precision.
            $imageModels[] = [
                'id' => $id,
                'name' => $name,
                'created' => (int)($model['created'] ?? 0),
                'imageCostCents' => $perImageUsd > 0 ? round($perImageUsd * 100, 4) : null,
                'imageCostEstimated' => $estimated
            ];
            continue;
        }
        // Text generation only; no vendor allowlist or alphabetical result limit.
        if (!in_array('text', $outputs, true) && !str_contains($outputPart, 'text')) {
            continue;
        }
        $pricing = is_array($model['pricing'] ?? null) ? $model['pricing'] : [];
        // OpenRouter pricing is USD per token; convert to cents per million tokens.
        $textModels[] = [
            'id' => $id,
            'name' => $name,
            'created' => (int)($model['created'] ?? 0),
            'promptCentsPerMillion' => (int)round(((float)($pricing['prompt'] ?? 0)) * 100000000),
            'completionCentsPerMillion' => (int)round(((float)($pricing['completion'] ?? 0)) * 100000000)
        ];
    }
    if (!$textModels && !$imageModels) {
        throw new RuntimeException('OpenRouter returned no usable models.');
    }
    $newestFirst = fn(array $a, array $b) => ($b['created'] <=> $a['created']) ?: strnatcasecmp($a['id'], $b['id']);
    usort($textModels, $newestFirst);
    usort($imageModels, $newestFirst);
    $result = [
        'fetchedAt' => time(),
        'catalogVersion' => 3,
        'textModels' => $textModels,
        'imageModels' => $imageModels
    ];
    @file_put_contents($cachePath, json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    return array_merge($result, ['cached' => false]);
}

function nibblyAuditCountMissingAlt($node): int {
    if (!is_array($node)) {
        return 0;
    }
    $count = 0;
    $src = $node['src'] ?? null;
    if (is_string($src) && trim($src) !== '' && trim((string)($node['alt'] ?? '')) === '') {
        $count++;
    }
    foreach ($node as $value) {
        if (is_array($value)) {
            $count += nibblyAuditCountMissingAlt($value);
        }
    }
    return $count;
}

function nibblyAuditDescriptionStatus(string $description): string {
    $length = function_exists('mb_strlen') ? mb_strlen($description, 'UTF-8') : strlen($description);
    if ($length === 0) {
        return 'missing';
    }
    if ($length < 50) {
        return 'short';
    }
    if ($length > 170) {
        return 'long';
    }
    return 'ok';
}

function nibblyAuditPageText(array $data, int $limit = 6000): string {
    $parts = [];
    $walk = function ($node) use (&$walk, &$parts): void {
        if (is_string($node)) {
            $text = trim(strip_tags($node));
            if ($text !== '') {
                $parts[] = $text;
            }
            return;
        }
        if (is_array($node)) {
            foreach ($node as $key => $value) {
                if (in_array((string)$key, ['src', 'id', 'type', 'href', 'url', 'image'], true)) {
                    continue;
                }
                $walk($value);
            }
        }
    };
    $walk($data['sections'] ?? []);
    return substr(implode("\n", $parts), 0, $limit);
}

function dashboardCopilotUiLanguage(): string {
    $language = trim((string)($_POST['uiLanguage'] ?? $_GET['uiLanguage'] ?? ''));
    if ($language === '' && function_exists('_nbAdminLang')) {
        $language = _nbAdminLang();
    }
    if (function_exists('nibblyCopilotNormalizeLanguageCode')) {
        $language = nibblyCopilotNormalizeLanguageCode($language);
    }
    return $language !== '' ? $language : (defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en');
}

function dashboardCopilotProposalAuditSummary(array $proposals): array {
    return nibblyCopilotProposalAuditSummary($proposals);
}

function dashboardCopilotUndoSignature(string $contentPage, string $backup, string $path): string {
    return nibblyCopilotUndoSignature($contentPage, $backup, $path);
}

function dashboardCopilotHistoryDir(): string {
    $dir = dirname(CONTENT_PATH) . '/ai-chat-history';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    return rtrim($dir, '/\\') . '/';
}

function dashboardCopilotCurrentUserKey(): string {
    $user = (string)($_SESSION['admin_user_id'] ?? ($_SESSION['admin_username'] ?? 'admin'));
    $user = preg_replace('/[^a-zA-Z0-9_-]/', '-', $user);
    return trim((string)$user, '-') ?: 'admin';
}

function dashboardCopilotHistoryId(?string $id = null): string {
    $id = trim((string)$id);
    if ($id !== '' && preg_match('/^[a-z0-9][a-z0-9_-]{7,79}$/i', $id)) {
        return $id;
    }
    return 'chat-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4));
}

function dashboardCopilotHistoryPath(string $id): string {
    if (!preg_match('/^[a-z0-9][a-z0-9_-]{7,79}$/i', $id)) {
        throw new RuntimeException('Invalid chat history ID');
    }
    return dashboardCopilotHistoryDir() . $id . '.json';
}

function dashboardCopilotCleanHistoryMessages($messages): array {
    if (!is_array($messages)) {
        return [];
    }
    $clean = [];
    foreach (array_slice($messages, -80) as $message) {
        if (!is_array($message)) {
            continue;
        }
        $role = (string)($message['role'] ?? '');
        if (!in_array($role, ['user', 'assistant'], true)) {
            continue;
        }
        $content = trim((string)($message['content'] ?? ''));
        if ($content === '') {
            continue;
        }
        $clean[] = [
            'role' => $role,
            'content' => substr($content, 0, 4000)
        ];
    }
    return $clean;
}

function dashboardCopilotCleanImageResult($image): ?array {
    if (!is_array($image) || trim((string)($image['path'] ?? '')) === '') {
        return null;
    }
    return [
        'path' => substr((string)$image['path'], 0, 500),
        'alt' => substr((string)($image['alt'] ?? ''), 0, 500),
        'prompt' => substr((string)($image['prompt'] ?? ''), 0, 1000),
        'field' => substr((string)($image['field'] ?? ''), 0, 500),
        'label' => substr((string)($image['label'] ?? ''), 0, 500)
    ];
}

function dashboardCopilotHistorySummary(array $chat): array {
    $messages = is_array($chat['messages'] ?? null) ? $chat['messages'] : [];
    $title = trim((string)($chat['title'] ?? ''));
    if ($title === '') {
        foreach ($messages as $message) {
            if (($message['role'] ?? '') === 'user') {
                $title = trim((string)($message['content'] ?? ''));
                break;
            }
        }
    }
    if ($title === '') {
        $title = 'AI Assistant chat';
    }
    return [
        'id' => (string)($chat['id'] ?? ''),
        'title' => substr($title, 0, 90),
        'contentPage' => (string)($chat['contentPage'] ?? ''),
        'pageTitle' => substr((string)($chat['pageTitle'] ?? ''), 0, 120),
        'url' => substr((string)($chat['url'] ?? ''), 0, 500),
        'messageCount' => count($messages),
        'updatedAt' => (string)($chat['updatedAt'] ?? ''),
        'createdAt' => (string)($chat['createdAt'] ?? '')
    ];
}

function dashboardCopilotLoadOwnedHistory(string $id): array {
    $path = dashboardCopilotHistoryPath($id);
    if (!is_file($path)) {
        throw new RuntimeException('Chat history not found');
    }
    $chat = json_decode((string)file_get_contents($path), true);
    if (!is_array($chat)) {
        throw new RuntimeException('Chat history is invalid');
    }
    if ((string)($chat['user'] ?? '') !== dashboardCopilotCurrentUserKey()) {
        throw new RuntimeException('Chat history not found');
    }
    return $chat;
}

// Validate backup filename
function validateBackupName($backup) {
    return is_string($backup) && NibblyPageHistory::owner($backup) !== null;
}

function dashboardReadJsonFile(string $path): array {
    if (!is_file($path)) {
        return [];
    }
    $data = json_decode((string)file_get_contents($path), true);
    return is_array($data) ? $data : [];
}

function dashboardAiModuleEnabled(): bool {
    if (!defined('SETTINGS_PATH') || !is_file(SETTINGS_PATH)) {
        return true;
    }
    $settings = dashboardReadJsonFile(SETTINGS_PATH);
    $modules = $settings['modules'] ?? [];
    if (!is_array($modules)) {
        return true;
    }
    return !array_key_exists('ai', $modules) || !empty($modules['ai']);
}

function dashboardStatusOverview(string $pagesPath, string $newsPath): array {
    $contentRoot = dirname($pagesPath);
    $mails = dashboardReadJsonFile($contentRoot . '/mails.json');
    $unreadMessages = count(array_filter($mails, fn($mail) => empty($mail['read'])));

    $backup = ['enabled' => false, 'lastRun' => null, 'lastStatus' => '', 'newest' => null, 'count' => 0];
    $backupHelper = NIBBLY_ADMIN_DIR . '/../includes/backup-helper.php';
    if (is_file($backupHelper)) {
        require_once $backupHelper;
        if (function_exists('backupStatus')) {
            $status = backupStatus();
            $backup = [
                'enabled' => (bool)($status['enabled'] ?? false),
                'lastRun' => $status['last_run'] ?? null,
                'lastStatus' => $status['last_status'] ?? '',
                'newest' => $status['newest'] ?? null,
                'count' => (int)($status['count'] ?? 0)
            ];
        }
    }

    $recent = [];
    foreach (glob($pagesPath . '[a-z][a-z]_*.json') ?: [] as $file) {
        $data = dashboardReadJsonFile($file);
        $modified = strtotime((string)($data['lastModified'] ?? '')) ?: filemtime($file);
        $pageId = pathinfo($file, PATHINFO_FILENAME);
        $recent[] = [
            'type' => 'page',
            'id' => $pageId,
            'title' => $data['title'] ?? $pageId,
            'modified' => $modified,
            'url' => '#page/' . $pageId
        ];
    }
    foreach (glob($newsPath . '*.json') ?: [] as $file) {
        $data = dashboardReadJsonFile($file);
        $modified = strtotime((string)($data['lastModified'] ?? '')) ?: filemtime($file);
        $recent[] = [
            'type' => 'news',
            'id' => $data['id'] ?? pathinfo($file, PATHINFO_FILENAME),
            'title' => $data['title'] ?? ($data['slug'] ?? pathinfo($file, PATHINFO_FILENAME)),
            'modified' => $modified,
            'url' => '#news'
        ];
    }
    usort($recent, fn($a, $b) => ($b['modified'] ?? 0) <=> ($a['modified'] ?? 0));
    $recent = array_slice($recent, 0, 3);

    $usersData = loadUsers();
    $currentUserId = $_SESSION['admin_user_id'] ?? '';
    $currentUser = $currentUserId ? findUserById($currentUserId) : null;
    $lastLoginUser = null;
    foreach (($usersData['users'] ?? []) as $user) {
        if (empty($user['lastLogin'])) {
            continue;
        }
        if (!$lastLoginUser || strtotime((string)$user['lastLogin']) > strtotime((string)$lastLoginUser['lastLogin'])) {
            $lastLoginUser = $user;
        }
    }

    return [
        'messages' => ['unread' => $unreadMessages],
        'backup' => $backup,
        'recentEdits' => $recent,
        'users' => [
            'current' => $currentUser ? [
                'id' => $currentUser['id'] ?? '',
                'username' => $currentUser['username'] ?? '',
                'role' => $currentUser['role'] ?? ''
            ] : null,
            'lastLogin' => $lastLoginUser ? [
                'id' => $lastLoginUser['id'] ?? '',
                'username' => $lastLoginUser['username'] ?? '',
                'lastLogin' => $lastLoginUser['lastLogin'] ?? null
            ] : null
        ]
    ];
}

function dashboardPageHistory(): NibblyPageHistory {
    return new NibblyPageHistory(BACKUP_PATH, defined('SETTINGS_PATH') ? SETTINGS_PATH : null);
}

function validateImageFilename(string $filename): bool {
    if ($filename === '' || strpos($filename, '/') !== false || strpos($filename, '\\') !== false || strpos($filename, '..') !== false) {
        return false;
    }

    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    return in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'], true);
}

function normalizeOgImagePath(string $path): string {
    $path = trim($path);
    if ($path === '') return '';
    if (str_starts_with($path, '../assets/images/')) {
        $path = '/assets/images/' . substr($path, strlen('../assets/images/'));
    } elseif (str_starts_with($path, 'assets/images/')) {
        $path = '/' . $path;
    }
    return $path;
}

function validateOgImagePath(string $path): bool {
    $path = normalizeOgImagePath($path);
    if ($path === '') return true;
    if (
        strpos($path, '..') !== false ||
        !str_starts_with($path, '/assets/images/') ||
        preg_match('#[:\x00]#', $path)
    ) {
        return false;
    }

    $ext = strtolower(pathinfo(parse_url($path, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION));
    return in_array($ext, ['jpg', 'jpeg', 'png'], true);
}

function getMediaConfig(?string $type = null): array {
    $root = dirname(NIBBLY_ADMIN_DIR);
    $configs = [
        'image' => [
            'type' => 'image',
            'label' => 'Images',
            'field' => 'image',
            'path' => defined('IMAGES_PATH') ? IMAGES_PATH : $root . '/assets/images/',
            'trashPath' => defined('IMAGES_TRASH_PATH') ? IMAGES_TRASH_PATH : $root . '/assets/images-trash/',
            'publicPath' => '../assets/images/',
            'extensions' => ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'],
            'mimeTypes' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/svg+xml'],
            // The image limit is a setting (Settings → Modules → Media library); large
            // uploads get a web version, see includes/media-web-version.php
            'maxSize' => nibblyMediaImageMaxBytes(),
            'fallbackName' => 'image',
        ],
        'audio' => [
            'type' => 'audio',
            'label' => 'Audio',
            'field' => 'audio',
            'path' => defined('AUDIO_PATH') ? AUDIO_PATH : $root . '/assets/audio/',
            'trashPath' => defined('AUDIO_TRASH_PATH') ? AUDIO_TRASH_PATH : $root . '/assets/audio-trash/',
            'publicPath' => '../assets/audio/',
            'extensions' => ['mp3', 'wav', 'ogg', 'm4a', 'aac', 'flac'],
            'mimeTypes' => ['audio/mpeg', 'audio/mp3', 'audio/wav', 'audio/ogg', 'audio/x-m4a', 'audio/mp4', 'audio/aac', 'audio/flac'],
            'maxSize' => 50 * 1024 * 1024,
            'fallbackName' => 'audio',
        ],
        'video' => [
            'type' => 'video',
            'label' => 'Video',
            'field' => 'media',
            'path' => defined('VIDEO_PATH') ? VIDEO_PATH : $root . '/assets/videos/',
            'trashPath' => defined('VIDEO_TRASH_PATH') ? VIDEO_TRASH_PATH : $root . '/assets/videos-trash/',
            'publicPath' => '../assets/videos/',
            'extensions' => ['mp4', 'webm', 'mov', 'm4v'],
            'mimeTypes' => ['video/mp4', 'video/webm', 'video/quicktime', 'video/x-m4v'],
            'maxSize' => 250 * 1024 * 1024,
            'fallbackName' => 'video',
        ],
        'document' => [
            'type' => 'document',
            'label' => 'Documents',
            'field' => 'media',
            'path' => defined('DOCUMENTS_PATH') ? DOCUMENTS_PATH : $root . '/assets/documents/',
            'trashPath' => defined('DOCUMENTS_TRASH_PATH') ? DOCUMENTS_TRASH_PATH : $root . '/assets/documents-trash/',
            'publicPath' => '../assets/documents/',
            'extensions' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'rtf'],
            'mimeTypes' => [
                'application/pdf',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/vnd.ms-powerpoint',
                'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                'text/plain',
                'application/rtf',
                'text/rtf',
            ],
            'maxSize' => 50 * 1024 * 1024,
            'fallbackName' => 'document',
        ],
    ];

    return $type === null ? $configs : ($configs[$type] ?? []);
}

function normalizeMediaType(string $type): string {
    return array_key_exists($type, getMediaConfig()) ? $type : '';
}

function validateMediaFilename(string $filename, string $type): bool {
    $config = getMediaConfig($type);
    if (!$config || $filename === '' || strpos($filename, '\\') !== false || str_starts_with($filename, '/') || str_contains($filename, '..')) {
        return false;
    }

    // Folders may be nested (e.g. 2000/10/photo.webp), up to NIBBLY_MEDIA_MAX_DEPTH levels
    $segments = explode('/', $filename);
    if (count($segments) > NIBBLY_MEDIA_MAX_DEPTH + 1) {
        return false;
    }

    foreach ($segments as $segment) {
        if ($segment === '' || $segment === '.' || $segment === '..') {
            return false;
        }
    }

    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    return in_array($ext, $config['extensions'], true);
}

/** Nesting depth the media library allows for folders (assets/images/a/b/c = 3). */
const NIBBLY_MEDIA_MAX_DEPTH = 5;

/**
 * A folder path relative to the media root: one or more segments joined by "/",
 * each a plain name (letters, digits, dot, hyphen, underscore), no "..".
 */
function validateMediaFolderName(string $folder): bool {
    if ($folder === '' || str_contains($folder, '\\') || str_contains($folder, '..')) {
        return false;
    }
    $segments = explode('/', $folder);
    if (count($segments) > NIBBLY_MEDIA_MAX_DEPTH) {
        return false;
    }
    foreach ($segments as $segment) {
        if ($segment === '' || strlen($segment) > 64 || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]*$/', $segment)) {
            return false;
        }
    }
    return true;
}

function listMediaFolders(string $type, bool $trash = false): array {
    $config = getMediaConfig($type);
    if (!$config) {
        return [];
    }

    $directory = $trash ? $config['trashPath'] : $config['path'];
    if (!is_dir($directory)) {
        return [];
    }

    // Nested folders come back as paths ("2000", "2000/10"), parents before children
    $folders = [];
    $walk = function (string $base, string $prefix, int $depth) use (&$walk, &$folders) {
        if ($depth > NIBBLY_MEDIA_MAX_DEPTH) return;
        $entries = scandir($base) ?: [];
        natcasesort($entries);
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || !validateMediaFolderName($entry)) {
                continue;
            }
            if (is_dir($base . $entry) && !is_link($base . $entry)) {
                $folders[] = $prefix . $entry;
                $walk($base . $entry . '/', $prefix . $entry . '/', $depth + 1);
            }
        }
    };
    $walk($directory, '', 1);
    return $folders;
}

function uniqueMediaRelativePath(string $directory, string $relativePath): string {
    $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');
    $folder = trim(str_replace('\\', '/', dirname($relativePath)), '.');
    $basename = basename($relativePath);
    $name = pathinfo($basename, PATHINFO_FILENAME);
    $ext = pathinfo($basename, PATHINFO_EXTENSION);
    $prefix = $folder !== '' ? $folder . '/' : '';
    $targetPath = $prefix . $basename;
    $counter = 1;

    while (file_exists($directory . $targetPath)) {
        $targetPath = $prefix . $name . '-' . $counter . ($ext !== '' ? '.' . $ext : '');
        $counter++;
    }

    return $targetPath;
}

function normalizeRenameExtension(string $extension): string {
    $extension = strtolower(trim($extension));
    return $extension === 'jpeg' ? 'jpg' : $extension;
}

function validateMediaRenameBasename(string $filename, string $type): bool {
    if ($filename === ''
        || strlen($filename) > 180
        || basename($filename) !== $filename
        || strpos($filename, '\\') !== false
        || strpos($filename, '/') !== false
        || str_contains($filename, '..')
        || preg_match('/[\x00-\x1F\x7F]/', $filename)
    ) {
        return false;
    }

    $name = pathinfo($filename, PATHINFO_FILENAME);
    return trim($name) !== '' && validateMediaFilename($filename, $type);
}

function findMediaJsonReferences(string $needle): array {
    $needle = trim($needle);
    if ($needle === '' || !is_dir(dirname(CONTENT_PATH))) {
        return [];
    }

    $contentRoot = realpath(dirname(CONTENT_PATH));
    if ($contentRoot === false) {
        return [];
    }

    $matches = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($contentRoot, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );

    foreach ($iterator as $fileInfo) {
        if (!$fileInfo->isFile() || $fileInfo->isLink() || strtolower($fileInfo->getExtension()) !== 'json') {
            continue;
        }
        $path = $fileInfo->getPathname();
        // Generated caches (hidden files such as content/news/.index-cache.json or the media
        // listing, the search index, the pixel-size cache) repeat what content and the library say;
        // they are not places that use the file
        if (str_starts_with($fileInfo->getFilename(), '.')
            || in_array($path, [$contentRoot . DIRECTORY_SEPARATOR . 'search-index.json', $contentRoot . DIRECTORY_SEPARATOR . 'media-dimensions.json'], true)) {
            continue;
        }
        $raw = (string)file_get_contents($path);
        if ($raw === '' || strpos($raw, $needle) === false) {
            continue;
        }
        $relative = ltrim(str_replace('\\', '/', substr($path, strlen($contentRoot))), '/');
        $lines = preg_split('/\R/', $raw);
        $lineMatches = [];
        foreach ($lines as $index => $line) {
            if (strpos($line, $needle) === false) {
                continue;
            }
            $snippet = trim(preg_replace('/\s+/', ' ', $line));
            $lineMatches[] = [
                'line' => $index + 1,
                'snippet' => substr($snippet, 0, 220)
            ];
            if (count($lineMatches) >= 5) {
                break;
            }
        }
        $matches[] = [
            'file' => $relative,
            'matches' => $lineMatches,
            'count' => substr_count($raw, $needle)
        ];
        if (count($matches) >= 50) {
            break;
        }
    }

    return $matches;
}

function formatAssetSize(int $sizeBytes): string {
    if ($sizeBytes >= 1048576) {
        return round($sizeBytes / 1048576, 1) . ' MB';
    }

    if ($sizeBytes >= 1024) {
        return round($sizeBytes / 1024, 0) . ' KB';
    }

    return $sizeBytes . ' B';
}

function sanitizeVisualImageLayout(string $layout): string {
    if ($layout === 'split') {
        return 'left';
    }
    return in_array($layout, ['none', 'background', 'left', 'right'], true) ? $layout : 'none';
}

function sanitizeVisualOverlayColor(string $color): string {
    $color = trim($color);
    if ($color === '') {
        return '';
    }
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
        jsonResponse(false, null, 'Invalid overlay color');
    }
    return $color;
}

function sanitizeVisualOverlayOpacity($opacity, int $default): int {
    if ($opacity === null || $opacity === '') {
        return $default;
    }
    return max(0, min(100, (int)$opacity));
}

function sanitizeAccessSettings(array $settings, array $existing): array {
    if (!array_key_exists('access', $settings)) return [];
    $access = $settings['access'] ?? [];
    if (!is_array($access)) {
        return [];
    }

    $maintenance = $access['maintenance'] ?? [];
    if (!is_array($maintenance)) {
        return [];
    }

    $mode = $maintenance['mode'] ?? 'maintenance';
    if (!in_array($mode, ['maintenance', 'offline', 'launch'], true)) {
        $mode = 'maintenance';
    }

    $param = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($maintenance['bypassParam'] ?? 'preview'));
    if ($param === '') {
        $param = 'preview';
    }

    // Bypass links: several URL parameter / key pairs, stored as entered so
    // the dashboard can show and hand them out. Rows without a key are
    // dropped. The older single hashed key keeps working until it is
    // cleared or replaced by a visible link.
    $links = [];
    foreach ((array)($maintenance['bypassLinks'] ?? []) as $link) {
        if (!is_array($link)) continue;
        $linkParam = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($link['param'] ?? ''));
        $linkKey = trim((string)($link['key'] ?? ''));
        if ($linkParam === '') $linkParam = 'preview';
        if ($linkKey === '' || preg_match('/[\x00-\x1f&=#\s]/', $linkKey)) continue;
        $links[] = ['param' => substr($linkParam, 0, 40), 'key' => substr($linkKey, 0, 120)];
        if (count($links) >= 20) break;
    }

    $existingHash = (string)($existing['access']['maintenance']['bypassKeyHash'] ?? '');
    $newKey = trim((string)($maintenance['bypassKey'] ?? ''));
    $hash = $existingHash;
    if ($newKey !== '') {
        $hash = password_hash($newKey, PASSWORD_DEFAULT);
    } elseif (!empty($maintenance['clearBypassKey'])) {
        $hash = '';
    }

    $until = trim((string)($maintenance['until'] ?? ''));
    if ($until !== '' && strtotime($until) === false) {
        jsonResponse(false, null, 'Invalid maintenance date');
    }

    $brandAsset = (string)($maintenance['brandAsset'] ?? 'none');
    if (!in_array($brandAsset, ['none', 'favicon', 'logo'], true)) {
        $brandAsset = 'none';
    }

    $imageLayout = sanitizeVisualImageLayout((string)($maintenance['imageLayout'] ?? 'none'));
    $overlayColor = sanitizeVisualOverlayColor((string)($maintenance['overlayColor'] ?? ''));
    $overlayOpacity = sanitizeVisualOverlayOpacity($maintenance['overlayOpacity'] ?? null, 88);

    $image = trim((string)($maintenance['image'] ?? ''));
    if ($image !== '' && (
        strpos($image, '..') !== false ||
        !str_starts_with($image, '/assets/images/') ||
        preg_match('#[:\x00]#', $image)
    )) {
        jsonResponse(false, null, 'Invalid maintenance image path');
    }

    return [
        'maintenance' => [
            'enabled' => !empty($maintenance['enabled']),
            'mode' => $mode,
            'title' => substr(trim((string)($maintenance['title'] ?? '')), 0, 160),
            'text' => substr(trim((string)($maintenance['text'] ?? '')), 0, 2000),
            'until' => $until,
            'showCountdown' => !empty($maintenance['showCountdown']),
            'brandAsset' => $brandAsset,
            'image' => $image,
            'imageLayout' => $imageLayout,
            'overlayColor' => $overlayColor,
            'overlayOpacity' => $overlayOpacity,
            'bypassParam' => substr($param, 0, 40),
            'bypassKeyHash' => $hash,
            'bypassLinks' => $links,
        ],
    ];
}

function sanitizeLoginVisualSettings(array $settings): array {
    if (!array_key_exists('login', $settings)) return [];
    $login = $settings['login'] ?? [];
    if (!is_array($login)) {
        return [];
    }

    $brandAsset = (string)($login['brandAsset'] ?? 'favicon');
    if (!in_array($brandAsset, ['none', 'favicon', 'logo'], true)) {
        $brandAsset = 'favicon';
    }

    $imageLayout = sanitizeVisualImageLayout((string)($login['imageLayout'] ?? 'none'));
    $overlayColor = sanitizeVisualOverlayColor((string)($login['overlayColor'] ?? ''));
    $overlayOpacity = sanitizeVisualOverlayOpacity($login['overlayOpacity'] ?? null, 86);
    $boxStyle = (string)($login['boxStyle'] ?? 'card');
    if (!in_array($boxStyle, ['card', 'plain'], true)) {
        $boxStyle = 'card';
    }
    $boxColor = sanitizeVisualOverlayColor((string)($login['boxColor'] ?? ''));
    $boxTextColor = sanitizeVisualOverlayColor((string)($login['boxTextColor'] ?? ''));

    $image = trim((string)($login['image'] ?? ''));
    if ($image !== '' && (
        strpos($image, '..') !== false ||
        !str_starts_with($image, '/assets/images/') ||
        preg_match('#[:\x00]#', $image)
    )) {
        jsonResponse(false, null, 'Invalid login image path');
    }

    return [
        'brandAsset' => $brandAsset,
        'image' => $image,
        'imageLayout' => $imageLayout,
        'overlayColor' => $overlayColor,
        'overlayOpacity' => $overlayOpacity,
        'boxStyle' => $boxStyle,
        'boxColor' => $boxColor,
        'boxTextColor' => $boxTextColor,
    ];
}

function sanitizePrivacySettings(array $settings): array {
    if (!array_key_exists('privacy', $settings)) return [];
    $privacy = $settings['privacy'] ?? [];
    if (!is_array($privacy)) {
        return [];
    }
    return array_intersect_key([
        'emailObfuscation' => !empty($privacy['emailObfuscation']),
        'analyticsEnabled' => !array_key_exists('analyticsEnabled', $privacy) || !empty($privacy['analyticsEnabled']),
        'rememberPublicTheme' => !array_key_exists('rememberPublicTheme', $privacy) || !empty($privacy['rememberPublicTheme']),
    ], $privacy);
}

function sanitizeModuleSettings(array $settings): array {
    if (!array_key_exists('modules', $settings)) return [];
    $modules = $settings['modules'] ?? [];
    if (!is_array($modules)) {
        return [];
    }
    return array_intersect_key([
        'ai' => !array_key_exists('ai', $modules) || !empty($modules['ai']),
        'news' => !array_key_exists('news', $modules) || !empty($modules['news']),
        'people' => !array_key_exists('people', $modules) || !empty($modules['people']),
        'events' => !array_key_exists('events', $modules) || !empty($modules['events']),
        'messages' => !array_key_exists('messages', $modules) || !empty($modules['messages']),
        'comments' => !array_key_exists('comments', $modules) || !empty($modules['comments']),
        'menus' => !array_key_exists('menus', $modules) || !empty($modules['menus']),
        'iconManager' => !array_key_exists('iconManager', $modules) || !empty($modules['iconManager']),
        'handbook' => !array_key_exists('handbook', $modules) || !empty($modules['handbook']),
        'newsletter' => !empty($modules['newsletter']), // the one module that starts switched off
    ], $modules);
}

/** The "news" section: URL pattern, list size, page parameter and archive paths (see includes/news-helper.php). */
function sanitizeNewsSettings(array $settings, array $existing = []): array {
    if (!isset($settings['news']) || !is_array($settings['news'])) {
        return [];
    }
    require_once dirname(__DIR__, 2) . '/includes/news-helper.php';
    $input = $settings['news'];
    $defaults = nibblyNewsSettingsDefaults();
    $current = array_replace_recursive($defaults, is_array($existing['news'] ?? null) ? $existing['news'] : []);
    $patch = [];
    if (isset($input['timezone']) && in_array($input['timezone'], DateTimeZone::listIdentifiers(), true)) {
        $patch['timezone'] = $input['timezone'];
    }
    if (array_key_exists('urlPattern', $input)) {
        $patch['urlPattern'] = nibblyNewsNormalizeUrlPattern((string)$input['urlPattern']) ?? $current['urlPattern'];
    }
    if (array_key_exists('perPage', $input)) {
        $patch['perPage'] = is_numeric($input['perPage']) ? max(1, min(200, (int)$input['perPage'])) : $current['perPage'];
    }
    if (array_key_exists('pageParam', $input)) {
        $param = strtolower(trim((string)$input['pageParam']));
        $patch['pageParam'] = preg_match('/^[a-z][a-z0-9_-]{0,30}$/', $param) ? $param : $current['pageParam'];
    }
    if (array_key_exists('feed', $input)) {
        $patch['feed'] = !empty($input['feed']) && $input['feed'] !== 'false' && $input['feed'] !== '0';
    }
    if (array_key_exists('feedItems', $input)) {
        $patch['feedItems'] = is_numeric($input['feedItems']) ? max(1, min(100, (int)$input['feedItems'])) : ($current['feedItems'] ?? 20);
    }
    if (isset($input['archive']) && is_array($input['archive'])) {
        $archive = [];
        if (array_key_exists('base', $input['archive'])) {
            $base = '/' . trim(preg_replace('#[^a-z0-9/-]#', '', strtolower((string)$input['archive']['base'])), '/');
            $archive['base'] = $base === '/' ? '' : $base;
        }
        if (array_key_exists('categoryBase', $input['archive'])) {
            $categoryBase = '/' . trim(preg_replace('#[^a-z0-9/-]#', '', strtolower((string)$input['archive']['categoryBase'])), '/');
            $archive['categoryBase'] = $categoryBase === '/' ? '' : $categoryBase;
        }
        foreach (['tag', 'year', 'decade'] as $key) {
            if (!array_key_exists($key, $input['archive'])) continue;
            $value = strtolower(trim((string)$input['archive'][$key]));
            $archive[$key] = preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $value) ? $value : $current['archive'][$key];
        }
        if ($archive) $patch['archive'] = $archive;
    }
    return $patch;
}

/** Settings → "search": enabled, base path, query parameter, results per page, minimum query length. */
function sanitizeSearchSettings(array $settings, array $existing = []): array {
    if (!isset($settings['search']) || !is_array($settings['search'])) {
        return [];
    }
    require_once dirname(__DIR__, 2) . '/includes/search-helper.php';
    $input = $settings['search'];
    $current = array_replace(nibblySearchSettingsDefaults(), is_array($existing['search'] ?? null) ? $existing['search'] : []);
    $patch = [];
    if (array_key_exists('enabled', $input)) {
        $patch['enabled'] = !empty($input['enabled']) && $input['enabled'] !== 'false' && $input['enabled'] !== '0';
    }
    if (array_key_exists('base', $input)) {
        $base = '/' . trim(preg_replace('#[^a-z0-9/-]#', '', strtolower((string)$input['base'])), '/');
        $patch['base'] = ($base !== '/' && preg_match('#^/' . nibblyPagePathPattern() . '$#', $base)) ? $base : $current['base'];
    }
    if (array_key_exists('param', $input)) {
        $param = strtolower(trim((string)$input['param']));
        $patch['param'] = preg_match('/^[a-z][a-z0-9_-]{0,30}$/', $param) ? $param : $current['param'];
    }
    if (array_key_exists('perPage', $input)) {
        $patch['perPage'] = is_numeric($input['perPage']) ? max(1, min(200, (int)$input['perPage'])) : $current['perPage'];
    }
    if (array_key_exists('minLength', $input)) {
        $patch['minLength'] = is_numeric($input['minLength']) ? max(1, min(10, (int)$input['minLength'])) : $current['minLength'];
    }
    return $patch;
}

function sanitizeMediaSettings(array $settings): array {
    if (!isset($settings['media']) || !is_array($settings['media'])) {
        return [];
    }
    return array_intersect_key(nibblySanitizeMediaSettings($settings['media']), $settings['media']);
}

function sanitizeDashboardSettings(array $settings): array {
    if (!isset($settings['dashboard']) || !is_array($settings['dashboard'])) {
        return [];
    }
    $dashboard = $settings['dashboard'];
    $sanitizePageSize = function($value): int {
        $value = is_numeric($value) ? (int)$value : 50;
        return max(10, min(500, $value));
    };
    $sanitized = array_intersect_key([
        'itemsPerPage' => $sanitizePageSize($dashboard['itemsPerPage'] ?? 50),
        'iconManagerItemsPerPage' => $sanitizePageSize($dashboard['iconManagerItemsPerPage'] ?? 50),
        'mediaItemsPerPage' => $sanitizePageSize($dashboard['mediaItemsPerPage'] ?? 25),
    ], $dashboard);
    if (isset($dashboard['thumbnails']) && is_array($dashboard['thumbnails'])) {
        foreach (['pages', 'news', 'events', 'people'] as $kind) {
            if (isset($dashboard['thumbnails'][$kind]) && is_bool($dashboard['thumbnails'][$kind])) {
                $sanitized['thumbnails'][$kind] = $dashboard['thumbnails'][$kind];
            }
        }
    }
    return $sanitized;
}

function normalizePageVisibility(array $contentData, ?array $existingData = null): array {
    if (array_key_exists('published', $contentData)) {
        $published = is_string($contentData['published']) ? strtolower(trim($contentData['published'])) : $contentData['published'];
        $contentData['published'] = !in_array($published, [false, 'false', 0, '0', ''], true);
    }
    $visibility = $contentData['visibility'] ?? null;
    if (!is_array($visibility)) {
        unset($contentData['visibility']);
        return $contentData;
    }

    $status = $visibility['status'] ?? 'public';
    if (!in_array($status, ['public', 'private'], true)) {
        $status = 'public';
    }

    $normalized = [
        'status' => $status,
        'title' => substr(trim((string)($visibility['title'] ?? '')), 0, 160),
        'text' => substr(trim((string)($visibility['text'] ?? '')), 0, 1000),
    ];

    $password = trim((string)($visibility['password'] ?? ''));
    $existingHash = (string)($existingData['visibility']['passwordHash'] ?? ($visibility['passwordHash'] ?? ''));
    if ($password !== '') {
        $normalized['passwordHash'] = password_hash($password, PASSWORD_DEFAULT);
    } elseif ($status === 'private' && $existingHash !== '') {
        $normalized['passwordHash'] = $existingHash;
    } elseif ($status === 'private') {
        jsonResponse(false, null, 'Private pages require a password');
    }

    if ($status === 'public' && empty($normalized['title']) && empty($normalized['text'])) {
        unset($contentData['visibility']);
        return $contentData;
    }

    $contentData['visibility'] = $normalized;
    return $contentData;
}

function normalizePageSeo(array $contentData): array {
    $seo = $contentData['seo'] ?? [];
    if (!is_array($seo)) {
        unset($contentData['seo']);
        return $contentData;
    }

    $robots = trim((string)($seo['robots'] ?? 'index, follow'));
    if (!in_array($robots, ['index, follow', 'noindex, follow', 'noindex, nofollow'], true)) {
        $robots = 'index, follow';
    }

    $canonical = trim((string)($seo['canonical'] ?? ''));
    if ($canonical !== '') {
        $scheme = strtolower((string)parse_url($canonical, PHP_URL_SCHEME));
        if (preg_match('/[\x00-\x20\x7f]/', $canonical)
            || !filter_var($canonical, FILTER_VALIDATE_URL)
            || !in_array($scheme, ['http', 'https'], true)) {
            jsonResponse(false, null, 'Invalid canonical URL');
        }
    }

    $ogImage = normalizeOgImagePath((string)($seo['ogImage'] ?? ''));
    if (!validateOgImagePath($ogImage)) {
        jsonResponse(false, null, 'Open Graph image must be a JPG or PNG file from /assets/images/');
    }

    // Keep additional scalar SEO fields that the page editor does not manage,
    // e.g. the sitemap `priority` read by seo-helper.php or site-specific keys
    $managed = ['title', 'description', 'answerSummary', 'canonical', 'robots', 'ogTitle', 'ogDescription', 'ogImage', 'sitemap'];
    $extra = [];
    foreach ($seo as $key => $value) {
        if (!is_string($key) || in_array($key, $managed, true) || !preg_match('/^[A-Za-z][A-Za-z0-9_]{0,63}$/', $key)) {
            continue;
        }
        if (is_string($value)) {
            $extra[$key] = substr(trim($value), 0, 1000);
        } elseif (is_int($value) || is_float($value) || is_bool($value)) {
            $extra[$key] = $value;
        }
    }

    $contentData['seo'] = [
        'title' => mb_substr(trim((string)($seo['title'] ?? '')), 0, 120),
        'description' => mb_substr(trim((string)($seo['description'] ?? '')), 0, 260),
        'answerSummary' => mb_substr(trim((string)($seo['answerSummary'] ?? '')), 0, 500),
        'canonical' => $canonical,
        'robots' => $robots,
        'ogTitle' => mb_substr(trim((string)($seo['ogTitle'] ?? '')), 0, 120),
        'ogDescription' => mb_substr(trim((string)($seo['ogDescription'] ?? '')), 0, 260),
        'ogImage' => $ogImage,
        'sitemap' => ($seo['sitemap'] ?? true) !== false,
    ] + $extra;

    return $contentData;
}

function listImageFiles(string $directory, string $publicBasePath): array {
    if (!is_dir($directory)) {
        return [];
    }

    $images = [];
    $files = scandir($directory);
    foreach ($files as $file) {
        if ($file === '.' || $file === '..' || !validateImageFilename($file)) {
            continue;
        }

        $path = $directory . $file;
        if (!is_file($path)) {
            continue;
        }

        $sizeBytes = filesize($path);
        $modified = filemtime($path);
        $images[] = [
            'name' => $file,
            'path' => $publicBasePath . $file,
            'sizeBytes' => $sizeBytes,
            'size' => formatAssetSize($sizeBytes),
            'modified' => $modified,
            'dateFormatted' => date('d.m.Y H:i', $modified)
        ];
    }

    usort($images, function($a, $b) {
        return strcasecmp($a['name'], $b['name']);
    });

    return $images;
}

/**
 * Relative names of the files in a folder tree as a set (name => true), plus the folders read
 * (absolute, trailing slash). One scandir per folder: entries ending in one of $extensions count as
 * files without a stat each, the rest is checked with is_dir and walked. Meant for listings (does a
 * thumbnail or an original exist?); code that serves or changes a file still checks it on disk.
 */
function nibblyMediaTreeIndex(string $directory, array $extensions): array {
    $index = ['files' => [], 'dirs' => []];
    $directory = rtrim($directory, '/') . '/';
    if (!is_dir($directory)) return $index;
    $pattern = '/\.(' . implode('|', array_map(fn($e) => preg_quote($e, '/'), $extensions)) . ')$/i';
    $walk = function (string $base, string $prefix, int $depth) use (&$walk, &$index, $pattern) {
        $index['dirs'][] = $base;
        if ($depth > NIBBLY_MEDIA_MAX_DEPTH + 1) return;
        foreach (scandir($base) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || $entry[0] === '.') continue;
            if (preg_match($pattern, $entry)) {
                $index['files'][$prefix . $entry] = true;
            } elseif (is_dir($base . $entry)) {
                // Linked folders are followed like before (each file was looked up by its path); the depth limit stops loops
                $walk($base . $entry . '/', $prefix . $entry . '/', $depth + 1);
            }
        }
    };
    $walk($directory, '', 1);
    return $index;
}

/** Cache file of the media library listing (not versioned, rebuilt when missing). */
function nibblyMediaListingCachePath(): string {
    return (defined('CONTENT_PATH') ? dirname(rtrim(CONTENT_PATH, '/')) : dirname(NIBBLY_ADMIN_DIR) . '/content') . '/.media-listing-cache.json';
}

/** Seconds a cached listing is used at most, so files replaced over FTP under the same name show up. */
const NIBBLY_MEDIA_LISTING_TTL = 600;

/** Drop the cached media listing (after uploads, moves, edits; the next listing reads the folders). */
function nibblyMediaListingCacheClear(): void {
    $file = nibblyMediaListingCachePath();
    if (is_file($file)) @unlink($file);
}

/** Folders whose modification time tells whether the listing of these types changed. */
function nibblyMediaListingWatchDirs(array $types, bool $trash, array $folders): array {
    $dirs = [];
    foreach ($types as $type) {
        $config = getMediaConfig($type);
        if (!$config) continue;
        $root = rtrim($trash ? $config['trashPath'] : $config['path'], '/') . '/';
        if (!is_dir($root)) continue;
        $dirs[] = $root;
        foreach ($folders as $folder) {
            if (is_dir($root . $folder)) $dirs[] = $root . $folder . '/';
        }
        if ($type === 'image' && !$trash) {
            foreach ([nibblyMediaOriginalsPath(), nibblyMediaSizesPath()] as $extra) {
                $dirs = array_merge($dirs, nibblyMediaTreeIndex($extra, ['jpg', 'jpeg', 'png', 'webp'])['dirs']);
            }
        }
    }
    return array_values(array_unique($dirs));
}

/**
 * Items and folders of the media library for list-media. The result is kept in
 * content/.media-listing-cache.json and reused while none of the watched folders changed
 * (a file added, removed or renamed changes its folder's time), for at most
 * NIBBLY_MEDIA_LISTING_TTL seconds. Changes through the admin API clear it right away.
 * AI labels and states always come fresh from the media metadata.
 */
function nibblyMediaListing(array $types, bool $trash): array {
    $key = implode(',', $types) . ($trash ? '|trash' : '');
    $file = nibblyMediaListingCachePath();
    $store = is_file($file) ? (json_decode((string)@file_get_contents($file), true) ?: []) : [];
    $cached = $store[$key] ?? null;
    if (is_array($cached) && ($cached['v'] ?? 0) === 1 && time() - (int)($cached['built'] ?? 0) < NIBBLY_MEDIA_LISTING_TTL) {
        $fresh = true;
        clearstatcache();
        foreach ((array)($cached['dirs'] ?? []) as $dir => $mtime) {
            if (@filemtime($dir) !== $mtime) { $fresh = false; break; }
        }
        if ($fresh) {
            $items = (array)$cached['items'];
            foreach ($items as &$item) {
                $metaType = ($trash ? $item['type'] . '-trash' : $item['type']);
                $item['aiLabel'] = nibblyMediaAiLabelFor($metaType, $item['name']);
                $item['states'] = (object)nibblyMediaStatesFor($metaType, $item['name']);
            }
            unset($item);
            return ['items' => $items, 'folders' => (array)$cached['folders']];
        }
    }

    $started = time();
    $items = [];
    $folders = [];
    foreach ($types as $type) {
        $items = array_merge($items, listMediaFiles($type, $trash));
        $folders = array_merge($folders, listMediaFolders($type, $trash));
    }
    // Keep the tree order (parents before children) and only drop duplicates across types
    $folders = array_values(array_unique($folders));
    usort($items, function($a, $b) {
        return ($b['modified'] ?? 0) <=> ($a['modified'] ?? 0);
    });

    // Remember the folder times; a folder changed during the scan (same second) is not trusted
    $dirs = [];
    $settled = true;
    clearstatcache();
    foreach (nibblyMediaListingWatchDirs($types, $trash, $folders) as $dir) {
        $mtime = @filemtime($dir);
        if ($mtime === false || $mtime >= $started - 1) { $settled = false; break; }
        $dirs[$dir] = $mtime;
    }
    if ($settled) {
        $store = array_filter($store, fn($entry) => is_array($entry) && time() - (int)($entry['built'] ?? 0) < NIBBLY_MEDIA_LISTING_TTL);
        $store[$key] = ['v' => 1, 'built' => $started, 'dirs' => $dirs, 'items' => $items, 'folders' => $folders];
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, json_encode($store, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) !== false) {
            @rename($tmp, $file) || @unlink($tmp);
        }
    }
    return ['items' => $items, 'folders' => $folders];
}

function listMediaFiles(string $type, bool $trash = false): array {
    $config = getMediaConfig($type);
    if (!$config) {
        return [];
    }

    $directory = $trash ? $config['trashPath'] : $config['path'];
    if (!is_dir($directory)) {
        return [];
    }

    // Originals and responsive sizes: one directory listing each instead of several file
    // lookups per image, which made big libraries slow on hosts with slow file access
    $originalsIndex = $sizesIndex = ['files' => [], 'dirs' => []];
    if ($type === 'image' && !$trash) {
        $originalsIndex = nibblyMediaTreeIndex(nibblyMediaOriginalsPath(), ['jpg', 'jpeg', 'png', 'webp']);
        $sizesIndex = nibblyMediaTreeIndex(nibblyMediaSizesPath(), ['webp']);
    }

    $media = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($iterator as $fileInfo) {
        if (!$fileInfo->isFile() || $fileInfo->isLink()) {
            continue;
        }

        $path = $fileInfo->getPathname();
        $relativePath = ltrim(str_replace('\\', '/', substr($path, strlen($directory))), '/');
        if (!validateMediaFilename($relativePath, $type)) {
            continue;
        }

        $sizeBytes = filesize($path);
        $modified = filemtime($path);
        $folder = trim(str_replace('\\', '/', dirname($relativePath)), '.');
        $media[] = [
            'type' => $type,
            'name' => $relativePath,
            'basename' => basename($relativePath),
            'folder' => $folder,
            'path' => $trash
                ? 'api.php?action=media-trash-file&type=' . rawurlencode($type) . '&filename=' . rawurlencode($relativePath)
                : $config['publicPath'] . $relativePath,
            'sizeBytes' => $sizeBytes,
            'size' => formatAssetSize($sizeBytes),
            'modified' => $modified,
            'dateFormatted' => date('d.m.Y H:i', $modified),
            'extension' => strtolower(pathinfo($relativePath, PATHINFO_EXTENSION)),
            'aiLabel' => nibblyMediaAiLabelFor($trash ? $type . '-trash' : $type, $relativePath),
            // Flags and properties set in the library (includes/media-states.php): id => true | option
            'states' => (object)nibblyMediaStatesFor($trash ? $type . '-trash' : $type, $relativePath),
        ];
        if ($type === 'document' && !$trash && str_ends_with(strtolower($relativePath), '.pdf')) {
            $url = nibblyPdfPreviewUrl('../assets/documents/' . str_replace('%2F', '/', rawurlencode($relativePath)));
            if ($url !== '') $media[array_key_last($media)]['thumb'] = $url;
        }
        if ($type === 'image') {
            $entry = &$media[count($media) - 1];
            // The uploaded original, when a web version replaced it; and a flag for
            // files that are large for a page (the library shows both)
            // Only images whose original shows up in the folder index are looked at file by file
            $original = null;
            if (!$trash) {
                $stem = ($folder !== '' ? $folder . '/' : '') . pathinfo($relativePath, PATHINFO_FILENAME);
                foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
                    if (isset($originalsIndex['files'][$stem . '.' . $ext])) { $original = nibblyMediaOriginalFor($relativePath, false); break; }
                }
            }
            if ($original !== null) $entry['original'] = $original;
            $entry['large'] = $sizeBytes > NIBBLY_MEDIA_LARGE_BYTES && in_array($entry['extension'], ['jpg', 'jpeg', 'png', 'webp'], true);
            // Widths of the responsive sizes that exist (includes/media-sizes.php)
            // Only whether the files exist: reading their pixel sizes for every image made big
            // libraries slow to open. The smallest one is the thumbnail of the library grid.
            $entry['sizes'] = [];
            if (!$trash && nibblyMediaSizesEligible($relativePath)) {
                foreach (nibblyMediaSizeWidths() as $width) {
                    if (isset($sizesIndex['files'][nibblyMediaSizeName($relativePath, $width)])) $entry['sizes'][] = $width;
                }
                sort($entry['sizes']);
            }
            if ($entry['sizes']) $entry['thumb'] = '../assets/images-sizes/' . nibblyMediaSizeName($relativePath, min($entry['sizes']));
            // Pixel size for the listing (cached, includes/media-sizes.php); SVG has none
            $dimensions = $entry['extension'] === 'svg' ? null : nibblyMediaDimensions($path);
            if ($dimensions !== null) { $entry['width'] = $dimensions['width']; $entry['height'] = $dimensions['height']; }
            unset($entry);
        }
    }

    usort($media, function($a, $b) {
        return strcasecmp($a['name'], $b['name']);
    });

    return $media;
}

function uniqueMediaFilename(string $directory, string $filename): string {
    $targetFilename = $filename;
    $counter = 1;
    while (file_exists($directory . $targetFilename)) {
        $name = pathinfo($filename, PATHINFO_FILENAME);
        $ext = pathinfo($filename, PATHINFO_EXTENSION);
        $targetFilename = $name . '-' . $counter . ($ext !== '' ? '.' . $ext : '');
        $counter++;
    }
    return $targetFilename;
}

function serveLocalImage(string $path, string $filename): void {
    $mimeTypes = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        'svg' => 'image/svg+xml',
        'mp3' => 'audio/mpeg',
        'wav' => 'audio/wav',
        'ogg' => 'audio/ogg',
        'm4a' => 'audio/mp4',
        'aac' => 'audio/aac',
        'flac' => 'audio/flac',
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
        'mov' => 'video/quicktime',
        'm4v' => 'video/x-m4v',
        'pdf' => 'application/pdf',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'ppt' => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'txt' => 'text/plain',
        'rtf' => 'application/rtf',
    ];
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

    header_remove('Content-Type');
    header('Content-Type: ' . ($mimeTypes[$ext] ?? 'application/octet-stream'));
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, max-age=300');
    readfile($path);
    exit;
}

function readSiteIconSetRaw() {
    $path = getIconSetPath();
    if (!is_file($path)) {
        return [];
    }

    $raw = json_decode(file_get_contents($path), true);
    return is_array($raw) ? $raw : [];
}

function writeSiteIconSetRaw(array $iconSet) {
    $path = getIconSetPath();
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        return false;
    }

    if (isset($iconSet['_deleted']) && is_array($iconSet['_deleted'])) {
        $iconSet['_deleted'] = array_values(array_unique(array_filter($iconSet['_deleted'], function($key) {
            return is_string($key) && preg_match('/^[a-zA-Z0-9_-]+$/', $key);
        })));
        if (empty($iconSet['_deleted'])) {
            unset($iconSet['_deleted']);
        }
    }

    if (array_key_exists('_settings', $iconSet)) {
        $settings = array_filter(normalizeIconSetSettings($iconSet['_settings']), 'strlen');
        if ($settings) {
            $iconSet['_settings'] = $settings;
        } else {
            unset($iconSet['_settings']);
        }
    }

    ksort($iconSet);
    return file_put_contents(
        $path,
        json_encode($iconSet, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        LOCK_EX
    ) !== false;
}

function sanitizeIconKeyInput($key) {
    $key = trim((string)$key);
    if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $key)) {
        return '';
    }
    return $key;
}

function getIconifyAllowedSets() {
    return [
        'lucide' => [
            'label' => 'Lucide',
            'license' => 'ISC',
            'licenseUrl' => 'https://github.com/lucide-icons/lucide/blob/main/LICENSE',
            'defaultWidth' => 24,
            'defaultHeight' => 24,
        ],
        'tabler' => [
            'label' => 'Tabler Icons',
            'license' => 'MIT',
            'licenseUrl' => 'https://github.com/tabler/tabler-icons/blob/master/LICENSE',
            'defaultWidth' => 24,
            'defaultHeight' => 24,
        ],
        'heroicons' => [
            'label' => 'Heroicons',
            'license' => 'MIT',
            'licenseUrl' => 'https://github.com/tailwindlabs/heroicons/blob/master/LICENSE',
            'defaultWidth' => 24,
            'defaultHeight' => 24,
        ],
        'bi' => [
            'label' => 'Bootstrap Icons',
            'license' => 'MIT',
            'licenseUrl' => 'https://github.com/twbs/icons/blob/main/LICENSE.md',
            'style' => 'fill',
            'defaultWidth' => 16,
            'defaultHeight' => 16,
        ],
        'ph' => [
            'label' => 'Phosphor',
            'license' => 'MIT',
            'licenseUrl' => 'https://github.com/phosphor-icons/core/blob/main/LICENSE',
            'defaultWidth' => 256,
            'defaultHeight' => 256,
        ],
        'iconoir' => [
            'label' => 'Iconoir',
            'license' => 'MIT',
            'licenseUrl' => 'https://github.com/iconoir-icons/iconoir/blob/main/LICENSE',
            'defaultWidth' => 24,
            'defaultHeight' => 24,
        ],
        'ion' => [
            'label' => 'Ionicons',
            'license' => 'MIT',
            'licenseUrl' => 'https://github.com/ionic-team/ionicons/blob/main/LICENSE',
            'defaultWidth' => 512,
            'defaultHeight' => 512,
        ],
        'mynaui' => [
            'label' => 'Myna UI',
            'license' => 'MIT',
            'licenseUrl' => 'https://github.com/MynaUI/icons/blob/main/LICENSE',
            'defaultWidth' => 24,
            'defaultHeight' => 24,
        ],
        'mingcute' => [
            'label' => 'MingCute',
            'license' => 'Apache-2.0',
            'licenseUrl' => 'https://github.com/mingcute-design/mingcute-icons/blob/main/LICENSE',
            'defaultWidth' => 24,
            'defaultHeight' => 24,
        ],
        'tdesign' => [
            'label' => 'TDesign Icons',
            'license' => 'MIT',
            'licenseUrl' => 'https://github.com/Tencent/tdesign-icons/blob/main/LICENSE',
            'defaultWidth' => 24,
            'defaultHeight' => 24,
        ],
    ];
}

function fetchIconifyJson($url) {
    $context = stream_context_create([
        'http' => [
            'timeout' => 8,
            'header' => "User-Agent: nibbly-CMS/1.0\r\nAccept: application/json\r\n",
        ],
    ]);

    $json = @file_get_contents($url, false, $context);
    if ($json === false && function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_USERAGENT => 'nibbly-CMS/1.0',
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $json = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        unset($ch);
        if ($json === false || $status >= 400) {
            return null;
        }
    }

    $data = is_string($json) ? json_decode($json, true) : null;
    return is_array($data) ? $data : null;
}

function iconifyIconToDefinition($prefix, $name, array $data, array $setInfo) {
    $icon = $data['icons'][$name] ?? null;
    if (!$icon && isset($data['aliases'][$name]['parent'])) {
        $parent = $data['aliases'][$name]['parent'];
        $icon = $data['icons'][$parent] ?? null;
    }
    if (!is_array($icon) || empty($icon['body']) || !is_string($icon['body'])) {
        return null;
    }

    $width = $icon['width'] ?? $data['width'] ?? $setInfo['defaultWidth'] ?? 24;
    $height = $icon['height'] ?? $data['height'] ?? $setInfo['defaultHeight'] ?? 24;
    $left = $icon['left'] ?? 0;
    $top = $icon['top'] ?? 0;
    $viewBox = normalizeIconViewBox($left . ' ' . $top . ' ' . $width . ' ' . $height);
    $label = ucwords(str_replace(['-', '_'], ' ', $name));
    // Iconify bodies describe themselves: solid variants of an outline set (e.g. Heroicons
    // "-solid") are filled shapes, so the set-level style is only a fallback.
    $style = detectIconStyleFromSvg($icon['body']) ?: ($setInfo['style'] ?? 'stroke');
    // Libraries ship their own stroke width (Heroicons 1.5, Lucide 2, ...). Imports drop a
    // uniform width so the site-wide setting applies and icons from mixed sets match; the
    // per-icon field stays available for exceptions.
    $body = $icon['body'];
    if ($style === 'stroke') {
        [$body] = extractUniformIconStrokeWidth($body);
    }
    $strokeWidth = '';

    $normalized = normalizeIconSet([
        $prefix . '-' . $name => [
            'label' => $label,
            'tags' => [$setInfo['label'], $prefix],
            'svg' => $body,
            'viewBox' => $viewBox,
            'style' => $style,
            'strokeWidth' => $strokeWidth,
        ],
    ]);
    $key = array_key_first($normalized);
    if (!$key) {
        return null;
    }

    return [
        'key' => $key,
        'prefix' => $prefix,
        'name' => $name,
        'full' => $prefix . ':' . $name,
        'label' => $normalized[$key]['label'],
        'tags' => $normalized[$key]['tags'],
        'svg' => $normalized[$key]['svg'],
        'viewBox' => $normalized[$key]['viewBox'],
        'style' => $normalized[$key]['style'] ?? $style,
        'strokeWidth' => $normalized[$key]['strokeWidth'] ?? '',
        'license' => $setInfo['license'],
        'licenseUrl' => $setInfo['licenseUrl'],
        'setLabel' => $setInfo['label'],
    ];
}

function searchIconifyIcons($prefix, $query) {
    $allowedSets = getIconifyAllowedSets();
    if (!isset($allowedSets[$prefix])) {
        return [false, null, 'Icon set is not allowed.'];
    }
    $query = trim((string)$query);
    if (strlen($query) < 2) {
        return [false, null, 'Enter at least 2 characters.'];
    }

    $searchUrl = 'https://api.iconify.design/search?query=' . rawurlencode($query) . '&prefix=' . rawurlencode($prefix) . '&limit=48';
    $search = fetchIconifyJson($searchUrl);
    if (!$search || empty($search['icons']) || !is_array($search['icons'])) {
        return [true, ['icons' => [], 'sets' => $allowedSets], ''];
    }

    $names = [];
    foreach ($search['icons'] as $iconName) {
        if (is_string($iconName) && str_starts_with($iconName, $prefix . ':')) {
            $names[] = substr($iconName, strlen($prefix) + 1);
        }
    }
    $names = array_slice(array_values(array_unique($names)), 0, 48);
    if (!$names) {
        return [true, ['icons' => [], 'sets' => $allowedSets], ''];
    }

    $dataUrl = 'https://api.iconify.design/' . rawurlencode($prefix) . '.json?icons=' . rawurlencode(implode(',', $names));
    $data = fetchIconifyJson($dataUrl);
    if (!$data) {
        return [false, null, 'Could not load icon data from Iconify.'];
    }

    $icons = [];
    foreach ($names as $name) {
        $definition = iconifyIconToDefinition($prefix, $name, $data, $allowedSets[$prefix]);
        if ($definition) {
            $icons[] = $definition;
        }
    }

    return [true, ['icons' => $icons, 'sets' => $allowedSets], ''];
}

function importIconifyIcon($fullName) {
    $allowedSets = getIconifyAllowedSets();
    $fullName = trim((string)$fullName);
    if (!preg_match('/^([a-z0-9-]+):([a-z0-9-]+)$/', $fullName, $m)) {
        return [false, null, 'Invalid Iconify icon name.'];
    }

    $prefix = $m[1];
    $name = $m[2];
    if (!isset($allowedSets[$prefix])) {
        return [false, null, 'Icon set is not allowed.'];
    }

    $dataUrl = 'https://api.iconify.design/' . rawurlencode($prefix) . '.json?icons=' . rawurlencode($name);
    $data = fetchIconifyJson($dataUrl);
    if (!$data) {
        return [false, null, 'Could not load icon data from Iconify.'];
    }

    $definition = iconifyIconToDefinition($prefix, $name, $data, $allowedSets[$prefix]);
    if (!$definition) {
        return [false, null, 'Icon could not be imported.'];
    }

    $rawIconSet = readSiteIconSetRaw();
    $availableKeys = array_column(iconManagerListData()['icons'], 'key');
    if (in_array($definition['key'], $availableKeys, true)) {
        return [false, null, 'An icon with this key already exists.'];
    }

    $rawIconSet[$definition['key']] = [
        'label' => $definition['label'],
        'tags' => array_values(array_unique(array_merge($definition['tags'], ['iconify', $definition['full']]))),
        'svg' => $definition['svg'],
        'viewBox' => $definition['viewBox'],
        'style' => $definition['style'],
        'strokeWidth' => $definition['strokeWidth'],
        'createdAt' => date('c'),
        'updatedAt' => date('c'),
        'source' => [
            'type' => 'iconify',
            'icon' => $definition['full'],
            'license' => $definition['license'],
            'licenseUrl' => $definition['licenseUrl'],
        ],
    ];

    if (!writeSiteIconSetRaw($rawIconSet)) {
        return [false, null, 'Could not write icon set.'];
    }

    return [true, iconManagerListData(), ''];
}

function normalizeIconManagerPayload($key, $label, $tags, $svg, $viewBox = '', $style = '', $strokeWidth = null) {
    $key = sanitizeIconKeyInput($key);
    if ($key === '') {
        return [false, null, 'Invalid icon key. Use lowercase letters, numbers, hyphens, and underscores.'];
    }

    $tagsArray = [];
    if (is_string($tags) && trim($tags) !== '') {
        $tagsArray = array_values(array_filter(array_map('trim', explode(',', $tags)), 'strlen'));
    } elseif (is_array($tags)) {
        $tagsArray = array_values(array_filter($tags, 'is_string'));
    }

    $extractedViewBox = extractIconViewBoxFromSvg((string)$svg);
    $rawViewBox = trim((string)$viewBox);
    $svg = sanitizeIconSvgMarkup((string)$svg);
    $style = in_array($style, ['fill', 'stroke'], true) ? $style : (detectIconStyleFromSvg($svg) ?: 'stroke');
    $inputWidth = is_string($strokeWidth) ? trim($strokeWidth) : $strokeWidth;
    $strokeWidth = normalizeIconStrokeWidth($inputWidth);
    if ($inputWidth !== null && $inputWidth !== '' && $strokeWidth === '') {
        return [false, null, t('icons.stroke_width_invalid')];
    }
    if ($style === 'stroke') {
        // An explicitly empty field inherits. Older clients that omit the field keep the SVG width.
        [$svg, $uniformWidth] = extractUniformIconStrokeWidth($svg);
        if ($inputWidth === null) {
            $strokeWidth = $uniformWidth;
        }
    }

    $definition = [
        'label' => trim((string)$label) ?: ucwords(str_replace(['-', '_'], ' ', $key)),
        'tags' => $tagsArray,
        'svg' => $svg,
        'viewBox' => ($extractedViewBox && ($rawViewBox === '' || normalizeIconViewBox($rawViewBox) === '0 0 24 24'))
            ? $extractedViewBox
            : normalizeIconViewBox($rawViewBox),
        'style' => $style,
        'strokeWidth' => $strokeWidth,
    ];
    $normalized = normalizeIconSet([$key => $definition]);
    if (empty($normalized[$key])) {
        return [false, null, 'SVG code is empty or contains no supported SVG elements.'];
    }

    return [true, [$key, $normalized[$key]], ''];
}

function iconManagerListData() {
    $core = getDefaultIconSet();
    $raw = readSiteIconSetRaw();
    $custom = normalizeIconSet($raw);
    $deleted = getDeletedIconKeys($raw);
    $merged = $core;

    foreach ($deleted as $deletedKey) {
        unset($merged[$deletedKey]);
    }
    $merged = array_merge($merged, $custom);
    if (empty($merged['default'])) {
        $fallback = getEmergencyDefaultIconSet();
        $merged['default'] = $fallback['default'];
    }

    $icons = [];
    $sets = getIconifyAllowedSets();
    foreach ($merged as $key => $definition) {
        $source = $raw[$key]['source'] ?? null;
        $knownLibrary = '';
        if (is_array($source) && ($source['type'] ?? '') === 'iconify' && is_string($source['icon'] ?? null)) {
            $prefix = explode(':', $source['icon'], 2)[0];
            $knownLibrary = $sets[$prefix]['label'] ?? $prefix;
        } elseif (preg_match('~<g\b[^>]*\sdata-nb-svg=["\x27](line-md|lucide-animated)/~i', $definition['svg'], $match)) {
            $knownLibrary = $match[1] === 'line-md' ? 'Material Line Icons' : 'Lucide Animated';
        } elseif (preg_match('/<g\b[^>]*\sdata-nb-ua\s*=/i', $definition['svg'])) {
            $knownLibrary = 'useAnimations';
        }
        $bundledLibrary = $definition['svg'] === ($core[$key]['svg'] ?? null) ? ($core[$key]['library'] ?? '') : '';
        $icons[] = [
            'key' => $key,
            'category' => $definition['category'] ?? $core[$key]['category'] ?? '',
            'library' => $knownLibrary !== '' ? $knownLibrary : ($definition['library'] ?? $bundledLibrary),
            'libraryFromSource' => $knownLibrary !== '',
            'label' => $definition['label'] ?? ucwords(str_replace(['-', '_'], ' ', $key)),
            'tags' => $definition['tags'] ?? [],
            'svg' => $definition['svg'] ?? '',
            'viewBox' => $definition['viewBox'] ?? '0 0 24 24',
            'style' => $definition['style'] ?? 'stroke',
            'strokeWidth' => $definition['strokeWidth'] ?? '',
            'createdAt' => $definition['createdAt'] ?? '',
            'updatedAt' => $definition['updatedAt'] ?? '',
            'source' => isset($custom[$key]) ? 'custom' : 'core',
            'canDelete' => $key !== 'default',
        ];
    }
    usort($icons, function($a, $b) {
        return strcasecmp($a['key'], $b['key']);
    });

    $settings = normalizeIconSetSettings($raw['_settings'] ?? null);

    return [
        'icons' => $icons,
        'path' => getIconSetPath(),
        'deleted' => $deleted,
        'settings' => [
            'strokeWidth' => $settings['strokeWidth'],
            'defaultStrokeWidth' => '2',
        ],
    ];
}


// Not authenticated?
if (!isAuthenticated()) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'data' => null,
        'message' => 'Session expired',
        'session_expired' => true
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Build page list by scanning content/pages/*.json
function buildPageSeoHealth($lang, $slug, array $data) {
    if (!function_exists('nibblySeoContext') || !function_exists('nibblySeoHealth')) {
        return null;
    }

    return nibblySeoHealth(nibblySeoContext([
        'contentPage' => nibblyPageContentKey($lang, $slug),
        'currentLang' => $lang,
        'currentPage' => $slug,
        'pageTitle' => $data['title'] ?? '',
        'pageDescription' => $data['description'] ?? '',
        'data' => $data,
    ]));
}

/**
 * $PAGE_MAPPING of includes/nav-config.php (page key => [lang => URL path]), or [] when the site has none.
 * Read in a closure so the variables of that file stay out of the caller's scope.
 */
function nibblyLoadPageMapping(): array {
    static $mapping = null;
    if ($mapping !== null) return $mapping;
    $mapping = [];
    $file = NIBBLY_ADMIN_DIR . '/../includes/nav-config.php';
    if (is_file($file)) {
        $loaded = (static function (string $file): array {
            include $file;
            return isset($PAGE_MAPPING) && is_array($PAGE_MAPPING) ? $PAGE_MAPPING : [];
        })($file);
        $mapping = $loaded;
    }
    return $mapping;
}

/** The page path ("slug") a URL path of $PAGE_MAPPING stands for in $lang, or null when it is not a usable page path. */
function nibblyPagePathFromMapping($path, string $lang, string $defaultLang): ?string {
    if (!is_string($path)) return null;
    $path = trim(trim($path), '/');
    if ($path === '' || $path === '.') return 'home';
    if ($lang !== $defaultLang) {
        if ($path === $lang) return 'home';
        if (str_starts_with($path, $lang . '/')) $path = trim(substr($path, strlen($lang) + 1), '/');
        if ($path === '') return 'home';
    }
    return nibblyPageIsValidPath($path) ? $path : null;
}

/**
 * The pages of the site, one entry per page with all its language versions.
 *
 * Versions belong together when $PAGE_MAPPING connects them (different URL paths per language, aliases
 * included) or when they share the same path. Every version carries its own slug; that slug, not the one of
 * another language, is what editor links, previews, duplicates, the trash and the SEO badges use. A missing
 * version has no entry in "languages"; "targetSlugs" names the path the mapping intends for it.
 */
function buildPageList() {
    require_once dirname(__DIR__,2).'/includes/page-directory.php';
    $directory=nibblyPageDirectory();
    $directoryByPage=array_column($directory,null,'page');
    global $SITE_LANGUAGES;
    $allLangs = array_keys($SITE_LANGUAGES);
    $defaultLang = defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : $allLangs[0];

    // Scan filesystem for page JSON files (pattern: {lang}_{slug}.json)
    $versions = []; // "lang|slug" => version
    $files = glob(CONTENT_PATH . '*.json');
    foreach ($files as $file) {
        $basename = basename($file, '.json');
        // Only match {2-letter-lang}_{slug} pattern
        $page = nibblyPageParseContentKey($basename);
        if ($page === null) {
            continue;
        }
        $lang = $page['lang'];
        $slug = $page['path'];
        // Only include languages defined in config
        if (!isset($SITE_LANGUAGES[$lang])) {
            continue;
        }
        $data = json_decode(file_get_contents($file), true);
        $title = $data['title'] ?? ucfirst(str_replace('-', ' ', $slug));
        // Use JSON lastModified, fall back to file modification time
        $lastModified = $data['lastModified'] ?? date('c', filemtime($file));
        $versions[$lang . '|' . $slug] = [
            'lang' => $lang,
            'slug' => $slug,
            'title' => $title,
            'image' => $data['image'] ?? '',
            'lastModified' => $lastModified,
            'visibility' => ($data['published'] ?? true) === false ? 'draft' : (($data['visibility']['status'] ?? 'public') === 'private' ? 'private' : 'public'),
            'seoHealth' => buildPageSeoHealth($lang, $slug, is_array($data) ? $data : []),
            'directory' => $directoryByPage[$basename] ?? null,
        ];
    }

    // Group the versions: union-find, never joining two versions of one language.
    $parent = [];
    $langsOf = [];
    foreach ($versions as $key => $version) {
        $parent[$key] = $key;
        $langsOf[$key] = [$version['lang'] => true];
    }
    $find = static function (string $key) use (&$parent, &$find): string {
        return $parent[$key] === $key ? $key : ($parent[$key] = $find($parent[$key]));
    };
    $union = static function (string $a, string $b) use (&$parent, &$langsOf, $find): void {
        $a = $find($a);
        $b = $find($b);
        if ($a === $b || array_intersect_key($langsOf[$a], $langsOf[$b])) return;
        $parent[$b] = $a;
        $langsOf[$a] += $langsOf[$b];
    };

    // 1. Translated paths from $PAGE_MAPPING (aliases of one page simply join the same group).
    $mappingEntries = [];
    foreach (nibblyLoadPageMapping() as $entry) {
        if (!is_array($entry)) continue;
        $paths = [];
        foreach ($entry as $lang => $path) {
            $lang = (string)$lang;
            if (!isset($SITE_LANGUAGES[$lang])) continue;
            $slug = nibblyPagePathFromMapping($path, $lang, $defaultLang);
            if ($slug !== null) $paths[$lang] = $slug;
        }
        if (count($paths) < 2) continue;
        $mappingEntries[] = $paths;
        $members = [];
        foreach ($paths as $lang => $slug) {
            if (isset($versions[$lang . '|' . $slug])) $members[] = $lang . '|' . $slug;
        }
        for ($i = 1; $i < count($members); $i++) $union($members[0], $members[$i]);
    }
    // 2. Pages with the same path in several languages, as before.
    $byPath = [];
    foreach ($versions as $key => $version) $byPath[$version['slug']][] = $key;
    foreach ($byPath as $keys) {
        for ($i = 1; $i < count($keys); $i++) $union($keys[0], $keys[$i]);
    }

    $groups = [];
    foreach ($versions as $key => $version) {
        $groups[$find($key)][$version['lang']] = $version;
    }

    $pages = [];
    foreach ($groups as $langData) {
        // Representative: the default language's version, else the first language that has one.
        $first = null;
        foreach ($allLangs as $lang) {
            if (isset($langData[$lang])) { $first = $langData[$lang]; break; }
        }
        $representative = $langData[$defaultLang] ?? $first;
        $pageInfo = [
            'slug' => $representative['slug'],
            'title' => $first['title'],
            'languages' => [],
        ];

        foreach ($allLangs as $lang) {
            if (isset($langData[$lang])) {
                $pageInfo['languages'][$lang] = [
                    'exists' => true,
                    'slug' => $langData[$lang]['slug'],
                    'title' => $langData[$lang]['title'],
                    'image' => $langData[$lang]['image'],
                    'lastModified' => $langData[$lang]['lastModified'],
                    'visibility' => $langData[$lang]['visibility'],
                    'seoHealth' => $langData[$lang]['seoHealth'],
                    'directory' => $langData[$lang]['directory'],
                ];
            }
        }

        // Missing versions: the path the mapping intends for them, when it names one that is still free.
        $targets = [];
        foreach ($mappingEntries as $paths) {
            $related = false;
            foreach ($langData as $lang => $version) {
                if (($paths[$lang] ?? null) === $version['slug']) { $related = true; break; }
            }
            if (!$related) continue;
            foreach ($paths as $lang => $slug) {
                if (!isset($langData[$lang]) && !isset($targets[$lang]) && !isset($versions[$lang . '|' . $slug])) $targets[$lang] = $slug;
            }
        }
        if ($targets) $pageInfo['targetSlugs'] = $targets;

        $dates = array_filter(array_column($pageInfo['languages'], 'lastModified'));
        $pageInfo['lastModified'] = !empty($dates) ? max($dates) : null;

        if (isset($pageInfo['languages'][$defaultLang]['title'])) {
            $pageInfo['title'] = $pageInfo['languages'][$defaultLang]['title'];
        }

        $pages[] = $pageInfo;
    }

    usort($pages, function($a, $b) {
        return strcasecmp($a['title'], $b['title']);
    });

    return [
        'pages' => $pages,
        'languages' => $SITE_LANGUAGES,
        'defaultLang' => $defaultLang,
        'directory' => array_values($directory),
        'contentTypes' => nibblyPageTypes(),
        'directoryGroups' => nibblyPageDirectoryGroups(),
    ];
}
