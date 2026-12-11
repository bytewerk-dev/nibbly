<?php
/**
 * News helper: post URLs, slug routing, categories, tags, archive filters and pagination.
 *
 * Settings (content/settings.json → "news"):
 *   urlPattern   Public post URL, placeholders {yyyy} {mm} {dd} {slug}. Default "/news/{slug}".
 *                Posts of a non-primary language get the language prefix in front of it.
 *   perPage      Posts per list page (default 12).
 *   timezone     IANA time zone for editorial publication dates and times (default UTC).
 *   pageParam    Query parameter of the list page (default "page").
 *   archive      Archive pages: base path and segment names, e.g.
 *                { "base": "/news", "tag": "tag", "year": "year", "decade": "decade" }.
 *                "/{base}/{category}", "/{base}/{tag}/{slug}", "/{base}/{year}/2001", "/{base}/{decade}/1990".
 *
 * Files:
 *   content/news/*.json             posts; found by their "slug" field, never by file name
 *   content/news-categories.json    { "categories": [ { "slug", "name", "description", "order" } ] }
 *   content/news-aliases.json       { "old-slug": "current-slug" } (old slugs redirect, 301)
 *
 * The functions here are the only place that knows the URL pattern: templates, sitemap,
 * dashboard and editor call nibblyNewsUrl() instead of building "/news/{slug}" themselves.
 */

require_once __DIR__ . '/page-path.php';

function nibblyNewsRoot(): string {
    return dirname(__DIR__);
}

function nibblyNewsSlugPattern(): string {
    return '[a-z0-9]+(?:-[a-z0-9]+)*';
}

/** The "news" section of settings.json with defaults applied. */
function nibblyNewsSettings(bool $fresh = false): array {
    static $cache = null;
    if ($cache !== null && !$fresh) return $cache;
    $defaults = nibblyNewsSettingsDefaults();
    $path = nibblyNewsRoot() . '/content/settings.json';
    $settings = is_file($path) ? json_decode((string)file_get_contents($path), true) : [];
    $news = is_array($settings['news'] ?? null) ? $settings['news'] : [];
    $merged = array_replace_recursive($defaults, $news);
    $merged['urlPattern'] = nibblyNewsNormalizeUrlPattern((string)$merged['urlPattern']) ?? $defaults['urlPattern'];
    if (!is_string($merged['timezone']) || !in_array($merged['timezone'], DateTimeZone::listIdentifiers(), true)) {
        $merged['timezone'] = $defaults['timezone'];
    }
    $merged['perPage'] = max(1, min(200, (int)$merged['perPage']));
    $merged['pageParam'] = preg_match('/^[a-z][a-z0-9_-]{0,30}$/', (string)$merged['pageParam']) ? (string)$merged['pageParam'] : $defaults['pageParam'];
    $archive = is_array($merged['archive'] ?? null) ? $merged['archive'] : [];
    $base = '/' . trim(preg_replace('#[^a-z0-9/-]#', '', strtolower((string)($archive['base'] ?? ''))), '/');
    $merged['archive']['base'] = $base === '/' ? '' : $base;
    // Optional own base for category pages (e.g. "/category" while the list stays "/news"); empty = under base
    $categoryBase = '/' . trim(preg_replace('#[^a-z0-9/-]#', '', strtolower((string)($archive['categoryBase'] ?? ''))), '/');
    $merged['archive']['categoryBase'] = $categoryBase === '/' ? '' : $categoryBase;
    foreach (['tag', 'year', 'decade'] as $key) {
        $value = strtolower(trim((string)($archive[$key] ?? '')));
        $merged['archive'][$key] = preg_match('/^' . nibblyNewsSlugPattern() . '$/', $value) ? $value : $defaults['archive'][$key];
    }
    return $cache = $merged;
}

function nibblyNewsSettingsDefaults(): array {
    return [
        'urlPattern' => '/news/{slug}',
        'perPage' => 12,
        'timezone' => 'UTC',
        'pageParam' => 'page',
        'archive' => ['base' => '/news', 'categoryBase' => '', 'tag' => 'tag', 'year' => 'year', 'decade' => 'decade'],
    ];
}

/**
 * A valid pattern: root-absolute, segments of literals or the placeholders {yyyy} {mm} {dd} {slug},
 * {slug} exactly once and as its own segment. Returns null for anything else.
 */
function nibblyNewsNormalizeUrlPattern(string $pattern): ?string {
    $pattern = '/' . trim(strtolower(trim($pattern)), '/');
    if ($pattern === '/' || substr_count($pattern, '{slug}') !== 1) return null;
    foreach (explode('/', ltrim($pattern, '/')) as $segment) {
        if (in_array($segment, ['{yyyy}', '{mm}', '{dd}', '{slug}'], true)) continue;
        if (!preg_match('/^' . nibblyNewsSlugPattern() . '$/', $segment)) return null;
    }
    return $pattern;
}

/** Public URL path of a post (root-absolute, without trailing slash), e.g. /2026/08/17/my-post. */
function nibblyNewsUrl(array $post, ?string $lang = null): string {
    $defaultLang = defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en';
    $lang = $lang ?? (string)($post['lang'] ?? $defaultLang);
    $slug = (string)($post['slug'] ?? $post['id'] ?? '');
    $date = (string)($post['date'] ?? '');
    $parts = preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $date, $m) ? $m : ['', '0000', '00', '00'];
    $path = str_replace(['{yyyy}', '{mm}', '{dd}', '{slug}'], [$parts[1], $parts[2], $parts[3], $slug], nibblyNewsSettings()['urlPattern']);
    return ($lang !== $defaultLang && preg_match('/^[a-z]{2}$/', $lang) ? '/' . $lang : '') . $path;
}

/** Path of the post listing in a language: the archive base, or /news when none is configured. */
function nibblyNewsListUrl(?string $lang = null): string {
    $defaultLang = defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en';
    $lang = $lang ?? $defaultLang;
    $base = nibblyNewsSettings()['archive']['base'] ?: '/news';
    return ($lang !== $defaultLang && preg_match('/^[a-z]{2}$/', $lang) ? '/' . $lang : '') . $base;
}

/** Base path of the category pages: archive.categoryBase when set, else the list base (with language prefix). */
function nibblyNewsCategoryBaseUrl(?string $lang = null): string {
    $categoryBase = nibblyNewsSettings()['archive']['categoryBase'];
    if ($categoryBase === '') return nibblyNewsListUrl($lang);
    $defaultLang = defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en';
    $lang = $lang ?? $defaultLang;
    return ($lang !== $defaultLang && preg_match('/^[a-z]{2}$/', $lang) ? '/' . $lang : '') . $categoryBase;
}

