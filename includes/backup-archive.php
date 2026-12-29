<?php
/** Archive I/O. Call writers and restore under backupWithLock, never reacquire it. */
require_once __DIR__ . '/backup-editorial.php';

function backupVerifyPayload(string $path, array $files, string $report, ?string $expected = null): void {
    $zip = new ZipArchive();
    editorialCheck($zip->open($path, ZipArchive::CHECKCONS) === true);
    try {
        editorialCheck($zip->locateName($report) !== false);
        if ($expected !== null) editorialCheck($zip->getFromName($report) === $expected);
        for ($i=0; $i<$zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name === $report || str_ends_with($name,'/')) continue;
            editorialCheck(isset($files[$name]));
            $stream = $zip->getStream($name);
            editorialCheck(is_resource($stream));
            $ctx = hash_init('sha256');
            $size = hash_update_stream($ctx, $stream, $files[$name]['size']+1);
            fclose($stream);
            editorialCheck($size === $files[$name]['size'] && hash_final($ctx) === $files[$name]['sha256']);
            unset($files[$name]);
        }
        editorialCheck(!$files);
    } finally { $zip->close(); }
}

function backupCheckRevision(array $snapshot, $revision): void {
    if ($revision !== null && $revision !== backupRevision($snapshot)) throw new RuntimeException(t('backup.stale'));
}

function backupCreateSelected(array $options, string $tier = 'manual', ?int $now = null): array {
    [$profile,$media] = backupOptions($options);
    $revision = $options['preview_revision'] ?? null;
    if ($profile === 'full') {
        if ($revision === null) return backupCreate($tier, $now);
        $snapshot = backupFullSnapshot();
        backupCheckRevision($snapshot, $revision);
        return backupCreate($tier, $now, $snapshot);
    }
    editorialCheck(in_array($tier, ['manual','daily','weekly','monthly','yearly'], true));
    @set_time_limit(300);
    $now ??= time();
    $snapshot = editorialSnapshot($media);
    backupCheckRevision($snapshot, $revision);
    $manifest = $snapshot['manifest'];
    editorialCheck(!empty($manifest['groups']['pages']), 'content/pages');
    $manifest['created'] = gmdate('c', $now);
    $manifest['omitted'] = count($snapshot['omitted']);
    // Never infer that a path intentionally omitted on the source was added on the target.
    $manifest['protected'] = array_map(fn($path)=>hash('sha256',$path), array_keys($snapshot['omitted']));
    $json = json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $bytes = array_sum(array_column($manifest['files'], 'size')) + strlen($json);
    editorialCheck(count($manifest['files']) <= 50000 && strlen($json) <= 8388608 && $bytes <= nibblyRestoreMaxBytes());
    backupSpace($bytes + count($manifest['files'])*512);
    $dir = BACKUP_PATH . 'editorial';
    editorialCheck(!is_link($dir) && (is_dir($dir) || mkdir($dir, 0700)) && is_writable($dir));
    $file = 'editorial-' . ($media ? 'media-' : 'text-') . date('Y-m-d_His',$now) . "-$tier-" . bin2hex(random_bytes(8)) . '.zip';
    $temp = $dir . '/.restore-' . bin2hex(random_bytes(12)) . '.zip';
    $zip = new ZipArchive();
    editorialCheck($zip->open($temp, ZipArchive::CREATE | ZipArchive::EXCL) === true);
    try {
        editorialCheck($zip->setArchiveComment('nibbly-editorial/1') && $zip->addFromString(EDITORIAL_MANIFEST, $json));
        foreach ($manifest['files'] as $name=>$info) {
            editorialCheck($name === EDITORIAL_META && $snapshot['meta'] !== null
                ? $zip->addFromString($name, $snapshot['meta'])
                : $zip->addFile(dirname(__DIR__) . '/' . $name, $name));
        }
        $closed = $zip->close();
        unset($zip);
        editorialCheck($closed && filesize($temp) <= nibblyRestoreMaxBytes());
        if ($tier !== 'manual') {
            $budget = editorialConfig()['storage_limit_mb'] * 1048576;
            $manual = array_filter(editorialList(), fn($item)=>$item['tier'] === 'manual');
            if ($budget && filesize($temp) + array_sum(array_column($manual,'size')) > $budget) {
                throw new RuntimeException(t('backup.space'));
            }
        }
        backupVerifyPayload($temp, $manifest['files'], EDITORIAL_MANIFEST, $json);
        backupCheckRevision(editorialSnapshot($media), backupRevision($snapshot));
        editorialCheck(!file_exists("$dir/$file") && rename($temp, "$dir/$file"));
        return ['ok'=>true,'file'=>$file,'size'=>filesize("$dir/$file"),'tier'=>$tier,'profile'=>$profile,
            'include_media'=>$media, 'warnings'=>array_merge($snapshot['warnings'],$snapshot['missing']),
            'incomplete'=>(bool)($snapshot['omitted'] || $snapshot['missing'])];
    } finally {
        if (isset($zip)) { $zip->unchangeAll(); $zip->close(); }
        if (is_file($temp)) @unlink($temp);
    }
}

