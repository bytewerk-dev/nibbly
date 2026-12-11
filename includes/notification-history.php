<?php
/** Short-lived account notifications shared by the dashboard and visual editor. */
require_once __DIR__ . '/json-store.php';

const NIBBLY_NOTICE_PATH = __DIR__ . '/../content/notification-history.json';
const NIBBLY_NOTICE_AGE_MS = 86400000;
const NIBBLY_NOTICE_LIMIT = 50;

function nibblyPruneNotices(array $history, int $cutoff): array {
    $entries = array_filter($history['entries'] ?? [], static fn($e) => $e['time'] > $cutoff);
    $removed = array_filter($history['removed'] ?? [], static fn($time) => $time > $cutoff);
    $evicted = $history['evicted'] ?? null;
    if ($evicted !== null && $evicted[0] <= $cutoff) $evicted = null;
    $cleared = $history['cleared'] ?? null;
    if ($cleared !== null && $cleared['time'] <= $cutoff) $cleared = null;
    return compact('entries', 'removed', 'evicted', 'cleared');
}

function nibblyChangeNotices(array $history, array $legacy, array $op, int $now, int $nextRevision): array {
    ['entries' => $entries, 'removed' => $removed, 'evicted' => $evicted, 'cleared' => $cleared] = $history;
    $cutoff = $now - NIBBLY_NOTICE_AGE_MS;

    // Import each old login once. Account deletions and read receipts win over stale session copies.
    foreach ($legacy['removed'] ?? [] as $id => $time) {
        if ($time > $cutoff) {
            $removed[$id] = max($removed[$id] ?? 0, min($time, $now));
            unset($entries[$id]);
        }
    }
    $incoming = $legacy['entries'] ?? [];
    if ($cleared !== null) {
        $incoming = array_filter($incoming, static fn($e) => $e['time'] > $cleared['time']);
    }
    if (isset($op['entry']) && ($cleared === null || $op['revision'] >= $cleared['revision']
        || $op['entry']['time'] > $cleared['time'])) {
        $incoming[] = $op['entry'];
    }
    foreach ($incoming as $entry) {
        $id = $entry['id'];
        $entry['time'] = min($now, $entry['time']);
        if ($entry['time'] <= $cutoff || isset($removed[$id]) || ($evicted !== null && [$entry['time'], $id] <= $evicted)) continue;
        $entries[$id] ??= $entry;
    }

    if (isset($op['clear'])) {
        // A replay of an acknowledged clear must not delete subsequently created notices.
        if ($cleared === null || $op['revision'] < 0 || $op['revision'] >= $cleared['revision']) {
            $cleared = ['time' => $now, 'revision' => $nextRevision];
            foreach ($entries as $id => $entry) $removed[$id] = $entry['time'];
            $entries = [];
        }
        foreach ($op['pending'] as $id) {
            unset($entries[$id]);
            $removed[$id] ??= $now;
        }
    } elseif (isset($op['remove'])) {
        $id = $op['remove'];
        $removed[$id] ??= $entries[$id]['time'] ?? $now;
        unset($entries[$id]);
    }
    foreach ($op['seen'] ?? [] as $id) {
        if (isset($entries[$id])) $entries[$id]['unread'] = false;
    }
    uasort($entries, static fn($a, $b) => [$b['time'], $b['id']] <=> [$a['time'], $a['id']]);
    if (count($entries) > NIBBLY_NOTICE_LIMIT) {
        $firstEvicted = array_values($entries)[NIBBLY_NOTICE_LIMIT];
        $evicted = [$firstEvicted['time'], $firstEvicted['id']];
        $entries = array_slice($entries, 0, NIBBLY_NOTICE_LIMIT, true);
    }
    return compact('entries', 'removed', 'evicted', 'cleared');
}

/** A stable lock covers simultaneous logins, migration and expiry across all accounts. */
function nibblyNoticeTransaction(?string $userId = null, array $op = [], array $legacy = []): array {
    $lock = nibblyJsonLock(NIBBLY_NOTICE_PATH);
    if (!$lock) throw new RuntimeException('Cannot lock notification history.');
    try {
        $store = ['revision' => 0, 'accounts' => []];
        if (is_file(NIBBLY_NOTICE_PATH)) {
            $store = json_decode((string)file_get_contents(NIBBLY_NOTICE_PATH), true, 512, JSON_THROW_ON_ERROR);
            if (!is_int($store['revision'] ?? null) || !is_array($store['accounts'] ?? null)) {
                throw new RuntimeException('Invalid notification history.');
            }
        }
        $accounts = $store['accounts'];
        $now = (int)floor(microtime(true) * 1000);
        $revision = max($store['revision'], $legacy['revision'] ?? 0);
        if ($userId !== null) $accounts[$userId] ??= [];
        $nextExpiry = null;
        foreach ($accounts as $account => $history) {
            $history = nibblyPruneNotices($history, $now - NIBBLY_NOTICE_AGE_MS);
            if ((string)$account === $userId) $history = nibblyChangeNotices($history, $legacy, $op, $now, $revision + 1);
            $times = array_merge(array_column($history['entries'], 'time'), array_values($history['removed']));
            if ($history['evicted'] !== null) $times[] = $history['evicted'][0];
            if ($history['cleared'] !== null) $times[] = $history['cleared']['time'];
            if (!$times) {
                unset($accounts[$account]);
                continue;
            }
            $accounts[$account] = $history;
            $expiry = (int)ceil((min($times) + NIBBLY_NOTICE_AGE_MS) / 1000);
            $nextExpiry = min($nextExpiry ?? $expiry, $expiry);
        }
        if ($accounts !== $store['accounts'] || $revision !== $store['revision']) {
            if (!nibblyJsonAtomicWrite(NIBBLY_NOTICE_PATH, ['revision' => ++$revision, 'accounts' => $accounts])) {
                throw new RuntimeException('Cannot save notification history.');
            }
        }
        // Public page views only need one stat to see when the next cleanup is due.
        $scheduled = $nextExpiry ?? 0;
        clearstatcache(true, NIBBLY_NOTICE_PATH . '.lock');
        if (filemtime(NIBBLY_NOTICE_PATH . '.lock') !== $scheduled) touch(NIBBLY_NOTICE_PATH . '.lock', $scheduled);
        return ['revision' => $revision, 'entries' => array_values($accounts[$userId]['entries'] ?? [])];
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function nibblyExpireNoticesIfDue(): void {
    $deadline = @filemtime(NIBBLY_NOTICE_PATH . '.lock');
    if ($deadline && $deadline <= time()) {
        try {
            nibblyNoticeTransaction();
        } catch (Throwable $e) {
            error_log('Notification history cleanup failed: ' . $e->getMessage());
        }
    }
}