/** Archive page path: type "category" (value = category slug), "tag", "year" or "decade". */
function nibblyNewsArchiveUrl(string $type, string $value, ?string $lang = null): string {
    $settings = nibblyNewsSettings();
    $base = nibblyNewsListUrl($lang);
    switch ($type) {
        case 'category': return nibblyNewsCategoryBaseUrl($lang) . '/' . $value;
        case 'tag': return $base . '/' . $settings['archive']['tag'] . '/' . $value;
        case 'year': return $base . '/' . $settings['archive']['year'] . '/' . $value;
        case 'decade': return $base . '/' . $settings['archive']['decade'] . '/' . $value;
    }
    return $base;
}

/**
 * Regex (without delimiters) for the pattern; named groups yyyy, mm, dd, slug where present.
 * Matches the clean URI without language prefix and without surrounding slashes.
 */
function nibblyNewsUrlRegex(?string $pattern = null): string {
    $pattern = $pattern ?? nibblyNewsSettings()['urlPattern'];
    $regex = '';
    foreach (explode('/', ltrim($pattern, '/')) as $segment) {
        $regex .= ($regex === '' ? '' : '/');
        $regex .= match ($segment) {
            '{yyyy}' => '(?P<yyyy>\d{4})',
            '{mm}' => '(?P<mm>\d{2})',
            '{dd}' => '(?P<dd>\d{2})',
            '{slug}' => '(?P<slug>' . nibblyNewsSlugPattern() . ')',
            default => preg_quote($segment, '#'),
        };
    }
    return $regex;
}

/**
 * Does a clean URI (no surrounding slashes) address a post? Returns
 * ['lang' => code, 'slug' => slug, 'date' => 'yyyy-mm-dd' | null, 'parts' => ['yyyy' => .., 'mm' => .., 'dd' => ..]]
 * or null. "date" is complete only when the pattern carries all three parts; "parts" holds what the
 * URL says, and nibblyNewsRoute() compares exactly those with the post's date.
 */
function nibblyNewsMatchUrl(string $cleanUri): ?array {
    $defaultLang = defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en';
    $languages = is_array($GLOBALS['SITE_LANGUAGES'] ?? null) ? $GLOBALS['SITE_LANGUAGES'] : [$defaultLang => ''];
    $regex = nibblyNewsUrlRegex();
    $lang = $defaultLang;
    if (preg_match('#^([a-z]{2})/(.+)$#', $cleanUri, $m) && isset($languages[$m[1]]) && $m[1] !== $defaultLang) {
        $lang = $m[1];
        $cleanUri = $m[2];
    }
    if (!preg_match('#^' . $regex . '$#', $cleanUri, $m)) return null;
    $parts = array_filter(['yyyy' => $m['yyyy'] ?? null, 'mm' => $m['mm'] ?? null, 'dd' => $m['dd'] ?? null], static fn($v) => $v !== null);
    $date = count($parts) === 3 ? $parts['yyyy'] . '-' . $parts['mm'] . '-' . $parts['dd'] : null;
    return ['lang' => $lang, 'slug' => $m['slug'], 'date' => $date, 'parts' => $parts];
}

/** Old slug → current slug (content/news-aliases.json). Keys and values are slugs. */
function nibblyNewsAliases(): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $path = nibblyNewsRoot() . '/content/news-aliases.json';
    $data = is_file($path) ? json_decode((string)file_get_contents($path), true) : [];
    $aliases = [];
    foreach (is_array($data) ? (is_array($data['aliases'] ?? null) ? $data['aliases'] : $data) : [] as $old => $new) {
        if (is_string($old) && is_string($new) && preg_match('/^' . nibblyNewsSlugPattern() . '$/', $old) && preg_match('/^' . nibblyNewsSlugPattern() . '$/', $new) && $old !== $new) {
            $aliases[$old] = $new;
        }
    }
    return $cache = $aliases;
}

/** All post records of the news folder (hidden ones included), each with "_file"; cached per request. */
function nibblyNewsAllPosts(bool $fresh = false): array {
    static $cache = null;
    if ($cache !== null && !$fresh) return $cache;
    $posts = [];
    $dir = nibblyNewsRoot() . '/content/news/';
    foreach (is_dir($dir) ? (glob($dir . '*.json') ?: []) : [] as $file) {
        $post = json_decode((string)file_get_contents($file), true);
        if (!is_array($post)) continue;
        $post['_file'] = basename($file);
        $posts[] = $post;
    }
    return $cache = $posts;
}

/** Fields of the post index: enough to find, filter, sort, link and list posts, never their text. */
const NIBBLY_NEWS_INDEX_FIELDS = ['id', 'slug', 'lang', 'title', 'subtitle', 'date', 'publishTime', 'author', 'excerpt', 'image', 'imageAlt',
    'imageCaption', 'imageLayout', 'photoCredit', 'sidebar', 'categories', 'tags', 'flags', 'hidden', 'comments',
    'wpId', 'lastModified', 'seo', 'published', 'status'];

/**
 * Index of all posts (hidden ones included), each with "_file": the fields of NIBBLY_NEWS_INDEX_FIELDS
 * only. Stored in content/news/.index-cache.json and rebuilt when a post file is added, removed or
 * changed (count, newest modification time and total size of the files), so large archives are not
 * decoded in full on every request. Checked once per request ($fresh checks again). Load a whole
 * post with nibblyNewsLoadPostFile().
 */
