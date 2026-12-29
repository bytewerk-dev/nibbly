<?php
/**
 * SEO/AEO/GEO helpers for public metadata, sitemaps, robots, and health checks.
 */

require_once __DIR__ . '/page-path.php';
require_once __DIR__ . '/media-sizes.php';
require_once __DIR__ . '/../admin/lang/i18n.php';

function nibblySeoRoot(): string {
    return dirname(__DIR__);
}

function nibblySeoSettings(): array {
    $path = nibblySeoRoot() . '/content/settings.json';
    if (!is_file($path)) return [];
    $settings = json_decode((string)file_get_contents($path), true);
    return is_array($settings) ? $settings : [];
}

function nibblySeoBaseUrl(): string {
    require_once __DIR__ . '/site-url.php';
    $settings = nibblySeoSettings();
    foreach ([
        trim((string)($settings['seo']['siteUrl'] ?? '')),
        defined('NIBBLY_SITE_URL') ? trim((string)NIBBLY_SITE_URL) : '',
    ] as $configured) {
        if ($configured === '') continue;
        $origin = nibblySiteUrlOrigin($configured);
        if ($origin !== '') {
            $path = rtrim((string)(parse_url($configured, PHP_URL_PATH) ?? ''), '/');
            return $origin . $path;
        }
    }

    $trusted = nibblyTrustedSiteOrigin();
    if ($trusted !== '') {
        return $trusted;
    }

    $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $https ? 'https' : 'http';

    if (defined('NIBBLY_SITE_DOMAIN')) {
        $domain = trim((string)NIBBLY_SITE_DOMAIN);
        if ($domain !== '' && !in_array($domain, ['0.0.0.0', '*', '_'], true)) {
            $origin = nibblySiteUrlOrigin($scheme . '://' . $domain);
            if ($origin !== '') return $origin;
        }
    }

    $serverName = trim((string)($_SERVER['SERVER_NAME'] ?? ''));
    if ($serverName !== '' && !in_array($serverName, ['0.0.0.0', '*', '_'], true)
        && preg_match('/^(?:\[[0-9a-f:.]+\]|[a-z0-9.-]+)(?::[0-9]{1,5})?$/i', $serverName)) {
        $hasPort = str_starts_with($serverName, '[')
            ? preg_match('/\]:\d+$/', $serverName) === 1
            : str_contains($serverName, ':');
        $hostPort = $serverName;
        if (!$hasPort) {
            $portRaw = $_SERVER['SERVER_PORT'] ?? '';
            if (is_scalar($portRaw) && preg_match('/^[0-9]{1,5}$/', (string)$portRaw)) {
                $port = (int)$portRaw;
                if ($port > 0 && $port <= 65535 && !(($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443))) {
                    $hostPort .= ':' . $port;
                }
            }
        }
        $origin = nibblySiteUrlOrigin($scheme . '://' . $hostPort);
        if ($origin !== '') return $origin;
    }

    return '';
}

function nibblySeoPageUrl(string $lang, string $slug): string {
    $base = nibblySeoBaseUrl();
    $path = nibblyPageUrlPath($lang, $slug);
    if ($path !== '/') {
        $path = rtrim($path, '/') . '/';
    }
    return $base . $path;
}

function nibblySeoCurrentUrl(): string {
    $base = nibblySeoBaseUrl();
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    return $base . $path;
}

function nibblySeoLoadPageData(?string $contentPage): array {
    if (!$contentPage || !nibblyPageIsValidContentKey($contentPage)) {
        return [];
    }
    $path = nibblySeoRoot() . '/content/pages/' . $contentPage . '.json';
    if (!is_file($path)) return [];
    $data = json_decode((string)file_get_contents($path), true);
    return is_array($data) ? $data : [];
}

function nibblySeoTextFromHtml(string $html): string {
    return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')));
}

/** Try explicit and site-wide choices first, then walk the content only if needed. */
function nibblySeoImageCandidates(array $data): Generator {
    foreach (['src','image'] as $key) {
        if (is_string($data[$key] ?? null) && $data[$key] !== '') yield $data[$key];
    }
    foreach ($data as $child) {
        if (is_array($child)) yield from nibblySeoImageCandidates($child);
    }
}

