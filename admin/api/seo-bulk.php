<?php
if (!defined('NIBBLY_ADMIN_DIR')) { http_response_code(404); exit; }
require_once dirname(__DIR__,2) . '/includes/ai/seo-bulk.php';
if (!dashboardAiModuleEnabled() || !nibblyCopilotCan('suggestField') || !nibblySeoBulkOwner()) { http_response_code(403); jsonResponse(false,null,'Forbidden'); }
try {
    if ($action==='load-seo-bulk-catalog') jsonResponse(true,nibblySeoBulkCatalog());
    if ($action==='list-seo-bulk-jobs') {
        $jobs=[];
        foreach (glob(nibblySeoBulkRoot().'/*.json') ?: [] as $file) {
            $job=json_decode((string)file_get_contents($file),true);
            if (is_array($job) && ($job['owner'] ?? '')===nibblySeoBulkOwner()) $jobs[]=['id'=>$job['id'],'updated'=>$job['updated'],'count'=>count($job['rows']),'states'=>array_count_values(array_column($job['rows'],'status'))];
        }
        usort($jobs,static fn($a,$b)=>strcmp($b['updated'],$a['updated'])); jsonResponse(true,array_slice($jobs,0,30));
    }
    if ($action==='seo-bulk-create') jsonResponse(true,nibblySeoBulkCreate(json_decode($_POST['keys'] ?? '[]',true,512,JSON_THROW_ON_ERROR),(string)($_POST['mode'] ?? 'missing'),json_decode($_POST['fields'] ?? '[]',true,512,JSON_THROW_ON_ERROR)));
    $id=(string)($_POST['id'] ?? $_GET['id'] ?? '');
    $lock=nibblyJsonLock(nibblySeoBulkPath($id));
    if (!$lock) throw new RuntimeException('Could not lock job');
    try {
        $job=nibblySeoBulkLoad($id);
        if ($action==='seo-bulk-step') nibblySeoBulkStep($job,(int)($_POST['index'] ?? -1));
        elseif ($action==='seo-bulk-apply' || $action==='seo-bulk-select') {
            if (!nibblyCopilotCan('applyField')) throw new RuntimeException('Forbidden');
            if ($action==='seo-bulk-apply') nibblySeoBulkApply($job,(int)($_POST['index'] ?? -1));
            else {
                $selected=json_decode($_POST['selected'] ?? '[]',true,512,JSON_THROW_ON_ERROR);
                if (!is_array($selected)) throw new RuntimeException('Invalid selection');
                foreach ($job['rows'] as $i=>&$row) if (in_array($row['status'],['ready','save-error','applying'],true)) $row['selected']=in_array($i,$selected,true);
                unset($row); nibblySeoBulkStore($job);
            }
        } elseif ($action==='seo-bulk-retry') {
            foreach ($job['rows'] as &$row) if (in_array($row['status'],['error','running'],true)) { $row['status']='pending'; unset($row['error']); }
            unset($row); nibblySeoBulkStore($job);
        }
    } finally { flock($lock,LOCK_UN); fclose($lock); }
    jsonResponse(true,$job);
} catch (Throwable $e) { jsonResponse(false,null,$e->getMessage()); }
