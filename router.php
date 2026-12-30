<?php
/**
 * Router for PHP built-in development server.
 * Replicates .htaccess rewrite rules for local development.
 *
 * The built-in server uses the CLI php.ini. For backup ZIPs and media,
 * we recommend at least 256 MB per file with room for form data.
 *   php -d upload_max_filesize=256M -d post_max_size=272M -S localhost:3000 router.php
 */

require_once __DIR__ . '/includes/routing-helper.php';
$prefix = nibblyRoutingPrefix();
if ($prefix !== '') {
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if ($requestPath === $prefix) {
        $query = (string)($_SERVER['QUERY_STRING'] ?? '');
        header('Location: ' . $prefix . '/' . ($query === '' ? '' : '?' . $query), true, 308);
        return true;
    }
    if (!is_string($requestPath) || !str_starts_with($requestPath, $prefix . '/')) {
        http_response_code(404);
        return true;
    }
}
$uri = '/' . ltrim(rawurldecode(nibblyRoutingPath()), '/');
if (preg_match('/[\x00-\x1f\x7f\\\\]/', $uri) || preg_match('#(^|/)\.\.?(/|$)#', $uri)) {
    http_response_code(403);
    return true;
}
$root = __DIR__;
$filePath = $root . $uri;

require_once $root . '/includes/page-path.php';

/**
 * PHP's built-in server does not reliably honor byte-range requests for media.
 * Scroll-scrubbed videos need ranges so the browser can seek to an arbitrary
 * frame without downloading the entire file first.
 */
function _routerServeSeekableMedia(string $filePath): bool {
    $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    $mimeTypes = [
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
        'mp3' => 'audio/mpeg',
        'm4a' => 'audio/mp4',
        'ogg' => 'audio/ogg',
        'wav' => 'audio/wav',
    ];
    if (!isset($mimeTypes[$extension])) return false;

    $size = filesize($filePath);
    if ($size === false || $size < 1) return false;

    $start = 0;
    $end = $size - 1;
    $status = 200;
    $range = trim((string)($_SERVER['HTTP_RANGE'] ?? ''));

    if ($range !== '') {
        if (!preg_match('/^bytes=(\d*)-(\d*)$/', $range, $matches) || ($matches[1] === '' && $matches[2] === '')) {
            header('Content-Range: bytes */' . $size);
            http_response_code(416);
            return true;
        }

        if ($matches[1] === '' && $matches[2] !== '') {
            $suffixLength = min((int)$matches[2], $size);
            $start = $size - $suffixLength;
        } else {
            $start = (int)$matches[1];
            if ($matches[2] !== '') $end = min((int)$matches[2], $end);
        }

        if ($start < 0 || $start > $end || $start >= $size) {
            header('Content-Range: bytes */' . $size);
            http_response_code(416);
            return true;
        }
        $status = 206;
    }

    $length = $end - $start + 1;
    http_response_code($status);
    header('Content-Type: ' . $mimeTypes[$extension]);
    header('Accept-Ranges: bytes');
    header('Content-Length: ' . $length);
    if ($status === 206) header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') return true;

    $handle = fopen($filePath, 'rb');
    if ($handle === false) {
        http_response_code(500);
        return true;
    }
    fseek($handle, $start);
    $remaining = $length;
    while ($remaining > 0 && !feof($handle)) {
        $chunk = fread($handle, min(8192, $remaining));
        if ($chunk === false || $chunk === '') break;
        echo $chunk;
        $remaining -= strlen($chunk);
    }
    fclose($handle);
    return true;
}


// Block access to sensitive paths BEFORE serving any files
if (preg_match('#^/(content|backups|tests|cli|local-only|not-for-git)(/|$)|-trash(/|$)|(^|/)\.(?!well-known(?:/|$))#i', $uri)) {
    http_response_code(403);
    echo '403 Forbidden';
    return true;
}
if (preg_match('#/(config|smtp-config)\.php$#i', $uri)) {
    http_response_code(403);
    echo '403 Forbidden';
    return true;
}
if (preg_match('#\.(orig|bak|old|swp)$#i', $uri)) {
    http_response_code(403);
    echo '403 Forbidden';
    return true;
}
// Uploaded assets are static only; the built-in server would otherwise execute
// a .php file placed under assets/. Mirrors assets/.htaccess for production.
if (preg_match('#^/assets/.+\.(php[0-9]?|phtml|phtm|pht|phar|phps|cgi|pl|py|shtml)$#i', $uri)) {
    http_response_code(403);
    echo '403 Forbidden';
    return true;
}

// Run the same route-specific normalization as Apache before directory lookup.
nibblyRoutingCanonicalize($root);

// Serve existing files directly (CSS, JS, images, etc.)
if ($uri !== '/' && is_file($filePath)) {
    if (_routerServeSeekableMedia($filePath)) return true;
    return false;
}

if ($uri === '/sitemap.xml' || $uri === '/robots.txt') {
    if (!is_file($root . '/admin/config.php')) {
        http_response_code(404);
        return true;
    }
    require_once $root . '/admin/config.php';
    require_once $root . '/includes/seo-helper.php';
    if ($uri === '/sitemap.xml') {
        nibblySeoServeSitemap();
    }
    nibblySeoServeRobots();
}

// Apply migration redirects before slug-based routing.
require_once $root . '/includes/redirect-helper.php';
applyRedirects($_SERVER['REQUEST_URI'] ?? '/');

// Load the configuration here, in the global scope. The maintenance check validates an existing
// session, which would otherwise load config.php inside a function: $SITE_LANGUAGES would then be
// a local variable, and route.php would no longer know the secondary languages.
if (is_file($root . '/admin/config.php')) {
    require_once $root . '/admin/config.php';
}
require_once $root . '/includes/access-guard.php';
nibblyAccessEnforceMaintenance();

// Serve existing directories with index.php
if (is_dir($filePath)) {
    $index = rtrim($filePath, '/') . '/index.php';
    if (is_file($index)) {
        $_SERVER['SCRIPT_FILENAME'] = $index;
        $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $prefix . rtrim($uri, '/') . '/index.php';
        require_once $root . '/includes/analytics-helper.php';
        nibblyAnalyticsScheduleTrack(null, null, basename(rtrim($uri, '/')) ?: 'home');
        include $index;
        return true;
    }
    // Don't return false yet — a directory name might collide with a
    // primary-language page slug (e.g. /docs dir vs en/docs.php).
    // Fall through to the slug-based routing below.
}

// Clean URLs: try appending .php
$phpFile = $filePath . '.php';
if (is_file($phpFile)) {
    require_once $root . '/includes/analytics-helper.php';
    nibblyAnalyticsScheduleTrack(null, null, basename($filePath));
    include $phpFile;
    return true;
}

// Share dynamic routing with Apache so language and page behavior stays identical.
require $root . '/route.php';
return true;
