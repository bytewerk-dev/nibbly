<?php
if (!defined('NIBBLY_ADMIN_DIR')) { http_response_code(404); exit; }
require_once dirname(__DIR__,2) . '/includes/ai/seo-bulk.php';
if (!dashboardAiModuleEnabled() || !nibblyCopilotCan('suggestField') || !nibblySeoBulkOwner()) { http_response_code(403); jsonResponse(false,null,'Forbidden'); }
$readOnlyActions = ['load-seo-bulk-catalog', 'list-seo-bulk-jobs', 'load-seo-bulk-job'];
if (!in_array($action, $readOnlyActions, true) && !isAdmin()) { http_response_code(403); jsonResponse(false,null,'Forbidden'); }
$adminUser = (string)($_SESSION['admin_username'] ?? '');
try {
    if ($action==='load-seo-bulk-catalog') jsonResponse(true,nibblySeoBulkCatalog());
    if ($action==='list-seo-bulk-jobs') {
        $jobs=[];
        foreach (glob(nibblySeoBulkRoot().'/*.json') ?: [] as $file) {
            $job=json_decode((string)file_get_contents($file),true);
            if (is_array($job) && ($job['owner'] ?? '')===nibblySeoBulkOwner()) $jobs[]=['id'=>$job['id'],'updated'=>$job['updated'],'count'=>count($job['rows']),'task'=>$job['task'] ?? 'seo','states'=>array_count_values(array_column($job['rows'],'status'))];
        }
        usort($jobs,static fn($a,$b)=>strcmp($b['updated'],$a['updated'])); jsonResponse(true,array_slice($jobs,0,30));
    }
    if ($action==='seo-bulk-create') jsonResponse(true,nibblySeoBulkCreate(json_decode($_POST['keys'] ?? '[]',true,512,JSON_THROW_ON_ERROR),(string)($_POST['mode'] ?? 'missing'),json_decode($_POST['fields'] ?? '[]',true,512,JSON_THROW_ON_ERROR)));
    $id=(string)($_POST['id'] ?? $_GET['id'] ?? '');
    $lock=nibblyJsonLock(nibblySeoBulkPath($id));
    if (!$lock) throw new RuntimeException('Could not lock job');
    try {
        $job=nibblySeoBulkLoad($id);
        if (in_array($action, ['seo-bulk-batch', 'seo-bulk-step'], true) && session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if ($action==='seo-bulk-content') {
            $next=nibblySeoBulkCreateContent($job,json_decode($_POST['indexes'] ?? '[]',true,512,JSON_THROW_ON_ERROR));
            foreach ($job['rows'] as &$row) if (in_array($row['key'],array_column($next['rows'],'key'),true)) $row['contentJob']=$next['id'];
            unset($row); nibblySeoBulkStore($job); $job=$next;
        } elseif ($action==='seo-bulk-batch') nibblySeoBulkBatch($job,json_decode($_POST['indexes'] ?? '[]',true,512,JSON_THROW_ON_ERROR), $adminUser);
        elseif ($action==='seo-bulk-step') nibblySeoBulkStep($job,(int)($_POST['index'] ?? -1));
        elseif ($action==='seo-bulk-apply' || $action==='seo-bulk-select') {
            if (!nibblyCopilotCan('applyField')) throw new RuntimeException('Forbidden');
            if ($action==='seo-bulk-apply') nibblySeoBulkApply($job,(int)($_POST['index'] ?? -1));
            else {
                $selected=json_decode($_POST['selected'] ?? '[]',true,512,JSON_THROW_ON_ERROR);
                if (!is_array($selected)) throw new RuntimeException('Invalid selection');
                foreach ($job['rows'] as $i=>&$row) if (in_array($row['status'],['ready','save-error','applying'],true)) $row['selected']=in_array($i,$selected,true);
                unset($row);
                if (($job['task'] ?? '')==='content' && isset($_POST['changes'])) {
                    $choices=json_decode($_POST['changes'],true,512,JSON_THROW_ON_ERROR);
                    if (!is_array($choices)) throw new RuntimeException('Invalid text selection');
                    foreach ($job['rows'] as $i=>&$row) if (in_array($row['status'],['ready','save-error'],true)) {
                        foreach ($row['changes'] as &$change) $change['selected']=in_array($change['id'],$choices[$i] ?? [],true);
                        unset($change);
                        if (!array_filter($row['changes'],static fn($c)=>!empty($c['selected']))) $row['selected']=false;
                    }
                    unset($row);
                }
                nibblySeoBulkStore($job);
            }
        } elseif ($action==='seo-bulk-retry') {
            foreach ($job['rows'] as &$row) if (in_array($row['status'],['error','running'],true)) { $row['status']='pending'; unset($row['error']); }
            unset($row); nibblySeoBulkStore($job);
        }
    } finally { flock($lock,LOCK_UN); fclose($lock); }
    jsonResponse(true,$job);
} catch (Throwable $e) { jsonResponse(false,null,$e->getMessage()); }
