<?php
/** Manually approved post mailings use the newsletter worker and a named subscriber list. */
require_once __DIR__ . '/newsletter.php';
require_once __DIR__ . '/news-helper.php';

function nibblyPostMailList(): string {
    if (!nibblyNewsletterModuleEnabled()) return '';
    $list = nibblyNewsletterSettings()['postList'];
    return $list !== '' && in_array($list, array_column(nibblyNewsletterLists(), 'id'), true) ? $list : '';
}

function nibblyPostMailHandlers(): array {
    if (!nibblyNewsletterModuleEnabled()) return [];
    $site = nibblyNewsSiteDeclarations();
    if (is_callable($site['mailReview'] ?? null) && is_callable($site['mailApprove'] ?? null)) return $site;
    return nibblyPostMailList() === '' ? [] : ['mailReview' => 'nibblyPostMailReview', 'mailApprove' => 'nibblyPostMailApprove'];
}

function nibblyPostMailPostKey(array $post): string {
    return $post['newsletterPostId'] ?? hash('sha256', ($post['lang'] ?? '') . '/' . ($post['id'] ?? $post['_file']));
}

function nibblyPostMailWake(): void {
    static $registered = false;
    if ($registered || PHP_SAPI === 'cli') return;
    $registered = true;
    register_shutdown_function(static function (): void {
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        try { nibblyNewsletterRunQueue(); }
        catch (Throwable $e) { error_log('Post newsletter: ' . $e->getMessage()); }
    });
}

function nibblyPostMailFooterText(array $settings): string {
    if (isset($settings['postFooterText'])) return $settings['postFooterText'];
    $name = nibblyNewsletterSiteName();
    return '© {year} ' . $name . "\n\n" . nibblyNewsletterString('footer_reason', '', ['site' => $name]);
}

function nibblyPostMailMessage(array $post, bool $followup): array {
    $plain = static fn(string $text): string => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    $title = $plain($post['title']);
    $excerpt = $plain($post['excerpt'] ?? '');
    if ($excerpt === '') $excerpt = mb_strimwidth($plain(nibblyNewsBodyHtml($post)), 0, 240, '…');
    $name = nibblyNewsletterSiteName();
    $lang = (string)($post['lang'] ?? '');
    $settings = nibblyNewsletterSettings();
    return [
        'template' => 'post-notice',
        'postIntro' => nibblyNewsletterString($followup ? 'post_later' : 'post_first', $lang, ['site' => $name]),
        'publisher' => ['footerText' => nibblyPostMailFooterText($settings), 'imprint' => $settings['postImprint']],
        'subject' => $name . ' – ' . $title, 'preheader' => $excerpt,
        'blocks' => nibblyNewsletterCleanBlocks([['type' => 'post', 'title' => $title, 'excerpt' => $excerpt,
            'url' => nibblyNewsUrl($post), 'image' => $post['image'] ?? '', 'imageAlt' => $plain($post['imageAlt'] ?? ''),
            'label' => nibblyNewsletterString('read_more', $lang)]]),
    ];
}

function nibblyPostMailSubscribed(array $person, string $list): bool {
    return ($person['status'] ?? '') === 'subscribed' && in_array($list, $person['lists'] ?? [], true);
}

/** Both approval and preview use the same content and eligibility snapshot. */
function nibblyPostMailAudience(array $store, string $key, array $message, string $list): array {
    $available = [];
    $resendable = [];
    $sent = $queued = $uncertain = $failed = 0;
    foreach ($store['subscribers'] ?? [] as $id => $person) {
        $alreadySent = in_array($key, $person['blogPosts'] ?? [], true);
        if ($alreadySent) $sent++;
        $pending = $person['blogPending'][$key]['state'] ?? '';
        if ($pending === 'queued') { $queued++; continue; }
        if ($pending === 'sending') { $uncertain++; continue; }
        if (!nibblyPostMailSubscribed($person, $list)) continue;
        if ($pending === 'failed') $failed++;
        if ($alreadySent) $resendable[$id] = $person['email'];
        else $available[$id] = $person['email'];
    }
    ksort($available);
    ksort($resendable);
    $approved = isset($store['blogDispatches'][$key]);
    // A completed resend leaves the same recipients eligible. Consume each approval only once.
    $lastBatch = $store['blogDispatches'][$key]['lastBatch'] ?? '';
    return compact('approved', 'sent', 'queued', 'uncertain', 'failed', 'available', 'resendable')
        + ['revision' => hash('sha256', serialize([$key, $list, $message, $approved, $available, $resendable, $lastBatch]))];
}

