#!/usr/bin/env python3
"""Exercise bulk SEO with a local provider: review, recovery, conflicts and per-file backups."""
import json,tempfile,threading,hashlib,subprocess,time
from http.server import BaseHTTPRequestHandler,ThreadingHTTPServer
from support import Site,Client,ROOT,write_json
calls=[];fail_titles={'Topic 04'};active=0;peak=0;activity_lock=threading.Lock()
class Provider(BaseHTTPRequestHandler):
 def log_message(self,*a):pass
 def do_POST(self):
  global active,peak
  with activity_lock: active+=1;peak=max(peak,active)
  time.sleep(.15)
  body=json.loads(self.rfile.read(int(self.headers['Content-Length'])));calls.append(body)
  context=json.loads(body['messages'][-1]['content'].split('Page data:\n',1)[1])
  answer={'seo':{k:('New '+k+' '+context['title']) for k in ['title','description','ogTitle','ogDescription','answerSummary']},'notes':['Check readability.']}
  if 'fragments' in context:
   fs=[f for f in context['fragments'] if f['text']=='Content to preserve.']
   answer={'changes':[{'id':f['id'],'after':'Clearer content to preserve.','reason':'Improve clarity.'} for f in fs],'unresolved':['Image selection needs an editor.']}
  if context['title'] in fail_titles:answer={}
  if 'seo' in answer:answer['seo']['robots']='index, follow'
  payload=json.dumps({'choices':[{'message':{'content':json.dumps(answer)},'finish_reason':'stop'}],'usage':{'prompt_tokens':10,'completion_tokens':20}}).encode()
  self.send_response(200);self.send_header('Content-Type','application/json');self.send_header('Content-Length',str(len(payload)));self.end_headers();self.wfile.write(payload)
  with activity_lock: active-=1
