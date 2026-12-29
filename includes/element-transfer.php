<?php
/** Portable editor elements. Only trusted, registered types decide what can be stored. */
require_once __DIR__ . '/content-loader.php';
require_once __DIR__ . '/html-sanitizer.php';

const NB_ELEMENT_LIMIT = 524288;
const NB_ELEMENT_BLOCKS = ['text','heading','quote','list','image','gallery','card','divider','spacer','audio','youtube','soundcloud','embed'];
const NB_ELEMENT_POST = ['text','image','gallery','divider','spacer','heading','quote','list'];

// Installation-level switches. Disabling a tool never changes the stored page format.
function nbElementFeatures(): array {
    $enabled = !defined('NIBBLY_ELEMENT_TRANSFER') || NIBBLY_ELEMENT_TRANSFER;
    return [
        'duplicate'=>$enabled && (!defined('NIBBLY_ELEMENT_DUPLICATE') || NIBBLY_ELEMENT_DUPLICATE),
        'clipboard'=>$enabled && (!defined('NIBBLY_ELEMENT_CLIPBOARD') || NIBBLY_ELEMENT_CLIPBOARD),
        'templates'=>$enabled && (!defined('NIBBLY_ELEMENT_TEMPLATES') || NIBBLY_ELEMENT_TEMPLATES),
    ];
}

function nbElementEditorOptions(): string {
    return htmlspecialchars(json_encode(nbElementFeatures() + ['blocks'=>NB_ELEMENT_BLOCKS]), ENT_QUOTES);
}

function nbElementFail(string $key, string $field = ''): never {
    throw new InvalidArgumentException(t('transfer.' . $key) . ($field !== '' ? ' (' . mb_substr($field, 0, 100) . ')' : ''));
}

function nbElementRead(string $json): array {
    if (strlen($json) > NB_ELEMENT_LIMIT) nbElementFail('size');
    try { $value = json_decode($json, true, 24, JSON_THROW_ON_ERROR); }
    catch (JsonException $e) { nbElementFail('invalid'); }
    if (!is_array($value)) nbElementFail('invalid');
    return $value;
}

// Sites explicitly opt a typed list into transfer. No inference from field names.
function nbElementLists(): array {
    $lists = ['gallery' => [
        'key'=>'images', 'type'=>'gallery-image', 'label'=>t('block.image'),
        'fields'=>array_map(static fn($key)=>['key'=>$key, 'type'=>$key === 'src' ? 'image' : 'input'], ['src','alt','caption','credit']),
    ]];
    foreach (getBlockTypes() as $name => $block) {
        $spec = $block['itemList'] ?? [];
        if (empty($block['siteModule']) || !is_string($spec['type'] ?? null)
            || !preg_match('/^[a-z][a-z0-9-]{0,62}$/D', $spec['type']) || !isset($spec['fields'],$spec['key'])
            || !is_file(dirname(__DIR__).'/templates/blocks/'.$name.'.php')) continue;
        if (in_array($spec['type'],array_column($lists,'type'),true)) nbElementFail('invalid',$spec['type']);
        foreach ($spec['fields'] as $i=>$field) {
            if (($field['type'] ?? '')==='image') $spec['fields'][$i]['object']=true;
        }
        $lists[$name] = $spec;
    }
    return $lists;
}

function nbElementOnly(array $values, array $allowed): void {
    foreach ($values as $key => $_) {
        if (!is_string($key) || !in_array($key,$allowed,true) || in_array($key,['prototype','__proto__','constructor'],true)) {
            nbElementFail('invalidField',(string)$key);
        }
    }
}

