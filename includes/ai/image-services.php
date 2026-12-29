<?php
/**
 * Image services: the place images come from, chosen apart from the chat provider.
 *
 * The registry (image-services.json) lists the services, their adapter and what their models accept. An adapter
 * turns the same input (prompt, count, aspect ratio or size, scale, format, reference images) into the request of
 * one provider, runs it (synchronously or through the provider's task queue) and returns the stored image paths:
 *
 *   openai-images    OpenAI and any service with /images/generations and /images/edits ("custom")
 *   openrouter-chat  OpenRouter image models over chat completions
 *   kie-task         Kie.ai task API (create task, poll, download)
 *   fal-queue        fal.ai queue API (submit, poll status, fetch result, download)
 *   gemini-generate  Gemini generateContent route (Comet API)
 *   comet-task       Comet API's asynchronous images route (Seedream)
 *   drawthings       local Draw Things gRPC and HTTP APIs
 *
 * The first three live in ai-helper.php; they get the chat settings with the credentials of the service put in
 * (nibblyAiImageEffectiveSettings) and run unchanged. With the service "inherit" (default) everything behaves as it
 * did before: the chat provider's own image models are used.
 *
 * Keys sit in content/ai-secrets.json under imageServices.<id>.apiKey. A service of OpenAI, OpenRouter or Kie without
 * an own key uses the chat key of the same provider. Keys never reach the browser, the audit log or job files.
 */

require_once __DIR__ . '/agent/net.php';
require_once __DIR__ . '/kie-schema.php';
require_once __DIR__ . '/drawthings/client.php';

const NIBBLY_AI_IMAGE_SERVICE_IDS = ['openai-compatible', 'openrouter', 'kie', 'fal', 'comet', 'drawthings', 'custom'];
const NIBBLY_AI_IMAGE_RESERVED_PARAMS = ['prompt', 'model', 'n', 'contents', 'messages', 'input', 'image', 'images', 'image_urls', 'num_images'];

// ---------------------------------------------------------------------------
// Registry and settings
// ---------------------------------------------------------------------------

function nibblyAiImageServiceRegistry(): array {
    static $registry;
    return $registry ??= json_decode((string)file_get_contents(__DIR__ . '/image-services.json'), true, 512, JSON_THROW_ON_ERROR);
}

/** The registry reduced to what the settings page needs (no URLs of the test hooks, no secrets). */
function nibblyAiImageServicesForUi(): array {
    $services = [];
    foreach (nibblyAiImageServiceRegistry()['services'] as $id => $entry) {
        $models = [];
        foreach ((array)($entry['models'] ?? []) as $model) {
            $item = [
                'id' => (string)$model['id'], 'label' => (string)($model['label'] ?? $model['id']),
                'verified' => $model['verified'] ?? false, 'note' => (string)($model['note'] ?? ''),
                'aspects' => (array)($model['aspects'] ?? []), 'resolutions' => (array)($model['resolutions'] ?? []),
                'references' => !empty($model['references']), 'price' => $model['price'] ?? null,
                'maxReferences' => (int)($model['references']['max'] ?? 0),
            ];
            if ($id === 'drawthings') {
                $item['grpc'] = $model['grpc'] + ['required' => !empty($model['metadata'])];
                $item['hint'] = $model['hint'];
            }
            if (!empty($model['kie']['editModel'])) {
                $item['textModel'] = $model['kie']['model'];
                $item['editModel'] = $model['kie']['editModel'];
            }
            $models[] = $item;
        }
        $services[$id] = [
            'label' => (string)$entry['label'], 'adapter' => (string)$entry['adapter'], 'catalogModels' => !empty($entry['catalogModels']),
            'keyFrom' => $entry['keyFrom'] ?? null, 'defaultModel' => (string)($entry['defaultModel'] ?? ''), 'docs' => (string)($entry['docs'] ?? ''),
            'models' => $models, 'defaults' => ['verified' => $entry['defaults']['verified'] ?? true, 'note' => (string)($entry['defaults']['note'] ?? '')],
        ];
    }
    return ['services' => $services, 'ids' => NIBBLY_AI_IMAGE_SERVICE_IDS];
}

/** The configured image service with defaults filled in. */
function nibblyAiImageServiceConfig(array $settings): array {
    $cfg = is_array($settings['imageService'] ?? null) ? $settings['imageService'] : [];
    $provider = (string)($cfg['provider'] ?? 'inherit');
    if ($provider !== 'inherit' && !in_array($provider, NIBBLY_AI_IMAGE_SERVICE_IDS, true)) $provider = 'inherit';
    $custom = is_array($cfg['custom'] ?? null) ? $cfg['custom'] : [];
    return [
        'provider' => $provider,
        'model' => nibblyAiCleanModelAllowEmpty((string)($cfg['model'] ?? '')),
        'models' => is_array($cfg['models'] ?? null) ? $cfg['models'] : [],
        'custom' => [
            'baseUrl' => rtrim(trim((string)($custom['baseUrl'] ?? '')), '/'),
            'sizeMode' => in_array($custom['sizeMode'] ?? '', ['size', 'aspect_ratio', 'none'], true) ? $custom['sizeMode'] : 'size',
            'authStyle' => ($custom['authStyle'] ?? '') === 'x-api-key' ? 'x-api-key' : 'bearer',
            'extraParams' => is_array($custom['extraParams'] ?? null) ? $custom['extraParams'] : [],
        ],
    ];
}

/** Base URL of a service. Tests may redirect fal and Comet to a loopback mock (NIBBLY_AGENT_TEST_NET.imageBases, CLI and built-in server only). */
function nibblyAiImageServiceBaseUrl(string $id, array $settings): string {
    $test = nibblyNetTestConfig();
    if ($test !== null && isset($test['raw']['imageBases'][$id])) return rtrim((string)$test['raw']['imageBases'][$id], '/');
    if ($id === 'custom') return nibblyAiImageServiceConfig($settings)['custom']['baseUrl'];
    return rtrim((string)(nibblyAiImageServiceRegistry()['services'][$id]['baseUrl'] ?? ''), '/');
}

/**
 * The key of the chat provider that an image service of the same name may use when it has none of its own. Only
 * when that chat provider talks to the service's own host: a key for another OpenAI-compatible host (Groq, Mistral,
 * a local gateway) is never sent to api.openai.com. '' when there is none.
 */
function nibblyAiImageChatKey(array $settings, string $serviceId): string {
    $from = nibblyAiImageServiceRegistry()['services'][$serviceId]['keyFrom'] ?? null;
    if (empty($from)) return '';
    $credentials = (array)($settings['providerCredentials'][$from] ?? []);
    $key = trim((string)($credentials['apiKey'] ?? ''));
    if ($key === '') return '';
    $chatHost = nibblyAiBaseUrlHost((string)($credentials['baseUrl'] ?? ''));
    $serviceHost = nibblyAiBaseUrlHost((string)(nibblyAiImageServiceRegistry()['services'][$serviceId]['baseUrl'] ?? ''));
    return $chatHost !== '' && $chatHost === $serviceHost ? $key : '';
}

/** Spec of a model: the registry entry, or the defaults of the service for a model it does not list. */
function nibblyAiImageModelSpec(string $serviceId, string $model): array {
    $service = nibblyAiImageServiceRegistry()['services'][$serviceId] ?? [];
    foreach ((array)($service['models'] ?? []) as $entry) {
        if (strtolower((string)$entry['id']) === strtolower($model)) return $entry + ['known' => true];
    }
    if ($serviceId === 'kie') {
        $profiles = $service['taskProfiles'] + nibblyAiKieDiscoveredSpecs();
        if (isset($profiles[$model])) {
            $spec = $profiles[$model];
            $edit = nibblyAiKieEditVariant($model, $service);
            if ($edit !== '' && !empty($profiles[$edit]['references'])) {
                $spec['kie']['editModel'] = $edit;
                $spec['editSpec'] = $profiles[$edit];
                $spec['references'] = $profiles[$edit]['references'];
            }
            return $spec + ['known' => true];
        }
    }
    return (array)($service['defaults'] ?? []) + ['known' => false];
}

/**
 * The image service in effect for these (full) settings.
 *
 * @return array{id:string,inherit:bool,adapter:string,baseUrl:string,apiKey:string,organization:string,model:string,keySource:string,supported:bool,reason:string,spec:array,authStyle:string,extraParams:array,sizeMode:string}
 */
function nibblyAiImageServiceResolve(array $settings): array {
    $cfg = nibblyAiImageServiceConfig($settings);
    $registry = nibblyAiImageServiceRegistry()['services'];
    if ($cfg['provider'] === 'inherit') {
        $id = nibblyAiProviderKey($settings);
        $adapter = ['openai-compatible' => 'openai-images', 'openrouter' => 'openrouter-chat', 'kie' => 'kie-task'][$id] ?? '';
        $key = trim((string)($settings['apiKey'] ?? ''));
        $service = [
            'id' => $id, 'inherit' => true, 'adapter' => $adapter, 'baseUrl' => rtrim((string)($settings['baseUrl'] ?? ''), '/'), 'apiKey' => $key,
            'organization' => (string)($settings['organization'] ?? ''), 'model' => (string)($settings['imageModel'] ?? ''),
            'keySource' => $key !== '' ? 'chat' : 'none', 'supported' => $adapter !== '', 'reason' => $adapter === '' ? 'chat_provider_without_images' : '',
            'spec' => [], 'authStyle' => 'bearer', 'extraParams' => $id === 'kie' ? $cfg['custom']['extraParams'] : [], 'sizeMode' => 'size',
        ];
        return nibblyAiImageServiceWithModel($service, $service['model'], $settings);
    }
    $id = $cfg['provider'];
    $entry = $registry[$id];
    $own = $id === 'drawthings' ? '' : trim((string)($settings['imageServices'][$id]['apiKey'] ?? ''));
    $chatKey = nibblyAiImageChatKey($settings, $id);
    $key = $own !== '' ? $own : $chatKey;
    $model = $cfg['model'] !== '' ? $cfg['model'] : nibblyAiCleanModelAllowEmpty((string)($cfg['models'][$id] ?? ''));
    if ($model === '') {
        $model = !empty($entry['catalogModels']) ? (string)(nibblyAiModelCatalog()[$id]['images'][0]['value'] ?? '') : (string)($entry['defaultModel'] ?? '');
    }
    $reason = '';
    if ($id === 'drawthings' && !nibblyAiDrawThingsAllowed($settings)) $reason = 'local_provider_disabled';
    if ($id === 'custom' && nibblyAiImageServiceBaseUrl($id, $settings) === '') $reason = 'custom_base_url_missing';
    $service = [
        'id' => $id, 'inherit' => false, 'adapter' => (string)$entry['adapter'], 'baseUrl' => '', 'apiKey' => $key,
        'organization' => $own === '' && $chatKey !== '' && $id === 'openai-compatible' ? (string)($settings['providerCredentials']['openai-compatible']['organization'] ?? '') : '',
        'model' => $model, 'keySource' => $own !== '' ? 'own' : ($chatKey !== '' ? 'chat' : 'none'), 'supported' => $reason === '', 'reason' => $reason,
        'spec' => [], 'authStyle' => $id === 'custom' ? $cfg['custom']['authStyle'] : 'bearer',
        'extraParams' => in_array($id, ['kie', 'fal', 'comet', 'custom'], true) ? $cfg['custom']['extraParams'] : [],
        'sizeMode' => $cfg['custom']['sizeMode'],
    ];
    return nibblyAiImageServiceWithModel($service, $model, $settings);
}

