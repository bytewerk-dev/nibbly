<?php

declare(strict_types=1);

// Post index (content/news/.index-cache.json): loadNewsPosts() filters and pages on it and reads only
// the returned posts in full; the index follows added, changed and removed post files.

$root = dirname(__DIR__);
$site = sys_get_temp_dir() . '/nibbly-news-index-' . bin2hex(random_bytes(4));
mkdir($site . '/content/news', 0755, true);
mkdir($site . '/admin/lang', 0755, true);
register_shutdown_function(static fn() => exec('rm -rf ' . escapeshellarg($site)));
exec('cp -R ' . escapeshellarg($root . '/includes') . ' ' . escapeshellarg($site . '/'));
exec('cp -R ' . escapeshellarg($root . '/admin/lang/.') . ' ' . escapeshellarg($site . '/admin/lang/'));
@unlink($site . '/includes/nav-config.php');

function check(bool $condition, string $message): void {
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
}

function writePost(string $date, string $slug, array $extra = []): string {
    global $site;
    $post = $extra + ['id' => $date . '-' . $slug, 'slug' => $slug, 'lang' => 'en', 'title' => 'Post ' . $slug, 'date' => $date,
        'excerpt' => 'Short ' . $slug, 'sections' => [['id' => 's1', 'type' => 'text', 'content' => '<p>Body of ' . $slug . '</p>']],
        'gallery' => [['src' => '/assets/images/' . $slug . '.webp', 'caption' => 'Gallery ' . $slug]], 'categories' => ['a'], 'hidden' => false];
    $file = $site . '/content/news/' . $date . '-' . $slug . '.json';
    file_put_contents($file, json_encode($post));
    return $file;
}

define('SITE_LANG_DEFAULT', 'en');
$SITE_LANGUAGES = ['en' => 'English'];
file_put_contents($site . '/content/settings.json', json_encode(['news' => ['urlPattern' => '/news/{slug}', 'perPage' => 2]]));
for ($i = 1; $i <= 5; $i++) writePost(sprintf('2026-01-%02d', $i), 'post-' . $i, ['tags' => ['t' . ($i % 2)]]);
writePost('2026-02-01', 'hidden-one', ['hidden' => true]);
writePost('2026-01-06', 'no-excerpt', ['excerpt' => '']);

require_once $site . '/includes/content-loader.php';
require_once $site . '/includes/feed.php';

// Cache schema changes must invalidate old metadata even when source posts did not change.
$files = glob($site . '/content/news/*.json');
$legacySignature = count($files) . ':' . max(array_map('filemtime', $files)) . ':' . array_sum(array_map('filesize', $files));
file_put_contents($site . '/content/news/.index-cache.json', json_encode(['signature'=>$legacySignature, 'posts'=>[['title'=>'stale old schema']]]));

// The index holds metadata only and is written to disk
$index = nibblyNewsPostMetaIndex();
check(count($index) === 7, 'index lists every post file');
check(!isset($index[0]['sections']) && !isset($index[0]['gallery']) && isset($index[0]['title'], $index[0]['_file']), 'index rows carry metadata, not text');
$cacheFile = $site . '/content/news/.index-cache.json';
check(is_file($cacheFile), 'index cached on disk');
check(count(glob($site . '/content/news/*.json')) === 7, 'the cache file is not listed as a post');

// Results are whole posts, as before
$page = loadNewsPosts(0, 'en', ['page' => 1, 'withTotal' => true]);
check($page['total'] === 6 && array_column($page['posts'], 'slug') === ['no-excerpt', 'post-5'], 'filtering and paging on the index');
check(($page['posts'][1]['sections'][0]['content'] ?? '') === '<p>Body of post-5</p>' && ($page['posts'][1]['gallery'][0]['caption'] ?? '') === 'Gallery post-5', 'returned posts are complete');
check(!isset($page['posts'][0]['_file']), 'no internal file name in results');
check(array_column(loadNewsPosts(0, 'en', ['tag' => 't0']), 'slug') === ['post-4', 'post-2'], 'tag filter on the index');
check(nibblyNewsTagCounts('en') === ['t1' => 3, 't0' => 2], 'tag counts from the index');
$found = nibblyNewsFindPost('post-3', 'en');
check(($found['sections'][0]['content'] ?? '') === '<p>Body of post-3</p>' && !isset($found['_file']), 'find by slug returns the whole post');
check(nibblyNewsFindPost('hidden-one', 'en') === null, 'hidden posts stay hidden');
$timeline = renderNewsTimeline('en', ['showContent' => false]);
check(str_contains($timeline, 'Gallery post-1') || str_contains($timeline, 'post-1.webp'), 'timeline keeps gallery images');
$feed = nibblyNewsFeedXml('en');
check(str_contains($feed, 'Short post-5') && str_contains($feed, 'Body of no-excerpt'), 'feed descriptions as before, body text without an excerpt');

// A changed file (same second, other size), a new and a removed post rebuild the index
$file = $site . '/content/news/2026-01-02-post-2.json';
$mtime = filemtime($file);
$changed = json_decode((string)file_get_contents($file), true);
$changed['title'] = 'Renamed post with a longer title';
file_put_contents($file, json_encode($changed));
touch($file, $mtime);
check(in_array('Renamed post with a longer title', array_column(nibblyNewsPostMetaIndex(true), 'title'), true), 'change within the same second is seen');
writePost('2026-03-01', 'brand-new');
unlink($site . '/content/news/2026-01-01-post-1.json');
$slugs = array_column(nibblyNewsPostMetaIndex(true), 'slug');
check(in_array('brand-new', $slugs, true) && !in_array('post-1', $slugs, true), 'added and removed posts are seen');
$stored = json_decode((string)file_get_contents($cacheFile), true);
check(count($stored['posts']) === 7 && is_string($stored['signature'] ?? null), 'cache rewritten');

// A broken cache file is ignored and replaced
file_put_contents($cacheFile, '{broken');
check(count(nibblyNewsPostMetaIndex(true)) === 7, 'broken cache rebuilt');

echo "PASS news index: metadata index cached on disk, loadNewsPosts/find/tag counts on the index with whole posts returned, timeline gallery and feed unchanged, index follows changes in the same second, new and removed posts\n";
