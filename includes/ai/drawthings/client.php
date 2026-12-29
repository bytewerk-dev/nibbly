<?php
/** Optional, per-installation gRPC bridge. Never execute it for a public request. */
const NIBBLY_DRAW_THINGS_GRPC = 'grpcs://127.0.0.1:7859';

function nibblyAiGrpcPython(): string {
    return NIBBLY_AI_LOCAL_DIR . '/drawthings-venv/bin/python';
}

function nibblyAiGrpcRun(?array $job): string {
    if ((!nibblyAiLocalRequest() && !nibblyAiDrawThingsWorker()) || !function_exists('proc_open')
        || !is_executable(nibblyAiGrpcPython())) return '';
    $args = [nibblyAiGrpcPython(), '-IB', __DIR__ . '/bridge.py'];
    if ($job === null) $args[] = '--inventory';
    $input = $job === null ? '' : json_encode($job, JSON_THROW_ON_ERROR);
    $process = @proc_open($args, [['pipe', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'a']], $pipes);
    if (!is_resource($process)) return '';
    $deadline = microtime(true) + ($job === null ? 5 : $job['timeout'] + 15);
    $result = '';
    $expired = false;
    try {
        if ($input !== '' && @fwrite($pipes[0], $input) !== strlen($input)) return '';
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        while (!feof($pipes[1])) {
            $read = [$pipes[1]];
            $write = $except = null;
            if (microtime(true) >= $deadline) {
                $expired = true;
                break;
            }
            if (@stream_select($read, $write, $except, 1) === false) return '';
            if (!$read) continue;
            $chunk = fread($pipes[1], 65536);
            if ($chunk === false) return '';
            if (strlen($result) + strlen($chunk) > 15 * 1024 * 1024) {
                throw new RuntimeException(function_exists('t') ? t('media.size_limit_error', ['name' => 'PNG', 'max' => 15]) : 'PNG exceeds 15 MB.');
            }
            $result .= $chunk;
        }
    } finally {
        if (is_resource($pipes[0])) fclose($pipes[0]);
        if (!feof($pipes[1])) proc_terminate($process);
        fclose($pipes[1]);
        $exit = proc_close($process);
    }
    if ($job !== null && ($expired || $exit === 3)) {
        throw new RuntimeException(function_exists('t') ? t('ai.drawthings_timeout') : 'Draw Things timed out.');
    }
    if ($job !== null && $exit === 5) {
        throw new RuntimeException(function_exists('t') ? t('ai.drawthings_missing') : 'Draw Things model files are missing.');
    }
    if ($job !== null && $exit === 4) {
        throw new RuntimeException(function_exists('t') ? t('ai.mask_invalid') : 'Invalid image mask.');
    }
    return $exit === 0 ? $result : '';
}

function nibblyAiGrpcAvailable(?array &$installed = null): bool {
    if ((!nibblyAiLocalRequest() && !nibblyAiDrawThingsWorker()) || !is_executable(nibblyAiGrpcPython())) return false;
    $socket = @stream_socket_client('tcp://127.0.0.1:7859', $errno, $error, 0.25);
    if (!$socket) return false;
    fclose($socket);
    $installed = json_decode(nibblyAiGrpcRun(null), true);
    return is_array($installed) && array_is_list($installed);
}

/** Keep uploaded masks private alongside the job's source images. */
function nibblyAiPersistDrawThingsMask(string $source, string $jobDir): string {
    $info = @getimagesize($source);
    $target = $jobDir . '/mask.png';
    if (!$info || $info[2] !== IMAGETYPE_PNG || max($info[0], $info[1]) > 2048
        || filesize($source) > 4 * 1024 * 1024 || !@copy($source, $target)) {
        throw new RuntimeException(function_exists('t') ? t('ai.mask_invalid') : 'Invalid image mask.');
    }
    return $target;
}

/** The first image is the canvas. Only models trained for multiple images accept more. */
function nibblyAiGrpcSupportsEdit(array $spec, int $count, bool $mask): bool {
    return !empty($spec['grpc']) && $count <= $spec['grpc']['maxReferences']
        && (!$mask || ($count > 0 && $spec['grpc']['mask']));
}

function nibblyAiDrawThingsGrpc(array $spec, array $p, int $timeout): array {
    $paths = $p['referencePaths'];
    $mask = $p['maskPath'] ?? '';
    if (!nibblyAiGrpcSupportsEdit($spec, count($paths), (bool)$mask)) {
        throw new RuntimeException(function_exists('t') ? t('ai.mask_requires_grpc') : 'Choose a compatible model and connect via gRPC.');
    }
    $base = nibblyAiDrawThingsBody($spec, ['referencePaths' => []] + $p);
    $job = array_intersect_key($base, array_flip(['model', 'prompt', 'width', 'height', 'steps', 'guidance_scale', 'shift', 'clip_skip', 'resolution_dependent_shift']));
    $job += ['timeout' => $timeout, 'references' => $paths, 'mask' => $mask, 'preview' => (int)($p['imageScale'] ?? 1024) === 512 && in_array('0.5K', $spec['resolutions'], true)];
    if (count($paths) === 1 && !$mask) $job['strength'] = nibblyAiClampInt($p['changeStrength'] ?? 60, 10, 100) / 100;
    if ($mask) $p['outputFormat'] = 'png';
    $results = [];
    for ($i = 1; $i <= $p['count']; $i++) {
        nibblyAiExtendExecutionTime($timeout + 25);
        nibblyAiMarkDispatched();
        $binary = nibblyAiGrpcRun($job);
        if (!str_starts_with($binary, "\x89PNG\r\n\x1a\n")) {
            throw new RuntimeException(function_exists('t') ? t('ai.drawthings_failed') : 'Draw Things returned no image.');
        }
        $results[] = nibblyAiImageStore($binary, $p, $i, (bool)($p['subjectCount'] ?? $paths));
    }
    return [$results, []];
}
