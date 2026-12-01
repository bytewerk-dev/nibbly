<?php
/** Shared page tools. Reviews touch text nodes only; metadata writes merge a small allowlist. */
require_once __DIR__ . '/ai/copilot-context.php';

function nibblyPageToolsDocument(string $html): array {
    $doc = new DOMDocument('1.0', 'UTF-8');
    $previous = libxml_use_internal_errors(true);
    try { $doc->loadHTML('<?xml encoding="UTF-8"><html><body><div id="nb-review-root">' . $html . '</div></body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING); }
    finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
    $xpath = new DOMXPath($doc);
    $root = $doc->getElementById('nb-review-root');
    if (!$root) throw new RuntimeException('Invalid HTML content');
    $nodes = $xpath->query('.//text()[not(ancestor::script or ancestor::style or ancestor::code or ancestor::pre or ancestor::svg)]', $root);
    return [$doc, $root, $nodes];
}

/** Complete editorial text inventory, including nested blocks; no navigation, URLs, dates or configuration. */
function nibblyPageToolsSegments(array $data): array {
    $result = [];
    $walk = static function (array $object, string $prefix = '', int $depth = 0) use (&$walk, &$result): void {
        if ($depth > 20) return;
        foreach ($object as $key => $value) {
            $path = $prefix === '' ? (string)$key : $prefix . '.' . $key;
            if (nibblyCopilotIsSensitivePath($path) || preg_match('/^(seo|nav|breadcrumb|structure|visibility|source|import|migration|metadata)(\.|$)/i', $path)) continue;
            if (is_array($value)) { $walk($value, $path, $depth + 1); continue; }
            if (!is_string($value) || trim($value) === '' || nibblyCopilotIsStructuralPath($path)) continue;
            $leaf = strtolower((string)$key);
            if (!preg_match('/(?:^|\.)(?:text|html|content)\.[^.]+$/', $path) && !in_array($leaf, ['title','subtitle','heading','subheading','text','content','html','description','excerpt','summary','caption','label','alt','imagealt','quote','intro','body','answer','question','name'], true)) continue;
            if (preg_match('~^(https?://|/?assets/)~i', trim($value))) continue;
            $html = nibblyCopilotFieldType($path, $value) === 'html';
            $texts = $html ? iterator_to_array(nibblyPageToolsDocument($value)[2]) : [$value];
            foreach ($texts as $index => $node) {
                $text = $html ? $node->nodeValue : $node;
                if (trim($text) === '') continue;
                // Long paragraphs are reviewed in bounded, word-aligned pieces, not silently truncated.
                preg_match_all('/[\s\S]{1,3500}(?:\s+|$)|[\s\S]{1,3500}/u', $text, $parts, PREG_OFFSET_CAPTURE);
                foreach ($parts[0] as [$part, $offset]) {
                    $result[] = ['id' => count($result), 'path' => $path, 'node' => $html ? $index : -1, 'offset' => $offset, 'text' => $part];
                }
            }
        }
    };
    $walk($data);
    return $result;
}

function nibblyPageToolsBatch(array $segments, int $cursor): array {
    $batch = []; $length = 0;
    foreach (array_slice($segments, $cursor) as $segment) {
        $size = mb_strlen($segment['text']);
        if ($batch && ($length + $size > 7000 || count($batch) >= 24)) break;
        $batch[] = $segment; $length += $size;
    }
    return $batch;
}

/** Apply only explicitly selected, unchanged text segments. HTML attributes and element structure cannot be generated. */
function nibblyPageToolsApplyReview(array $data, array $changes): array {
    $segments = nibblyPageToolsSegments($data); $groups = []; $seen = [];
    foreach ($changes as $change) {
        $id = $change['id'] ?? null;
        if (!is_int($id) || isset($seen[$id]) || !isset($segments[$id])) throw new RuntimeException('Invalid review target');
        $seen[$id] = true; $segment = $segments[$id];
        if (!is_string($change['before'] ?? null) || $change['before'] !== $segment['text']) throw new RuntimeException('The text changed. Please run the review again.');
        if (!is_string($change['after'] ?? null) || trim($change['after']) === '' || mb_strlen($change['after']) > 7000) throw new RuntimeException('Invalid replacement text');
        $segment['after'] = $change['after']; $groups[$segment['path']][] = $segment;
    }
    foreach ($groups as $path => $items) {
        $original = getNestedValue($data, $path);
        usort($items, static fn($a, $b) => $b['offset'] <=> $a['offset']);
        if ($items[0]['node'] === -1) {
            foreach ($items as $item) $original = substr_replace($original, $item['after'], $item['offset'], strlen($item['text']));
            // Plain text fields must remain plain text in templates using trusted editable HTML.
            setNestedValue($data, $path, strip_tags($original));
        } else {
            [$doc, $root, $nodes] = nibblyPageToolsDocument($original);
            foreach ($items as $item) {
                $node = $nodes->item($item['node']);
                $node->nodeValue = substr_replace($node->nodeValue, $item['after'], $item['offset'], strlen($item['text']));
            }
            $html = ''; foreach ($root->childNodes as $child) $html .= $doc->saveHTML($child);
            setNestedValue($data, $path, $html);
        }
    }
    return $data;
}

function nibblyPageToolsMetadata(array $data): array {
    $result = [];
    foreach (['image','imageAlt','photoCredit','imageLayout'] as $key) $result[$key] = is_string($data[$key] ?? null) ? $data[$key] : '';
    $result['seo'] = is_array($data['seo'] ?? null) ? $data['seo'] : [];
    return $result;
}

function nibblyPageToolsMergeMetadata(array $data, array $patch): array {
    foreach (['imageAlt','photoCredit'] as $key) {
        if (array_key_exists($key, $patch)) $data[$key] = mb_substr(trim(strip_tags((string)$patch[$key])), 0, 500);
    }
    if (array_key_exists('image', $patch)) {
        $image = trim((string)$patch['image']);
        if ($image !== '') $image = nibblyCopilotNormalizeImagePath($image);
        if ($image === '' && trim((string)$patch['image']) !== '') throw new RuntimeException('Invalid image path');
        $data['image'] = $image;
    }
    if (array_key_exists('imageLayout', $patch) && in_array($patch['imageLayout'], ['', 'column','full','hidden'], true)) {
        if ($patch['imageLayout'] === '') unset($data['imageLayout']);
        else $data['imageLayout'] = $patch['imageLayout'];
    }
    if (is_array($patch['seo'] ?? null)) {
        $seo = is_array($data['seo'] ?? null) ? $data['seo'] : [];
        foreach (['title'=>120,'description'=>260,'answerSummary'=>500,'ogTitle'=>120,'ogDescription'=>260] as $key=>$limit) {
            if (array_key_exists($key, $patch['seo'])) $seo[$key] = mb_substr(trim(strip_tags((string)$patch['seo'][$key])), 0, $limit);
        }
        foreach (['canonical','ogImage','robots','sitemap'] as $key) if (array_key_exists($key, $patch['seo'])) $seo[$key] = $patch['seo'][$key];
        $data['seo'] = $seo;
    }
    return $data;
}

/** A browser observation supplements the data check for template-generated headings. It never writes content. */
function nibblyPageToolsRenderedFacts(string $json): ?array {
    if (strlen($json) > 16000) return null;
    $raw = json_decode($json, true);
    if (!is_array($raw) || !is_int($raw['h1Count'] ?? null) || $raw['h1Count'] < 0 || $raw['h1Count'] > 100) return null;
    $headings = [];
    foreach (array_slice((array)($raw['headings'] ?? []), 0, 40) as $heading) {
        if (is_string($heading)) $headings[] = mb_substr(strip_tags($heading), 0, 160);
    }
    return ['h1Count'=>$raw['h1Count'], 'headings'=>$headings];
}
function nibblyPageToolsRenderedHealth(array $health, ?array $facts): array {
    if ($facts === null) return $health;
    $hadMissing = in_array(t('seo.h1_missing'), $health['issues'], true);
    $health['issues'] = array_values(array_filter($health['issues'], static fn($s)=>$s !== t('seo.h1_missing') && $s !== t('seo.no_issues')));
    if ($hadMissing) $health['score'] += 14;
    if ($facts['h1Count'] === 0) { $health['issues'][] = t('page_tools.h1_missing'); $health['score'] -= 14; }
    elseif ($facts['h1Count'] > 1) { $health['issues'][] = t('page_tools.h1_multiple'); $health['score'] -= 8; }
    if (!$health['issues']) $health['issues'][] = t('seo.no_issues');
    $health['score'] = max(0, min(100, $health['score']));
    $health['status'] = $health['score'] >= 85 ? 'green' : ($health['score'] >= 60 ? 'yellow' : 'red');
    $health['label'] = t('seo.' . $health['status']);
    $health['rendered'] = true;
    return $health;
}
