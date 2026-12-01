#!/usr/bin/env python3
"""Neutral site modules, references and native blocks share revision-safe storage."""
import json,tempfile,shutil
from support import Site,Client,write_json,ROOT
with tempfile.TemporaryDirectory(prefix='nibbly-site-modules-') as folder:
 site=Site(folder)
 shutil.copyfile(ROOT/'examples/site-modules/site-block-types.php',site.root/'includes/site-block-types.php')
 shutil.copytree(ROOT/'examples/site-modules/templates',site.root/'templates',dirs_exist_ok=True)
 module={'id':'download','type':'site-download','data':{'title':'Guide download','description':'<p>Neutral guide</p><script>window.moduleUnsafe=true</script>','cover':{'src':'/assets/images/placeholder-image.webp','alt':'Guide cover'},'download':{'text':'Read the guide','href':'/assets/documents/guide.pdf'}}}
 write_json(site.root/'content/pages/en_modules.json',{'page':'en_modules','lang':'en','path':'modules','title':'Modules','editorLayout':'native','sections':[module,{'id':'body','type':'text','content':'<p>Ordinary block</p>'}]})
 write_json(site.root/'content/pages/en_target.json',{'page':'en_target','lang':'en','title':'Live target','siteId':'target-id','image':'/assets/images/placeholder-image.webp'})
 site.start()
 try:
  admin=Client(site).login();other=Client(site).login('editor')
  first=admin.api('load',page='en_modules')[1];stale=other.api('load',page='en_modules')[1];data=first['data']
  data['sections'][0]['data']['title']='Updated download';data['sections'][0]['data']['cover']['alt']='Updated cover'
  data['sections'].reverse()
  status,result=admin.api('save',page='en_modules',revision=first['revision'],content=json.dumps(data),render_sections='1')
  assert status==200,result
  html=result['data']['sectionsHtml'];assert 'Updated download' in html and 'Updated cover' in html
  assert 'sections.1.data.title' in html and html.index('Ordinary block')<html.index('Updated download')
  assert html.count('class="editable-content-area')==1
  assert other.api('save',page='en_modules',revision=stale['revision'],content=json.dumps(stale['data']))[0]==409
  assert 'window.moduleUnsafe' not in Client(site).request('/modules')[2].decode()
  loaded=admin.api('load',page='en_modules')[1]
  loaded['data']['sections']=[{'type':'content-reference','reference':{'type':'content-reference','target':'page:target-id'}}]
  result=admin.api('save',page='en_modules',revision=loaded['revision'],content=json.dumps(loaded['data']),render_sections='1')[1]
  assert result['success'] and 'Live target' in result['data']['sectionsHtml'] and 'Updated download' not in result['data']['sectionsHtml']
  public=Client(site).request('/modules')[2].decode();assert 'Live target' in public and '/target' in public
  # Only explicitly registered fixed renderer names are executed.
  probe="require 'admin/config.php'; require 'includes/content-loader.php'; echo renderSection(['type'=>'site-../../admin/config']);"
  import subprocess
  assert subprocess.check_output(['php','-r',probe],cwd=site.root,text=True)==''
  form_probe="require 'admin/config.php'; require 'includes/content-loader.php'; echo renderSection(['type'=>'site-form','data'=>['formId'=>'contact']]);"
  assert 'contact' in subprocess.check_output(['php','-r',form_probe],cwd=site.root,text=True)
  print('PASS: form module, sanitized download, neutral module text/image edits, reordered field paths, remove/add, live reference rendering, revision conflict and renderer allowlist')
 finally:site.close()