function nibblyNewsPostMetaIndex(bool $fresh = false): array {
    static $cache = null;
    if ($cache !== null && !$fresh) return $cache;
    $dir = nibblyNewsRoot() . '/content/news/';
    $files = is_dir($dir) ? (glob($dir . '*.json') ?: []) : [];
    $maxMtime = 0;
    $bytes = 0;
    foreach ($files as $file) {
        $maxMtime = max($maxMtime, (int)@filemtime($file));
        $bytes += (int)@filesize($file);
    }
    $indexFields = array_merge(NIBBLY_NEWS_INDEX_FIELDS, ['newsletterPostId'], array_column(nibblyNewsPostFields(), 'key'), nibblyNewsSiteDeclarations()['indexFields'] ?? []);
    $signature = sha1(implode(',', $indexFields)) . ':' . count($files) . ':' . $maxMtime . ':' . $bytes;

    $cachePath = $dir . '.index-cache.json';
    $hasCacheFile = is_file($cachePath);
    $stored = $hasCacheFile ? json_decode((string)@file_get_contents($cachePath), true) : null;
    $cacheMatches = is_array($stored) && ($stored['signature'] ?? null) === $signature && is_array($stored['posts'] ?? null);
    if (!$fresh && $cacheMatches) {
        return $cache = $stored['posts'];
    }
    $posts = [];
    $fields = array_flip($indexFields);
    foreach ($files as $file) {
        $post = json_decode((string)file_get_contents($file), true);
        if (!is_array($post)) continue;
        $row = array_intersect_key($post, $fields);
        $row['_file'] = basename($file);
        $posts[] = $row;
    }
    if (is_dir($dir) && is_writable($dir) && (!$hasCacheFile || !$cacheMatches)) {
        require_once __DIR__ . '/json-store.php';
        @nibblyJsonAtomicWrite($cachePath, ['signature' => $signature, 'posts' => $posts]);
    }
    return $cache = $posts;
}

function nibblyNewsTimezone(): DateTimeZone {
    static $zones = [];
    $name = nibblyNewsSettings()['timezone'];
    return $zones[$name] ??= new DateTimeZone($name);
}

/** Date-only posts go online at local midnight. Reject times skipped by the spring clock change. */
function nibblyNewsPublicationTime(string $date, string $time = ''): ?DateTimeImmutable {
    $zone = nibblyNewsTimezone();
    $local = $date . ' ' . ($time === '' ? '00:00' : $time);
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/D', $local)) return null;
    $instant = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $local, $zone);
    if (!$instant || $instant->format('Y-m-d H:i') !== $local) return null;
    // During a backward clock change use the later occurrence, in every time zone.
    $offsetDrop = $instant->getOffset() - $zone->getOffset($instant->modify('+1 day'));
    if ($offsetDrop > 0) {
        $later = $instant->setTimestamp($instant->getTimestamp() + $offsetDrop);
        if ($later->format('Y-m-d H:i') === $local) return $later;
    }
    return $instant;
}

function nibblyNewsIsPublic(array $post): bool {
    if (!empty($post['hidden'])) return false;
    static $now = null;
    $now ??= new DateTimeImmutable('now', nibblyNewsTimezone());
    $date = substr((string)($post['date'] ?? ''), 0, 10);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) return true;
    static $today = null;
    $today ??= $now->format('Y-m-d');
    if ($date !== $today) return $date < $today;
    if (empty($post['publishTime'])) return true;
    $release = nibblyNewsPublicationTime($date, (string)$post['publishTime']);
    return $release !== null && $release <= $now;
}

function nibblyNewsNewestFirst(array $a, array $b): int {
    return strcmp($b['date'] ?? '', $a['date'] ?? '')
        ?: strcmp(($b['publishTime'] ?? '') ?: '00:00', ($a['publishTime'] ?? '') ?: '00:00');
}

/** Whether a post carries a noindex directive in its SEO settings. */
function nibblyNewsPostIsNoindex(array $post): bool {
    $robots = is_array($post['seo'] ?? null) ? (string)($post['seo']['robots'] ?? '') : '';
    return $robots !== '' && preg_match('/\bnoindex\b/i', $robots) === 1;
}

/** Whether a post should appear in the public XML sitemap and archive counts. */
function nibblyNewsInSitemap(array $post): bool {
    if (!nibblyNewsIsPublic($post)) return false;
    $seo = is_array($post['seo'] ?? null) ? $post['seo'] : [];
    if (($seo['sitemap'] ?? true) === false) return false;
    return !nibblyNewsPostIsNoindex($post);
}

/** Whether a post belongs in the search index. Queries apply its publication date at request time. */
function nibblyNewsIsSearchable(array $post): bool {
    if (!empty($post['hidden'])) return false;
    $seo = is_array($post['seo'] ?? null) ? $post['seo'] : [];
    if (($seo['searchable'] ?? true) === false) return false;
    return !nibblyNewsPostIsNoindex($post);
}

/** The whole record of one post file of content/news/ (with "_file"), or null. */
function nibblyNewsLoadPostFile(string $file, bool $withRevision = false): ?array {
    $file = basename($file);
    if ($file === '' || $file[0] === '.' || !str_ends_with($file, '.json')) return null;
    $path = nibblyNewsRoot() . '/content/news/' . $file;
    $bytes = is_file($path) ? file_get_contents($path) : false;
    $post = is_string($bytes) ? json_decode($bytes, true) : null;
    if (!is_array($post)) return null;
    if ($withRevision) $post['revision'] = hash('sha256', $bytes);
    $post['_file'] = $file;
    return $post;
}

/**
 * The published post with this slug in this language (drafts and scheduled posts count as missing),
 * including an unapplied preview change set when one is active.
 */
function nibblyNewsFindPost(string $slug, ?string $lang = null, bool $includeHidden = false): ?array {
    $defaultLang = defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en';
    $lang = $lang ?? $defaultLang;
    $found = null;
    foreach (nibblyNewsPostMetaIndex() as $post) {
        if (($post['slug'] ?? '') !== $slug || (!$includeHidden && !nibblyNewsIsPublic($post))) continue;
        if (($post['lang'] ?? $defaultLang) !== $lang) continue;
        $found = nibblyNewsLoadPostFile((string)$post['_file'], $includeHidden);
        if ($found !== null) break;
    }
    foreach (function_exists('nibblyNewsOverlay') ? nibblyNewsOverlay() : [] as $overlayPost) {
        if (is_array($overlayPost) && ($overlayPost['slug'] ?? '') === $slug && ($overlayPost['lang'] ?? $defaultLang) === $lang) {
            $overlayPost['hidden'] = false;
            $found = $overlayPost;
        }
    }
    if ($found !== null) unset($found['_file']);
    return $found;
}

/**
 * Resolve a request to a post. Returns
 *   ['post' => array, 'lang' => code]                       serve the post
 *   ['redirect' => '/canonical/url', 'lang' => code]       301 (wrong date, old slug, trailing slash)
 *   null                                                    not a post URL, or no such post
 * $requestPath is the raw path of the request (with its slashes), $cleanUri the trimmed one.
 */
