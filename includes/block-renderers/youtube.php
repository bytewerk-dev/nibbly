<?php
/**
 * Block renderer: youtube
 * @param array $section Section data
 * @param bool $editable Whether in edit mode
 * @return string HTML output
 */

$html = '';
$title = $section['title'] ?? '';

require_once dirname(__DIR__) . '/video-helper.php';
$embedSrc = nibblyResolveVideoEmbedUrl((string)($section['videoId'] ?? ''));
// The placeholder checks the resolved address once more; an ID of the wrong length yields nothing.
$placeholder = $embedSrc !== '' ? nibblyVideoPlaceholder($embedSrc, $title) : '';
if ($placeholder !== '') {
    $html .= $placeholder;
} elseif ($editable) {
    $html .= '<div class="video-container video-container-placeholder">' . "\n";
    $html .= '    <span class="placeholder-text">Enter YouTube or Vimeo URL / ID</span>' . "\n";
    $html .= '</div>' . "\n";
}

if ($editable) {
    // Title is editor-only metadata (not rendered for visitors today).
    // Expose as inline-editable label so admins don't need to open the modal.
    $html .= '<p class="block-media-title block-media-title--editor-only">' . editableText($page, "sections.$index.title", $title) . '</p>' . "\n";
}

return $html;
