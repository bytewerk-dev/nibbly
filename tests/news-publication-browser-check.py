#!/usr/bin/env python3
"""Exercise news publication controls and writable visual post settings in an isolated site."""
import os
import subprocess
import tempfile
from datetime import datetime, timedelta
from zoneinfo import ZoneInfo
from support import Client, ROOT, Site, write_json

with tempfile.TemporaryDirectory(prefix='nibbly-news-publication-ui-') as folder:
    site = Site(folder)
    zone = 'Asia/Kathmandu'
    release = (datetime.now(ZoneInfo(zone)) + timedelta(days=3)).replace(hour=12, minute=34, second=0, microsecond=0)
    write_json(site.root/'content/settings.json', {'news': {'timezone': zone}, 'modules': {'ai': False}})
    write_json(site.root/'content/news-categories.json', {'categories': [{'slug': 'culture', 'name': 'Culture'}]})
    for slug, hidden, date in [('scheduled', False, release.date().isoformat()), ('draft', True, release.date().isoformat()), ('archive', False, '2000-01-01')]:
        write_json(site.root/f'content/news/{slug}.json', {
            'id': slug, 'slug': slug, 'title': slug.title(), 'lang': 'en', 'date': date,
            'hidden': hidden, 'publishTime': '12:34', 'author': 'Editorial', 'categories': ['culture'],
            'sections': [{'type': 'text', 'content': '<p>Original body</p>'}],
        })
    site.start()
    try:
        session = Client(site).login()
        subprocess.run(['node', str(ROOT/'tests/news-publication-browser-check.js')], cwd=ROOT, check=True, timeout=90,
                       env=dict(os.environ, REVIEW_URL=f'http://127.0.0.1:{site.port}',
                                REVIEW_SESSION=session.cookies['PHPSESSID'].value,
                                RELEASE_MS=str(int(release.timestamp()) * 1000)))
    finally:
        site.close()
