#!/usr/bin/env python3
"""Edit portable modules and live references in both editors on a neutral installation."""
import os,shutil,subprocess,tempfile
from support import Site,ROOT,write_json
with tempfile.TemporaryDirectory(prefix='nibbly-modules-browser-') as folder:
 site=Site(folder)
 shutil.copyfile(ROOT/'examples/site-modules/site-block-types.php',site.root/'includes/site-block-types.php')
 shutil.copytree(ROOT/'examples/site-modules/templates',site.root/'templates',dirs_exist_ok=True)
 write_json(site.root/'content/pages/en_modules.json',{'page':'en_modules','lang':'en','path':'modules','title':'Modules','editorLayout':'native','sections':[
  {'id':'download','type':'site-download','data':{'enabled':True,'count':2,'title':'Guide download','description':'<p>Neutral guide</p>','cover':{'src':'/assets/images/placeholder-image.webp','alt':'Guide cover'},'download':{'text':'Read the guide','href':'/assets/documents/guide.pdf'}}},
  {'id':'reference','type':'content-reference','reference':{'type':'content-reference','target':'page:target-id'}}]})
 write_json(site.root/'content/pages/en_target.json',{'page':'en_target','lang':'en','title':'Live target','siteId':'target-id','image':'/assets/images/placeholder-image.webp'})
 site.start()
 try:
  env=dict(os.environ,REVIEW_URL=f'http://127.0.0.1:{site.port}',REVIEW_PASSWORD=site.password,REVIEW_ROOT=str(site.root),REVIEW_SCREENSHOTS=str(ROOT/'local-only/core-port/screenshots'))
  subprocess.run(['node',str(ROOT/'tests/site-modules-browser-check.js')],cwd=ROOT,env=env,check=True,timeout=150)
 finally:site.close()
