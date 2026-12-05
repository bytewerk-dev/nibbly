#!/usr/bin/env python3
"""Disposable fixture for the embed block: no live data and no requests to the providers."""
import os
import subprocess
import tempfile
from support import Site, ROOT, write_json

with tempfile.TemporaryDirectory(prefix='nibbly-embed-') as folder:
    site = Site(folder)
    write_json(site.root / 'content/pages/en_services__test.json', {
        'page': 'en_services__test', 'title': 'Embed test', 'lang': 'en', 'sections': [
            {'id': 'embed-one', 'type': 'embed', 'title': 'A song', 'url': 'https://open.spotify.com/intl-de/track/4uLU6hMCjMI75M1A2tKUQC?si=x'},
            {'id': 'embed-two', 'type': 'embed', 'title': '', 'url': 'https://www.dailymotion.com/video/x8abc12'},
            {'id': 'embed-bad', 'type': 'embed', 'title': 'Nothing', 'url': 'https://evil.example/track/1'},
            {'id': 'video-vimeo', 'type': 'youtube', 'title': 'Vimeo', 'videoId': 'https://vimeo.com/1201457524'},
        ],
    })
    site.start()
    try:
        subprocess.run(['node', str(ROOT / 'tests/embed-block-check.js')], cwd=ROOT,
                       env=dict(os.environ, REVIEW_URL=f'http://127.0.0.1:{site.port}',
                                REVIEW_PASSWORD=site.password), check=True, timeout=100)
    finally:
        site.close()
