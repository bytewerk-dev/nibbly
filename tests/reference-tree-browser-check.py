#!/usr/bin/env python3
"""Exercise the shared content-reference tree and filters in both editors."""
import os,subprocess,tempfile
from support import Site,ROOT,write_json
with tempfile.TemporaryDirectory(prefix='nibbly-reference-tree-') as folder:
    site=Site(folder)
    for key,parent in [('knowledge',None),('animals','knowledge'),('dogs','animals'),('guide','knowledge'),('other',None),('related','other')]:
        write_json(site.root/f'content/pages/en_{key}.json',{'page':'en_'+key,'lang':'en','path':key,'siteId':key,'title':key.title(),
          'structure':{'parent':parent,'relatedParents':['knowledge'] if key=='related' else []},'sections':[]})
    write_json(site.root/'content/pages/en_cards.json',{'page':'en_cards','lang':'en','path':'cards','title':'Cards','sections':[
        {'id':'reference','type':'content-reference','reference':{'type':'content-reference','kind':'page','categories':['section:knowledge'],'target':'page:dogs','titleOverride':'Custom dog title'}}]})
    write_json(site.root/'content/news-categories.json',{'categories':[{'slug':'updates','name':'Updates'}]})
    write_json(site.root/'content/news/post.json',{'id':'post','lang':'en','slug':'post','title':'News item','date':'2026-01-01','categories':['updates']})
    site.start()
    try:
        subprocess.run(['node',str(ROOT/'tests/reference-tree-browser-check.js')],cwd=ROOT,
            env=dict(os.environ,REVIEW_URL=f'http://127.0.0.1:{site.port}',REVIEW_PASSWORD=site.password,REVIEW_ROOT=str(site.root)),check=True,timeout=150)
    finally:site.close()