/** Recognise the reserved namespace before even considering the legacy importer. */
function backupHasEditorialMarker(ZipArchive $zip): bool {
    if (str_starts_with((string)$zip->getArchiveComment(), 'nibbly-editorial')) return true;
    for ($i=0; $i<$zip->numFiles; $i++) {
        $name = strtolower($zip->getNameIndex($i));
        if (str_starts_with($name, '.nibbly-editorial') || str_starts_with($name, '.nibbly-profile')) return true;
    }
    return false;
}

function editorialReadManifest(ZipArchive $zip, bool $forRestore = true): array {
    editorialCheck($zip->getArchiveComment() === 'nibbly-editorial/1' && $zip->numFiles <= 50001);
    $max = nibblyRestoreMaxBytes();
    $total = 0;
    $names = $entries = [];
    for ($i=0; $i<$zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        $path = $stat['name'];
        editorialCheck(NibblyProjectFiles::validPath($path) && ($stat['encryption_method'] ?? 0) === 0
            && $zip->getExternalAttributesIndex($i, $os, $attr)
            && in_array(($attr >> 16) & 0170000, [0,0100000], true) && !($attr & 16));
        editorialRegister($names,$path);
        $size = $stat['size'];
        $total += $size;
        editorialCheck($size >= 0 && $total <= $max);
        if (str_ends_with($path,'.json')) editorialCheck($size <= 8388608);
        $entries[$path] = $size;
    }
    editorialCheck(isset($entries[EDITORIAL_MANIFEST]));
    $json = $zip->getFromName(EDITORIAL_MANIFEST, $entries[EDITORIAL_MANIFEST]+1);
    editorialCheck(is_string($json) && strlen($json) === $entries[EDITORIAL_MANIFEST]
        && hash('crc32b',$json) === sprintf('%08x',$zip->statName(EDITORIAL_MANIFEST)['crc']));
    $m = json_decode($json, true, 32);
    editorialCheck(is_array($m) && ($m['format'] ?? null) === 1 && ($m['profile'] ?? null) === 'editorial'
        && is_bool($m['include_media'] ?? null) && is_array($m['files'] ?? null)
        && is_int($m['omitted'] ?? null) && $m['omitted'] >= 0
        && is_string($m['created'] ?? null) && strtotime($m['created']) !== false);
    $project = editorialProject();
    $same = ($m['site'] ?? '') === editorialSite();
    if (isset($m['project'])) {
        if ($project === '' || $project !== $m['project']) throw new RuntimeException(t('backup.project_mismatch'));
    } elseif (!$same) {
        throw new RuntimeException(t('backup.site'));
    }
    editorialCheck(preg_match('/^(site|local)-[a-f0-9]{64}$/D', $m['site'] ?? '') === 1);
    if (isset($m['protected'])) {
        editorialCheck(is_array($m['protected']) && count($m['protected']) === $m['omitted']);
        foreach ($m['protected'] as $hash) editorialCheck(is_string($hash) && preg_match('/^[a-f0-9]{64}$/D',$hash));
    }
    unset($entries[EDITORIAL_MANIFEST]);
    $policy = new NibblyProjectFiles(dirname(__DIR__));
    editorialCheck(count($entries) === count($m['files']) && !empty($m['groups']['pages']));
    foreach ($entries as $path=>$size) {
        $group = editorialGroup($path, $m['include_media'], $policy);
        editorialCheck($group !== null && ($m['files'][$path]['group'] ?? null) === $group
            && ($m['files'][$path]['size'] ?? null) === $size);
        if (!$forRestore) continue;
        $target = nibblyRestoreTarget(dirname(__DIR__), $path);
        editorialCheck(!file_exists($target) || is_file($target), $path);
        $parent = dirname($target);
        while (!file_exists($parent)) $parent = dirname($parent);
        editorialCheck(is_dir($parent) && is_writable($parent), $path);
    }
    if ($forRestore) backupSpace($total);
    return $m;
}

