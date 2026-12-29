<?php
if (!defined('NIBBLY_ADMIN_DIR')) { http_response_code(404); exit; }
require_once __DIR__.'/../../includes/element-transfer.php';
require_once __DIR__.'/../../includes/json-store.php';

function nbTemplateOwnerExists(string $owner): bool {
    if ($owner==='dev_admin') return !empty($_SESSION['nibbly_dev_login']);
    static $users=null;
    $users ??= array_column(loadUsers()['users'],null,'id');
    return isset($users[$owner]);
}

function nbTemplateRecord(string $path,string $user): array {
    $record = is_file($path) ? json_decode((string)file_get_contents($path),true,32) : null;
    if (!is_array($record) || !is_string($record['owner'] ?? null) || !nbTemplateOwnerExists($record['owner'])
        || !is_array($record['element'] ?? null) || !is_string($record['revision'] ?? null) || ($record['owner'] !== $user && empty($record['shared']))) {
        nbElementFail('unavailable');
    }
    return $record;
}

function nbTemplateCurrent(string $path,string $user): array {
    $record = nbTemplateRecord($path,$user);
    if (!hash_equals($record['revision'],(string)($_POST['templateRevision'] ?? ''))) {
        http_response_code(409);
        nbElementFail('changed');
    }
    return $record;
}

function nbTemplateManager(array $record,string $user): bool {
    return $record['owner']===$user && (empty($record['shared']) || isAdmin());
}

function nbTransferAction(): array {
    $user = (string)($_SESSION['admin_user_id'] ?? '');
    if ($user==='') nbElementFail('unavailable');
    $dir=dirname(__DIR__,2).'/content/element-templates';
    $op=$_POST['op'] ?? '';
    $id=$_POST['templateId'] ?? '';
    $features=nbElementFeatures();
    if (!in_array(true,$features,true) || (!$features['templates'] && ($id!=='' || !in_array($op,['preview','check'],true)))) {
        nbElementFail('unavailable');
    }
    if (!is_string($id) || ($id!=='' && !preg_match('/^[a-f0-9]{32}$/D',$id))) nbElementFail('invalid');
    $path=$dir.'/'.$id.'.json';
    if ($op==='library') {
        $items=[];
        foreach (glob($dir.'/*.json') ?: [] as $file) {
            try { $row=nbTemplateRecord($file,$user); }
            catch (InvalidArgumentException $e) { continue; }
            $row['canEdit']=nbTemplateManager($row,$user);
            unset($row['owner']);
            $items[]=$row;
        }
        usort($items,static fn($a,$b)=>strcmp($b['updated'],$a['updated']));
        return ['items'=>$items,'share'=>isAdmin()];
    }
    if ($op==='check' || $op==='preview') {
        $item=$id!=='' ? nbTemplateCurrent($path,$user)['element'] : nbElementRead((string)($_POST['json'] ?? ''));
        if ($op==='preview') return nbElementPrepare($item,nbElementRead((string)($_POST['target'] ?? '')));
        nbElementValidate($item);
        return ['element'=>$item,'share'=>isAdmin()];
    }
    if (!in_array($op,['save','delete'],true)) nbElementFail('invalid');
    if ($op==='save') {
        $item=nbElementRead((string)($_POST['json'] ?? ''));
        nbElementValidate($item);
        $name=trim((string)($_POST['name'] ?? ''));
        $description=trim((string)($_POST['description'] ?? ''));
        $tags=trim((string)($_POST['tags'] ?? ''));
        if ($name==='' || mb_strlen($name)>100 || mb_strlen($description)>500 || mb_strlen($tags)>200) nbElementFail('invalid');
        $shared=($_POST['shared'] ?? '')==='1';
        if ($shared && !isAdmin()) nbElementFail('unavailable');
    }
    $lock=nibblyJsonLock($dir.'/library');
    if (!$lock) nbElementFail('storage');
    try {
        if ($id!=='') {
            $old=nbTemplateCurrent($path,$user);
            if (!nbTemplateManager($old,$user)) nbElementFail('unavailable');
        }
        if ($op==='delete') {
            if ($id==='' || !unlink($path)) nbElementFail('storage');
            return ['deleted'=>true];
        }
        foreach (glob($dir.'/*.json') ?: [] as $file) {
            if ($file===$path) continue;
            $other=json_decode((string)file_get_contents($file),true,32);
            if (($other['owner'] ?? '')===$user && mb_strtolower($other['name'])===mb_strtolower($name)) nbElementFail('nameUsed');
        }
        if ($id==='') $id=bin2hex(random_bytes(16));
        $now=gmdate('c');
        $record=['id'=>$id,'owner'=>$user,'name'=>$name,'description'=>$description,'tags'=>$tags,
            'shared'=>$shared,'created'=>$old['created'] ?? $now,'updated'=>$now,
            'revision'=>bin2hex(random_bytes(16)),'element'=>$item];
        if (!nibblyJsonAtomicWrite($dir.'/'.$id.'.json',$record)) nbElementFail('storage');
        return ['id'=>$id];
    } finally { flock($lock,LOCK_UN); fclose($lock); }
}
try {
    jsonResponse(true,nbTransferAction());
} catch (InvalidArgumentException $e) {
    jsonResponse(false,null,$e->getMessage());
}