server=ThreadingHTTPServer(('127.0.0.1',0),Provider);threading.Thread(target=server.serve_forever,daemon=True).start()
try:
 with tempfile.TemporaryDirectory(prefix='nibbly-seo-bulk-') as folder:
  site=Site(folder)
  # Older installed sites have neither the bootstrap wrapper nor its include.
  bootstrap=site.root/'admin/api/bootstrap.php';source=bootstrap.read_text();source=source.replace("require_once NIBBLY_ADMIN_DIR . '/../includes/page-history.php';",'');start=source.index('function dashboardPageHistory():');end=source.index('function validateImageFilename',start);bootstrap.write_text(source[:start]+source[end:])
  write_json(site.root/'content/settings.json',{'modules':{'ai':True}})
  url=f'http://127.0.0.1:{server.server_port}'
  write_json(site.root/'content/ai-settings.json',{'enabled':True,'provider':'openai-compatible','allowLocalProvider':True,'baseUrl':url,'apiKey':'fixture-key-123','textModel':'seo-model','chatModel':'chat-model','providerCredentials':{'openai-compatible':{'baseUrl':url,'apiKey':'fixture-key-123'}},'features':{'seoTextGeneration':True}})
  paths={};original={}
  for i in range(55):
   key=f'en_bulk{i}';p=site.root/f'content/pages/{key}.json';paths[key]=p
   write_json(p,{'title':f'Topic {i:02}','lang':'en','contentType':'topic','metadata':{},'emptyList':[],'nested':{'object':{},'list':[]},'visibility':{'status':'public'},'seo':{'title':'Existing title' if i==0 else '', 'description':'Existing description' if i==0 else '', 'robots':'noindex, nofollow','canonical':'https://example.test/keep'},'sections':[{'type':'text','content':'<h2>Topic</h2><p>Content to preserve.</p>'}]});original[key]=p.read_bytes()
  paths['news:fixture']=site.root/'content/news/imported-fixture.json';write_json(paths['news:fixture'],{'id':'fixture','title':'A news article','date':'2026-01-01','lang':'en','hidden':True,'content':'<p>News.</p>','seo':{'robots':'noindex'}});original['news:fixture']=paths['news:fixture'].read_bytes()
  site.start()
  try:
   c=Client(site).login()
   def ok(action,**args):
    status,r=c.api(action,**args);assert r['success'],(action,status,r);return r['data']
   catalog=ok('load-seo-bulk-catalog');assert len([x for x in catalog if x['type']=='topic'])==55
   assert next(x for x in catalog if x['key']=='news:fixture')['status']=='draft'
   keys=['en_bulk0','en_bulk1','news:fixture','en_bulk2','en_bulk3'];job=ok('seo-bulk-create',keys=json.dumps(keys),fields=json.dumps(['title','description']),mode='missing');jid=job['id']
   progress={row['key']:row['seoPlanned'] for row in ok('load-seo-bulk-catalog')}
   assert progress['en_bulk0']['missing']==['title','description'],progress['en_bulk0']
   assert not progress['en_bulk54']
   other=Client(site).login('editor')
   other_catalog=other.api('load-seo-bulk-catalog')[1]
   assert other_catalog['success'] and not any(row['seoPlanned'] for row in other_catalog['data']), 'Progress leaked between users'
   for i in range(5):job=ok('seo-bulk-step',id=jid,index=i)
   assert len(calls)==4 and all(x['model']=='seo-model' for x in calls),(len(calls),[x['model'] for x in calls],job)
   assert all(paths[k].read_bytes()==original[k] for k in keys),'Generation wrote content'
   assert job['rows'][0]['status']=='skipped';assert not list((site.root/'backups').glob('en_bulk*.json'))
   # Concurrent editor change must survive.
   changed=json.loads(paths['en_bulk2'].read_text());changed['title']='Other editor';write_json(paths['en_bulk2'],changed)
   job=ok('seo-bulk-select',id=jid,selected=json.dumps([1,2,3]))
   for i in range(5):job=ok('seo-bulk-apply',id=jid,index=i)
   assert [r['status'] for r in job['rows']]==['skipped','applied','applied','conflict','ready'],job
   for i,k in [(1,'en_bulk1'),(2,'news:fixture')]:
    backup=site.root/'backups'/job['rows'][i]['backup'];assert backup.read_bytes()==original[k]
    result=json.loads(paths[k].read_text());before=json.loads(original[k]);assert result['seo']['robots']==before['seo']['robots'];result.pop('lastModified');result['seo']=before['seo'];assert result==before
   count=len(list((site.root/'backups').glob('*.json')));ok('seo-bulk-apply',id=jid,index=1);assert len(list((site.root/'backups').glob('*.json')))==count,'Replay made another backup'
   assert paths['en_bulk3'].read_bytes()==original['en_bulk3'];assert json.loads(paths['en_bulk2'].read_text())['title']=='Other editor'
   # Simulate crash after atomic content write, before acknowledgement.
   jobfile=site.root/f'content/ai-agent/seo-jobs/{jid}.json';saved=json.loads(jobfile.read_text());saved['rows'][1]['status']='applying';write_json(jobfile,saved)
   job=ok('seo-bulk-apply',id=jid,index=1);assert job['rows'][1]['status']=='applied';assert len(list((site.root/'backups').glob('*.json')))==count
   # Job ownership, CSRF, traversal and field allowlist.
   editor=Client(site).login('editor');_,r=editor.api('load-seo-bulk-job',id=jid);assert not r['success']
   _,r=c.api('load-seo-bulk-job',id='../config');assert not r['success']
   _,r=c.api('seo-bulk-create',keys=json.dumps(['en_bulk0']),fields=json.dumps(['robots']),mode='rewrite');assert not r['success']
   status,_,_=c.request('/admin/api.php',{'action':'seo-bulk-apply','id':jid,'index':4,'csrf_token':'bad'});assert status==403
   # Overwrite mode proposes existing fields; backup failure prevents saving.
   job2=ok('seo-bulk-create',keys=json.dumps(['en_bulk0']),fields='["title"]',mode='rewrite');job2=ok('seo-bulk-step',id=job2['id'],index=0);assert job2['rows'][0]['status']=='ready'
   backupdir=site.root/'backups';backupdir.rename(site.root/'backups-held');backupdir.write_text('blocked')
   failed=ok('seo-bulk-apply',id=job2['id'],index=0);assert failed['rows'][0]['status']=='save-error';assert paths['en_bulk0'].read_bytes()==original['en_bulk0']
   backupdir.unlink();(site.root/'backups-held').rename(backupdir);job2=ok('seo-bulk-apply',id=job2['id'],index=0);assert job2['rows'][0]['status']=='applied'
   # Explicit retry for interrupted provider calls, resume after reload.
   saved=json.loads(jobfile.read_text());saved['rows'][4]['status']='running';write_json(jobfile,saved)
   job=ok('load-seo-bulk-job',id=jid);assert job['rows'][4]['status']=='running'
   job=ok('seo-bulk-retry',id=jid);assert job['rows'][4]['status']=='pending';job=ok('seo-bulk-step',id=jid,index=4);assert job['rows'][4]['status']=='ready'
   errorjob=ok('seo-bulk-create',keys='["en_bulk4","en_bulk5"]',fields='["title"]',mode='missing')
   errorjob=ok('seo-bulk-step',id=errorjob['id'],index=0);assert errorjob['rows'][0]['status']=='error'
   errorjob=ok('seo-bulk-step',id=errorjob['id'],index=1);assert errorjob['rows'][1]['status']=='ready'
   fail_titles.clear();errorjob=ok('seo-bulk-retry',id=errorjob['id']);errorjob=ok('seo-bulk-step',id=errorjob['id'],index=0);assert errorjob['rows'][0]['status']=='ready'
   # Hard cap, actual parallel provider calls, and no content writes during generation.
   _,r=c.api('seo-bulk-create',keys=json.dumps([f'en_bulk{i}' for i in range(51)]),fields='["title"]',mode='rewrite');assert not r['success']
   batch=ok('seo-bulk-create',keys=json.dumps([f'en_bulk{i}' for i in range(10,20)]),fields='["title"]',mode='rewrite')
   batch=ok('seo-bulk-batch',id=batch['id'],indexes=json.dumps(list(range(10))))
   assert all(r['status']=='ready' for r in batch['rows']),batch
   assert peak>=2,('Provider calls were sequential',peak)
   assert all(paths[f'en_bulk{i}'].read_bytes()==original[f'en_bulk{i}'] for i in range(10,20))
   _,r=c.api('seo-bulk-batch',id=batch['id'],indexes=json.dumps(list(range(11))));assert not r['success']
   # Content job uses current revisions, keeps notes, supports per-fragment selection.
   content=ok('seo-bulk-content',id=batch['id'],indexes='[0,1]');assert content['task']=='content'
   content=ok('seo-bulk-batch',id=content['id'],indexes='[0,1]')
   assert all(r['status']=='ready' and r['changes'] and r['unresolved'] for r in content['rows']),content
   assert paths['en_bulk10'].read_bytes()==original['en_bulk10']
   content=ok('seo-bulk-select',id=content['id'],selected='[0,1]',changes=json.dumps({'0':[], '1':[content['rows'][1]['changes'][0]['id']]}))
   assert not content['rows'][0]['selected'] and content['rows'][1]['selected']
   content=ok('seo-bulk-apply',id=content['id'],index=0);assert paths['en_bulk10'].read_bytes()==original['en_bulk10']
   content=ok('seo-bulk-apply',id=content['id'],index=1);assert content['rows'][1]['status']=='applied',content
   result=json.loads(paths['en_bulk11'].read_text());before=json.loads(original['en_bulk11'])
   assert result['sections'][0]['content']=='<h2>Topic</h2><p>Clearer content to preserve.</p>'
   result.pop('lastModified');result['sections']=before['sections'];assert result==before,'Unrelated JSON changed'
   assert (site.root/'backups'/content['rows'][1]['backup']).read_bytes()==original['en_bulk11']
   # A failed parallel row does not discard successful siblings.
   fail_titles.add('Topic 30')
   mixed=ok('seo-bulk-create',keys='["en_bulk30","en_bulk31"]',fields='["title"]',mode='rewrite')
   mixed=ok('seo-bulk-batch',id=mixed['id'],indexes='[0,1]');assert [r['status'] for r in mixed['rows']]==['error','ready']
   fail_titles.clear()
   # The same API works on hosting without subprocess support, one row at a time.
   fallback=ok('seo-bulk-create',keys='["en_bulk40","en_bulk41"]',fields='["title"]',mode='rewrite')
   site.start(ini={'disable_functions':'proc_open'});c=Client(site).login()
   fallback=ok('seo-bulk-batch',id=fallback['id'],indexes='[0,1]')
   assert fallback['parallelism']==1 and [r['status'] for r in fallback['rows']]==['ready','pending'],fallback
   print('PASS content preview, selection, exact backups, JSON shapes, 50-entry cap and concurrent calls:',peak)
   print('PASS bulk SEO: catalog >50, text model, missing/rewrite, preview, exact backups page/news, selection, conflicts, replay/recovery, backup failure, permissions, CSRF and resume')
  finally:site.close()
finally:server.shutdown();server.server_close()
# Both chat surfaces produce a link only and validate selections.
code="""require 'includes/content-loader.php';require 'includes/ai/dashboard-actions.php';$c=nibblyDashboardActionFromCall('prepare_bulk_seo',['kind'=>'news','mode'=>'missing'],true,true);if($c['type']!=='link'||!str_contains($c['url'],'seoKind=news'))throw new Exception('card');if(nibblyDashboardActionFromCall('prepare_bulk_seo',['kind'=>'bad'],true,true)!==null)throw new Exception('validation');require 'includes/ai/agent/tools.php';$r=[];$x=nibblyAgentToolBulkSeo('prepare_bulk_seo',['kind'=>'pages','contentType'=>'topic'],$r,[]);if(count($r['links'])!==1||!str_contains($x['url'],'seoType=topic'))throw new Exception('agent link');echo 'PASS both chat entry points';"""
subprocess.run(['php','-r',code],cwd=ROOT,check=True)