/**
 * The service with a model put in: the spec of that model, the adapter it needs (a model may name its own, as Comet's GPT
 * Image does) and the address the adapter talks to (a model may add a path to the service's address).
 */
function nibblyAiImageServiceWithModel(array $service, string $model, array $settings = []): array {
    $entry = nibblyAiImageServiceRegistry()['services'][$service['id']] ?? [];
    $spec = !empty($entry['catalogModels']) || $entry === [] ? [] : nibblyAiImageModelSpec($service['id'], $model);
    $service['model'] = $model;
    $service['spec'] = $spec;
    if (!$service['inherit']) {
        $service['adapter'] = (string)($spec['adapter'] ?? $entry['adapter'] ?? '');
        $service['baseUrl'] = rtrim(nibblyAiImageServiceBaseUrl($service['id'], $settings), '/') . (string)($spec['basePath'] ?? '');
    }
    return $service;
}

/** The chat settings with the credentials and model of the image service put in; the existing image functions run on this. */
function nibblyAiImageEffectiveSettings(array $settings, array $service): array {
    if (!$service['inherit']) {
        $settings['provider'] = $service['id'];
        $settings['baseUrl'] = $service['baseUrl'];
        $settings['apiKey'] = $service['apiKey'];
        $settings['organization'] = $service['organization'];
    }
    $settings['imageModel'] = $service['model'];
    $settings['authStyle'] = $service['authStyle'];
    $settings['imageExtraParams'] = $service['extraParams'];
    return $settings;
}

/**
 * Whether a service without a key may still work: a local service the admin allowed (an Ollama-style gateway). Only
 * services whose address the admin chose can be local; the fixed hosts of fal.ai, Comet and the others never are, so
 * they are not looked up in DNS (this runs whenever the settings are loaded).
 */
function nibblyAiImageServiceMayBeKeyless(array $settings, array $service): bool {
    if ($service['id'] === 'drawthings') return nibblyAiDrawThingsAllowed($settings);
    return !empty($settings['allowLocalProvider']) && ($service['inherit'] || $service['id'] === 'custom') && nibblyAiIsLocalBaseUrl($service['baseUrl']);
}

/** Whether images can be generated with this service: adapter present, model and key (or a permitted local address) set. */
function nibblyAiImageServiceUsable(array $settings): bool {
    $service = nibblyAiImageServiceResolve($settings);
    if (!$service['supported'] || $service['model'] === '') return false;
    return $service['apiKey'] !== '' || nibblyAiImageServiceMayBeKeyless($settings, $service);
}

/** Whether the image service takes reference images (edit endpoint, inline data or multipart upload). */
function nibblyAiImageServiceSupportsReferences(array $service): bool {
    return match ($service['adapter']) {
        'openai-images' => $service['inherit'] || $service['id'] === 'openai-compatible' || !empty($service['spec']['references']),
        'openrouter-chat' => true,
        'kie-task', 'gemini-generate', 'drawthings' => !empty($service['spec']['references']),
        'fal-queue' => !empty($service['spec']['references']['editModel']),
        default => false,
    };
}

/** The effective image model for these settings (what the classic pages, the copilot and the agent report). */
function nibblyAiEffectiveImageModel(array $settings): string {
    return nibblyAiImageServiceResolve($settings)['model'];
}

/** Why images are unavailable, as a short code for the UI and messages; '' when they are available. */
function nibblyAiImageUnavailableReason(array $settings): string {
    $service = nibblyAiImageServiceResolve($settings);
    if (!$service['supported']) return $service['reason'];
    if ($service['model'] === '') return 'model_missing';
    if ($service['apiKey'] === '' && !nibblyAiImageServiceMayBeKeyless($settings, $service)) return 'key_missing';
    return '';
}

/** What the browser may know: the choice, the key source and availability of every service. Never a key. */
function nibblyAiImageServicePublic(array $settings): array {
    $cfg = nibblyAiImageServiceConfig($settings);
    $services = [];
    foreach (NIBBLY_AI_IMAGE_SERVICE_IDS as $id) {
        $entry = nibblyAiImageServiceRegistry()['services'][$id];
        $own = trim((string)($settings['imageServices'][$id]['apiKey'] ?? '')) !== '';
        $chat = nibblyAiImageChatKey($settings, $id) !== '';
        $services[$id] = ['hasApiKey' => $own, 'chatKeyAvailable' => $chat, 'keySource' => $own ? 'own' : ($chat ? 'chat' : 'none')];
    }
    $active = nibblyAiImageServiceResolve($settings);
    $priceTable = nibblyAiImagePriceTable($settings, $active, $active['model']);
    return [
        'provider' => $cfg['provider'], 'model' => $cfg['model'], 'models' => $cfg['models'], 'custom' => $cfg['custom'],
        'services' => $services,
        'active' => [
            'id' => $active['id'], 'inherit' => $active['inherit'], 'adapter' => $active['adapter'], 'model' => $active['model'],
            'keySource' => $active['keySource'], 'usable' => nibblyAiImageServiceUsable($settings), 'reason' => nibblyAiImageUnavailableReason($settings),
            'verified' => $active['spec']['verified'] ?? true, 'note' => (string)($active['spec']['note'] ?? ''), 'known' => $active['spec']['known'] ?? true,
            'priceTable' => $priceTable,
        ],
    ];
}

/** Extra request parameters from the settings: a JSON object (or array), limited in size, depth and key names. */
function nibblyAiCleanImageExtraParams($input): array {
    if (is_string($input)) {
        $input = trim($input);
        if ($input === '') return [];
        $decoded = json_decode($input, true);
        if (!is_array($decoded)) throw new RuntimeException('The custom image parameters must be a JSON object.');
        $input = $decoded;
    }
    if (!is_array($input) || !$input) return [];
    if ($input !== [] && array_is_list($input)) throw new RuntimeException('The custom image parameters must be a JSON object.');
    $json = json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || strlen($json) > 4000) throw new RuntimeException('The custom image parameters are too long.');
    $depth = static function ($value, int $level) use (&$depth): int {
        if (!is_array($value)) return $level;
        $max = $level;
        foreach ($value as $item) $max = max($max, $depth($item, $level + 1));
        return $max;
    };
    if ($depth($input, 1) > 4) throw new RuntimeException('The custom image parameters are nested too deeply.');
    foreach (array_keys($input) as $key) {
        if (!is_string($key) || !preg_match('/^[A-Za-z0-9_.-]{1,40}$/', $key)) throw new RuntimeException('Invalid name in the custom image parameters.');
        if (in_array(strtolower($key), NIBBLY_AI_IMAGE_RESERVED_PARAMS, true)) throw new RuntimeException('"' . $key . '" is set by Nibbly and cannot be a custom image parameter.');
    }
    return $input;
}

/**
 * Validated image service settings from the settings form, and the keys that were typed.
 *
 * @return array{imageService:array,keys:array<string,string>}
 * @throws RuntimeException
 */
function nibblyAiImageServiceFromInput(array $input, array $existing, bool $allowLocal): array {
    $before = nibblyAiImageServiceConfig($existing);
    $in = is_array($input['imageService'] ?? null) ? $input['imageService'] : [];
    $provider = (string)($in['provider'] ?? $before['provider']);
    if ($provider !== 'inherit' && !in_array($provider, NIBBLY_AI_IMAGE_SERVICE_IDS, true)) throw new RuntimeException('Unsupported image service.');
    $model = array_key_exists('model', $in) ? nibblyAiCleanModelAllowEmpty((string)$in['model']) : $before['model'];
    $models = $before['models'];
    foreach ($models as $key => $value) {
        if (!in_array($key, NIBBLY_AI_IMAGE_SERVICE_IDS, true) || !is_string($value)) unset($models[$key]);
    }
    if ($provider !== 'inherit') $models[$provider] = $model;
    if ($provider === 'drawthings') {
        if (!nibblyAiDrawThingsAllowed(['allowLocalProvider' => $allowLocal])) throw new RuntimeException('Draw Things requires the local AI profile.');
        if ($model !== '' && !nibblyAiImageModelSpec($provider, $model)['known']) throw new RuntimeException('Unsupported Draw Things model.');
    }
    $inCustom = is_array($in['custom'] ?? null) ? $in['custom'] : [];
    $custom = $before['custom'];
    if (array_key_exists('baseUrl', $inCustom)) $custom['baseUrl'] = rtrim(trim((string)$inCustom['baseUrl']), '/');
    if (isset($inCustom['sizeMode']) && in_array($inCustom['sizeMode'], ['size', 'aspect_ratio', 'none'], true)) $custom['sizeMode'] = $inCustom['sizeMode'];
    if (isset($inCustom['authStyle'])) $custom['authStyle'] = $inCustom['authStyle'] === 'x-api-key' ? 'x-api-key' : 'bearer';
    if (array_key_exists('extraParams', $inCustom)) $custom['extraParams'] = nibblyAiCleanImageExtraParams($inCustom['extraParams']);
    // A stored address of a service that is not in use must not block saving other settings (for example after the
    // local-provider permission was withdrawn); it is checked when the custom service is chosen and again before every use.
    if ($provider === 'custom' && $custom['baseUrl'] !== '') {
        if (!filter_var($custom['baseUrl'], FILTER_VALIDATE_URL)) throw new RuntimeException('Invalid image service base URL.');
        nibblyAiValidateBaseUrl($custom['baseUrl'], $allowLocal);
    }
    $keys = [];
    foreach (NIBBLY_AI_IMAGE_SERVICE_IDS as $id) {
        if ($id === 'drawthings') continue;
        $typed = trim((string)($input['imageServices'][$id]['apiKey'] ?? ''));
        if ($typed !== '' && !nibblyAiIsMaskedSecret($typed)) $keys[$id] = $typed;
    }
    return ['imageService' => ['provider' => $provider, 'model' => $model, 'models' => $models, 'custom' => $custom], 'keys' => $keys];
}

