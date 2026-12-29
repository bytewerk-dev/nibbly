<?php
/** Optional, site-registered menus. Groups are shared by reference within one menu/language. */

function nibblyRegisterMegaMenu(string $id, array $options): void {
    if (!preg_match('/^[a-z][a-z0-9_-]{0,63}$/D', $id) || !is_callable($options['fallback'] ?? null)) return;
    $store = &nibblyMenuAdapterStore();
    $store['mega'][$id] = [
        'id' => $id,
        'label' => $options['label'] ?? $id,
        'headerLabel' => $options['headerLabel'] ?? null,
        'maxColumns' => max(1, min(12, (int)($options['maxColumns'] ?? 3))),
        'fallback' => $options['fallback'],
        'preview' => is_callable($options['preview'] ?? null) ? $options['preview'] : null,
    ];
}

function nibblyMegaDefinitions(): array {
    nibblyMenuAdaptersLoad();
    return nibblyMenuAdapterStore()['mega'] ?? [];
}

/** Look up the current slug by identity. Never fall back to another page at a reused URL. */
function nibblyMegaCatalog(string $lang): array {
    static $cache = [];
    if (isset($cache[$lang])) return $cache[$lang];
    if (!preg_match('/^[a-z]{2}$/D', $lang)) throw new InvalidArgumentException('Invalid language');
    $pages = [];
    foreach (glob(nibblyMenusRoot() . '/content/pages/' . $lang . '_*.json') ?: [] as $file) {
        $key = basename($file, '.json');
        $parts = nibblyPageParseContentKey($key);
        if (!$parts || in_array($parts['path'], NIBBLY_MENU_SYSTEM_PAGES, true)) continue;
        $data = json_decode((string)@file_get_contents($file), true);
        if (!is_array($data)) continue;
        $id = is_string($data['siteId'] ?? null) && $data['siteId'] !== '' ? $data['siteId'] : $key;
        if (isset($pages[$id])) {
            $pages[$id]['issue'] = 'duplicate';
            continue;
        }
        $title = is_string($data['title'] ?? null) ? trim(strip_tags($data['title'])) : '';
        $public = ($data['visibility']['status'] ?? 'public') === 'public' && empty($data['hidden'])
            && ($data['published'] ?? true) !== false && !in_array($data['status'] ?? '', ['private', 'draft'], true);
        $pages[$id] = [
            'id' => $id, 'title' => $title !== '' ? $title : $parts['path'],
            'href' => nibblyMenuPageHref($lang, $parts['path']), 'path' => $parts['path'],
            'issue' => $public ? '' : 'unavailable',
        ];
    }
    uasort($pages, static fn($a, $b) => strnatcasecmp($a['title'], $b['title']));
    require_once __DIR__ . '/news-helper.php';
    $categories = [];
    foreach (nibblyNewsCategories() as $cat) {
        $slug = $cat['slug'];
        $categories[$slug] = ['id' => $slug, 'title' => $cat['name'],
            'href' => ltrim(nibblyNewsArchiveUrl('category', $slug, $lang), '/')];
    }
    return $cache[$lang] = ['page' => $pages, 'category' => $categories, 'archive' => ltrim(nibblyNewsListUrl($lang), '/')];
}

/** No implicit adoption. Even an intentionally empty managed menu is distinct from the source. */
function nibblyMegaSource(array $def, string $lang, array $registry): array {
    $data = $registry['megaMenus'][$def['id']][$lang] ?? null;
    if (is_array($data)) return $data;
    return ($def['fallback'])($lang) ?? ['version' => 1, 'areas' => [], 'groups' => []];
}

function nibblyMegaState(array $registry, array $languages): array {
    $result = ['definitions' => [], 'catalogs' => []];
    foreach (nibblyMegaDefinitions() as $id => $def) {
        $metadata = $def;
        unset($metadata['fallback'], $metadata['preview']);
        $metadata['visual'] = isset($def['preview']);
        foreach ($languages as $lang) {
            $catalog = nibblyMegaCatalog($lang);
            $result['catalogs'][$lang] = ['page' => array_values($catalog['page']),
                'category' => array_values($catalog['category']), 'archive' => $catalog['archive']];
            $metadata['languages'][$lang] = [
                'managed' => isset($registry['megaMenus'][$id][$lang]),
                'data' => nibblyMegaSource($def, $lang, $registry),
            ];
        }
        $result['definitions'][] = $metadata;
    }
    return $result;
}

