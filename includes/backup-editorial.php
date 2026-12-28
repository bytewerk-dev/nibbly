<?php
/** The installation, never a ZIP or the request, defines editorial ownership. */
require_once __DIR__ . '/restore-helper.php';
require_once __DIR__ . '/page-path.php';
require_once __DIR__ . '/media-config.php';
require_once __DIR__ . '/svg-sanitizer.php';
require_once __DIR__ . '/site-url.php';

const EDITORIAL_MANIFEST = '.nibbly-editorial.json';
const EDITORIAL_META = 'content/media-meta.json';
const EDITORIAL_SHARED = ['menus','events','people','faq','footer','sidebar','comparison',
    'news-tags','news-categories','news-aliases','page-directory-groups'];
const EDITORIAL_MEDIA = ['images'=>'image','images-originals'=>'image','images-sizes'=>'image',
    'documents'=>'document','document-previews'=>'image','audio'=>'audio','videos'=>'video'];

function backupOptions(array $input): array {
    $profile = array_key_exists('profile', $input) ? $input['profile'] : 'full';
    $media = array_key_exists('include_media', $input) ? $input['include_media'] : true;
    if (!in_array($profile, ['full','editorial'], true)
        || !in_array($media, [true,false,'true','false','1','0'], true)
        || ($profile === 'full' && array_key_exists('include_media', $input))) {
        throw new RuntimeException(t('backup.options'));
    }
    return [$profile, in_array($media, [true,'true','1'], true)];
}

function editorialParseFilename(string $name): ?array {
    if (!preg_match('/^editorial-(media|text)-(\d{4}-\d\d-\d\d)_(\d{6})-(manual|daily|weekly|monthly|yearly)-[a-f0-9]{16}\.zip$/D', $name, $m)) return null;
    return ['file'=>$name, 'profile'=>'editorial', 'include_media'=>$m[1] === 'media',
        'tier'=>$m[4], 'mtime'=>strtotime($m[2] . ' ' . $m[3])];
}

function backupPoolPath($name): ?string {
    if (!is_string($name) || basename($name) !== $name || trim($name) !== $name || is_link(rtrim(BACKUP_PATH, '/'))) return null;
    $dir = BACKUP_PATH;
    if (editorialParseFilename($name)) {
        if (is_link($dir . 'editorial')) return null;
        $dir .= 'editorial/';
    } elseif (!backupIsPoolFilename($name)) return null;
    return !is_link($dir . $name) && is_file($dir . $name) ? $dir . $name : null;
}

function editorialList(): array {
    $list = [];
    if (!is_link(rtrim(BACKUP_PATH,'/')) && !is_link(BACKUP_PATH . 'editorial')) {
        foreach (glob(BACKUP_PATH . 'editorial/*.zip') ?: [] as $path) {
            $entry = editorialParseFilename(basename($path));
            if ($entry && backupPoolPath($entry['file'])) $list[] = $entry + ['size'=>filesize($path)];
        }
    }
    usort($list, fn($a,$b) => $b['mtime'] <=> $a['mtime']);
    return $list;
}

function editorialProject(): string {
    $id = editorialConfig()['project_id'];
    return $id === '' ? '' : hash('sha256', $id);
}

function editorialSite(): string {
    // backupSiteIdentifier() may use HTTP_HOST, which is neither stable nor trusted.
    $domain = trim((string)(defined('NIBBLY_SITE_DOMAIN') ? NIBBLY_SITE_DOMAIN : getenv('NIBBLY_SITE_DOMAIN')));
    $id = $domain !== '' ? $domain : nibblyConfiguredSiteOrigin();
    if ($id !== '') return 'site-' . hash('sha256', strtolower($id));
    $root = dirname(__DIR__);
    return 'local-' . hash('sha256', $root . ':' . fileinode($root));
}

