#!/usr/bin/env python3
import os,subprocess,tempfile
from support import Site,ROOT,write_json
with tempfile.TemporaryDirectory(prefix='nibbly-categories-ui-') as folder:
 site=Site(folder)
 write_json(site.root/'content/news-categories.json',{'categories':[{'slug':'news','name':'News'},{'slug':'updates','name':'Updates'}]})
 site.start()
 try:
  subprocess.run(['node',str(ROOT/'tests/news-categories-ui-check.js')],cwd=ROOT,env=dict(os.environ,REVIEW_URL=f'http://127.0.0.1:{site.port}',REVIEW_PASSWORD=site.password),check=True,timeout=80)
 finally:site.close()
