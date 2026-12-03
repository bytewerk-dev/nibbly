#!/usr/bin/env python3
"""Neutral installation: hierarchy selection, search scope, pagination and parent picker."""
import os, subprocess, tempfile
from pathlib import Path
from support import Site, ROOT, write_json
with tempfile.TemporaryDirectory(prefix='nibbly-directory-browser-') as folder:
    site=Site(folder)
    write_json(site.root/'content/settings.json',{'modules':{'ai':False},'privacy':{'analyticsEnabled':False},'dashboard':{'itemsPerPage':10}})
    for key in ['guides','guides/alpha','guides/alpha/child','guides/beta','contact']:
        ident='en_'+key.replace('/','__')
        write_json(site.root/f'content/pages/{ident}.json',{'page':ident,'lang':'en','path':key,'title':key,'sections':[{'type':'text','content':'<p>Neutral content</p>'}]})
    site.start()
    try:
        env=dict(os.environ,REVIEW_URL=f'http://127.0.0.1:{site.port}',REVIEW_PASSWORD=site.password,REVIEW_SCREENSHOTS=str(ROOT/'local-only/core-port/screenshots'))
        subprocess.run(['node',str(ROOT/'tests/page-directory-browser-check.js')],cwd=ROOT,env=env,check=True,timeout=120)
    finally:site.close()
