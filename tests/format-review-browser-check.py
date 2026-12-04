#!/usr/bin/env python3
"""Formatting review against a disposable site; no AI calls or live content changes."""
import os, subprocess, tempfile
from support import Site, ROOT, write_json
with tempfile.TemporaryDirectory(prefix='nibbly-format-review-') as folder:
    site = Site(folder)
    write_json(site.root/'content/pages/en_home.json', {'page':'en_home','lang':'en','title':'Formatting fixture','sections':[
        {'id':'intro','type':'text','content':'<p class="MsoNormal"><span style="font-size:22px;color:red;font-weight:bold">Imported text</span> <a href="/en/services/test">Link</a></p>'},
        {'id':'second','type':'text','content':'<div style="font-size:18px">Second paragraph</div><div>Third paragraph</div>'}]})
    write_json(site.root/'content/news/format-test.json', {'id':'format-test','slug':'format-test','lang':'en','title':'Formatting news','date':'2026-01-01','sections':[{'id':'news-text','type':'text','content':'<p style="color:red">News text</p>'}]})
    site.start()
    try:
        subprocess.run(['node',str(ROOT/'tests/format-review-browser-check.js')],cwd=ROOT,env=dict(os.environ,REVIEW_URL=f'http://127.0.0.1:{site.port}',REVIEW_PASSWORD=site.password),check=True,timeout=140)
    finally: site.close()
