#!/usr/bin/env python3
"""Model refresh UI against controlled provider responses in a disposable install."""
import os,subprocess,tempfile,time
from support import Site,ROOT,write_json
with tempfile.TemporaryDirectory(prefix='nibbly-openrouter-ui-') as folder:
 site=Site(folder)
 write_json(site.root/'content/settings.json',{'modules':{'ai':True}})
 write_json(site.root/'content/ai-settings.json',{'provider':'openrouter','chatModel':'openai/selected-model','textModel':'openai/selected-text','imageModel':'image/selected'})
 write_json(site.root/'content/ai-secrets.json',{'providerCredentials':{'kie':{'apiKey':'fixture'}}})
 write_json(site.root/'content/ai-model-quirks.json',{
  'api.kie.ai|'+model:{'kieTools':{'status':status,'expires':int(time.time())+86400}}
  for model,status in [('kimi-k3','chat_only'),('gpt-6-2-sol','ready')]
 })
 os.environ['NIBBLY_AGENT_TEST_NET']='{}'
 site.start()
 try:
  subprocess.run(['node',str(ROOT/'tests/openrouter-models-browser-check.js')],cwd=ROOT,env=dict(os.environ,REVIEW_URL=f'http://127.0.0.1:{site.port}',REVIEW_PASSWORD=site.password),check=True,timeout=90)
 finally:site.close()