function nibblySeoFirstImage(array $data): string {
    foreach (nibblySeoImageCandidates($data) as $candidate) {
        if (nibblySeoIsSupportedOgImage($candidate)) return $candidate;
    }
    return '';
}

function nibblySeoIsSupportedOgImage(string $path): bool {
    $path = nibblySeoNormalizeAssetPath($path);
    if ($path === '' || str_starts_with($path, '//') || preg_match('/[\x00-\x1f]/', $path)) return false;
    $clean = rawurldecode(preg_split('/[?#]/', $path, 2)[0]);
    $local = str_starts_with($clean, '/assets/images/');
    if ($local && (str_contains($clean, '..') || preg_match('~[\\\\:\x00-\x1f]~', $clean))) return false;
    if (!$local && str_contains($clean, ':') && !preg_match('~^https?://~i', $clean)) return false;
    $ext = strtolower(pathinfo($clean, PATHINFO_EXTENSION));
    return in_array($ext, ['jpg', 'jpeg', 'png'], true) || ($local && nibblyMediaOgSourceType($clean) !== null);
}

function nibblySeoNormalizeAssetPath(string $path): string {
    $path = trim($path);
    if (str_starts_with($path, '../assets/images/')) {
        return '/assets/images/' . substr($path, strlen('../assets/images/'));
    }
    if (str_starts_with($path, 'assets/images/')) {
        return '/' . $path;
    }
    return $path;
}

function nibblySeoAbsoluteAssetUrl(string $path): string {
    $path = nibblySeoNormalizeAssetPath($path);
    if ($path === '') return '';
    if (preg_match('#^https?://#i', $path)) return $path;
    return rtrim(nibblySeoBaseUrl(), '/') . '/' . ltrim($path, '/');
}

function nibblySeoLocalAssetPath(string $path): string {
    $path = nibblySeoNormalizeAssetPath($path);
    if (!str_starts_with($path, '/assets/images/')) return '';
    $relative = substr($path, strlen('/assets/images/'));
    if ($relative === '' || str_contains($relative, '..') || str_contains($relative, "\0")) return '';
    return nibblySeoRoot() . '/assets/images/' . $relative;
}

function nibblySeoOgImageMeta(string $path, string $alt = '', bool $healthOnly = false): array {
    $empty = ['url' => '', 'width' => null, 'height' => null, 'alt' => ''];
    if (!nibblySeoIsSupportedOgImage($path)) return $empty;
    $path = nibblySeoNormalizeAssetPath($path);
    $local = nibblySeoLocalAssetPath(rawurldecode(preg_split('/[?#]/', $path, 2)[0]));
    $width = $height = null;
    if ($local !== '') {
        if (!is_file($local) || is_link($local)) return $empty;
        $size = @getimagesize($local);
        if (!$size) return $empty;
        [$width, $height] = $size;
        $sourceType = nibblyMediaOgSourceType($local);
        if ($sourceType !== null) {
            if ($size[2] !== $sourceType) return $empty;
            // A dashboard listing can evaluate hundreds of records in one request.
            if (!$healthOnly) {
                $relative = substr($local, strlen(nibblySeoRoot() . '/assets/images/'));
                try {
                    $jpeg = nibblyMediaOgJpeg($relative);
                } catch (Throwable $e) {
                    return $empty;
                }
                if (!$jpeg) return $empty;
                $path = $jpeg['path'];
                $width = $jpeg['width'];
                $height = $jpeg['height'];
            }
        } elseif (!in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
            return $empty;
        }
    }
    return [
        'url' => nibblySeoAbsoluteAssetUrl($path), 'width' => $width, 'height' => $height,
        'alt' => nibblySeoTextFromHtml($alt),
    ];
}

function nibblySeoSharingImage(array $data, string $preferred, string $default, string $title, bool $healthOnly): array {
    $seen = [];
    foreach ([[$preferred, $default], nibblySeoImageCandidates($data)] as $candidates) {
        foreach ($candidates as $path) {
            if ($path === '' || isset($seen[$path])) continue;
            $seen[$path] = true;
            $meta = nibblySeoOgImageMeta($path, $title, $healthOnly);
            if ($meta['url'] !== '') return $meta;
        }
    }
    return nibblySeoOgImageMeta('');
}

