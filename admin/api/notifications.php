<?php
if (!defined('NIBBLY_ADMIN_DIR')) { http_response_code(404); exit; }
require_once NIBBLY_ADMIN_DIR . '/../includes/notification-history.php';

$userId = $_SESSION['admin_user_id'] ?? '';
if (!is_string($userId) || $userId === '') jsonResponse(false, null, 'Forbidden');
$validId = static fn($id) => is_string($id) && preg_match('/^[a-zA-Z0-9-]{1,72}$/D', $id);
$op = ['seen' => array_filter((array)($_POST['seen'] ?? []), $validId)];
$observed = filter_var($_POST['revision'] ?? -1, FILTER_VALIDATE_INT);
$op['revision'] = $observed === false ? -1 : $observed;
if (isset($_POST['clear'])) {
    if ($_POST['clear'] !== '1') jsonResponse(false, null, 'Invalid notification action');
    $op['clear'] = true;
    $op['pending'] = array_filter((array)($_POST['pending'] ?? []), $validId);
} elseif (isset($_POST['remove'])) {
    if (!$validId($_POST['remove'])) jsonResponse(false, null, 'Invalid notification ID');
    $op['remove'] = $_POST['remove'];
} elseif (isset($_POST['id'])) {
    $id = $_POST['id'];
    $type = $_POST['type'] ?? '';
    $message = $_POST['message'] ?? '';
    $source = $_POST['source'] ?? '';
    $time = filter_var($_POST['time'] ?? '', FILTER_VALIDATE_INT);
    if (!$validId($id) || !in_array($type, ['success', 'info', 'warning', 'error'], true)
        || !is_string($message) || trim($message) === '' || !is_string($source) || !$time || $time < 1 || $time > 8640000000000000) {
        jsonResponse(false, null, 'Invalid notification');
    }
    $op['entry'] = ['id' => $id, 'time' => $time, 'type' => $type, 'message' => mb_substr($message, 0, 12000),
        'source' => mb_substr($source, 0, 240), 'unread' => in_array($type, ['warning', 'error'], true)];
}
header('Cache-Control: no-store');
try {
    $result = nibblyNoticeTransaction($userId, $op, $_SESSION['notification_history'] ?? []);
} catch (Throwable $e) {
    error_log('Notification history unavailable: ' . $e->getMessage());
    http_response_code(503);
    jsonResponse(false, null, t('api.storage'));
}
unset($_SESSION['notification_history']);
jsonResponse(true, $result);
