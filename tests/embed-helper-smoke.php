<?php

declare(strict_types=1);

// nibblyResolveVideoEmbedUrl(), nibblyEmbedSource() and nibblyEmbedPlaceholder(): only
// canonical player URLs of the known providers leave the helper.

require dirname(__DIR__) . '/includes/video-helper.php';

function embedAssert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$videos = [
    'dQw4w9WgXcQ' => 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ',
    'https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10' => 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ',
    'https://youtu.be/dQw4w9WgXcQ' => 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ',
    'https://vimeo.com/1201457524' => 'https://player.vimeo.com/video/1201457524?dnt=1',
    'https://vimeo.com/1201457524/abc123def' => 'https://player.vimeo.com/video/1201457524?h=abc123def&dnt=1',
    'https://player.vimeo.com/video/1201457524?h=abc123def' => 'https://player.vimeo.com/video/1201457524?h=abc123def&dnt=1',
    'https://example.com/watch?v=dQw4w9WgXcQ' => '',
    'javascript:alert(1)' => '',
    '' => '',
];
foreach ($videos as $input => $expected) {
    $actual = nibblyResolveVideoEmbedUrl((string)$input);
    embedAssert($actual === $expected, "video {$input}: {$actual}");
    // Whatever the resolver returns must pass the placeholder's own allowlist.
    embedAssert($expected === '' || nibblyVideoSource($actual) !== null, "resolved video is accepted: {$actual}");
}

$embeds = [
    'https://open.spotify.com/track/4uLU6hMCjMI75M1A2tKUQC?si=x' => ['Spotify', 'https://open.spotify.com/embed/track/4uLU6hMCjMI75M1A2tKUQC', 152],
    'https://open.spotify.com/intl-de/album/1DFixLWuPkv3KT3TnV35m3' => ['Spotify', 'https://open.spotify.com/embed/album/1DFixLWuPkv3KT3TnV35m3', 352],
    'https://www.mixcloud.com/some.dj/a-show_01/' => ['Mixcloud', 'https://player-widget.mixcloud.com/widget/iframe/?hide_cover=1&light=0&feed=%2Fsome.dj%2Fa-show_01%2F', 120],
    'https://www.dailymotion.com/video/x8abc12_some-title' => ['Dailymotion', 'https://www.dailymotion.com/embed/video/x8abc12', 0],
    'https://dai.ly/x8abc12' => ['Dailymotion', 'https://www.dailymotion.com/embed/video/x8abc12', 0],
];
foreach ($embeds as $input => [$provider, $src, $height]) {
    $embed = nibblyEmbedSource($input);
    embedAssert($embed !== null && $embed['provider'] === $provider && $embed['src'] === $src && $embed['height'] === $height, "embed {$input}");
    $html = nibblyEmbedPlaceholder($input, '<Title>', 'de');
    embedAssert(str_contains($html, 'data-nb-video-src="' . htmlspecialchars($src, ENT_QUOTES) . '"'), "placeholder carries the player: {$input}");
    embedAssert(!str_contains($html, '<iframe') && !str_contains($html, '<Title>') && str_contains($html, '&lt;Title&gt;'), "placeholder is inert and escaped: {$input}");
}
foreach (['https://open.spotify.com/user/someone', 'https://evil.example/open.spotify.com/track/abc', 'https://www.mixcloud.com/onlyuser/',
          'https://open.spotify.com/track/abc"onload="x', "https://open.spotify.com/track/abc def", 'javascript:alert(1)', ''] as $bad) {
    embedAssert(nibblyEmbedSource($bad) === null && nibblyEmbedPlaceholder($bad) === '', "rejected: {$bad}");
}

echo "embed-helper-smoke: ok\n";