function nibblyNewsRoute(string $cleanUri, string $requestPath = ''): ?array {
    $match = nibblyNewsMatchUrl($cleanUri);
    if ($match === null) return null;
    if (!function_exists('nibblyAccessIsLoggedIn') && is_file(__DIR__ . '/access-guard.php')) {
        require_once __DIR__ . '/access-guard.php';
    }
    $isLoggedIn = function_exists('nibblyAccessIsLoggedIn') && nibblyAccessIsLoggedIn();
    $post = nibblyNewsFindPost($match['slug'], $match['lang'], $isLoggedIn);
    if ($post === null) {
        $aliases = nibblyNewsAliases();
        $target = $aliases[$match['slug']] ?? null;
        // Follow a short alias chain, never a loop.
        for ($hops = 0; $post === null && $target !== null && $hops < 5; $hops++) {
            $post = nibblyNewsFindPost($target, $match['lang'], $isLoggedIn);
            $target = $aliases[$target] ?? null;
        }
        if ($post === null) return null;
        return ['redirect' => nibblyNewsUrl($post, $match['lang']), 'lang' => $match['lang']];
    }
    $canonical = nibblyNewsUrl($post, $match['lang']);
    // Only the date parts the pattern carries are compared (a /{yyyy}/{slug} pattern knows no month)
    $postDate = (string)($post['date'] ?? '');
    $actual = ['yyyy' => substr($postDate, 0, 4), 'mm' => substr($postDate, 5, 2), 'dd' => substr($postDate, 8, 2)];
    foreach ($match['parts'] as $part => $value) {
        if ($actual[$part] !== $value) return ['redirect' => $canonical, 'lang' => $match['lang']];
    }
    if ($requestPath !== '' && $requestPath !== '/' && str_ends_with($requestPath, '/')) {
        return ['redirect' => $canonical, 'lang' => $match['lang']];
    }
    return ['post' => $post, 'lang' => $match['lang'], 'hidden' => !nibblyNewsIsPublic($post)];
}

/**
 * Does a clean URI address an archive page? Returns
 * ['type' => 'list'|'category'|'tag'|'year'|'decade', 'value' => string, 'lang' => code] or null.
 * The list itself ("/news") is only claimed when no template or JSON page serves it (route.php decides).
 */
function nibblyNewsMatchArchiveUrl(string $cleanUri): ?array {
    $settings = nibblyNewsSettings();
    $base = trim($settings['archive']['base'], '/');
    if ($base === '') return null;
    $defaultLang = defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en';
    $languages = is_array($GLOBALS['SITE_LANGUAGES'] ?? null) ? $GLOBALS['SITE_LANGUAGES'] : [$defaultLang => ''];
    $lang = $defaultLang;
    if (preg_match('#^([a-z]{2})/(.+)$#', $cleanUri, $m) && isset($languages[$m[1]]) && $m[1] !== $defaultLang) {
        $lang = $m[1];
        $cleanUri = $m[2];
    }
    if ($cleanUri === $base) return ['type' => 'list', 'value' => '', 'lang' => $lang];
    $slug = nibblyNewsSlugPattern();
    $categoryBase = trim($settings['archive']['categoryBase'], '/');
    if ($categoryBase !== '') {
        // Category pages under their own base ("/category/{slug}"); under the list base they are no longer served
        if (preg_match('#^' . preg_quote($categoryBase, '#') . '/(' . $slug . ')$#', $cleanUri, $m) && nibblyNewsCategory($m[1]) !== null) {
            return ['type' => 'category', 'value' => $m[1], 'lang' => $lang];
        }
    }
    if (!str_starts_with($cleanUri, $base . '/')) return null;
    $rest = substr($cleanUri, strlen($base) + 1);
    if (preg_match('#^' . preg_quote($settings['archive']['tag'], '#') . '/(' . $slug . ')$#', $rest, $m)) {
        return ['type' => 'tag', 'value' => $m[1], 'lang' => $lang];
    }
    if (preg_match('#^' . preg_quote($settings['archive']['year'], '#') . '/(\d{4})$#', $rest, $m)) {
        return ['type' => 'year', 'value' => $m[1], 'lang' => $lang];
    }
    if (preg_match('#^' . preg_quote($settings['archive']['decade'], '#') . '/(\d{3}0)$#', $rest, $m)) {
        return ['type' => 'decade', 'value' => $m[1], 'lang' => $lang];
    }
    if ($categoryBase === '' && preg_match('#^(' . $slug . ')$#', $rest, $m) && nibblyNewsCategory($m[1]) !== null) {
        return ['type' => 'category', 'value' => $m[1], 'lang' => $lang];
    }
    return null;
}

// ------------------------------------------------------------------
// Categories and tags
// ------------------------------------------------------------------

/** Category definitions in display order: [ ['slug','name','description','order'], ... ]. */
function nibblyNewsCategories(bool $fresh = false): array {
    static $cache = null;
    if ($cache !== null && !$fresh) return $cache;
    $path = nibblyNewsRoot() . '/content/news-categories.json';
    $data = is_file($path) ? json_decode((string)file_get_contents($path), true) : [];
    $list = [];
    foreach (is_array($data['categories'] ?? null) ? $data['categories'] : [] as $index => $row) {
        $normalized = nibblyNewsNormalizeCategory($row, $index);
        if ($normalized !== null && !isset($list[$normalized['slug']])) $list[$normalized['slug']] = $normalized;
    }
    $list = array_values($list);
    usort($list, static fn($a, $b) => [$a['order'], $a['name']] <=> [$b['order'], $b['name']]);
    return $cache = $list;
}

/** A category row as stored: slug [a-z0-9-], name, description, numeric order. Null when the slug is invalid. */
function nibblyNewsNormalizeCategory($row, int $fallbackOrder = 0): ?array {
    if (!is_array($row)) return null;
    $slug = nibblyNewsSlugify((string)($row['slug'] ?? ''));
    if ($slug === '') return null;
    $name = trim(strip_tags((string)($row['name'] ?? '')));
    return [
        'slug' => $slug,
        'name' => $name !== '' ? $name : $slug,
        'description' => trim(strip_tags((string)($row['description'] ?? ''))),
        'order' => is_numeric($row['order'] ?? null) ? (int)$row['order'] : $fallbackOrder,
    ];
}

function nibblyNewsCategory(string $slug): ?array {
    foreach (nibblyNewsCategories() as $category) {
        if ($category['slug'] === $slug) return $category;
    }
    return null;
}

