<?php

declare(strict_types=1);

// nibblyNewsPostSupports(): the core template offers everything, a site template only what
// includes/site-news.php declares. Each case runs in a process of its own (the result is cached).

$root = dirname(__DIR__);
$site = sys_get_temp_dir() . '/nibbly-post-supports-' . bin2hex(random_bytes(4));
mkdir($site . '/includes', 0755, true);
register_shutdown_function(static fn() => exec('rm -rf ' . escapeshellarg($site)));
exec('cp -R ' . escapeshellarg($root . '/includes/.') . ' ' . escapeshellarg($site . '/includes/'));
@unlink($site . '/includes/site-news.php');

function supportsOf(string $site): array {
    $code = 'require ' . var_export($site . '/includes/news-helper.php', true) . '; echo json_encode(nibblyNewsPostSupports());';
    exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1', $out, $status);
    $result = json_decode(implode("\n", $out), true);
    if ($status !== 0 || !is_array($result)) { fwrite(STDERR, "FAIL: helper did not run: " . implode("\n", $out) . "\n"); exit(1); }
    return $result;
}
function supportsAssert(array $actual, array $expected, string $message): void {
    if ($actual !== $expected) { fwrite(STDERR, "FAIL: {$message}: " . json_encode($actual) . "\n"); exit(1); }
}
$all = ['aside' => true, 'cover' => true, 'imageLayouts' => ['column', 'full']];
$none = ['aside' => false, 'cover' => false, 'imageLayouts' => []];

supportsAssert(supportsOf($site), $all, 'core template offers everything');

// The core template in includes/ and unrelated folders are no site templates.
mkdir($site . '/templates'); touch($site . '/templates/news-post.php');
supportsAssert(supportsOf($site), $all, 'only a language folder counts as a site template');

mkdir($site . '/de'); touch($site . '/de/news-post.php');
supportsAssert(supportsOf($site), $none, 'a site template starts with nothing');

file_put_contents($site . '/includes/site-news.php', "<?php return ['post' => ['supports' => ['aside' => 1, 'imageLayouts' => ['full', 'bogus', 'hidden']]]];");
supportsAssert(supportsOf($site), ['aside' => true, 'cover' => false, 'imageLayouts' => ['full']], 'declared capabilities, unknown layouts dropped');

file_put_contents($site . '/includes/site-news.php', "<?php return 'nonsense';");
supportsAssert(supportsOf($site), $none, 'a broken declaration declares nothing');

// A site on the core template can switch parts off.
unlink($site . '/de/news-post.php');
file_put_contents($site . '/includes/site-news.php', "<?php return ['post' => ['supports' => ['cover' => false, 'imageLayouts' => []]]];");
supportsAssert(supportsOf($site), ['aside' => true, 'cover' => false, 'imageLayouts' => []], 'core template with parts switched off');

echo "PASS news post supports: core template, site template, declaration, invalid input\n";
