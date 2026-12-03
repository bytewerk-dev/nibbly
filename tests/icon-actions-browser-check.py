#!/usr/bin/env python3
"""Check real dashboard icon actions across theme presets in a disposable site."""
import os, subprocess, tempfile
from support import Site, ROOT, write_json
with tempfile.TemporaryDirectory(prefix='nibbly-icon-actions-') as folder:
    site = Site(folder)
    write_json(site.root / 'content/pages/en_controls.json', {
        'page': 'en_controls', 'lang': 'en', 'title': 'Controls',
        'featured': [{'title': 'First'}, {'title': 'Second'}, {'title': 'Third'}],
        'sections': [{'id': 'first', 'type': 'text', 'content': '<p>First</p>'},
                     {'id': 'second', 'type': 'text', 'content': '<p>Second</p>'}]})
    site.start()
    try:
        subprocess.run(['node', str(ROOT/'tests/icon-actions-browser-check.js')], cwd=ROOT,
                       env=dict(os.environ, REVIEW_URL=f'http://127.0.0.1:{site.port}',
                                REVIEW_PASSWORD=site.password), check=True, timeout=120)
    finally:
        site.close()
