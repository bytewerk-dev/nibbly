<?php
/** Cache a local thumbnail for each supplied YouTube ID, without a visitor-side request. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$ids = array_values(array_unique(array_slice($argv, 1)));
if (!$ids || in_array('--help', $ids, true)) {
    fwrite(STDOUT, "Usage: php cli/youtube-posters.php VIDEO_ID [VIDEO_ID ...]\n");
    exit($ids ? 0 : 1);
}
foreach ($ids as $id) {
    if (!preg_match('/^[A-Za-z0-9_-]{11}$/D', $id)) {
        fwrite(STDERR, "Expected an 11-character YouTube video ID.\n");
        exit(1);
    }
}
$directory = dirname(__DIR__) . '/assets/images/youtube';
if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) exit(1);
$context = stream_context_create(['http' => ['timeout' => 12, 'follow_location' => false]]);
$errors = 0;
foreach ($ids as $id) {
    $target = $directory . '/' . $id . '.jpg';
    if (is_file($target)) { echo "$id already cached\n"; continue; }
    foreach (['maxresdefault', 'sddefault', 'hqdefault'] as $quality) {
        $bytes = @file_get_contents("https://i.ytimg.com/vi/$id/$quality.jpg", false, $context, 0, 4000001);
        $size = $bytes !== false && strlen($bytes) <= 4000000 ? @getimagesizefromstring($bytes) : false;
        if (!$size || $size[2] !== IMAGETYPE_JPEG || $size[0] < 300) continue;
        $temp = tempnam($directory, '.thumbnail-');
        if ($temp !== false) {
            if (file_put_contents($temp, $bytes) === strlen($bytes) && chmod($temp, 0644) && rename($temp, $target)) {
                echo "$id saved\n";
                continue 2;
            }
            @unlink($temp);
        }
        break;
    }
    fwrite(STDERR, "$id could not be cached\n");
    $errors++;
}
exit($errors ? 1 : 0);
