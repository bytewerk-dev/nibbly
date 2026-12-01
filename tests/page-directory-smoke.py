#!/usr/bin/env python3
"""Disposable regression for rubric identity, creation, reassignment, moves and references."""
import json,tempfile,subprocess
from support import Site,Client,write_json
with tempfile.TemporaryDirectory(prefix='nibbly-directory-') as folder:
 site=Site(folder)
 types={'page':{'label':'Seite'},'expertise':{'label':'Fachinformation','defaults':{'sections':[{'id':'intro','type':'text','content':'<p>New expertise</p>'}]}},'legal-case':{'label':'Rechtsfall','defaults':{'metadata':{'court':'','categories':''},'legalSections':{'Sachverhalt':'<p></p>','Entscheidung':'<p></p>'},'sections':[{'id':'intro','type':'text','content':'<p>Custom case body</p>'}]}}}
 write_json(site.root/'content/content-types.json',types)
 for name,ctype in [('knowledge','page'),('expertise','expertise'),('cases','legal-case')]:
  write_json(site.root/f'content/pages/en_{name}.json',{'page':'en_'+name,'lang':'en','path':name,'title':name,'siteId':'id-'+name,'contentType':'page','structure':{'parent':None if name=='knowledge' else 'id-knowledge','childType':ctype}})
 write_json(site.root/'content/pages/en_knowledge__legacy.json',{'page':'en_knowledge__legacy','lang':'en','title':'Legacy child','sections':[]})
 site.start()
 try:
  admin=Client(site).login()
  legacy=admin.api('load',page='en_knowledge__legacy')[1]
  assert admin.api('save',page='en_knowledge__legacy',revision=legacy['revision'],content=json.dumps(legacy['data']))[0]==200
  assert admin.api('load',page='en_knowledge__legacy')[1]['data']['structure']['parent']=='id-knowledge'
  code,created=admin.api('create-page',lang='en',slug='expertise/new-entry',title='New expertise',parentId='id-expertise')
  assert code==200,created
  key=created['data']['page'];loaded=admin.api('load',page=key)[1];d=loaded['data'];identity=d['siteId']
  assert d['contentType']=='expertise' and d['structure']['parent']=='id-expertise' and not d.get('migration')
  assert Client(site).request('/expertise/new-entry')[0]==200
  # Structural reassignment keeps URL and identity, including additional membership.
  d['structure']['parent']='id-cases';d['structure']['relatedParents']=['id-expertise']
  assert admin.api('save',page=key,revision=loaded['revision'],content=json.dumps(d))[0]==200
  listing=admin.api('list-pages')[1]['data'];node=next(n for n in listing['directory'] if n['id']==identity)
  assert node['slug']=='expertise/new-entry' and node['parent']=='id-cases' and node['contentType']=='expertise'
  # Reject cycles with the native revision contract.
  parent=admin.api('load',page='en_knowledge')[1];parent['data']['structure']['parent']=identity
  assert not admin.api('save',page='en_knowledge',revision=parent['revision'],content=json.dumps(parent['data']))[1]['success']
  assert not admin.api('delete-page',page='en_cases')[1]['success']
  assert not admin.api('delete-page',page='en_expertise')[1]['success']
  # Duplicate identities must never alias the original card target.
  dup=admin.api('duplicate-page',source=key)[1];assert dup['success'],dup
  duplicated=admin.api('load',page=dup['data']['page'])[1]['data'];assert duplicated['siteId']!=identity
  # Rename JSON-backed page: stable identity, current link, real redirect.
  moved=admin.api('move-page',page=key,slug='cases/renamed',parentId='id-cases')[1];assert moved['success'],moved
  assert Client(site).request('/expertise/new-entry')[0]==301
  assert Client(site).request('/cases/renamed')[0]==200
  legal=admin.api('create-page',lang='en',slug='cases/new-case',title='New case',parentId='id-cases')[1];assert legal['success'],legal
  data=admin.api('load',page=legal['data']['page'])[1]['data'];assert data['contentType']=='legal-case' and 'court' in data['metadata']
  body=Client(site).request('/cases/new-case')[2].decode();assert 'Custom case body' in body
  print('PASS: typed defaults, reassignment, additional membership, cycle/delete guards, unique copies, stable moves and redirects.')
 finally:site.close()
