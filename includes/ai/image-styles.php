<?php
/** Site-specific styles are part of the ordinary AI settings. Only an administrator
 * can save them. Image requests can select a saved style, never supply its rules. */
function nibblyAiNormalizeImageStyles($rows): array {
    if (!is_array($rows) || count($rows) > 24) throw new RuntimeException('Use at most 24 image styles.');
    $styles = [];
    foreach ($rows as $row) {
        if (!is_array($row) || !is_string($row['id'] ?? null) || !is_string($row['name'] ?? null) || !is_string($row['instructions'] ?? null)) {
            throw new RuntimeException('Invalid image style fields.');
        }
        $id = strtolower(trim($row['id']));
        $name = trim($row['name']);
        $instructions = trim($row['instructions']);
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $id) || strlen($id) > 48 || isset($styles[$id])) {
            throw new RuntimeException('Each image style needs a unique shortcut using letters a–z, digits and hyphens.');
        }
        if ($name === '' || mb_strlen($name) > 60 || $instructions === '' || mb_strlen($instructions) > 3000) {
            throw new RuntimeException('Enter an image style name (up to 60 characters) and instructions (up to 3000 characters).');
        }
        $refs = $row['references'] ?? [];
        if (!is_array($refs) || count($refs) > 6) throw new RuntimeException('Select up to six references per image style.');
        $paths = [];
        foreach ($refs as $ref) {
            if (!is_string($ref) || !str_starts_with($ref, '/assets/images/') || strpbrk($ref, '?#') !== false) {
                throw new RuntimeException('Choose image style references from the Media Library.');
            }
            nibblyAiValidateReferenceImageFile(nibblyAiResolveReferenceMediaPath($ref));
            $paths[$ref] = $ref;
        }
        $styles[$id] = [
            'id' => $id, 'name' => $name, 'instructions' => $instructions,
            'references' => array_values($paths),
            'transparent' => !empty($row['transparent']), 'trim' => !empty($row['trim']), 'webp' => !empty($row['webp']),
        ];
    }
    return array_values($styles);
}

/** Match a known standalone @shortcut only, never email addresses or parts of URLs.
 * Save the selected definition with a queued job so retries keep their original style. */
function nibblyAiImageStyleRequest(string $prompt, array $styles, string $selected = ''): array {
    $byId = array_column($styles, null, 'id');
    $selected = strtolower(trim($selected));
    if ($selected !== '' && !isset($byId[$selected])) {
        throw new RuntimeException('This image style is no longer available. Reload the generator and choose a style.');
    }
    $subject = preg_replace_callback('/(?<![\pL\pN_@.\/-])@([a-z0-9-]+)(?![\pL\pN_-])/iu', static function ($match) use ($byId, &$selected) {
        $id = strtolower($match[1]);
        if (!isset($byId[$id])) return $match[0];
        if ($selected !== '' && $selected !== $id) throw new RuntimeException('Choose only one image style per prompt.');
        $selected = $id;
        return '';
    }, $prompt);
    if ($selected === '') return [];
    $subject = trim((string)$subject);
    if ($subject === '') throw new RuntimeException('Describe the subject of the image as well as its style.');
    return ['style' => $byId[$selected], 'subject' => $subject];
}

/** User references come first and remain the only subject images in history and labelling. */
function nibblyAiApplyImageStyle(array $request, array $service, array &$options): string {
    $style = $request['style'];
    $userPaths = nibblyAiCollectReferenceImagePaths($options);
    $options['_subjectCount'] = count($userPaths);
    // A masked edit preserves the original canvas and all unselected pixels.
    if (!empty($options['maskPath'])) {
        $style['transparent'] = $style['trim'] = $style['webp'] = false;
    }
    $stylePaths = array_values(array_diff(nibblyAiCollectReferenceImagePaths(['referenceMediaPaths' => $style['references']]), $userPaths));
    $all = array_merge($userPaths, $stylePaths);
    if ($all && !nibblyAiImageServiceSupportsReferences($service)) {
        throw new RuntimeException('Choose an image model that supports references for this style.');
    }
    $max = min(16, (int)($service['spec']['references']['max'] ?? 16));
    if (count($all) > $max) throw new RuntimeException("This model accepts at most $max references including style images. Choose another model or remove references.");
    if (!empty($options['referenceMediaPath'])) {
        $options['referenceMediaPaths'] = array_merge((array)($options['referenceMediaPaths'] ?? []), [$options['referenceMediaPath']]);
        unset($options['referenceMediaPath']);
    }
    $options['referenceMediaPaths'] = array_merge((array)($options['referenceMediaPaths'] ?? []), $style['references']);
    $prompt = $request['subject'] . "\n\nVisual style:\n" . $style['instructions'];
    if ($stylePaths) {
        $prompt .= "\nUse the last " . count($stylePaths) . ' reference image(s) only for the visual style. Do not copy their subjects or compositions.';
        if ($userPaths) $prompt .= ' The first ' . count($userPaths) . ' image(s) are the subject references.';
    }
    if ($style['transparent']) {
        $prompt .= "\nIsolate the subject on a transparent background. If alpha is unavailable, use a perfectly flat pure white (#FFFFFF) background. Leave clear space on all sides. No cast shadow or checkerboard.";
        if (($options['outputFormat'] ?? '') === 'jpeg') $options['outputFormat'] = 'png';
    }
    if ($style['webp']) $options['outputFormat'] = 'webp';
    if (strlen($prompt) > 8000) throw new RuntimeException('Shorten the prompt or style instructions. Together they exceed the image service limit.');
    if (($style['transparent'] || $style['trim'] || $style['webp']) && (!function_exists('imagecreatefromstring') ||
        (($options['outputFormat'] ?? 'webp') === 'webp' && !function_exists('imagewebp')))) {
        throw new RuntimeException('This image style requires PHP GD with support for the selected output format.');
    }
    return $prompt;
}

