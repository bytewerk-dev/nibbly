<?php
/** URL prefix of an installation inside the document root, without a trailing slash. */
function nibblyRoutingPrefix(): string {
    static $prefix;
    if (isset($prefix)) return $prefix;
    $prefix = '';
    $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
    if ($documentRoot === '') return '';
    $base = realpath($documentRoot);
    if ($base === false) return '';
    $base = rtrim(str_replace('\\', '/', $base), '/');
    $root = str_replace('\\', '/', dirname(__DIR__));
    if (!str_starts_with($root, $base . '/')) return '';
    $prefix = implode('/', array_map('rawurlencode', explode('/', substr($root, strlen($base)))));
    return $prefix;
}

/** Keep stored library paths portable. Only prefix site assets when rendering URLs. */
function nibblyAssetUrl(string $path): string {
    return str_starts_with($path, '/assets/') ? nibblyRoutingPrefix() . $path : $path;
}

/** Remove only the installation directory, leaving the page path and its slash intact. */
function nibblyRoutingPath(): string {
    $path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $prefix = nibblyRoutingPrefix();
    if ($prefix === '') return $path;
    if ($path === $prefix) return '/';
    return str_starts_with($path, $prefix . '/') ? substr($path, strlen($prefix)) : $path;
}

/** Route-specific slash handling, mirrored by the root .htaccess rules. */
function nibblyRoutingCanonicalTarget(string $path, string $root): ?string {
    // Only local, unambiguous paths may become a Location header or filesystem lookup.
    if (!str_starts_with($path, '/') || str_starts_with($path, '//')
        || preg_match('/[\x00-\x20\x7f\\\\?#]/', $path)
        || preg_match('#(^|/)\.\.?(/|$)#', $path)) return null;
    $clean = rtrim($path, '/');
    if ($clean === '') return null;
    if ($clean === '/login') return '/admin/';
    $file = rtrim($root, '/') . $clean;
    // A PHP endpoint wins over a same-named implementation directory. This also
    // covers future collisions, without adding a hardcoded rule for every module.
    if (is_file($file . '.php') && (is_dir($file) || str_ends_with($path, '/'))) {
        return $clean . '.php';
    }
    if (!str_ends_with($path, '/') && is_dir($file) && is_file($file . '/index.php')) {
        return $clean . '/';
    }
    // JSON-backed content routes retain their own slash convention and basePath.
    return null;
}

function nibblyRoutingCanonicalize(string $root): void {
    $path = rawurldecode(nibblyRoutingPath());
    $target = nibblyRoutingCanonicalTarget($path, $root);
    if ($target === null) return;
    $query = (string)($_SERVER['QUERY_STRING'] ?? '');
    header('Location: ' . nibblyRoutingPrefix() . $target . ($query !== '' ? '?' . $query : ''), true, 308);
    exit;
}
