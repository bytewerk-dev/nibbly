#!/usr/bin/env python3
"""Content references: authenticated catalog, inheritance, overrides and revision-safe persistence."""
import json, subprocess, tempfile
from support import Site, Client, write_json
with tempfile.TemporaryDirectory(prefix='nibbly-references-') as folder:
    site=Site(folder)
    (site.root/'includes/site-content-references.php').unlink(missing_ok=True) # Prove the module works without a site adapter.
    source={'page':'en_source','lang':'en','title':'Original title','siteId':'stable-source','image':'/assets/images/original.webp','imageAlt':'Original alt','categories':['Animals'],'catalogType':'Guide'}
    for key,extra in [('source',{}),('private',{'visibility':{'status':'private'}}),('hidden',{'hidden':True}),('draft',{'published':False})]:
        write_json(site.root/f'content/pages/en_{key}.json',dict(source,**dict(extra,siteId='stable-'+key)))
    write_json(site.root/'content/news/post.json',{'id':'post-id','lang':'en','title':'Published post','slug':'post','date':'2026-01-01','categories':['tips'],'image':'/assets/images/news.webp'})
    write_json(site.root/'content/news/draft.json',{'id':'draft-id','lang':'en','title':'Draft post','slug':'draft','hidden':True})
    ref={'type':'content-reference','target':'page:stable-source','categories':['page-category:Animals'],'kind':'page'}
    write_json(site.root/'content/pages/en_cards.json',{'page':'en_cards','lang':'en','title':'Cards','Cards':[{'reference':ref}]})
    for key,extra in [
        ('knowledge',{'structure':{'parent':None,'order':1}}),
        ('animals',{'structure':{'parent':'knowledge'}}),
        ('dogs',{'structure':{'parent':'animals','relatedParents':['other']}}),
        ('other',{'structure':{'parent':None,'order':2}})]:
        write_json(site.root/f'content/pages/en_{key}.json',{'page':'en_'+key,'lang':'en','siteId':key,'title':key,**extra})
    site.start()
    try:
        assert Client(site).api('list-content-references')[0] in (401,403)
        client=Client(site).login()
        code,result=client.api('list-content-references',lang='en')
        assert code==200,result
        items=result['data']['items'];ids=[i['id'] for i in items]
        areas={c['id']:c for c in result['data']['categories']}
        assert areas['section:animals']['parent']=='section:knowledge'
        assert areas['section:knowledge']['parent'] is None
        assert areas['section:knowledge']['taxonomy']=='section'
        assert areas['page-category:Animals']['taxonomy']=='page-category'
        assert areas['news-category:tips']['taxonomy']=='news-category'
        dog=next(i for i in items if i['id']=='page:dogs')
        assert set(dog['directSections'])=={'section:animals','section:other'}
        assert set(dog['categories'])=={'section:knowledge','section:animals','section:other'}

        assert 'page:stable-source' in ids and 'news:post-id' in ids
        assert not any(i in ids for i in ['page:stable-private','page:stable-hidden','page:stable-draft','news:draft-id'])
        assert next(i for i in items if i['id']=='page:stable-source')['image']['alt']=='Original alt'
        loaded=client.api('load',page='en_cards')[1];loaded['data']['Cards'][0]['reference']['titleOverride']='Card title';loaded['data']['Cards'][0]['reference']['directChildren']=True
        assert client.api('save',page='en_cards',revision=loaded['revision'],content=json.dumps(loaded['data']))[0]==200
        assert client.api('load',page='en_cards')[1]['data']['Cards'][0]['reference']['titleOverride']=='Card title'
        assert client.api('load',page='en_cards')[1]['data']['Cards'][0]['reference']['directChildren'] is True
        def resolve(value):
            code="define('SITE_LANG_DEFAULT','en');require 'includes/content-references.php';echo json_encode(nibblyResolveContentReference(json_decode($argv[1],true),'en'));"
            return json.loads(subprocess.check_output(['php','-r',code,json.dumps(value)],cwd=site.root,text=True))
        assert resolve(ref)['title']=='Original title'
        source['title']='Updated title';source['image']='/assets/images/updated.webp'
        write_json(site.root/'content/pages/en_renamed.json',source);(site.root/'content/pages/en_source.json').unlink()
        inherited=resolve(ref)
        assert inherited['title']=='Updated title' and inherited['image']['src'].endswith('updated.webp') and inherited['url']=='/renamed'
        custom=resolve(dict(ref,titleOverride='Custom',imageOverride={'src':'/assets/images/override.webp','alt':'Own alt'}))
        assert custom['title']=='Custom' and custom['image']['alt']=='Own alt'
        assert resolve(dict(ref,target='page:missing')) is None
        assert resolve(dict(ref,imageOverride={'src':'javascript:alert(1)'}))['image']==inherited['image']
        print('PASS: authenticated catalog, private/draft exclusion, page/news categories, save/load, renamed target, live inheritance and independent overrides.')
    finally: site.close()