/** Display name of a category slug (the slug itself when undefined). */
function nibblyNewsCategoryName(string $slug): string {
    return nibblyNewsCategory($slug)['name'] ?? $slug;
}

/** Write the category list (dashboard). Returns the stored list or false. */
function nibblyNewsSaveCategories(array $rows) {
    $list = [];
    foreach ($rows as $index => $row) {
        $normalized = nibblyNewsNormalizeCategory($row, $index);
        if ($normalized !== null && !isset($list[$normalized['slug']])) $list[$normalized['slug']] = $normalized;
    }
    $list = array_values($list);
    usort($list, static fn($a, $b) => [$a['order'], $a['name']] <=> [$b['order'], $b['name']]);
    require_once __DIR__ . '/json-store.php';
    $ok = nibblyJsonAtomicWrite(nibblyNewsRoot() . '/content/news-categories.json', ['categories' => $list]);
    if ($ok === false) return false;
    nibblyNewsCategories(true);
    return $list;
}

/** "Jörg Haider" → "joerg-haider"; empty when nothing usable remains. */
function nibblyNewsSlugify(string $text): string {
    $text = mb_strtolower(trim($text));
    $text = str_replace(['ä', 'ö', 'ü', 'ß', 'é', 'è', 'à', 'á', 'ç', 'ñ', 'ø', 'æ', 'å'], ['ae', 'oe', 'ue', 'ss', 'e', 'e', 'a', 'a', 'c', 'n', 'o', 'ae', 'a'], $text);
    if (function_exists('iconv')) {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        if (is_string($ascii) && $ascii !== '') $text = $ascii;
    }
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim((string)$text, '-');
}

/** A list of slugs from a stored array or a comma-separated string; invalid entries dropped, no repeats. */
function nibblyNewsSlugList($value, int $max = 50): array {
    if (is_string($value)) $value = [$value];
    if (!is_array($value)) return [];
    $items = [];
    foreach ($value as $item) {
        if (is_scalar($item)) $items = array_merge($items, preg_split('/[,\n;]+/', (string)$item) ?: []);
    }
    $list = [];
    foreach ($items as $item) {
        $slug = nibblyNewsSlugify((string)$item);
        if ($slug !== '' && !in_array($slug, $list, true)) $list[] = $slug;
        if (count($list) >= $max) break;
    }
    return $list;
}

/** Display names of tags (content/news-tags.json: slug → name); tags without an entry are shown as "Word Word". */
function nibblyNewsTagNames(bool $fresh = false): array {
    static $cache = null;
    if ($cache !== null && !$fresh) return $cache;
    $path = nibblyNewsRoot() . '/content/news-tags.json';
    $data = is_file($path) ? json_decode((string)file_get_contents($path), true) : [];
    $names = [];
    foreach (is_array($data) ? (is_array($data['tags'] ?? null) ? $data['tags'] : $data) : [] as $slug => $name) {
        if (is_string($slug) && is_string($name) && preg_match('/^' . nibblyNewsSlugPattern() . '$/', $slug) && trim($name) !== '') {
            $names[$slug] = trim(strip_tags($name));
        }
    }
    return $cache = $names;
}

function nibblyNewsTagName(string $slug): string {
    return nibblyNewsTagNames()[$slug] ?? ucwords(str_replace('-', ' ', $slug));
}

/**
 * Remember display names for tags typed in the editor ("Example Topic" → example-topic = "Example Topic").
 * The typed spelling wins over a stored one; a label that only repeats the slug or the automatic
 * "Word Word" form is not stored. Returns the slugs.
 */
function nibblyNewsRememberTagNames($typed): array {
    if (is_string($typed)) $typed = [$typed];
    if (!is_array($typed)) return [];
    // Items may carry several names ("Travel, Family"): one tag per comma, semicolon or line
    $labels = [];
    foreach ($typed as $item) {
        if (is_scalar($item)) $labels = array_merge($labels, preg_split('/[,\n;]+/', (string)$item) ?: []);
    }
    $names = nibblyNewsTagNames();
    $slugs = [];
    $added = false;
    foreach ($labels as $item) {
        $label = trim((string)$item);
        $slug = nibblyNewsSlugify($label);
        if ($slug === '' || in_array($slug, $slugs, true)) continue;
        $slugs[] = $slug;
        $automatic = ucwords(str_replace('-', ' ', $slug));
        if ($label !== $slug && $label !== $automatic && ($names[$slug] ?? '') !== strip_tags($label)) {
            $names[$slug] = strip_tags($label);
            $added = true;
        }
    }
    if ($added) {
        require_once __DIR__ . '/json-store.php';
        ksort($names);
        if (nibblyJsonAtomicWrite(nibblyNewsRoot() . '/content/news-tags.json', ['tags' => $names])) nibblyNewsTagNames(true);
    }
    return $slugs;
}

/** Tags in use by published posts of a language: slug → count, most used first. */
function nibblyNewsTagCounts(?string $lang = null): array {
    $defaultLang = defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en';
    $lang = $lang ?? $defaultLang;
    $counts = [];
    foreach (nibblyNewsPostMetaIndex() as $post) {
        if (!nibblyNewsIsPublic($post) || ($post['lang'] ?? $defaultLang) !== $lang) continue;
        foreach (nibblyNewsSlugList($post['tags'] ?? []) as $tag) $counts[$tag] = ($counts[$tag] ?? 0) + 1;
    }
    arsort($counts);
    return $counts;
}

// ------------------------------------------------------------------
// Filters and pagination
// ------------------------------------------------------------------

/**
 * Does a post pass the filters? Keys: category, tag, year, decade, flag (slugs / 4-digit strings),
 * each a single value or a list (any match); flagNot excludes posts carrying one of the flags
 * (e.g. the columns of a category: flagNot => 'column'). Unknown keys are ignored.
 */
function nibblyNewsPostMatchesFilters(array $post, array $filters): bool {
    $anyOf = static function ($wanted, array $have): bool {
        foreach ((array)$wanted as $value) {
            if (in_array((string)$value, $have, true)) return true;
        }
        return false;
    };
    $date = (string)($post['date'] ?? '');
    if (!empty($filters['category']) && !$anyOf($filters['category'], nibblyNewsSlugList($post['categories'] ?? []))) return false;
    if (!empty($filters['tag']) && !$anyOf($filters['tag'], nibblyNewsSlugList($post['tags'] ?? []))) return false;
    if (!empty($filters['flag']) && !$anyOf($filters['flag'], nibblyNewsSlugList($post['flags'] ?? []))) return false;
    if (!empty($filters['flagNot']) && $anyOf($filters['flagNot'], nibblyNewsSlugList($post['flags'] ?? []))) return false;
    if (!empty($filters['year']) && !$anyOf($filters['year'], [substr($date, 0, 4)])) return false;
    if (!empty($filters['decade']) && !$anyOf($filters['decade'], [substr($date, 0, 3) . '0'])) return false;
    return true;
}

