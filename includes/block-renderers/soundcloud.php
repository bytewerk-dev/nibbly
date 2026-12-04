<?php
/**
 * Block renderer: soundcloud
 * @param array $section Section data
 * @param bool $editable Whether in edit mode
 * @return string HTML output
 */

$html = '';
$scUrl = '';
$fallbackLink = '';

if (!empty($section['trackId'])) {
    $scUrl = 'https%3A//api.soundcloud.com/tracks/' . rawurlencode(trim((string)$section['trackId']));
} elseif (!empty($section['url'])) {
    $rawUrl = trim((string)$section['url']);
    $scheme = strtolower((string)parse_url($rawUrl, PHP_URL_SCHEME));
    $host = strtolower((string)parse_url($rawUrl, PHP_URL_HOST));
    if (in_array($scheme, ['http', 'https'], true) && ($host === 'soundcloud.com' || str_ends_with($host, '.soundcloud.com'))) {
        $scUrl = urlencode($rawUrl);
        $fallbackLink = $rawUrl;
    }
}

$esc = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

if ($scUrl !== '') {
    $embedSrc = 'https://w.soundcloud.com/player/?url=' . $scUrl . '&color=%233b82f6&inverse=true&auto_play=false&show_user=false';
    $title = trim((string)($section['title'] ?? ''));
    if ($editable) {
        $html .= '<div class="audio-embed audio-embed-soundcloud">' . "\n";
        if ($title !== '') {
            $html .= '    <div class="audio-embed__title">' . $esc($title) . '</div>' . "\n";
        }
        $html .= '    <iframe width="100%" height="120" scrolling="no" frameborder="no" allow="autoplay"' . "\n";
        $html .= '        src="' . $esc($embedSrc) . '">' . "\n";
        $html .= '    </iframe>' . "\n";
        $html .= '</div>' . "\n";
    } else {
        $GLOBALS['nibblyVideoRendered'] = true;
        $lang = $GLOBALS['currentLang'] ?? (defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en');
        $de = strtolower(explode('-', str_replace('_', '-', $lang))[0]) === 'de';
        $displayTitle = $title !== '' ? $title : 'SoundCloud';
        $button = $de ? 'SoundCloud-Audio laden' : 'Load SoundCloud audio';
        $notice = $de ? 'Erst beim Anklicken werden Daten an SoundCloud übertragen.' : 'Data is sent to SoundCloud only when you click to load the player.';
        $fallback = $de ? 'Audio direkt bei SoundCloud anhören' : 'Listen on SoundCloud';
        $html .= '<div class="video-container nb-video audio-embed audio-embed-soundcloud">' . "\n";
        $html .= '    <div class="nb-video-placeholder" data-nb-video-src="' . $esc($embedSrc) . '" data-nb-video-title="' . $esc($displayTitle) . '" data-nb-embed-height="120">' . "\n";
        $html .= '        <p class="nb-video-title">' . $esc($displayTitle) . '</p>' . "\n";
        $html .= '        <button type="button" class="nb-video-load" data-nb-video-load>' . $esc($button) . '</button>' . "\n";
        $html .= '        <p class="nb-video-notice">' . $esc($notice) . '</p>' . "\n";
        if ($fallbackLink !== '') {
            $html .= '        <noscript><p><a href="' . $esc($fallbackLink) . '" target="_blank" rel="noopener noreferrer">' . $esc($fallback) . '</a></p></noscript>' . "\n";
        }
        $html .= '    </div>' . "\n";
        $html .= '</div>' . "\n";
    }
} elseif ($editable) {
    $html .= '<div class="audio-embed audio-embed-placeholder">' . "\n";
    $html .= '    <span class="placeholder-text">Enter SoundCloud Track ID</span>' . "\n";
    $html .= '</div>' . "\n";
}

if ($editable) {
    // Title is editor-only metadata; expose as inline-editable label.
    $title = $section['title'] ?? '';
    $html .= '<p class="block-media-title block-media-title--editor-only">' . editableText($page, "sections.$index.title", $title) . '</p>' . "\n";
}

return $html;