function nibblyPostMailReview(string $file, bool $preview): array {
    $post = nibblyNewsLoadPostFile($file);
    if (!$post || !nibblyNewsIsPublic($post)) return ['published' => false];
    $store = nibblyNewsletterRead('subscribers.json');
    $key = nibblyPostMailPostKey($post);
    $message = nibblyPostMailMessage($post, isset($store['blogDispatches'][$key]));
    $list = nibblyPostMailList();
    $audience = nibblyPostMailAudience($store, $key, $message, $list);
    if ($audience['queued']) nibblyPostMailWake();
    $audience['count'] = count($audience['available']);
    $audience['resendableCount'] = count($audience['resendable']);
    if (!$preview) unset($audience['available'], $audience['resendable']);
    else {
        $audience['mail'] = nibblyNewsletterRender($message, null, ['preview' => true]);
        $audience['mail']['intro'] = $message['postIntro'];
        unset($audience['mail']['headers'], $audience['mail']['text']);
    }
    return ['published' => true] + $audience;
}

function nibblyPostMailApprove(string $file, string $mode, array $selected, string $revision, ?string $intro = null): void {
    $path = nibblyNewsRoot() . '/content/news/' . $file;
    $lock = nibblyJsonLock($path);
    if (!$lock) throw new RuntimeException(t('newsletter.followup_busy'));
    try {
        $post = nibblyNewsLoadPostFile($file);
        if (!$post || !nibblyNewsIsPublic($post)) throw new DomainException(t('newsletter.post_unpublished'));
        $transport = nibblyNewsletterTransport();
        if (!$transport['ok']) throw new DomainException(t('newsletter.not_ready'));
        $key = nibblyPostMailPostKey($post);
        $ok = nibblyNewsletterUpdate('subscribers.json', static function (array &$store) use ($key, $file, $post, $mode, $selected, $revision, $intro): void {
            $message = nibblyPostMailMessage($post, isset($store['blogDispatches'][$key]));
            $list = nibblyPostMailList();
            if ($list === '') throw new DomainException(t('newsletter.post_invalid_list'));
            $audience = nibblyPostMailAudience($store, $key, $message, $list);
            if (!hash_equals($audience['revision'], $revision)) throw new DomainException(t('newsletter.followup_stale'));
            $eligible = $audience['available'];
            if ($mode === 'all' && !$audience['approved']) $ids = array_keys($eligible);
            elseif ($mode === 'selected') $ids = array_unique($selected);
            elseif ($mode === 'selected-with-resends' && $audience['approved']) {
                $eligible += $audience['resendable'];
                $ids = array_unique($selected);
            }
            else throw new DomainException(t('newsletter.followup_stale'));
            if (!$ids || array_diff($ids, array_keys($eligible))) throw new DomainException(t('newsletter.post_choose_recipients'));
            if ($intro !== null) $message['postIntro'] = trim(preg_replace('/\s+/u', ' ', $intro));
            $batch = bin2hex(random_bytes(12));
            $store['blogOutbox'][$batch] = ['post' => $key, 'list' => $list, 'file' => $file, 'message' => $message];
            $store['blogDispatches'][$key] ??= ['at' => date('c'), 'title' => $message['blocks'][0]['title']];
            $store['blogDispatches'][$key]['lastBatch'] = $batch;
            foreach ($ids as $id) {
                $store['subscribers'][$id]['blogPending'][$key] = [
                    'batch' => $batch, 'state' => 'queued', 'address' => hash('sha256', $eligible[$id]),
                    'resend' => isset($audience['resendable'][$id]),
                ];
            }
        });
        if (!$ok) throw new RuntimeException('newsletter.error_storage');
    } finally { fclose($lock); }
    nibblyPostMailWake();
}