function editorialGroup(string $path, bool $media, NibblyProjectFiles $policy): ?string {
    if (!NibblyProjectFiles::validPath($path) || $policy->isSiteSecret($path) || in_array($path, $policy->privateFiles, true)) return null;
    if (dirname($path) === 'content' && str_ends_with($path,'.json')
        && in_array(basename($path,'.json'), EDITORIAL_SHARED, true)) return 'shared';
    if ($policy->role($path) !== 'seed') return null;
    if (in_array($path, ['content/pages/footer.json','content/pages/sidebar.json'], true)) return 'shared';
    if (preg_match('~^content/pages/(' . nibblyPageContentKeyPattern() . ')\.json$~D', $path)) return 'pages';
    if (preg_match('~^content/news/[a-zA-Z0-9][a-zA-Z0-9_-]*\.json$~D', $path)) return 'news';
    if (!$media) return null;
    if ($path === EDITORIAL_META) return 'media';
    if (!preg_match('~^assets/([a-z-]+)/((?:[\pL\pM0-9_-][\pL\pM0-9_.-]*/){0,5}[\pL\pM0-9_-][\pL\pM0-9_. -]*)$~uD', $path, $m)
        || !isset(EDITORIAL_MEDIA[$m[1]]) || str_contains($path, '..')
        || preg_match('/\.(?:php\d*|phtml|phar|cgi|js|html?|sh|exe|pl|py)\./i', $path)) return null;
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if ($m[1] === 'document-previews' && $ext !== 'webp') return null;
    return in_array($ext, getMediaConfig(EDITORIAL_MEDIA[$m[1]])['extensions'], true) ? 'media' : null;
}

function editorialCheck(bool $valid, string $path = ''): void {
    if (!$valid) throw new RuntimeException(t('backup.invalid') . ($path !== '' ? ' · ' . $path : ''));
}

function editorialValidateMedia(string $file, string $path): void {
    $type = EDITORIAL_MEDIA[explode('/', $path)[1]];
    $config = getMediaConfig($type);
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
    $aliases = ['audio/x-wav'=>'audio/wav','audio/x-flac'=>'audio/flac','audio/x-aac'=>'audio/aac'];
    $mime = $aliases[$mime] ?? $mime;
    $formats = [
        'jpg'=>'image/jpeg','jpeg'=>'image/jpeg','webp'=>'image/webp','png'=>'image/png','gif'=>'image/gif','svg'=>'image/svg+xml',
        'mp3'=>'audio/mpeg audio/mp3','wav'=>'audio/wav','ogg'=>'audio/ogg','m4a'=>'audio/x-m4a audio/mp4',
        'aac'=>'audio/aac','flac'=>'audio/flac','mp4'=>'video/mp4','mov'=>'video/quicktime','webm'=>'video/webm',
        'm4v'=>'video/x-m4v video/mp4','txt'=>'text/plain','rtf'=>'application/rtf text/rtf','pdf'=>'application/pdf',
        'doc'=>'application/msword','xls'=>'application/vnd.ms-excel','ppt'=>'application/vnd.ms-powerpoint',
        'docx'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pptx'=>'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];
    editorialCheck(filesize($file) <= $config['maxSize'] && in_array($mime, $config['mimeTypes'], true)
        && in_array($mime, explode(' ', $formats[$ext] ?? ''), true), $path);
    if ($ext === 'svg') editorialCheck(filesize($file) <= 8388608 && nibblySanitizeSvgFile($file, true), $path);
    elseif ($type === 'image') editorialCheck((@getimagesize($file)['mime'] ?? '') === $mime, $path);
    $stream = fopen($file, 'rb');
    $tail = '';
    try {
        while (!feof($stream)) {
            $part = fread($stream, 65536);
            editorialCheck($part !== false && ($part !== '' || feof($stream)), $path);
            $part = $tail . $part;
            editorialCheck(!preg_match('~<\?(?:php|=)|<script\b~i', $part), $path);
            $tail = substr($part, -16);
        }
    } finally { fclose($stream); }
}

function editorialJson(string $file, string $path): array {
    editorialCheck(filesize($file) <= 8388608, $path);
    $data = json_decode((string)file_get_contents($file), true, 96);
    editorialCheck(is_array($data), $path);
    return $data;
}

/** Never export a mixed record, even from a directory reserved for editorial use. */
function editorialPure(array $data): bool {
    foreach ($data as $key => $value) {
        if (preg_match('/password|passwd|secret|token|api[_-]?key|credential|recipient|smtp|webhook|integration|private[_-]?key|access[_-]?key|sendStatus|deliveryStatus|authorization|^submit$|^credentials$|^newsletterQueue$|^smtp$|^customData$|^extensions$/i', (string)$key)) return false;
        if (is_array($value) && !editorialPure($value)) return false;
        if (is_string($value) && preg_match('~<\?(?:php|=)|<\s*(script|iframe|object|embed|style)\b|<[^>]+\son\w+\s*=|javascript\s*:~i', $value)) return false;
    }
    return ($data['visibility']['status'] ?? '') !== 'private'
        && !(is_string($data['type'] ?? null) && str_starts_with($data['type'], 'site-'));
}