/** Identify disappearing records without including arbitrary field values in a review. */
function editorialLosses(array $old, array $new, string $prefix = ''): Generator {
    if (!array_is_list($old)) {
        foreach ($old as $key=>$value) {
            $label = preg_match('~^[a-zA-Z0-9_./ -]{1,160}$~D',(string)$key) ? (string)$key : '…';
            if (!array_key_exists($key,$new) || (is_array($value) && !is_array($new[$key]))) {
                yield $prefix . $label;
            } elseif (is_array($value)) {
                yield from editorialLosses($value,$new[$key],$prefix . $label . '/');
            }
        }
        return;
    }
    $remaining = $new;
    foreach ($old as $position=>$item) {
        $found = array_search($item, $remaining, true);
        if ($found !== false) {
            unset($remaining[$found]);
            continue;
        }
        $label = '#' . ($position+1);
        if (is_array($item)) {
            foreach (['id','uid','slug','page'] as $key) {
                if (!isset($item[$key])) continue;
                if (is_string($item[$key]) && preg_match('~^[a-zA-Z0-9_/-]{1,100}$~D',$item[$key])) $label = $item[$key];
                foreach ($remaining as $index=>$candidate) {
                    if (is_array($candidate) && ($candidate[$key] ?? null) === $item[$key]) {
                        yield from editorialLosses($item,$candidate,$prefix . $label . '/');
                        unset($remaining[$index]);
                        continue 3;
                    }
                }
                break;
            }
        }
        yield $prefix . $label;
    }
}

