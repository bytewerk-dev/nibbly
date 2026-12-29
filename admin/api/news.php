<?php
if (!defined('NIBBLY_ADMIN_DIR')) { http_response_code(404); exit; }

require_once dirname(__DIR__, 2) . '/includes/news-helper.php';
require_once dirname(__DIR__, 2) . '/includes/search-helper.php';

// The search index follows every change of a post (the response is sent first; the rebuild runs at shutdown)
if (in_array($action, ['save-news', 'toggle-news-status', 'trash-news', 'restore-news', 'delete-news-permanent', 'save-news-categories'], true)) {
    register_shutdown_function(static function (): void { nibblySearchIndexRebuild(); });
}

// Language default, slug lists and public URL as the dashboard expects them
function nibblyNewsApiNormalize(array $post): array {
    if (empty($post['lang'])) {
        $post['lang'] = defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en';
    }
    $post['categories'] = nibblyNewsSlugList($post['categories'] ?? []);
    $post['tags'] = nibblyNewsSlugList($post['tags'] ?? []);
    $post['flags'] = nibblyNewsSlugList($post['flags'] ?? []);
    $post['url'] = nibblyNewsUrl($post);
    return $post;
}

// Post backups: like page backups (pages.php) a copy of the previous state lands in BACKUP_PATH before
// every write, named news__{id}_{Y-m-d}_{His}_{6 hex}.json; the newest MAX_BACKUPS per post are kept.
function nibblyNewsBackupPattern(): string {
    return '/^news__([a-z0-9]+(?:-[a-z0-9]+)*)_(\d{4}-\d{2}-\d{2})_(\d{6})_[a-f0-9]{6}\.json$/D';
}

function nibblyNewsBackupCreate(string $filepath, string $postId): bool {
    if (!is_file($filepath)) return true;
    if (!is_dir(BACKUP_PATH) && !@mkdir(BACKUP_PATH, 0755, true) && !is_dir(BACKUP_PATH)) {
        return false;
    }
    $backupPath = BACKUP_PATH . 'news__' . $postId . '_' . date('Y-m-d_His') . '_' . bin2hex(random_bytes(3)) . '.json';
    if (!@copy($filepath, $backupPath)) {
        return false;
    }
    $backups = glob(BACKUP_PATH . 'news__' . $postId . '_*.json') ?: [];
    usort($backups, static fn($a, $b) => filemtime($b) <=> filemtime($a));
    while (count($backups) > MAX_BACKUPS) {
        @unlink(array_pop($backups));
    }
    return true;
}

// List row for the dashboard: what the table, filters and language columns need, excerpt shortened
function nibblyNewsApiListItem(array $post): array {
    $excerpt = trim(preg_replace('/\s+/u', ' ', strip_tags((string)($post['excerpt'] ?? ''))) ?? '');
    if (mb_strlen($excerpt) > 160) {
        $excerpt = rtrim(mb_substr($excerpt, 0, 159)) . '…';
    }
    $item = [];
    foreach (['id', 'slug', 'lang', 'title', 'subtitle', 'date', 'publishTime', 'author', 'image', 'categories', 'tags', 'flags', 'url', 'wpId', 'lastModified'] as $key) {
        if (array_key_exists($key, $post)) $item[$key] = $post[$key];
    }
    $item['excerpt'] = $excerpt;
    $item['hidden'] = !empty($post['hidden']);
    $release = nibblyNewsPublicationTime(substr((string)($post['date'] ?? ''), 0, 10), (string)($post['publishTime'] ?? ''));
    if ($release && $release->getTimestamp() > time()) {
        $item['scheduledAt'] = $release->getTimestamp();
    }
    return $item;
}

