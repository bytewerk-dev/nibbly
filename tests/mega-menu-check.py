#!/usr/bin/env python3
"""Opt-in mega menus: managed data, projection, identity, validation, and browser editing."""
import json
import os
import subprocess
import sys
import tempfile
from copy import deepcopy
from pathlib import Path
from support import Client, ROOT, Site, write_json

def item(uid, target, label='', kind='page', **fields):
    return dict(uid=uid, type=kind, target=target, label=label, hidden=False, **fields)

def fixture(site):
    root = site.root
    (root/'includes/nav-config.php').write_text("""<?php
$SITE_LANGUAGES=['en'=>'English','de'=>'Deutsch']; $NAV_ITEMS=[]; $PAGE_MAPPING=[];
""")
    (root/'includes/site-menus.php').write_text("""<?php
nibblyRegisterMegaMenu('primary', [
    'label'=>['en'=>'Main menu','de'=>'Hauptmenü'], 'maxColumns'=>3,
    'fallback'=>static fn($lang)=>json_decode(file_get_contents(__DIR__.'/sample-'.$lang.'.json'),true)
]);
""")
    if '--visual' in sys.argv:
        # Opt the disposable site into the public toolbar entry point.
        header=root/'includes/header.php'
        header.write_text(header.read_text().replace('</header>',
            """</header><?php echo nibblyMegaEditorButton('primary', $basePath, $currentLang); ?>""", 1))
        adapter=root/'includes/site-menus.php'
        adapter.write_text(adapter.read_text().replace("'maxColumns'=>3,", "'maxColumns'=>3, 'preview'=>'sampleMenu',")+'''
function sampleMenu(array $areas, string $lang): string {
    $out = '</head><body data-nb-stage><nav>';
    foreach ($areas as $area) {
        $out .= '<div data-nb-area="' . $area['uid'] . '"><button>' . htmlspecialchars($area['label']) . '</button><div data-nb-dropdown>';
        foreach ($area['panels'] as $panel) {
            foreach ($panel as $group) {
                $out .= '<div data-nb-group="' . $group['uid'] . '">';
                foreach ($group['links'] as $item) {
                    $out .= '<a href="' . htmlspecialchars($item['href']) . '" data-nb-link="' . $item['uid'] . '">' . htmlspecialchars($item['label']) . '</a>';
                }
                $out .= '</div>';
            }
        }
        $out .= '</div></div>';
    }
    return $out . '</nav></body></html>';
}
''')
    write_json(root/'content/news-categories.json',{'categories':[{'slug':'updates','name':'Updates'}]})
    for lang in ['en','de','es']:
        for slug, title in [('sample','Sample'),('details','Details'),('info','Information'),('more','More')]:
            key = lang + '_' + slug
            write_json(root/f'content/pages/{key}.json',dict(page=key,title=title,lang=lang,sections=[]))
        group = item('general','','General','none',links=[
            item('info',lang+'_info',desc='Overview'), item('details',lang+'_details','Details',desc=''),
        ])
        other = item('more','','','none',links=[item('one','https://example.org','Site','link',desc='')])
        doc = dict(version=1,areas=[
            item('sample',lang+'_sample','Sample',panels=[dict(uid='left',groups=['general']),dict(uid='right',groups=['more'])]),
            item('second',lang+'_more','More',panels=[dict(uid='single',groups=['general'])]),
            item('archive','','News','archive',panels=[])],groups=[group,other])
        write_json(root/f'includes/sample-{lang}.json',doc)