function editorialPlan(array $manifest, array &$staged, array $current, bool $exact): array {
    $media = $manifest['include_media'];
    $incoming = editorialSnapshot($media, $staged);
    $omitted = $manifest['omitted'];
    $protected = array_flip($manifest['protected'] ?? []);
    if ($exact && count($protected) !== $omitted) throw new RuntimeException(t('backup.invalid'));
    unset($manifest['created'], $manifest['omitted'], $manifest['protected']);
    $crossSite = $manifest['site'] !== editorialSite();
    // Identity was checked separately. Compare the staged inventory against local policy.
    $manifest['site'] = editorialSite();
    if (!isset($manifest['project'])) unset($incoming['manifest']['project']);
    if (($manifest['dependencies'] ?? null) !== $incoming['manifest']['dependencies']
        || ($manifest['version'] ?? null) !== $incoming['manifest']['version']) throw new RuntimeException(t('backup.dependencies'));
    editorialCheck($manifest === $incoming['manifest']);
    $old = $current['manifest']['files'];
    $files = $manifest['files'];
    $plan = ['new'=>[], 'changed'=>[], 'same'=>[], 'only'=>array_keys(array_diff_key($old,$files)),
        'conflicts'=>[], 'missing'=>$incoming['missing'], 'warnings'=>$incoming['warnings'], 'include_media'=>$media];
    $plan['exact'] = $exact;
    $plan['remove'] = $plan['replace_shared'] = [];
    if ($crossSite) $plan['warnings'][] = t('backup.transfer');
    if ($exact) {
        foreach ($plan['only'] as $i=>$path) {
            if (isset($protected[hash('sha256',$path)])) continue;
            unset($plan['only'][$i]);
            if ($path === EDITORIAL_META && $current['meta'] !== null) {
                // Source has no metadata file. Preserve excluded records in a staged replacement.
                $prior = editorialJson(dirname(__DIR__) . '/' . $path, $path);
                $preserved = editorialExcludedMeta($prior, $current);
                if ($prior !== $preserved) {
                    $staged[$path] = dirname(reset($staged)) . '/preserved-meta';
                    editorialStageMeta($staged[$path],$preserved);
                    $plan['changed'][] = $path;
                }
                continue;
            }
            $plan['remove'][] = $path;
        }
        $plan['only'] = array_values($plan['only']);
        if ($media) {
            foreach (array_diff($manifest['dependencies']['media'],array_keys($files)) as $path) {
                $plan['conflicts'][] = $path;
            }
        }
        // A text-only archive cannot resolve missing images. Keep them visible as warnings.
        $blocking = $media ? $plan['missing'] : array_diff($plan['missing'],$manifest['dependencies']['media']);
        $plan['conflicts'] = array_values(array_unique(array_merge($plan['conflicts'],$blocking)));
    }
    if ($omitted) $plan['warnings'][] = t('backup.omitted', ['count'=>$omitted]);
    $names = [];
    foreach (array_keys($old + $files) as $path) editorialRegister($names,$path);
    foreach ($files as $path=>$info) {
        $target = dirname(__DIR__) . '/' . $path;
        if (isset($current['omitted'][$path]) || (!isset($old[$path]) && file_exists($target))) {
            $plan['conflicts'][] = $path;
            continue;
        }
        if ($path === EDITORIAL_META && isset($old[$path])) {
            // Keep target-only metadata (including trash). Never resurrect the archive's trash.
            $prior = editorialJson($target,$path);
            $merged = editorialJson($staged[$path],$path);
            $keep = $exact ? editorialExcludedMeta($prior,$current) : $prior;
            foreach ($keep as $type=>$entries) {
                if (!isset($merged[$type])) $merged[$type] = $entries;
                else $merged[$type] += $entries;
            }
            if ($merged === $prior) { $plan['same'][] = $path; continue; }
            editorialStageMeta($staged[$path],$merged);
        }
        $kind = !isset($old[$path]) ? 'new' : ($old[$path] === $info ? 'same' : 'changed');
        $plan[$kind][] = $path;
    }
    foreach ($plan['changed'] as $path) {
        if (($files[$path]['group'] ?? '') !== 'shared' && $path !== EDITORIAL_META) continue;
        if ($path === EDITORIAL_META && !$exact) continue;
        $prior = editorialJson(dirname(__DIR__) . '/' . $path,$path);
        $next = editorialJson($staged[$path],$path);
        $entries = iterator_to_array(editorialLosses($prior,$next), false);
        if (!$entries) continue;
        $plan[$exact ? 'replace_shared' : 'conflicts'][] = $path;
        foreach ($entries as $entry) $plan['warnings'][] = t('backup.loss',['entry'=>$entry,'file'=>$path]);
    }
    // Exact replaces the whole supported set, including renamed pages and posts.
    if ($exact) return $plan;
    foreach ($incoming['refs']['pages'] as $key=>$id) {
        $existing = $current['refs']['pages'];
        if ((isset($existing[$key]) && $existing[$key] !== $id) ||
            (in_array($id,$existing,true) && ($existing[$key] ?? null) !== $id)) $plan['conflicts'][] = $key;
    }
    foreach ($incoming['refs']['newsIds'] ?? [] as $id=>$path) {
        if (($current['refs']['newsIds'][$id] ?? $path) !== $path) $plan['conflicts'][] = $path;
    }
    foreach ($incoming['refs']['posts'] ?? [] as $slug=>$path) {
        if (($current['refs']['posts'][$slug] ?? $path) !== $path) $plan['conflicts'][] = $path;
    }
    return $plan;
}

function editorialExcludedMeta(array $prior, array $current): array {
    if ($current['meta'] === null) return [];
    $active = json_decode($current['meta'], true, 512, JSON_THROW_ON_ERROR);
    foreach ($active as $type=>$records) {
        $prior[$type] = array_diff_key($prior[$type], $records);
        if (!$prior[$type]) unset($prior[$type]);
    }
    return $prior;
}

