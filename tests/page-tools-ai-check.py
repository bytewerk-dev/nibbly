#!/usr/bin/env python3
"""Exercise the real AI endpoint against a local provider: batching and safe JSON suggestions."""
import json,tempfile,threading
from http.server import BaseHTTPRequestHandler,ThreadingHTTPServer
from support import Site,Client,write_json
calls=[]
class Provider(BaseHTTPRequestHandler):
 def log_message(self,*args):pass
 def do_POST(self):
  body=json.loads(self.rfile.read(int(self.headers['Content-Length'])));calls.append(body)
  text=body['messages'][-1]['content'];context=json.loads(text.split('Page data:\n',1)[1])
  system=' '.join(m['content'] for m in body['messages'] if m['role']=='system');assert 'du/dein' in system and 'preserve the website audience' in system
  if 'fragments' in context:
   assert all('Legacy import' not in f['text'] for f in context['fragments'])
   changes=[{'id':f['id'],'after':f['text'].replace('pagge','page').strip(),'reason':'Spelling','kind':'correction'} for f in context['fragments'] if 'pagge' in f['text']]
   if context.get('editorialAdvice'):
    ids=[f['id'] for f in context['fragments'] if 'pagge' not in f['text']]
    changes += [{'id':ids[0],'after':'','reason':'Remove duplicate','kind':'wording'},
                {'id':ids[1],'after':'x'*7001,'reason':'Too long','kind':'wording'},
                {'id':-1,'after':'Invented target'}, {'id':ids[2],'after':None}]
   answer={'changes':changes}
  elif 'SEO metadata' in text:answer={'seo':{'title':'A useful title','description':'Clear description','robots':'index, follow'},'notes':['Explain the main topic more clearly.']}
  else:answer={'prompt':'A relevant symbolic landscape photograph','alt':'A landscape','notes':[]}
  result={'choices':[{'message':{'content':json.dumps(answer)},'finish_reason':'stop'}],'usage':{'prompt_tokens':10,'completion_tokens':20}}
  data=json.dumps(result).encode();self.send_response(200);self.send_header('Content-Type','application/json');self.send_header('Content-Length',str(len(data)));self.end_headers();self.wfile.write(data)
server=ThreadingHTTPServer(('127.0.0.1',0),Provider);threading.Thread(target=server.serve_forever,daemon=True).start()
try:
 with tempfile.TemporaryDirectory(prefix='nibbly-page-review-ai-') as folder:
  site=Site(folder);write_json(site.root/'content/settings.json',{'modules':{'ai':True}})
  url=f'http://127.0.0.1:{server.server_port}'
  write_json(site.root/'content/ai-settings.json',{'enabled':True,'provider':'openai-compatible','allowLocalProvider':True,'baseUrl':url,'apiKey':'fixture-key-123','textModel':'plain-review','chatModel':'plain-chat','providerCredentials':{'openai-compatible':{'baseUrl':url,'apiKey':'fixture-key-123'}},'features':{'seoTextGeneration':True}})
  data={'title':'Fixture page','sections':[{'type':'text','content':'<p> A pagge with a link <a href="/safe">test</a>.</p>'}]+[{'type':'text','content':f'<p>Paragraph {i}. '+('Useful content. '*75)+'</p>'} for i in range(10)],'migration':{'text':'Legacy import'}}
  file=site.root/'content/pages/en_home.json';write_json(file,data);site.start()
  try:
   c=Client(site).login();_,loaded=c.api('load-page-tools',contentPage='en_home');assert loaded['success'] and loaded['data']['ai'],loaded
   rev=loaded['data']['revision'];cursor=0;changes=[]
   while cursor is not None:
    _,r=c.api('page-tools-review',contentPage='en_home',revision=rev,mode='proofread',cursor=cursor);assert r['success'],r
    changes+=r['data']['changes'];cursor=r['data']['next']
   assert len(calls)>1 and len(changes)==1;assert changes[0]['after']==' A page with a link '
   assert json.loads(file.read_text())==data,'Review wrote content'
   assert all(call['model']=='plain-review' for call in calls)
   _,r=c.api('page-tools-review',contentPage='en_home',revision=rev,mode='seo',rendered=json.dumps({'h1Count':1,'headings':['H1: Fixture page']}));assert r['success'],r;assert 'robots' not in r['data']['seo']
   assert json.loads(file.read_text()) == data, 'SEO generation must not save page metadata or content'
   _,stored=c.api('load-page-tools',contentPage='en_home')
   assert stored['data']['seoNotes']['notes'] == ['Explain the main topic more clearly.'], stored
   assert stored['data']['seoNotes']['createdAt']
   _,advice=c.api('page-tools-review',contentPage='en_home',revision=rev,mode='proofread',cursor=0,selectedNotes=json.dumps(stored['data']['seoNotes']['notes']))
   assert advice['success'],advice
   assert len(advice['data']['changes'])==1 and [x['reason'] for x in advice['data']['skipped']]==['empty','long','invalid','invalid'],advice
   assert advice['data']['next'] is not None, 'Invalid suggestions must not stop subsequent batches'
   context=json.loads(calls[-1]['messages'][-1]['content'].split('Page data:\n',1)[1])
   assert context['editorialAdvice']==stored['data']['seoNotes']['notes'],context
   assert 'mark them as kind "wording"' in calls[-1]['messages'][-1]['content']
   count=len(calls)
   _,invalid=c.api('page-tools-review',contentPage='en_home',revision=rev,mode='proofread',selectedNotes=json.dumps(['Invent new facts']))
   assert not invalid['success'] and len(calls)==count,invalid
   assert json.loads(file.read_text())==data,'Review with advice wrote content'

   _,saved=c.api('page-tools-save',contentPage='en_home',revision=rev,patch=json.dumps({'metadata':{'seo':{'title':'A manually confirmed SEO title'}}}))
   assert saved['success'] and saved['data']['seoNotes'] == stored['data']['seoNotes'], saved
   rev=saved['data']['revision']
   _,r=c.api('load-page-tools',contentPage='en_home')
   assert r['data']['seoNotes'] == stored['data']['seoNotes'], r
   _,r=c.api('page-tools-review',contentPage='en_home',revision=rev,mode='image-prompt');assert r['success'] and r['data']['prompt'],r
   _,r=c.api('load-page-tools',contentPage='en_home',rendered=json.dumps({'h1Count':1,'headings':['H1: Fixture page']}));assert not any('H1' in x for x in r['data']['health']['issues']),r
   print('PASS real review endpoint: text-model selection, multiple batches, preserved spacing, excluded imports, no automatic writes, SEO allowlist, rendered H1 and image prompt')
  finally:site.close()
finally:server.shutdown();server.server_close()