// Authenticated dispatcher supplies shared helpers and request context.
switch ($action) {
    // URL pattern, archive paths, categories and tag names for the editor and the settings panel
    case 'load-news-config':
        jsonResponse(true, [
            'settings' => nibblyNewsSettings(true),
            'defaults' => nibblyNewsSettingsDefaults(),
            'categories' => nibblyNewsCategories(true),
            'tagNames' => nibblyNewsTagNames(true),
            'tagCounts' => nibblyNewsTagCounts(),
            'reservedSlugs' => array_keys(nibblyNewsAliases()),
        ]);
        break;

    case 'save-news-categories':
        if (!isAdmin()) {
            jsonResponse(false, null, 'Forbidden');
        }
        if (!validateCsrfToken()) {
            jsonResponse(false, null, 'Invalid CSRF token');
        }
        $rows = json_decode((string)($_POST['categories'] ?? ''), true);
        if (!is_array($rows)) {
            jsonResponse(false, null, 'Invalid JSON format');
        }
        $saved = nibblyNewsSaveCategories($rows);
        if ($saved === false) {
            jsonResponse(false, null, 'Error saving categories');
        }
        jsonResponse(true, $saved, 'Categories saved');
        break;

    // The list carries metadata and a compact SEO assessment only (no content, gallery or raw SEO): with hundreds of posts the full records
    // run to several megabytes. The editor loads one post with load-news-post.
    case 'load-news':
        $filterLang = $_GET['lang'] ?? '';

        // The post index carries every field of a list item (includes/news-helper.php)
        $posts = [];
        foreach (nibblyNewsPostMetaIndex() as $post) {
            $postFile = $post['_file'];
            unset($post['_file']);
            $post = nibblyNewsApiNormalize($post);

            // Filter by language if requested
            if ($filterLang && $post['lang'] !== $filterLang) continue;

            $item = nibblyNewsApiListItem($post);
            // Older imports may have an editorial ID distinct from their storage filename.
            if (($item['id'] ?? '') !== basename($postFile, '.json')) {
                $item['duplicateSource'] = basename($postFile, '.json');
            }
            // Inspect the full article for image alternatives; keep its content out of the list response.
            $fullPost = nibblyNewsLoadPostFile($postFile) ?? $post;
            $item['seoHealth'] = nibblySeoHealth(nibblySeoNewsContext($fullPost, true));
            $posts[] = $item;
        }

        // Sort by date descending
        usort($posts, 'nibblyNewsNewestFirst');

        jsonResponse(true, $posts);
        break;

    // Content search of the post list (dashboard, scope "content"): ids of the posts whose title, subtitle,
    // excerpt, blocks, gallery captions, photo credit or tags contain ?q= (folded, see nibblySearchContains())
    case 'list-news-matches':
        $query = trim((string)($_GET['q'] ?? ''));
        $matches = [];
        if ($query !== '') {
            foreach (glob(dirname(CONTENT_PATH) . '/news/*.json') ?: [] as $file) {
                $post = json_decode((string)file_get_contents($file), true);
                if (!is_array($post)) continue;
                $parts = [(string)($post['title'] ?? ''), (string)($post['subtitle'] ?? ''), (string)($post['excerpt'] ?? ''), (string)($post['photoCredit'] ?? ''), (string)($post['author'] ?? '')];
                $parts[] = is_string($post['content'] ?? null) ? $post['content'] : nibblySearchPageText(array_intersect_key($post, array_flip(['sections', 'aside', 'gallery'])));
                $parts[] = implode(' ', array_map('strval', is_array($post['tags'] ?? null) ? $post['tags'] : []));
                if (nibblySearchContains(implode(' ', $parts), $query)) $matches[] = (string)($post['id'] ?? basename($file, '.json'));
            }
        }
        jsonResponse(true, $matches);
        break;

    // One complete post for the editor (also the source of a translation or copy)
    case 'load-news-post':
        $postId = $_GET['id'] ?? '';
        if (!is_string($postId) || !preg_match('/^[a-z0-9][a-z0-9-]*$/D', $postId)) {
            jsonResponse(false, null, 'Invalid post ID');
        }
        $filepath = dirname(CONTENT_PATH) . '/news/' . $postId . '.json';
        $post = is_file($filepath) ? json_decode((string)file_get_contents($filepath), true) : null;
        if (!is_array($post)) {
            http_response_code(404);
            jsonResponse(false, null, 'Post not found');
        }
        $GLOBALS['nibblyRevisionPath'] = $filepath;
        $out = nibblyNewsApiNormalize($post);
        if (empty($out['lastModified'])) $out['lastModified'] = date('c', filemtime($filepath));
        $out['revision'] = nibblyJsonRevision($filepath);
        jsonResponse(true, $out);
        break;

    case 'duplicate-news':
        $sourceId = $_POST['source'] ?? '';
        if (!is_string($sourceId) || !preg_match('/^[a-z0-9][a-z0-9-]*$/D', $sourceId)) {
            jsonResponse(false, null, 'Invalid post ID');
        }
        $newsDir = dirname(CONTENT_PATH) . '/news/';
        // The same lock as save-news uses for a new slug, also across different publication dates.
        $lock = nibblyJsonLock($newsDir . '.slug-changes');
        if (!$lock) {
            http_response_code(503);
            jsonResponse(false, null, 'Storage unavailable');
        }
        try {
            $copy = nibblyNewsLoadPostFile($sourceId . '.json');
            if (!$copy) {
                http_response_code(404);
                jsonResponse(false, null, 'Post not found');
            }
            $defaultLang = defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en';
            $lang = $copy['lang'] ?? '';
            if (!is_string($lang) || !preg_match('/^[a-z]{2}$/D', $lang)) $lang = $defaultLang;
            $langSuffix = $lang === $defaultLang ? '' : '-' . $lang;
            $date = (new DateTimeImmutable('now', nibblyNewsTimezone()))->format('Y-m-d');
            $base = nibblyNewsSlugify((string)(($copy['slug'] ?? '') ?: $sourceId));
            $base = rtrim(substr($base ?: $sourceId, 0, 200), '-') . '-copy';
            $reserved = array_fill_keys(array_column(nibblyNewsPostMetaIndex(true), 'slug'), true) + nibblyNewsAliases();
            for ($n = 1; ; $n++) {
                $slug = $n === 1 ? $base : $base . '-' . $n;
                $id = $date . '-' . $slug . $langSuffix;
                if (!isset($reserved[$slug]) && !file_exists($newsDir . $id . '.json')) break;
            }

            // Preserve the complete editorial record, including legacy content and custom fields.
            // Import identities, the source permalink and publication state belong to the original.
            if (isset($copy['wpId'], $copy['source']['id']) && is_array($copy['source'])) unset($copy['source']);
            unset($copy['_file'], $copy['wpId'], $copy['migration'], $copy['url'], $copy['revision'],
                  $copy['published'], $copy['status']);
            if (is_array($copy['seo'] ?? null)) unset($copy['seo']['canonical']);
            $copy['id'] = $id;
            $copy['slug'] = $slug;
            $copy['lang'] = $lang;
            $copy['title'] = t('news.copy_title', ['title' => (string)($copy['title'] ?? '')]);
            $copy['hidden'] = true;
            // Keep the unique copy address until the editor changes the draft title.
            $copy['slugFollowsTitle'] = true;
            $copy['date'] = $date;
            $copy['publishTime'] = '';
            $copy['lastModified'] = date('c');
            $saved = nibblyJsonAtomicWrite($newsDir . $id . '.json', nibblyNewsPrepareSiteSave($copy, null));
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        if (!$saved) jsonResponse(false, null, 'Error saving');
        jsonResponse(true, ['id' => $id, 'slug' => $slug], t('toast.news_duplicated'));
        break;

    case 'save-news':
        if (!validateCsrfToken()) {
            jsonResponse(false, null, 'Invalid CSRF token');
        }

        $postJson = $_POST['post'] ?? '';
        $post = json_decode($postJson, true);
        if (!is_array($post)) {
            jsonResponse(false, null, 'Invalid JSON format');
        }

        $oldId = $post['id'] ?? '';
        if (!is_string($oldId) || ($oldId !== '' && !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $oldId))) {
            jsonResponse(false, null, 'Invalid news ID');
        }

        // A visual-editor settings change shares the normal rename, backup and revision transaction.
        $settingsPatch = null;
        if (isset($_POST['settingsPatch'])) {
            $settingsPatch = json_decode((string)$_POST['settingsPatch'], true);
            $fields = $settingsPatch['news'] ?? null;
            if ($oldId === '' || !is_array($fields) || !$fields || !is_array($settingsPatch['metadata'] ?? [])) {
                jsonResponse(false, null, 'Invalid settings patch');
            }
            if (empty($_POST['revision'])) { http_response_code(428); jsonResponse(false, null, t('conflict.reload_required')); }
            foreach ($fields as $field => $value) {
                $valid = match ($field) {
                    'slug', 'date', 'publishTime', 'author' => is_string($value),
                    'categories', 'tags', 'flags' => is_array($value) && array_is_list($value) && count(array_filter($value, 'is_string')) === count($value),
                    'hidden' => is_bool($value),
                    default => false,
                };
                if (!$valid) jsonResponse(false, null, 'Invalid news setting');
            }
            $original = nibblyNewsLoadPostFile($oldId . '.json');
            if (!$original) { http_response_code(409); jsonResponse(false, null, t('conflict.changed')); }
            $post = array_replace(['date' => ''], $original, $fields);
        }

        $title = trim((string)($post['title'] ?? ''));
        $date = trim((string)($post['date'] ?? ''));
        if ($title === '' || ($date === '' && $oldId === '')) {
            jsonResponse(false, null, 'Date and title are required');
        }

        // Generate slug from title if not provided
        $slug = trim((string)($post['slug'] ?? ''));
        if ($slug === '') {
            $slug = rtrim(substr(nibblyNewsSlugify($title), 0, 180), '-');
        }
        // Validate slug
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
            jsonResponse(false, null, 'Invalid slug format');
        }

        // Validate date format when non-empty
        $publishTime = $post['publishTime'] ?? '';
        if (!is_string($publishTime) || ($date === '' && $publishTime !== '')
            || ($date !== '' && !nibblyNewsPublicationTime($date, $publishTime))) {
            jsonResponse(false, null, t('news.invalid_schedule'));
        }

        // Validate language
        $lang = trim((string)($post['lang'] ?? ''));
        if ($lang === '' || !preg_match('/^[a-z]{2}$/', $lang)) {
            $lang = defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en';
        }

        $defaultLang = defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en';
        if ($date === '') {
            $postId = $oldId;
        } else {
            $postId = $date . '-' . $slug;
            if ($lang !== $defaultLang) {
                $postId .= '-' . $lang;
            }
        }

        if ($settingsPatch !== null && $date === ($original['date'] ?? '') && $slug === ($original['slug'] ?? '')) {
            $postId = $oldId;
        }
        $newsDir = dirname(CONTENT_PATH) . '/news/';
        if (!is_dir($newsDir)) {
            mkdir($newsDir, 0755, true);
        }
        $existingPath = $oldId !== '' ? ($newsDir . $oldId . '.json') : '';
        $filepath = $newsDir . $postId . '.json';

        $lockPaths = array_values(array_unique(array_filter([$existingPath, $filepath])));
        // Different dates can still produce the same public slug. Serialize new slug assignments.
        if ($oldId !== $postId || $date === '') $lockPaths[] = $newsDir . '.slug-changes';
        sort($lockPaths);
        $locks = [];
        $unlock = static function () use (&$locks): void {
            while ($locks) {
                $handle = array_pop($locks);
                if (is_resource($handle)) {
                    flock($handle, LOCK_UN);
                    fclose($handle);
                }
            }
        };
        register_shutdown_function($unlock);
        foreach ($lockPaths as $lockPath) {
            $handle = nibblyJsonLock($lockPath);
            if ($handle === false) {
                $unlock();
                http_response_code(503);
                jsonResponse(false, null, 'Storage unavailable');
            }
            $locks[] = $handle;
        }

        // Only an existing undated post may retain an explicitly empty date.
        $existingPost = null;
        if ($existingPath !== '' && is_file($existingPath)) {
            $existingPost = json_decode((string)file_get_contents($existingPath), true);
            if (!is_array($existingPost)) {
                $unlock();
                http_response_code(503);
                jsonResponse(false, null, 'Storage is damaged; existing data was preserved');
            }
        }
        $keepUndated = array_key_exists('date', $post) && $post['date'] === ''
            && is_array($existingPost) && trim((string)($existingPost['date'] ?? '')) === '';
        if ($date === '' && !$keepUndated) {
            $unlock();
            jsonResponse(false, null, 'Date and title are required');
        }

        if (array_key_exists('revision', $_POST)) {
            $revision = $_POST['revision'];
            if (!is_string($revision) || $revision === '') {
                $unlock();
                http_response_code(428);
                jsonResponse(false, null, t('conflict.reload_required'));
            }
            $revPath = $existingPath !== '' ? $existingPath : $filepath;
            if (!hash_equals(nibblyJsonRevision($revPath), $revision)) {
                $unlock();
                http_response_code(409);
                jsonResponse(false, ['conflict' => true], t('conflict.changed'));
            }
        }

        require_once __DIR__ . '/../../includes/element-transfer.php';
        try { nbElementValidateSave($post, $existingPost ?? [], true); }
        catch (InvalidArgumentException $e) { $unlock(); jsonResponse(false, null, $e->getMessage()); }
        if ($settingsPatch !== null && !$existingPost) {
            $unlock();
            http_response_code(409);
            jsonResponse(false, null, t('conflict.changed'));
        }
        if (!$existingPost || $slug !== ($existingPost['slug'] ?? '')) {
            if (isset(nibblyNewsAliases()[$slug])) {
                $unlock();
                jsonResponse(false, null, t('news.slug_in_use'));
            }
            foreach (nibblyNewsPostMetaIndex(true) as $row) {
                if ($row['_file'] !== $oldId . '.json' && ($row['slug'] ?? '') === $slug && ($row['lang'] ?? $defaultLang) === $lang) {
                    $unlock();
                    jsonResponse(false, null, t('news.slug_in_use'));
                }
            }
        }
        $savedTime = $post['publishTime'] ?? $existingPost['publishTime'] ?? '';
        if (!is_string($savedTime) || ($savedTime !== '' && !nibblyNewsPublicationTime($date, $savedTime))) {
            $unlock();
            jsonResponse(false, null, t('news.invalid_schedule'));
        }

        if ($oldId !== $postId && is_file($filepath)) {
            $unlock();
            jsonResponse(false, null, 'A news post with this date and slug already exists.');
        }

        if ($settingsPatch !== null) {
            // Patch the locked record. Imported HTML, blocks and site-specific fields keep their original values.
            require_once dirname(__DIR__, 2) . '/includes/page-tools.php';
            try {
                $sanitized = nibblyPageToolsMergeMetadata($existingPost, $settingsPatch['metadata'] ?? []);
                if (isset($settingsPatch['metadata']['seo'])) $sanitized = normalizePageSeo($sanitized);
            } catch (Throwable $e) { $unlock(); jsonResponse(false, null, $e->getMessage()); }
            foreach ($fields as $field => $value) {
                $sanitized[$field] = match ($field) {
                    'slug' => $slug, 'date' => $date, 'author' => trim(strip_tags($value)),
                    'categories' => nibblyNewsSlugList($value), 'flags' => nibblyNewsSlugList($value, 20),
                    'tags' => nibblyNewsRememberTagNames($value), default => $value,
                };
            }
            // Imported records may have a separate filename and editorial ID.
            if ($postId !== $oldId) $sanitized['id'] = $postId;
            $sanitized['lastModified'] = date('c');
        } else {
            // Sanitize content
            $sanitized = [
                'id' => $postId,
                'lang' => $lang,
                'title' => $title,
                'subtitle' => trim(strip_tags((string)($post['subtitle'] ?? ''))),
                'slug' => $slug,
                'date' => $date,
                'author' => trim((string)($post['author'] ?? '')),
                'excerpt' => trim((string)($post['excerpt'] ?? '')),
                'image' => trim((string)($post['image'] ?? '')),
                // Photo credit for every image of the post without a credit of its own (plain text)
                'photoCredit' => trim(strip_tags((string)($post['photoCredit'] ?? ''))),
                // Title image inside the post: column (image column), full (full width), hidden (previews only)
                'imageLayout' => in_array($post['imageLayout'] ?? '', ['full', 'hidden'], true) ? $post['imageLayout'] : 'column',
                'content' => sanitizeHtml((string)($post['content'] ?? '')),
                // Categories are slugs of content/news-categories.json; tags are free (typed names become
                // slugs, their spelling is kept in content/news-tags.json); flags filter specially configured post lists
                'categories' => nibblyNewsSlugList($post['categories'] ?? []),
                'tags' => nibblyNewsRememberTagNames($post['tags'] ?? []),
                'flags' => nibblyNewsSlugList($post['flags'] ?? [], 20),
                'hidden' => !empty($post['hidden']),
                'lastModified' => date('c'),
            ];
            // Post fields the site declares in includes/site-news.php (e.g. an issue cover)
            $sanitized += nibblyNewsSanitizeSiteFields($post);
            // "cover" was a core field up to 2.16; a site that has not declared it yet keeps what is stored
            if (is_array($existingPost) && is_array($existingPost['cover'] ?? null) && !in_array('cover', array_column(nibblyNewsPostFields(), 'key'), true)) {
                $sanitized['cover'] = $existingPost['cover'];
            }
            if (!empty($post['sidebar'])) {
                $sanitized['sidebar'] = true;
            }
            // Comments are open by default; "comments": false closes them for this post
            if (array_key_exists('comments', $post) && ($post['comments'] === false || $post['comments'] === 'false' || $post['comments'] === 0 || $post['comments'] === '0')) {
                $sanitized['comments'] = false;
            }
            // Block lists: "sections" is the body of a post built from blocks (it replaces the "content"
            // string, in its place), "aside" the sidebar below the excerpt
            if (is_array($post['sections'] ?? null)) {
                $ordered = [];
                foreach ($sanitized as $key => $value) {
                    if ($key === 'content') $ordered['sections'] = nibblyNewsSanitizeBlocks($post['sections']);
                    else $ordered[$key] = $value;
                }
                $sanitized = $ordered;
            }
            $aside = nibblyNewsSanitizeBlocks($post['aside'] ?? null);
            if ($aside) {
                $sanitized['aside'] = $aside;
            }
            // Preserve existing SEO overrides on disk; only accept explicitly allowlisted metadata keys.
            if (is_array($existingPost) && array_key_exists('seo', $existingPost) && is_array($existingPost['seo'])) {
                $sanitized['seo'] = $existingPost['seo'];
            } elseif (array_key_exists('seo', $post) && is_array($post['seo'])) {
                $sanitized['seo'] = $post['seo'];
            }
            foreach (['imageAlt', 'imageCaption', 'imageCredit'] as $field) {
                if (array_key_exists($field, $post)) $sanitized[$field] = trim(strip_tags((string)$post[$field]));
                elseif (isset($existingPost[$field])) $sanitized[$field] = $existingPost[$field];
            }
            foreach (['gallery', 'wpId', 'migration', 'published', 'status', 'source'] as $metaKey) {
                if (array_key_exists($metaKey, $post)) {
                    $sanitized[$metaKey] = $post[$metaKey];
                } elseif (is_array($existingPost) && array_key_exists($metaKey, $existingPost)) {
                    $sanitized[$metaKey] = $existingPost[$metaKey];
                }
            }
        }
        // Never re-enable automatic changes for a published post or a manually renamed draft.
        if (empty($sanitized['hidden']) || ($settingsPatch !== null && isset($fields['slug']))) {
            unset($sanitized['slugFollowsTitle']);
        } elseif ($settingsPatch === null && ($post['slugFollowsTitle'] ?? false) === true) {
            $sanitized['slugFollowsTitle'] = true;
        }
        // Older full-post clients preserve the existing time.
        if ($savedTime !== '') $sanitized['publishTime'] = $savedTime;
        else unset($sanitized['publishTime']);

        // Previous state of the post (under its old id when the id changes) → backups/
        $backupSource = $existingPath !== '' ? $existingPath : $filepath;
        $backupId = $settingsPatch !== null && $postId === $oldId ? ($sanitized['id'] ?? $postId) : $postId;
        if (!is_string($backupId) || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $backupId)) $backupId = $postId;
        if (is_file($backupSource) && !nibblyNewsBackupCreate($backupSource, $backupId)) {
            $unlock();
            jsonResponse(false, null, 'Could not create a backup before saving');
        }
        $sanitized = nibblyNewsPrepareSiteSave($sanitized, $existingPost ?: null);
        $result = nibblyJsonAtomicWrite($filepath, $sanitized);

        if ($result === false) {
            $unlock();
            jsonResponse(false, null, 'Error saving post');
        }

        if ($oldId !== '' && $oldId !== $postId && is_file($existingPath) && !@unlink($existingPath)) {
            @unlink($filepath);
            $unlock();
            jsonResponse(false, null, 'Could not move the saved post');
        }

        // A schedule change can keep the same file size and modification second.
        if ($existingPost && (($existingPost['date'] ?? '') !== $date || ($existingPost['publishTime'] ?? '') !== $savedTime
            || (bool)($existingPost['hidden'] ?? false) !== (bool)($sanitized['hidden'] ?? false) || $oldId !== $postId)) {
            @unlink($newsDir . '.index-cache.json');
            @unlink(nibblySearchIndexPath());
        }
        $savedRevision = nibblyJsonRevision($filepath);
        $GLOBALS['nibblyRevisionPath'] = $filepath;
        $unlock();

        $sanitized['url'] = nibblyNewsUrl($sanitized);
        $sanitized['revision'] = $savedRevision;
        jsonResponse(true, $sanitized, 'Post saved');
        break;

    case 'list-news-backups':
        $postId = $_GET['id'] ?? '';
        if (!is_string($postId) || !preg_match('/^[a-z0-9][a-z0-9-]*$/D', $postId)) {
            jsonResponse(false, null, 'Invalid post ID');
        }
        $list = [];
        foreach (glob(BACKUP_PATH . 'news__' . $postId . '_*.json') ?: [] as $file) {
            $name = basename($file);
            if (!preg_match(nibblyNewsBackupPattern(), $name, $m) || $m[1] !== $postId) continue;
            $list[] = [
                'filename' => $name,
                'date' => $m[2],
                'time' => substr($m[3], 0, 2) . ':' . substr($m[3], 2, 2) . ':' . substr($m[3], 4, 2),
                'timestamp' => filemtime($file),
            ];
        }
        usort($list, static fn($a, $b) => $b['timestamp'] - $a['timestamp']);
        jsonResponse(true, $list);
        break;

    case 'load-news-backup':
        $backup = $_GET['backup'] ?? '';
        if (!is_string($backup) || !preg_match(nibblyNewsBackupPattern(), $backup) || !is_file(BACKUP_PATH . $backup)) {
            jsonResponse(false, null, 'Backup not found');
        }
        $data = json_decode((string)file_get_contents(BACKUP_PATH . $backup), true);
        if (!is_array($data)) {
            jsonResponse(false, null, 'Backup is not valid JSON');
        }
        jsonResponse(true, $data);
        break;

    case 'restore-news-backup':
        $backup = $_POST['backup'] ?? '';
        if (!is_string($backup) || !preg_match(nibblyNewsBackupPattern(), $backup, $m) || !is_file(BACKUP_PATH . $backup)) {
            jsonResponse(false, null, 'Backup not found');
        }
        $postId = $m[1];
        if (isset($_POST['post_id']) && $_POST['post_id'] !== $postId) {
            http_response_code(400);
            jsonResponse(false, null, 'Backup does not belong to the requested post');
        }
        $restored = json_decode((string)file_get_contents(BACKUP_PATH . $backup), true);
        if (!is_array($restored)) {
            jsonResponse(false, null, 'Backup is not valid JSON');
        }
        $newsDir = dirname(CONTENT_PATH) . '/news/';
        $filepath = $newsDir . $postId . '.json';
        $lock = nibblyJsonLock($filepath);
        if ($lock === false) {
            http_response_code(503);
            jsonResponse(false, null, 'Storage unavailable');
        }
        $unlockRestore = static function () use ($lock): void {
            if (is_resource($lock)) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        };
        register_shutdown_function($unlockRestore);
        // the current state is saved first, so the restore itself can be undone
        if (!nibblyNewsBackupCreate($filepath, $postId)) {
            $unlockRestore();
            jsonResponse(false, null, 'Could not create a backup before saving');
        }
        $restored['id'] = $postId;
        $restored['lastModified'] = date('c');
        $restored = nibblyNewsPrepareSiteSave($restored, nibblyNewsLoadPostFile($postId . '.json'), true);
        if (!nibblyJsonAtomicWrite($filepath, $restored)) {
            $unlockRestore();
            jsonResponse(false, null, 'Error restoring');
        }
        $savedRevision = nibblyJsonRevision($filepath);
        $GLOBALS['nibblyRevisionPath'] = $filepath;
        $unlockRestore();
        register_shutdown_function(static function (): void { nibblySearchIndexRebuild(); });
        $out = nibblyNewsApiNormalize($restored);
        $out['revision'] = $savedRevision;
        jsonResponse(true, $out, 'Backup restored successfully');
        break;

    case 'delete-news-backup':
        $backup = $_POST['backup'] ?? '';
        if (!is_string($backup) || !preg_match(nibblyNewsBackupPattern(), $backup) || !is_file(BACKUP_PATH . $backup)) {
            jsonResponse(false, null, 'Backup not found');
        }
        if (!unlink(BACKUP_PATH . $backup)) {
            jsonResponse(false, null, 'Error deleting');
        }
        jsonResponse(true, null, 'Backup deleted');
        break;

    case 'toggle-news-status':
        if (!validateCsrfToken()) {
            jsonResponse(false, null, 'Invalid CSRF token');
        }

        $postId = $_POST['post_id'] ?? '';
        if (empty($postId) || !preg_match('/^[a-z0-9][a-z0-9-]*$/', $postId)) {
            jsonResponse(false, null, 'Invalid post ID');
        }

        $newsDir = dirname(CONTENT_PATH) . '/news/';
        $filepath = $newsDir . $postId . '.json';

        $lock = nibblyJsonLock($filepath);
        if ($lock === false) {
            http_response_code(503);
            jsonResponse(false, null, 'Storage unavailable');
        }
        $unlockToggle = static function () use ($lock): void {
            if (is_resource($lock)) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        };
        register_shutdown_function($unlockToggle);

        if (!is_file($filepath)) {
            $unlockToggle();
            jsonResponse(false, null, 'Post not found');
        }

        if (array_key_exists('revision', $_POST)) {
            $revision = $_POST['revision'];
            if (!is_string($revision) || $revision === '') {
                $unlockToggle();
                http_response_code(428);
                jsonResponse(false, null, t('conflict.reload_required'));
            }
            if (!hash_equals(nibblyJsonRevision($filepath), $revision)) {
                $unlockToggle();
                http_response_code(409);
                jsonResponse(false, ['conflict' => true], t('conflict.changed'));
            }
        }

        $post = json_decode((string)file_get_contents($filepath), true);
        if (!is_array($post)) {
            $unlockToggle();
            jsonResponse(false, null, 'Invalid post data');
        }

        if (!nibblyNewsBackupCreate($filepath, $postId)) {
            $unlockToggle();
            jsonResponse(false, null, 'Could not create a backup before saving');
        }

        $previous = $post;
        $post['hidden'] = !($post['hidden'] ?? false);
        if (!$post['hidden']) unset($post['slugFollowsTitle']);
        $post = nibblyNewsPrepareSiteSave($post, $previous);
        $post['lastModified'] = date('c');

        if (!nibblyJsonAtomicWrite($filepath, $post)) {
            $unlockToggle();
            jsonResponse(false, null, 'Error updating post');
        }

        $savedRevision = nibblyJsonRevision($filepath);
        $GLOBALS['nibblyRevisionPath'] = $filepath;
        $unlockToggle();

        jsonResponse(true, ['hidden' => $post['hidden'], 'revision' => $savedRevision]);
        break;

    // Trash: deleted posts move to content/news-trash/{id}_{date}_{time}.json, like pages
    case 'trash-news':
        $postId = $_POST['post_id'] ?? '';
        if (!is_string($postId) || !preg_match('/^[a-z0-9][a-z0-9-]*$/', $postId)) {
            jsonResponse(false, null, 'Invalid post ID');
        }
        $filepath = dirname(CONTENT_PATH) . '/news/' . $postId . '.json';
        $trashDir = dirname(CONTENT_PATH) . '/news-trash/';
        if (!is_file($filepath)) {
            jsonResponse(false, null, 'Post not found');
        }
        if (!is_dir($trashDir) && !@mkdir($trashDir, 0755, true)) {
            jsonResponse(false, null, 'Error moving post to trash');
        }
        $trashFile = $trashDir . $postId . '_' . date('Y-m-d_His') . '.json';
        if (!rename($filepath, $trashFile)) {
            jsonResponse(false, null, 'Error moving post to trash');
        }
        @touch($trashFile);
        jsonResponse(true, null, 'Post moved to trash');
        break;

    case 'list-news-trash':
        $items = [];
        foreach (glob(dirname(CONTENT_PATH) . '/news-trash/*.json') ?: [] as $file) {
            if (!preg_match('/^([a-z0-9][a-z0-9-]*)_\d{4}-\d{2}-\d{2}_\d{6}\.json$/', basename($file), $m)) continue;
            $post = json_decode((string)file_get_contents($file), true);
            $items[] = [
                'filename' => basename($file),
                'id' => $m[1],
                'title' => is_array($post) ? (string)($post['title'] ?? $m[1]) : $m[1],
                'lang' => is_array($post) ? (string)($post['lang'] ?? '') : '',
                'date' => is_array($post) ? (string)($post['date'] ?? '') : '',
                'deletedAt' => date('c', (int)filemtime($file)),
            ];
        }
        usort($items, fn($a, $b) => strcmp($b['deletedAt'], $a['deletedAt']));
        jsonResponse(true, $items);
        break;

    case 'restore-news':
    case 'delete-news-permanent':
        $filename = $_POST['filename'] ?? '';
        if (!is_string($filename) || !preg_match('/^([a-z0-9][a-z0-9-]*)_\d{4}-\d{2}-\d{2}_\d{6}\.json$/', $filename, $m)) {
            jsonResponse(false, null, 'Invalid file');
        }
        $trashFile = dirname(CONTENT_PATH) . '/news-trash/' . $filename;
        if (!is_file($trashFile)) {
            jsonResponse(false, null, 'Post not found in trash');
        }
        if ($action === 'delete-news-permanent') {
            if (!unlink($trashFile)) jsonResponse(false, null, 'Error deleting post');
            jsonResponse(true, null, 'Post permanently deleted');
        }
        $target = dirname(CONTENT_PATH) . '/news/' . $m[1] . '.json';
        if (is_file($target)) {
            http_response_code(409);
            jsonResponse(false, null, t('news.restore_conflict'));
        }
        if (!rename($trashFile, $target)) {
            jsonResponse(false, null, 'Error restoring post');
        }
        jsonResponse(true, ['id' => $m[1]], 'Post restored');
        break;

    case 'empty-news-trash':
        foreach (glob(dirname(CONTENT_PATH) . '/news-trash/*.json') ?: [] as $file) {
            if (!unlink($file)) jsonResponse(false, null, 'Error emptying trash');
        }
        jsonResponse(true, null, 'News trash emptied');
        break;

    // ============================================================
    // MAIL MANAGEMENT
    // ============================================================

}
