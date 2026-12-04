#!/usr/bin/env python3
"""Page tools: bounded text-only reviews, concurrency, metadata allowlist, backups and news."""
import json, tempfile, subprocess
from support import Site, Client, ROOT, write_json
with tempfile.TemporaryDirectory(prefix='nibbly-page-tools-') as folder:
 site=Site(folder)
 data={'page':'en_home','lang':'en','title':'Example title','structure':{'parent':None},'seo':{'robots':'noindex, nofollow'},
       'sections':[{'type':'text','content':'<h2>A heding</h2><p>An <strong>exampel</strong> with <a href="/preserve?x=1&amp;y=2" title="Keep">a link</a>.</p><pre>do not touch</pre>'},
                   {'type':'custom','data':{'text':{'custom_text_12':'A custom pagge.'}}}],
       'migration':{'text':'Old unused text'},'image':'','imageAlt':''}
 data['description']='A descriptive <b>page introduction</b>.'
 write_json(site.root/'content/pages/en_home.json',data)
 write_json(site.root/'content/news/imported-test.json',{'id':'test','slug':'test','lang':'en','title':'A news article','excerpt':'A long news excerpt. '*15,'date':'2026-01-01','content':'<p>A news story.</p>'})
 write_json(site.root/'content/settings.json',{'modules':{'ai':True}})
 site.start()
 try:
  client=Client(site).login()
  status,r=client.api('load-page-tools',contentPage='en_home');assert r['success'],r
  d=r['data'];assert d['segmentCount']==11,d
  assert d['metadata']['seo']['robots']=='noindex, nofollow'
  assert 'title' not in d['metadata']['seo']
  assert d['effectiveSeo']['title']=='Example title'
  assert d['effectiveSeo']['description']=='A descriptive page introduction.'
  assert d['effectiveSeo']['ogDescription']==d['effectiveSeo']['description']
  def save(revision,patch):return client.api('page-tools-save',contentPage='en_home',revision=revision,patch=json.dumps(patch))
  status,r=save(d['revision'],{'metadata':{'seo':{'title':'A better search title','description':'Äpfel und Öl. '*17},'title':'Injected page title','structure':{'parent':'bad'},'imageAlt':'Useful image text'}})
  assert r['success'],r
  updated=json.loads((site.root/'content/pages/en_home.json').read_text());assert updated['sections']==data['sections'] and updated['title']==data['title'] and updated['structure']==data['structure'];assert updated['seo']['robots']=='noindex, nofollow';assert updated['seo']['description']==('Äpfel und Öl. '*17).strip()
  status,stale=save(d['revision'],{'metadata':{'imageAlt':'Stale'}});assert status==409 and not stale['success'],stale
  revision=r['data']['revision']
  status,r=save(revision,{'changes':[{'id':2,'before':'An ','after':'The '},{'id':3,'before':'exampel','after':'example'}]})
  assert r['success'],r
  updated=json.loads((site.root/'content/pages/en_home.json').read_text())
  assert '<strong>example</strong>' in updated['sections'][0]['content'] and 'href="/preserve?x=1&amp;y=2" title="Keep"' in updated['sections'][0]['content'];assert '<pre>do not touch</pre>' in updated['sections'][0]['content']
  status,bad=save(r['data']['revision'],{'changes':[{'id':3,'before':'wrong','after':'bad'}]});assert not bad['success']
  _,news=client.api('load-page-tools',contentPage='news:test');assert news['success'],news
  assert news['data']['effectiveSeo']['description']==('A long news excerpt. '*15).strip()
  assert news['data']['effectiveSeo']['title']=='A news article'
  assert not news['data']['metadata']['seo']
  _,r=client.api('page-tools-save',contentPage='news:test',revision=news['data']['revision'],patch=json.dumps({'metadata':{'photoCredit':'Author','imageAlt':'Description'}}));assert r['success'],r
  assert list((site.root/'backups').glob('news__test_*.json'))
  assert not json.loads((site.root/'content/news/imported-test.json').read_text()).get('seo'), 'Reading automatic values must not pin them as overrides'
  _,_,backup_body=client.request('/admin/api.php?action=list-news-backups&id=test');backups=json.loads(backup_body);assert backups['success'] and backups['data'],backups
  # Imported posts can have a storage filename different from the editorial ID.
  _, loaded = client.api('load-page-tools', contentPage='news:test', withNewsSettings='1')
  article = loaded['data']
  key = article['newsSettings']['recordKey']
  assert key == 'imported-test'
  def save_settings(value, revision):
   return client.api('save-news', post=json.dumps({'id': key}), revision=revision,
                     settingsPatch=json.dumps({'news': value}))
  _, invalid = save_settings({'publishTime': '25:01'}, article['revision'])
  assert not invalid['success']
  status, result = save_settings({'publishTime': '10:24'}, article['revision'])
  assert status == 200 and result['success'], result
  saved = json.loads((site.root/'content/news/imported-test.json').read_text())
  assert saved['id'] == 'test' and saved['publishTime'] == '10:24'
  assert saved['content'] == '<p>A news story.</p>' and saved['photoCredit'] == 'Author'
  status, stale = save_settings({'publishTime': '11:25'}, article['revision'])
  assert status == 409 and not stale['success']
  _, planned = save_settings({'date': '2099-01-07', 'slug': 'scheduled-article'}, result['data']['revision'])
  assert planned['success'] and planned['data']['publishTime'] == '10:24', planned
  assert not (site.root/'content/news/imported-test.json').exists()
  assert Client(site).request(planned['data']['url'])[0] == 404
  editor=Client(site).login('editor');_,r=editor.api('load-page-tools',contentPage='en_home');assert r['success'];assert not r['data']['canGenerateImage']
  _,r=editor.api('page-tools-save',contentPage='en_home',revision=r['data']['revision'],patch=json.dumps({'metadata':{'imageAlt':'Editor alt'}}));assert r['success'],r
  status,_,_=client.request('/admin/api.php',{'action':'page-tools-save','contentPage':'en_home','revision':r['data']['revision'],'patch':'{}','csrf_token':'bad'});assert status==403
  _,r=client.api('load-page-tools',contentPage='../config');assert not r['success']
  print('PASS metadata merges, preserved structure/robots, text-only review, HTML attributes, stale revision, news backup, editor permissions and CSRF')
 finally:site.close()
# Long, Unicode HTML fragments preserve every character and reject injected markup as markup.
code=r'''require 'includes/content-loader.php';require 'includes/page-tools.php';
$d=['content'=>'<p>'.str_repeat('Äpfel &amp; Birnen ',1000).'</p>'];$s=nibblyPageToolsSegments($d);$joined=implode('',array_column($s,'text'));if($joined!==str_repeat('Äpfel & Birnen ',1000))throw new Exception('lost text');
$changes=array_map(fn($x)=>['id'=>$x['id'],'before'=>$x['text'],'after'=>str_replace('Birnen','Orangen',$x['text'])],$s);$out=nibblyPageToolsApplyReview($d,$changes);if(str_contains($out['content'],'Birnen')||substr_count($out['content'],'Orangen')!==1000)throw new Exception('split replacement');
$x=nibblyPageToolsApplyReview(['content'=>'<p>A &amp; B</p>'],[['id'=>0,'before'=>'A & B','after'=>'C & D <img src=x onerror=alert(1)>']]);if(str_contains($x['content'],'<img'))throw new Exception('injection');echo 'PASS long Unicode segments and escaped text-node replacements';'''
subprocess.run(['php','-r',code],cwd=ROOT,check=True)