function nbElementMedia(string $value, string $kind): void {
    if ($value === '') return;
    if (nibblySanitizeMediaSrc($value)!==$value || preg_match('/[<>\x00-\x1f]/',$value)) nbElementFail('media',$value);
    if (preg_match('~^https?://~i',$value) && filter_var($value,FILTER_VALIDATE_URL)) return;
    if (!preg_match('~^/?assets/~',$value)) nbElementFail('media',$value);
    $path = rawurldecode((string)parse_url($value,PHP_URL_PATH));
    $folder = ['image'=>'images','audio'=>'audio','document'=>'documents','video'=>'videos'][$kind];
    $relative = ltrim($path,'/');
    $base = realpath(dirname(__DIR__).'/assets/'.$folder);
    if (!$base || !str_starts_with($relative,'assets/'.$folder.'/') || str_contains($relative,'..')
        || str_starts_with($value,'//') || strpbrk($value,"\0\\") !== false || strpbrk($path,"\0\\") !== false
        || !is_file($file=dirname(__DIR__).'/'.$relative) || !str_starts_with((string)realpath($file),$base.'/')) {
        nbElementFail('media',$value);
    }
}

function nbElementField($value, array $def, string $key): void {
    $kind = $def['type'] ?? 'input';
    if ($kind === 'image' && !empty($def['object'])) {
        if (!is_array($value)) nbElementFail('invalidField',$key);
        nbElementOnly($value,['src','alt']);
        if (!is_string($value['src'] ?? null) || !is_string($value['alt'] ?? '')) nbElementFail('invalidField',$key);
        nbElementMedia($value['src'],'image');
        return;
    }
    if ($kind === 'checkbox') {
        if (!is_bool($value)) nbElementFail('invalidField',$key);
        return;
    }
    if (!is_string($value) && !(($def['number'] ?? false) && is_int($value))) nbElementFail('invalidField',$key);
    if ($kind === 'select' && !in_array((string)$value,array_map('strval',array_column($def['options'] ?? [],'value')),true)) {
        nbElementFail('invalidField',$key);
    }
    if ($kind === 'wysiwyg') {
        // DOMDocument can serialize non-breaking spaces literally. Compare only
        // this equivalent encoding and keep the original markup in the copy.
        $normalizeSpaces = static fn(string $html): string => str_replace(
            ['&nbsp;', '&#160;', '&#xa0;', '&#xA0;'], "\u{00A0}", $html
        );
        if ($normalizeSpaces(sanitizeHtml($value)) !== $normalizeSpaces($value)
            || preg_match('/<[^>]+\s(?:id|name)\s*=/i',$value)) nbElementFail('html',$key);
        // The rich HTML sanitizer serializes attributes with double quotes.
        preg_match_all('/\s(?:src|poster|href)="([^"]+)"/i',$value,$links);
        foreach ($links[1] as $link) {
            $url=html_entity_decode($link,ENT_QUOTES|ENT_HTML5,'UTF-8');
            if (preg_match('~^/?assets/(images|audio|videos|documents)/~',$url,$match)) {
                nbElementMedia($url,rtrim($match[1],'s'));
            }
        }
    } elseif (is_string($value) && preg_match('/<\/?[a-z][^>]*>/i',$value)) nbElementFail('invalidField',$key);
    if (in_array($kind,['image','audio'],true)) nbElementMedia($value,$kind);
    if (!empty($def['documentPicker'])) nbElementMedia($value,'document');
    if (($kind === 'url' || $key === 'url') && $value !== ''
        && (nibblySanitizeHref($value) !== $value || !preg_match('~^(?:https?://|/(?!/)|#)~i',$value)
            || preg_match('/[\x00-\x1f\\\\]/',$value))) nbElementFail('invalidField',$key);
}

function nbElementFields(array $data, array $fields, array $extra=[]): void {
    $names = ['hidden'];
    foreach ($fields as $field) {
        $path = explode('.',$field['key']);
        $names[] = $path[0];
        $cursor = $data;
        foreach ($path as $key) {
            if (!is_array($cursor)) nbElementFail('invalidField',$field['key']);
            if (!array_key_exists($key,$cursor)) {
                if (!empty($field['required'])) nbElementFail('invalidField',$field['key']);
                continue 2;
            }
            $cursor = $cursor[$key];
        }
        nbElementField($cursor,$field,$field['key']);
    }
    nbElementOnly($data,array_merge($names,$extra));
    if (array_key_exists('hidden',$data) && !is_bool($data['hidden'])) nbElementFail('invalidField','hidden');
    foreach ($data as $key=>$nested) {
        if (!is_array($nested) || in_array($key,$extra,true)) continue;
        $keys = [];
        foreach ($fields as $field) {
            if (str_starts_with($field['key'],$key.'.')) $keys[] = substr($field['key'],strlen($key)+1);
        }
        if ($keys) nbElementOnly($nested,$keys);
    }
}

