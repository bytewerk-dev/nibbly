<?php
/** Both chat modes prepare the same review workflow; this tool never calls a model or writes content. */
require_once __DIR__ . '/nibbly-map.php';
function nibblySeoBulkTool(): array {
    return ['name'=>'prepare_bulk_seo','description'=>'Prepare bulk SEO for pages or news, optionally filtered by content type and language. Shows a link to the shared selection, generation and review workflow. It does NOT generate or save SEO yet. The user reviews the selection and starts generation there; each applied file gets a backup. Use this for requests to optimize SEO across many entries, instead of trying to edit protected SEO fields with generic tools.',
        'parameters'=>['type'=>'object','additionalProperties'=>false,'required'=>['kind'],'properties'=>[
            'kind'=>['type'=>'string','enum'=>['pages','news','all']],
            'mode'=>['type'=>'string','enum'=>['missing','rewrite'],'description'=>'Default missing: preserve existing SEO text.'],
            'contentType'=>['type'=>'string','maxLength'=>60,'pattern'=>'^[a-z0-9-]*$','description'=>'Optional page content type from the site catalogue.'],
            'lang'=>['type'=>'string','pattern'=>'^[a-z]{2}$'],
            'status'=>['type'=>'string','enum'=>['public','draft'],'description'=>'Optional; omit for all statuses.']
        ]]];
}
function nibblySeoBulkLink(array $args): array {
    $query=['seoBulk'=>'1'];
    $schema=nibblySeoBulkTool()['parameters']['properties'];
    foreach (['kind'=>'seoKind','mode'=>'seoMode','contentType'=>'seoType','lang'=>'seoLang','status'=>'seoStatus'] as $name=>$param) {
        if (!isset($args[$name])) continue;
        $value=$args[$name];
        if (!is_string($value) || strlen($value)>60 || (isset($schema[$name]['enum'])&&!in_array($value,$schema[$name]['enum'],true)) || (isset($schema[$name]['pattern'])&&!preg_match('~'.$schema[$name]['pattern'].'~D',$value))) throw new InvalidArgumentException('Invalid SEO selection');
        $query[$param]=$value;
    }
    $query['seoKind']=$query['seoKind']??'pages'; $query['seoMode']=$query['seoMode']??'missing';
    return ['id'=>'bulk_seo','title'=>t('seo_bulk.title_label'),'path'=>t('seo_bulk.title_label'),'url'=>nibblyMapDashboardUrl().'?'.http_build_query($query).'#'.($query['seoKind']==='news'?'news':'pages'),'note'=>t('seo_bulk.chat_note'),'restricted'=>false];
}