/** Site-wide search engine block (staging): one switch for robots.txt, meta robots, X-Robots-Tag and sitemap. */
function nibblySeoSiteBlocked(): bool {
    return !empty(nibblySeoSettings()['seo']['noindexSite']);
}

function nibblySeoRobots(array $seo, array $visibility = []): string {
    if (($visibility['status'] ?? 'public') === 'private' || nibblySeoSiteBlocked()) {
        return 'noindex, nofollow';
    }
    $robots = trim((string)($seo['robots'] ?? ''));
    return $robots !== '' ? $robots : 'index, follow';
}

function nibblySeoContext(array $args): array {
    $contentPage = $args['contentPage'] ?? null;
    $data = $args['data'] ?? nibblySeoLoadPageData($contentPage);
    $seo = is_array($data['seo'] ?? null) ? $data['seo'] : [];
    $visibility = is_array($data['visibility'] ?? null) ? $data['visibility'] : [];
    $lang = $args['currentLang'] ?? ($data['lang'] ?? (defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en'));
    $slug = $args['currentPage'] ?? '';
    if ($slug === '' && $contentPage) {
        $page = nibblyPageParseContentKey((string)$contentPage);
        if ($page !== null) $slug = $page['path'];
    }
    $title = trim((string)($seo['title'] ?? '')) ?: trim((string)($args['pageTitle'] ?? ($data['title'] ?? '')));
    // The page description may carry inline markup (cards render it); meta tags get the plain text
    $description = nibblySeoTextFromHtml(trim((string)($seo['description'] ?? '')) ?: trim((string)($args['pageDescription'] ?? ($data['description'] ?? ''))));
    $canonical = trim((string)($seo['canonical'] ?? ''));
    if ($canonical === '' && $slug !== '') {
        $canonical = nibblySeoPageUrl((string)$lang, (string)$slug);
    }
    $ogTitle = trim((string)($seo['ogTitle'] ?? '')) ?: $title;
    $ogDescription = trim((string)($seo['ogDescription'] ?? '')) ?: $description;
    $settings = nibblySeoSettings();
    $defaultOgImage = trim((string)($settings['seo']['defaultOgImage'] ?? ''));
    $ogImageMeta = nibblySeoSharingImage($data, trim((string)($seo['ogImage'] ?? '')),
        $defaultOgImage, $ogTitle, !empty($args['healthOnly']));

    return [
        'title' => $title,
        'description' => $description,
        'robots' => nibblySeoRobots($seo, $visibility),
        'canonical' => $canonical,
        'ogTitle' => $ogTitle,
        'ogDescription' => $ogDescription,
        'ogImage' => $ogImageMeta['url'],
        'ogImageWidth' => $ogImageMeta['width'],
        'ogImageHeight' => $ogImageMeta['height'],
        'ogImageAlt' => $ogImageMeta['alt'],
        'lang' => $lang,
        'slug' => $slug,
        'data' => $data,
        'seo' => $seo,
    ];
}

function nibblySeoPageHasH1(array $data): bool {
    foreach (($data['sections'] ?? []) as $section) {
        if (!is_array($section) || !empty($section['hidden'])) continue;
        if (($section['type'] ?? '') === 'heading' && ($section['level'] ?? '') === 'h1' && trim((string)($section['text'] ?? '')) !== '') return true;
        if (($section['type'] ?? '') === 'text' && ($section['titleTag'] ?? '') === 'h1' && trim((string)($section['title'] ?? '')) !== '') return true;
    }
    return false;
}

function nibblySeoMissingImageAlts(array $data): int {
    $missing = 0;
    $walk = function ($value) use (&$walk, &$missing) {
        if (!is_array($value)) return;
        if (!empty($value['src']) && is_string($value['src']) && trim((string)($value['alt'] ?? '')) === '') $missing++;
        if (!empty($value['image']) && is_string($value['image']) && array_key_exists('alt', $value) && trim((string)$value['alt']) === '') $missing++;
        foreach ($value as $child) {
            if (is_array($child)) $walk($child);
        }
    };
    $walk($data);
    return $missing;
}

/** News titles are rendered as H1 by the article template, outside the editable sections. */
function nibblySeoNewsContext(array $post, bool $healthOnly = false): array {
    require_once __DIR__ . '/news-helper.php';
    $post['description'] = $post['excerpt'] ?? '';
    $post['seo'] = (is_array($post['seo'] ?? null) ? $post['seo'] : []) + [
        'canonical' => rtrim(nibblySeoBaseUrl(), '/') . nibblyNewsUrl($post),
        'ogImage' => $post['image'] ?? '',
    ];
    $context = nibblySeoContext([
        'healthOnly' => $healthOnly,
        'currentLang' => $post['lang'] ?? (defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en'),
        'currentPage' => $post['slug'] ?? '',
        'pageTitle' => $post['title'] ?? '',
        'pageDescription' => $post['description'],
        'data' => $post,
    ]);
    $context['hasH1'] = trim((string)($post['title'] ?? '')) !== '' || nibblySeoPageHasH1($post);
    return $context;
}

function nibblySeoHealth(array $context): array {
    $score = 100;
    $issues = [];
    $warn = function (string $message, int $points) use (&$score, &$issues) {
        $score -= $points;
        $issues[] = $message;
    };

    $titleLen = mb_strlen($context['title'] ?? '', 'UTF-8');
    if ($titleLen < 20) $warn(t('seo.title_short'), 18);
    if ($titleLen > 70) $warn(t('seo.title_long'), 10);

    $descLen = mb_strlen($context['description'] ?? '', 'UTF-8');
    if ($descLen < 70) $warn(t('seo.description_short'), 18);
    if ($descLen > 170) $warn(t('seo.description_long'), 8);

    if (empty($context['canonical'])) $warn(t('seo.canonical_missing'), 12);
    if (stripos($context['robots'] ?? '', 'noindex') !== false) $warn(t('seo.noindex'), 20);
    if (!empty($context['data']['sections']) && !($context['hasH1'] ?? nibblySeoPageHasH1($context['data'] ?? []))) {
        $warn(t('seo.h1_missing'), 14);
    }
    if (empty($context['ogImage'])) $warn(t('seo.image_missing'), 8);
    $missingAlts = nibblySeoMissingImageAlts($context['data'] ?? []);
    if ($missingAlts > 0) $warn(t('seo.alt_missing', ['count' => $missingAlts]), min(14, $missingAlts * 4));

    $score = max(0, min(100, $score));
    $status = $score >= 85 ? 'green' : ($score >= 60 ? 'yellow' : 'red');
    return [
        'status' => $status,
        'score' => $score,
        'label' => t('seo.' . $status),
        'issues' => $issues ?: [t('seo.no_issues')],
    ];
}

function nibblySeoJsonLd(array $context, array $langLinks = []): array {
    $settings = nibblySeoSettings();
    $siteName = $settings['branding']['name'] ?? (defined('SITE_NAME') ? SITE_NAME : 'Website');
    $base = nibblySeoBaseUrl();
    $canonical = $context['canonical'] ?: nibblySeoCurrentUrl();
    $graph = [
        [
            '@type' => 'WebSite',
            '@id' => $base . '/#website',
            'url' => $base . '/',
            'name' => $siteName,
        ],
        [
            '@type' => 'WebPage',
            '@id' => $canonical . '#webpage',
            'url' => $canonical,
            'name' => $context['title'],
            'description' => $context['description'],
            'inLanguage' => $context['lang'],
            'isPartOf' => ['@id' => $base . '/#website'],
        ],
    ];
    if (!empty($context['seo']['answerSummary'])) {
        $graph[1]['abstract'] = nibblySeoTextFromHtml((string)$context['seo']['answerSummary']);
    }

    if (!empty($settings['seo']['organizationName'])) {
        $graph[] = [
            '@type' => 'Organization',
            '@id' => $base . '/#organization',
            'name' => $settings['seo']['organizationName'],
            'url' => $base . '/',
            'logo' => nibblySeoAbsoluteAssetUrl((string)($settings['branding']['logo'] ?? $settings['favicon'] ?? '')),
        ];
    }

    if (!empty($context['data']['breadcrumb']) && is_array($context['data']['breadcrumb'])) {
        $items = [];
        $pos = 1;
        foreach ($context['data']['breadcrumb'] as $crumb) {
            if (!is_array($crumb) || empty($crumb['label'])) continue;
            $items[] = [
                '@type' => 'ListItem',
                'position' => $pos++,
                'name' => (string)$crumb['label'],
                'item' => !empty($crumb['href']) ? nibblySeoAbsoluteAssetUrl((string)$crumb['href']) : $canonical,
            ];
        }
        if ($items) {
            $graph[] = ['@type' => 'BreadcrumbList', 'itemListElement' => $items];
        }
    }

    if (!empty($context['data']['faq']['entries']) && is_array($context['data']['faq']['entries'])) {
        $faqItems = [];
        foreach ($context['data']['faq']['entries'] as $entry) {
            if (!is_array($entry) || !empty($entry['hidden']) || empty($entry['question']) || empty($entry['answer'])) continue;
            $faqItems[] = [
                '@type' => 'Question',
                'name' => nibblySeoTextFromHtml((string)$entry['question']),
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => nibblySeoTextFromHtml((string)$entry['answer'])],
            ];
        }
        if ($faqItems) $graph[] = ['@type' => 'FAQPage', 'mainEntity' => $faqItems];
    }

    return ['@context' => 'https://schema.org', '@graph' => $graph];
}

function nibblySeoRenderablePages(): array {
    if (nibblySeoSiteBlocked()) return [];
    $pages = [];
    $defaultLang = defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en';
    foreach (glob(nibblySeoRoot() . '/content/pages/[a-z][a-z]_*.json') ?: [] as $file) {
        $name = basename($file, '.json');
        $page = nibblyPageParseContentKey($name);
        if ($page === null) continue;
        $data = json_decode((string)file_get_contents($file), true);
        if (!is_array($data)) continue;
        $visibility = is_array($data['visibility'] ?? null) ? $data['visibility'] : [];
        $seo = is_array($data['seo'] ?? null) ? $data['seo'] : [];
        if (($data['published'] ?? true) === false || ($visibility['status'] ?? 'public') === 'private') continue;
        if (($seo['sitemap'] ?? true) === false) continue;
        if (stripos(nibblySeoRobots($seo, $visibility), 'noindex') !== false) continue;
        $lang = $page['lang'];
        $slug = $page['path'];
        $pages[] = [
            'lang' => $lang,
            'slug' => $slug,
            'url' => nibblySeoPageUrl($lang, $slug),
            'lastmod' => $data['lastModified'] ?? date('c', filemtime($file)),
            'priority' => $seo['priority'] ?? ($slug === 'home' && $lang === $defaultLang ? '1.0' : '0.6'),
            'changefreq' => $seo['changefreq'] ?? 'monthly',
        ];
    }
    // News posts at their configured URL (news.urlPattern), plus one entry per category archive
    require_once __DIR__ . '/news-helper.php';
    $newsLanguages = [];
    $newsIndex = nibblyNewsPostMetaIndex();
    foreach ($newsIndex as $post) {
        if (!nibblyNewsInSitemap($post)) continue;
        $slug = trim((string)($post['slug'] ?? ''));
        if ($slug === '') continue;
        $lang = trim((string)($post['lang'] ?? $defaultLang));
        $newsLanguages[$lang] = true;
        $pages[] = [
            'lang' => $lang,
            'slug' => ltrim(nibblyNewsUrl($post, $lang), '/'),
            'url' => rtrim(nibblySeoBaseUrl(), '/') . nibblyNewsUrl($post, $lang),
            'lastmod' => $post['lastModified'] ?? ($post['date'] ?? date('c', filemtime(nibblySeoRoot() . '/content/news/' . $post['_file']))),
            'priority' => '0.5',
            'changefreq' => 'monthly',
        ];
    }
    if (nibblyNewsSettings()['archive']['base'] !== '') {
        foreach (array_keys($newsLanguages) as $lang) {
            foreach (nibblyNewsCategories() as $category) {
                $used = array_filter($newsIndex, static fn($post) => nibblyNewsInSitemap($post) && ($post['lang'] ?? $defaultLang) === $lang && nibblyNewsPostMatchesFilters($post, ['category' => $category['slug']]));
                if (!$used) continue;
                $pages[] = ['lang' => $lang, 'slug' => ltrim(nibblyNewsArchiveUrl('category', $category['slug'], $lang), '/'),
                    'url' => rtrim(nibblySeoBaseUrl(), '/') . nibblyNewsArchiveUrl('category', $category['slug'], $lang),
                    'lastmod' => date('c'), 'priority' => '0.4', 'changefreq' => 'weekly'];
            }
        }
    }
    // Event and person pages in every site language (their texts fall back to the primary language)
    $languages = array_keys(is_array($GLOBALS['SITE_LANGUAGES'] ?? null) && $GLOBALS['SITE_LANGUAGES'] ? $GLOBALS['SITE_LANGUAGES'] : [$defaultLang => '']);
    $events = json_decode((string)@file_get_contents(nibblySeoRoot() . '/content/events.json'), true);
    foreach (is_array($events['events'] ?? null) ? $events['events'] : [] as $event) {
        $id = (string)($event['id'] ?? '');
        if (!is_array($event) || !empty($event['hidden']) || !preg_match('/^[a-z0-9-]+$/', $id)) continue;
        foreach ($languages as $lang) {
            $pages[] = ['lang' => $lang, 'slug' => 'events/' . $id, 'url' => rtrim(nibblySeoBaseUrl(), '/') . '/' . ($lang === $defaultLang ? '' : $lang . '/') . 'events/' . $id,
                'lastmod' => $events['lastModified'] ?? date('c'), 'priority' => '0.4', 'changefreq' => 'monthly'];
        }
    }
    require_once __DIR__ . '/people.php';
    foreach (nibblyPeople() as $person) {
        foreach ($languages as $lang) {
            $pages[] = ['lang' => $lang, 'slug' => 'people/' . nibblyPersonSlug($person), 'url' => rtrim(nibblySeoBaseUrl(), '/') . '/' . nibblyPersonPath($person, $lang),
                'lastmod' => $person['updatedAt'] ?? date('c'), 'priority' => '0.4', 'changefreq' => 'monthly'];
        }
    }
    return $pages;
}

function nibblySeoServeSitemap(): void {
    header('Content-Type: application/xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach (nibblySeoRenderablePages() as $page) {
        echo "  <url>\n";
        echo '    <loc>' . htmlspecialchars($page['url'], ENT_XML1, 'UTF-8') . "</loc>\n";
        echo '    <lastmod>' . htmlspecialchars(date('c', strtotime((string)$page['lastmod']) ?: time()), ENT_XML1, 'UTF-8') . "</lastmod>\n";
        echo '    <changefreq>' . htmlspecialchars((string)$page['changefreq'], ENT_XML1, 'UTF-8') . "</changefreq>\n";
        echo '    <priority>' . htmlspecialchars((string)$page['priority'], ENT_XML1, 'UTF-8') . "</priority>\n";
        echo "  </url>\n";
    }
    echo '</urlset>';
    exit;
}

function nibblySeoServeRobots(): void {
    header('Content-Type: text/plain; charset=utf-8');
    $settings = nibblySeoSettings();
    $disallowAll = !empty($settings['seo']['noindexSite']);
    echo "User-agent: *\n";
    if ($disallowAll) {
        echo "Disallow: /\n";
    } else {
        echo "Disallow: /admin/\nDisallow: /api/\nDisallow: /content/\nDisallow: /backups/\n";
    }
    $base = nibblySeoBaseUrl();
    // A blocked site has an empty sitemap; do not advertise it.
    if ($base !== '' && !$disallowAll) echo "\nSitemap: " . $base . "/sitemap.xml\n";
    exit;
}