/** Strict server-side schema. Reject the entire edit, including other menu edits, on any error. */
function nibblyMegaValidate($model, array $def, string $lang, array $current): array {
    $ids = $used = $groups = $old = [];
    $catalog = nibblyMegaCatalog($lang);
    $fail = static function (string $code): void {
        throw new InvalidArgumentException(t('mega.' . $code));
    };
    $list = static function ($list) use ($fail): array {
        if (!is_array($list) || !array_is_list($list)) $fail('invalid');
        return $list;
    };
    $uid = static function ($item) use (&$ids, $fail): string {
        $key = $item['uid'] ?? null;
        if (!is_string($key) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,79}$/D', $key) || isset($ids[$key])) $fail('invalid');
        $ids[$key] = true;
        return $key;
    };
    if (!is_array($model) || ($model['version'] ?? null) !== 1
        || array_diff(array_keys($model), ['version', 'areas', 'groups'])) $fail('invalid');
    foreach ($current['areas'] ?? [] as $area) $old[$area['uid']] = $area;
    foreach ($current['groups'] ?? [] as $group) {
        $old[$group['uid']] = $group;
        foreach ($group['links'] as $entry) $old[$entry['uid']] = $entry;
    }
    $item = static function ($row, string $kind) use ($uid, $old, $catalog, $fail): array {
        $key = $uid($row);
        $fields = ['uid', 'type', 'target', 'label', 'hidden', ['area'=>'panels', 'group'=>'links', 'link'=>'desc'][$kind]];
        if (array_diff(array_keys($row), $fields)) $fail('invalid');
        $type = $row['type'] ?? '';
        $target = $row['target'] ?? '';
        if (!is_string($target) || strlen($target) > 2048 || !is_string($row['label'] ?? '')
            || !is_string($row['desc'] ?? '') || !is_bool($row['hidden'] ?? false)) $fail('invalid');
        $label = nibblyMenuCleanText($row['label'] ?? '');
        if ($type === 'page' || $type === 'category') {
            $dest = $catalog[$type][$target] ?? null;
            $existing = ($old[$key]['type'] ?? '') === $type && ($old[$key]['target'] ?? '') === $target;
            if ($target === '' || ($dest['issue'] ?? '') === 'duplicate' || ((!$dest || !empty($dest['issue'])) && !$existing)) $fail('unavailable');
        } elseif ($type === 'link') {
            $target = nibblyMenuSanitizeHref($target);
            if ($target === null || $label === '') $fail('invalidLink');
        } elseif ($type === 'archive' || ($kind === 'group' && $type === 'none')) {
            if ($type === 'archive' && $label === '') $fail('invalidLink');
            $target = '';
        } else $fail('invalid');
        $clean = ['uid' => $key, 'type' => $type, 'target' => $target, 'label' => $label, 'hidden' => $row['hidden'] ?? false];
        if ($kind === 'link') $clean['desc'] = nibblyMenuCleanText($row['desc'] ?? '', 350);
        return $clean;
    };
    foreach ($list($model['groups'] ?? null) as $group) {
        $clean = $item($group, 'group');
        $clean['links'] = [];
        foreach ($list($group['links'] ?? null) as $entry) $clean['links'][] = $item($entry, 'link');
        $groups[$clean['uid']] = $clean;
    }
    $areas = [];
    foreach ($list($model['areas'] ?? null) as $area) {
        $clean = $item($area, 'area');
        $clean['panels'] = [];
        $seen = [];
        foreach ($list($area['panels'] ?? null) as $panel) {
            if (count($clean['panels']) >= $def['maxColumns']) $fail('limit');
            $column = ['uid' => $uid($panel), 'groups' => []];
            if (array_diff(array_keys($panel), ['uid', 'groups'])) $fail('invalid');
            foreach ($list($panel['groups'] ?? null) as $key) {
                if (!is_string($key) || !isset($groups[$key]) || isset($seen[$key])) $fail('invalid');
                $used[$key] = $seen[$key] = true;
                $column['groups'][] = $key;
            }
            $clean['panels'][] = $column;
        }
        $areas[] = $clean;
    }
    if (array_diff_key($groups, $used)) $fail('invalid');
    return ['version' => 1, 'areas' => $areas, 'groups' => array_values($groups)];
}

