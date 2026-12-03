#!/usr/bin/env python3
import os,subprocess,tempfile,json,threading
from http.server import BaseHTTPRequestHandler,ThreadingHTTPServer
from support import Site,ROOT,write_json
class Provider(BaseHTTPRequestHandler):
 def log_message(self,*a):pass
 def do_POST(self):
  body=json.loads(self.rfile.read(int(self.headers['Content-Length'])))
  answer={'seo':{'title':'A useful search title','description':'A useful description of the topic.'},'notes':['Clarify the main heading.']}
  context=json.loads(body['messages'][-1]['content'].split('Page data:\n',1)[1])
  if 'fragments' in context:
   fs=[f for f in context['fragments'] if f['text']=='A useful topic.']
   answer={'changes':[{'id':f['id'],'after':'A clearer useful topic.','reason':'Clarity.'} for f in fs],'unresolved':['Choose an image.']}
  data=json.dumps({'choices':[{'message':{'content':json.dumps(answer)},'finish_reason':'stop'}],'usage':{'prompt_tokens':10,'completion_tokens':20}}).encode()
  self.send_response(200);self.send_header('Content-Type','application/json');self.send_header('Content-Length',str(len(data)));self.end_headers();self.wfile.write(data)
server=ThreadingHTTPServer(('127.0.0.1',0),Provider);threading.Thread(target=server.serve_forever,daemon=True).start()
try:
 with tempfile.TemporaryDirectory(prefix='nibbly-seo-bulk-ui-') as folder:
  site=Site(folder);write_json(site.root/'content/settings.json',{'modules':{'ai':True}})
  url=f'http://127.0.0.1:{server.server_port}'
  write_json(site.root/'content/ai-settings.json',{'enabled':True,'provider':'openai-compatible','allowLocalProvider':True,'baseUrl':url,'apiKey':'fixture-key-123','textModel':'seo-model','chatModel':'chat-model','providerCredentials':{'openai-compatible':{'baseUrl':url,'apiKey':'fixture-key-123'}},'features':{'seoTextGeneration':True}})
  for i in range(55):write_json(site.root/f'content/pages/en_bulk{i}.json',{'title':f'Bulk topic {i:02}','lang':'en','contentType':'topic','sections':[{'type':'text','content':'<p>A useful topic.</p>'}]})
  write_json(site.root/'content/news/fixture.json',{'id':'fixture','slug':'fixture','title':'Example news','date':'2026-01-01','lang':'en','content':'<p>Some news.</p>'})
  (site.root/'content/ai-agent/seo-jobs').mkdir(parents=True,exist_ok=True)
  write_json(site.root/'content/ai-agent/seo-jobs/seo_111111111111111111111111.json',{'id':'seo_111111111111111111111111','owner':'u_admin','created':'2026-01-01T00:00:00+00:00','updated':'2026-01-01T00:00:00+00:00','mode':'missing','fields':['title'],'rows':[{'key':f'en_bulk{i}','title':f'Saved topic {i:03}','url':f'/saved-{i}','kind':'pages','before':{},'proposal':{'title':'Suggested title'},'notes':[f'Editorial advice {i}'],'status':'save-error','error':'Old storage failure','selected':True} for i in range(193)]})
  site.start()
  try:subprocess.run(['node',str(ROOT/'tests/seo-bulk-browser-check.js')],cwd=ROOT,env=dict(os.environ,BULK_URL=f'http://127.0.0.1:{site.port}',BULK_PASSWORD=site.password),check=True,timeout=100)
  finally:site.close()
finally:server.shutdown();server.server_close()
