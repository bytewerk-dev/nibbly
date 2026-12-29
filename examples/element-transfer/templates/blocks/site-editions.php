<?php
$def = getBlockTypes()['site-editions'];
$spec = $def['itemList'];
$key = 'sections.'.$index.'.data.items';
$attrs = editableListAttrs($page,$key,$def['defaults']['data']['items'][0],$spec);
if ($attrs) $attrs .= ' data-edit-as-item';
$columns = min(4,max(2,(int)($section['data']['columns'] ?? 3)));
$html = '<div class="edition-grid" style="--columns:'.$columns.'"'.$attrs.'>';
$escape = fn($text)=>htmlspecialchars((string)$text, ENT_QUOTES);
foreach ($section['data']['items'] ?? [] as $i=>$item) {
    if (!$attrs && !empty($item['hidden'])) continue;
    $src = nibblySanitizeHref($item['cover']['src'] ?? '');
    $pdf = nibblySanitizeHref($item['pdf']['href'] ?? '');
    $image = !$pdf || ($item['coverAction'] ?? 'pdf')==='lightbox';
    $html .= '<article class="edition"'.editableListGroupItemAttrs($page,$key,$i,$spec).'>';
    if ($src) $html .= '<a href="'.$escape($image?$src:$pdf).'"'.($image?' data-lightbox':'').'><img src="'.$escape($src).'" alt="'.$escape($item['cover']['alt'] ?? '').'"'.contentBindAttrs($page,$key.'.'.$i.'.cover','image').'></a>';
    $html .= '<h3'.contentBindAttrs($page,$key.'.'.$i.'.title').'>'.$escape($item['title'] ?? '').'</h3>';
    $html .= '<div'.contentBindAttrs($page,$key.'.'.$i.'.description','html').'>'.sanitizeHtml($item['description'] ?? '').'</div>';
    if ($pdf) $html .= '<a class="edition-read" href="'.$escape($pdf).'"'.contentBindAttrs($page,$key.'.'.$i.'.pdf.text').'>'.$escape($item['pdf']['text'] ?? 'PDF').'</a>';
    $html .= '</article>';
}
return $html.'</div>';