/** Runs under the newsletter worker lock and shares its batch size and daily limit. */
function nibblyPostMailDeliverApproved(int $budget, array $transport, array $settings): array {
    $result = ['sent' => 0, 'failed' => 0, 'remaining' => 0, 'error' => ''];
    $store = nibblyNewsletterRead('subscribers.json');
    $activeList = nibblyPostMailList();
    foreach ($store['blogOutbox'] ?? [] as $batch => $job) {
        $key = $job['post'];
        $list = $job['list'] ?? '';
        $post = nibblyNewsLoadPostFile($job['file']);
        if (!$post || nibblyPostMailPostKey($post) !== $key) {
            $post = null;
            foreach (nibblyNewsPostMetaIndex(true) as $row) {
                if (nibblyPostMailPostKey($row) === $key) { $post = $row; break; }
            }
        }
        $published = $post && nibblyNewsIsPublic($post);
        foreach ($store['subscribers'] ?? [] as $id => $person) {
            $pending = $person['blogPending'][$key] ?? [];
            if (($pending['batch'] ?? '') !== $batch || $pending['state'] !== 'queued') continue;
            if ($list !== '' && $list === $activeList && ($budget <= 0 || !$transport['ok'])) {
                $result['remaining']++;
                if (!$transport['ok']) $result['error'] = $transport['error'];
                continue;
            }
            $recipient = null;
            $ok = nibblyNewsletterUpdate('subscribers.json', static function (array &$current) use ($id, $key, $batch, $published, $list, &$recipient) {
                $person = $current['subscribers'][$id] ?? [];
                $entry = $person['blogPending'][$key] ?? [];
                if (($entry['batch'] ?? '') !== $batch || $entry['state'] !== 'queued') return;
                if (!$published || $list === '' || $list !== nibblyPostMailList() || !nibblyPostMailSubscribed($person, $list) || (empty($entry['resend']) && in_array($key, $person['blogPosts'] ?? [], true))
                    || !hash_equals($entry['address'], hash('sha256', $person['email']))) {
                    unset($current['subscribers'][$id]['blogPending'][$key]);
                    return;
                }
                // Persist the claim before SMTP. An interrupted or ambiguous attempt needs reconciliation.
                $current['subscribers'][$id]['blogPending'][$key]['state'] = 'sending';
                $recipient = $person;
            });
            if (!$ok) throw new RuntimeException('newsletter.error_storage');
            if (!$recipient) continue;
            $budget--;
            $mail = nibblyNewsletterRender($job['message'], $recipient, ['settings' => $settings]);
            $error = nibblyNewsletterDeliver($transport, $recipient['email'], $mail, 'campaign');
            $ok = nibblyNewsletterUpdate('subscribers.json', static function (array &$current) use ($id, $key, $error, $batch) {
                if (($current['subscribers'][$id]['blogPending'][$key]['batch'] ?? '') !== $batch) return;
                $person = &$current['subscribers'][$id];
                if ($error === '') {
                    if (!in_array($key, $person['blogPosts'] ?? [], true)) $person['blogPosts'][] = $key;
                    unset($person['blogPending'][$key]);
                } elseif (preg_match('/^(?:Connection failed:|Invalid server response:|STARTTLS failed:|Failed to enable TLS encryption|AUTH LOGIN failed:|Username rejected:|Authentication failed:|No valid recipient address|MAIL FROM rejected:|RCPT TO rejected|DATA rejected:|mail\(\) failed|Email not accepted:\s*[45]\d\d)/', $error)) {
                    $person['blogPending'][$key] = ['state' => 'failed'];
                    if (nibblyNewsletterIsHardBounce($error)) $person['status'] = 'bounced';
                }
            });
            if (!$ok) throw new RuntimeException('newsletter.error_storage');
            if ($error === '') { $result['sent']++; nibblyNewsletterNoteSent(1); }
            else { $result['failed']++; $result['error'] = $error; }
        }
        // A selected batch carries its reviewed text only until all its queued deliveries have run.
        if (!nibblyNewsletterUpdate('subscribers.json', static function (array &$current) use ($batch, $key) {
            foreach ($current['subscribers'] ?? [] as $person) {
                $entry = $person['blogPending'][$key] ?? [];
                if (($entry['batch'] ?? '') === $batch && $entry['state'] === 'queued') return;
            }
            unset($current['blogOutbox'][$batch]);
        })) throw new RuntimeException('newsletter.error_storage');
    }
    return $result;
}
