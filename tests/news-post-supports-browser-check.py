#!/usr/bin/env python3
"""Disposable fixture: the news editor offers what the post template and the site declare."""
import os
import subprocess
import tempfile
from support import Site, ROOT, write_json

with tempfile.TemporaryDirectory(prefix='nibbly-post-supports-') as folder:
    site = Site(folder)
    write_json(site.root / 'content/news/supports-test.json', {
        'id': 'supports-test', 'slug': 'supports-test', 'lang': 'en', 'title': 'Supports', 'date': '2026-01-01',
        'image': '/assets/images/placeholder-image.webp', 'imageLayout': 'full',
        'cover': {'src': '/assets/images/placeholder-image.webp', 'alt': 'Cover', 'label': '1/2026'},
        'sections': [{'id': 'body', 'type': 'text', 'content': '<p>Body</p>'}],
        'aside': [{'id': 'side', 'type': 'text', 'content': '<p>Side</p>'}], 'published': True,
    })
    site.start()

    def check(phase):
        subprocess.run(['node', str(ROOT / 'tests/news-post-supports-browser-check.js')], cwd=ROOT,
                       env=dict(os.environ, REVIEW_URL=f'http://127.0.0.1:{site.port}',
                                REVIEW_PASSWORD=site.password, REVIEW_PHASE=phase), check=True, timeout=120)
    try:
        check('core')
        # A site template that has declared nothing: the same page, reached through the site's own file
        (site.root / 'en').mkdir(exist_ok=True)
        (site.root / 'en/news-post.php').write_text("<?php include __DIR__ . '/../includes/news-post.php';\n")
        check('site')
        (site.root / 'includes/site-news.php').write_text(
            "<?php return ['post' => ['supports' => ['aside' => true, 'imageLayouts' => ['column', 'full']], 'fields' => ["
            "['key' => 'cover', 'type' => 'image', 'label' => ['en' => 'Issue cover'], 'fields' => [['key' => 'label', 'label' => 'Issue']]],"
            " ['key' => 'issue', 'label' => 'Issue']]]];\n")
        # The site template shows its cover, marked for the Visual Editor
        (site.root / 'en/news-post.php').write_text(
            "<?php ob_start(); include __DIR__ . '/../includes/news-post.php'; $html = ob_get_clean();\n"
            "$cover = '<figure class=\"site-cover site-cover--empty\"><img data-news-field=\"cover\" width=\"80\" height=\"80\" src=\"'"
            " . htmlspecialchars((string)($post['cover']['src'] ?? '')) . '\" alt=\"\"></figure>';\n"
            "echo str_replace('<header class=\"news-post-page__header\">', $cover . '<header class=\"news-post-page__header\">', $html);\n")
        check('declared')
    finally:
        site.close()
