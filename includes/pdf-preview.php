<?php
/** Local WebP covers of the first page of media-library PDFs. */
const NIBBLY_PDF_PREVIEW_EDGE = 800;

function nibblyPdfDocumentsRoot(): string {
    return rtrim(defined('DOCUMENTS_PATH') ? DOCUMENTS_PATH : __DIR__ . '/../assets/documents', '/');
}

function nibblyPdfPreviewDirectory(): string {
    return dirname(nibblyPdfDocumentsRoot()) . '/document-previews';
}

function nibblyPdfPreviewFilename(string $name): string {
    return hash('sha256', $name) . '.webp';
}

function nibblyPdfSource(string $name): ?string {
    if (!str_ends_with(strtolower($name), '.pdf') || str_contains($name, '\\') || preg_match('/[\x00-\x1f]/', $name)) return null;
    $root = realpath(nibblyPdfDocumentsRoot());
    if ($root === false) return null;
    $path = $root . '/' . $name;
    return realpath($path) === $path && is_file($path) ? $path : null;
}

/** Local document URL in, versioned cover URL (or '') out. Never renders on a page view. */
function nibblyPdfPreviewUrl(string $src): string {
    $path = preg_split('/[?#]/', $src, 2)[0];
    if (!preg_match('~^((?:\.\./)*|/)assets/documents/(.+)$~D', $path, $parts)) return '';
    $name = rawurldecode($parts[2]);
    $filename = nibblyPdfPreviewFilename($name);
    $cover = nibblyPdfPreviewDirectory() . '/' . $filename;
    if (!is_file($cover) || nibblyPdfSource($name) === null) return '';
    return $parts[1] . 'assets/document-previews/' . $filename . '?v=' . filemtime($cover) . '-' . fileinode($cover);
}

/** Move a cover with its document; discard it when the PDF goes into the trash. */
function nibblyPdfPreviewRelocate(string $oldName, string $newName = ''): void {
    $dir = nibblyPdfPreviewDirectory();
    $old = $dir . '/' . nibblyPdfPreviewFilename($oldName);
    if (!str_ends_with(strtolower($oldName), '.pdf') || is_link($dir) || !is_file($old)) return;
    if ($newName !== '' && @rename($old, $dir . '/' . nibblyPdfPreviewFilename($newName))) return;
    @unlink($old);
}

/** Poppler + GD is an alternative on machines without a PDF-enabled Imagick. */
function nibblyPdfPreviewWithPoppler(string $source, string $output): bool {
    if (!function_exists('proc_open') || !function_exists('imagewebp') || !function_exists('imagecreatefrompng')) return false;
    foreach (['/usr/bin/pdftoppm', '/usr/local/bin/pdftoppm', '/opt/homebrew/bin/pdftoppm'] as $exe) {
        if (!@is_executable($exe)) continue;
        $png = tmpfile();
        if (!$png) return false;
        try {
            $process = @proc_open([$exe, '-f', '1', '-l', '1', '-singlefile', '-scale-to', (string)NIBBLY_PDF_PREVIEW_EDGE, '-png', '-q', $source],
                [0 => ['file', '/dev/null', 'r'], 1 => $png, 2 => ['file', '/dev/null', 'w']], $pipes);
            if (!is_resource($process)) return false;
            $deadline = microtime(true) + 10;
            while (($status = proc_get_status($process))['running'] && microtime(true) < $deadline) usleep(20000);
            if ($status['running']) proc_terminate($process, 9);
            proc_close($process);
            if ($status['running'] || $status['exitcode'] !== 0) return false;
            $image = @imagecreatefrompng(stream_get_meta_data($png)['uri']);
            return $image !== false && imagewebp($image, $output, 82);
        } finally {
            fclose($png);
        }
    }
    return false;
}

/** Publish a complete WebP atomically. Failed retries keep a previously usable cover. */
function nibblyPdfGeneratePreview(string $name): bool {
    $source = nibblyPdfSource($name);
    if ($source === null || !str_contains((string)@file_get_contents($source, false, null, 0, 1024), '%PDF-')) return false;
    $dir = nibblyPdfPreviewDirectory();
    if (is_link($dir) || (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir))) return false;
    $output = @tempnam($dir, '.cover-');
    if ($output === false) return false;
    $before = stat($source);
    try {
        $rendered = false;
        if (class_exists('Imagick')) {
            // A plain temporary filename avoids interpreting document names as ImageMagick selectors.
            $input = tmpfile();
            if ($input) {
                try {
                    $inputPath = stream_get_meta_data($input)['uri'];
                    if (copy($source, $inputPath)) {
                        $page = new Imagick();
                        $page->setResolution(96, 96);
                        $page->readImage('pdf:' . $inputPath . '[0]');
                        $page->setImageBackgroundColor('white');
                        $page->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);
                        $page->thumbnailImage(NIBBLY_PDF_PREVIEW_EDGE, NIBBLY_PDF_PREVIEW_EDGE, true);
                        $page->setImagePage(0, 0, 0, 0);
                        $page->stripImage();
                        $page->setImageFormat('webp');
                        $page->setImageCompressionQuality(82);
                        $rendered = $page->writeImage('webp:' . $output);
                    }
                } catch (ImagickException $e) {
                    // A host can provide Imagick while disabling its PDF delegate.
                } finally {
                    if (isset($page)) $page->clear();
                    fclose($input);
                }
            }
        }
        if (!$rendered && !nibblyPdfPreviewWithPoppler($source, $output)) return false;
        $info = @getimagesize($output);
        clearstatcache(true, $source);
        $after = @stat($source);
        if (!$info || $info[2] !== IMAGETYPE_WEBP || !$after || $before['ino'] !== $after['ino']
            || $before['mtime'] !== $after['mtime'] || $before['size'] !== $after['size']) return false;
        return chmod($output, 0644) && rename($output, $dir . '/' . nibblyPdfPreviewFilename($name));
    } catch (Throwable $e) {
        return false;
    } finally {
        if (is_file($output)) @unlink($output);
    }
}