/** Preserve native alpha. For providers without alpha, only remove a white matte
 * connected to the outside edge, preserving enclosed white and coloured details.
 * Avoid removing backgrounds from a full-bleed picture if the provider ignored the prompt. */
function nibblyAiStyleCutout(GdImage $image, int $width, int $height): void {
    $white = static fn(int $rgb): bool => (($rgb >> 16) & 255) >= 247 && (($rgb >> 8) & 255) >= 247 && ($rgb & 255) >= 247;
    $light = 0;
    for ($x = 0; $x < $width; ++$x) {
        foreach ([0, $height - 1] as $y) {
            $color = imagecolorat($image, $x, $y);
            if (($color >> 24) > 80) return;
            if ($white($color)) ++$light;
        }
    }
    for ($y = 0; $y < $height; ++$y) {
        foreach ([0, $width - 1] as $x) {
            $color = imagecolorat($image, $x, $y);
            if (($color >> 24) > 80) return;
            if ($white($color)) ++$light;
        }
    }
    if ($light < 1.9 * ($width + $height)) return;
    // A one-pixel white border lets a single flood fill reach all four edges.
    $mask = imagecreatetruecolor($width + 2, $height + 2);
    imagefill($mask, 0, 0, 0xffffff);
    imagecopy($mask, $image, 1, 1, 0, 0, $width, $height);
    for ($y = 1; $y <= $height; ++$y) {
        for ($x = 1; $x <= $width; ++$x) {
            if ($white(imagecolorat($mask, $x, $y))) imagesetpixel($mask, $x, $y, 0xffffff);
        }
    }
    imagealphablending($mask, false);
    imagefill($mask, 0, 0, 0x7f000000);
    for ($y = 0; $y < $height; ++$y) {
        for ($x = 0; $x < $width; ++$x) {
            if (imagecolorat($mask, $x + 1, $y + 1) === 0x7f000000) imagesetpixel($image, $x, $y, 0x7f000000);
        }
    }
}

function nibblyAiStyleOutput(string $binary, array $style, string $format, int $quality): string {
    if (!$style || (!$style['transparent'] && !$style['trim'] && !$style['webp'])) return $binary;
    $info = @getimagesizefromstring($binary);
    if (!$info || $info[0] * $info[1] > 17000000 || strlen($binary) > 15 * 1024 * 1024 ||
        !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || !($image = @imagecreatefromstring($binary))) {
        throw new RuntimeException('The generated image cannot be processed with this style.');
    }
    if (!$style['transparent'] && !$style['trim'] && $info[2] === IMAGETYPE_WEBP) return $binary;
    [$width, $height] = $info;
    if (!imageistruecolor($image)) imagepalettetotruecolor($image);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    if ($style['transparent']) nibblyAiStyleCutout($image, $width, $height);
    if ($style['trim'] || $style['transparent']) {
        $left = $width;
        $top = $height;
        $right = $bottom = -1;
        for ($y = 0; $y < $height; ++$y) {
            for ($x = 0; $x < $width; ++$x) {
                if ((imagecolorat($image, $x, $y) >> 24) >= 125) continue;
                if ($x < $left) $left = $x;
                if ($x > $right) $right = $x;
                if ($y < $top) $top = $y;
                $bottom = $y;
            }
        }
        if ($right < 0) throw new RuntimeException('The image service returned an empty image.');
        if ($style['trim'] && ($left || $top || $right < $width - 1 || $bottom < $height - 1)) {
            $image = imagecrop($image, ['x' => $left, 'y' => $top, 'width' => $right - $left + 1, 'height' => $bottom - $top + 1]);
            if (!$image) throw new RuntimeException('Could not crop the image.');
            imagesavealpha($image, true);
        }
    }
    $quality = max(0, min(100, $quality));
    ob_start();
    try {
        $ok = match ($format) {
            'webp' => imagewebp($image, null, $quality),
            'jpeg' => imagejpeg($image, null, $quality),
            default => imagepng($image),
        };
        $output = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    if (!$ok || !$output) throw new RuntimeException('Could not encode the styled image.');
    return $output;
}
