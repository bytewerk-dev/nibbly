<?php
/** A live page/post card; title and image are inherited unless overridden. */
require_once dirname(__DIR__) . '/content-references.php';
$reference = is_array($section['reference'] ?? null) ? $section['reference'] : [];
$lang = $GLOBALS['currentLang'] ?? (defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en');
$item = nibblyResolveContentReference($reference, $lang);
if (!$item && !$editable) return '';
$escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$attrs = $editable ? ' data-page="'.$escape($page).'" data-nb-reference-field="sections.'.(int)$index.'.reference"' : '';
$html = '<div class="block-content-reference"'.$attrs.'>';
$html .= '<a class="block-content-reference__link" data-reference-link'.($item ? ' href="'.$escape($item['url']).'"' : '').'>';
$src = $item['image']['src'] ?? '';
if ($src !== '' || $editable) {
    $html .= '<img data-reference-image'.($src !== '' ? ' src="'.$escape($src).'"' : ' hidden').' alt="'.$escape($item['image']['alt'] ?? '').'" loading="lazy">';
}
$html .= '<span data-reference-title>'.$escape($item['title'] ?? t('reference.select')).'</span></a></div>';
return $html;