/** Current list page from the request (1-based), never below 1. */
function nibblyNewsCurrentPage(?array $query = null): int {
    $param = nibblyNewsSettings()['pageParam'];
    $value = ($query ?? $_GET)[$param] ?? 1;
    return is_numeric($value) ? max(1, (int)$value) : 1;
}

/** URL of a list page: page 1 is the bare URL, others get ?{pageParam}=N (other query keys kept). */
function nibblyNewsPageUrl(string $baseUrl, int $page): string {
    $param = nibblyNewsSettings()['pageParam'];
    $parts = parse_url($baseUrl);
    $path = (string)($parts['path'] ?? $baseUrl);
    $query = [];
    if (!empty($parts['query'])) parse_str($parts['query'], $query);
    unset($query[$param]);
    if ($page > 1) $query[$param] = $page;
    return $path . ($query ? '?' . http_build_query($query) : '');
}

/**
 * Accessible pagination markup. Empty for a single page.
 * Labels follow the page language; rel="prev"/"next" on the neighbours.
 */
function nibblyNewsPagination(int $total, int $page, int $perPage, string $baseUrl, ?string $lang = null): string {
    $pages = (int)ceil(max(0, $total) / max(1, $perPage));
    if ($pages < 2) return '';
    $page = min(max(1, $page), $pages);
    require_once __DIR__ . '/public-strings.php';
    $label = static fn(string $key, array $params = []): string => strtr(nibblyPublicString($key, $lang), array_combine(array_map(static fn($k) => '{' . $k . '}', array_keys($params)), array_values($params)));
    $link = static fn(int $target, string $text, string $class, string $rel = '', string $aria = ''): string =>
        '<a class="pagination__link ' . $class . '" href="' . htmlspecialchars(nibblyNewsPageUrl($baseUrl, $target)) . '"'
        . ($rel !== '' ? ' rel="' . $rel . '"' : '') . ($aria !== '' ? ' aria-label="' . htmlspecialchars($aria) . '"' : '') . '>' . $text . '</a>';

    // Page numbers: first, last, the current one and its neighbours; gaps as ellipses.
    $show = [1, $pages, $page - 1, $page, $page + 1];
    if ($page <= 3) $show = array_merge($show, [2, 3, 4]);
    if ($page >= $pages - 2) $show = array_merge($show, [$pages - 1, $pages - 2, $pages - 3]);
    $show = array_values(array_unique(array_filter($show, static fn($n) => $n >= 1 && $n <= $pages)));
    sort($show);

    $html = '<nav class="pagination" aria-label="' . htmlspecialchars($label('pagination_label')) . '">';
    $html .= '<ul class="pagination__list">';
    $html .= '<li class="pagination__item pagination__item--prev">';
    $html .= $page > 1
        ? $link($page - 1, '<span class="pagination__arrow" aria-hidden="true">&larr;</span> <span>' . htmlspecialchars($label('pagination_prev')) . '</span>', 'pagination__link--prev', 'prev')
        : '<span class="pagination__link pagination__link--prev pagination__link--disabled" aria-disabled="true"><span class="pagination__arrow" aria-hidden="true">&larr;</span> <span>' . htmlspecialchars($label('pagination_prev')) . '</span></span>';
    $html .= '</li>';
    $previous = 0;
    foreach ($show as $number) {
        if ($number - $previous > 1) $html .= '<li class="pagination__item pagination__item--gap" aria-hidden="true">&hellip;</li>';
        $previous = $number;
        $aria = $label('pagination_page', ['page' => (string)$number]);
        if ($number === $page) {
            $html .= '<li class="pagination__item"><span class="pagination__link pagination__link--current" aria-current="page" aria-label="' . htmlspecialchars($aria) . '">' . $number . '</span></li>';
        } else {
            $rel = $number === $page - 1 ? 'prev' : ($number === $page + 1 ? 'next' : '');
            $html .= '<li class="pagination__item">' . $link($number, (string)$number, 'pagination__link--number', $rel, $aria) . '</li>';
        }
    }
    $html .= '<li class="pagination__item pagination__item--next">';
    $html .= $page < $pages
        ? $link($page + 1, '<span>' . htmlspecialchars($label('pagination_next')) . '</span> <span class="pagination__arrow" aria-hidden="true">&rarr;</span>', 'pagination__link--next', 'next')
        : '<span class="pagination__link pagination__link--next pagination__link--disabled" aria-disabled="true"><span>' . htmlspecialchars($label('pagination_next')) . '</span> <span class="pagination__arrow" aria-hidden="true">&rarr;</span></span>';
    $html .= '</li></ul>';
    $html .= '<p class="pagination__summary">' . htmlspecialchars($label('pagination_summary', ['page' => (string)$page, 'pages' => (string)$pages])) . '</p>';
    $html .= '</nav>';
    return $html;
}

/**
 * Number of images a post shows: the title image plus image blocks and gallery images of "sections"
 * and "aside". Decides between the labels "Photo:" and "Photos:" of the photo credit (field "photoCredit").
 */
function nibblyNewsImageCount(array $post, bool $withoutCredit = false): int {
    $count = !empty($post['image']) && ($post['imageLayout'] ?? '') !== 'hidden'
        && (!$withoutCredit || trim((string)($post['imageCredit'] ?? '')) === '') ? 1 : 0;
    foreach (['sections', 'aside'] as $field) {
        foreach (is_array($post[$field] ?? null) ? $post[$field] : [] as $block) {
            if (!is_array($block) || !empty($block['hidden'])) continue;
            $type = $block['type'] ?? '';
            $images = $type === 'image' ? [$block] : ($type === 'gallery' ? ($block['images'] ?? []) : []);
            foreach (is_array($images) ? $images : [] as $image) {
                if (!is_array($image) || empty($image['src'] ?? $image['image'] ?? '')) continue;
                if (!$withoutCredit || trim((string)($image['credit'] ?? '')) === '') $count++;
            }
        }
    }
    return $count;
}

