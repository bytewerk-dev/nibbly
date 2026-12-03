<?php
// Exercise the real catalog/cache function with a deterministic HTTP stub, no network or live data.
$root = dirname(__DIR__);
$directory = sys_get_temp_dir() . '/nibbly-openrouter-' . bin2hex(random_bytes(6));
mkdir($directory . '/pages', 0700, true);
define('CONTENT_PATH', $directory . '/pages/');
register_shutdown_function(function() use ($directory) {
    @unlink($directory . '/openrouter-models-cache.json'); @rmdir($directory . '/pages'); @rmdir($directory);
});
$source = file_get_contents($root . '/admin/api/bootstrap.php');
$start = strpos($source, 'function nibblyApiOpenRouterModels(');
$end = strpos($source, "\nfunction nibblyAuditCountMissingAlt", $start);
eval(substr($source, $start, $end - $start));
$calls = 0; $response = ['data' => []]; $fail = false;
function nibblyApiHttpGetJson($url) {
    global $calls, $response, $fail;
    check($url === 'https://openrouter.ai/api/v1/models', 'official endpoint'); ++$calls;
    if ($fail) throw new RuntimeException('Offline');
    return $response;
}
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
for ($i = 0; $i < 200; ++$i) $response['data'][] = ['id' => 'vendor/model-' . $i, 'created' => $i, 'architecture' => ['output_modalities' => ['text']]];
$response['data'][] = ['id' => 'openai/new-model', 'created' => 999, 'architecture' => ['output_modalities' => ['text']], 'pricing' => ['prompt' => '0.000002']];
for ($i = 0; $i < 55; ++$i) $response['data'][] = ['id' => 'vendor/image-' . $i, 'created' => $i, 'architecture' => ['output_modalities' => ['image']]];
foreach (['openrouter/auto', 'openrouter/auto-code', 'openrouter/auto-beta'] as $router) {
    $response['data'][] = ['id' => $router, 'architecture' => ['output_modalities' => ['text', 'image']]];
}
$response['data'][] = ['id' => 'vendor/audio', 'architecture' => ['output_modalities' => ['audio']]];
$path = $directory . '/openrouter-models-cache.json';
file_put_contents($path, json_encode(['catalogVersion' => 2, 'fetchedAt' => time(), 'textModels' => [['id' => 'obsolete']]]));
$fresh = nibblyApiOpenRouterModels();
check($calls === 1 && !$fresh['cached'], 'old truncated cache invalidated');
check(count($fresh['textModels']) === 204 && count($fresh['imageModels']) === 55, 'no vendor or count truncation');
check(!array_filter($fresh['imageModels'], fn($model) => str_starts_with($model['id'], 'openrouter/auto')), 'routers excluded from image catalog');
check($fresh['textModels'][0]['id'] === 'openai/new-model', 'newest first');
check($fresh['textModels'][0]['promptCentsPerMillion'] === 200, 'pricing retained');
check(nibblyApiOpenRouterModels()['cached'] && $calls === 1, '24h cache reused');
check(!nibblyApiOpenRouterModels(true)['cached'] && $calls === 2, 'forced request bypasses fresh cache');
$before = file_get_contents($path);
foreach ([true, false] as $networkFailure) {
    $fail = $networkFailure; $response = ['data' => []];
    try { nibblyApiOpenRouterModels(true); throw new LogicException('Expected failure'); }
    catch (RuntimeException $e) { check(file_get_contents($path) === $before, 'failure preserves last valid cache'); }
}
$cached = json_decode($before, true); $cached['fetchedAt'] = time() - 86401;
file_put_contents($path, json_encode($cached));
$response = ['data' => [['id' => 'vendor/recent', 'architecture' => ['modality' => 'text->text']]]];
check(!nibblyApiOpenRouterModels()['cached'], 'expired cache refreshed');
echo "PASS OpenRouter catalog: full results, recent models, cache migration/expiry, force refresh, failure recovery\n";