/** Common, read-only projection used by the public template and dashboard preview. */
function nibblyMegaResolve(array $data, string $lang, string $basePath = ''): array {
    $catalog = nibblyMegaCatalog($lang);
    $resolve = static function (array $row) use ($catalog, $basePath): ?array {
        if (!empty($row['hidden'])) return null;
        $type = $row['type'];
        $key = $row['target'] ?? '';
        $label = $row['label'] ?? '';
        $path = '';
        if ($type === 'page' || $type === 'category') {
            $dest = $catalog[$type][$key] ?? null;
            if (!$dest || !empty($dest['issue'])) return null;
            $href = $dest['href'];
            $path = $dest['path'] ?? $href;
            if ($label === '') $label = $dest['title'];
        } elseif ($type === 'archive') {
            $path = $href = $catalog['archive'];
        } elseif ($type === 'link') {
            $href = nibblyMenuSanitizeHref($key);
            if ($href === null) return null;
        } elseif ($type === 'none') {
            $href = '';
        } else return null;
        if ($href !== '') {
            $href = nibblyMenuHref(['href' => $href], $basePath);
            if ($type !== 'link' && $basePath === '') $href = $href === '.' ? '/' : '/' . ltrim($href, '/');
            if ($type === 'page' && $href === '/.') $href = '/';
        }
        return ['uid' => $row['uid'], 'type' => $type, 'path' => $path, 'label' => $label,
            'href' => $href, 'desc' => $row['desc'] ?? ''];
    };
    $groups = $result = [];
    foreach ($data['groups'] as $group) {
        $section = $resolve($group);
        if (!$section) continue;
        $entries = array_values(array_filter(array_map($resolve, $group['links'])));
        if ($entries) $groups[$group['uid']] = $section + ['links' => $entries];
    }
    foreach ($data['areas'] as $area) {
        $item = $resolve($area);
        if (!$item) continue;
        $item['panels'] = [];
        foreach ($area['panels'] as $panel) {
            $columns = [];
            foreach ($panel['groups'] as $key) if (isset($groups[$key])) $columns[] = $groups[$key];
            if ($columns) $item['panels'][] = $columns;
        }
        $result[] = $item;
    }
    return $result;
}

function nibblyMegaMenu(string $id, string $lang, string $basePath = ''): array {
    $def = nibblyMegaDefinitions()[$id] ?? null;
    if (!$def) return [];
    $data = nibblyMegaSource($def, $lang, getMenuRegistry());
    return nibblyMegaResolve($data, $lang, $basePath);
}

/** A null document resets only this adapter and language. Never touch standard menu items. */
function nibblyMegaApply(array &$registry, $changes, array $languages, array &$errors, bool $preview): array {
    $projection = [];
    $definitions = nibblyMegaDefinitions();
    if (!is_array($changes)) {
        $errors[] = ['message' => t('mega.invalid')];
        return [];
    }
    foreach ($changes as $id => $byLang) {
        if (!isset($definitions[$id]) || !is_array($byLang)) {
            $errors[] = ['message' => t('mega.invalid')];
            continue;
        }
        foreach ($byLang as $lang => $model) {
            if (!isset($languages[$lang]) || !is_string($lang)) {
                $errors[] = ['message' => t('mega.invalid')];
                continue;
            }
            $def = $definitions[$id];
            if ($model === null) {
                unset($registry['megaMenus'][$id][$lang]);
                if (empty($registry['megaMenus'][$id])) unset($registry['megaMenus'][$id]);
                if (empty($registry['megaMenus'])) unset($registry['megaMenus']);
                $model = nibblyMegaSource($def, $lang, $registry);
            } else {
                try {
                    $current = nibblyMegaSource($def, $lang, $registry);
                    $model = nibblyMegaValidate($model, $def, $lang, $current);
                    $registry['megaMenus'][$id][$lang] = $model;
                } catch (InvalidArgumentException $e) {
                    $errors[] = ['menu' => $id, 'lang' => $lang, 'message' => $e->getMessage()];
                    continue;
                }
            }
            if ($preview) $projection[$id][$lang] = nibblyMegaResolve($model, $lang, '/');
        }
    }
    return $projection;
}

/** The template owns its markup. Only the authenticated preview endpoint uses this callback. */
function nibblyMegaPreviewDocuments(array $projection): array {
    $documents = [];
    $defs = nibblyMegaDefinitions();
    foreach ($projection as $id => $languages) {
        $renderer = $defs[$id]['preview'] ?? null;
        if (!$renderer) continue;
        foreach ($languages as $lang => $areas) {
            $documents[$id][$lang] = (string)$renderer($areas, $lang);
        }
    }
    return $documents;
}

/** Optional entry point in the visual editor. The API independently enforces admin access. */
function nibblyMegaEditorButton(string $id, string $basePath, string $lang): string {
    if (!function_exists('nibblyAccessIsLoggedIn') || !nibblyAccessIsLoggedIn()
        || ($_SESSION['admin_role'] ?? '') !== 'admin' || !isset(nibblyMegaDefinitions()[$id]['preview'])
        || !(nibblyAccessSettings()['modules']['menus'] ?? true)) return '';
    $asset = 'js/mega-menu-editor.js';
    return '<script defer src="' . htmlspecialchars($basePath . $asset, ENT_QUOTES) . '?v='
        . filemtime(__DIR__ . '/../' . $asset) . '" data-nb-menu="' . $id . '" data-lang="'
        . htmlspecialchars($lang, ENT_QUOTES) . '"></script>';
}
