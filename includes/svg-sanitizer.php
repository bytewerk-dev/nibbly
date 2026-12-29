<?php
/**
 * Neutralise active content in uploaded SVG files.
 *
 * SVG is XML and may carry scripts, event handlers, external references and
 * SMIL animations that set dangerous attributes. Browsers execute these when
 * the file is opened directly (`/assets/images/logo.svg`), so an uploaded SVG
 * is a stored-XSS vector. This sanitiser rewrites the file with the active
 * parts removed; it refuses files it cannot parse or that carry an inline DTD.
 */

/** Allow only navigational schemes in SVG hyperlinks; block javascript:, data:, etc. */
function nibblySvgIsSafeHref(string $value): bool {
    $probe = preg_replace('/[\x00-\x20\x7f]+/', '', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($probe === '') return true;
    if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', (string)$probe, $match)) {
        return in_array(strtolower($match[1]), ['http', 'https', 'mailto', 'tel'], true);
    }
    return true; // relative path, fragment or query — safe
}

/**
 * Rewrite an SVG file in place with active content removed. Returns false when
 * the file cannot be parsed as SVG or carries a construct we refuse to store
 * (inline DTD/entities — XXE and entity-expansion risk); the caller then
 * discards the upload.
 */
function nibblySanitizeSvgFile(string $path, bool $checkOnly = false): bool {
    if (!class_exists('DOMDocument')) return false; // cannot sanitise → refuse the upload
    $raw = @file_get_contents($path);
    if ($raw === false || trim($raw) === '') return false;
    // No inline DTD or entities: defeats XXE and billion-laughs before parsing.
    if (preg_match('/<!(DOCTYPE|ENTITY)/i', $raw)) return false;

    $document = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $loaded = $document->loadXML($raw, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if (!$loaded || !$document->documentElement
        || strtolower($document->documentElement->localName) !== 'svg') {
        return false;
    }

    if ($checkOnly) {
        // Ignore formatting whitespace around a stylesheet (e.g. the shipped favicon).
        foreach ($document->getElementsByTagName('style') as $style) {
            if ($style->childElementCount) return false;
            $style->textContent = trim($style->textContent);
        }
        $original = $document->saveXML();
    }

    // Elements that run code or embed foreign/remote content have no place in a static image.
    $removeTags = ['script', 'foreignobject', 'handler', 'iframe', 'embed', 'object', 'audio', 'video'];
    // Animation elements are kept unless they target an event handler or a hyperlink.
    $animationTags = ['set', 'animate', 'animatetransform', 'animatemotion'];

    /** Strip CSS comments, @import, expression(), and external url() references from <style> blocks. */
    $sanitizeCss = static function (string $css): string {
        $css = preg_replace('/\/\*[\s\S]*?\*\//', '', $css) ?? '';
        $css = preg_replace_callback('/\\\\([0-9a-f]{1,6})\s?/i', static function (array $m): string {
            $code = hexdec($m[1]);
            return ($code > 0 && $code <= 0x10ffff) ? (mb_chr($code, 'UTF-8') ?: '') : '';
        }, $css) ?? $css;
        $css = preg_replace('/@import\b[^;{}]*(?:;|$)/i', '', $css) ?? '';
        $css = preg_replace('/expression\s*\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\)/i', '', $css) ?? '';
        $css = preg_replace_callback('/url\s*\(([^)]*)\)/i', static function (array $m): string {
            $inner = trim($m[1], " \t\r\n\0\x0B\"'");
            if ($inner !== '' && str_starts_with($inner, '#') && !preg_match('/[\x00-\x20\x7f]/', $inner)) {
                return 'url(' . $inner . ')';
            }
            return '';
        }, $css) ?? '';
        return trim($css);
    };

    // Strip event handlers, dangerous link targets and url() payloads from one element.
    $cleanAttributes = function (DOMElement $element): void {
        $tag = strtolower($element->localName);
        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->localName);
            $nodeName = strtolower($attribute->nodeName);
            $value = (string)$attribute->value;
            if (str_starts_with($name, 'on')) { $element->removeAttributeNode($attribute); continue; }
            if ($name === 'href' || $nodeName === 'xlink:href') {
                $probe = preg_replace('/[\x00-\x20\x7f]+/', '', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $trimmedProbe = trim((string)$probe);
                if (in_array($tag, ['image', 'use'], true)) {
                    if ($trimmedProbe !== '' && preg_match('/^(?:[a-z][a-z0-9+.\-]*:|\/\/)/i', $trimmedProbe)) {
                        $element->removeAttributeNode($attribute);
                        continue;
                    }
                } elseif (!nibblySvgIsSafeHref($value)) {
                    $element->removeAttributeNode($attribute);
                    continue;
                }
            }
            // Paint/style properties must never reference external/active url() targets or CSS expressions.
            if (in_array($name, ['style', 'filter', 'fill', 'stroke', 'mask', 'clip-path'], true)) {
                $cssProbe = preg_replace('/\/\*[\s\S]*?\*\//', '', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $cssProbe = preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]+/', '', (string)$cssProbe);
                $cssProbe = preg_replace_callback('/\\\\([0-9a-f]{1,6})\s?/i', static function (array $m): string {
                    $code = hexdec($m[1]);
                    return ($code > 0 && $code <= 0x10ffff) ? (mb_chr($code, 'UTF-8') ?: '') : '';
                }, (string)$cssProbe);
                $cssProbe = str_replace('\\', '', (string)$cssProbe);
                if (preg_match('/url\s*\(\s*["\']?\s*(?:https?:|\/\/|javascript:|data:)/i', $cssProbe)
                    || ($name === 'style' && preg_match('/(?:@import\b|expression\s*\()/i', $cssProbe))) {
                    $element->removeAttributeNode($attribute);
                }
            }
        }
    };

    $walk = function (DOMNode $node) use (&$walk, $removeTags, $animationTags, $cleanAttributes, $sanitizeCss): void {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMProcessingInstruction) { $node->removeChild($child); continue; }
            if (!$child instanceof DOMElement) continue;

            $tag = strtolower($child->localName);
            if (in_array($tag, $removeTags, true)) { $node->removeChild($child); continue; }

            if ($tag === 'style') {
                $cleanAttributes($child);
                $cleanedCss = $sanitizeCss($child->textContent);
                if ($cleanedCss === '') {
                    $node->removeChild($child);
                    continue;
                }
                while ($child->firstChild) {
                    $child->removeChild($child->firstChild);
                }
                $child->appendChild($child->ownerDocument->createTextNode($cleanedCss));
                continue;
            }

            // SMIL that animates onload/href can inject script; drop the whole element.
            if (in_array($tag, $animationTags, true)) {
                $attributeName = strtolower(trim($child->getAttribute('attributeName')));
                if ($attributeName !== '' && (str_starts_with($attributeName, 'on')
                    || $attributeName === 'href' || $attributeName === 'xlink:href')) {
                    $node->removeChild($child);
                    continue;
                }
            }

            $cleanAttributes($child);
            $walk($child);
        }
    };
    // The root <svg> can carry onload/href itself, so clean it before recursing.
    $cleanAttributes($document->documentElement);
    $walk($document->documentElement);

    $output = $document->saveXML();
    if ($output === false) return false;
    if ($checkOnly) return $original === $output;
    return @file_put_contents($path, $output) !== false;
}
