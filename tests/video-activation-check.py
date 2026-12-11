#!/usr/bin/env python3
"""Disposable integration fixture: no live data and no requests to video providers."""
import os
import subprocess
import tempfile
from support import Site, ROOT, write_json

with tempfile.TemporaryDirectory(prefix='nibbly-video-') as folder:
    site = Site(folder)
    posters = site.root / 'assets/images/youtube'
    posters.mkdir()
    # The browser sniffs the local fixture image. The importer separately requires valid JPEG.
    (posters / 'dQw4w9WgXcQ.jpg').write_bytes((site.root / 'assets/images/placeholder-image.webp').read_bytes())
    blocks = [
        {'id': 'video-one', 'type': 'youtube', 'title': 'First video', 'videoId': 'dQw4w9WgXcQ'},
        {'id': 'video-two', 'type': 'youtube', 'title': 'Second video', 'videoId': 'JpYEP-osTFI'},
    ]
    write_json(site.root / 'content/pages/en_services__test.json', {
        'page': 'en_services__test', 'title': 'Video test', 'lang': 'en', 'sections': blocks,
    })
    write_json(site.root / 'content/news/video-test.json', {
        'id': 'video-test', 'slug': 'video-test', 'lang': 'en', 'title': 'Video news',
        'date': '2026-01-01', 'sections': blocks, 'published': True,
    })
    (site.root / 'video-fixture.php').write_text('''<?php
require __DIR__.'/admin/config.php';
$basePath='/'; $currentLang='de';
require __DIR__.'/includes/header.php';
require __DIR__.'/includes/video-helper.php';
echo nibblyVideoPlaceholder('https://player.vimeo.com/video/123456789?h=abc123', '<Title>', 'de');
foreach (['javascript:alert(1)', 'https://evil.example/embed/dQw4w9WgXcQ',
 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1',
 'https://player.vimeo.com/video/123#fragment', 'https://player.vimeo.com/video/123?x=1',
 "https://player.vimeo.com/video/123\\n"] as $bad) {
 if (nibblyVideoPlaceholder($bad) !== '') throw new RuntimeException('Unsafe video URL');
}
require __DIR__.'/includes/footer.php';
''')
    site.start()
    try:
        subprocess.run(['node', str(ROOT / 'tests/video-activation-check.js')], cwd=ROOT,
                       env=dict(os.environ, REVIEW_URL=f'http://127.0.0.1:{site.port}',
                                REVIEW_PASSWORD=site.password), check=True, timeout=100)
    finally:
        site.close()
