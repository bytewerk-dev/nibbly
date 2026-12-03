<?php
/** Persistent, owner-scoped SEO and content review jobs with verified per-file backups. */
require_once dirname(__DIR__) . '/page-tools.php';
require_once dirname(__DIR__) . '/news-helper.php';
const NIBBLY_SEO_BULK_FIELDS = ['title', 'description', 'ogTitle', 'ogDescription', 'answerSummary'];
function nibblySeoBulkOwner(): string { return (string)($_SESSION['admin_user_id'] ?? $_SESSION['admin_username'] ?? ''); }
function nibblySeoBulkRoot(): string { return nibblyCopilotContentRoot() . '/ai-agent/seo-jobs'; }
function nibblySeoBulkPath(string $id): string {
    if (!preg_match('/^seo_[a-f0-9]{24}$/D', $id)) throw new RuntimeException('Invalid job');
    return nibblySeoBulkRoot() . '/' . $id . '.json';
}
function nibblySeoBulkStore(array &$job): void {
    $job['updated'] = date('c');
    if (!nibblyJsonAtomicWrite(nibblySeoBulkPath($job['id']), $job)) throw new RuntimeException('Could not save job');
}
function nibblySeoBulkContentPath(string $key): string {
    if (!str_starts_with($key,'news:')) return nibblyCopilotContentPath($key);
    if (!preg_match('/^news:([a-z0-9]+(?:-[a-z0-9]+)*)$/D',$key,$m)) return '';
    foreach (glob(nibblyCopilotContentRoot().'/news/*.json') ?: [] as $file) {
        $data=json_decode((string)file_get_contents($file),true);
        if (($data['id'] ?? '')===$m[1]) return $file;
    }
    return '';
}
function nibblySeoBulkCatalog(): array {
    // All owner-scoped jobs, not just the 30 most recent shown in the resume list.
    $planned = [];
    foreach (glob(nibblySeoBulkRoot().'/*.json') ?: [] as $file) {
        $job = json_decode((string)file_get_contents($file), true);
        if (!is_array($job) || ($job['owner'] ?? '') !== nibblySeoBulkOwner() || ($job['task'] ?? 'seo') !== 'seo') continue;
        $fields = array_values(array_intersect((array)($job['fields'] ?? []), NIBBLY_SEO_BULK_FIELDS));
        foreach ($job['rows'] ?? [] as $row) {
            if (!is_string($row['key'] ?? null)) continue;
            $mode = ($job['mode'] ?? 'missing') === 'rewrite' ? 'rewrite' : 'missing';
            $planned[$row['key']][$mode] = array_values(array_unique(array_merge($planned[$row['key']][$mode] ?? [], $fields)));
        }
    }
    $out = [];
    foreach (['pages', 'news'] as $kind) foreach (glob(nibblyCopilotContentRoot() . '/' . $kind . '/*.json') ?: [] as $file) {
        $data = json_decode((string)file_get_contents($file), true);
        if (!is_array($data)) continue;
        $key = $kind === 'news' ? 'news:' . ($data['id'] ?? '') : basename($file, '.json');
        if ($kind === 'pages' && preg_match('/^(?:[a-z]{2}_)?(?:header|footer|sidebar)$/D', $key)) continue;
        if (!isset($data['title']) || ($kind==='pages' && nibblyCopilotContentPath($key)!==$file) || ($kind==='news' && !preg_match('/^news:[a-z0-9]+(?:-[a-z0-9]+)*$/D',$key))) continue;
        $parts=$kind==='pages' ? nibblyPageParseContentKey($key) : null;
        $url=$kind==='news' ? nibblyNewsUrl($data) : ($parts ? nibblyPageUrlPath($parts['lang'],$parts['path']) : '');
        $out[] = ['seoPlanned'=>$planned[$key] ?? new stdClass(), 'url'=>$url, 'key'=>$key, 'kind'=>$kind, 'title'=>(string)$data['title'], 'type'=>$kind === 'news' ? 'news' : ($data['contentType'] ?? 'page'),
            'lang'=>$data['lang'] ?? (preg_match('/^([a-z]{2})_/', $key, $m) ? $m[1] : SITE_LANG_DEFAULT),
            'status'=>$kind === 'news'
                ? (!empty($data['hidden']) ? 'draft' : 'public')
                : (($data['published'] ?? true) === false
                    ? 'draft'
                    : (is_array($data['visibility'] ?? null) ? ($data['visibility']['status'] ?? 'public') : ($data['visibility'] ?? 'public')))];
    }
    usort($out, static fn($a,$b)=>strnatcasecmp($a['title'],$b['title']));
    return $out;
}
function nibblySeoBulkCreate(array $keys, string $mode, array $fields): array {
    if (!$keys || count($keys)>50 || !in_array($mode,['missing','rewrite'],true) || !$fields || array_diff($fields,NIBBLY_SEO_BULK_FIELDS)) throw new RuntimeException('Invalid selection');
    // Detect installation/storage problems before spending time and tokens on a large job.
    if ((!is_dir(BACKUP_PATH) && !@mkdir(BACKUP_PATH,0755,true)) || !is_writable(BACKUP_PATH)) throw new RuntimeException('Backup directory is not writable; no suggestions were generated');
    $catalog = array_column(nibblySeoBulkCatalog(), null, 'key');
    $job = ['id'=>'seo_' . bin2hex(random_bytes(12)), 'owner'=>nibblySeoBulkOwner(), 'created'=>date('c'), 'mode'=>$mode, 'fields'=>array_values(array_unique($fields)), 'rows'=>[]];
    foreach (array_unique($keys) as $key) {
        if (!is_string($key) || !isset($catalog[$key])) throw new RuntimeException('Content not found');
        $file = nibblySeoBulkContentPath($key); $bytes = file_get_contents($file);
        $data = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
        $job['rows'][] = array_merge($catalog[$key], ['revision'=>hash('sha256',$bytes),'before'=>$data['seo'] ?? [],'status'=>'pending','selected'=>false]);
    }
    nibblySeoBulkStore($job); return $job;
}
function nibblySeoBulkLoad(string $id): array {
    $file=nibblySeoBulkPath($id);
    $job=is_file($file)?json_decode((string)file_get_contents($file),true):null;
    if (!is_array($job) || !hash_equals((string)$job['owner'], nibblySeoBulkOwner())) throw new RuntimeException('Job not found');
    return $job;
}
function nibblySeoBulkStep(array &$job, int $index): void {
    if (!isset($job['rows'][$index])) throw new RuntimeException('Invalid row');
    $row=&$job['rows'][$index];
    if ($row['status'] !== 'pending') return;
    $row['status']='running'; nibblySeoBulkStore($job); // durable marker: an interrupted provider call is never repeated silently
    $row=nibblySeoBulkGenerateRow($job,$row);
    nibblySeoBulkStore($job);
}
/** Pure row generation: workers never write jobs or page files. */
function nibblySeoBulkGenerateRow(array $job, array $row): array {
    try {
        $file=nibblySeoBulkContentPath($row['key']);
        if (!$file || !is_file($file)) throw new RuntimeException('Content not found');
        $bytes=file_get_contents($file);
        if (!hash_equals($row['revision'],hash('sha256',$bytes))) { $row['status']='conflict'; return $row; }
        $data=json_decode($bytes,true,512,JSON_THROW_ON_ERROR);
        if (($job['task'] ?? '')==='content') return nibblySeoBulkContentSuggestion($row,$data);
        $fields=[];
        foreach ($job['fields'] as $field) if ($job['mode']==='rewrite' || trim((string)($data['seo'][$field] ?? ''))==='') $fields[]=$field;
        if (!$fields) { $row['status']='skipped'; return $row; }
        $suggestion=nibblyPageToolsSuggestSeo($row['key'],$data,[],null,$fields);
        $row['proposal']=[];
        foreach ($fields as $field) {
            if (!isset($suggestion['seo'][$field]) || trim($suggestion['seo'][$field])==='') throw new RuntimeException('Incomplete SEO suggestion');
            if (($data['seo'][$field] ?? '') !== $suggestion['seo'][$field]) $row['proposal'][$field]=$suggestion['seo'][$field];
        }
        $row['notes']=$suggestion['notes']; $row['truncated']=$suggestion['truncated'];
        $row['status']=$row['proposal']?'ready':'skipped'; $row['selected']=!!$row['proposal'];
    } catch (Throwable $e) { $row['status']='error'; $row['error']=$e->getMessage(); }
    return $row;
}
function nibblySeoBulkApply(array &$job, int $index): void {
    if (!isset($job['rows'][$index])) throw new RuntimeException('Invalid row');
    $row=&$job['rows'][$index];
    if (empty($row['selected']) || !in_array($row['status'],['ready','applying','save-error'],true)) return;
    $file=nibblySeoBulkContentPath($row['key']);
    if (!$file || !is_file($file)) { $row['status']='conflict'; nibblySeoBulkStore($job); return; }
    $lock=nibblyJsonLock($file);
    if ($lock===false) throw new RuntimeException('Could not lock content');
    try {
        $revision=nibblyJsonRevision($file);
        // Recover a successful write whose final job acknowledgement was interrupted.
        if (isset($row['afterRevision']) && hash_equals($row['afterRevision'],$revision)) { $row['status']='applied'; return; }
        if (!hash_equals($row['revision'],$revision)) { $row['status']='conflict'; return; }
        // Preserve object/array shapes in untouched fields (notably empty metadata objects).
        $data=(array)json_decode((string)file_get_contents($file),false,512,JSON_THROW_ON_ERROR);
        if (($job['task'] ?? '')==='content') {
            $changes=array_values(array_filter($row['changes'] ?? [],static fn($c)=>!empty($c['selected'])));
            if (!$changes) throw new RuntimeException('No text changes selected');
            $original=json_decode((string)file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
            $edited=nibblyPageToolsApplyReview($original,$changes);
            $segments=nibblyPageToolsSegments($original);
            foreach ($changes as $change) {
                $path=$segments[$change['id']]['path'];
                nibblySeoBulkSetPreservingShape($data,explode('.',$path),getNestedValue($edited,$path));
            }
        } else {
            $data['seo']=(array)($data['seo'] ?? []);
            foreach ($row['proposal'] as $field=>$value) {
                if (!in_array($field,$job['fields'],true) || !in_array($field,NIBBLY_SEO_BULK_FIELDS,true)) throw new RuntimeException('Invalid SEO field');
                $data['seo'][$field]=$value;
            }
        }
        $data['lastModified']=date('c');
        $row['backup']=nibblyPageToolsBackup($file,$data,$row['kind']==='news');
        $row['afterRevision']=hash('sha256',json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
        $row['status']='applying'; nibblySeoBulkStore($job);
        if (!nibblyJsonAtomicWrite($file,$data)) throw new RuntimeException('Error saving');
        $row['status']='applied'; unset($row['error']);
    } catch (Throwable $e) { $row['status']='save-error'; $row['error']=$e->getMessage(); }
    finally { flock($lock,LOCK_UN); fclose($lock); nibblySeoBulkStore($job); }
}

require_once __DIR__ . '/seo-bulk-content.php';
require_once __DIR__ . '/seo-bulk-parallel.php';
