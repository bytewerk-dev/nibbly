<?php
// List limits: footer link groups with supports min/max (registration and saving).
$root = dirname(__DIR__);
require_once $root . '/includes/menu-store.php';
require_once $root . '/includes/menu-adapters.php';

function check(bool $ok, string $message): void {
    if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); }
}

nibblyRegisterFooterField('partners', ['type' => 'linkgroup', 'supports' => ['hidden' => true, 'min' => '2', 'max' => 3]]);
nibblyRegisterFooterField('loose', ['type' => 'linkgroup', 'supports' => ['min' => 'many', 'max' => -1]]);
$store = nibblyMenuAdapterStore();
$supports = $store['footer']['partners']['supports'];
check($supports['min'] === 2 && $supports['max'] === 3 && $supports['add'] === true && $supports['hidden'] === true, 'limits kept as integers next to the defaults');
check(!array_key_exists('min', $store['footer']['loose']['supports']) && !array_key_exists('max', $store['footer']['loose']['supports']), 'invalid limits dropped');

$field = ['path' => 'partners', 'type' => 'linkgroup', 'html' => false, 'supports' => $supports];
$entry = fn(string $name) => ['name' => $name, 'href' => 'https://example.com/' . $name];
$old = [$entry('a'), $entry('b')];

$error = null;
$clean = nibblyFooterSanitizeValue($field, [$entry('a'), $entry('b'), $entry('c')], $old, $error);
check($error === null && count($clean) === 3, 'three entries are within 2..3');

$error = null;
$clean = nibblyFooterSanitizeValue($field, [$entry('a'), $entry('b'), $entry('c'), $entry('d')], $old, $error);
check($error !== null && str_contains($error, 'between 2 and 3') && $clean === $old, 'four entries refused, old value kept');

$error = null;
$clean = nibblyFooterSanitizeValue($field, [$entry('a')], $old, $error);
check($error !== null && $clean === $old, 'one entry refused');

$error = null;
$clean = nibblyFooterSanitizeValue(['path' => 'links', 'type' => 'linkgroup', 'html' => false, 'supports' => ['add' => true]], [$entry('a'), $entry('b'), $entry('c'), $entry('d')], $old, $error);
check($error === null && count($clean) === 4, 'groups without limits are unchanged');

echo "PASS list limits: footer link group min/max normalised on registration, saving refuses lists outside the range\n";
