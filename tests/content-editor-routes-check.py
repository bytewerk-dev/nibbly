#!/usr/bin/env python3
"""Dashboard entity routes, exercised in an isolated site; no customer content writes."""
import os, subprocess, tempfile
from support import Site, ROOT, Client, write_json

with tempfile.TemporaryDirectory(prefix='nibbly-editor-routes-') as folder:
    site = Site(folder)
    write_json(site.root / 'content/news/test.json', {
        'id': 'test', 'slug': 'test', 'lang': 'en', 'title': 'News example', 'date': '2026-01-01',
        'content': '<p>Some news.</p>',
        'sections': [{'id': 'photo', 'type': 'image', 'src': '/assets/images/placeholder-image.webp', 'alt': 'Example', 'lightbox': True}],
        'published': True,
    })
    write_json(site.root / 'content/pages/en_profile.json', {
        'page': 'en_profile', 'lang': 'en', 'title': 'Profile', 'intro': {'heading': 'Profile intro'}
    })
    write_json(site.root / 'content/events.json', {
        'events': [{'id': 'test-event', 'date': '2026-12-10', 'time': '12:00', 'title': {'en': 'Example event'}, 'description': {'en': 'An event'}, 'location': {'en': 'Vienna'}, 'admission': {'en': 'Free'}}]
    })
    site.start()
    try:
        admin = Client(site).login()
        code, result = admin.api('save-person', id='', person='{"name":"Test Person","status":"draft","translations":{"en":{"biography":"<p>Example</p>"}}}', revision='missing')
        assert code == 200, result
        subprocess.run(['node', str(ROOT / 'tests/content-editor-routes-check.js')], cwd=ROOT,
                       env=dict(os.environ, REVIEW_URL=f'http://127.0.0.1:{site.port}', REVIEW_PASSWORD=site.password, REVIEW_PERSON=result['data']['person']['id']),
                       check=True, timeout=100)
    finally:
        site.close()