function nbElementCheckList(array $items,array $spec): void {
    if (!array_is_list($items) || count($items) < ($spec['min'] ?? 0) || count($items)>($spec['max'] ?? 500)) nbElementFail('limit');
    foreach ($items as $item) {
        if (!is_array($item)) nbElementFail('invalid');
        nbElementFields($item,$spec['fields']);
        if ($spec['type']==='gallery-image' && empty($item['src'])) nbElementFail('media','src');
    }
}

function nbElementCheckBlock(string $type,array $data): void {
    $def = getBlockTypes()[$type] ?? null;
    $spec = nbElementLists()[$type] ?? null;
    if (!$def || (!$spec && !in_array($type,NB_ELEMENT_BLOCKS,true))) nbElementFail('unknown',$type);
    if ($spec && $type!=='gallery') {
        nbElementFields($data,[],['data']);
        $body = $data['data'] ?? null;
        if (!is_array($body)) nbElementFail('invalid');
        $layout = $def['layoutFields'] ?? [];
        foreach ($layout as &$field) $field['key']=preg_replace('/^data\./','',$field['key']);
        unset($field);
        nbElementFields($body,$layout,[$spec['key']]);
        $items = $body[$spec['key']] ?? null;
        if (!is_array($items)) nbElementFail('invalid');
        nbElementCheckList($items,$spec);
        return;
    }
    if ($type==='gallery') {
        nbElementOnly($data,['images','layout','columns','hidden']);
        if (!in_array($data['layout'] ?? 'column',['column','grid','natural','full'],true)
            || (isset($data['columns']) && !in_array($data['columns'],[2,3,4,5,'2','3','4','5'],true))
            || !is_array($data['images'] ?? null) || (isset($data['hidden']) && !is_bool($data['hidden']))) nbElementFail('invalid');
        nbElementCheckList($data['images'],$spec);
        return;
    }
    $fields = $def['fields'] ?? [];
    if ($type==='card') $fields[]=['key'=>'alt','type'=>'input'];
    if ($type==='image') $fields[]=['key'=>'lightbox','type'=>'checkbox'];
    nbElementFields($data,$fields);
    foreach (['text'=>'content','heading'=>'text','quote'=>'text','image'=>'src','list'=>'content'] as $name=>$key) {
        if ($type===$name && !is_string($data[$key] ?? null)) nbElementFail('invalidField',$key);
    }
}

function nbElementValidate(array $item): void {
    nbElementOnly($item,['format','version','kind','type','typeVersion','language','data']);
    if (($item['format'] ?? '')!=='nibbly' || ($item['version'] ?? 0)!==1 || ($item['typeVersion'] ?? 0)!==1) nbElementFail('version');
    if (!is_string($item['language'] ?? null) || !preg_match('/^[a-zA-Z-]{2,15}$/D',$item['language'])
        || !is_array($item['data'] ?? null) || !is_string($item['type'] ?? null)) nbElementFail('invalid');
    if (($item['kind'] ?? '')==='block') {
        nbElementCheckBlock($item['type'],$item['data']);
        return;
    }
    if (($item['kind'] ?? '')!=='item') nbElementFail('invalid');
    foreach (nbElementLists() as $spec) {
        if ($spec['type']!==$item['type']) continue;
        nbElementCheckList([$item['data']],array_replace($spec,['min'=>1,'max'=>1]));
        return;
    }
    nbElementFail('unknown',$item['type']);
}

