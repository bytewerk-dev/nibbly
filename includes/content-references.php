<?php
/** Portable content-reference catalog. JSON stores an identity, never a copied destination URL. */
require_once __DIR__ . '/page-directory.php';
require_once __DIR__ . '/news-helper.php';

function nibblyReferenceImage($image, string $alt = ''): array {
    $image = is_array($image) ? $image : ['src' => (string)$image, 'alt' => $alt];
    $src = (string)($image['src'] ?? '');
    if ($src !== '' && !preg_match('~^(?:/(?!/)|https?://)~i', $src)) $src = '';
    return ['src' => $src, 'alt' => (string)($image['alt'] ?? $alt)];
}

function nibblyContentReferenceCatalog(?string $lang = null): array {
    static $cache = [];
    $lang = $lang ?: (defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en');
    if (isset($cache[$lang])) return $cache[$lang];
    $root = dirname(__DIR__);
    $adapter = is_file(__DIR__ . '/site-content-references.php') ? require __DIR__ . '/site-content-references.php' : null;
    $items = []; $categories = []; $nodes=nibblyPageDirectory($lang);
    foreach (glob($root . '/content/pages/*.json') ?: [] as $file) {
        $key = basename($file, '.json');
        $parsed = nibblyPageParseContentKey($key);
        if (!$parsed || $parsed['lang'] !== $lang) continue;
        $data = json_decode((string)file_get_contents($file), true);
        if (!is_array($data) || !empty($data['hidden']) || ($data['published'] ?? true) === false || in_array($data['visibility']['status'] ?? 'public', ['private','draft'], true)) continue;
        $image = nibblyReferenceImage(($data['image'] ?? '') ?: ($data['hero']['image'] ?? ''), $data['imageAlt'] ?? '');
        $item = ['id'=>'page:' . ($data['siteId'] ?? $key), 'page'=>$key, 'kind'=>'page', 'pageType'=>(string)($data['contentType'] ?? 'page'), 'title'=>(string)($data['title'] ?? $key), 'url'=>nibblyPageUrlPath($lang,$parsed['path']), 'image'=>$image, 'fit'=>'cover', 'position'=>'50% 50%', 'categories'=>[], 'directSections'=>[]];
        $node=$nodes[$data['siteId']??$key]??null;
        if($node){
            foreach(array_filter(array_merge([$node['parent']],$node['relatedParents'])) as $parent){
                $item['directSections'][]='section:'.$parent;
                foreach(nibblyPageDirectoryAncestors($nodes,$parent) as $ancestor){
                    if($nodes[$ancestor]['slug']==='home')continue;
                    $id='section:'.$ancestor;
                    $categories[$id]=['id'=>$id,'label'=>$nodes[$ancestor]['label'],'kind'=>'page','taxonomy'=>'section','parent'=>$nodes[$ancestor]['parent'] ? 'section:'.$nodes[$ancestor]['parent'] : null,'order'=>$nodes[$ancestor]['order']];$item['categories'][]=$id;
                }
            }
        }
        $item['categories']=array_values(array_unique($item['categories']));
        foreach ((array)($data['categories'] ?? []) as $category) {
            if (!is_string($category)) continue;
            $id = 'page-category:' . $category; $categories[$id] = ['id'=>$id,'label'=>$category,'kind'=>'page','taxonomy'=>'page-category']; $item['categories'][]=$id;
        }
        if (is_callable($adapter)) $item = $adapter($item, $data, $categories);
        $items[] = $item;
    }
    $names = json_decode((string)@file_get_contents($root . '/content/news-categories.json'), true)['categories'] ?? [];
    $names = array_column($names, 'name', 'slug');
    foreach (nibblyNewsPostMetaIndex() as $post) {
        if (($post['lang'] ?? $lang) !== $lang || !nibblyNewsIsPublic($post) || ($post['published'] ?? true) === false || ($post['status'] ?? '') === 'draft') continue;
        $ids = [];
        foreach ((array)($post['categories'] ?? []) as $category) {
            if (!is_string($category)) continue;
            $id = 'news-category:' . $category; $categories[$id]=['id'=>$id,'label'=>$names[$category] ?? $category,'kind'=>'news','taxonomy'=>'news-category']; $ids[]=$id;
        }
        $items[] = ['id'=>'news:' . ($post['id'] ?? $post['slug']), 'kind'=>'news', 'pageType'=>'', 'title'=>(string)($post['title'] ?? ''), 'url'=>nibblyNewsUrl($post,$lang), 'image'=>nibblyReferenceImage($post['image'] ?? '',$post['imageAlt'] ?? ''), 'fit'=>'cover', 'position'=>'50% 50%', 'categories'=>$ids];
    }
    foreach ($categories as &$category) {
        if (($category['taxonomy'] ?? '') === 'section' && !isset($categories[$category['parent'] ?? ''])) $category['parent']=null;
    } unset($category);
    usort($items, fn($a,$b)=>strnatcasecmp($a['title'],$b['title']));
    uasort($categories, fn($a,$b)=>strnatcasecmp($a['label'],$b['label']));
    return $cache[$lang] = ['items'=>$items, 'categories'=>array_values($categories), 'contentTypes'=>nibblyPageTypes()];
}

function nibblyResolveContentReference(array $reference, ?string $lang = null): ?array {
    foreach (nibblyContentReferenceCatalog($lang)['items'] as $item) {
        if ($item['id'] !== ($reference['target'] ?? '')) continue;
        if (trim((string)($reference['titleOverride'] ?? '')) !== '') $item['title'] = $reference['titleOverride'];
        $image = nibblyReferenceImage($reference['imageOverride'] ?? '');
        if ($image['src'] !== '') { $item['image']=$image; $item['fit']='cover'; $item['position']='50% 50%'; }
        return $item;
    }
    return null;
}