// ---------------------------------------------------------------------------
// Price
// ---------------------------------------------------------------------------

/** Key of a per-model image price: service id and lower-cased model id. */
function nibblyAiImagePriceKey(string $serviceId, string $model): string {
    return $serviceId . '|' . strtolower(trim($model));
}

/** Steps of the resolution and quality tables a price entry may carry. */
const NIBBLY_AI_IMAGE_PRICE_RESOLUTIONS = ['0.5K', '1K', '2K', '3K', '4K'];
const NIBBLY_AI_IMAGE_PRICE_QUALITIES = ['auto', 'low', 'medium', 'high'];

/** A price in its own currency as euro cents. */
function nibblyAiImageToCents(array $settings, float $amount, string $currency): float {
    return nibblyAiRoundCents($currency === 'EUR' ? $amount * 100 : $amount / nibblyAiFxRate($settings)['usdPerEur'] * 100);
}

/**
 * What an image of this model costs, as the table the price rests on, in euro cents: a price for any image
 * ('default'), and optional prices by resolution step and by quality, which take precedence when the request has
 * that step or quality. Order: the admin's entry for the model, the registry's, then the default price per image of
 * the settings (pricing.imageCentsPerRequest), which keeps installs from before per-model prices guarded.
 *
 * @return array{source:string,currency:string,default:?float,byResolution:array<string,float>,byQuality:array<string,float>}|null
 */
function nibblyAiImagePriceTable(array $settings, array $service, string $model): ?array {
    $candidates = [
        ['override', $settings['pricing']['imageModels'][nibblyAiImagePriceKey($service['id'], $model)] ?? null],
        ['catalog', $service['spec']['price'] ?? null],
    ];
    foreach ($candidates as [$source, $entry]) {
        if (!is_array($entry)) continue;
        $currency = ($entry['currency'] ?? 'USD') === 'EUR' ? 'EUR' : 'USD';
        $table = ['source' => $source, 'currency' => $currency, 'default' => null, 'byResolution' => [], 'byQuality' => []];
        if (isset($entry['perImage']) && is_numeric($entry['perImage'])) $table['default'] = nibblyAiImageToCents($settings, (float)$entry['perImage'], $currency);
        foreach (['byResolution' => NIBBLY_AI_IMAGE_PRICE_RESOLUTIONS, 'byQuality' => NIBBLY_AI_IMAGE_PRICE_QUALITIES] as $field => $allowed) {
            foreach ((array)($entry[$field] ?? []) as $step => $amount) {
                if (in_array($step, $allowed, true) && is_numeric($amount)) $table[$field][$step] = nibblyAiImageToCents($settings, (float)$amount, $currency);
            }
        }
        if ($table['default'] !== null || $table['byResolution'] || $table['byQuality']) return $table;
    }
    $default = (float)($settings['pricing']['imageCentsPerRequest'] ?? 0);
    return $default > 0 ? ['source' => 'default', 'currency' => 'EUR', 'default' => nibblyAiRoundCents($default), 'byResolution' => [], 'byQuality' => []] : null;
}

/**
 * The price of one image in euro cents for a request, or null when none is known ("price not set").
 * $request: resolution ("1K", "2K", "4K") and quality ("low", "medium", "high", "auto") of the request; a price by
 * resolution comes first, then by quality, then the price for any image. A table without a match and without a
 * price for any image falls back to the default price of the settings.
 *
 * @return array{source:string,cents:float,currency:string,basis:string}|null
 */
function nibblyAiImagePrice(array $settings, array $service, string $model, array $request = []): ?array {
    $table = nibblyAiImagePriceTable($settings, $service, $model);
    $resolution = (string)($request['resolution'] ?? '');
    $quality = (string)($request['quality'] ?? '');
    if ($table !== null) {
        if ($resolution !== '' && isset($table['byResolution'][$resolution])) return ['source' => $table['source'], 'cents' => $table['byResolution'][$resolution], 'currency' => $table['currency'], 'basis' => 'resolution:' . $resolution];
        if ($quality !== '' && isset($table['byQuality'][$quality])) return ['source' => $table['source'], 'cents' => $table['byQuality'][$quality], 'currency' => $table['currency'], 'basis' => 'quality:' . $quality];
        if ($table['default'] !== null) return ['source' => $table['source'], 'cents' => $table['default'], 'currency' => $table['currency'], 'basis' => 'any'];
    }
    $default = (float)($settings['pricing']['imageCentsPerRequest'] ?? 0);
    return $default > 0 ? ['source' => 'default', 'cents' => nibblyAiRoundCents($default), 'currency' => 'EUR', 'basis' => 'any'] : null;
}

/**
 * The resolution step the request will ask the provider for ("1K", "2K", "4K"), or '' when the model has none.
 * Prices by resolution are looked up with it.
 */
function nibblyAiImageRequestResolution(array $service, string $model, array $options): string {
    $scale = $options['imageScale'] ?? null;
    if ($service['adapter'] === 'openrouter-chat') {
        return (string)(nibblyAiOpenRouterImageConfig((string)($options['size'] ?? 'auto'), (string)($options['aspectRatio'] ?? 'auto'), $scale, $model)['image_size'] ?? '');
    }
    $spec = $service['spec'];
    return !empty($spec['resolutions']) ? nibblyAiImageResolutionFor($scale, (array)$spec['resolutions']) : '';
}

/** Validated per-model image prices from the settings form. A null or empty entry removes one; those not mentioned stay. */
function nibblyAiCleanImagePriceOverrides($input, array $existing): array {
    $result = $existing;
    $amount = static fn($value) => round(max(0.0, min(100000.0, (float)$value)), 6);
    foreach ((is_array($input) ? $input : []) as $key => $entry) {
        $key = strtolower((string)$key);
        if (!preg_match('/^(openai-compatible|openrouter|anthropic|kie|fal|comet|custom)\|[a-z0-9._:\/-]{1,120}$/', $key)) continue;
        if (!is_array($entry)) { unset($result[$key]); continue; }
        $clean = ['currency' => ($entry['currency'] ?? 'USD') === 'EUR' ? 'EUR' : 'USD'];
        if (isset($entry['perImage']) && $entry['perImage'] !== '' && is_numeric($entry['perImage'])) $clean = ['perImage' => $amount($entry['perImage'])] + $clean;
        foreach (['byResolution' => NIBBLY_AI_IMAGE_PRICE_RESOLUTIONS, 'byQuality' => NIBBLY_AI_IMAGE_PRICE_QUALITIES] as $field => $allowed) {
            foreach ((is_array($entry[$field] ?? null) ? $entry[$field] : []) as $step => $value) {
                if (in_array($step, $allowed, true) && $value !== '' && $value !== null && is_numeric($value)) $clean[$field][$step] = $amount($value);
            }
        }
        if (count($clean) === 1) unset($result[$key]); else $result[$key] = $clean;
    }
    return $result;
}

// ---------------------------------------------------------------------------
// Shape: aspect ratio, size, scale, format
// ---------------------------------------------------------------------------

/** The ratio a request asks for as "w:h" or 'auto', from the aspect ratio or else the pixel size. */
function nibblyAiImageRequestedRatio(array $p): string {
    $ratio = nibblyAiCleanAspectRatio((string)($p['aspectRatio'] ?? 'auto'));
    if ($ratio !== 'auto') return $ratio;
    if (preg_match('/^(\d+)x(\d+)$/', (string)($p['size'] ?? ''), $m) && (int)$m[1] > 0 && (int)$m[2] > 0) {
        $gcd = nibblyAiGcd((int)$m[1], (int)$m[2]);
        return (int)((int)$m[1] / $gcd) . ':' . (int)((int)$m[2] / $gcd);
    }
    return 'auto';
}

/** The supported ratio closest to a requested one (by logarithmic distance). */
function nibblyAiImageNearestAspect(string $ratio, array $supported): string {
    if (!$supported) return $ratio;
    if (!preg_match('/^(\d+):(\d+)$/', $ratio, $m) || (int)$m[2] === 0 || (int)$m[1] === 0) return (string)$supported[0];
    $requested = (int)$m[1] / (int)$m[2];
    $best = (string)$supported[0];
    $distance = PHP_FLOAT_MAX;
    foreach ($supported as $candidate) {
        [$w, $h] = array_map('intval', explode(':', (string)$candidate, 2));
        if ($w < 1 || $h < 1) continue;
        $d = abs(log($requested) - log($w / $h));
        if ($d < $distance) { $distance = $d; $best = (string)$candidate; }
    }
    return $best;
}

/** The resolution step ("1K", "2K", "4K") for a long-edge scale, limited to what the model offers. */
function nibblyAiImageResolutionFor($scale, array $offered): string {
    $wanted = nibblyAiKieResolution($scale ?? 2048);
    if ((int)$scale === 3072 && in_array('3K', $offered, true)) return '3K';
    if (!$offered || in_array($wanted, $offered, true)) return $wanted;
    $order = ['0.5K' => 0, '1K' => 1, '2K' => 2, '3K' => 3, '4K' => 4];
    $best = (string)$offered[0];
    foreach ($offered as $candidate) {
        if (($order[$candidate] ?? 9) <= ($order[$wanted] ?? 0) && ($order[$candidate] ?? 0) >= ($order[$best] ?? 0)) $best = (string)$candidate;
    }
    return $best;
}

/** Pixel size for a generic OpenAI-style endpoint from a ratio. */
function nibblyAiImageCustomSize(string $ratio): string {
    if (!preg_match('/^(\d+):(\d+)$/', $ratio, $m) || (int)$m[2] === 0) return '1024x1024';
    $value = (int)$m[1] / (int)$m[2];
    return $value > 1.2 ? '1536x1024' : ($value < 0.83 ? '1024x1536' : '1024x1024');
}

