<?php
require_once __DIR__ . '/media-web-version.php';

function getMediaConfig(?string $type = null): array {
    $root = dirname(__DIR__);
    $configs = [
        'image' => [
            'type' => 'image',
            'label' => 'Images',
            'field' => 'image',
            'path' => defined('IMAGES_PATH') ? IMAGES_PATH : $root . '/assets/images/',
            'trashPath' => defined('IMAGES_TRASH_PATH') ? IMAGES_TRASH_PATH : $root . '/assets/images-trash/',
            'publicPath' => '../assets/images/',
            'extensions' => ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'],
            'mimeTypes' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/svg+xml'],
            // The image limit is a setting (Settings → Modules → Media library); large
            // uploads get a web version, see includes/media-web-version.php
            'maxSize' => nibblyMediaImageMaxBytes(),
            'fallbackName' => 'image',
        ],
        'audio' => [
            'type' => 'audio',
            'label' => 'Audio',
            'field' => 'audio',
            'path' => defined('AUDIO_PATH') ? AUDIO_PATH : $root . '/assets/audio/',
            'trashPath' => defined('AUDIO_TRASH_PATH') ? AUDIO_TRASH_PATH : $root . '/assets/audio-trash/',
            'publicPath' => '../assets/audio/',
            'extensions' => ['mp3', 'wav', 'ogg', 'm4a', 'aac', 'flac'],
            'mimeTypes' => ['audio/mpeg', 'audio/mp3', 'audio/wav', 'audio/ogg', 'audio/x-m4a', 'audio/mp4', 'audio/aac', 'audio/flac'],
            'maxSize' => 50 * 1024 * 1024,
            'fallbackName' => 'audio',
        ],
        'video' => [
            'type' => 'video',
            'label' => 'Video',
            'field' => 'media',
            'path' => defined('VIDEO_PATH') ? VIDEO_PATH : $root . '/assets/videos/',
            'trashPath' => defined('VIDEO_TRASH_PATH') ? VIDEO_TRASH_PATH : $root . '/assets/videos-trash/',
            'publicPath' => '../assets/videos/',
            'extensions' => ['mp4', 'webm', 'mov', 'm4v'],
            'mimeTypes' => ['video/mp4', 'video/webm', 'video/quicktime', 'video/x-m4v'],
            'maxSize' => 250 * 1024 * 1024,
            'fallbackName' => 'video',
        ],
        'document' => [
            'type' => 'document',
            'label' => 'Documents',
            'field' => 'media',
            'path' => defined('DOCUMENTS_PATH') ? DOCUMENTS_PATH : $root . '/assets/documents/',
            'trashPath' => defined('DOCUMENTS_TRASH_PATH') ? DOCUMENTS_TRASH_PATH : $root . '/assets/documents-trash/',
            'publicPath' => '../assets/documents/',
            'extensions' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'rtf'],
            'mimeTypes' => [
                'application/pdf',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/vnd.ms-powerpoint',
                'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                'text/plain',
                'application/rtf',
                'text/rtf',
            ],
            'maxSize' => 50 * 1024 * 1024,
            'fallbackName' => 'document',
        ],
    ];

    return $type === null ? $configs : ($configs[$type] ?? []);
}
