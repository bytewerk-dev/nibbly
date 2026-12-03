<?php
/** Shared page identities, editorial hierarchy and content types. No URL-derived taxonomy. */
require_once __DIR__.'/page-path.php';
require_once dirname(__DIR__).'/admin/lang/i18n.php';
/** Site configuration can use a plain label or a language map. */
function nibblyDirectoryLabel($value, string $fallback=''): string {
    if (is_string($value)) return $value;
    if (!is_array($value)) return $fallback;
    return (string)($value[_nbAdminLang()] ?? $value['en'] ?? reset($value) ?: $fallback);
}
function nibblyPageTypes(): array {
    $types = [
        'page'=>['label'=>t('directory.page'),'newLabel'=>t('directory.new_page')],
        'section'=>['label'=>t('directory.section'),'newLabel'=>t('directory.new_section')],
    ];
    $file=dirname(__DIR__).'/content/content-types.json';
    $custom=is_file($file)?json_decode((string)file_get_contents($file),true):[];
    foreach(is_array($custom)?$custom:[] as $key=>$definition){
        if(!is_string($key)||!preg_match('/^[a-z][a-z0-9-]*$/D',$key)||!is_array($definition))continue;
        $definition['label']=nibblyDirectoryLabel($definition['label']??null,$key);
        $definition['newLabel']=nibblyDirectoryLabel($definition['newLabel']??null,t('directory.new_page'));
        foreach($definition['fieldLabels']??[] as $path=>$label)$definition['fieldLabels'][$path]=nibblyDirectoryLabel($label,$path);
        $types[$key]=$definition;
    }
    return $types;
}
/** Optional editorial groups affect the dashboard only, never public ancestry or URLs. */
function nibblyPageDirectoryGroups(): array {
    $file=dirname(__DIR__).'/content/page-directory-groups.json';
    $groups=is_file($file)?json_decode((string)file_get_contents($file),true):[];
    $result=[];
    foreach(is_array($groups)?$groups:[] as $group){
        if(!is_array($group)||!is_array($group['pages']??null))continue;
        $group['label']=nibblyDirectoryLabel($group['label']??null);
        $group['pages']=array_values(array_filter($group['pages'],'is_string'));
        if($group['label']!=='')$result[]=$group;
    }
    return $result;
}
function nibblyPageDirectory(?string $lang=null): array {
    $nodes=[];
    foreach(glob(dirname(__DIR__).'/content/pages/*.json')?:[] as $file){
        $key=basename($file,'.json');$parts=nibblyPageParseContentKey($key);
        if(!$parts||($lang!==null&&$parts['lang']!==$lang))continue;
        $data=json_decode((string)file_get_contents($file),true);if(!is_array($data))continue;
        $s=is_array($data['structure']??null)?$data['structure']:[];
        $id=is_string($data['siteId']??null)&&$data['siteId']!==''?$data['siteId']:$key;
        $nodes[$id]=['id'=>$id,'page'=>$key,'lang'=>$parts['lang'],'path'=>nibblyPageUrlPath($parts['lang'],$parts['path']), 'slug'=>$parts['path'],
            'title'=>$data['title']??$parts['path'],'label'=>($s['label']??'')?:($data['title']??$parts['path']),
            'parent'=>is_string($s['parent']??null)?$s['parent']:null,'relatedParents'=>array_values(array_filter(is_array($s['relatedParents']??null)?$s['relatedParents']:[],'is_string')), 'order'=>$s['order']??100,
            'contentType'=>$data['contentType']??'page','childType'=>$s['childType']??'page',
            'visibility'=>$data['visibility']['status']??'public','hidden'=>!empty($data['hidden'])||($data['published']??true)===false,
            'shortcut'=>!empty($s['shortcut']),'explicit'=>array_key_exists('structure',$data)];
    }
    // Unconfigured Nibbly sites continue to work: derive a provisional parent from existing paths.
    foreach($nodes as &$node){
        if($node['explicit'])continue;
        $parentPath=dirname($node['slug']);
        foreach($nodes as $candidate)if($candidate['lang']===$node['lang']&&$candidate['slug']===$parentPath)$node['parent']=$candidate['id'];
    }unset($node);
    return $nodes;
}
function nibblyPageDirectoryAncestors(array $nodes,string $id): array {
    $result=[];$seen=[];
    while(isset($nodes[$id])&&!isset($seen[$id])){$seen[$id]=true;$result[]=$id;$id=$nodes[$id]['parent']??'';}
    return array_reverse($result);
}
function nibblyPageStructureValidate(array $data,string $key): ?string {
    $parts=nibblyPageParseContentKey($key);if(!$parts)return null;
    $nodes=nibblyPageDirectory($parts['lang']);$id=$data['siteId']??$key;$s=$data['structure']??[];
    if(!is_array($s))return t('directory.invalid_structure');
    $type=$data['contentType']??'page';if(!is_string($type)||!isset(nibblyPageTypes()[$type]))return t('directory.unknown_type');
    $parent=$s['parent']??'';
    if(!is_string($parent))return t('directory.invalid_parent');
    if($parent!==''&&$parent!==null){
        if(!isset($nodes[$parent]))return t('directory.missing_parent');
        if(in_array($id,nibblyPageDirectoryAncestors($nodes,$parent),true))return t('directory.cycle');
    }
    if(!is_array($s['relatedParents']??[]))return t('directory.invalid_related');
    foreach($s['relatedParents']??[] as $related)if(!is_string($related)||!isset($nodes[$related])||in_array($id,nibblyPageDirectoryAncestors($nodes,$related),true))return t('directory.invalid_related');
    return null;
}
function nibblyPagePrepareNew(array $data,?string $parent,string $type=''): array {
    $nodes=nibblyPageDirectory($data['lang']);
    $data['siteId']='page-'.bin2hex(random_bytes(8));
    $data['structure']=['parent'=>$parent?:null,'relatedParents'=>[],'order'=>100];
    $defaultType = ($parent !== null && $parent !== '') ? ($nodes[$parent]['childType'] ?? 'page') : 'page';
    $data['contentType'] = $type ?: $defaultType;
    $definition=nibblyPageTypes()[$data['contentType']]??[];
    foreach($definition['defaults']??[] as $key=>$value)if(!in_array($key,['page','path','lang','siteId','structure','contentType','title'],true))$data[$key]=$value;
    if(!array_key_exists('sections',$data))$data['sections']=[['id'=>'intro','type'=>'text','title'=>'','content'=>'<p></p>']];
    return $data;
}

function nibblyPageInSection(array $nodes,string $id,string $section,bool $deep=true): bool {
    if(!isset($nodes[$id]))return false;
    $node=$nodes[$id];
    foreach(array_filter(array_merge([$node['parent']],$node['relatedParents'])) as $parent){
        if($parent===$section||($deep&&in_array($section,nibblyPageDirectoryAncestors($nodes,$parent),true)))return true;
    }
    return false;
}