function nibblyAiImageAuthHeader(array $settings): string {
    $key = trim((string)($settings['apiKey'] ?? ''));
    if ($key === '') return '';
    return ($settings['authStyle'] ?? 'bearer') === 'x-api-key' ? 'x-api-key: ' . $key : 'Authorization: Bearer ' . $key;
}

/** Poll interval of the queue adapters; tests shorten it (NIBBLY_AGENT_TEST_NET.imagePollMs). */
function nibblyAiImagePollMicros(): int {
    $test = nibblyNetTestConfig();
    return $test !== null && isset($test['raw']['imagePollMs']) ? max(1, (int)$test['raw']['imagePollMs']) * 1000 : 2000000;
}

// ---------------------------------------------------------------------------
// HTTP helpers
// ---------------------------------------------------------------------------

/** The message of a provider error body in any of the usual shapes (never the request, so never a key). */
function nibblyAiProviderErrorMessage($data, string $fallback = 'AI provider error'): string {
    if (!is_array($data)) return $fallback;
    $candidate = $data['error']['message'] ?? $data['message'] ?? $data['detail'] ?? $data['error'] ?? $data['msg'] ?? null;
    if (is_array($candidate)) {
        $first = $candidate[0] ?? $candidate;
        $candidate = is_array($first) ? ($first['msg'] ?? $first['message'] ?? null) : $first;
    }
    $text = is_string($candidate) ? trim($candidate) : '';
    return $text !== '' ? mb_substr($text, 0, 1000, 'UTF-8') : $fallback;
}

/** GET a JSON document from a provider. Throws a RuntimeException carrying the HTTP status as code. */
function nibblyAiImageGetJson(array $settings, string $url, array $headers): array {
    if (!function_exists('curl_init')) throw new RuntimeException('This image service requires cURL support.');
    $ch = curl_init($url);
    $buffer = '';
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => $headers, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => min(60, nibblyAiRequestTimeout($settings)),
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_NOSIGNAL => true, CURLOPT_RETURNTRANSFER => false,
        CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$buffer): int {
            $buffer .= $chunk;
            return strlen($buffer) > 8 * 1024 * 1024 ? 0 : strlen($chunk);
        },
    ]);
    $ok = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    unset($ch);
    if ($ok === false) throw new RuntimeException($error !== '' ? 'The image service did not answer: ' . $error : 'The image service did not answer.');
    $data = json_decode($buffer, true);
    if ($status < 200 || $status >= 300) throw new RuntimeException(nibblyAiProviderErrorMessage($data, 'The image service answered with HTTP ' . $status . '.'), $status);
    if (!is_array($data)) throw new RuntimeException('The image service returned invalid data.');
    return $data;
}

/** Whether a URL the provider handed back points at the service itself (same scheme, host and port): only then does the key go with it. */
function nibblyAiImageTrustedUrl(string $url, string $baseUrl): bool {
    $a = parse_url($url);
    $b = parse_url($baseUrl);
    if (!is_array($a) || !is_array($b) || isset($a['user']) || isset($a['pass'])) return false;
    $origin = static fn(array $u): array => [strtolower((string)($u['scheme'] ?? '')), strtolower((string)($u['host'] ?? '')), (int)($u['port'] ?? (($u['scheme'] ?? '') === 'https' ? 443 : 80))];
    return $origin($a) === $origin($b);
}

/** The bytes of an image the provider returned as a data URI or an address. Addresses are fetched safely (public hosts only). */
function nibblyAiImageFetchBinary(array $img, string $source): string {
    if (preg_match('#^data:image/[a-zA-Z0-9.+-]+;base64,#', $source)) {
        $binary = base64_decode(substr($source, strpos($source, ',') + 1), true);
        if ($binary === false || $binary === '') throw new RuntimeException('The image service returned invalid image data.');
        return $binary;
    }
    return nibblyAiDownloadProviderImage($source, (string)($img['baseUrl'] ?? ''));
}

// ---------------------------------------------------------------------------
// Live model lists (Kie.ai, fal.ai, Comet API)
// ---------------------------------------------------------------------------

const NIBBLY_AI_IMAGE_LIVE_SERVICES = ['fal', 'comet', 'kie'];
const NIBBLY_AI_IMAGE_LIVE_TTL = 86400;

function nibblyAiImageModelsCachePath(): string {
    return dirname(NIBBLY_AI_SETTINGS_PATH) . '/ai-image-models-cache.json';
}

/**
 * The image models a service lists itself, for the model suggestions. fal.ai: the public model search of its platform API
 * (category text-to-image, active, up to 3 pages); Comet API: the public model catalog, entries of model_type "image".
 * Cached for a day in content/ai-image-models-cache.json; a stale cache is served when the service does not answer.
 * The browser never talks to the provider; fal.ai gets the service's key when one is saved (it only raises the rate limit).
 *
 * @return array{service:string,models:array<int,array{id:string,label:string}>,fetchedAt:int,cached:bool}
 * @throws RuntimeException
 */
function nibblyAiImageLiveModels(array $settings, string $service, bool $refresh = false, ?bool $inherit = null): array {
    if (!in_array($service, NIBBLY_AI_IMAGE_LIVE_SERVICES, true)) throw new RuntimeException('This image service has no model list.');
    $kieKey = '';
    if ($service === 'kie') {
        $kieKey = nibblyAiImageChatKey($settings, 'kie');
        $inherit ??= nibblyAiImageServiceConfig($settings)['provider'] === 'inherit' && nibblyAiIsKieSettings($settings);
        if (!$inherit) $kieKey = trim((string)($settings['imageServices']['kie']['apiKey'] ?? '')) ?: $kieKey;
        if ($kieKey === '') throw new RuntimeException('Save the Kie.ai API key to load its image models.');
    }
    $path = nibblyAiImageModelsCachePath();
    $cache = is_file($path) ? json_decode((string)file_get_contents($path), true) : [];
    if (!is_array($cache)) $cache = [];
    $entry = is_array($cache[$service] ?? null) ? $cache[$service] : null;
    if ($service === 'kie' && ($entry['version'] ?? 0) !== 2) $entry = null;
    $ttl = !empty($entry['partial']) ? 60 : NIBBLY_AI_IMAGE_LIVE_TTL;
    $fresh = $entry !== null && (time() - (int)($entry['fetchedAt'] ?? 0)) < $ttl && is_array($entry['models'] ?? null);
    if ($fresh && !$refresh) return ['service' => $service, 'models' => $entry['models'], 'fetchedAt' => (int)$entry['fetchedAt'], 'cached' => true];
    $partial = false;
    try {
        $models = match ($service) {
            'fal' => nibblyAiImageLiveFal($settings),
            'kie' => nibblyAiImageLiveKie($kieKey, $partial, $cache),
            'comet' => nibblyAiImageLiveComet(),
        };
    } catch (RuntimeException $e) {
        if ($entry !== null && is_array($entry['models'] ?? null)) return ['service' => $service, 'models' => $entry['models'], 'fetchedAt' => (int)($entry['fetchedAt'] ?? 0), 'cached' => true, 'refreshError' => $e->getMessage()];
        throw $e;
    }
    $entry = ['fetchedAt' => time(), 'models' => $models];
    if ($service === 'kie') $entry['version'] = 2;
    if ($partial) $entry['partial'] = true;
    nibblyJsonUpdate($path, static function (&$cache) use ($service, $entry) { $cache[$service] = $entry; });
    return ['service' => $service, 'cached' => false] + $entry;
}

/** GET a JSON list from a service's public API through the hardened fetch (public hosts, size and type limits). */
function nibblyAiImageLiveGet(string $url, array $headers = []): array {
    $test = nibblyNetTestConfig();
    $host = (string)parse_url($url, PHP_URL_HOST);
    try {
        $response = nibblyNetSafeFetch($url, ($test['options'] ?? []) + [
            'allowedHosts' => [$host], 'allowedContentTypes' => ['application/json'], 'maxBytes' => 3 * 1024 * 1024, 'timeout' => 20,
            'accept' => 'application/json', 'userAgent' => 'nibbly-cms/1.0', 'headers' => $headers,
        ]);
    } catch (NibblyNetException $e) {
        throw new RuntimeException($e->httpStatus === 429 ? 'The service is busy. Try again later.' : 'The model list could not be loaded.');
    }
    $data = json_decode($response['body'], true);
    if (!is_array($data)) throw new RuntimeException('The service returned an invalid model list.');
    return $data;
}

/** Base URL of a model list. Tests redirect it (NIBBLY_AGENT_TEST_NET.imageListBases, CLI and built-in server only). */
function nibblyAiImageLiveBase(string $service): string {
    $test = nibblyNetTestConfig();
    if ($test !== null && isset($test['raw']['imageListBases'][$service])) return rtrim((string)$test['raw']['imageListBases'][$service], '/');
    return match ($service) {
        'kie' => 'https://api.kie.ai',
        'fal' => 'https://api.fal.ai',
        'comet' => 'https://api.cometapi.com',
    };
}

