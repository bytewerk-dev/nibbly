#!/usr/bin/env python3
import os, subprocess, tempfile
from support import Site, ROOT, write_json

with tempfile.TemporaryDirectory(prefix='nibbly-content-view-') as folder:
    site = Site(folder)
    write_json(site.root/'content/news/test.json', {
        'id':'test', 'slug':'test', 'lang':'en', 'title':'News example', 'date':'2026-01-01',
        'content':'<p>Some news.</p>', 'published':True,
    })
    write_json(site.root/'content/events.json', {'events':[{
        'id':'test-event', 'date':'2026-12-10', 'time':'12:00',
        'title':{'en':'Example event'}, 'description':{'en':'An event'},
        'location':{'en':'Vienna'}, 'admission':{'en':'Free'},
    }]})
    site.start()
    try:
        subprocess.run(['node',str(ROOT/'tests/dashboard-view-check.js')],cwd=ROOT,
            env=dict(os.environ,REVIEW_URL=f'http://127.0.0.1:{site.port}',REVIEW_PASSWORD=site.password),
            check=True,timeout=100)
    finally: site.close()