function editorialStageMeta(string $file, array $records): void {
    $json = json_encode($records, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    editorialCheck(strlen($json) <= 8388608 && file_put_contents($file,$json) === strlen($json));
}

function editorialRestore(ZipArchive $zip, string $source, ?string $confirmed, string $poolFile, bool $exact = false): array {
    @set_time_limit(300);
    $manifest = editorialReadManifest($zip);
    $media = $manifest['include_media'];
    if ($poolFile !== '') editorialCheck((editorialParseFilename($poolFile)['include_media'] ?? null) === $media);
    $root = dirname(__DIR__);
    $digest = hash_file('sha256', $source);
    editorialCheck($digest !== false);
    $result = ['profile'=>'editorial','safety'=>null];
    $locks = [];
    $review = function(array &$staged) use ($exact,$manifest,$media,$root,$digest,$confirmed,$poolFile,&$result,&$locks) {
        $current = editorialSnapshot($media);
        $plan = editorialPlan($manifest, $staged, $current, $exact);
        $revision = backupRevision([$digest,$poolFile,$current,$plan]);
        $result += $plan + ['revision'=>$revision];
        $changes = array_merge($plan['new'],$plan['changed']);
        if ($confirmed === null) return [];
        if ($revision !== $confirmed || $plan['conflicts']) throw new RuntimeException(t('backup.stale'));
        $affected = array_merge($changes,$plan['remove']);
        if (!$affected) return [];
        // Respect the same stable .lock files as the page, news and shared JSON writers.
        // Never create a live parent just to lock a potential new file.
        foreach ($affected as $entry) {
            if (!str_ends_with($entry,'.json') || !is_dir(dirname("$root/$entry"))) continue;
            $lockPath = nibblyRestoreTarget($root, $entry . '.lock');
            $lock = @fopen($lockPath,'c');
            if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException(t('backup.stale'));
            $locks[] = $lock;
        }
        $full = backupFullSnapshot();
        $policy = new NibblyProjectFiles($root);
        foreach (array_keys($full['files']) as $path) {
            if (backupRestoreDisposition($path, $policy) === 'reject-php') throw new RuntimeException(t('backup.safety'));
        }
        foreach (backupRestoreRequiredFiles() as $required) editorialCheck(isset($full['files'][$required]),$required);
        editorialCheck((bool)preg_grep('~^content/pages/[a-z]{2}_[a-z0-9_-]+\.json$~i',array_keys($full['files'])));
        foreach (array_diff($affected,$plan['new']) as $path) {
            if (!isset($full['files'][$path])) throw new RuntimeException(t('backup.safety'));
        }
        $size = $full['groups']['full']['bytes'];
        editorialCheck($size <= nibblyRestoreMaxBytes());
        backupSpace(2*$size + count($full['files'])*512);
        $safety = backupCreate('manual', null, $full);
        if (!$safety['ok']) throw new RuntimeException(t('backup.safety'));
        $result['safety'] = $safety['file'];
        if ($safety['size'] > nibblyRestoreMaxBytes()) throw new RuntimeException(t('backup.safety'));
        backupCheckRevision(editorialSnapshot($media), backupRevision($current));
        $expected = [];
        foreach ($affected as $path) {
            $expected[$path] = $current['manifest']['files'][$path]['sha256'] ?? null;
            if ($path === EDITORIAL_META && $current['metaRevision']) $expected[$path] = $current['metaRevision'];
        }
        return ['write'=>$changes, 'remove'=>$plan['remove'], 'expected'=>$expected];
    };
    try {
        $result['extracted'] = nibblyRestoreFiles($zip, array_keys($manifest['files']), $root, false, [], null, $review);
    } finally {
        foreach ($locks as $lock) fclose($lock);
    }
    if ($result['extracted']) {
        $caches = ['search-index.json','news/.index-cache.json'];
        if ($media) $caches = array_merge($caches,['media-dimensions.json','.media-listing-cache.json']);
        foreach ($caches as $cache) {
            $path = "$root/content/$cache";
            if (is_link(dirname($path)) || is_link($path) || (is_file($path) && !@unlink($path))) $result['warnings'][] = t('backup.cache');
        }
    }
    return $result;
}
