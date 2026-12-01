#!/usr/bin/env python3
"""Model refresh UI against controlled provider responses in a disposable install."""
import os,subprocess,tempfile
from support import Site,ROOT,write_json
with tempfile.TemporaryDirectory(prefix='nibbly-openrouter-ui-') as folder:
 site=Site(folder)
 write_json(site.root/'content/settings.json',{'modules':{'ai':True}})
 write_json(site.root/'content/ai-settings.json',{'provider':'openrouter','chatModel':'openai/selected-model','textModel':'openai/selected-text','imageModel':'image/selected'})
 site.start()
 try:
  subprocess.run(['node',str(ROOT/'tests/openrouter-models-browser-check.js')],cwd=ROOT,env=dict(os.environ,REVIEW_URL=f'http://127.0.0.1:{site.port}',REVIEW_PASSWORD=site.password),check=True,timeout=90)
 finally:site.close()
