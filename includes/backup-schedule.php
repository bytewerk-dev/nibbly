<?php
/** Independent editorial policy. The existing cron entry points own the shared lock. */
function editorialConfig(): array {
    $full = backupConfig();
    $stored = $full['editorial'] ?? [];
    $destinations = $stored['destinations'] ?? [];
    // The initial WebDAV-only preview stored one explicit destination fingerprint.
    if (!isset($stored['destinations']) && !empty($stored['webdav'])) {
        $destinations = [$stored['webdav']];
        foreach (editorialDestinations() as $key=>$target) {
            if ($target['type'] !== 'webdav' || !empty($target['settings']['bearer_token'])) continue;
            $prior = backupRevision([$target['id'],$target['settings']['url'],$target['settings']['username'] ?? '',editorialSite()]);
            if ($prior === $stored['webdav']) $destinations = [$key];
        }
    }
    $defaults = backupDefaults();
    $retention = $defaults['retention'];
    foreach ($retention as $tier=>$keep) $retention[$tier] = max(0, (int)($stored['retention'][$tier] ?? $keep));
    return [
        'project_id'=>$stored['project_id'] ?? '',
        'enabled'=>($stored['enabled'] ?? false) === true,
        'include_media'=>($stored['include_media'] ?? true) === true,
        'interval_days'=>max(1, (int)($stored['interval_days'] ?? 1)),
        'retention'=>$retention,
        'storage_limit_mb'=>max(0,(int)($stored['storage_limit_mb'] ?? $defaults['storage_limit_mb'])),
        'destinations'=>$destinations,
        'delivery'=>$stored['delivery'] ?? $defaults['delivery'],
        'webdav'=>$stored['webdav'] ?? '',
        'last_run'=>$stored['last_run'] ?? null,
        'last_status'=>$stored['last_status'] ?? null,
        'last_message'=>$stored['last_message'] ?? null,
    ];
}

function editorialFolder(): string {
    return 'editorial/' . editorialSite();
}

function editorialGrant(array $settings): string {
    return $settings['grant_id'] ?? backupRevision([$settings['access_token'] ?? '',$settings['refresh_token'] ?? '']);
}

/** Replacing a destination or reconnecting a cloud account requires fresh consent. */
function editorialDestinations(): array {
    $targets = [];
    $providers = backupRemoteProviders();
    $configured = backupConfig()['remote_targets'];
    $counts = array_count_values(array_column($configured,'id'));
    foreach ($configured as $target) {
        if (!$target['enabled'] || $counts[$target['id']] !== 1) continue;
        $type = $target['type'];
        $settings = $target['settings'];
        $url = $type === 'webdav' ? ($settings['url'] ?? '') : ($settings['endpoint'] ?? '');
        if (($type === 'webdav' || $url !== '') && (!preg_match('~^https://|^http://127\.0\.0\.1:\d+/~i', $url)
            || strpbrk($url, '?#') !== false || parse_url($url, PHP_URL_USER) !== null)) continue;
        $identity = [];
        foreach (array_diff($providers[$type]['fields'], $providers[$type]['secret_fields']) as $field) {
            $identity[$field] = $settings[$field] ?? '';
        }
        if (in_array($type,['google_drive','onedrive','dropbox'],true)) $identity['grant'] = editorialGrant($settings);
        if ($type === 'webdav') $identity['bearer'] = $settings['bearer_token'] ?? '';
        $key = backupRevision([$target['id'],$type,$identity,editorialFolder()]);
        $targets[$key] = $target;
    }
    return $targets;
}

function editorialStatus(): array {
    $config = editorialConfig();
    $list = editorialList();
    return $config + [
        'count'=>count($list), 'total_bytes'=>array_sum(array_column($list,'size')),
        'target_ids'=>array_map(fn($t)=>$t['id'], editorialDestinations()),
        'targets'=>array_map(fn($t)=>$t['name'], editorialDestinations()),
        'folder'=>editorialFolder(),
    ];
}