/** <link rel="prev"/"next"> for the document head of a paginated list. */
function nibblyNewsPaginationHeadLinks(int $total, int $page, int $perPage, string $baseUrl): string {
    $pages = (int)ceil(max(0, $total) / max(1, $perPage));
    $html = '';
    if ($page > 1 && $page <= $pages) $html .= '<link rel="prev" href="' . htmlspecialchars(nibblyNewsPageUrl($baseUrl, $page - 1)) . '">' . "\n";
    if ($page < $pages) $html .= '<link rel="next" href="' . htmlspecialchars(nibblyNewsPageUrl($baseUrl, $page + 1)) . '">' . "\n";
    return $html;
}

/** Heading of an archive page in the page language ("Rubrik: Artikel", "Thema: Reisen", "Jahr 1998"). */
function nibblyNewsArchiveTitle(string $type, string $value, ?string $lang = null): string {
    require_once __DIR__ . '/public-strings.php';
    switch ($type) {
        case 'category': return nibblyNewsCategoryName($value);
        case 'tag': return str_replace('{tag}', nibblyNewsTagName($value), nibblyPublicString('news_archive_tag', $lang));
        case 'year': return str_replace('{year}', $value, nibblyPublicString('news_archive_year', $lang));
        case 'decade': return str_replace('{decade}', $value, nibblyPublicString('news_archive_decade', $lang));
    }
    return nibblyPublicString('news_archive_all', $lang);
}

/**
 * Body HTML of a post for feed, search and timeline: the "content" string, or the rendered block
 * list "sections" of a post built from blocks (never editable markup).
 */
function nibblyNewsBodyHtml(array $post): string {
    if (is_string($post['content'] ?? null)) return $post['content'];
    if (empty($post['sections']) || !is_array($post['sections'])) return '';
    return nibblyNewsRenderBlocks($post['sections']);
}

/**
 * Block list of a post ("sections" or "aside") as HTML for visitors; hidden blocks stay out.
 * With $field (the list's name, only for logged-in admins) every block gets the hooks of the
 * visual editor (js/inline-editor.js, enableNewsBlockEditing): data-news-block="field.index" and
 * data-block-type; hidden blocks are rendered too, marked data-hidden="true", so they can be
 * shown again. Text blocks get them on a wrapper around their content, image and gallery
 * blocks directly on their root element (so floated figures keep floating); every other type is
 * wrapped like a text block. Text styles come from includes/text-styles.php (textStyleClass()).
 */
function nibblyNewsRenderBlocks(array $blocks, string $field = ''): string {
    if (!function_exists('renderSection')) require_once __DIR__ . '/content-loader.php';
    $html = '';
    foreach ($blocks as $i => $block) {
        if (!is_array($block)) continue;
        $hiddenAttr = !empty($block['hidden']) ? ' data-hidden="true"' : '';
        if ($hiddenAttr !== '' && $field === '') continue;
        $type = (string)($block['type'] ?? '');
        if ($type === 'project') $type = 'card';
        if ($type === '' || !isset(getBlockTypes()[$type])) continue;
        $hook = $field !== '' ? ' data-news-block="' . htmlspecialchars($field) . '.' . (int)$i . '" data-block-type="' . htmlspecialchars($type) . '"' . $hiddenAttr : '';
        if ($type === 'text') {
            $title = trim((string)($block['title'] ?? ''));
            $tag = in_array($block['titleTag'] ?? '', ['h2', 'h3', 'h4', 'h5', 'h6'], true) ? $block['titleTag'] : 'h2';
            $boxClass = textStyleClass($block['style'] ?? '');
            if ($boxClass !== '') $html .= '<div class="' . htmlspecialchars($boxClass) . '">' . "\n";
            if ($title !== '') $html .= "<{$tag}{$hiddenAttr}>" . htmlspecialchars($title) . "</{$tag}>\n";
            $text = trim((string)($block['content'] ?? ''));
            if ($text !== '' && !str_starts_with($text, '<')) $text = '<p>' . $text . '</p>'; // bare text from the editor
            if ($hook !== '') $html .= '<div class="news-post-page__block"' . $hook . '>' . ($text === '' ? '<p></p>' : sanitizeHtml($text)) . "</div>\n";
            else $html .= sanitizeHtml($text) . "\n";
            if ($boxClass !== '') $html .= "</div>\n";
        } elseif ($type === 'image' || $type === 'gallery') {
            // the renderer puts the hooks on the <figure> / gallery container itself
            $block['type'] = $type;
            if ($hook !== '') $block['_attrs'] = $hook;
            $html .= renderSection($block, (int)$i, false);
        } else {
            $inner = renderSection($block, (int)$i, false);
            $html .= $hook !== '' ? '<div class="news-post-page__block"' . $hook . '>' . $inner . "</div>\n" : $inner;
        }
    }
    return $html;
}

/** Let the site carry server-owned publication metadata across editorial writes. */
function nibblyNewsPrepareSiteSave(array $post, ?array $previous, bool $restore = false): array {
    $callback = nibblyNewsSiteDeclarations()['prepareSave'] ?? null;
    if (is_callable($callback)) $post = $callback($post, $previous, $restore);
    require_once __DIR__ . '/newsletter-posts.php';
    // Keep an existing identity through slug changes, restores and publish/unpublish.
    unset($post['newsletterPostId']);
    if (isset($previous['newsletterPostId']) || nibblyPostMailList() !== '') {
        $post['newsletterPostId'] = $previous ? nibblyPostMailPostKey($previous) : bin2hex(random_bytes(16));
    }
    return $post;
}

/** Declarations of includes/site-news.php: what the site adds to posts ("post" => [...]). */
function nibblyNewsSiteDeclarations(): array {
    static $post = null;
    if ($post !== null) return $post;
    $file = __DIR__ . '/site-news.php';
    $site = is_file($file) ? (static fn() => require $file)() : null;
    return $post = is_array($site) && is_array($site['post'] ?? null) ? $site['post'] : [];
}

/**
 * What the post template in use can show, so the editors offer nothing without effect.
 *
 * The core template (includes/news-post.php) shows the side column and both title image
 * layouts. A site template ({lang}/news-post.php) starts with none of them and lists what
 * it implements in includes/site-news.php:
 *
 *   return ['post' => ['supports' => ['aside' => true, 'imageLayouts' => ['column', 'full']]]];
 *
 * Hiding the title image is always possible. Stored values are never changed by this.
 */
