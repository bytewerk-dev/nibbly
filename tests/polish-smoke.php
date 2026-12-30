<?php
declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/includes/content-loader.php';
require_once $root . '/includes/menu-adapters.php';
require_once $root . '/admin/starter-content.php';

function checkPolish(bool $ok, string $key): void {
    if (!$ok) throw new RuntimeException("Polish translation missing or invalid: $key");
}

function placeholders(string $text): array {
    preg_match_all('/\{[a-zA-Z0-9_]+\}/', $text, $matches);
    sort($matches[0]);
    return $matches[0];
}

$strings = (new ReflectionFunction('nibblyPublicString'))->getStaticVariables()['strings'];
foreach ($strings as $key => $map) {
    checkPolish(trim($map['pl'] ?? '') !== '', $key);
    checkPolish(placeholders($map['en']) === placeholders(nibblyPublicString($key, 'pl')), $key);
}
foreach (['', 'editor-'] as $prefix) {
    $load = static fn(string $lang) => json_decode(file_get_contents("$root/admin/lang/$prefix$lang.json"), true, 512, JSON_THROW_ON_ERROR);
    $polish = $load('pl');
    foreach ($load('en') as $key => $value) {
        checkPolish(isset($polish[$key]), $prefix . $key);
    }
}
$starter = getStarterI18n('Próba');
checkPolish(!array_diff_key($starter['en'], $starter['pl']), 'starter pages');
checkPolish($starter['pl']['home_title'] === 'Witamy w Próba', 'home');
checkPolish(getStarterContactSlug('pl') === 'kontakt', 'contact slug');
$form = getStarterContactForm(['en', 'pl'], 'pl');
checkPolish($form['fields'][3]['label'] === ['en' => 'Message', 'pl' => 'Wiadomość'], 'contact form');
checkPolish(str_contains(nibblyCoreFooterSummary('pl'), 'napisany w PHP'), 'footer');
checkPolish(nibblyFormatNewsDate(new DateTimeImmutable('2026-10-23'), 'pl') === '23 października 2026', 'news date');
checkPolish(formatEventDate('2026-12-30', 'pl') === 'środa, 30 grudnia 2026', 'event date');
checkPolish(nibblyPublicString('form_send', 'nl') === 'Send', 'fallback');
echo "PASS Polish public strings, placeholders, admin, editor, starter pages, contact, footer and dates\n";
