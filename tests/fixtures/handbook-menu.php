<?php
/** Optional menu for the disposable handbook site. Uses the guide's sample pages. */
nibblyRegisterMegaMenu('guides', [
    'label' => ['de' => 'Hauptnavigation', 'en' => 'Main navigation'],
    'headerLabel' => ['de' => 'Weitere Links', 'en' => 'Additional links'],
    'maxColumns' => 3,
    'fallback' => static function (string $lang): array {
        $de = $lang === 'de';
        $page = static fn($uid, $path, $desc) => [
            'uid' => $uid, 'type' => 'page', 'target' => $lang . '_' . $path,
            'label' => '', 'hidden' => false, 'desc' => $desc,
        ];
        return [
            'version' => 1,
            'areas' => [
                ['uid' => 'guides', 'type' => 'page', 'target' => $lang . '_guides',
                    'label' => '', 'hidden' => false, 'panels' => [
                        ['uid' => 'first', 'groups' => ['learn']],
                        ['uid' => 'second', 'groups' => ['tools']],
                    ]],
                ['uid' => 'news', 'type' => 'archive', 'target' => '', 'label' => $de ? 'Aktuelles' : 'News',
                    'hidden' => false, 'panels' => []],
                ['uid' => 'contact', 'type' => 'link', 'target' => '/contact', 'label' => $de ? 'Kontakt' : 'Contact',
                    'hidden' => false, 'panels' => []],
            ],
            'groups' => [
                ['uid' => 'learn', 'type' => 'none', 'target' => '', 'hidden' => false,
                    'label' => $de ? 'Anleitungen' : 'Tutorials', 'links' => [
                        $page('start', 'guides/getting-started', $de ? 'Die erste Seite anlegen' : 'Create your first page'),
                        $page('list', 'guides/checklist', $de ? 'Vor der Veröffentlichung' : 'Before you publish'),
                    ]],
                ['uid' => 'tools', 'type' => 'none', 'target' => '', 'hidden' => false,
                    'label' => $de ? 'Materialien' : 'Resources', 'links' => [
                        $page('files', 'guides/downloads', $de ? 'Vorlagen zum Ausfüllen' : 'Templates to fill in'),
                        $page('read', 'linked-content', $de ? 'Zum Weiterlesen' : 'Explore the topic'),
                    ]],
            ],
        ];
    },
    'preview' => static function (array $areas, string $lang): string {
        $esc = static fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        ob_start(); ?>
        <style>
            * { box-sizing:border-box }
            body { margin:0; color:#152e43; background:#edf2f5; font:22px/1.35 system-ui,sans-serif }
            nav { position:relative; background:white; display:flex; gap:48px; padding:24px 6%; align-items:center }
            a { color:inherit; text-decoration:none; display:block; font-weight:550 }
            .open > a, h3 { color:#00685f }
            section { position:absolute; inset:100% 6% auto; display:flex; gap:64px; padding:32px 48px;
                      background:white; border-top:3px solid #008479; box-shadow:0 12px 30px #152e4314 }
            section[hidden] { display:none }
            article { flex:1 }
            h3 { font-size:26px; margin:0 0 10px }
            section a { padding:16px 0 }
            section a + a { border-top:1px solid #d5e0e5 }
            small { display:block; color:#465e70; font-weight:400; margin-top:4px }
            @media (max-width:640px) {
                body { font-size:16px }
                nav,section { display:block; padding:16px 22px }
                section { position:static; box-shadow:none; padding:12px 0; margin-top:8px }
                nav > div { margin-block:12px }
                h3 { font-size:18px; margin:12px 0 0 }
                section a { padding:10px 0 }
            }
        </style></head><body data-nb-stage><nav>
        <?php foreach ($areas as $area): ?>
            <div data-nb-area="<?= $esc($area['uid']) ?>" data-nb-open="open">
                <a href="<?= $esc($area['href']) ?>"><?= $esc($area['label']) ?></a>
                <?php if ($area['panels']): ?>
                <section data-nb-dropdown>
                    <?php foreach ($area['panels'] as $panel): ?>
                    <article data-nb-panel>
                        <?php foreach ($panel as $group): ?>
                        <div data-nb-group="<?= $esc($group['uid']) ?>">
                            <h3><?= $esc($group['label']) ?></h3>
                            <?php foreach ($group['links'] as $link): ?>
                            <a data-nb-link="<?= $esc($link['uid']) ?>" href="<?= $esc($link['href']) ?>">
                                <?= $esc($link['label']) ?><small><?= $esc($link['desc']) ?></small>
                            </a>
                            <?php endforeach; ?>
                        </div>
                        <?php endforeach; ?>
                    </article>
                    <?php endforeach; ?>
                </section>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        </nav></body></html>
        <?php return (string)ob_get_clean();
    },
]);
