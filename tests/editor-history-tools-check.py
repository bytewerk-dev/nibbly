#!/usr/bin/env python3
"""Offline browser regression: shared history and manual SEO without AI."""
import os,subprocess,tempfile
from support import Site,ROOT,write_json
with tempfile.TemporaryDirectory(prefix='nibbly-history-tools-') as folder:
 site=Site(folder)
 write_json(site.root/'content/pages/en_home.json',{'page':'en_home','lang':'en','title':'Example page','sections':[{'id':'one','type':'text','content':'<p>First paragraph.</p>'},{'id':'two','type':'text','content':'<p>Second paragraph.</p>'}]})
 site.start()
 try:
  for enabled in (False,True):
   write_json(site.root/'content/settings.json',{'modules':{'ai':enabled}})
   subprocess.run(['node',str(ROOT/'tests/editor-history-tools-check.js')],cwd=ROOT,env=dict(os.environ,REVIEW_URL=f'http://127.0.0.1:{site.port}',REVIEW_PASSWORD=site.password,REVIEW_AI=str(enabled)),check=True,timeout=100)
 finally:site.close()
