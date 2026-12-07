<?php
if (!defined('NIBBLY_ADMIN_DIR')) { http_response_code(404); exit; }

// The PHP session lock serializes changes from the editor and dashboard, including separate tabs.
$history = $_SESSION['notification_history'] ?? ['revision' => 0, 'entries' => []];
$entries = &$history['entries'];
$changed = false;
if (isset($_POST['id'])) {
    $id = $_POST['id'];
    $type = $_POST['type'] ?? '';
    $message = $_POST['message'] ?? '';
    $source = $_POST['source'] ?? '';
    $time = filter_var($_POST['time'] ?? '', FILTER_VALIDATE_INT);
    if (!is_string($id) || !preg_match('/^[a-zA-Z0-9-]{1,72}$/D', $id)
        || !in_array($type, ['success', 'info', 'warning', 'error'], true)
        || !is_string($message) || trim($message) === '' || !is_string($source) || !$time || $time < 1 || $time > 8640000000000000) {
        jsonResponse(false, null, 'Invalid notification');
    }
    if (!isset($entries[$id])) {
        $entries[$id] = ['id' => $id, 'time' => $time, 'type' => $type, 'message' => mb_substr($message, 0, 12000),
            'source' => mb_substr($source, 0, 240), 'unread' => in_array($type, ['warning', 'error'], true)];
        uasort($entries, static fn($a, $b) => [$b['time'], $b['id']] <=> [$a['time'], $a['id']]);
        $entries = array_slice($entries, 0, 30, true);
        $changed = true;
    }
}
foreach ((array)($_POST['seen'] ?? []) as $id) {
    if (is_string($id) && !empty($entries[$id]['unread'])) {
        $entries[$id]['unread'] = false;
        $changed = true;
    }
}
if ($changed) {
    ++$history['revision'];
    $_SESSION['notification_history'] = $history;
}
header('Cache-Control: no-store');
jsonResponse(true, ['revision' => $history['revision'], 'entries' => array_values($entries)]);