function editorialSchema(array $data, string $path, string $group): void {
    $name = basename($path, '.json');
    if ($group === 'pages' || $group === 'news') {
        editorialCheck(!array_is_list($data) && is_string($data['title'] ?? '')
            && is_string($data['lang'] ?? '') && is_string($data['siteId'] ?? ''), $path);
        if ($group === 'pages') {
            $parts = nibblyPageParseContentKey($name);
            editorialCheck(($data['page'] ?? $name) === $name && ($data['lang'] ?? $parts['lang']) === $parts['lang']
                && ($data['path'] ?? $parts['path']) === $parts['path'] && is_array($data['structure'] ?? [])
                && is_array($data['structure']['relatedParents'] ?? []) && is_string($data['structure']['parent'] ?? '')
                && (isset($data['page']) || isset($data['title']) || isset($data['sections'])), $path);
        } else {
            editorialCheck(is_string($data['slug'] ?? null) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $data['slug'])
                && is_string($data['id'] ?? '') && isset($data['title']), $path);
        }
        foreach (['sections','aside'] as $field) {
            if (!array_key_exists($field, $data)) continue;
            editorialCheck(is_array($data[$field]) && array_is_list($data[$field]), $path);
            foreach ($data[$field] as $block) editorialCheck(is_array($block) && is_string($block['type'] ?? null), $path);
        }
    } elseif (in_array($name, ['people','events','news-categories','page-directory-groups'], true)) {
        $items = match ($name) {
            'news-categories' => $data['categories'] ?? null, 'page-directory-groups' => $data,
            default => $data[$name] ?? null,
        };
        editorialCheck(is_array($items) && array_is_list($items), $path);
        $ids = [];
        foreach ($items as $item) {
            editorialCheck(is_array($item) && match ($name) {
                'page-directory-groups' => is_array($item['pages'] ?? null),
                'news-categories' => is_string($item['slug'] ?? null),
                default => is_string($item['id'] ?? null),
            }, $path);
            if ($name !== 'page-directory-groups') {
                $id = $item[$name === 'news-categories' ? 'slug' : 'id'];
                editorialCheck($id !== '' && !isset($ids[$id]), $path);
                $ids[$id] = true;
            }
        }
    } elseif ($name === 'menus') {
        editorialCheck(is_array($data['menus'] ?? null), $path);
        foreach ($data['menus'] as $menu) editorialCheck(is_array($menu) && is_array($menu['items'] ?? []), $path);
    } elseif ($name === 'news-tags' || $name === 'news-aliases') {
        $items = $data[$name === 'news-tags' ? 'tags' : 'aliases'] ?? $data;
        editorialCheck(is_array($items) && !array_filter($items, fn($v)=>!is_string($v)), $path);
    } elseif ($path === EDITORIAL_META) {
        foreach ($data as $type => $entries) {
            editorialCheck(in_array($type, EDITORIAL_MEDIA, true) && is_array($entries), $path);
            foreach ($entries as $file => $entry) editorialCheck(is_string($file) && NibblyProjectFiles::validPath($file) && is_array($entry), $path);
        }
    }
}

function editorialRegister(array &$names, string $path): void {
    $prefix = '';
    foreach (explode('/', $path) as $segment) {
        $prefix = ltrim($prefix . '/' . $segment, '/');
        $key = mb_strtolower($prefix);
        if (isset($names[$key])) editorialCheck($prefix !== $path && $names[$key] === $prefix);
        $names[$key] = $prefix === $path ? false : $prefix;
    }
}

function editorialFiles(string $root, string $dir, NibblyProjectFiles $policy): Generator {
    $folder = nibblyRestoreTarget($root, $dir);
    if (!file_exists($folder) || $policy->role($dir) !== 'seed') return;
    editorialCheck(is_dir($folder) && is_readable($folder));
    foreach (new FilesystemIterator($folder) as $item) {
        $path = $dir . '/' . $item->getFilename();
        if (str_starts_with($item->getFilename(), '.') || $policy->role($path) !== 'seed') continue;
        if ($item->isLink()) throw new RuntimeException(t('backup.invalid'));
        if ($item->isDir() && str_starts_with($dir, 'assets/') && substr_count($dir,'/') < 6) {
            yield from editorialFiles($root, $path, $policy);
        } elseif ($item->isFile()) yield $path;
    }
}