def run(site):
    root=site.root
    admin=Client(site).login()
    assert Client(site).login('editor').request('/admin/api.php?action=load-menus-footer')[0]==403
    def load():
        status,_,body=admin.request('/admin/api.php?action=load-menus-footer')
        assert status==200,body[:200]
        return json.loads(body)['data']
    def write(doc,rev=None,preview=False):
        payload={'megaMenus':{'primary':{'en':doc}},'previewMega':preview}
        return admin.api('save-menus-footer',payload=json.dumps(payload),
                         revisions=json.dumps(load()['revisions'] if rev is None else rev))
    def public():
        raw=subprocess.check_output(['php','-r',"""require 'includes/menu-helpers.php';
echo json_encode(nibblyMegaMenu('primary','en','/'));"""],cwd=root)
        return json.loads(raw)
    registry=root/'content/menus.json'
    baseline=json.loads(registry.read_text()) if registry.exists() else None
    original=public()
    state=load()
    first=state['mega']['definitions'][0]['languages']['en']
    doc=first['data']
    assert not first['managed'] and original[0]['panels'][0][0]['links'][0]['label']=='Information'
    doc['groups'][0]['links'][0].update(label='Read',desc='Summary')
    status,res=write(doc,preview=True)
    assert status==200 and res['data']['preview']['primary']['en'][0]['panels'][0][0]['links'][0]['label']=='Read', res.get('message')
    assert public()==original
    assert (json.loads(registry.read_text()) if registry.exists() else None)==baseline
    assert write(doc,{})[0]==428
    for case in ['depth','duplicate','missing','cross','url','orphan','version','invalid']:
        bad=deepcopy(doc)
        if case=='depth':bad['areas'][0]['panels'] += [dict(uid=u,groups=[]) for u in ['third','fourth']]
        if case=='duplicate':bad['groups'][0]['uid']='left'
        if case=='missing':bad['areas'][0]['panels'][0]['groups']=['unknown']
        if case=='cross':bad['groups'][0]['links'][0]['target']='de_details'
        if case=='url':bad['groups'][1]['links'][0]['target']='javascript:alert(1)'
        if case=='orphan':bad['areas'][0]['panels'][1]['groups']=[]
        if case=='version':bad['version']=3
        if case=='invalid':bad['areas'][0]['panels'][0]['groups']=[{'uid':'bad'}]
        assert write(bad)[0]==422,case
    assert public()==original
    print('PASS preview, permissions, no implicit adoption, invalid edits',flush=True)
    assert write(doc)[0]==200
    assert write(doc,state['revisions'])[0]==409
    assert public()[1]['panels'][0][0]['links'][0]['desc']=='Summary'
    assert list(json.loads(registry.read_text())['megaMenus']['primary'])==['en']
    for src,dst in [('info','guide'),('guide','details/guide')]:
        status,result=admin.api('move-page',page='en_'+src,slug=dst)
        assert status==200 and result['success'], result.get('message')
        assert public()[0]['panels'][0][0]['links'][0]['href']=='/'+dst
    write_json(root/'content/pages/en_info.json',dict(page='en_info',siteId='different',title='Another page',lang='en'))
    assert public()[0]['panels'][0][0]['links'][0]['href']=='/details/guide'
    moved=root/'content/pages/en_details__guide.json'
    data=json.loads(moved.read_text())
    for change in [dict(visibility={'status':'private'}),dict(published=False),dict(hidden=True)]:
        write_json(moved,{**data,**change})
        assert [x['label'] for x in public()[0]['panels'][0][0]['links']]==['Details']
    write_json(moved,data)
    write_json(root/'content/pages/en_clone.json',data)
    assert write(doc)[0]==422
    (root/'content/pages/en_clone.json').unlink()
    assert write(None)[0]==200
    assert public()[0]['panels'][0][0]['links'][0]['label']=='Information'
    assert 'megaMenus' not in json.loads(registry.read_text())
    assert list((root/'backups').glob('menus-registry_*.json'))
    print('PASS revision conflict, shared group, two moves, reused slug, privacy, ambiguous IDs and reset',flush=True)

if __name__=='__main__':
    with tempfile.TemporaryDirectory(prefix='nibbly-menu-') as tmp:
        site=Site(tmp)
        fixture(site)
        site.start()
        try:
            if '--browser' in sys.argv:
                env=dict(os.environ, REVIEW_URL=f'http://127.0.0.1:{site.port}',REVIEW_PASSWORD=site.password)
                subprocess.run(['node',str(ROOT/'tests/mega-menu-check.js')],cwd=ROOT,env=env,check=True,timeout=140)
            else:
                run(site)
        except Exception:
            print((site.root/"server.log").read_text()[-1800:])
            raise
        finally:
            site.close()
