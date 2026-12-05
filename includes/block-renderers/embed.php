<?php
/**
 * Block renderer: embed (Spotify, Mixcloud, Dailymotion)
 * @param array $section Section data
 * @param bool $editable Whether in edit mode
 * @return string HTML output
 */

require_once dirname(__DIR__) . '/video-helper.php';
$title = (string)($section['title'] ?? '');
// Visitors and editors both get the inert placeholder: nothing loads from the provider before a click.
$html = nibblyEmbedPlaceholder((string)($section['url'] ?? ''), $title);
if ($html === '' && $editable) {
    $html .= '<div class="audio-embed audio-embed-placeholder">' . "\n";
    $html .= '    <span class="placeholder-text">Enter a Spotify, Mixcloud or Dailymotion link</span>' . "\n";
    $html .= '</div>' . "\n";
}

if ($editable) {
    // Title is the placeholder heading; expose as inline-editable label.
    $html .= '<p class="block-media-title block-media-title--editor-only">' . editableText($page, "sections.$index.title", $title) . '</p>' . "\n";
}

return $html;