function editorialPaths(string $root, bool $media, NibblyProjectFiles $policy): Generator {
    foreach (EDITORIAL_SHARED as $name) yield "content/$name.json";
    foreach (['content/pages','content/news'] as $dir) yield from editorialFiles($root, $dir, $policy);
    if (!$media) return;
    yield EDITORIAL_META;
    foreach (EDITORIAL_MEDIA as $folder => $type) yield from editorialFiles($root, "assets/$folder", $policy);
}

function editorialReferences(array $data, array &$refs): void {
    foreach ($data as $key=>$value) {
        if (is_array($value)) editorialReferences($value, $refs);
        if (!is_string($value)) continue;
        if ($key === 'form' && preg_match('/^[a-z0-9_-]+$/D', $value)) $refs['forms'][$value] = true;
        if ($key === 'target' && preg_match('/^(page|news):(.+)$/D', $value, $match)) {
            $refs['links'][$match[1]][$match[2]] = true;
        }
        if ($key === 'personId' && $value !== '') $refs['people'][$value] = true;
        if (str_contains($value, 'assets/')) {
            preg_match_all('~\bassets/(?:images(?:-sizes|-originals)?|documents|document-previews|videos|audio)/[\pL\pM0-9%_./-]+\.[a-z0-9]+~iu', $value, $matches);
            foreach ($matches[0] as $match) $refs['media'][rawurldecode($match)] = true;
        }
    }
}

function editorialMenuRefs(array $items, string $lang, array &$refs): void {
    editorialCheck(isset($GLOBALS['SITE_LANGUAGES'][$lang]) && array_is_list($items), 'content/menus.json');
    foreach ($items as $item) {
        editorialCheck(is_array($item) && is_array($item['children'] ?? []), 'content/menus.json');
        if (($item['type'] ?? '') === 'page') {
            editorialCheck(is_string($item['page'] ?? null) && nibblyPageIsValidPath($item['page']), 'content/menus.json');
            $refs['menus'][nibblyPageContentKey($lang, $item['page'])] = true;
        }
        editorialMenuRefs($item['children'] ?? [], $lang, $refs);
    }
}

function editorialDependencies(string $root, array $refs, array $files, NibblyProjectFiles $policy): array {
    $missing = [];
    $templates = ['includes/header.php','includes/footer.php','includes/nav-config.php','includes/site-page-hook.php',
        'includes/site-menus.php','includes/site-news.php','content/content-types.json'];
    foreach (array_keys($refs['newsLanguages'] ?? []) as $lang) {
        foreach (['news','news-post','news-archive'] as $name) $templates[] = "$lang/$name.php";
    }
    foreach ($refs['links']['page'] ?? [] as $id=>$_) if (!isset($refs['ids'][$id])) $missing[] = t('backup.pages');
    foreach ($refs['links']['news'] ?? [] as $id=>$_) if (!isset($refs['newsIds'][$id])) $missing[] = t('backup.news');
    foreach ($refs['forms'] ?? [] as $id=>$_) $templates[] = "content/forms/$id.json";
    foreach ($refs['pages'] + ($refs['menus'] ?? []) as $key=>$_) {
        $parts = nibblyPageParseContentKey($key);
        $template = $parts['lang'] . '/' . ($parts['path'] === 'home' ? 'index' : $parts['path']) . '.php';
        $templates[] = $template;
        if (!isset($refs['pages'][$key]) && !is_file(nibblyRestoreTarget($root, $template))) $missing[] = $key;
    }
    foreach ($refs['parents'] ?? [] as [$id,$lang,$key]) {
        if (($refs['ids'][$id] ?? null) !== $lang) $missing[] = "content/pages/$key.json";
    }
    foreach ($refs['ancestry'] ?? [] as $id=>$parent) {
        $seen = [$id=>true];
        while ($parent !== '') {
            editorialCheck(!isset($seen[$parent]), 'content/pages');
            $seen[$parent] = true;
            $parent = $refs['ancestry'][$parent] ?? '';
        }
    }
    foreach ($refs['people'] ?? [] as $id=>$_) if (!isset($refs['profiles'][$id])) $missing[] = 'content/people.json';
    $dependencies = [];
    foreach (array_unique($templates) as $template) {
        $path = nibblyRestoreTarget($root, $template);
        if ($policy->isSiteSecret($template) || in_array($template, $policy->privateFiles, true)) continue;
        if (is_file($path)) {
            editorialCheck(is_readable($path));
            // Form definitions can contain secrets. Only require the referenced form to exist.
            $dependencies[$template] = str_starts_with($template, 'content/forms/') ? true : hash_file('sha256', $path);
            editorialCheck($dependencies[$template] !== false);
        } elseif (str_starts_with($template, 'content/forms/')) $missing[] = $template;
    }
    ksort($dependencies);
    $media = [];
    foreach ($refs['media'] ?? [] as $path=>$_) {
        if (editorialGroup($path, true, $policy) !== 'media') {
            $missing[] = t('backup.media');
            continue;
        }
        $media[] = $path;
        if (!isset($files[$path]) && !is_file(nibblyRestoreTarget($root, $path))) $missing[] = $path;
    }
    sort($media);
    $languages = array_keys($GLOBALS['SITE_LANGUAGES'] ?? []);
    sort($languages);
    return [['languages'=>$languages, 'primary'=>SITE_LANG_DEFAULT, 'templates'=>$dependencies, 'media'=>$media], array_values(array_unique($missing))];
}

