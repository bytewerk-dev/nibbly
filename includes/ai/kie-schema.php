<?php
/** Metadata only. Chat and image model IDs have been validated by the respective catalog adapter. */
function nibblyAiKieModelSchema(string $base, string $model, array $headers): array {
    $url = $base . '/' . implode('/', array_map('rawurlencode', explode('/', $model))) . '/schema';
    $response = nibblyAiImageLiveGet($url, $headers);
    if (($response['code'] ?? null) === 429) {
        usleep(1100000);
        $response = nibblyAiImageLiveGet($url, $headers);
    }
    if (($response['code'] ?? null) !== 200 || ($response['data']['model'] ?? null) !== $model
        || !is_array($response['data']['openapi'] ?? null)) {
        throw new RuntimeException('Kie.ai did not return the schema for the selected model.');
    }
    return $response['data']['openapi'];
}

/** Resolve local OpenAPI references only, and only along the part of the schema being inspected. */
function nibblyAiKieSchemaNode($node, array $document): array {
    if (!is_array($node)) throw new UnexpectedValueException('Invalid Kie.ai schema.');
    $seen = [];
    while (isset($node['$ref'])) {
        $ref = $node['$ref'];
        if (!is_string($ref) || !str_starts_with($ref, '#/') || isset($seen[$ref]) || count($seen) >= 32) {
            throw new UnexpectedValueException('Unresolved Kie.ai schema reference.');
        }
        $seen[$ref] = true;
        // A constrained reference needs full JSON Schema intersection to prove support.
        if (array_diff(array_keys($node), ['$ref', 'description', 'summary', 'title'])) {
            throw new UnexpectedValueException('Unsupported Kie.ai schema constraints.');
        }
        $node = $document;
        foreach (explode('/', substr($ref, 2)) as $token) {
            $token = str_replace(['~1', '~0'], ['/', '~'], $token);
            if (!is_array($node[$token] ?? null)) throw new UnexpectedValueException('Missing Kie.ai schema component.');
            $node = $node[$token];
        }
    }
    return $node;
}

/** Properties of the JSON body actually sent by the POST operation. */
function nibblyAiKieRequestFields(array $operation, array $document): array {
    $body = nibblyAiKieSchemaNode($operation['requestBody'] ?? [], $document);
    $schema = nibblyAiKieSchemaNode($body['content']['application/json']['schema'] ?? [], $document);
    $fields = $schema['properties'] ?? [];
    if (!is_array($fields)) throw new UnexpectedValueException('Invalid Kie.ai request properties.');
    return $fields;
}

function nibblyAiKieCustomTool($schema, array $document, string $path, int $depth = 0): string {
    if ($depth > 8) return 'unverified';
    $schema = nibblyAiKieSchemaNode($schema, $document);
    $variants = $schema['oneOf'] ?? $schema['anyOf'] ?? null;
    if (is_array($variants)) {
        $status = 'no_tools';
        foreach ($variants as $variant) {
            try {
                $candidate = nibblyAiKieCustomTool($variant, $document, $path, $depth + 1);
            } catch (UnexpectedValueException $error) {
                $candidate = 'unverified';
            }
            if ($candidate === 'ready') return 'ready';
            if ($candidate === 'unverified') $status = 'unverified';
        }
        return $status;
    }
    $fields = $schema['properties'] ?? [];
    if (!is_array($fields) || !$fields || isset($schema['allOf'])) return 'unverified';
    $type = nibblyAiKieSchemaNode($fields['type'] ?? [], $document);
    $types = $type['enum'] ?? [$type['const'] ?? null];
    if (!is_array($types) || !is_array($schema['required'] ?? [])) return 'unverified';
    $messages = str_ends_with($path, '/messages');
    if ($messages) {
        if (in_array('type', $schema['required'] ?? [], true)) return 'no_tools'; // Our Messages tools omit the discriminator.
    } else {
        if (!in_array('function', $types, true)) return 'no_tools';
        if (str_ends_with($path, '/chat/completions')) {
            $function = nibblyAiKieSchemaNode($fields['function'] ?? [], $document);
            $fields = $function['properties'] ?? [];
        }
    }
    $name = nibblyAiKieSchemaNode($fields['name'] ?? [], $document);
    $params = $fields[$messages ? 'input_schema' : 'parameters'] ?? null;
    if (($name['type'] ?? '') !== 'string' || isset($name['const']) || isset($name['enum']) || !is_array($params)) {
        return 'no_tools';
    }
    $params = nibblyAiKieSchemaNode($params, $document);
    return ($params['type'] ?? 'object') === 'object' ? 'ready' : 'no_tools';
}

function nibblyAiKieToolSchemaStatus(string $model, array $document): string {
    $path = nibblyAiKieChatPath($model);
    $operation = $document['paths'][$path]['post'] ?? [];
    if (!is_array($operation) || !$operation || $path === null) return 'unverified';
    if (!empty($operation['deprecated'])) return 'no_tools';
    if (preg_match('/\bchat[ -]only\b|not yet been adapted for agent use/i', (string)($operation['description'] ?? ''))) return 'chat_only';
    try {
        $fields = nibblyAiKieRequestFields($operation, $document);
        if (!$fields) return 'unverified';
        $modelSchema = nibblyAiKieSchemaNode($fields['model'] ?? [], $document);
        if (isset($modelSchema['enum']) && (!is_array($modelSchema['enum']) || !in_array($model, $modelSchema['enum'], true))) return 'unverified';
        if (isset($modelSchema['const']) && $modelSchema['const'] !== $model) return 'unverified';
        if (!isset($fields['tools'])) return 'no_tools';
        $tools = nibblyAiKieSchemaNode($fields['tools'], $document);
        return nibblyAiKieCustomTool($tools['items'] ?? [], $document, $path);
    } catch (UnexpectedValueException $error) {
        return 'unverified';
    }
}
