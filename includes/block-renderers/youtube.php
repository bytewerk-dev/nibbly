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
$videoId = trim((string)($section['videoId'] ?? ''));
if (preg_match('/\A[A-Za-z0-9_-]{11}\z/D', $videoId)) {
    $html .= nibblyVideoPlaceholder('https://www.youtube-nocookie.com/embed/' . $videoId, $title);
} elseif ($editable) {
    $html .= '<div class="video-container video-container-placeholder">' . "\n";
    $html .= '    <span class="placeholder-text">Enter YouTube Video ID</span>' . "\n";
    $html .= '</div>' . "\n";
}

if ($editable) {
    // Title is editor-only metadata (not rendered for visitors today).
    // Expose as inline-editable label so admins don't need to open the modal.
    $html .= '<p class="block-media-title block-media-title--editor-only">' . editableText($page, "sections.$index.title", $title) . '</p>' . "\n";
}

return $html;
