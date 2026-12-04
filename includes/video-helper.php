<?php
/** External video players are inert until explicitly activated by the visitor. */

function nibblyVideoSource(string $url): ?array {
    // Deliberately accept only canonical player URLs, never arbitrary iframe URLs.
    if (preg_match('~\Ahttps://www\.youtube-nocookie\.com/embed/([A-Za-z0-9_-]{11})\z~D', $url, $match)) {
        return ['provider' => 'YouTube', 'src' => $url, 'link' => 'https://www.youtube.com/watch?v=' . $match[1]];
    }
    if (preg_match('~\Ahttps://player\.vimeo\.com/video/([0-9]+)(?:\?h=([A-Za-z0-9]+))?\z~D', $url, $match)) {
        return ['provider' => 'Vimeo', 'src' => $url, 'link' => 'https://vimeo.com/' . $match[1] . (!empty($match[2]) ? '/' . $match[2] : '')];
    }
    return null;
}

/** Includes the responsive wrapper; usable by site modules for YouTube or Vimeo. */
function nibblyVideoPlaceholder(string $url, string $title = '', ?string $lang = null): string {
    $video = nibblyVideoSource($url);
    if (!$video) return '';
    $GLOBALS['nibblyVideoRendered'] = true;
    $lang = $lang ?? ($GLOBALS['currentLang'] ?? (defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en'));
    $de = strtolower(explode('-', str_replace('_', '-', $lang))[0]) === 'de';
    $provider = $video['provider'];
    $title = trim($title) !== '' ? $title : $provider . '-Video';
    $button = $de ? $provider . '-Video laden' : 'Load ' . $provider . ' video';
    $notice = $de ? 'Erst beim Anklicken werden Daten an ' . $provider . ' übertragen.' : 'Data is sent to ' . $provider . ' only when you click to load the video.';
    $fallback = $de ? 'Video direkt bei ' . $provider . ' ansehen' : 'Watch the video on ' . $provider;
    $esc = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return '<div class="video-container video-container-framed nb-video">'
        . '<div class="nb-video-placeholder" data-nb-video-src="' . $esc($url) . '" data-nb-video-title="' . $esc($title) . '">'
        . '<p class="nb-video-title">' . $esc($title) . '</p>'
        . '<button type="button" class="nb-video-load" data-nb-video-load>' . $esc($button) . '</button>'
        . '<p class="nb-video-notice">' . $esc($notice) . '</p>'
        . '<noscript><p><a href="' . $esc($video['link']) . '" target="_blank" rel="noopener noreferrer">' . $esc($fallback) . '</a></p></noscript>'
        . '</div></div>';
}
