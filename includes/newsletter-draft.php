<?php
require_once __DIR__ . '/newsletter.php';

/** Apply one editorial operation to the freshly locked native draft. Delivery metadata and PDFs stay independent. */
function nibblyNewsletterEditDraft(string $id, string $revision, array $change): void {
    if (!nibblyNewsletterValidId($id)) throw new InvalidArgumentException('newsletter.error_not_found');
    $ok = nibblyNewsletterUpdate('campaigns/' . $id . '.json', static function (array &$campaign) use ($revision, $change) {
        if (empty($campaign['id'])) throw new InvalidArgumentException('newsletter.error_not_found');
        if (($campaign['status'] ?? '') !== 'draft') throw new InvalidArgumentException('newsletter.error_locked');
        nibblyNewsletterCheckEditor($campaign, $revision);
        $operation = $change['op'] ?? '';
        if ($operation === 'subject') {
            $subject = $change['subject'] ?? null;
            if (!is_string($subject) || trim($subject) === '' || mb_strlen($subject) > 200) throw new InvalidArgumentException('newsletter.error_subject');
            $campaign['subject'] = trim(preg_replace('/[\x00-\x1f]+/', ' ', $subject));
        } else {
            $blocks = $campaign['blocks'] ?? [];
            $index = $change['index'] ?? null;
            $insert = $operation === 'insert';
            if (!is_array($blocks) || !is_int($index) || $index < 0 || $index >= count($blocks) + (int)$insert) {
                throw new InvalidArgumentException('newsletter.draft_invalid');
            }
            switch ($operation) {
                case 'insert':
                case 'edit':
                    if ($insert && defined('NIBBLY_NEWSLETTER_BLOCK_LIMIT') && count($blocks) >= NIBBLY_NEWSLETTER_BLOCK_LIMIT) {
                        throw new InvalidArgumentException('newsletter.draft_limit');
                    }
                    $original = $insert ? ['type' => $change['type'] ?? ''] : $blocks[$index];
                    $fields = $change['fields'] ?? [];
                    if (!is_array($fields) || array_key_exists('type', $fields) || array_filter($fields, static fn($v) => !is_scalar($v))) {
                        throw new InvalidArgumentException('newsletter.draft_invalid');
                    }
                    $clean = nibblyNewsletterCleanBlocks([array_replace($original, $fields)])[0] ?? null;
                    if (!$clean || array_diff_key($fields, $clean)) throw new InvalidArgumentException('newsletter.draft_invalid');
                    if ($insert) array_splice($blocks, $index, 0, [$clean]);
                    else foreach ($fields as $key => $_) $blocks[$index][$key] = $clean[$key];
                    break;
                case 'move':
                    $step = $change['step'] ?? null;
                    if (!in_array($step, [-1, 1], true) || !isset($blocks[$index + $step])) throw new InvalidArgumentException('newsletter.draft_invalid');
                    [$blocks[$index], $blocks[$index + $step]] = [$blocks[$index + $step], $blocks[$index]];
                    break;
                case 'delete':
                    array_splice($blocks, $index, 1);
                    break;
                default:
                    throw new InvalidArgumentException('newsletter.draft_invalid');
            }
            $campaign['blocks'] = $blocks;
        }
        $campaign['updatedAt'] = date('c');
    });
    if (!$ok) throw new RuntimeException('newsletter.error_storage');
}