/** Only adapters for the standard createTask image endpoint can be used by the generator. */
function nibblyAiKieImageSchemaSpec(string $id, array $openapi, bool $editOnly = false): ?array {
    $op = $openapi['paths']['/api/v1/jobs/createTask']['post'] ?? [];
    $body = nibblyAiKieRequestFields($op, $openapi);
    $input = nibblyAiKieSchemaNode($body['input'] ?? [], $openapi);
    $model = nibblyAiKieSchemaNode($body['model'] ?? [], $openapi);
    $fields = [];
    foreach ($input['properties'] ?? [] as $field => $schema) {
        $fields[$field] = nibblyAiKieSchemaNode($schema, $openapi);
    }
    if (!empty($op['deprecated']) || !in_array($id, $model['enum'] ?? [$model['const'] ?? null], true)
        || ($fields['prompt']['type'] ?? '') !== 'string') return null;
    $spec = [];
    $handled = ['prompt'];
    foreach (['input_urls', 'image_urls', 'image_input', 'reference_image_urls', 'image_url'] as $field) {
        $urls = $fields[$field] ?? [];
        if ($editOnly && $field === 'image_url' && ($urls['type'] ?? '') === 'string') {
            $spec['references'] = ['param' => $field, 'max' => 1, 'scalar' => true, 'transport' => 'url'];
            $handled[] = $field;
            break;
        }
        if (($urls['type'] ?? '') === 'array' && ($urls['items']['format'] ?? '') === 'uri'
            && ($editOnly || !in_array($field, $input['required'] ?? [], true))) {
            $spec['references'] = ['param' => $field, 'max' => max(1, (int)($urls['maxItems'] ?? 1)), 'transport' => 'url'];
            if (($urls['minItems'] ?? 0) > 1) $spec['references']['min'] = (int)$urls['minItems'];
            $handled[] = $field;
            break;
        }
    }
    if ($editOnly) {
        if (empty($spec['references'])) return null;
        $spec['requiresReference'] = true;
    }
    foreach (['aspect_ratio', 'image_size'] as $field) {
        $choices = (array)($fields[$field]['enum'] ?? []);
        $ratios = preg_grep('/^[1-9][0-9]?:[1-9][0-9]?$/D', $choices);
        if (!$ratios) continue;
        $spec += ['aspectParam' => $field, 'aspects' => array_values($ratios), 'aspectAuto' => in_array('auto', $choices, true)];
        $handled[] = $field;
        break;
    }
    foreach (['resolution', 'image_resolution', 'size'] as $field) {
        $steps = preg_grep('/^[1-4]k$/iD', (array)($fields[$field]['enum'] ?? []));
        if (!$steps) continue;
        $map = array_combine(array_map('strtoupper', $steps), $steps);
        $spec += ['resolutionParam' => $field, 'resolutions' => array_keys($map), 'resolutionMap' => $map];
        $handled[] = $field;
        break;
    }
    $formats = array_values(array_intersect((array)($fields['output_format']['enum'] ?? []), ['png', 'webp', 'jpeg', 'jpg']));
    if ($formats) {
        $spec += ['formatParam' => 'output_format', 'formats' => $formats];
        if (in_array('jpg', $formats, true)) $spec['formatAliases'] = ['jpeg' => 'jpg'];
        $handled[] = 'output_format';
    }
    $quality = (array)($fields['quality']['enum'] ?? []);
    if ($quality && in_array('medium', $quality, true)) {
        $spec['qualities'] = array_values(array_intersect(['auto', 'low', 'medium', 'high'], $quality));
        $handled[] = 'quality';
    }
    // Seedream uses named quality tiers for resolution.
    if (in_array($id, ['seedream/4.5-text-to-image', 'seedream/4.5-edit', 'seedream/5-lite-text-to-image', 'seedream/5-lite-image-to-image'], true) && in_array('high', $quality, true)) {
        $map = str_starts_with($id, 'seedream/5-lite-')
            ? ['2K' => 'basic', '3K' => 'high', '4K' => 'ultra'] : ['2K' => 'basic', '4K' => 'high'];
        $spec += ['resolutionParam' => 'quality', 'resolutions' => array_keys($map), 'resolutionMap' => $map];
        $handled[] = 'quality';
    }
    if (array_diff($input['required'] ?? [], $handled)) return null;
    return $spec;
}

function nibblyAiKieDiscoveredSpecs(): array {
    $path = nibblyAiImageModelsCachePath();
    $cache = is_file($path) ? json_decode((string)file_get_contents($path), true) : [];
    return (array)($cache['kieImageSpecsV2'] ?? []);
}

/** Match Kie's separate operations. Callers verify the candidate in the catalog or its schema profiles. */
function nibblyAiKieEditVariant(string $id, array $registry): string {
    if (isset($registry['editVariants'][$id])) return $registry['editVariants'][$id];
    return str_ends_with($id, 'text-to-image') ? substr($id, 0, -strlen('text-to-image')) . 'image-to-image' : '';
}

function nibblyAiImageLiveKie(string $key, bool &$partial, array $cache): array {
    $headers = ['Authorization: Bearer ' . $key];
    $base = nibblyAiImageLiveBase('kie') . '/api/v1/models';
    $catalog = nibblyAiImageLiveGet($base, $headers);
    if (($catalog['code'] ?? null) !== 200 || !is_array($catalog['data']['models'] ?? null)) throw new RuntimeException('Kie.ai did not return an image catalog.');
    $registry = nibblyAiImageServiceRegistry()['services']['kie'];
    $registered = array_column($registry['models'], null, 'id');
    $profiles = $registry['taskProfiles'] + ($cache['kieImageSpecsV2'] ?? []);
    $checked = $cache['kieSchemaCheckedAt'] ?? [];
    $now = time();
    $discovered = [];
    $operations = [];
    $parents = [];
    $rows = [];
    foreach ($catalog['data']['models'] as $row) {
        $id = $row['model'] ?? '';
        $types = (array)($row['taskType'] ?? []);
        $text = in_array('Text to Image', $types, true);
        $edit = in_array('Image to Image', $types, true);
        if (!is_string($id) || !preg_match('~^[a-z0-9][a-z0-9._-]*(?:/[a-z0-9][a-z0-9._-]*)*$~D', $id) || strlen($id) > 120
            || (!$text && !$edit) || in_array('Image to Video', $types, true) || !empty($row['deprecated'])) continue;
        // A catalog can advertise the two tasks in separate rows for the same model.
        $rows[$id] ??= $row;
        $rows[$id]['taskType'] = array_unique(array_merge((array)$rows[$id]['taskType'], $types));
    }
    $deadline = microtime(true) + 8;
    foreach ($rows as $id => $row) {
        $text = in_array('Text to Image', $row['taskType'], true);
        $edit = in_array('Image to Image', $row['taskType'], true);
        $model = nibblyAiNormalizeKieImageModel($id);
        $entry = $registered[$model] ?? null;
        if ($entry && !in_array($id, [$entry['kie']['model'] ?? $model, $entry['kie']['editModel'] ?? null], true)) continue;
        if (!$entry && !array_key_exists($id, $registry['taskProfiles']) && ($checked[$id] ?? 0) <= $now - NIBBLY_AI_IMAGE_LIVE_TTL) {
            if (microtime(true) < $deadline) {
                try {
                    $schema = nibblyAiKieModelSchema($base, $id, $headers);
                    $discovered[$id] = $profiles[$id] = nibblyAiKieImageSchemaSpec($id, $schema, !$text);
                    $checked[$id] = $now;
                } catch (RuntimeException $error) {
                    $partial = true;
                }
            } else {
                $partial = true;
            }
        }
        if (!$entry && !isset($profiles[$id])) continue;
        $spec = $entry ?? $profiles[$id];
        if (!empty($spec['requiresReference'])) $text = false;
        $refs = (array)($spec['references'] ?? []);
        if (!$text && !$refs) continue;
        if ($text) {
            $editId = $entry['kie']['editModel'] ?? nibblyAiKieEditVariant($id, $registry);
            if ($editId !== '') $parents[$editId] = $model;
        }
        $vendor = mb_substr(trim(strip_tags((string)($row['provider'] ?? ''))), 0, 60);
        $label = mb_substr(trim(strip_tags((string)($row['title'] ?? ''))), 0, 120);
        $operations[$id] = ['model' => $model, 'label' => $label ?: $id, 'vendor' => $vendor ?: 'Kie.ai',
            'text' => $text, 'edit' => $edit && !empty($refs), 'references' => $refs, 'resolutions' => $spec['resolutions'] ?? []];
    }
    // Keep the saved family ID while presenting the label for the applicable operation.
    $models = [];
    foreach ($operations as $id => $op) {
        $model = $parents[$id] ?? $op['model'];
        $models[$model] ??= ['id' => $model, 'label' => $op['label'], 'vendor' => $op['vendor'],
            'textLabel' => null, 'editLabel' => null, 'resolutions' => $op['resolutions']];
        if ($op['text']) {
            $models[$model]['textLabel'] = $models[$model]['label'] = $op['label'];
            $models[$model]['resolutions'] = $op['resolutions'];
        }
        if ($op['edit']) {
            $models[$model]['editLabel'] = $op['label'];
            $models[$model]['minReferences'] = (int)($op['references']['min'] ?? 1);
            $models[$model]['maxReferences'] = (int)$op['references']['max'];
            $models[$model]['editResolutions'] = $op['resolutions'];
        }
    }
    if (!$models) throw new RuntimeException('Kie.ai returned no compatible image models.');
    if ($discovered && !nibblyJsonUpdate(nibblyAiImageModelsCachePath(), static function (&$cache) use ($discovered, $now) {
        $cache['kieImageSpecsV2'] = $discovered + ($cache['kieImageSpecsV2'] ?? []);
        $cache['kieSchemaCheckedAt'] = array_fill_keys(array_keys($discovered), $now) + ($cache['kieSchemaCheckedAt'] ?? []);
    })) throw new RuntimeException('Could not save the image model parameters.');
    return nibblyAiImageLiveSorted($models);
}

function nibblyAiImageLiveFal(array $settings): array {
    $key = trim((string)($settings['imageServices']['fal']['apiKey'] ?? ''));
    if ($key === '') return nibblyAiImageLiveFalPages([]);
    try {
        return nibblyAiImageLiveFalPages(['Authorization: Key ' . $key]);
    } catch (RuntimeException $e) {
        // The key only raises the rate limit: a refused key must not take the list away.
        return nibblyAiImageLiveFalPages([]);
    }
}

function nibblyAiImageLiveFalPages(array $headers): array {
    $models = [];
    $cursor = '';
    for ($page = 0; $page < 3; $page++) {
        $query = ['category' => 'text-to-image', 'status' => 'active', 'limit' => 100] + ($cursor !== '' ? ['cursor' => $cursor] : []);
        $data = nibblyAiImageLiveGet(nibblyAiImageLiveBase('fal') . '/v1/models?' . http_build_query($query), $headers);
        foreach ((array)($data['models'] ?? []) as $model) {
            $id = is_array($model) ? (string)($model['endpoint_id'] ?? '') : '';
            if (!preg_match('#^[A-Za-z0-9][A-Za-z0-9._-]{0,60}(/[A-Za-z0-9._-]{1,60}){1,3}$#', $id)) continue;
            $name = trim(strip_tags((string)($model['metadata']['display_name'] ?? '')));
            $models[$id] = ['id' => $id, 'label' => 'fal.ai: ' . ($name !== '' ? mb_substr($name, 0, 80, 'UTF-8') : $id)];
        }
        $cursor = !empty($data['has_more']) && is_string($data['next_cursor'] ?? null) ? (string)$data['next_cursor'] : '';
        if ($cursor === '') break;
    }
    return nibblyAiImageLiveSorted($models);
}

