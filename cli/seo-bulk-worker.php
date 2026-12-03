<?php
// Internal stdin/stdout worker. Never an HTTP endpoint; never writes pages or jobs.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root=dirname(__DIR__);
require_once is_file($root.'/admin/config.php')?$root.'/admin/config.php':$root.'/admin/config.example.php';
require_once $root.'/admin/users.php';
require_once $root.'/includes/content-loader.php';
require_once $root.'/includes/seo-helper.php';
require_once $root.'/includes/ai/ai-helper.php';
require_once $root.'/includes/ai/seo-bulk.php';
try {
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $_SESSION=['admin_username'=>(string)($input['user'] ?? '')];
    echo json_encode(nibblySeoBulkGenerateRow($input,$input['row']),JSON_THROW_ON_ERROR);
} catch (Throwable $e) { fwrite(STDERR,$e->getMessage()); exit(1); }