function backupGroupAdd(array &$groups, string $group, int $size): void {
    $groups[$group] ??= ['count'=>0,'bytes'=>0];
    $groups[$group]['count']++;
    $groups[$group]['bytes'] += $size;
}

/** One allowlist and schema for creation, target inventory and the staged, untrusted payload. */
function editorialSnapshot(bool $media, ?array $staged = null): array {
    clearstatcache();
    $root = dirname(__DIR__);
    $policy = new NibblyProjectFiles($root);
    $refs = ['pages'=>[]];
    $files = $names = $groups = $omitted = [];
    $meta = $metaRevision = null;
    $paths = $staged !== null ? array_keys($staged) : editorialPaths($root, $media, $policy);
    foreach ($paths as $path) {
        $group = editorialGroup($path, $media, $policy);
        if (!$group && $staged === null) continue;
        editorialCheck($group !== null);
        $file = $staged[$path] ?? nibblyRestoreTarget($root, $path);
        if (!file_exists($file) && $staged === null) continue;
        editorialCheck(is_file($file) && is_readable($file), $path);
        editorialRegister($names, $path);
        $bytes = null;
        if ($group === 'media' && $path !== EDITORIAL_META) {
            editorialValidateMedia($file, $path);
        } else {
            $data = editorialJson($file, $path);
            if ($path === EDITORIAL_META) {
                // Metadata is one shared store. Filter by the same target policy as the files.
                $active = array_intersect_key($data, array_flip(EDITORIAL_MEDIA));
                $folders = ['image'=>'images','audio'=>'audio','video'=>'videos','document'=>'documents'];
                foreach ($active as $type=>$records) {
                    editorialCheck(is_array($records), $path);
                    foreach ($records as $name=>$entry) {
                        $relative = 'assets/' . $folders[$type] . '/' . $name;
                        if (editorialGroup($relative, true, $policy) !== 'media') {
                            unset($active[$type][$name]);
                            continue;
                        }
                        $refs['media'][$relative] = true;
                    }
                }
                if ($active !== $data) {
                    editorialCheck($staged === null, $path);
                    $metaRevision = hash_file('sha256', $file);
                    $bytes = $meta = json_encode($active, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
                    $data = $active;
                }
            }
            if (!editorialPure($data)) {
                editorialCheck($staged === null);
                $omitted[$path] = true;
                continue;
            }
            editorialSchema($data, $path, $group);
            editorialReferences($data, $refs);
            $key = basename($path, '.json');
            if ($group === 'pages') {
                $lang = substr($key, 0, 2);
                $id = $data['siteId'] ?? $key;
                editorialCheck(isset($GLOBALS['SITE_LANGUAGES'][$lang]) && !isset($refs['ids'][$id]), $path);
                $refs['pages'][$key] = $id;
                $refs['ids'][$id] = $lang;
                $structure = $data['structure'] ?? [];
                $refs['ancestry'][$id] = $structure['parent'] ?? '';
                foreach (array_merge([$structure['parent'] ?? ''], $structure['relatedParents'] ?? []) as $parent) {
                    editorialCheck(is_string($parent) && $parent !== $id, $path);
                    if ($parent !== '') $refs['parents'][] = [$parent,$lang,$key];
                }
            } elseif ($group === 'news') {
                $lang = $data['lang'] ?? SITE_LANG_DEFAULT;
                $slug = $lang . '/' . $data['slug'];
                editorialCheck(isset($GLOBALS['SITE_LANGUAGES'][$lang]) && !isset($refs['posts'][$slug]), $path);
                $refs['posts'][$slug] = $path;
                $refs['newsLanguages'][$lang] = true;
                $refs['newsIds'][$data['id'] ?? $data['slug']] = $path;
            } elseif ($path === 'content/menus.json') {
                foreach ($data['menus'] as $menu) foreach ($menu['items'] ?? [] as $lang=>$items) {
                    editorialCheck(is_array($items) && is_string($lang), $path);
                    editorialMenuRefs($items, $lang, $refs);
                }
            } elseif ($path === 'content/people.json') {
                foreach ($data['people'] as $person) $refs['profiles'][$person['id']] = true;
            }
        }
        $size = $bytes === null ? filesize($file) : strlen($bytes);
        $hash = $bytes === null ? hash_file('sha256', $file) : hash('sha256', $bytes);
        editorialCheck($hash !== false && $size !== false, $path);
        $files[$path] = ['group'=>$group, 'size'=>$size, 'sha256'=>$hash];
        backupGroupAdd($groups, $group, $size);
    }
    ksort($files);
    ksort($groups);
    [$dependencies, $missing] = editorialDependencies($root, $refs, $files, $policy);
    $site = editorialSite();
    $manifest = ['format'=>1,'profile'=>'editorial','include_media'=>$media,'site'=>$site,
        'version'=>trim(file_get_contents($root . '/VERSION')), 'groups'=>$groups,
        'dependencies'=>$dependencies, 'files'=>$files];
    if (($project = editorialProject()) !== '') $manifest['project'] = $project;
    $warnings = [t('backup.scope')];
    if (!$media) $warnings[] = t('backup.need_media');
    if ($omitted) $warnings[] = t('backup.omitted', ['count'=>count($omitted)]);
    if ($project === '' && str_starts_with($site, 'local-')) $warnings[] = t('backup.local');
    return compact('manifest','missing','warnings','meta','metaRevision','omitted','refs');
}

function backupRevision(array $snapshot): string {
    return hash('sha256', serialize($snapshot));
}

function backupSpace(int $bytes): void {
    $free = @disk_free_space(BACKUP_PATH);
    if ($free === false || $free < 104857600 + $bytes) throw new RuntimeException(t('backup.space'));
}

function backupFullSnapshot(): array {
    $root = dirname(__DIR__);
    $policy = new NibblyProjectFiles($root);
    $files = $groups = [];
    clearstatcache();
    foreach ($policy->walk($root) as $path=>[$role,$directory]) {
        if ($directory || in_array($role, ['local','private','unsupported'], true)) continue;
        $file = "$root/$path";
        $bytes = $path === 'content/settings.json' ? backupScrubSettingsForArchive($file) : null;
        $size = $bytes === null ? filesize($file) : strlen($bytes);
        $hash = $bytes === null ? hash_file('sha256', $file) : hash('sha256', $bytes);
        editorialCheck($hash !== false && $size !== false);
        $files[$path] = ['size'=>$size,'sha256'=>$hash];
        backupGroupAdd($groups, 'full', $size);
    }
    ksort($files);
    return compact('groups','files');
}

function backupPreview(array $options): array {
    [$profile,$media] = backupOptions($options);
    if ($profile === 'full') {
        $snapshot = backupFullSnapshot();
        return ['groups'=>$snapshot['groups'], 'revision'=>backupRevision($snapshot)];
    }
    $snapshot = editorialSnapshot($media);
    editorialCheck(!empty($snapshot['manifest']['groups']['pages']), 'content/pages');
    return ['groups'=>$snapshot['manifest']['groups'], 'revision'=>backupRevision($snapshot),
        'warnings'=>$snapshot['warnings'], 'missing'=>$snapshot['missing']];
}