function nibblyAiImageLiveComet(): array {
    $data = nibblyAiImageLiveGet(nibblyAiImageLiveBase('comet') . '/api/models');
    $models = [];
    foreach ((array)($data['data'] ?? []) as $model) {
        if (!is_array($model) || strtolower((string)($model['model_type'] ?? '')) !== 'image') continue;
        $id = (string)($model['id'] ?? '');
        if (!preg_match('#^[A-Za-z0-9][A-Za-z0-9._:/-]{0,119}$#', $id)) continue;
        $models[$id] = ['id' => $id, 'label' => 'Comet: ' . $id];
    }
    return nibblyAiImageLiveSorted($models);
}

function nibblyAiImageLiveSorted(array $models): array {
    $list = array_values($models);
    usort($list, static fn($a, $b) => strcasecmp($a['id'], $b['id']));
    return array_slice($list, 0, 300);
}

// ---------------------------------------------------------------------------
// Adapters
// ---------------------------------------------------------------------------

/**
 * Run the adapter of the service.
 *
 * @param array $img     the effective settings (nibblyAiImageEffectiveSettings)
 * @param array $service nibblyAiImageServiceResolve()
 * @param array $p       prompt, model, count, size, aspectRatio, imageScale, quality, outputFormat, outputCompression, moderation, referencePaths, filenameHint, storageDir
 * @return array{0:string[],1:string[]} stored image paths and the texts the provider returned alongside
 */
function nibblyAiImageAdapterRun(array $img, array $service, array $p): array {
    return match ($service['adapter']) {
        'drawthings' => nibblyAiImageAdapterDrawThings($img, $service, $p),
        'openai-images' => nibblyAiImageAdapterOpenAi($img, $service, $p),
        'openrouter-chat' => nibblyAiGenerateOpenRouterImages($img, $p),
        'kie-task' => nibblyAiGenerateKieImages($img, $p),
        'fal-queue' => nibblyAiImageAdapterFal($img, $service, $p),
        'comet-task' => nibblyAiImageAdapterCometTask($img, $service, $p),
        'gemini-generate' => nibblyAiImageAdapterGemini($img, $service, $p),
        default => throw new RuntimeException('This image service is not supported.'),
    };
}

function nibblyAiImageStore(string $binary, array $p, int $index, bool $modified = false): string {
    if (!empty($p['style']) && empty($p['maskPath'])) {
        $binary = nibblyAiStyleOutput($binary, $p['style'], $p['outputFormat'], (int)$p['outputCompression']);
    }
    return nibblyAiStoreGeneratedImage($binary, (string)($p['filenameHint'] ?? 'ai-image'), (string)($p['size'] ?? 'auto'), $index, (string)($p['outputFormat'] ?? ''), (int)($p['outputCompression'] ?? 75), (string)($p['storageDir'] ?? ''), $modified);
}

function nibblyAiDrawThingsAllowed(array $settings): bool {
    return (nibblyAiLocalRequest() || nibblyAiDrawThingsWorker()) && nibblyAiUsesLocalProfile() && !empty($settings['allowLocalProvider']);
}

/** Prefer local TLS gRPC. The HTTP probe must discard the prompt and all other project data. */
function nibblyAiDiscoverDrawThings(?array &$installed = null): ?string {
    if (!nibblyAiLocalRequest() && !nibblyAiDrawThingsWorker()) return null;
    if (nibblyAiGrpcAvailable($installed)) return NIBBLY_DRAW_THINGS_GRPC;
    if (!function_exists('curl_init')) return null;
    $base = nibblyAiImageServiceBaseUrl('drawthings', []);
    $ch = curl_init($base . '/sdapi/v1/options');
    $buffer = '';
    curl_setopt_array($ch, [
        CURLOPT_PROXY => '', CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT_MS => 350, CURLOPT_TIMEOUT_MS => 1400,
        CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$buffer): int {
            if (strlen($buffer) + strlen($chunk) > 262144) return 0;
            $buffer .= $chunk;
            return strlen($chunk);
        },
    ]);
    if (!curl_exec($ch) || curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200) return null;
    $options = json_decode($buffer, true);
    return isset($options['width'], $options['height'], $options['steps'], $options['guidance_scale'], $options['shift']) ? $base : null;
}

/** Draw Things requires one raw base64 image matching the exact output dimensions. */
function nibblyAiDrawThingsReference(string $path, int $width, int $height): string {
    require_once dirname(__DIR__) . '/media-web-version.php';
    nibblyAiValidateReferenceImageFile($path);
    $failure = function_exists('t') ? t('ai.drawthings_invalid_reference') : 'Cannot process the reference image.';
    [$w, $h, $type] = getimagesize($path);
    if (!function_exists('imagecreatefromstring') || !$w || !$h || $w > NIBBLY_MEDIA_MAX_INPUT_SIDE
        || $h > NIBBLY_MEDIA_MAX_INPUT_SIDE || $w * $h > NIBBLY_MEDIA_MAX_INPUT_PIXELS
        || !nibblyMediaImageFitsMemory($w, $h)) throw new RuntimeException($failure);
    $binary = (string)file_get_contents($path);
    $source = @imagecreatefromstring($binary);
    if (!$source) throw new RuntimeException($failure);
    if ($type === IMAGETYPE_JPEG) $source = nibblyMediaOrientJpeg($source, $binary);
    unset($binary);
    $w = imagesx($source);
    $h = imagesy($source);
    $scale = min($w / $width, $h / $height);
    $cropW = max(1, (int)round($width * $scale));
    $cropH = max(1, (int)round($height * $scale));
    $canvas = imagecreatetruecolor($width, $height);
    imagefill($canvas, 0, 0, 0xffffff);
    if (!imagecopyresampled($canvas, $source, 0, 0, intdiv($w - $cropW, 2), intdiv($h - $cropH, 2),
        $width, $height, $cropW, $cropH)) throw new RuntimeException($failure);
    unset($source);
    ob_start();
    try {
        if (!imagepng($canvas, null, 3)) throw new RuntimeException($failure);
        $png = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    if (!$png) throw new RuntimeException($failure);
    return base64_encode($png);
}

function nibblyAiDrawThingsBody(array $spec, array $p): array {
    if (empty($spec['drawThings'])) throw new RuntimeException('Unsupported Draw Things model.');
    $references = (array)($p['referencePaths'] ?? []);
    if (count($references) > 1) throw new RuntimeException(function_exists('t') ? t('ai.drawthings_reference') : 'Draw Things accepts one reference image.');
    $ratio = nibblyAiImageRequestedRatio($p);
    [$w, $h] = array_map('intval', explode(':', $ratio === 'auto' ? '1:1' : $ratio));
    // Keep the area constant across ratios on Draw Things' 64-pixel grid.
    // The HTTP API caps shift at 12 even though the FLUX.3 app preset uses 16.
    $preview = (int)($p['imageScale'] ?? 1024) === 512 && in_array('0.5K', $spec['resolutions'], true);
    $scale = ($preview ? 8 : 16) / sqrt(max(1, $w * $h));
    $body = $spec['drawThings'] + [
        'model' => $spec['id'], 'prompt' => $p['prompt'], 'negative_prompt' => '',
        'width' => 64 * max(2, min(32, (int)round($w * $scale))),
        'height' => 64 * max(2, min(32, (int)round($h * $scale))),
        'batch_size' => 1, 'batch_count' => 1, 'seed' => -1, 'sampler' => 'DDIM Trailing',
        'resolution_dependent_shift' => false, 'hires_fix' => false, 'loras' => [], 'controls' => [],
    ];
    if ($references) {
        $body['init_images'] = [nibblyAiDrawThingsReference($references[0], $body['width'], $body['height'])];
        $body['strength'] = nibblyAiClampInt($p['changeStrength'] ?? 60, 10, 100) / 100;
    }
    return $body;
}

/** No cloud fallback, credentials, proxy, redirects or retries on an ambiguous render. */
function nibblyAiImageAdapterDrawThings(array $img, array $service, array $p): array {
    if (!nibblyAiDrawThingsAllowed($img) || !nibblyAiActiveLocalProfile()) throw new RuntimeException('Draw Things requires the local AI profile.');
    $base = nibblyAiDiscoverDrawThings();
    $timeout = 60 * nibblyAiClampInt($img['limits']['drawThingsMinutes'] ?? 45, 1, 120);
    if ($base === NIBBLY_DRAW_THINGS_GRPC) return nibblyAiDrawThingsGrpc($service['spec'], $p, $timeout);
    if (!empty($service['spec']['metadata'])) {
        throw new RuntimeException(function_exists('t') ? t('ai.drawthings_grpc') : 'This model requires gRPC.');
    }
    if (!empty($p['maskPath']) || count($p['referencePaths']) > 1 || !empty($p['requireGrpc'])) {
        throw new RuntimeException(t('ai.mask_requires_grpc'));
    }
    $body = nibblyAiDrawThingsBody($service['spec'], $p);
    if ($base === null) throw new RuntimeException(function_exists('t') ? t('ai.drawthings_offline') : 'Draw Things is offline.');
    $failure = function_exists('t') ? t('ai.drawthings_failed') : 'Draw Things returned no image.';
    $endpoint = isset($body['init_images']) ? '/sdapi/v1/img2img' : '/sdapi/v1/txt2img';
    $paths = [];
    for ($i = 1; $i <= $p['count']; $i++) {
        nibblyAiExtendExecutionTime($timeout + 10);
        $ch = curl_init($base . $endpoint);
        $buffer = '';
        curl_setopt_array($ch, [
            CURLOPT_PROXY => '', CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$buffer): int {
                if (strlen($buffer) + strlen($chunk) > 24 * 1024 * 1024) return 0;
                $buffer .= $chunk;
                return strlen($chunk);
            },
        ]);
        nibblyAiMarkDispatched();
        if (!curl_exec($ch)) {
            if (curl_errno($ch) === CURLE_OPERATION_TIMEDOUT) {
                throw new RuntimeException(function_exists('t') ? t('ai.drawthings_timeout') : 'Draw Things timed out. Check the app before retrying.');
            }
            throw new RuntimeException($failure);
        }
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($status !== 200) throw new NibblyAiProviderRejected($failure, $status);
        $encoded = json_decode($buffer, true)['images'][0] ?? null;
        $binary = is_string($encoded) ? base64_decode($encoded, true) : false;
        if (!$binary) throw new RuntimeException($failure);
        $paths[] = nibblyAiImageStore($binary, $p, $i, (bool)($p['subjectCount'] ?? isset($body['init_images'])));
    }
    return [$paths, []];
}

