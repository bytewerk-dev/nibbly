#!/usr/bin/env python3
"""Disposable fixture: Detect blocks in the dashboard page editor. No live data, no provider requests."""
import os
import subprocess
import tempfile
from support import Site, ROOT, write_json

with tempfile.TemporaryDirectory(prefix='nibbly-detect-') as folder:
    site = Site(folder)
    write_json(site.root / 'content/pages/en_home.json', {'page': 'en_home', 'lang': 'en', 'title': 'Detect fixture', 'sections': [
        {'id': 'plain', 'type': 'text', 'title': '', 'content': '<p>Only text.</p>'},
        {'id': 'mixed', 'type': 'text', 'title': '', 'content':
            '<p>Before.</p><figure><img src="/assets/images/a.webp" alt="A"></figure>'
            '<p>https://www.youtube.com/watch?v=dQw4w9WgXcQ</p><h2>Heading</h2><p>After.</p>'},
    ]})
    site.start()
    try:
        subprocess.run(['node', str(ROOT / 'tests/block-detect-browser-check.js')], cwd=ROOT,
                       env=dict(os.environ, REVIEW_URL=f'http://127.0.0.1:{site.port}',
                                REVIEW_PASSWORD=site.password), check=True, timeout=120)
    finally:
        site.close()