function editorialSaveSchedule(array $fields): void {
    $patch = [];
    if (isset($fields['project_id'])) {
        $id = $fields['project_id'];
        editorialCheck(is_string($id) && ($id === '' || preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{2,63}$/D',$id)));
        $patch['project_id'] = $id;
    }
    foreach (['enabled','include_media'] as $key) {
        editorialCheck(in_array($fields[$key] ?? null, ['true','false'], true));
        $patch[$key] = $fields[$key] === 'true';
    }
    foreach (['interval_days'=>365,'storage_limit_mb'=>10000000,'daily'=>365,'weekly'=>52,'monthly'=>60,'yearly'=>20] as $key=>$max) {
        $value = filter_var($fields[$key] ?? null, FILTER_VALIDATE_INT);
        editorialCheck($value !== false && $value >= ($key === 'interval_days' ? 1 : 0) && $value <= $max);
        if (in_array($key,['interval_days','storage_limit_mb'],true)) $patch[$key] = $value;
        else $patch['retention'][$key] = $value;
    }
    editorialCheck(!$patch['enabled'] || array_sum($patch['retention']) > 0);
    $targets = editorialDestinations();
    $selected = json_decode($fields['destinations'] ?? '[]', true, 4, JSON_THROW_ON_ERROR);
    editorialCheck(is_array($selected) && array_is_list($selected));
    if (!empty($fields['webdav'])) {
        editorialCheck(!$selected && ($targets[$fields['webdav']]['type'] ?? '') === 'webdav');
        $selected[] = $fields['webdav'];
    }
    foreach ($selected as $key) editorialCheck(is_string($key) && isset($targets[$key]));
    $patch['destinations'] = array_values(array_unique($selected));
    if (isset($fields['delivery'])) $patch['delivery'] = backupDelivery($fields['delivery'],$selected);
    if (editorialConfig()['webdav'] !== '') $patch['webdav'] = '';
    editorialCheck(backupSaveConfig(['editorial'=>$patch]));
}

function editorialDue(array $config, int $now): bool {
    if (!$config['enabled']) return false;
    $last = strtotime($config['last_run'] ?? '') ?: 0;
    return !$last || date('Y-m-d',$now) >= date('Y-m-d',strtotime('+' . $config['interval_days'] . ' days',$last));
}

function editorialTier(int $now, array $retention): string {
    $list = editorialList();
    foreach (['yearly'=>'Y','monthly'=>'Ym','weekly'=>'oW','daily'=>'Ymd'] as $tier=>$format) {
        if (!$retention[$tier]) continue;
        foreach ($list as $entry) {
            if ($entry['tier'] === $tier && date($format,$entry['mtime']) === date($format,$now)) continue 2;
        }
        return $tier;
    }
    return '';
}

/**
 * Upload only to explicitly selected targets. Never invoke full status or remote pruning.
 * Try remaining destinations even if an earlier transfer failed.
 */
function editorialUpload(string $file, ?string $targetId = null, bool $automatic = false): array {
    $path = backupPoolPath($file);
    $parsed = editorialParseFilename($file);
    editorialCheck($parsed && $path && filesize($path) <= nibblyRestoreMaxBytes());
    // An operator may have copied a ZIP into this pool under the wrong name.
    $zip = new ZipArchive();
    editorialCheck($zip->open($path, ZipArchive::CHECKCONS) === true);
    try {
        $manifest = editorialReadManifest($zip, false);
        editorialCheck($parsed['include_media'] === $manifest['include_media']);
    } finally { $zip->close(); }
    backupVerifyPayload($path, $manifest['files'], EDITORIAL_MANIFEST);
    $targets = editorialDestinations();
    $results = [];
    $config = editorialConfig();
    $targets = array_intersect_key($targets,array_flip($config['destinations']));
    $order = $automatic ? backupDeliveryOrder($config['delivery'],$config['destinations']) : $config['destinations'];
    if ($automatic && !$order) return [];
    foreach ($order as $key) {
        $target = $targets[$key] ?? null;
        if ($targetId !== null && ($target['id'] ?? null) !== $targetId) continue;
        $ok = false;
        try {
            editorialCheck($target !== null);
            $before = $target['settings'];
            backupRemoteRefreshTarget($target);
            if ($before !== $target['settings']) editorialCheck(backupSaveRemoteTarget($target));
            $ok = backupRemoteUpload($path, $target, true)['ok'];
        } catch (Throwable $e) {
            // Provider responses can contain authorization data.
        }
        $results[] = ['name'=>$target['name'] ?? '—','ok'=>$ok,'message'=>$ok ? 'OK' : t('backup.remote_failed')];
        if ($automatic && $config['delivery']['mode'] === 'fallback' && $ok) break;
    }
    if (!$results) throw new RuntimeException(t('backup.remote_failed'));
    return $results;
}

function editorialScheduledRun(int $now, bool $upload): ?array {
    $config = editorialConfig();
    if (!editorialDue($config,$now)) return null;
    $tier = editorialTier($now,$config['retention']);
    if (!$tier) return null;
    $created = null;
    $deleted = [];
    $status = 'error';
    try {
        $created = backupCreateSelected(['profile'=>'editorial','include_media'=>$config['include_media']], $tier, $now);
        $recovered = false;
        if ($upload && ($config['destinations'] || $config['delivery']['mode'] === 'fallback')) {
            $results = editorialUpload($created['file'],null,true);
            $recovered = $config['delivery']['mode'] === 'fallback' && !empty($results[1]['ok']);
            $failed = array_filter($results,fn($r)=>!$r['ok']);
            if ($failed && !$recovered) throw new RuntimeException(t('backup.remote_failed'));
        }
        $deleted = backupPrune('editorial');
        $message = $created['file'];
        $status = in_array($message, $deleted, true) ? 'error' : 'success';
        if ($status === 'error') $message = t('backup.space');
        elseif ($created['incomplete']) {
            $status = 'warning';
            $message .= ' · ' . implode(' · ',array_slice($created['warnings'],0,5));
        }
    } catch (Throwable $e) {
        // A provider error can contain credentials or server response text.
        $message = $created ? t('backup.remote_failed') : ($e instanceof RuntimeException ? $e->getMessage() : t('backup.invalid'));
    }
    if (!empty($recovered) && $status !== 'error') {
        $status = 'warning';
        $message .= ' · ' . t('backup.reserve') . ' · ' . $results[1]['name'];
    } elseif (!empty($failed)) $message .= ' · ' . implode(', ',array_column($failed,'name'));
    editorialCheck(backupSaveConfig(['editorial'=>['last_run'=>date('c',$now),'last_status'=>$status,'last_message'=>$message]]));
    return ['ok'=>$status!=='error','message'=>$message,'deleted'=>$deleted];
}

/** No new schedule means exactly the old full runner. Full always has priority. */
function backupScheduledRun(int $now, bool $upload = true): array {
    $full = backupConfig();
    $editorial = editorialConfig();
    $result = [];
    if (!empty($full['enabled'])) {
        $trigger = $full['editorial']['last_joint_trigger'] ?? 0;
        if ($editorial['enabled'] && $trigger && $now >= $trigger && $now - $trigger < 60) return ['skipped'=>true];
        $result = backupRun($now,null,$upload);
        if ($editorial['enabled'] && $result['created']['ok']) {
            backupSaveConfig(['editorial'=>['last_joint_trigger'=>$now]]);
        }
    }
    $extra = editorialScheduledRun($now,$upload);
    if ($extra !== null) $result['editorial'] = $extra;
    return $result;
}

/** Full backups use destination IDs, editorial backups use the explicitly approved fingerprints. */
function backupDelivery($raw, array $allowed): array {
    $delivery = json_decode($raw,true);
    $mode = $delivery['mode'] ?? null;
    editorialCheck(in_array($mode,['all','local','fallback'],true));
    $primary = $reserve = '';
    if ($mode === 'fallback') {
        $primary = $delivery['primary'] ?? '';
        $reserve = $delivery['reserve'] ?? '';
        editorialCheck(is_string($primary) && is_string($reserve) && $primary !== $reserve
            && in_array($primary,$allowed,true) && in_array($reserve,$allowed,true));
    }
    return compact('mode','primary','reserve');
}

function backupDeliveryOrder(array $delivery, array $selected): array {
    return match ($delivery['mode']) {
        'all'=>$selected,
        'local'=>[],
        // An unavailable primary counts as a failure. Never substitute an unrelated target.
        'fallback'=>[$delivery['primary'],$delivery['reserve']],
    };
}