/** OpenAI and compatible services: /images/generations, or /images/edits (multipart) with reference images. */
function nibblyAiImageAdapterOpenAi(array $img, array $service, array $p): array {
    $spec = $service['spec'];
    $custom = !$service['inherit'] && $service['id'] === 'custom';
    // A service with its own parameter set for the OpenAI protocol (Comet's GPT Image): the spec names what it takes.
    $own = !$service['inherit'] && !empty($spec['openai']);
    $model = (string)$p['model'];
    $count = (int)$p['count'];
    $isGptImage = (bool)preg_match('/^(gpt-image|chatgpt-image)/i', $model);
    $perRequest = $own || $custom ? max(1, (int)($spec['maxCount'] ?? $count)) : $count;
    $ratio = nibblyAiImageRequestedRatio($p);
    $references = array_slice((array)$p['referencePaths'], 0, max(1, (int)($spec['references']['max'] ?? 16)));
    $build = function (int $n) use ($p, $service, $spec, $custom, $own, $model, $isGptImage, $ratio): array {
        $body = ['model' => $model, 'prompt' => substr((string)$p['prompt'], 0, 8000), 'n' => $n];
        if ($custom) {
            if ($service['sizeMode'] === 'size') $body['size'] = nibblyAiImageCustomSize($ratio);
            elseif ($service['sizeMode'] === 'aspect_ratio' && $ratio !== 'auto') $body['aspect_ratio'] = nibblyAiImageNearestAspect($ratio, (array)($spec['aspects'] ?? []));
            return $body + $service['extraParams'];
        }
        if ($own) {
            $body['size'] = nibblyAiImageCustomSize($ratio);
            $params = (array)$spec['openai']['params'];
            if (in_array('quality', $params, true) && in_array($p['quality'], ['low', 'medium', 'high', 'auto'], true)) $body['quality'] = (string)$p['quality'];
            if (in_array('output_format', $params, true)) $body['output_format'] = (string)$p['outputFormat'];
            if (in_array('output_compression', $params, true) && in_array($p['outputFormat'], ['jpeg', 'webp'], true)) $body['output_compression'] = (int)$p['outputCompression'];
            return $body + $service['extraParams'];
        }
        $body['size'] = (string)$p['size'];
        if ($isGptImage) {
            if (!empty($p['style']['transparent']) && preg_match('/^gpt-image-1(?:$|[.-])/', $model)) {
                $body['background'] = 'transparent';
            }
            $body['output_format'] = (string)$p['outputFormat'];
            $body['quality'] = (string)$p['quality'];
            $body['moderation'] = (string)$p['moderation'];
            if (in_array($p['outputFormat'], ['jpeg', 'webp'], true)) $body['output_compression'] = (int)$p['outputCompression'];
        }
        return $body;
    };
    $paths = [];
    $revised = [];
    for ($left = $count; $left > 0; $left -= $perRequest) {
        try {
            $body = $build(min($perRequest, $left));
            if ($references) {
                $files = [];
                foreach ($references as $index => $path) $files[count($references) > 1 ? 'image[' . $index . ']' : 'image'] = $path;
                $response = nibblyAiProviderMultipartRequest($img, '/images/edits', $body, $files);
            } elseif ($custom || $own) {
                $headers = ['Content-Type: application/json', 'Accept: application/json'];
                $auth = nibblyAiImageAuthHeader($img);
                if ($auth !== '') $headers[] = $auth;
                $response = nibblyAiCompatRequest($img, rtrim($img['baseUrl'], '/') . '/images/generations', $headers, $body);
            } else {
                $response = nibblyAiProviderRequest($img, '/images/generations', $body);
            }
            $items = is_array($response['data'] ?? null) ? $response['data'] : [];
            if (!$items) throw new RuntimeException('AI provider returned no image.');
            $before = count($paths);
            foreach ($items as $item) {
                if (!is_array($item)) continue;
                if (!empty($item['revised_prompt'])) $revised[] = trim((string)$item['revised_prompt']);
                if (!empty($item['b64_json'])) {
                    $binary = base64_decode((string)$item['b64_json'], true);
                    if ($binary === false) throw new RuntimeException('AI provider returned invalid image data.');
                } elseif (!empty($item['url'])) {
                    $binary = nibblyAiDownloadProviderImage((string)$item['url'], (string)$img['baseUrl']);
                } else {
                    continue;
                }
                $paths[] = nibblyAiImageStore($binary, $p, count($paths) + 1);
            }
            if (count($paths) === $before) throw new RuntimeException('AI provider returned no usable image data.');
        } catch (Throwable $e) {
            if (!$paths) throw $e;
            nibblyAiAudit('image-partial', false, ['requested' => $count, 'created' => count($paths), 'message' => $e->getMessage()]);
            break;
        }
    }
    return [$paths, $revised];
}

/** The input of one fal request. Parameters come from the spec of the model; custom parameters of the settings are added. */
function nibblyAiFalInput(array $spec, array $service, array $p, array $references, int $n): array {
    $input = ['prompt' => nibblyAiUtf8Prefix((string)$p['prompt'], 8000)];
    $ratio = nibblyAiImageRequestedRatio($p);
    $aspects = (array)($spec['aspects'] ?? []);
    if ($ratio !== 'auto' && $aspects) {
        $nearest = nibblyAiImageNearestAspect($ratio, $aspects);
        if (!empty($spec['aspectParam'])) $input[$spec['aspectParam']] = $nearest;
        elseif (!empty($spec['sizeParam']) && !empty($spec['sizePresets'][$nearest])) $input[$spec['sizeParam']] = $spec['sizePresets'][$nearest];
    }
    if (!empty($spec['countParam']) && $n > 1) $input[$spec['countParam']] = $n;
    if (!empty($spec['formatParam']) && !empty($spec['formats'])) {
        $format = (string)$p['outputFormat'];
        $input[$spec['formatParam']] = in_array($format, $spec['formats'], true) ? $format : (in_array('png', $spec['formats'], true) ? 'png' : (string)$spec['formats'][0]);
    }
    if (!empty($spec['resolutionParam']) && !empty($spec['resolutions'])) $input[$spec['resolutionParam']] = nibblyAiImageResolutionFor($p['imageScale'] ?? null, (array)$spec['resolutions']);
    if (!empty($spec['qualityParam']) && !empty($spec['qualities']) && in_array((string)$p['quality'], $spec['qualities'], true)) $input[$spec['qualityParam']] = (string)$p['quality'];
    if ($references) {
        $input[(string)($spec['references']['param'] ?? 'image_urls')] = array_map('nibblyAiReferenceImageDataUrl', $references);
    }
    return $input + $service['extraParams'];
}

/**
 * The queue part of the adapters that submit tasks and poll them (fal.ai, Comet's Seedream). What the request ledger
 * already knows is not submitted again; tasks with an id are polled until they finish or the request times out; the
 * result addresses are downloaded; the ledger is cleaned afterwards, so a stopped job resumes without paying twice.
 *
 * @param int[]    $batches images per task
 * @param callable $submit  fn(int $index, int $n): array  the task: id plus whatever poll needs
 * @param callable $poll    fn(array $task): array  ['state' => 'waiting'|'running'|'done', 'urls' => string[]]; a RuntimeException with a 4xx code is final, anything else is tried again
 */
function nibblyAiImageTaskRun(array $img, array $p, string $model, array $batches, callable $submit, callable $poll): array {
    $requestId = $GLOBALS['nibblyAiRequestId'] ?? '';
    $entry = nibblyAiLoadUsage()['reservations'][$requestId] ?? [];
    if ($entry && (($entry['provider'] ?? '') !== ($img['provider'] ?? '') || ($entry['baseUrl'] ?? '') !== ($img['baseUrl'] ?? ''))) {
        throw new RuntimeException('Restore the original AI provider settings to resume this request.');
    }
    if (!empty($entry['outputs']) && !array_filter($entry['outputs'], fn($path) => !is_file(dirname(__DIR__, 2) . $path))) return [$entry['outputs'], []];
    $saved = $entry['tasks'] ?? [];
    $tasks = [];
    foreach ($batches as $index => $n) {
        if (isset($saved[$index])) {
            if (empty($saved[$index]['id'])) throw new RuntimeException('Provider submission is uncertain. Check the provider before starting another request.');
            if (!in_array($saved[$index]['state'] ?? '', ['success', 'fail'], true)) $tasks[$index] = true;
            continue;
        }
        $saved[$index] = ['state' => 'submitting', 'model' => $model];
        if ($requestId !== '') nibblyAiRequestPatch($requestId, ['tasks' => $saved]);
        $task = $submit($index, $n);
        if (empty($task['id'])) throw new RuntimeException('The image service did not return a request ID.');
        $saved[$index] = $task + ['state' => 'waiting', 'model' => $model];
        if ($requestId !== '') nibblyAiRequestPatch($requestId, ['tasks' => $saved]);
        $tasks[$index] = true;
    }
    $deadline = microtime(true) + nibblyAiRequestTimeout($img);
    $urls = [];
    $failures = [];
    foreach ($saved as $task) {
        if (($task['state'] ?? '') === 'success' && !empty($task['urls'])) array_push($urls, ...$task['urls']);
    }
    while ($tasks && microtime(true) < $deadline) {
        foreach (array_keys($tasks) as $index) {
            try {
                $result = $poll($saved[$index]);
                if (($result['state'] ?? '') === 'done') {
                    $saved[$index]['state'] = 'success';
                    $saved[$index]['urls'] = array_values((array)$result['urls']);
                    array_push($urls, ...$saved[$index]['urls']);
                    unset($tasks[$index]);
                } else {
                    $saved[$index]['state'] = ($result['state'] ?? '') === 'running' ? 'running' : 'waiting';
                }
            } catch (RuntimeException $e) {
                // A failed request is final; a hiccup of the connection is tried again until the deadline.
                $code = (int)$e->getCode();
                if ($code >= 400 && $code < 500 && !in_array($code, [408, 429], true)) {
                    $saved[$index]['state'] = 'fail';
                    $failures[] = $e->getMessage();
                    unset($tasks[$index]);
                }
            }
            if ($requestId !== '') nibblyAiRequestPatch($requestId, ['tasks' => $saved, 'updatedAt' => gmdate('c')]);
        }
        if ($tasks) usleep(nibblyAiImagePollMicros());
    }
    if ($tasks) throw new RuntimeException('The image service did not finish in time. The provider jobs may still be running.');
    if (!$urls) throw new RuntimeException($failures[0] ?? 'The image service returned no usable image.');
    $paths = [];
    foreach (array_slice($urls, 0, (int)$p['count']) as $url) $paths[] = nibblyAiImageStore(nibblyAiImageFetchBinary($img, $url), $p, count($paths) + 1);
    if ($requestId !== '') {
        // The signed result addresses are of no use once the images are stored: do not keep them in the ledger.
        foreach ($saved as $index => $task) unset($saved[$index]['urls']);
        nibblyAiRequestPatch($requestId, ['outputs' => $paths, 'tasks' => $saved]);
    }
    return [$paths, []];
}