function nibblyNewsPostSupports(): array {
    static $supports = null;
    if ($supports !== null) return $supports;
    $siteTemplates = array_filter(glob(dirname(__DIR__) . '/*/news-post.php') ?: [],
        static fn(string $file): bool => (bool)preg_match('/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})?$/', basename(dirname($file))));
    $supports = $siteTemplates
        ? ['aside' => false, 'imageLayouts' => []]
        : ['aside' => true, 'imageLayouts' => ['column', 'full']];
    $declared = is_array(nibblyNewsSiteDeclarations()['supports'] ?? null) ? nibblyNewsSiteDeclarations()['supports'] : [];
    if (array_key_exists('aside', $declared)) $supports['aside'] = (bool)$declared['aside'];
    if (is_array($declared['imageLayouts'] ?? null)) {
        $supports['imageLayouts'] = array_values(array_intersect(['column', 'full'], $declared['imageLayouts']));
    }
    return $supports;
}

/**
 * Post fields of the site: data its own post template ({lang}/news-post.php) shows and the
 * core does not know, e.g. the cover of the magazine issue a text appeared in. Declared in
 * includes/site-news.php:
 *
 *   return ['post' => ['fields' => [
 *       ['key' => 'cover', 'type' => 'image', 'label' => ['en' => 'Issue cover', 'de' => 'Cover der Ausgabe'],
 *        'fields' => [['key' => 'label', 'label' => 'Issue', 'placeholder' => '2/2026'], ['key' => 'alt', 'label' => 'Alt text']]],
 *       ['key' => 'issue', 'type' => 'text', 'label' => 'Issue'],
 *   ]]];
 *
 * "image" is stored as {src, ...text sub-fields} (absent while no image is chosen), "text" as a
 * string. A label is a string or a map of language => string. The dashboard shows one panel per
 * field, the post index carries the values, and the visual editor opens the media library on a
 * click on the element the template marks with data-news-field="<key>".
 * Returns the valid declarations: [['key', 'type', 'label', 'placeholder', 'fields' => [...]], ...].
 */
function nibblyNewsPostFields(): array {
    static $fields = null;
    if ($fields !== null) return $fields;
    $fields = [];
    $reserved = array_merge(NIBBLY_NEWS_INDEX_FIELDS, ['content', 'sections', 'aside', 'url', 'revision']);
    $text = static function (array $row, string $key) {
        $label = $row['label'] ?? $key;
        if (is_array($label)) $label = array_filter(array_map(static fn($v) => is_string($v) ? trim(strip_tags($v)) : '', $label));
        else $label = trim(strip_tags((string)$label));
        return ['key' => $key, 'label' => $label ?: $key, 'placeholder' => trim(strip_tags((string)($row['placeholder'] ?? '')))];
    };
    $valid = static fn($key): bool => is_string($key) && (bool)preg_match('/^[a-z][a-zA-Z0-9]{0,40}$/', $key);
    foreach ((array)(nibblyNewsSiteDeclarations()['fields'] ?? []) as $row) {
        $key = is_array($row) ? ($row['key'] ?? '') : '';
        if (!$valid($key) || in_array($key, $reserved, true) || isset($fields[$key])) continue;
        $type = ($row['type'] ?? 'text') === 'image' ? 'image' : 'text';
        $field = $text($row, $key) + ['type' => $type, 'fields' => []];
        if ($type === 'image') {
            foreach ((array)($row['fields'] ?? []) as $sub) {
                $subKey = is_array($sub) ? ($sub['key'] ?? '') : '';
                if (!$valid($subKey) || $subKey === 'src' || isset($field['fields'][$subKey])) continue;
                $field['fields'][$subKey] = $text($sub, $subKey);
            }
            $field['fields'] = array_values($field['fields']);
        }
        $fields[$key] = $field;
    }
    return $fields = array_values($fields);
}

/** Values of the declared site post fields in $post, cleaned for saving; empty ones are left out. */
function nibblyNewsSanitizeSiteFields(array $post): array {
    $clean = [];
    foreach (nibblyNewsPostFields() as $field) {
        $value = $post[$field['key']] ?? null;
        if ($field['type'] === 'text') {
            $value = is_scalar($value) ? trim(strip_tags((string)$value)) : '';
            if ($value !== '') $clean[$field['key']] = $value;
            continue;
        }
        $src = is_array($value) ? trim((string)($value['src'] ?? '')) : '';
        // Images come from the media library
        if ($src === '' || !preg_match('#^/?assets/[^\s"<>]+$#', $src)) continue;
        $row = ['src' => '/' . ltrim($src, '/')];
        foreach ($field['fields'] as $sub) {
            $row[$sub['key']] = is_scalar($value[$sub['key']] ?? null) ? trim(strip_tags((string)$value[$sub['key']])) : '';
        }
        $clean[$field['key']] = $row;
    }
    return $clean;
}

/**
 * Block lists of a post ("sections", "aside") as saved by the editor: only registered block types,
 * plain keys, "content" as sanitized HTML, other strings without tags, paths local or absolute http(s).
 */
function nibblyNewsSanitizeBlocks($blocks): array {
    if (!is_array($blocks)) return [];
    if (!function_exists('getBlockTypes')) require_once __DIR__ . '/content-loader.php';
    $types = getBlockTypes();
    $clean = [];
    foreach ($blocks as $index => $block) {
        if (!is_array($block)) continue;
        $type = (string)($block['type'] ?? '');
        if ($type === 'project') $type = 'card';
        if (!isset($types[$type])) continue;
        $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($block['id'] ?? ''));
        $row = ['id' => $id !== '' ? $id : 'block_' . bin2hex(random_bytes(4)), 'type' => $type];
        foreach ($block as $key => $value) {
            if (in_array($key, ['id', 'type'], true) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,40}$/', (string)$key)) continue;
            if (is_string($value)) {
                if ($key === 'content') $row[$key] = sanitizeHtml($value);
                elseif (in_array($key, ['src', 'image', 'file', 'url', 'link'], true)) $row[$key] = preg_match('#^(/|https?://)[^\s"<>]*$#i', trim($value)) ? trim($value) : '';
                else $row[$key] = trim(strip_tags($value));
            } elseif (is_bool($value) || is_int($value) || is_float($value) || is_array($value)) {
                $row[$key] = $value;
            }
        }
        $clean[] = $row;
    }
    return $clean;
}
