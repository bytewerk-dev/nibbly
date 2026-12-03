#!/usr/bin/env python3
import os,subprocess,tempfile
from support import Site,ROOT,write_json
with tempfile.TemporaryDirectory(prefix='nibbly-page-tools-ui-') as folder:
 site=Site(folder)
 write_json(site.root/'content/pages/en_home.json',{'page':'en_home','lang':'en','title':'Example page','sections':[{'id':'intro','type':'text','content':'<p>A typo here.</p>'}],'seo':{'robots':'noindex, nofollow'}})
 write_json(site.root/'content/news/test.json',{'id':'test','slug':'test','lang':'en','title':'News example','date':'2026-01-01','sections':[{'id':'text-1','type':'text','content':'<p>Some news.</p>'}]})
 write_json(site.root/'content/settings.json',{'modules':{'ai':True}})
 site.start()
 try:
  subprocess.run(['node',str(ROOT/'tests/page-tools-browser-check.js')],cwd=ROOT,env=dict(os.environ,REVIEW_URL=f'http://127.0.0.1:{site.port}',REVIEW_PASSWORD=site.password),check=True,timeout=100)
 finally:site.close()