/** fal.ai queue: submit, poll the status URL, fetch the result URL, download. */
function nibblyAiImageAdapterFal(array $img, array $service, array $p): array {
    $spec = $service['spec'];
    $base = rtrim((string)$img['baseUrl'], '/');
    $headers = ['Content-Type: application/json', 'Accept: application/json', 'Authorization: Key ' . $img['apiKey']];
    $getHeaders = ['Accept: application/json', 'Authorization: Key ' . $img['apiKey']];
    $references = array_slice((array)$p['referencePaths'], 0, max(1, (int)($spec['references']['max'] ?? 8)));
    $endpoint = (string)$p['model'];
    if ((array)$p['referencePaths']) {
        if (empty($spec['references']['editModel'])) throw new RuntimeException('This image model does not take reference images. Choose a model with an edit endpoint or remove the reference images.');
        $endpoint = (string)$spec['references']['editModel'];
    }
    $perTask = max(1, (int)($spec['maxCount'] ?? 1));
    $batches = [];
    for ($left = (int)$p['count']; $left > 0; $left -= $perTask) $batches[] = min($perTask, $left);
    $submit = function (int $index, int $n) use ($img, $service, $spec, $p, $references, $base, $headers, $endpoint): array {
        $response = nibblyAiExecuteJsonRequest($img, $base . '/' . $endpoint, $headers, nibblyAiFalInput($spec, $service, $p, $references, $n));
        $id = trim((string)($response['request_id'] ?? ''));
        $statusUrl = (string)($response['status_url'] ?? '');
        $resultUrl = (string)($response['response_url'] ?? '');
        $root = preg_replace('#^(fal-ai/[^/]+|[^/]+/[^/]+).*$#', '$1', $endpoint);
        // Only addresses of the service itself are followed (the key goes with them); otherwise use the documented pattern.
        if (!nibblyAiImageTrustedUrl($statusUrl, $base)) $statusUrl = $base . '/' . $root . '/requests/' . rawurlencode($id) . '/status';
        if (!nibblyAiImageTrustedUrl($resultUrl, $base)) $resultUrl = $base . '/' . $root . '/requests/' . rawurlencode($id);
        return ['id' => $id, 'statusUrl' => $statusUrl, 'responseUrl' => $resultUrl];
    };
    $poll = function (array $task) use ($img, $getHeaders): array {
        $status = nibblyAiImageGetJson($img, (string)$task['statusUrl'], $getHeaders);
        $state = strtoupper((string)($status['status'] ?? ''));
        if ($state !== 'COMPLETED') return ['state' => $state === 'IN_PROGRESS' ? 'running' : 'waiting'];
        if (!empty($status['error'])) throw new RuntimeException(nibblyAiProviderErrorMessage($status, 'The image service reported an error.'), 422);
        $result = nibblyAiImageGetJson($img, (string)$task['responseUrl'], $getHeaders);
        $found = [];
        foreach ((array)($result['images'] ?? (isset($result['image']) ? [$result['image']] : [])) as $image) {
            $url = is_array($image) ? (string)($image['url'] ?? '') : (string)$image;
            if (preg_match('#^(https?://|data:image/)#i', $url)) $found[] = $url;
        }
        if (!$found) throw new RuntimeException('The image service returned no image.', 422);
        return ['state' => 'done', 'urls' => $found];
    };
    return nibblyAiImageTaskRun($img, $p, $endpoint, $batches, $submit, $poll);
}

/** Comet API's asynchronous images route (Seedream): create a task, poll it, download. One image per task. */
function nibblyAiImageAdapterCometTask(array $img, array $service, array $p): array {
    $spec = $service['spec'];
    $base = rtrim((string)$img['baseUrl'], '/');
    $headers = ['Content-Type: application/json', 'Accept: application/json', 'Authorization: Bearer ' . $img['apiKey']];
    $getHeaders = ['Accept: application/json', 'Authorization: Bearer ' . $img['apiKey']];
    if ((array)$p['referencePaths']) throw new RuntimeException('This image model does not take reference images on Comet.');
    $size = nibblyAiImageResolutionFor($p['imageScale'] ?? null, (array)($spec['resolutions'] ?? ['2K']));
    $batches = array_fill(0, (int)$p['count'], 1);
    $submit = function (int $index, int $n) use ($img, $service, $p, $base, $headers, $size): array {
        $body = ['model' => (string)$p['model'], 'prompt' => nibblyAiUtf8Prefix((string)$p['prompt'], 8000), 'size' => $size, 'response_format' => 'url', 'watermark' => false, 'async' => true];
        $response = nibblyAiExecuteJsonRequest($img, $base . '/images/generations', $headers, $body + $service['extraParams']);
        return ['id' => trim((string)($response['data']['task_id'] ?? $response['task_id'] ?? ''))];
    };
    $poll = function (array $task) use ($img, $base, $getHeaders): array {
        $response = nibblyAiImageGetJson($img, $base . '/images/generations/' . rawurlencode((string)$task['id']), $getHeaders);
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];
        $status = strtolower((string)($data['status'] ?? ''));
        if ($status === 'failure' || $status === 'failed') throw new RuntimeException(nibblyAiProviderErrorMessage(['message' => $data['fail_reason'] ?? ''], 'The image service reported an error.'), 422);
        if ($status !== 'success') return ['state' => 'waiting'];
        $url = (string)($data['data'][0]['url'] ?? '');
        if (!preg_match('#^https?://#i', $url)) throw new RuntimeException('The image service returned no image.', 422);
        return ['state' => 'done', 'urls' => [$url]];
    };
    return nibblyAiImageTaskRun($img, $p, (string)$p['model'], $batches, $submit, $poll);
}

/** The body of one Gemini generateContent request (Comet API). */
function nibblyAiGeminiBody(array $spec, array $service, array $p, array $references): array {
    $parts = [['text' => nibblyAiUtf8Prefix((string)$p['prompt'], 8000)]];
    foreach (array_slice($references, 0, max(1, (int)($spec['references']['max'] ?? 8))) as $path) {
        $dataUrl = nibblyAiReferenceImageDataUrl((string)$path);
        [$meta, $data] = explode(',', $dataUrl, 2);
        $parts[] = ['inline_data' => ['mime_type' => substr($meta, 5, strpos($meta, ';') - 5), 'data' => $data]];
    }
    $image = [];
    $ratio = nibblyAiImageRequestedRatio($p);
    if ($ratio !== 'auto' && !empty($spec['aspectParam'])) $image[$spec['aspectParam']] = nibblyAiImageNearestAspect($ratio, (array)($spec['aspects'] ?? []));
    if (!empty($spec['resolutionParam']) && !empty($spec['resolutions'])) $image[$spec['resolutionParam']] = nibblyAiImageResolutionFor($p['imageScale'] ?? null, (array)$spec['resolutions']);
    $config = ['responseModalities' => ['TEXT', 'IMAGE']];
    if ($image) $config['imageConfig'] = $image;
    return ['contents' => [['role' => 'user', 'parts' => $parts]], 'generationConfig' => $config] + $service['extraParams'];
}

/** The image and texts of a Gemini response. Thought parts are skipped; the last remaining image part is the result. */
function nibblyAiGeminiExtract(array $response): array {
    $binary = null;
    $texts = [];
    foreach ((array)($response['candidates'][0]['content']['parts'] ?? []) as $part) {
        if (!is_array($part) || !empty($part['thought'])) continue;
        $inline = $part['inlineData'] ?? $part['inline_data'] ?? null;
        if (is_array($inline) && !empty($inline['data'])) {
            $decoded = base64_decode((string)$inline['data'], true);
            if ($decoded === false || $decoded === '') throw new RuntimeException('The image service returned invalid image data.');
            $binary = $decoded;
        } elseif (is_string($part['text'] ?? null) && trim($part['text']) !== '') {
            $texts[] = trim($part['text']);
        }
    }
    return [$binary, $texts];
}

/** Gemini generateContent (Comet API): one request per image. A later failure after the first image ends the run with what exists. */
function nibblyAiImageAdapterGemini(array $img, array $service, array $p): array {
    $spec = $service['spec'];
    $url = rtrim((string)$img['baseUrl'], '/') . '/v1beta/models/' . rawurlencode((string)$p['model']) . ':generateContent';
    $headers = ['Content-Type: application/json', 'Accept: application/json', 'Authorization: Bearer ' . $img['apiKey']];
    $references = (array)$p['referencePaths'];
    if ($references && empty($spec['references'])) throw new RuntimeException('This image model does not take reference images.');
    $body = nibblyAiGeminiBody($spec, $service, $p, $references);
    $paths = [];
    $texts = [];
    $img['limits']['requestTimeoutSeconds'] = max(300, nibblyAiRequestTimeout($img));
    for ($i = 0; $i < (int)$p['count']; $i++) {
        try {
            $response = nibblyAiExecuteJsonRequest($img, $url, $headers, $body);
            [$binary, $found] = nibblyAiGeminiExtract($response);
            if ($binary === null) throw new RuntimeException($found ? 'The image service answered with text only: ' . nibblyAiUtf8Prefix($found[0], 200) : 'The image service returned no image.');
            $paths[] = nibblyAiImageStore($binary, $p, count($paths) + 1);
            $texts = array_merge($texts, $found);
        } catch (Throwable $e) {
            if (!$paths) throw $e;
            nibblyAiAudit('image-partial', false, ['requested' => (int)$p['count'], 'created' => count($paths), 'message' => $e->getMessage()]);
            break;
        }
    }
    return [$paths, $texts];
}
