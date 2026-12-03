#!/usr/bin/env python3
"""Independent image-column preferences and real list rendering, disposable site only."""
import os,subprocess,tempfile,json
from support import Site,ROOT,write_json,Client
with tempfile.TemporaryDirectory(prefix='nibbly-list-images-') as folder:
 site=Site(folder)
 image='/assets/images/placeholder-image.webp'
 write_json(site.root/'content/pages/en_image.json',{'page':'en_image','title':'Image page','image':image,'sections':[]})
 write_json(site.root/'content/news/2026-11-01-image.json',{'date':'2026-11-01','slug':'image','title':'Image news','lang':'en','image':image,'content':'<p>Text</p>'})
 write_json(site.root/'content/events.json',{'events':[{'id':'event_image','title':{'en':'Image event'},'date':'2027-01-01','image':image}]})
 write_json(site.root/'content/people.json',{'people':[{'id':'person_image','name':'Image person','slug':'image-person','status':'published','photo':image,'order':0,'groups':[],'translations':{'en':{'role':'Example'}}}]})
 site.start()
 try:
  client=Client(site).login()
  revision=json.loads(client.request('/admin/api.php?action=load-settings')[2])['revision']
  code,res=client.api('save-settings',revision=revision,settings=json.dumps({'dashboard':{'thumbnails':{'pages':False,'news':True,'events':'false','unknown':False}}}))
  assert code==200,res
  flags=json.loads((site.root/'content/settings.json').read_text())['dashboard']['thumbnails']
  assert flags=={'pages':False,'news':True},flags
  revision=json.loads(client.request('/admin/api.php?action=load-settings')[2])['revision']
  client.api('save-settings',revision=revision,settings=json.dumps({'dashboard':{'thumbnails':{'pages':True}}}))
  flags=json.loads((site.root/'content/settings.json').read_text())['dashboard']['thumbnails']
  assert flags=={'pages':True,'news':True},flags
  subprocess.run(['node',str(ROOT/'tests/list-thumbnails-browser-check.js')],cwd=ROOT,env=dict(os.environ,REVIEW_URL=f'http://127.0.0.1:{site.port}',REVIEW_PASSWORD=site.password),check=True,timeout=120)
 finally:site.close()