function nbElementDestination(string $type,array $target): void {
    $area = $target['area'] ?? '';
    if ($area==='page') {
        if (($target['native'] ?? false) === true) nbElementFail('native');
        if (!isset($target['parent']) && !in_array($type,['card','project'],true) && in_array($target['left'] ?? '',['card','project'],true)
            && in_array($target['right'] ?? '',['card','project'],true)) nbElementFail('grid');
        return;
    }
    $allowed = match ($area) {
        'post'=>array_merge(NB_ELEMENT_POST,['audio','youtube','soundcloud','embed']),
        'aside'=>NB_ELEMENT_POST,
        'post-inline'=>['text','image','gallery','divider','spacer','audio','youtube'],
        'aside-inline'=>['text','image','gallery','divider','spacer'],
        default=>[],
    };
    if (!in_array($type,$allowed,true)) nbElementFail('incompatible',$type);
}

/** Return a validated insertion candidate. Wrapping is always shown in the confirmation. */
function nbElementPrepare(array $item,array $target): array {
    nbElementValidate($item);
    $type = $item['type'];
    $data = $item['data'];
    $wrap = false;
    $lists = nbElementLists();
    if (isset($target['parent'])) {
        if (!is_string($target['parent'])) nbElementFail('invalid');
        $spec = $lists[$target['parent']] ?? null;
        if (!$spec || $item['kind']!=='item' || $type!==$spec['type']) nbElementFail('incompatible',$type);
        if (!is_int($target['count'] ?? null) || $target['count']<0 || $target['count']>=($spec['max'] ?? 500)) nbElementFail('limit');
        nbElementDestination($target['parent'],$target);
        return ['value'=>$data,'wrap'=>false];
    }
    if ($item['kind']==='item') {
        $parent = array_search($type,array_map(fn($spec)=>$spec['type'],$lists),true);
        if ($parent===false || empty($lists[$parent]['allowWrap'])) nbElementFail('incompatible',$type);
        $spec=$lists[$parent];
        $body=getBlockTypes()[$parent]['defaults']['data'] ?? [];
        $body[$spec['key']]=[$data];
        $data=['data'=>$body];
        $type=$parent;
        nbElementCheckBlock($type,$data);
        $wrap=true;
    }
    nbElementDestination($type,$target);
    return ['value'=>['id'=>'nbcopy_'.bin2hex(random_bytes(10)),'type'=>$type]+$data,'wrap'=>$wrap];
}

// Recheck only newly copied blocks and explicitly edited lists. Existing legacy
// content keeps its original save path, including unsupported/custom fields.
function nbElementValidateSave(array $document,array $previous,bool $post=false): void {
    $parents = nbElementRead((string)($_POST['element_parents'] ?? '[]'));
    if (!array_is_list($parents) || count(array_filter($parents,'is_string'))!==count($parents)) nbElementFail('invalid');
    $parents = array_fill_keys($parents,true);
    foreach ($post ? ['sections','aside'] : ['sections'] as $field) {
        $old=[];
        foreach ((array)($previous[$field] ?? []) as $block) {
            if (is_string($block['id'] ?? null)) $old[$block['id']]=$block;
        }
        $sections = $document[$field] ?? [];
        if (!is_array($sections)) continue;
        $sections=array_values($sections);
        $counts=array_count_values(array_filter(array_column($sections,'id'),'is_string'));
        foreach ($sections as $i=>$section) {
            if (!is_array($section)) continue;
            $id=$section['id'] ?? '';
            if (!is_string($id)) continue;
            $new = str_starts_with($id,'nbcopy_') && !isset($old[$id]);
            if (!$new && (!isset($parents[$id]) || ($old[$id] ?? null)===$section)) continue;
            if (($counts[$id] ?? 0)!==1 || !is_string($section['type'] ?? null)) nbElementFail('invalid');
            $type=$section['type'];
            nbElementDestination($type, ['area'=>$post ? ($field==='aside' ? 'aside':'post') : 'page',
                'native'=>($previous['editorLayout'] ?? '')==='native' || ($document['editorLayout'] ?? '')==='native',
                'parent'=>$new ? null : $type,
                'left'=>$sections[$i-1]['type'] ?? '', 'right'=>$sections[$i+1]['type'] ?? '']);
            unset($section['type'],$section['id']);
            nbElementCheckBlock($type,$section);
        }
    }
}
