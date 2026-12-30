<?php
/**
 * Content Loader - Loads content from JSON files
 */

require_once __DIR__ . '/../admin/lang/i18n.php';
require_once __DIR__ . '/access-guard.php';
require_once __DIR__ . '/ai-labels.php';
require_once __DIR__ . '/media-sizes.php';
require_once __DIR__ . '/public-strings.php';
require_once __DIR__ . '/html-sanitizer.php';
require_once __DIR__ . '/news-helper.php';

if (!defined('CONTENT_BASE_PATH')) {
    define('CONTENT_BASE_PATH', __DIR__ . '/../content/pages/');
}

// Page templates load this file with a plain include. If it is already loaded (the admin
// process, a render scan) a second include must do nothing instead of redeclaring every
// function, so everything below sits in one block that runs once.
if (!defined('NIBBLY_CONTENT_LOADER_LOADED')) {
define('NIBBLY_CONTENT_LOADER_LOADED', true);

/**
 * Allowed HTML tags for content areas (XSS protection)
 */
function sanitizeHtml($html) {
    require_once __DIR__ . '/html-sanitizer.php';
    return nibblySanitizeRichHtml((string)$html);
}

/**
 * Render modes without side effects (define before rendering):
 *  - NIBBLY_CONTENT_SCAN: render as an editor to read the editable structure.
 *    isAdminLoggedIn() is true without starting a session and nothing is written.
 *  - NIBBLY_CONTENT_READONLY: render (e.g. a preview) without writing to content.
 */
function nibblyContentScanActive(): bool {
    return (defined('NIBBLY_CONTENT_SCAN') && NIBBLY_CONTENT_SCAN) || !empty($GLOBALS['nibblyContentScanDepth']);
}

/**
 * Scan mode for part of a request (the constant switches a whole process).
 * Calls nest; always end in a finally block.
 */
function nibblyContentScanBegin(): void {
    $GLOBALS['nibblyContentScanDepth'] = (int)($GLOBALS['nibblyContentScanDepth'] ?? 0) + 1;
}

function nibblyContentScanEnd(): void {
    $GLOBALS['nibblyContentScanDepth'] = max(0, (int)($GLOBALS['nibblyContentScanDepth'] ?? 0) - 1);
}

function nibblyContentReadonly(): bool {
    return nibblyContentScanActive()
        || (defined('NIBBLY_CONTENT_READONLY') && NIBBLY_CONTENT_READONLY)
        || !empty($GLOBALS['nibblyContentReadonlyRuntime']) // preview: set when the request is known to be one
        || !empty($_SERVER['HTTP_X_NIBBLY_READONLY']); // background dashboard/tool probes must never mutate page JSON
}

// Even a signed-out page view can expire old notifications when their deadline is due.
if (PHP_SAPI !== 'cli' && !nibblyContentReadonly()) {
    require_once __DIR__ . '/notification-history.php';
    nibblyExpireNoticesIfDue();
}

/** News posts and events replaced in memory (preview, render check): id => record, null = removed. */
function nibblyNewsOverlay(): array {
    return is_array($GLOBALS['nibblyNewsOverlay'] ?? null) ? $GLOBALS['nibblyNewsOverlay'] : [];
}

function nibblyEventsOverlay(): array {
    return is_array($GLOBALS['nibblyEventsOverlay'] ?? null) ? $GLOBALS['nibblyEventsOverlay'] : [];
}

/**
 * In-memory content that replaces the stored JSON of a page while rendering
 * (preview, render check). Use these helpers rather than writing the global
 * directly, so cached copies are invalidated. Pass null to remove one page.
 */
function nibblyContentOverlaySet($page, $data) {
    if (is_array($data)) {
        $GLOBALS['nibblyContentOverlay'][$page] = $data;
    } else {
        unset($GLOBALS['nibblyContentOverlay'][$page]);
    }
    $GLOBALS['nibblyContentOverlayVersion'] = (int)($GLOBALS['nibblyContentOverlayVersion'] ?? 0) + 1;
}

function nibblyContentOverlayClear() {
    $GLOBALS['nibblyContentOverlay'] = [];
    $GLOBALS['nibblyContentOverlayVersion'] = (int)($GLOBALS['nibblyContentOverlayVersion'] ?? 0) + 1;
}

function nibblyContentOverlayFor($page) {
    $overlay = $GLOBALS['nibblyContentOverlay'][$page] ?? null;
    return is_array($overlay) ? $overlay : null;
}

/**
 * Check if admin is logged in
 */
function isAdminLoggedIn() {
    if (nibblyContentScanActive()) {
        return true;
    }
    return nibblyAccessIsLoggedIn();
}

/**
 * Load content from JSON file
 * @param string $page Page name (e.g. 'de_beispiel')
 * @return array Content array or empty array if not found
 */
function loadContent($page) {
    $overlay = nibblyContentOverlayFor($page);
    if ($overlay !== null) {
        return $overlay;
    }
    $filepath = CONTENT_BASE_PATH . $page . '.json';

    if (!file_exists($filepath)) {
        return ['sections' => []];
    }

    $content = json_decode(file_get_contents($filepath), true);
    return $content ?: ['sections' => []];
}

/**
 * Returns the section type display name
 */
function getBlockTypes() {
    static $blockTypes = null;
    if ($blockTypes === null) {
        $blockTypes = require __DIR__ . '/block-types.php';
        // Trusted, site-owned module definitions; content JSON cannot select PHP files.
        $siteFile = __DIR__ . '/site-block-types.php';
        if (is_file($siteFile)) {
            foreach ((array)(require $siteFile) as $key => $definition) {
                if (preg_match('/^site-[a-z0-9-]+$/', $key) && is_array($definition)) {
                    $definition['siteModule'] = true;
                    $blockTypes[$key] = $definition;
                }
            }
        }
        $icons = require __DIR__ . '/block-icons.php';
        foreach ($blockTypes as &$definition) $definition['iconSvg'] = $icons[$definition['icon'] ?? 'text'] ?? $icons['text'];
        unset($definition);
    }
    return $blockTypes;
}

/**
 * Text block styles: core list (includes/text-styles.php) merged with the site's
 * content/text-styles.json (same key overrides, "label" may be a map of language codes).
 * Returns key => ['label' => string, 'class' => string].
 */
function getTextStyles() {
    static $styles = null;
    if ($styles !== null) return $styles;
    $styles = require __DIR__ . '/text-styles.php';
    $sitePath = dirname(__DIR__) . '/content/text-styles.json';
    $site = file_exists($sitePath) ? json_decode((string)file_get_contents($sitePath), true) : null;
    $lang = function_exists('_nbAdminLang') ? _nbAdminLang() : (defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en');
    foreach (is_array($site) ? $site : [] as $key => $def) {
        if (!is_array($def) || !preg_match('/^[a-z][a-z0-9_-]*$/i', (string)$key)) continue;
        $label = $def['label'] ?? $key;
        if (is_array($label)) $label = $label[$lang] ?? reset($label);
        $class = trim(preg_replace('/[^A-Za-z0-9_\- ]+/', '', (string)($def['class'] ?? '')));
        $styles[$key] = ['label' => (string)$label, 'class' => $class !== '' ? $class : 'text-style--' . $key];
    }
    return $styles;
}

/** CSS class of a text block style; "" for the plain block or an unknown key. */
function textStyleClass($style) {
    $styles = getTextStyles();
    return isset($styles[(string)$style]) ? $styles[(string)$style]['class'] : '';
}

/** Options of the "style" select of text blocks (plain block first). */
function textStyleOptions() {
    $options = [['value' => '', 'label' => t('option.default')]];
    foreach (getTextStyles() as $key => $def) $options[] = ['value' => $key, 'label' => $def['label']];
    return $options;
}

function getSectionTypeName($type) {
    // Legacy alias
    if ($type === 'project') return t('block.card');

    $blockTypes = getBlockTypes();
    return $blockTypes[$type]['label'] ?? $type;
}

/**
 * Renders a section based on its type
 * @param array $section Section data
 * @param int $index Section index
 * @param bool $editable Make editable
 * @return string HTML output
 */
function renderSection($section, $index = 0, $editable = false, $page = '') {
    $html = '';
    $innerHtml = '';

    // Resolve legacy type aliases
    $type = $section['type'];
    if ($type === 'project') $type = 'card';

    // Look up renderer file from registry
    $blockTypes = getBlockTypes();
    $rendererFile = __DIR__ . '/block-renderers/' . $type . '.php';
    if (!empty($blockTypes[$type]['siteModule'])) {
        $rendererFile = dirname(__DIR__) . '/templates/blocks/' . $type . '.php';
    }

    if (isset($blockTypes[$type]) && file_exists($rendererFile)) {
        $innerHtml = (function() use ($section, $editable, $rendererFile, $page, $index) {
            return require $rendererFile;
        })();
    }

    $isHiddenSection = !empty($section['hidden']);

    // If editable, wrap in container
    if ($editable && !empty($innerHtml)) {
        $sectionId = htmlspecialchars($section['id'] ?? 'section_' . $index);
        $sectionType = htmlspecialchars($section['type']);
        $typeName = getSectionTypeName($section['type']);
        $hiddenAttr = $isHiddenSection ? ' data-hidden="true"' : '';

        $html .= '<div class="editable-section" data-section-index="' . $index . '" data-section-type="' . $sectionType . '" data-section-id="' . $sectionId . '"' . $hiddenAttr . '>' . "\n";
        $html .= '<div class="editable-overlay"><span class="editable-icon">&#9998; ' . $typeName . '</span></div>' . "\n";
        $html .= $innerHtml;
        $html .= '</div>' . "\n";
    } elseif ($isHiddenSection) {
        // Hidden sections produce no output for visitors
        $html = '';
    } else {
        $html = $innerHtml;
    }

    return $html;
}

/**
 * Renders all sections of a page
 * @param string $page Page name
 * @param bool $staggerCards Enable stagger animation on card grids
 * @return string HTML output of all sections
 */
function renderAllSections($page, $staggerCards = false) {
    $content = loadContent($page);
    $siteRenderer = __DIR__ . '/site-sections.php';
    if (is_file($siteRenderer)) {
        $rendered = (static function() use ($siteRenderer,$page,$content) { return require $siteRenderer; })();
        if (is_string($rendered)) return $rendered;
    }
    $html = '';
    $isEditable = isAdminLoggedIn();

    if ($isEditable) {
        $html .= '<div class="editable-content-area" data-content-page="' . htmlspecialchars($page) . '">' . "\n";
    }

    if (!empty($content['sections'])) {
        $inCardGrid = false;
        $sectionCount = count($content['sections']);

        foreach ($content['sections'] as $index => $section) {
            $isCard = in_array($section['type'] ?? '', ['card', 'project']);
            $nextIsCard = isset($content['sections'][$index + 1]) &&
                          in_array($content['sections'][$index + 1]['type'] ?? '', ['card', 'project']);

            if ($isCard && !$inCardGrid) {
                $gridClass = 'cards-grid' . ($staggerCards ? ' stagger-reveal' : '');
                $html .= '<div class="' . $gridClass . '">' . "\n";
                $inCardGrid = true;
            }

            $html .= renderSection($section, $index, $isEditable, $page);

            if ($inCardGrid && (!$nextIsCard || $index === $sectionCount - 1)) {
                $html .= '</div>' . "\n";
                $inCardGrid = false;
            }
        }
    }

    if ($isEditable) {
        if (empty($content['sections'])) {
            require_once dirname(__DIR__) . '/admin/lang/i18n.php';
            $html .= '<button type="button" class="nb-first-block" data-add-first-section>' . htmlspecialchars(t('create.first_block')) . '</button>';
        }
        $html .= '</div>' . "\n";
    }

    return $html;
}

/**
 * Gets a specific value from content
 * @param string $page Page name
 * @param string $key Key (e.g. 'title')
 * @return mixed Value or null
 */
function getContentValue($page, $key) {
    $content = loadContent($page);
    return $content[$key] ?? null;
}

// ============================================================
// EDITABLE FIELDS FOR CUSTOM LAYOUTS
// ============================================================

/**
 * Navigate a nested array using dot notation.
 * Example: getNestedValue($data, 'hero.title') returns $data['hero']['title']
 */
function getNestedValue($data, $dotKey) {
    $keys = explode('.', $dotKey);
    $current = $data;
    foreach ($keys as $key) {
        if (!is_array($current) || !array_key_exists($key, $current)) {
            return null;
        }
        $current = $current[$key];
    }
    return $current;
}

/**
 * Load content with per-request caching.
 * Prevents re-reading JSON on every editableText() call.
 */
function &loadContentCached($page) {
    static $cache = [];
    // An overlay gets its own cache slot, so setting or changing it never serves stale data.
    $key = nibblyContentOverlayFor($page) !== null
        ? $page . '#overlay' . (int)($GLOBALS['nibblyContentOverlayVersion'] ?? 0)
        : $page;
    if (!isset($cache[$key])) {
        $cache[$key] = loadContent($page);
    }
    return $cache[$key];
}

/**
 * Set a nested value using dot notation for auto-generation.
 */
function setNestedValue(&$data, $dotKey, $value) {
    if (!is_array($data)) $data = [];
    $keys = explode('.', $dotKey);
    $current = &$data;
    foreach ($keys as $i => $key) {
        if ($i === count($keys) - 1) {
            $current[$key] = $value;
        } else {
            if (!isset($current[$key]) || !is_array($current[$key])) {
                $current[$key] = [];
            }
            $current = &$current[$key];
        }
    }
}

/**
 * Track fields that were auto-generated during this request.
 * Returns the list when called without arguments.
 */
function autoGeneratedFields($page = null, $fieldKey = null) {
    static $fields = [];
    if ($page === null) return $fields;
    $fields[] = ['page' => $page, 'field' => $fieldKey];
}

/** Whether the template supplied any initial content for the field. */
function nibblyFieldHasDefaultContent($value): bool {
    if (!is_array($value)) {
        return $value !== null && (!is_string($value) || trim($value) !== '');
    }
    foreach ($value as $key => $part) {
        // editableLink uses # for a link without a destination.
        if ($key === 'href' && $part === '#') continue;
        if (nibblyFieldHasDefaultContent($part)) return true;
    }
    return false;
}

/** An undeclared field may be required by a site template. */
function nibblyGeneratedFieldIsOptional(array $data, string $path): bool {
    if (!preg_match('/^sections\.(\d+)\.(.+)$/D', $path, $parts)) return false;
    $type = $data['sections'][$parts[1]]['type'] ?? '';
    $definition = getBlockTypes()[$type === 'project' ? 'card' : $type] ?? [];
    foreach ($definition['fields'] ?? [] as $field) {
        if ($field['key'] === $parts[2]) return ($field['required'] ?? true) === false;
    }
    return false;
}

/** Keep all writes tracked, but omit empty optional fields from the notice. */
function autoGeneratedNoticeFields(): array {
    $notices = [];
    foreach (autoGeneratedFields() as $field) {
        $data = loadContentCached($field['page']);
        $path = $field['field'];
        if (!nibblyFieldHasDefaultContent(getNestedValue($data, $path)) && nibblyGeneratedFieldIsOptional($data, $path)) continue;
        $notices[] = $field;
    }
    return $notices;
}

/**
 * Auto-generate a missing field in the JSON file during admin browsing.
 * When an editable function encounters a key that doesn't exist in the JSON,
 * this writes the fallback value to disk so the Content Editor can see it.
 * Tracked via autoGeneratedFields() and surfaced as a toast notification.
 */
function autoGenerateContentField($page, $fieldKey, $value) {
    if (empty($page) || empty($fieldKey)) return;
    // Scan and preview renders must never write, and an overlay is not what is on disk.
    if (nibblyContentReadonly() || nibblyContentOverlayFor($page) !== null) return;

    require_once __DIR__ . '/json-store.php';
    $filepath = CONTENT_BASE_PATH . $page . '.json';
    $latest = null;
    $created = false;
    $ok = nibblyJsonUpdate($filepath, static function (&$data) use ($page, $fieldKey, $value, &$latest, &$created) {
        $cursor = $data;
        $exists = true;
        foreach (explode('.', $fieldKey) as $key) {
            if (!is_array($cursor) || !array_key_exists($key, $cursor)) { $exists = false; break; }
            $cursor = $cursor[$key];
        }
        if (!$exists) {
            $data['page'] = $data['page'] ?? $page;
            $data['lang'] = $data['lang'] ?? substr($page, 0, 2);
            setNestedValue($data, $fieldKey, $value);
            $data['lastModified'] = date('c');
            $created = true;
        }
        $latest = $data;
        return $created;
    });
    if ($latest !== null) { $cache = &loadContentCached($page); $cache = $latest; }
    if ($ok && $created) autoGeneratedFields($page, $fieldKey);
}

/**
 * Check if a field is marked as hidden via a sibling "__hidden" key.
 * E.g. for fieldKey "header.title", checks "header.title__hidden".
 */
function isFieldHidden($data, $fieldKey) {
    return getNestedValue($data, $fieldKey . '__hidden') === true;
}

/**
 * Render an editable plain-text field for custom layouts.
 * When admin is logged in: wraps text in a <span> with data attributes.
 * For visitors: outputs plain escaped text (or empty string if hidden).
 * If the key is missing from JSON and an admin is browsing, the $default
 * value is auto-written to the JSON file (see autoGenerateContentField).
 *
 * @param string $page     JSON page name (e.g. 'en_home')
 * @param string $fieldKey Dot-notation key (e.g. 'hero.title')
 * @param string $default  Fallback text — becomes initial JSON value on auto-write
 * @return string HTML output
 */
function editableText($page, $fieldKey, $default = '') {
    $data = loadContentCached($page);
    $value = getNestedValue($data, $fieldKey);
    if ($value === null) {
        $value = $default;
        if (isAdminLoggedIn()) {
            autoGenerateContentField($page, $fieldKey, $value);
        }
    }

    $hidden = isFieldHidden($data, $fieldKey);

    // Decode HTML entities first (e.g. &rarr; → →), then escape for safe output.
    // This prevents double-encoding when content contains named entities.
    $safeValue = htmlspecialchars(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

    if (isAdminLoggedIn()) {
        $hiddenAttr = $hidden ? ' data-hidden="true"' : '';
        return '<span class="editable-field" data-page="' . htmlspecialchars($page) . '" data-field="' . htmlspecialchars($fieldKey) . '"' . $hiddenAttr . '>'
            . $safeValue
            . '</span>';
    }

    // Hidden fields are not rendered for visitors
    if ($hidden) return '';
    return $safeValue;
}

/**
 * Render an editable rich-text (HTML) field for custom layouts.
 * When admin is logged in: wraps content in a <div> with data attributes.
 * For visitors: outputs sanitized HTML.
 * If the key is missing from JSON and an admin is browsing, the $default
 * value is auto-written to the JSON file (see autoGenerateContentField).
 *
 * @param string $page     JSON page name (e.g. 'en_home')
 * @param string $fieldKey Dot-notation key (e.g. 'hero.subtitle')
 * @param string $default  Fallback HTML — becomes initial JSON value on auto-write
 * @return string HTML output
 */
function editableHtml($page, $fieldKey, $default = '') {
    $data = loadContentCached($page);
    $value = getNestedValue($data, $fieldKey);
    if ($value === null) {
        $value = $default;
        if (isAdminLoggedIn()) {
            autoGenerateContentField($page, $fieldKey, $value);
        }
    }

    $hidden = isFieldHidden($data, $fieldKey);

    if (isAdminLoggedIn()) {
        $hiddenAttr = $hidden ? ' data-hidden="true"' : '';
        return '<div class="editable-field editable-field-html" data-page="' . htmlspecialchars($page) . '" data-field="' . htmlspecialchars($fieldKey) . '"' . $hiddenAttr . '>'
            . sanitizeHtml($value)
            . '</div>';
    }

    if ($hidden) return '';
    return nibblyImageHtmlEnrich(sanitizeHtml($value));
}

/**
 * Render an editable link/button for custom layouts.
 * Stores both text and href in JSON (fieldKey.text and fieldKey.href).
 * Admin: adds editable-field-link class + data attributes.
 * Visitor: outputs a normal <a> tag.
 * If the key is missing from JSON and an admin is browsing, {text, href}
 * is auto-written to the JSON file (see autoGenerateContentField).
 *
 * @param string $page        JSON page name
 * @param string $fieldKey    Dot-notation key (e.g. 'hero.cta1')
 * @param string $defaultText Fallback link text — becomes initial JSON value
 * @param string $defaultHref Fallback URL — becomes initial JSON value
 * @param string $class       CSS classes for the <a> tag
 * @param string $attrs       Extra HTML attributes (e.g. 'target="_blank" rel="noopener noreferrer"')
 * @return string HTML output
 */
function editableLink($page, $fieldKey, $defaultText = '', $defaultHref = '#', $class = '', $attrs = '') {
    $data = loadContentCached($page);
    $linkData = getNestedValue($data, $fieldKey);

    if ($linkData === null) {
        $linkData = ['text' => $defaultText, 'href' => $defaultHref];
        if (isAdminLoggedIn()) {
            autoGenerateContentField($page, $fieldKey, $linkData);
        }
    }

    $text = $defaultText;
    $href = $defaultHref;
    $target = '';
    $download = false;
    if (is_array($linkData)) {
        $text = $linkData['text'] ?? $defaultText;
        $href = $linkData['href'] ?? $defaultHref;
        $target = in_array($linkData['target'] ?? '', ['_blank', '_self'], true) ? $linkData['target'] : '';
        $download = !empty($linkData['download']);
    } elseif (is_string($linkData)) {
        $text = $linkData;
    }

    // Block javascript: and other dangerous schemes stored in the link target.
    $href = nibblySanitizeHref((string)$href);

    $hidden = isFieldHidden($data, $fieldKey);
    $classAttr = $class ? ' class="' . htmlspecialchars($class) . '"' : '';
    $extraAttrs = $attrs ? ' ' . $attrs : '';
    // Merge link options with template-supplied attributes while preserving unrelated markup.
    $rel = '';
    $extraAttrs = preg_replace_callback('~(\s+)([\w:-]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+)))?~', static function ($match) use (&$target, &$rel) {
        $name = strtolower($match[2]);
        if ($name !== 'target' && $name !== 'rel') return $match[0];
        $value = html_entity_decode($match[3] ?? $match[4] ?? $match[5] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($name === 'rel') $rel = $value;
        elseif ($target === '') $target = $value;
        return '';
    }, $extraAttrs, -1, $unusedCount, PREG_UNMATCHED_AS_NULL);
    [$target, $rel] = nibblyEditorialLinkOptions($href, (string)$target, $rel);
    $targetAttr = $target !== '' ? ' target="' . htmlspecialchars($target, ENT_QUOTES) . '"' : '';
    if ($rel !== '') $targetAttr .= ' rel="' . htmlspecialchars($rel, ENT_QUOTES) . '"';
    $downloadAttr = $download ? ' download' : '';

    // Decode HTML entities first (e.g. &rarr; → →), then escape for safe output.
    // This prevents double-encoding: &rarr; would become &amp;rarr; without decode.
    $safeText = htmlspecialchars(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

    if (isAdminLoggedIn()) {
        $hiddenAttr = $hidden ? ' data-hidden="true"' : '';
        return '<a href="' . htmlspecialchars($href) . '"' . $classAttr . $extraAttrs . $targetAttr . $downloadAttr
            . ' data-editable-link data-page="' . htmlspecialchars($page) . '" data-field="' . htmlspecialchars($fieldKey) . '"' . $hiddenAttr . '>'
            . $safeText . '</a>';
    }

    if ($hidden) return '';
    return '<a href="' . htmlspecialchars($href) . '"' . $classAttr . $extraAttrs . $targetAttr . $downloadAttr . '>'
        . $safeText . '</a>';
}

/**
 * Render an editable image for custom layouts.
 * Stores src and alt in JSON (fieldKey.src and fieldKey.alt).
 * Admin: adds editable-field-image class + data attributes.
 * Visitor: outputs a normal <img> tag.
 * If the key is missing from JSON and an admin is browsing, {src, alt}
 * is auto-written to the JSON file (see autoGenerateContentField).
 *
 * @param string $page       JSON page name
 * @param string $fieldKey   Dot-notation key (e.g. 'hero.image')
 * @param string $defaultSrc Fallback image path — becomes initial JSON value
 * @param string $defaultAlt Fallback alt text — becomes initial JSON value
 * @param string $class      CSS classes for the <img> tag
 * @param array  $options    Visitor markup (nibblyImageTag): lazy (default true), sizes, srcset, attrs
 * @return string HTML output
 */
function editableImage($page, $fieldKey, $defaultSrc = '', $defaultAlt = '', $class = '', array $options = []) {
    $data = loadContentCached($page);
    $imgData = getNestedValue($data, $fieldKey);

    if ($imgData === null) {
        $imgData = ['src' => $defaultSrc, 'alt' => $defaultAlt];
        if (isAdminLoggedIn()) {
            autoGenerateContentField($page, $fieldKey, $imgData);
        }
    }

    $src = $defaultSrc;
    $alt = $defaultAlt;
    if (is_array($imgData)) {
        $src = $imgData['src'] ?? $defaultSrc;
        $alt = $imgData['alt'] ?? $defaultAlt;
    } elseif (is_string($imgData)) {
        $src = $imgData;
    }

    $hidden = isFieldHidden($data, $fieldKey);
    $classAttr = $class ? ' class="' . htmlspecialchars($class) . '"' : '';

    if (isAdminLoggedIn()) {
        $hiddenAttr = $hidden ? ' data-hidden="true"' : '';
        return '<img src="' . htmlspecialchars(nibblyAssetUrl((string)$src)) . '" alt="' . htmlspecialchars($alt) . '"' . $classAttr
            . ' data-editable-image data-page="' . htmlspecialchars($page) . '" data-field="' . htmlspecialchars($fieldKey) . '"' . $hiddenAttr . '>'
            . nibblyAiLabelHtml((string)$src);
    }

    if ($hidden) return '';
    return nibblyImageTag((string)$src, (string)$alt, $options + ['class' => (string)$class])
        . nibblyAiLabelHtml((string)$src);
}

/**
 * Render an editable image whose src and alt live at two separate
 * dot-notation keys (not nested inside a single {src, alt} object).
 * Used by block renderers where the JSON schema already stores src
 * and alt as sibling fields (e.g. image block: sections.N.src, sections.N.alt).
 * Does NOT auto-write on missing keys — schema is expected to exist.
 *
 * @param string $page        JSON page name
 * @param string $srcFieldKey Dot-notation key for src (e.g. 'sections.3.src')
 * @param string $altFieldKey Dot-notation key for alt (e.g. 'sections.3.alt')
 * @param string $defaultSrc  Fallback image path
 * @param string $defaultAlt  Fallback alt text
 * @param string $class       CSS classes for the <img> tag
 * @param array  $options     Visitor markup (nibblyImageTag): lazy (default true), sizes, srcset, attrs
 * @return string HTML output
 */
function editableImageSplit($page, $srcFieldKey, $altFieldKey, $defaultSrc = '', $defaultAlt = '', $class = '', array $options = []) {
    $data = loadContentCached($page);
    $src = getNestedValue($data, $srcFieldKey);
    $alt = getNestedValue($data, $altFieldKey);
    if ($src === null) $src = $defaultSrc;
    if ($alt === null) $alt = $defaultAlt;

    $hidden = isFieldHidden($data, $srcFieldKey);
    $classAttr = $class ? ' class="' . htmlspecialchars($class) . '"' : '';

    if (isAdminLoggedIn()) {
        $hiddenAttr = $hidden ? ' data-hidden="true"' : '';
        return '<img src="' . htmlspecialchars(nibblyAssetUrl((string)$src)) . '" alt="' . htmlspecialchars($alt) . '"' . $classAttr
            . ' data-editable-image data-image-format="split"'
            . ' data-page="' . htmlspecialchars($page) . '"'
            . ' data-field="' . htmlspecialchars($srcFieldKey) . '"'
            . ' data-alt-field="' . htmlspecialchars($altFieldKey) . '"'
            . $hiddenAttr . '>'
            . nibblyAiLabelHtml((string)$src);
    }

    if ($hidden) return '';
    return nibblyImageTag((string)$src, (string)$alt, $options + ['class' => (string)$class])
        . nibblyAiLabelHtml((string)$src);
}

/**
 * Render an editable icon token for custom layouts.
 * The value is intentionally stored as plain text (e.g. "heart-pulse",
 * "check", "icon-service") so templates can map it to their own icon system.
 */
function editableIcon($page, $fieldKey, $default = '', $class = '') {
    $data = loadContentCached($page);
    $value = getNestedValue($data, $fieldKey);
    if ($value === null) {
        $value = $default;
        if (isAdminLoggedIn()) {
            autoGenerateContentField($page, $fieldKey, $value);
        }
    }

    $hidden = isFieldHidden($data, $fieldKey);
    $classAttr = trim('editable-field editable-field-icon ' . $class);
    $safeValue = htmlspecialchars((string)$value);
    // External icon systems can use the plain token. Bundled animations need their SVG player target.
    $definition = is_string($value) ? (getAvailableIconDefinitions()[$value] ?? []) : [];
    $artwork = $safeValue;
    if (preg_match('/\sdata-nb-(?:ua|svg)=/i', $definition['svg'] ?? '')) {
        $artwork = renderIconSvg($value, '', getNestedValue($data, $fieldKey . 'Playback'));
        $artwork = str_replace('<svg ', '<svg width="1em" height="1em" aria-hidden="true" ', $artwork);
    }

    if (isAdminLoggedIn()) {
        $hiddenAttr = $hidden ? ' data-hidden="true"' : '';
        return '<span class="' . htmlspecialchars($classAttr) . '" data-editable-icon data-page="' . htmlspecialchars($page) . '" data-field="' . htmlspecialchars($fieldKey) . '" data-icon="' . $safeValue . '"' . $hiddenAttr . '>'
            . $artwork
            . '</span>';
    }

    if ($hidden) return '';
    return '<span class="' . htmlspecialchars($class) . '" data-icon="' . $safeValue . '">' . $artwork . '</span>';
}

// ============================================================
// EDITABLE GROUPS (Custom Layout Composite Editors)
// ============================================================

/**
 * Return HTML attributes for a custom editable group.
 * Use on an existing component wrapper when several editable fields should be
 * edited together in one modal (e.g. icon + title + text + link cards).
 *
 * @param string $page      JSON page name (e.g. 'en_home')
 * @param string $groupKey  Dot-notation base key (e.g. 'features.0')
 * @param array  $schema    ['label' => 'Feature', 'fields' => [...]]
 * @return string HTML attributes string or empty for visitors
 */
function editableGroupAttrs($page, $groupKey, $schema = []) {
    if (!isAdminLoggedIn()) return '';

    if (!nibblyGroupSchemaNeedsModal($schema)) {
        return '';
    }

    $schemaJson = json_encode($schema, JSON_UNESCAPED_UNICODE);
    if ($schemaJson === false) $schemaJson = '{}';

    return ' data-editable-group'
        . ' data-page="' . htmlspecialchars($page) . '"'
        . ' data-group="' . htmlspecialchars($groupKey) . '"'
        . ' data-group-schema="' . htmlspecialchars($schemaJson, ENT_QUOTES, 'UTF-8') . '"';
}

/**
 * Keep one-field plain-text groups inline-only. A group modal is worthwhile
 * for multiple related fields or any field with a specialized editor.
 */
function nibblyGroupSchemaNeedsModal($schema): bool {
    if (!is_array($schema)) return false;

    $fields = $schema['fields'] ?? [];
    if (!is_array($fields) || empty($fields)) return false;

    $fieldCount = 0;
    $hasSpecial = false;
    foreach ($fields as $field) {
        if (!is_array($field)) continue;
        $key = strtolower((string)($field['key'] ?? $field['path'] ?? ''));
        if ($key === '' || $key === 'hidden') continue;

        $fieldCount++;
        $type = strtolower((string)($field['type'] ?? 'text'));
        if (in_array($type, ['content-reference', 'image', 'link', 'icon', 'date', 'datetime', 'select', 'checkbox', 'number'], true)) {
            $hasSpecial = true;
        }
        if (preg_match('/^(image|imagesrc|src|photo|portrait|logo|avatar|cover|thumbnail|link|href|url|cta|button|buttonlink|icon|iconid|symbol)$/', $key)) {
            $hasSpecial = true;
        }
    }

    return $fieldCount > 1 || $hasSpecial;
}

/**
 * Start an admin-only editable group wrapper. The function echoes directly so
 * templates can use `<?php editableGroupStart(...); ?>` without `echo`.
 */
function editableGroupStart($page, $groupKey, $schema = [], $attrs = '') {
    if (!isAdminLoggedIn()) return '';
    $extraAttrs = trim($attrs);
    echo '<div class="editable-group"' . editableGroupAttrs($page, $groupKey, $schema) . ($extraAttrs ? ' ' . $extraAttrs : '') . '>';
    return '';
}

/**
 * Close an editable group wrapper opened with editableGroupStart().
 */
function editableGroupEnd() {
    if (!isAdminLoggedIn()) return '';
    echo '</div>';
    return '';
}

/**
 * Infer a structured group-editor schema from a list item/default item shape.
 * This is intentionally conservative: simple one-field text items stay inline
 * only, while cards with multiple fields or media/link/icon/date fields get a
 * modal editor that keeps related fields together.
 */
function nibblyInferGroupSchemaFromDefaults($defaults, $label = 'Item') {
    if (!is_array($defaults)) return [];

    $fields = [];
    $languageCodes = [];
    if (isset($GLOBALS['SITE_LANGUAGES']) && is_array($GLOBALS['SITE_LANGUAGES'])) {
        $languageCodes = array_keys($GLOBALS['SITE_LANGUAGES']);
    } elseif (defined('SITE_LANG_DEFAULT')) {
        $languageCodes = [SITE_LANG_DEFAULT];
    }
    foreach ($defaults as $key => $value) {
        if (!is_string($key) || $key === '' || $key === 'hidden') continue;

        $lower = strtolower($key);
        $type = 'text';
        $localized = false;

        if (preg_match('/^(image|imagesrc|src|photo|portrait|logo|avatar|cover|thumbnail)$/', $lower)) {
            $type = 'image';
        } elseif (preg_match('/^(link|href|url|cta|button|buttonlink)$/', $lower)) {
            $type = 'link';
        } elseif (preg_match('/^(text|description|desc|intro|body|content|copy|summary)$/', $lower)) {
            $type = 'textarea';
        } elseif (preg_match('/^(icon|iconid|symbol)$/', $lower)) {
            $type = 'icon';
        } elseif (preg_match('/^(date|startdate|enddate|time|datetime)$/', $lower)) {
            $type = 'text';
        }

        if (is_array($value)) {
            $valueKeys = array_keys($value);
            $localized = !empty($languageCodes) && !empty(array_intersect($languageCodes, $valueKeys));
            if (($value['type'] ?? '') === 'content-reference') {
                $type = 'content-reference';
            } elseif (array_key_exists('src', $value) || array_key_exists('alt', $value)) {
                $type = 'image';
            } elseif (array_key_exists('href', $value) || array_key_exists('text', $value)) {
                $type = 'link';
            }
        }

        $field = [
            'key' => $key,
            'type' => $type,
            'label' => ucwords(str_replace(['_', '-'], ' ', $key)),
        ];
        if ($localized) {
            $field['localized'] = true;
        }
        $fields[] = $field;
    }

    $hasSpecialField = false;
    foreach ($fields as $field) {
        if (in_array($field['type'], ['content-reference', 'image', 'link', 'icon'], true)) {
            $hasSpecialField = true;
            break;
        }
    }

    if (count($fields) < 2 && !$hasSpecialField) {
        return [];
    }

    return [
        'label' => $label,
        'fields' => $fields,
    ];
}

/**
 * Bind a non-editable element to a content value, so the visual editor refreshes
 * it live when that value changes (e.g. image previews or repeated labels that show
 * a field edited elsewhere). Images update their src; text and html their content.
 * For visitors: returns an empty string.
 *
 * @param string $page     JSON page name (e.g. 'en_home')
 * @param string $fieldKey Dot-notation key (e.g. 'features.items.0.image')
 * @param string $type     'image', 'text' or 'html'
 * @return string HTML attributes string or empty
 */
function contentBindAttrs($page, $fieldKey, $type = 'text') {
    if (!isAdminLoggedIn()) return '';
    $type = in_array($type, ['image', 'text', 'html'], true) ? $type : 'text';

    return ' data-nb-bind="' . $type . '"'
        . ' data-nb-bind-page="' . htmlspecialchars($page) . '"'
        . ' data-nb-bind-field="' . htmlspecialchars($fieldKey) . '"';
}

/**
 * Return list-item attributes plus a structured group-editor schema when the
 * item shape warrants a modal. Use this for card-like repeaters so editors get
 * both list controls and one modal for related item fields.
 */
function editableListGroupItemAttrs($page, $listKey, $index, $schema = [], $defaults = [], $label = 'Item') {
    if (!isAdminLoggedIn()) return '';

    if (empty($schema) && !empty($defaults)) {
        $schema = nibblyInferGroupSchemaFromDefaults($defaults, $label);
    }

    $attrs = editableListItemAttrs($page, $listKey, $index);
    if (!empty($schema)) {
        $attrs .= editableGroupAttrs($page, $listKey . '.' . (int)$index, $schema);
    }

    return $attrs;
}

// ============================================================
// EDITABLE LISTS (Repeatable Items)
// ============================================================

/**
 * Return HTML attributes for an editable list container.
 * Add these to the element that wraps all list items (e.g. the grid div).
 * For visitors: returns empty string.
 *
 * @param string $page      JSON page name (e.g. 'en_home')
 * @param string $listKey   Dot-notation key to the items object (e.g. 'features.items')
 * @param array  $defaults  Default values for new items (e.g. ['title' => 'New', 'desc' => ''])
 * @param array  $options   'min' / 'max': how many items the list may have. The visual editor
 *                          hides "add" at max and "delete" at min (hidden items count); the
 *                          template decides what visitors get beyond max.
 * @return string HTML attributes string or empty
 */
function editableListAttrs($page, $listKey, $defaults = [], array $options = []) {
    if (!isAdminLoggedIn()) return '';

    $limits = '';
    foreach (['min', 'max'] as $limit) {
        if (isset($options[$limit]) && is_numeric($options[$limit]) && (int)$options[$limit] >= 0) {
            $limits .= ' data-list-' . $limit . '="' . (int)$options[$limit] . '"';
        }
    }
    return ' data-editable-list'
        . ' data-list-page="' . htmlspecialchars($page) . '"'
        . ' data-list-key="' . htmlspecialchars($listKey) . '"'
        . ' data-list-defaults="' . htmlspecialchars(json_encode($defaults, JSON_UNESCAPED_UNICODE)) . '"'
        . $limits;
}

/**
 * Return HTML attributes for a single editable list item.
 * Add these to each repeating element (e.g. each card div).
 * For visitors: returns empty string.
 *
 * @param string $page      JSON page name
 * @param string $listKey   Dot-notation key to the items object
 * @param int    $index     Item index
 * @return string HTML attributes string or empty
 */
function editableListItemAttrs($page, $listKey, $index) {
    if (!isAdminLoggedIn()) return '';

    // Check if list item is hidden
    $data = loadContentCached($page);
    $items = getNestedValue($data, $listKey);
    $hidden = '';
    if (is_array($items) && isset($items[$index]) && is_array($items[$index]) && !empty($items[$index]['hidden'])) {
        $hidden = ' data-hidden="true"';
    }

    return ' data-list-page="' . htmlspecialchars($page) . '"'
        . ' data-list-key="' . htmlspecialchars($listKey) . '"'
        . ' data-list-index="' . (int)$index . '"'
        . $hidden;
}

/**
 * Get list items from JSON content, reading count dynamically.
 * Returns an indexed array of item data, sorted by numeric key.
 *
 * @param string $page     JSON page name
 * @param string $listKey  Dot-notation key to the items object (e.g. 'features.items')
 * @return array Indexed array of item data
 */
function editableListItems($page, $listKey) {
    $data = loadContentCached($page);
    $items = getNestedValue($data, $listKey);

    if (!is_array($items)) {
        return [];
    }

    // Sort by numeric key to ensure correct order
    ksort($items, SORT_NUMERIC);

    // For visitors, filter out hidden items
    if (!isAdminLoggedIn()) {
        $items = array_filter($items, function($item) {
            return !(is_array($item) && !empty($item['hidden']));
        });
        // Re-index to maintain sequential keys
        $items = array_values($items);
    }

    return $items;
}

/**
 * Render an editable paragraph list — a list of HTML blocks that admins can
 * add, remove, reorder, and edit inline (with the floating toolbar).
 *
 * Uses the existing editable list system internally. Each item is a single
 * editableHtml() field with key "{listKey}.{index}.content".
 *
 * @param string $page      Content page identifier (e.g. 'en_about')
 * @param string $listKey   Dot-notation key to the items object (e.g. 'intro.paragraphs')
 * @param array  $defaults  Default values for new items (default: ['content' => ''])
 * @return string HTML output
 */
function editableTextList($page, $listKey, $defaults = ['content' => '']) {
    $items = editableListItems($page, $listKey);
    $output = '';

    if (isAdminLoggedIn()) {
        // Admin: wrap in list container with editing attributes
        $output .= '<div class="editable-text-list" ' . editableListAttrs($page, $listKey, $defaults) . '>';
        foreach ($items as $i => $item) {
            $content = is_array($item) ? ($item['content'] ?? '') : '';
            $output .= '<div class="editable-text-list-item" ' . editableListItemAttrs($page, $listKey, $i) . '>';
            $output .= editableHtml($page, "$listKey.$i.content", $content);
            $output .= '</div>';
        }
        $output .= '</div>';
    } else {
        // Visitors: output clean HTML content only
        foreach ($items as $item) {
            $content = is_array($item) ? ($item['content'] ?? '') : '';
            if ($content !== '') {
                $output .= $content;
            }
        }
    }

    return $output;
}

/**
 * Return the core fallback icon set.
 * Sites can override or extend this via content/settings/iconset.json.
 *
 * @return array<string,array{label:string,tags:array,svg:string}>
 */
function getDefaultIconSet() {
    static $cache = null;
    if ($cache !== null) return $cache;

    $path = __DIR__ . '/default-iconset.json';
    if (is_file($path)) {
        $raw = json_decode(file_get_contents($path), true);
        $icons = normalizeIconSet($raw);
        if (!empty($icons)) {
            $cache = $icons;
            return $cache;
        }
    }

    $cache = getEmergencyDefaultIconSet();
    return $cache;
}

/**
 * Return a single hard-coded fallback icon for broken or missing icon files.
 * This keeps getIconSvg() safe even when both JSON icon sets are unavailable.
 *
 * @return array<string,array{label:string,tags:array,svg:string}>
 */
function getEmergencyDefaultIconSet() {
    return [
        'default' => [
            'label' => 'Default',
            'tags' => ['fallback'],
            'svg' => '<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/>',
            'viewBox' => '0 0 24 24',
        ],
    ];
}

/**
 * Path to the site-owned icon set. This lives below content/ so it survives
 * Nibbly core updates.
 */
function getIconSetPath() {
    $contentDir = defined('SETTINGS_PATH')
        ? dirname(SETTINGS_PATH)
        : (__DIR__ . '/../content');
    return $contentDir . '/settings/iconset.json';
}

/**
 * Very small SVG fragment sanitizer for icon inner markup.
 * Allows common SVG shape tags/attributes and strips scripts, event handlers,
 * external references, and full <svg> wrappers.
 */
function sanitizeIconSvgMarkup($svg) {
    $svg = trim((string)$svg);
    if ($svg === '') return '';
    $svg = preg_replace('#<\?xml[\s\S]*?\?>#i', '', $svg);
    $svg = preg_replace('#<!DOCTYPE[\s\S]*?>#i', '', $svg);
    $svg = preg_replace('#<\s*/?\s*svg\b[^>]*>#i', '', $svg);
    $svg = preg_replace('#<!--[\s\S]*?-->#', '', $svg);
    $svg = preg_replace('#<\s*script\b[^>]*>.*?<\s*/\s*script\s*>#is', '', $svg);
    $svg = preg_replace('#<\s*(metadata|desc|style|sodipodi:namedview)\b[^>]*>[\s\S]*?<\s*/\s*\1\s*>#is', '', $svg);
    $svg = preg_replace('#<\s*defs\b[^>]*>\s*(?:<\s*style\b[^>]*>[\s\S]*?<\s*/\s*style\s*>\s*)*<\s*/\s*defs\s*>#is', '', $svg);
    $svg = preg_replace('/\s+on[a-z]+\s*=\s*(["\']).*?\1/is', '', $svg);
    $svg = preg_replace('/\s+(href|xlink:href)\s*=\s*(["\'])\s*(?!#)[^"\']*\2/is', '', $svg);
    $svg = preg_replace('/\s+(class|style)\s*=\s*(["\']).*?\2/is', '', $svg);
    // The markup is inlined into an HTML page, where a namespace declaration on inner elements is noise.
    $svg = preg_replace('/\s+xmlns\s*=\s*(["\'])http:\/\/www\.w3\.org\/2000\/svg\1/i', '', $svg);

    $allowedTags = 'path|circle|ellipse|line|polyline|polygon|rect|g|defs|clipPath|mask|linearGradient|radialGradient|stop|title';
    $svg = preg_replace_callback('#</?([a-zA-Z][a-zA-Z0-9:-]*)(\s[^>]*)?>#', function($m) use ($allowedTags) {
        return preg_match('/^(' . $allowedTags . ')$/i', $m[1]) ? $m[0] : '';
    }, $svg);
    $svg = preg_replace('/^\s*(?:\.[\w-]+\s*\{[^}]*\}\s*)+/m', '', $svg);

    $previous = null;
    while ($previous !== $svg) {
        $previous = $svg;
        $svg = preg_replace('#<defs\b[^>]*>\s*</defs>#i', '', $svg);
        $svg = preg_replace('#<g\b[^>]*>\s*</g>#i', '', $svg);
        $svg = preg_replace('#<clipPath\b[^>]*>\s*</clipPath>#i', '', $svg);
        $svg = preg_replace('#<mask\b[^>]*>\s*</mask>#i', '', $svg);
    }

    return trim($svg);
}

/**
 * Normalize an SVG viewBox string. Falls back to the 24x24 icon grid used by
 * Nibbly's bundled icons.
 */
function normalizeIconViewBox($viewBox) {
    $viewBox = trim((string)$viewBox);
    if ($viewBox === '') {
        return '0 0 24 24';
    }

    $parts = preg_split('/[\s,]+/', $viewBox);
    if (count($parts) !== 4) {
        return '0 0 24 24';
    }

    $normalized = [];
    foreach ($parts as $part) {
        if (!is_numeric($part)) {
            return '0 0 24 24';
        }
        $normalized[] = rtrim(rtrim(sprintf('%.6F', (float)$part), '0'), '.');
    }

    if ((float)$normalized[2] <= 0 || (float)$normalized[3] <= 0) {
        return '0 0 24 24';
    }

    return implode(' ', $normalized);
}

/**
 * Extract a viewBox from a full <svg> wrapper before the wrapper is stripped.
 */
function extractIconViewBoxFromSvg($svg) {
    if (!is_string($svg)) {
        return '';
    }
    if (preg_match('#<\s*svg\b[^>]*\sviewBox\s*=\s*(["\'])(.*?)\1#is', $svg, $m)) {
        return normalizeIconViewBox($m[2]);
    }
    if (preg_match('#<\s*svg\b[^>]*\swidth\s*=\s*(["\'])([0-9.]+)(?:px)?\1[^>]*\sheight\s*=\s*(["\'])([0-9.]+)(?:px)?\3#is', $svg, $m)) {
        return normalizeIconViewBox('0 0 ' . $m[2] . ' ' . $m[4]);
    }
    return '';
}

/**
 * Decide whether an icon's inner markup is drawn with strokes or with filled
 * shapes. Any explicit stroke wins; a fill style is only assumed when every
 * drawing element carries its own fill, so core icons that mix stroked shapes
 * with a few filled dots stay stroke icons. Returns '' when undecidable.
 */
function detectIconStyleFromSvg($svg) {
    if (!is_string($svg) || trim($svg) === '') {
        return '';
    }
    if (preg_match('/\sstroke\s*=\s*(["\'])(?!\s*none\s*\1)[^"\']+\1/i', $svg)) {
        return 'stroke';
    }
    if (!preg_match_all('#<\s*(path|circle|ellipse|line|polyline|polygon|rect)\b([^>]*)>#i', $svg, $shapes, PREG_SET_ORDER)) {
        return '';
    }
    $groupFill = preg_match('/<\s*g\b[^>]*\sfill\s*=\s*(["\'])(?!\s*none\s*\1)[^"\']+\1/i', $svg) === 1;
    foreach ($shapes as $shape) {
        $hasFill = preg_match('/\sfill\s*=\s*(["\'])(?!\s*none\s*\1)[^"\']+\1/i', $shape[2]) === 1;
        if (!$hasFill && !$groupFill) {
            return '';
        }
    }
    return 'fill';
}

/**
 * Normalize a stroke width value to a short decimal string, or '' when the
 * value is empty or out of the sensible 0.25 - 6 range.
 */
function normalizeIconStrokeWidth($value) {
    if (is_string($value)) {
        $value = str_replace(',', '.', trim($value));
    }
    if ($value === '' || $value === null || !is_numeric($value)) {
        return '';
    }
    $number = round((float)$value, 2);
    if ($number < 0.25 || $number > 6) {
        return '';
    }
    return rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
}

/**
 * Site-wide icon rendering defaults stored under "_settings" in iconset.json.
 *
 * @return array{strokeWidth:string}
 */
function getIconSetSettings() {
    static $cache = null;
    if ($cache !== null) return $cache;

    $settings = ['strokeWidth' => '2'];
    $path = getIconSetPath();
    if (is_file($path)) {
        $raw = json_decode(file_get_contents($path), true);
        $normalized = normalizeIconSetSettings(is_array($raw) ? ($raw['_settings'] ?? null) : null);
        if ($normalized['strokeWidth'] !== '') {
            $settings['strokeWidth'] = $normalized['strokeWidth'];
        }
    }

    $cache = $settings;
    return $cache;
}

/**
 * Validate the "_settings" block of an icon set. Empty values mean "use the
 * built-in default".
 *
 * @return array{strokeWidth:string}
 */
function normalizeIconSetSettings($raw) {
    $settings = ['strokeWidth' => ''];
    if (is_array($raw) && array_key_exists('strokeWidth', $raw)) {
        $settings['strokeWidth'] = normalizeIconStrokeWidth($raw['strokeWidth']);
    }
    return $settings;
}

/**
 * When every stroked element of an icon shares one stroke-width (either on
 * each shape or on a wrapping <g>), move that value out of the markup so the
 * wrapper can control it. Icons with intentionally mixed widths are left
 * untouched.
 *
 * @return array{0:string,1:string} [markup without stroke-width, extracted width or '']
 */
function extractUniformIconStrokeWidth($svg) {
    $svg = (string)$svg;
    if (!preg_match_all('/\sstroke-width\s*=\s*(["\'])\s*([0-9.]+)(?:px)?\s*\1/i', $svg, $widths)) {
        return [$svg, ''];
    }
    $values = array_unique(array_map(function($value) {
        return normalizeIconStrokeWidth($value);
    }, $widths[2]));
    if (count($values) !== 1 || reset($values) === '') {
        return [$svg, ''];
    }

    $shapeCount = preg_match_all('#<\s*(path|circle|ellipse|line|polyline|polygon|rect)\b([^>]*)>#i', $svg, $shapes, PREG_SET_ORDER);
    $shapesWithWidth = 0;
    foreach ($shapes as $shape) {
        if (preg_match('/\sstroke-width\s*=/i', $shape[2])) {
            $shapesWithWidth++;
        }
    }
    $groupsWithWidth = preg_match_all('/<\s*g\b[^>]*\sstroke-width\s*=/i', $svg);
    $uniform = ($shapeCount > 0 && $shapesWithWidth === $shapeCount)
        || ($shapesWithWidth === 0 && $groupsWithWidth > 0);
    if (!$uniform) {
        return [$svg, ''];
    }

    $stripped = preg_replace('/\sstroke-width\s*=\s*(["\'])[^"\']*\1/i', '', $svg);
    return [trim($stripped), reset($values)];
}

function normalizeIconLibraryName(string $name): string {
    $name = trim($name);
    return strcasecmp($name, 'nibbly') === 0 ? 'nibbly' : $name;
}

/**
 * Normalize icon definitions from either the rich format
 * { "key": {"label": "...", "svg": "...", "tags": []} }
 * or the legacy/simple format { "key": "<path .../>" }.
 */
function normalizeIconSet($raw) {
    if (!is_array($raw)) return [];

    $icons = [];
    foreach ($raw as $key => $value) {
        if ($key === '_deleted' || $key === '_settings') continue;
        if (!is_string($key) || !preg_match('/^[a-zA-Z0-9_-]+$/', $key)) continue;

        if (is_string($value)) {
            $label = ucwords(str_replace(['-', '_'], ' ', $key));
            $tags = [];
            $svg = $value;
            $viewBox = extractIconViewBoxFromSvg($svg);
            $style = '';
            $strokeWidth = '';
            $createdAt = '';
            $updatedAt = '';
        } elseif (is_array($value)) {
            $label = isset($value['label']) && is_string($value['label']) ? $value['label'] : ucwords(str_replace(['-', '_'], ' ', $key));
            $tags = isset($value['tags']) && is_array($value['tags']) ? array_values(array_filter($value['tags'], 'is_string')) : [];
            $svg = isset($value['svg']) && is_string($value['svg']) ? $value['svg'] : '';
            $viewBox = isset($value['viewBox']) && is_string($value['viewBox'])
                ? normalizeIconViewBox($value['viewBox'])
                : extractIconViewBoxFromSvg($svg);
            $style = isset($value['style']) && is_string($value['style']) ? $value['style'] : '';
            $strokeWidth = array_key_exists('strokeWidth', $value) ? normalizeIconStrokeWidth($value['strokeWidth']) : '';
            $createdAt = isset($value['createdAt']) && is_string($value['createdAt']) ? $value['createdAt'] : '';
            $updatedAt = isset($value['updatedAt']) && is_string($value['updatedAt']) ? $value['updatedAt'] : '';
        } else {
            continue;
        }

        $svg = sanitizeIconSvgMarkup($svg);
        if ($svg === '') continue;

        // The markup decides between line and solid icons whenever it can; a stored style
        // only breaks ties. Older icon sets carry styles guessed per Iconify set, which
        // mislabels e.g. Heroicons "-solid" variants, so re-detecting repairs them in place.
        $detectedStyle = detectIconStyleFromSvg($svg);
        if ($detectedStyle !== '') {
            $style = $detectedStyle;
        } elseif (!in_array($style, ['fill', 'stroke'], true)) {
            $style = 'stroke';
        }
        if ($style === 'stroke' && $strokeWidth === '') {
            // A uniform width inside the markup would silently override the wrapper; lift it
            // into the editable field so the rendering stays the same but becomes adjustable.
            [$svg, $strokeWidth] = extractUniformIconStrokeWidth($svg);
        }

        $icons[$key] = [
            'label' => $label,
            'tags' => $tags,
            'svg' => $svg,
            'viewBox' => $viewBox ?: '0 0 24 24',
            'style' => $style,
            'strokeWidth' => $strokeWidth,
            'createdAt' => $createdAt ?? '',
            'updatedAt' => $updatedAt ?? '',
        ];
        // Missing values on older site overrides can inherit the bundled catalog metadata.
        foreach (['category', 'library'] as $field) {
            if (is_array($value) && isset($value[$field]) && is_string($value[$field])) {
                $icons[$key][$field] = $field === 'library' ? normalizeIconLibraryName($value[$field]) : trim($value[$field]);
            }
        }
    }

    return $icons;
}

/**
 * Extract hidden core icon keys from a site icon set.
 *
 * @return array<int,string>
 */
function getDeletedIconKeys($raw) {
    if (!is_array($raw) || !isset($raw['_deleted']) || !is_array($raw['_deleted'])) {
        return [];
    }

    $deleted = [];
    foreach ($raw['_deleted'] as $key) {
        if (is_string($key) && preg_match('/^[a-zA-Z0-9_-]+$/', $key)) {
            $deleted[] = $key;
        }
    }
    return array_values(array_unique($deleted));
}

/**
 * Return available icon definitions, merging core defaults with the site-owned
 * content/settings/iconset.json file when present.
 */
function getAvailableIconDefinitions() {
    static $cache = null;
    if ($cache !== null) return $cache;

    $icons = getDefaultIconSet();
    $path = getIconSetPath();

    if (is_file($path)) {
        $raw = json_decode(file_get_contents($path), true);
        foreach (getDeletedIconKeys($raw) as $deletedKey) {
            unset($icons[$deletedKey]);
        }
        $customIcons = normalizeIconSet($raw);
        if (!empty($customIcons)) {
            $icons = array_merge($icons, $customIcons);
        }
    }

    if (empty($icons['default'])) {
        $defaults = getEmergencyDefaultIconSet();
        $icons['default'] = $defaults['default'];
    }

    $cache = $icons;
    return $cache;
}

/**
 * Return available icon SVG path markup keyed by icon identifier.
 *
 * @return array<string,string>
 */
function getAvailableIcons() {
    $icons = [];
    foreach (getAvailableIconDefinitions() as $key => $definition) {
        $icons[$key] = $definition['svg'];
    }
    return $icons;
}

/**
 * Map an icon identifier to SVG path markup.
 * Used for feature cards and similar elements where icons are stored as IDs in JSON.
 *
 * @param string $iconId Icon identifier (e.g. 'database', 'edit', 'shield')
 * @return string SVG inner markup (paths, circles, etc.)
 */
function getIconSvg($iconId) {
    $icons = getAvailableIcons();

    return $icons[$iconId] ?? $icons['default'];
}

/**
 * Map an icon identifier to the full normalized icon definition.
 *
 * @param string $iconId Icon identifier
 * @return array{label:string,tags:array,svg:string,viewBox:string}
 */
function getIconDefinition($iconId) {
    $icons = getAvailableIconDefinitions();

    return $icons[$iconId] ?? $icons['default'];
}

/**
 * Render a complete SVG for an icon identifier, preserving custom viewBox
 * values while keeping the old getIconSvg() inner-markup helper available.
 */
function renderIconSvg($iconId, $attributes = '', $playback = []) {
    $icon = getIconDefinition($iconId);
    $icon['strokeWidth'] = $icon['strokeWidth'] ?? '';
    $viewBox = htmlspecialchars($icon['viewBox'] ?? '0 0 24 24', ENT_QUOTES, 'UTF-8');
    $attributes = trim((string)$attributes);
    $svg = $icon['svg'];
    // The icon's own presentation applies unless the caller sets fill or stroke. Other
    // attributes, such as aria-hidden or a class, are added to it.
    if (!preg_match('/(?:^|\s)(?:fill|stroke)\s*=/i', $attributes)) {
        if (($icon['style'] ?? 'stroke') === 'fill') {
            $presentation = 'fill="currentColor"';
            $svg = preg_replace('/\s+stroke\s*=\s*(["\'])currentColor\1/i', '', $svg);
        } else {
            $strokeWidth = $icon['strokeWidth'] !== '' ? $icon['strokeWidth'] : getIconSetSettings()['strokeWidth'];
            $presentation = 'fill="none" stroke="currentColor" stroke-width="' . htmlspecialchars($strokeWidth, ENT_QUOTES, 'UTF-8') . '" stroke-linecap="round" stroke-linejoin="round"';
        }
        $attributes = trim($presentation . ' ' . $attributes);
    }

    return '<svg viewBox="' . $viewBox . '" ' . $attributes . nibblyIconPlaybackAttrs($playback) . '>' . $svg . '</svg>';
}

// The player owns both lists, so the editors, saved placements and the website cannot drift apart.
function nibblyIconPlayerList(string $name): array {
    static $source = null;
    if ($source === null) $source = (string)@file_get_contents(__DIR__ . '/../js/useanimations.js');
    $list = preg_match('/^const ' . $name . ' = (\{.*\});$/m', $source, $match) ? json_decode($match[1], true) : null;
    return is_array($list) ? $list : [];
}

function nibblyIconPlaybackModes(): array {
    static $modes = null;
    return $modes ??= array_merge(['events'], array_map('strval', array_keys(nibblyIconPlayerList('PRESETS'))));
}

// The first action is the default when choosing combined playback.
function nibblyIconEventActions(): array {
    static $actions = null;
    return $actions ??= nibblyIconPlayerList('EVENT_ACTIONS');
}

// The outer SVG owns placement overrides. The artwork inside keeps the library defaults.
function nibblyIconPlaybackAttrs($playback): string {
    if (!is_array($playback)) return '';
    $mode = $playback['mode'] ?? '';
    $attrs = in_array($mode, nibblyIconPlaybackModes(), true) ? ' data-nb-play="' . $mode . '"' : '';
    $direction = $playback['direction'] ?? '';
    if (in_array($direction, ['forward', 'reverse'], true)) {
        $attrs .= ' data-nb-reverse="' . ($direction === 'reverse' ? 'true' : 'false') . '"';
    }
    if (empty($playback['events']) || !is_array($playback['events'])) return $attrs;
    $percent = static function ($value, $fallback) {
        return is_numeric($value) ? max(0, min(100, (int)$value)) : $fallback;
    };
    foreach (nibblyIconEventActions() as $event => $actions) {
        $clip = $playback['events'][$event] ?? null;
        if (!is_array($clip) || !in_array($clip['action'] ?? null, $actions, true)) continue;
        $attrs .= ' data-nb-' . $event . '="' . $clip['action'] . ':' . $percent($clip['from'] ?? null, 0)
            . ':' . $percent($clip['to'] ?? null, 100) . '"';
    }
    return $attrs;
}

/**
 * Fully rendered <svg> markup for every available icon, keyed by icon id.
 * Used by the inline editor's icon picker so fill icons, custom viewBoxes and
 * stroke widths match the site rendering.
 *
 * @return array<string,string>
 */
function getAvailableIconsRendered() {
    $icons = [];
    foreach (array_keys(getAvailableIconDefinitions()) as $key) {
        $icons[$key] = renderIconSvg($key);
    }
    return $icons;
}

// ============================================================
// COMPARISON TABLE
// ============================================================

/**
 * Comparison table column definitions.
 * Reads from comparison.columns in the page JSON, falls back to a generic default.
 */
function getComparisonColumns($page = null) {
    if ($page) {
        $data = loadContentCached($page);
        $cols = getNestedValue($data, 'comparison.columns');
        if (is_array($cols) && !empty($cols)) {
            return array_values($cols);
        }
    }
    // Generic fallback — two unnamed columns
    return [
        ['id' => 'col_a', 'name' => 'Option A', 'highlight' => true],
        ['id' => 'col_b', 'name' => 'Option B', 'highlight' => false],
    ];
}

/**
 * Render comparison table as HTML with editable fields.
 * Reads row data from page content JSON (comparison.rows).
 *
 * @param string $page Page name (e.g. 'en_showcase')
 * @return string HTML output
 */
function renderComparisonTable($page) {
    $columns = getComparisonColumns($page);
    // Load rows directly (not via editableListItems) to preserve original indices
    $data = loadContentCached($page);
    $rows = getNestedValue($data, 'comparison.rows');

    if (!is_array($rows) || empty($rows)) {
        return '<p>No comparison data available.</p>';
    }

    // Sort by numeric key
    ksort($rows, SORT_NUMERIC);

    $isAdmin = isAdminLoggedIn();
    $html = '<div class="comparison-table-wrap">';
    $html .= '<table class="comparison-table">';

    // Header row
    $html .= '<thead><tr>';
    $html .= '<th class="comparison-table__label-col"></th>';
    foreach ($columns as $col) {
        $highlightClass = !empty($col['highlight']) ? ' comparison-table__highlight' : '';
        $html .= '<th class="comparison-table__col' . $highlightClass . '">';
        $html .= htmlspecialchars($col['name']);
        $html .= '</th>';
    }
    $html .= '</tr></thead>';

    // Data rows — use original index $i so editableText paths match the JSON
    $html .= '<tbody>';
    foreach ($rows as $i => $row) {
        $isRowHidden = is_array($row) && !empty($row['hidden']);
        if (!$isAdmin && $isRowHidden) continue; // Skip hidden rows for visitors
        $hiddenAttr = ($isAdmin && $isRowHidden) ? ' data-hidden="true"' : '';
        $html .= '<tr data-comparison-row="' . (int)$i . '" data-row-page="' . htmlspecialchars($page) . '"' . $hiddenAttr . '>';
        $html .= '<td class="comparison-table__label">' . editableText($page, "comparison.rows.$i.label", 'Label') . '</td>';
        foreach ($columns as $col) {
            $colId = $col['id'];
            $value = $row[$colId] ?? '';
            $highlightClass = !empty($col['highlight']) ? ' comparison-table__highlight' : '';
            $cellClass = 'comparison-table__cell' . $highlightClass;

            // Determine cell display
            // For admins: editable text + toggle buttons (built via JS)
            // For visitors: yes/no render as icons, other values as text
            if ($isAdmin) {
                $cellType = ($value === 'yes' || $value === 'no') ? $value : 'text';
                $fieldKey = "comparison.rows.$i.$colId";
                $display = editableText($page, $fieldKey, $value);
                $html .= '<td class="' . $cellClass . '" data-cell-field="' . htmlspecialchars($fieldKey) . '" data-cell-page="' . htmlspecialchars($page) . '" data-cell-type="' . $cellType . '">' . $display . '</td>';
            } else {
                if ($value === 'yes') {
                    $display = '<span class="comparison-yes" title="Yes">&#10003;</span>';
                } elseif ($value === 'no') {
                    $display = '<span class="comparison-no" title="No">&#10005;</span>';
                } else {
                    $display = htmlspecialchars($value);
                }
                $html .= '<td class="' . $cellClass . '">' . $display . '</td>';
            }
        }
        $html .= '</tr>';
    }
    $html .= '</tbody>';

    $html .= '</table>';
    $html .= '</div>';

    return $html;
}

// ============================================================
// FAQ ACCORDION
// ============================================================

/**
 * Render FAQ accordion as HTML with editable fields.
 * Reads Q&A data from page content JSON (faq.entries).
 *
 * @param string $page Page name (e.g. 'en_showcase')
 * @return string HTML output
 */
function renderFaqAccordion($page) {
    $entries = editableListItems($page, 'faq.entries');

    if (empty($entries)) {
        return '<p>No FAQ items available.</p>';
    }

    $defaults = ['question' => 'New question', 'answer' => 'Answer'];
    $html = '<div class="faq-accordion"' . editableListAttrs($page, 'faq.entries', $defaults) . '>';
    foreach ($entries as $i => $item) {
        $html .= '<div class="faq-item" data-faq-index="' . $i . '"' . editableListGroupItemAttrs($page, 'faq.entries', $i, [], $defaults, 'FAQ item') . '>';
        $html .= '<button class="faq-item__question" type="button" aria-expanded="false">';
        $html .= '<span class="faq-item__question-text">' . editableText($page, "faq.entries.$i.question", 'Question') . '</span>';
        $html .= '<span class="faq-item__icon" aria-hidden="true">';
        $html .= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>';
        $html .= '</span>';
        $html .= '</button>';
        $html .= '<div class="faq-item__answer" hidden>';
        $html .= '<div class="faq-item__answer-inner">';
        $html .= '<p>' . editableText($page, "faq.entries.$i.answer", 'Answer') . '</p>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</div>';
    }
    $html .= '</div>';

    return $html;
}

// ============================================================
// PRICING TABLE
// ============================================================

/**
 * Render pricing table as HTML with editable fields.
 * Reads plan data from page content JSON (pricing.plans).
 *
 * @param string $page Page name (e.g. 'en_showcase')
 * @return string HTML output
 */
function renderPricingTable($page) {
    $plans = editableListItems($page, 'pricing.plans');

    if (empty($plans)) {
        return '<p>No pricing data available.</p>';
    }

    $defaults = ['name' => 'Plan', 'price' => '$0', 'period' => '/mo', 'desc' => '', 'features' => "Feature 1\nFeature 2", 'cta' => ['text' => 'Get Started', 'href' => '#']];
    $html = '<div class="pricing-grid stagger-reveal"' . editableListAttrs($page, 'pricing.plans', $defaults) . '>';
    foreach ($plans as $i => $plan) {
        $highlighted = !empty($plan['highlight']);
        $cardClass = 'pricing-card' . ($highlighted ? ' pricing-card--highlight' : '');
        $html .= '<div class="' . $cardClass . '"' . editableListGroupItemAttrs($page, 'pricing.plans', $i, [], $defaults, 'Plan') . '>';

        if ($highlighted) {
            $html .= '<span class="pricing-card__badge">' . editableText($page, "pricing.plans.$i.badge", 'Popular') . '</span>';
        }

        $html .= '<h3 class="pricing-card__name">' . editableText($page, "pricing.plans.$i.name", 'Plan') . '</h3>';
        $html .= '<div class="pricing-card__price">';
        $html .= '<span class="pricing-card__amount">' . editableText($page, "pricing.plans.$i.price", '$0') . '</span>';
        $html .= '<span class="pricing-card__period">' . editableText($page, "pricing.plans.$i.period", '/mo') . '</span>';
        $html .= '</div>';
        $html .= '<p class="pricing-card__desc">' . editableText($page, "pricing.plans.$i.desc", '') . '</p>';

        // Features list — stored as newline-separated string
        $features = $plan['features'] ?? '';
        $featureList = is_string($features) ? array_filter(explode("\n", $features)) : (is_array($features) ? $features : []);
        $html .= '<ul class="pricing-card__features">';
        foreach ($featureList as $feature) {
            $html .= '<li>' . htmlspecialchars(trim($feature)) . '</li>';
        }
        $html .= '</ul>';

        $html .= '<div class="pricing-card__action">';
        $html .= editableLink($page, "pricing.plans.$i.cta", 'Get Started', '#', 'btn' . ($highlighted ? ' btn-gradient' : ' btn-ghost'));
        $html .= '</div>';
        $html .= '</div>';
    }
    $html .= '</div>';

    // VAT footnote
    $data = loadContentCached($page);
    $vatNote = getNestedValue($data, 'pricing.vat_note');
    if (!empty($vatNote)) {
        $html .= '<p class="pricing-vat-note">' . htmlspecialchars($vatNote) . '</p>';
    }

    return $html;
}

// ============================================================
// TESTIMONIALS
// ============================================================

/**
 * Render testimonials grid.
 * Reads from page content JSON (testimonials.items).
 *
 * @param string $page Page name
 * @return string HTML output
 */
function renderTestimonials($page) {
    $items = editableListItems($page, 'testimonials.items');

    if (empty($items)) {
        return '<p>No testimonials available.</p>';
    }

    $defaults = ['quote' => 'Quote', 'author' => 'Name', 'role' => 'Role'];
    $html = '<div class="testimonials-grid stagger-reveal"' . editableListAttrs($page, 'testimonials.items', $defaults) . '>';
    foreach ($items as $i => $item) {
        $html .= '<blockquote class="testimonial-card"' . editableListGroupItemAttrs($page, 'testimonials.items', $i, [], $defaults, 'Testimonial') . '>';
        $html .= '<svg class="testimonial-card__quote-icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M11.3 2.6c-4.2 2.3-7 6.2-7 10.6 0 3.5 2.1 5.8 4.7 5.8 2.2 0 4-1.7 4-4 0-2.2-1.6-3.8-3.6-4-.4 0-.8 0-1.2.2.4-2.7 2.8-5.4 5.2-6.6l-2.1-2zm10.3 0c-4.2 2.3-7 6.2-7 10.6 0 3.5 2.1 5.8 4.7 5.8 2.2 0 4-1.7 4-4 0-2.2-1.6-3.8-3.6-4-.4 0-.8 0-1.2.2.4-2.7 2.8-5.4 5.2-6.6l-2.1-2z"/></svg>';
        $html .= '<p class="testimonial-card__text">' . editableText($page, "testimonials.items.$i.quote", 'Quote') . '</p>';
        $html .= '<footer class="testimonial-card__footer">';
        $html .= '<cite class="testimonial-card__author">' . editableText($page, "testimonials.items.$i.author", 'Author') . '</cite>';
        $html .= '<span class="testimonial-card__role">' . editableText($page, "testimonials.items.$i.role", 'Role') . '</span>';
        $html .= '</footer>';
        $html .= '</blockquote>';
    }
    $html .= '</div>';

    return $html;
}

// ============================================================
// TEAM GRID
// ============================================================

/**
 * Render team/contributors grid.
 * Reads from page content JSON (team.members).
 *
 * @param string $page Page name
 * @return string HTML output
 */
function renderTeamGrid($page) {
    $members = editableListItems($page, 'team.members');

    if (empty($members)) {
        return '<p>No team members listed.</p>';
    }

    $defaults = ['image' => ['src' => 'https://placehold.co/200x200', 'alt' => 'Team member'], 'name' => 'Name', 'role' => 'Role', 'bio' => 'Bio'];
    $html = '<div class="team-grid stagger-reveal"' . editableListAttrs($page, 'team.members', $defaults) . '>';
    foreach ($members as $i => $member) {
        $html .= '<div class="team-card"' . editableListGroupItemAttrs($page, 'team.members', $i, [], $defaults, 'Team member') . '>';
        $html .= '<div class="team-card__avatar">';
        $html .= editableImage($page, "team.members.$i.image", 'https://placehold.co/200x200', 'Team member', 'team-card__img');
        $html .= '</div>';
        $html .= '<h3 class="team-card__name">' . editableText($page, "team.members.$i.name", 'Name') . '</h3>';
        $html .= '<span class="team-card__role">' . editableText($page, "team.members.$i.role", 'Role') . '</span>';
        $html .= '<p class="team-card__bio">' . editableText($page, "team.members.$i.bio", 'Bio') . '</p>';
        $html .= '</div>';
    }
    $html .= '</div>';

    return $html;
}

// ============================================================
// FEATURE GRID WITH ICONS
// ============================================================

/**
 * Render feature grid with icons from the built-in icon system.
 * Reads from page content JSON (features.items).
 *
 * @param string $page Page name
 * @return string HTML output
 */
function renderFeatureGrid($page) {
    $items = editableListItems($page, 'features.items');

    if (empty($items)) {
        return '<p>No features listed.</p>';
    }

    $defaults = ['icon' => 'star', 'title' => 'Feature', 'desc' => 'Description'];
    $html = '<div class="feature-grid stagger-reveal"' . editableListAttrs($page, 'features.items', $defaults) . '>';
    foreach ($items as $i => $item) {
        $iconId = $item['icon'] ?? 'default';
        $html .= '<div class="feature-card" data-nb-icon-host' . editableListGroupItemAttrs($page, 'features.items', $i, [], $defaults, 'Feature') . '>';
        $html .= '<div class="feature-card__icon">' . renderIconSvg($iconId, 'aria-hidden="true"', $item['iconPlayback'] ?? []) . '</div>';
        $html .= '<h3 class="feature-card__title">' . editableText($page, "features.items.$i.title", 'Feature') . '</h3>';
        $html .= '<p class="feature-card__desc">' . editableText($page, "features.items.$i.desc", 'Description') . '</p>';
        $html .= '</div>';
    }
    $html .= '</div>';

    return $html;
}

// ============================================================
// TIMELINE / CHANGELOG
// ============================================================

/**
 * Render timeline/changelog.
 * Reads from page content JSON (timeline.entries).
 *
 * @param string $page Page name
 * @return string HTML output
 */
function renderTimeline($page) {
    $entries = editableListItems($page, 'timeline.entries');

    if (empty($entries)) {
        return '<p>No timeline entries.</p>';
    }

    $defaults = ['date' => '2026-01', 'version' => 'v1.0', 'title' => 'Release', 'desc' => 'Description', 'status' => 'released'];
    $html = '<div class="timeline"' . editableListAttrs($page, 'timeline.entries', $defaults) . '>';
    foreach ($entries as $i => $entry) {
        $status = $entry['status'] ?? 'released';
        $html .= '<div class="timeline-item timeline-item--' . htmlspecialchars($status) . '"' . editableListGroupItemAttrs($page, 'timeline.entries', $i, [], $defaults, 'Timeline entry') . '>';
        $html .= '<div class="timeline-item__marker"></div>';
        $html .= '<div class="timeline-item__content">';
        $html .= '<div class="timeline-item__meta">';
        $html .= '<span class="timeline-item__date">' . editableText($page, "timeline.entries.$i.date", '2026') . '</span>';
        $html .= '<span class="timeline-item__version">' . editableText($page, "timeline.entries.$i.version", 'v1.0') . '</span>';
        if ($status === 'upcoming') {
            $html .= '<span class="timeline-item__badge timeline-item__badge--upcoming">' . htmlspecialchars(nibblyPublicString('timeline_upcoming', strstr((string)$page, '_', true) ?: null)) . '</span>';
        }
        $html .= '</div>';
        $html .= '<h3 class="timeline-item__title">' . editableText($page, "timeline.entries.$i.title", 'Release') . '</h3>';
        $html .= '<p class="timeline-item__desc">' . editableText($page, "timeline.entries.$i.desc", 'Description') . '</p>';
        $html .= '</div>';
        $html .= '</div>';
    }
    $html .= '</div>';

    return $html;
}

// ============================================================
// STATS / KEY FIGURES
// ============================================================

/**
 * Render stats/key figures section.
 * Reads from page content JSON (stats.items).
 *
 * @param string $page Page name
 * @return string HTML output
 */
function renderStats($page) {
    $items = editableListItems($page, 'stats.items');

    if (empty($items)) {
        return '<p>No stats available.</p>';
    }

    $defaults = ['value' => '0', 'label' => 'Label', 'desc' => 'Description'];
    $html = '<div class="stats-grid stagger-reveal"' . editableListAttrs($page, 'stats.items', $defaults) . '>';
    foreach ($items as $i => $item) {
        $html .= '<div class="stats-card"' . editableListGroupItemAttrs($page, 'stats.items', $i, [], $defaults, 'Stat') . '>';
        $html .= '<span class="stats-card__value">' . editableText($page, "stats.items.$i.value", '0') . '</span>';
        $html .= '<span class="stats-card__label">' . editableText($page, "stats.items.$i.label", 'Label') . '</span>';
        $html .= '<p class="stats-card__desc">' . editableText($page, "stats.items.$i.desc", '') . '</p>';
        $html .= '</div>';
    }
    $html .= '</div>';

    return $html;
}

// ============================================================
// GALLERY / IMAGE GRID
// ============================================================

/**
 * Render gallery/image grid with lightbox support.
 * Reads from page content JSON (gallery.images).
 *
 * @param string $page Page name
 * @return string HTML output
 */
function renderGallery($page) {
    $images = editableListItems($page, 'gallery.images');

    if (empty($images)) {
        return '<p>No images available.</p>';
    }

    $defaults = ['src' => 'https://placehold.co/600x400', 'alt' => 'Image', 'caption' => 'Caption'];
    $html = '<div class="gallery-grid stagger-reveal"' . editableListAttrs($page, 'gallery.images', $defaults) . '>';
    foreach ($images as $i => $img) {
        $src = $img['src'] ?? '';
        $alt = $img['alt'] ?? '';
        $caption = $img['caption'] ?? '';
        $html .= '<figure class="gallery-item"' . editableListGroupItemAttrs($page, 'gallery.images', $i, [], $defaults, 'Image') . '>';
        $html .= '<a href="' . htmlspecialchars(nibblySanitizeHref((string)$src)) . '" class="gallery-item__link" data-gallery>';
        $html .= editableImage($page, "gallery.images.$i", $src, $alt, 'gallery-item__img');
        $html .= '</a>';
        if (!empty($caption)) {
            $html .= '<figcaption class="gallery-item__caption">' . editableText($page, "gallery.images.$i.caption", '') . '</figcaption>';
        }
        $html .= '</figure>';
    }
    $html .= '</div>';

    // Lightbox overlay (rendered once)
    $html .= '<div class="gallery-lightbox" id="galleryLightbox" hidden>';
    $html .= '<button class="gallery-lightbox__close" aria-label="Close">&times;</button>';
    $html .= '<img class="gallery-lightbox__img" src="" alt="">';
    $html .= '</div>';

    return $html;
}

// ============================================================
// EVENT FUNCTIONS
// ============================================================
// NEWS / BLOG
// ============================================================

/**
 * Load published news posts, newest first.
 *
 * @param int    $limit   Max number of posts (0 = all); ignored when $options carries a page.
 * @param string $lang    Language code ('' = every language)
 * @param array  $options Filters and paging (all optional):
 *                        category, tag, flag, year, decade  — a slug / year, or a list (any match)
 *                        flagNot                            — exclude posts carrying one of these flags
 *                        page, perPage                       — 1-based page; perPage defaults to news.perPage
 *                        offset                              — skip this many posts
 *                        withTotal                           — true returns ['posts' => [...], 'total' => n]
 * @return array Posts, or ['posts' => [...], 'total' => n] with withTotal.
 */
function loadNewsPosts($limit = 0, $lang = '', array $options = []) {
    $defaultLang = defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en';

    // Filter, sort and page on the post index; only the posts returned are read in full
    $posts = [];
    foreach (nibblyNewsPostMetaIndex() as $post) {
        if (!nibblyNewsIsPublic($post)) continue;

        // Posts without lang field default to primary language
        $postLang = $post['lang'] ?? $defaultLang;

        // Filter by language if specified
        if ($lang && $postLang !== $lang) continue;

        $posts[] = $post;
    }

    // Overlay (preview, render check): replaces or adds posts by id; previewed posts are shown even when hidden.
    $overlay = nibblyNewsOverlay();
    if ($overlay) {
        $posts = array_values(array_filter($posts, static fn($post) => !array_key_exists((string)($post['id'] ?? ''), $overlay)));
        foreach ($overlay as $post) {
            if (!is_array($post)) continue;
            $post['hidden'] = false;
            if ($lang && ($post['lang'] ?? $defaultLang) !== $lang) continue;
            $posts[] = $post;
        }
    }

    $filters = array_intersect_key($options, array_flip(['category', 'tag', 'flag', 'flagNot', 'year', 'decade']));
    if ($filters) {
        $posts = array_values(array_filter($posts, static fn($post) => nibblyNewsPostMatchesFilters($post, $filters)));
    }

    usort($posts, 'nibblyNewsNewestFirst');

    $total = count($posts);
    $offset = max(0, (int)($options['offset'] ?? 0));
    if (isset($options['page'])) {
        $perPage = max(1, (int)($options['perPage'] ?? nibblyNewsSettings()['perPage']));
        $page = max(1, (int)$options['page']);
        $posts = array_slice($posts, $offset + ($page - 1) * $perPage, $perPage);
    } elseif ($limit > 0 || $offset > 0) {
        $posts = array_slice($posts, $offset, $limit > 0 ? $limit : null);
    }

    foreach ($posts as $i => $post) {
        if (isset($post['_file'])) {
            $posts[$i] = nibblyNewsLoadPostFile((string)$post['_file']) ?? $post;
        }
        unset($posts[$i]['_file']);
    }
    $posts = array_values($posts);

    if (!empty($options['withTotal'])) {
        return ['posts' => $posts, 'total' => $total];
    }
    return $posts;
}

// ============================================================
// BREADCRUMBS
// ============================================================

/**
 * Render a breadcrumb trail from the page's "breadcrumb" JSON field.
 * Each entry has "label" (required) and "href" (optional, omitted for current page).
 * Returns empty string if the page has no breadcrumb data.
 *
 * @param string $page     JSON page name (e.g. 'en_about')
 * @param string $basePath Relative path prefix ('' or '../')
 * @return string HTML
 */
function renderBreadcrumb($page, $basePath = '') {
    $data = loadContentCached($page);
    $crumbs = $data['breadcrumb'] ?? null;
    if (!$crumbs || !is_array($crumbs)) return '';

    $html = '<nav class="breadcrumb" aria-label="Breadcrumb"><ol class="breadcrumb__list">';
    $count = count($crumbs);
    foreach ($crumbs as $i => $crumb) {
        $label = htmlspecialchars($crumb['label'] ?? '');
        $isLast = ($i === $count - 1);
        if ($isLast || empty($crumb['href'])) {
            $html .= '<li class="breadcrumb__item breadcrumb__item--current" aria-current="page">' . $label . '</li>';
        } else {
            $html .= '<li class="breadcrumb__item"><a href="' . htmlspecialchars($basePath . $crumb['href']) . '">' . $label . '</a></li>';
        }
    }
    $html .= '</ol></nav>';
    return $html;
}

/**
 * Render a news/blog listing.
 *
 * @param int    $limit   Max posts to show (0 = all)
 * @param string $lang    Language code for date formatting and post URLs
 * @param array  $options Filters (category, tag, flag, flagNot, year, decade) as in loadNewsPosts(), plus
 *                        paginate  — true: pages of news.perPage (or perPage) posts, page from ?{pageParam}=N
 *                        page      — the page to render (default: from the request)
 *                        perPage   — posts per page
 *                        baseUrl   — list URL the page links point to (default: current path)
 *                        showMeta  — false hides the category chips on the cards
 * @return string HTML
 */
function renderNewsList($limit = 0, $lang = 'en', array $options = []) {
    $paginate = !empty($options['paginate']);
    $query = array_intersect_key($options, array_flip(['category', 'tag', 'flag', 'flagNot', 'year', 'decade']));
    $page = 1;
    $perPage = 0;
    if ($paginate) {
        $perPage = max(1, (int)($options['perPage'] ?? nibblyNewsSettings()['perPage']));
        $page = max(1, (int)($options['page'] ?? nibblyNewsCurrentPage()));
        $query += ['page' => $page, 'perPage' => $perPage, 'withTotal' => true];
        $result = loadNewsPosts(0, $lang, $query);
        $posts = $result['posts'];
        $total = $result['total'];
        // A page beyond the end shows the last one instead of an empty grid
        if (!$posts && $total > 0) {
            $page = (int)ceil($total / $perPage);
            $query['page'] = $page;
            $posts = loadNewsPosts(0, $lang, $query)['posts'];
        }
    } else {
        $posts = loadNewsPosts($limit, $lang, $query);
        $total = count($posts);
    }

    if (empty($posts)) {
        return '<p class="news-empty">' . t('news.no_posts') . '</p>';
    }

    $showMeta = $options['showMeta'] ?? true;
    $html = '<div class="news-grid">';
    foreach ($posts as $post) {
        $title = htmlspecialchars($post['title'] ?? '');
        // Excerpts may hold inline markup (strong, em, …); block tags are dropped, the card sets its own <p>
        $excerptRaw = trim((string)($post['excerpt'] ?? ''));
        // The card is one link: links inside the excerpt would nest <a> in <a> and break the markup
        $excerpt = strip_tags($excerptRaw) === $excerptRaw ? htmlspecialchars($excerptRaw) : trim(strip_tags(sanitizeHtml($excerptRaw), '<strong><em><b><i><br><span><sub><sup>'));
        $date = $post['date'] ?? '';
        $author = htmlspecialchars($post['author'] ?? '');
        $image = htmlspecialchars($post['image'] ?? '');
        $postUrl = htmlspecialchars(nibblyRoutingPrefix() . nibblyNewsUrl($post, $lang));

        // Format date
        try {
            $dateObj = new DateTime($date);
            $formattedDate = nibblyFormatNewsDate($dateObj, $lang);
        } catch (Exception $e) {
            $formattedDate = htmlspecialchars($date);
        }

        $html .= '<article class="news-card">';
        $html .= '<a href="' . $postUrl . '" class="news-card__link">';
        $_isAdmin = isAdminLoggedIn();
        if ($image) {
            $html .= '<div class="news-card__image">';
            $html .= nibblyImageTag((string)($post['image'] ?? ''), (string)($post['title'] ?? '')) . nibblyAiLabelHtml((string)($post['image'] ?? ''));
            $html .= '</div>';
        } elseif ($_isAdmin) {
            $html .= '<div class="news-card__image">';
            $html .= '<img src="' . htmlspecialchars(nibblyAssetUrl('/assets/images/placeholder-image.webp')) . '" alt="" loading="lazy">';
            $html .= '</div>';
        }
        $html .= '<div class="news-card__body">';
        $html .= '<div class="news-card__meta">';
        $html .= '<time class="news-card__date" datetime="' . htmlspecialchars($date) . '">' . $formattedDate . '</time>';
        if ($showMeta) {
            foreach (nibblyNewsSlugList($post['categories'] ?? []) as $categorySlug) {
                $html .= '<span class="news-card__category">' . htmlspecialchars(nibblyNewsCategoryName($categorySlug)) . '</span>';
            }
        }
        $html .= '</div>';
        if (trim((string)($post['subtitle'] ?? '')) !== '') {
            $html .= '<p class="news-kicker">' . htmlspecialchars(trim((string)$post['subtitle'])) . '</p>';
        }
        $html .= '<h3 class="news-card__title">' . $title . '</h3>';
        if ($excerpt || $_isAdmin) {
            $html .= '<p class="news-card__excerpt">' . $excerpt . '</p>';
        }
        if ($author || $_isAdmin) {
            $html .= '<span class="news-card__author">' . $author . '</span>';
        }
        $html .= '</div>';
        $html .= '</a>';
        $html .= '</article>';
    }
    $html .= '</div>';

    if ($paginate) {
        $baseUrl = (string)($options['baseUrl'] ?? (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'));
        $html .= nibblyNewsPagination($total, $page, $perPage, $baseUrl, $lang);
    }

    return $html;
}

/**
 * Render a list of posts as a vertical timeline (one entry per post, oldest first by default).
 *
 * @param string $lang    Language of the posts
 * @param array  $options Filters as in loadNewsPosts() (category, tag, flag, flagNot, year, decade) plus
 *                        order       — 'asc' (default, oldest first) or 'desc'
 *                        limit       — max entries (0 = all)
 *                        jumpBar     — 'year' | 'decade' | 'none' (default: 'year'); a sticky list of links to
 *                                      the first entry of each year/decade, rendered only with 2+ groups
 *                        groupBy     — 'year' | 'decade' | 'none' (default: same as jumpBar); group headings
 *                        showImages  — false hides images and galleries (default true)
 *                        showContent — true adds the post text (sanitized) below the excerpt (default false)
 *                        linkLabel   — text of the link to the post (default: "Read the post" in the page language)
 *                        basePath    — prefix of the post links (default: root-absolute links)
 *                        id          — id attribute of the timeline (anchor targets are "{id}-{year}")
 *                        emptyText   — text when no post matches
 * @return string HTML (.news-timeline)
 */
function renderNewsTimeline($lang = 'en', array $options = []) {
    require_once __DIR__ . '/public-strings.php';
    $filters = array_intersect_key($options, array_flip(['category', 'tag', 'flag', 'flagNot', 'year', 'decade']));
    $posts = loadNewsPosts((int)($options['limit'] ?? 0), $lang, $filters + ['order' => 'desc']);
    if (($options['order'] ?? 'asc') !== 'desc') $posts = array_reverse($posts);
    $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($options['id'] ?? 'timeline')) ?: 'timeline';
    if (empty($posts)) {
        return '<p class="news-timeline__empty">' . htmlspecialchars((string)($options['emptyText'] ?? nibblyPublicString('timeline_empty', $lang))) . '</p>';
    }
    $jumpBar = in_array($options['jumpBar'] ?? 'year', ['year', 'decade', 'none'], true) ? ($options['jumpBar'] ?? 'year') : 'year';
    $groupBy = in_array($options['groupBy'] ?? $jumpBar, ['year', 'decade', 'none'], true) ? ($options['groupBy'] ?? $jumpBar) : 'none';
    $showImages = $options['showImages'] ?? true;
    $showContent = !empty($options['showContent']);
    $basePath = (string)($options['basePath'] ?? '');
    $linkLabel = (string)($options['linkLabel'] ?? nibblyPublicString('timeline_read_more', $lang));
    $groupKey = static function (array $post, string $mode): string {
        $year = substr((string)($post['date'] ?? ''), 0, 4);
        return $mode === 'decade' ? substr($year, 0, 3) . '0' : $year;
    };
    $groupLabel = static fn(string $key, string $mode): string => $mode === 'decade' ? $key . 'er' : $key;

    $html = '';
    // Jump bar: one link per group, to the group's anchor
    $groups = [];
    if ($jumpBar !== 'none') {
        foreach ($posts as $post) {
            $key = $groupKey($post, $jumpBar);
            if ($key !== '' && !isset($groups[$key])) $groups[$key] = $groupLabel($key, $jumpBar);
        }
    }
    if (count($groups) > 1) {
        $html .= '<nav class="news-timeline__jump" aria-label="' . htmlspecialchars(nibblyPublicString('timeline_jump_label', $lang)) . '"><ul class="news-timeline__jump-list">';
        foreach ($groups as $key => $label) {
            $html .= '<li><a class="news-timeline__jump-link" href="#' . htmlspecialchars($id . '-' . $key) . '">' . htmlspecialchars($label) . '</a></li>';
        }
        $html .= '</ul></nav>';
    }

    $html .= '<ol class="news-timeline" id="' . htmlspecialchars($id) . '">';
    $currentGroup = null;
    $isAdmin = isAdminLoggedIn();
    foreach ($posts as $post) {
        $key = $groupBy !== 'none' ? $groupKey($post, $groupBy) : '';
        $anchorKey = $jumpBar !== 'none' ? $groupKey($post, $jumpBar) : '';
        $attrs = '';
        if ($groupBy !== 'none' && $key !== $currentGroup) {
            $currentGroup = $key;
            $html .= '<li class="news-timeline__group" id="' . htmlspecialchars($id . '-' . $key) . '"><h2 class="news-timeline__group-title">' . htmlspecialchars($groupLabel($key, $groupBy)) . '</h2></li>';
        } elseif ($anchorKey !== '' && $groupBy !== $jumpBar) {
            static $seenAnchors = [];
            if (!isset($seenAnchors[$id . $anchorKey])) {
                $seenAnchors[$id . $anchorKey] = true;
                $attrs = ' id="' . htmlspecialchars($id . '-' . $anchorKey) . '"';
            }
        }
        $title = htmlspecialchars((string)($post['title'] ?? ''));
        $url = htmlspecialchars($basePath === '' ? nibblyRoutingPrefix() . nibblyNewsUrl($post, $lang) : $basePath . ltrim(nibblyNewsUrl($post, $lang), '/'));
        $date = (string)($post['date'] ?? '');
        try {
            $formattedDate = nibblyFormatNewsDate(new DateTime($date), $lang, true);
        } catch (Exception $e) {
            $formattedDate = htmlspecialchars($date);
        }
        $html .= '<li class="news-timeline__item"' . $attrs . ' data-news-post="' . htmlspecialchars((string)($post['id'] ?? '')) . '">';
        $html .= '<div class="news-timeline__marker" aria-hidden="true"></div>';
        $html .= '<article class="news-timeline__entry">';
        $html .= '<time class="news-timeline__date" datetime="' . htmlspecialchars($date) . '">' . $formattedDate . '</time>';
        if (trim((string)($post['subtitle'] ?? '')) !== '') {
            $html .= '<p class="news-kicker">' . htmlspecialchars(trim((string)$post['subtitle'])) . '</p>';
        }
        $html .= '<h3 class="news-timeline__title"><a href="' . $url . '">' . $title . '</a></h3>';
        if ($showImages) {
            $gallery = [];
            foreach (is_array($post['gallery'] ?? null) ? $post['gallery'] : [] as $image) {
                if (is_array($image) && !empty($image['src'])) $gallery[] = $image;
            }
            if (!empty($post['image'])) {
                $html .= '<figure class="news-timeline__figure"><a href="' . $url . '" class="news-timeline__image-link" tabindex="-1" aria-hidden="true">';
                $html .= nibblyImageTag((string)$post['image'], (string)($post['imageAlt'] ?? $post['title'] ?? ''), ['class' => 'news-timeline__image']) . nibblyAiLabelHtml((string)$post['image']);
                $html .= '</a>';
                if (!empty($post['imageCaption'])) $html .= '<figcaption class="news-timeline__caption">' . htmlspecialchars((string)$post['imageCaption']) . '</figcaption>';
                $html .= '</figure>';
            }
            if ($gallery) {
                $html .= '<div class="news-timeline__gallery">';
                foreach ($gallery as $image) {
                    $html .= '<figure class="news-timeline__gallery-item">';
                    $html .= '<a href="' . htmlspecialchars((string)$image['src']) . '" class="news-timeline__gallery-link" data-lightbox="' . htmlspecialchars($id . '-' . (string)($post['id'] ?? '')) . '">';
                    $html .= nibblyImageTag((string)($image['thumb'] ?? $image['src']), (string)($image['alt'] ?? ''));
                    $html .= '</a>';
                    if (!empty($image['caption'])) $html .= '<figcaption>' . htmlspecialchars((string)$image['caption']) . '</figcaption>';
                    $html .= '</figure>';
                }
                $html .= '</div>';
            }
        }
        $excerpt = trim((string)($post['excerpt'] ?? ''));
        if ($excerpt !== '') {
            // Excerpts may carry simple inline markup (links, emphasis) from imports; print rules apply
            $html .= '<div class="news-timeline__text">' . (strip_tags($excerpt) === $excerpt ? '<p>' . htmlspecialchars($excerpt) . '</p>' : sanitizeHtml($excerpt)) . '</div>';
        }
        if ($showContent && trim($timelineBody = nibblyNewsBodyHtml($post)) !== '') {
            $html .= '<div class="news-timeline__content">' . (is_string($post['content'] ?? null) ? sanitizeHtml($timelineBody) : $timelineBody) . '</div>';
        }
        $html .= '<a class="news-timeline__link" href="' . $url . '">' . htmlspecialchars($linkLabel) . '<span class="visually-hidden">: ' . $title . '</span></a>';
        $html .= '</article></li>';
    }
    $html .= '</ol>';
    return $html;
}

// ============================================================

if (!defined('EVENTS_FILE_PATH')) {
    define('EVENTS_FILE_PATH', __DIR__ . '/../content/events.json');
}

/**
 * Load all events from JSON file
 * @return array Array of events, sorted by date (newest first)
 */
function loadEvents() {
    if (!file_exists(EVENTS_FILE_PATH) && !nibblyEventsOverlay()) {
        return [];
    }

    $data = file_exists(EVENTS_FILE_PATH) ? json_decode(file_get_contents(EVENTS_FILE_PATH), true) : [];
    $events = is_array($data['events'] ?? null) ? $data['events'] : [];
    $overlay = nibblyEventsOverlay();
    if ($overlay) {
        $events = array_values(array_filter($events, static fn($event) => !array_key_exists((string)($event['id'] ?? ''), $overlay)));
        foreach ($overlay as $event) {
            if (is_array($event)) {
                unset($event['hidden']); // previewed events are shown
                $events[] = $event;
            }
        }
    }

    usort($events, function($a, $b) {
        return strcmp($b['date'], $a['date']);
    });

    return $events;
}

/**
 * Site-relative URL of the first public page in $lang that shows some content, for the "back" links
 * of event and person pages: a page template calling $templateCall, else a JSON page with a section
 * that $sectionMatches. Null when there is none.
 */
function nibblyPublicPageShowing(string $lang, string $templateCall = '', ?callable $sectionMatches = null): ?string {
    $root = dirname(__DIR__);
    $default = defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en';
    $url = fn(string $slug) => ($lang === $default ? '' : $lang . '/') . ($slug === 'home' ? '' : $slug);
    if ($templateCall !== '') {
        foreach (glob($root . '/' . $lang . '/*.php') ?: [] as $file) {
            if (str_contains((string)file_get_contents($file), $templateCall)) return $url(basename($file, '.php'));
        }
    }
    if ($sectionMatches) {
        foreach (glob($root . '/content/pages/' . $lang . '_*.json') ?: [] as $file) {
            $page = json_decode((string)file_get_contents($file), true);
            if (!is_array($page) || ($page['published'] ?? true) === false || ($page['visibility']['status'] ?? 'public') === 'private') continue;
            foreach (is_array($page['sections'] ?? null) ? $page['sections'] : [] as $section) {
                if (is_array($section) && $sectionMatches($section)) return $url((string)($page['path'] ?? substr(basename($file, '.json'), strlen($lang) + 1)));
            }
        }
    }
    return null;
}

/** An event by id (hidden ones included; the event page decides who sees them), or null. */
function nibblyFindEvent(string $id): ?array {
    foreach (loadEvents() as $event) if (is_array($event) && ($event['id'] ?? '') === $id) return $event;
    return null;
}

/** Site-relative URL of an event's own page: "events/2026-11-14-…" or "en/events/2026-11-14-…". */
function nibblyEventPath(array $event, string $lang = ''): string {
    $default = defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en';
    $lang = $lang ?: ($GLOBALS['currentLang'] ?? $default);
    return ($lang === $default ? '' : $lang . '/') . 'events/' . ($event['id'] ?? '');
}

/**
 * Get upcoming events (today and future)
 * @param int $limit Optional: Maximum number (0 = all)
 * @return array Array of upcoming events
 */
function getUpcomingEvents($limit = 0) {
    $events = loadEvents();
    $today = date('Y-m-d');

    $upcoming = array_filter($events, function($event) use ($today) {
        return $event['date'] >= $today;
    });

    usort($upcoming, function($a, $b) {
        return strcmp($a['date'], $b['date']);
    });

    if ($limit > 0) {
        return array_slice($upcoming, 0, $limit);
    }

    return $upcoming;
}

/**
 * Get past events
 * @param int $limit Optional: Maximum number (0 = all)
 * @return array Array of past events (newest first)
 */
function getPastEvents($limit = 0) {
    $events = loadEvents();
    $today = date('Y-m-d');

    $past = array_filter($events, function($event) use ($today) {
        return $event['date'] < $today;
    });

    usort($past, function($a, $b) {
        return strcmp($b['date'], $a['date']);
    });

    if ($limit > 0) {
        return array_slice($past, 0, $limit);
    }

    return $past;
}

/**
 * Get next upcoming event
 * @return array|null Event data or null
 */
function getNextEvent() {
    $upcoming = getUpcomingEvents(1);
    return !empty($upcoming) ? $upcoming[0] : null;
}

/**
 * Format a date for display
 * @param string $date Date in Y-m-d format
 * @param string $lang Page language
 * @return string Formatted date
 */
function formatEventDate($date, $lang = 'de') {
    $timestamp = strtotime($date);

    if ($lang === 'de') {
        $days = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
        $months = ['', 'Jänner', 'Februar', 'März', 'April', 'Mai', 'Juni',
                   'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

        $dayName = $days[date('w', $timestamp)];
        $day = date('j', $timestamp);
        $month = $months[(int)date('n', $timestamp)];
        $year = date('Y', $timestamp);

        return "$dayName, $day. $month $year";
    } elseif ($lang === 'es') {
        $days = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
        $months = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
                   'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

        $dayName = $days[date('w', $timestamp)];
        $day = date('j', $timestamp);
        $month = $months[(int)date('n', $timestamp)];
        $year = date('Y', $timestamp);

        return ucfirst($dayName) . ", $day de $month de $year";
    } elseif ($lang === 'pl') {
        $days = ['niedziela', 'poniedziałek', 'wtorek', 'środa', 'czwartek', 'piątek', 'sobota'];
        return $days[date('w', $timestamp)] . ', ' . formatEventDateShort($date, $lang);
    } else {
        return date('l, F j, Y', $timestamp);
    }
}

/**
 * Format a short date (without weekday) for use in date ranges.
 */
function formatEventDateShort($date, $lang = 'de') {
    $timestamp = strtotime($date);

    if ($lang === 'de') {
        $months = ['', 'Jänner', 'Februar', 'März', 'April', 'Mai', 'Juni',
                   'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
        $day = date('j', $timestamp);
        $month = $months[(int)date('n', $timestamp)];
        $year = date('Y', $timestamp);
        return "$day. $month $year";
    } elseif ($lang === 'es') {
        $months = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
                   'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        $day = date('j', $timestamp);
        $month = $months[(int)date('n', $timestamp)];
        $year = date('Y', $timestamp);
        return "$day de $month de $year";
    } elseif ($lang === 'pl') {
        return nibblyPolishDate((new DateTimeImmutable())->setTimestamp((int)$timestamp));
    } else {
        return date('F j, Y', $timestamp);
    }
}

/**
 * Render a single event as HTML card
 */
function renderEvent($event, $lang = 'de', $showImage = true, $editable = false) {
    $dl = defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en';
    $title = $event['title'][$lang] ?? $event['title'][$dl] ?? '';
    $location = $event['location'][$lang] ?? $event['location'][$dl] ?? '';
    $description = $event['description'][$lang] ?? $event['description'][$dl] ?? '';
    $admission = $event['admission'][$lang] ?? $event['admission'][$dl] ?? '';

    $startDate = $event['date'] ?? '';
    $startTime = $event['time'] ?? '';
    $endDate = $event['end-date'] ?? '';
    $endTime = $event['end-time'] ?? '';
    $eventIdHtml = htmlspecialchars($event['id']);
    $url = $event['url'] ?? '';

    $isMultiDay = !empty($endDate) && $endDate !== $startDate;
    $timeSuffix = $lang === 'de' ? ' Uhr' : ($lang === 'es' ? ' h' : '');

    $isEventHidden = !empty($event['hidden']);
    $html = '<article class="event-card' . ($editable ? ' event-card-editable' : '') . ($isEventHidden && $editable ? ' event-card-hidden' : '') . '"  data-event-id="' . $eventIdHtml . '">';

    if ($editable) {
        $html .= '<div class="event-edit-buttons">';
        $html .= '<button type="button" class="event-edit-btn" title="Edit">&#9998;</button>';
        $html .= '<button type="button" class="event-hide-btn" title="' . ($isEventHidden ? 'Show' : 'Hide') . '" data-hidden="' . ($isEventHidden ? 'true' : 'false') . '">'
            . ($isEventHidden
                ? '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 7c2.76 0 5 2.24 5 5 0 .65-.13 1.26-.36 1.83l2.92 2.92c1.51-1.26 2.7-2.89 3.43-4.75-1.73-4.39-6-7.5-11-7.5-1.4 0-2.74.25-3.98.7l2.16 2.16C10.74 7.13 11.35 7 12 7zM2 4.27l2.28 2.28.46.46C3.08 8.3 1.78 10.02 1 12c1.73 4.39 6 7.5 11 7.5 1.55 0 3.03-.3 4.38-.84l.42.42L19.73 22 21 20.73 3.27 3 2 4.27zM7.53 9.8l1.55 1.55c-.05.21-.08.43-.08.65 0 1.66 1.34 3 3 3 .22 0 .44-.03.65-.08l1.55 1.55c-.67.33-1.41.53-2.2.53-2.76 0-5-2.24-5-5 0-.79.2-1.53.53-2.2zm4.31-.78l3.15 3.15.02-.16c0-1.66-1.34-3-3-3l-.17.01z"/></svg>'
                : '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z"/></svg>')
            . '</button>';
        $html .= '<button type="button" class="event-delete-btn" title="Delete"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><g fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M8.451,5.968V3.484 c0-1.371,1.113-2.484,2.484-2.484h2.129c1.371,0,2.484,1.113,2.484,2.484v2.484 M2.065,5.968h19.871 M4.194,5.968l1.732,14.733 c0.156,1.334,1.277,2.299,2.626,2.299h6.898c1.348,0,2.47-0.965,2.626-2.299l1.732-14.733 M8.341,9.804l0.753,9.616 M12,9.804 v9.616 M15.66,9.804l-0.753,9.616"/></g></svg></button>';
        $html .= '</div>';
    }

    // Banner image
    if ($showImage && (!empty($event['image']) || $editable)) {
        $html .= '<div class="event-card__image">';
        $imgSrc = htmlspecialchars(nibblyAssetUrl((string)$event['image']));
        $imgAlt = htmlspecialchars($title);
        if ($editable) {
            $html .= '<img src="' . $imgSrc . '" alt="' . $imgAlt . '" data-editable-image data-page="events" data-field="' . $eventIdHtml . '.image">';
        } else {
            $html .= nibblyImageTag((string)$event['image'], (string)$title);
        }
        $html .= nibblyAiLabelHtml((string)($event['image'] ?? ''));
        $html .= '</div>';
    }

    $html .= '<div class="event-card__body">';

    // Date badge
    $html .= '<div class="event-card__date">';
    $html .= '<svg class="event-card__date-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>';
    if ($isMultiDay) {
        $fromDate = formatEventDateShort($startDate, $lang);
        $toDate = formatEventDateShort($endDate, $lang);
        $html .= htmlspecialchars($fromDate);
        if (!empty($startTime)) {
            $html .= ', ' . htmlspecialchars($startTime) . $timeSuffix;
        }
        $bisLabel = $lang === 'de' ? ' – ' : ($lang === 'es' ? ' – ' : ' – ');
        $html .= $bisLabel . htmlspecialchars($toDate);
        if (!empty($endTime)) {
            $html .= ', ' . htmlspecialchars($endTime) . $timeSuffix;
        }
    } else {
        $dateFormatted = formatEventDate($startDate, $lang);
        $html .= htmlspecialchars($dateFormatted);
        if (!empty($startTime) && !empty($endTime)) {
            $html .= ', ' . htmlspecialchars($startTime) . '–' . htmlspecialchars($endTime) . $timeSuffix;
        } elseif (!empty($startTime)) {
            $html .= ', ' . htmlspecialchars($startTime) . $timeSuffix;
        }
    }
    $html .= '</div>';

    // Title: links to the event's own page (the external link stays in the footer)
    if (!empty($event['id'])) {
        $base = rtrim($GLOBALS['basePath'] ?? '', '/');
        $href = ($base === '' ? '' : $base . '/') . nibblyEventPath($event, $lang);
        $html .= '<h3 class="event-card__title"><a href="' . htmlspecialchars($href) . '">' . htmlspecialchars($title) . '</a></h3>';
    } else {
        $html .= '<h3 class="event-card__title">' . htmlspecialchars($title) . '</h3>';
    }

    // Location
    if (!empty($location) || $editable) {
        $html .= '<div class="event-card__location">';
        $html .= '<svg class="event-card__location-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>';
        $html .= htmlspecialchars($location);
        $html .= '</div>';
    }

    // Description
    if (!empty($description) || $editable) {
        $html .= '<p class="event-card__desc">' . htmlspecialchars($description) . '</p>';
    }

    // Footer: admission + link
    $html .= '<div class="event-card__footer">';
    if (!empty($admission) || $editable) {
        $admissionLabel = nibblyPublicString('event_admission', $lang) . ': ';
        $html .= '<span class="event-card__admission">' . $admissionLabel . htmlspecialchars($admission) . '</span>';
    }
    if (!empty($url)) {
        $linkLabel = nibblyPublicString('event_website', $lang);
        $html .= '<a href="' . htmlspecialchars(nibblySanitizeHref((string)$url)) . '" target="_blank" rel="noopener noreferrer" class="event-card__link">' . $linkLabel . ' &rarr;</a>';
    }
    $html .= '</div>';

    $html .= '</div>'; // .event-card__body
    $html .= '</article>';

    return $html;
}

/**
 * Render a list of events
 */
function renderEventList($events, $lang = 'de', $showImages = true, $showAddButton = true) {
    $isEditable = isAdminLoggedIn();

    // Filter out hidden events for visitors
    if (!$isEditable) {
        $events = array_filter($events, function($event) {
            return empty($event['hidden']);
        });
    }

    $html = '';

    if (empty($events)) {
        $noEventsTexts = ['de' => 'Derzeit keine Termine geplant.', 'en' => 'No events scheduled at this time.', 'es' => 'No hay eventos programados en este momento.', 'pl' => 'Obecnie nie ma zaplanowanych wydarzeń.'];
        $noEventsText = $noEventsTexts[$lang] ?? $noEventsTexts['en'];
        $html .= '<p class="no-events">' . $noEventsText . '</p>';
    } else {
        $html .= '<div class="event-grid stagger-reveal">';
        foreach ($events as $event) {
            $html .= renderEvent($event, $lang, $showImages, $isEditable);
        }
        $html .= '</div>';
    }

    if ($isEditable && $showAddButton) {
        $addLabels = ['de' => '+ Neues Event', 'en' => '+ New Event', 'es' => '+ Nuevo evento', 'pl' => '+ Nowe wydarzenie'];
        $addLabel = $addLabels[$lang] ?? $addLabels['en'];
        $html .= '<div class="event-add-wrapper">';
        $html .= '<button type="button" class="event-add-btn" onclick="InlineEditor.openEventEditor()">' . $addLabel . '</button>';
        $html .= '</div>';
    }

    return $html;
}

} // NIBBLY_CONTENT_LOADER_LOADED
