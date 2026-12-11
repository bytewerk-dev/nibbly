<?php
/** External video players are inert until explicitly activated by the visitor. */

/**
 * Resolve a YouTube or Vimeo URL or video ID into an embed iframe URL.
 */
function nibblyResolveVideoEmbedUrl(string $raw): string {
    $val = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($val === '') {
        return '';
    }

    // Vimeo URL or vimeo:<id>
    if (preg_match('~^(?:(?:https?:)?//)?(?:www\.|player\.)?vimeo\.com/(?:video/|channels/[^/]+/|groups/[^/]+/videos/)?(\d{5,12})(?:/([a-f0-9]+))?(?:\?([^#]*))?(?:#.*)?$~i', $val, $m)
        || preg_match('~^vimeo:(\d{5,12})(?:/([a-f0-9]+))?$~i', $val, $m)) {
        $id = $m[1];
        $hash = $m[2] ?? '';
        if ($hash === '' && !empty($m[3])) {
            parse_str($m[3], $queryParams);
            if (!empty($queryParams['h']) && is_string($queryParams['h']) && preg_match('/^[a-f0-9]+$/i', $queryParams['h'])) {
                $hash = $queryParams['h'];
            }
        }
        return 'https://player.vimeo.com/video/' . $id . ($hash !== '' ? '?h=' . $hash . '&dnt=1' : '?dnt=1');
    }

    // YouTube URL or youtube:<id>
    if (preg_match('~(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~i', $val, $m)
        || preg_match('~^youtube:([A-Za-z0-9_-]{11})$~i', $val, $m)) {
        return 'https://www.youtube-nocookie.com/embed/' . $m[1];
    }

    // Bare YouTube ID fallback
    if (preg_match('/^[A-Za-z0-9_-]+$/', $val)) {
        return 'https://www.youtube-nocookie.com/embed/' . $val;
    }

    return '';
}

function nibblyVideoSource(string $url): ?array {
    // Deliberately accept only canonical player URLs, never arbitrary iframe URLs.
    if (preg_match('~\Ahttps://www\.youtube-nocookie\.com/embed/([A-Za-z0-9_-]{11})\z~D', $url, $match)) {
        return ['provider' => 'YouTube', 'id' => $match[1], 'src' => $url, 'link' => 'https://www.youtube.com/watch?v=' . $match[1]];
    }
    if (preg_match('~\Ahttps://player\.vimeo\.com/video/([0-9]+)(?:\?h=([A-Za-z0-9]+)(?:&dnt=1)?|\?dnt=1)?\z~D', $url, $match)) {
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
    $poster = '';
    if ($provider === 'YouTube') {
        $path = 'assets/images/youtube/' . $video['id'] . '.jpg';
        if (is_file(dirname(__DIR__) . '/' . $path)) {
            $poster = '<img class="nb-video-poster" src="' . $esc(($GLOBALS['basePath'] ?? '/') . $path) . '" alt="" loading="lazy">';
        }
    }
    return '<div class="video-container video-container-framed nb-video">'
        . '<div class="nb-video-placeholder" data-nb-video-src="' . $esc($url) . '" data-nb-video-title="' . $esc($title) . '">'
        . $poster . '<p class="nb-video-title">' . $esc($title) . '</p>'
        . '<button type="button" class="nb-video-load" data-nb-video-load>' . $esc($button) . '</button>'
        . '<p class="nb-video-notice">' . $esc($notice) . '</p>'
        . '<noscript><p><a href="' . $esc($video['link']) . '" target="_blank" rel="noopener noreferrer">' . $esc($fallback) . '</a></p></noscript>'
        . '</div></div>';
}

/**
 * Resolve a Spotify, Mixcloud or Dailymotion address into its canonical player.
 * Only these exact player URLs are ever written into a page.
 */
function nibblyEmbedSource(string $raw): ?array {
    $url = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if (preg_match('~\Ahttps?://open\.spotify\.com/(?:intl-[a-z-]+/)?(?:embed/)?(track|album|playlist|artist|episode|show)/([A-Za-z0-9]+)/?(?:[?#].*)?\z~iD', $url, $m)) {
        $kind = strtolower($m[1]);
        return ['provider' => 'Spotify', 'kind' => 'audio', 'height' => in_array($kind, ['track', 'episode'], true) ? 152 : 352,
            'src' => 'https://open.spotify.com/embed/' . $kind . '/' . $m[2], 'link' => 'https://open.spotify.com/' . $kind . '/' . $m[2]];
    }
    if (preg_match('~\Ahttps?://(?:www\.)?mixcloud\.com/([\w.-]+)/([\w.-]+)/?(?:[?#].*)?\z~iD', $url, $m)) {
        $feed = '/' . $m[1] . '/' . $m[2] . '/';
        return ['provider' => 'Mixcloud', 'kind' => 'audio', 'height' => 120,
            'src' => 'https://player-widget.mixcloud.com/widget/iframe/?hide_cover=1&light=0&feed=' . rawurlencode($feed), 'link' => 'https://www.mixcloud.com' . $feed];
    }
    if (preg_match('~\Ahttps?://(?:www\.)?dailymotion\.com/(?:embed/)?video/([A-Za-z0-9]+)(?:_[^/?#]*)?/?(?:[?#].*)?\z~iD', $url, $m)
        || preg_match('~\Ahttps?://dai\.ly/([A-Za-z0-9]+)/?\z~iD', $url, $m)) {
        return ['provider' => 'Dailymotion', 'kind' => 'video', 'height' => 0,
            'src' => 'https://www.dailymotion.com/embed/video/' . $m[1], 'link' => 'https://www.dailymotion.com/video/' . $m[1]];
    }
    return null;
}

/** Click-to-load placeholder for nibblyEmbedSource(); empty for anything else. */
function nibblyEmbedPlaceholder(string $url, string $title = '', ?string $lang = null): string {
    $embed = nibblyEmbedSource($url);
    if (!$embed) return '';
    $GLOBALS['nibblyVideoRendered'] = true;
    $lang = $lang ?? ($GLOBALS['currentLang'] ?? (defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en'));
    $de = strtolower(explode('-', str_replace('_', '-', $lang))[0]) === 'de';
    $provider = $embed['provider'];
    $video = $embed['kind'] === 'video';
    $title = trim($title) !== '' ? $title : $provider;
    $button = $de ? $provider . ($video ? '-Video laden' : '-Player laden') : 'Load ' . $provider . ($video ? ' video' : ' player');
    $notice = $de ? 'Erst beim Anklicken werden Daten an ' . $provider . ' übertragen.' : 'Data is sent to ' . $provider . ' only when you click to load the player.';
    $fallback = $de ? 'Direkt bei ' . $provider . ' öffnen' : 'Open on ' . $provider;
    $esc = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $class = $video ? 'video-container video-container-framed nb-video' : 'video-container nb-video nb-embed-audio';
    return '<div class="' . $class . '">'
        . '<div class="nb-video-placeholder" data-nb-video-src="' . $esc($embed['src']) . '" data-nb-video-title="' . $esc($title) . '"'
        . ($video ? '' : ' data-nb-embed-height="' . (int)$embed['height'] . '"') . '>'
        . '<p class="nb-video-title">' . $esc($title) . '</p>'
        . '<button type="button" class="nb-video-load" data-nb-video-load>' . $esc($button) . '</button>'
        . '<p class="nb-video-notice">' . $esc($notice) . '</p>'
        . '<noscript><p><a href="' . $esc($embed['link']) . '" target="_blank" rel="noopener noreferrer">' . $esc($fallback) . '</a></p></noscript>'
        . '</div></div>';
}
