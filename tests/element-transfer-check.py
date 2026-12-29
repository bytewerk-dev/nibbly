#!/usr/bin/env python3
"""Check element placement, storage and both editors against a disposable installation."""
import json
import os
import shutil
import subprocess
import tempfile
from support import Client, ROOT, Site, write_json

with tempfile.TemporaryDirectory(prefix='nibbly-transfer-') as tmp:
    site = Site(tmp)
    example = ROOT / 'examples/element-transfer'
    shutil.copyfile(example / 'site-block-types.php', site.root / 'includes/site-block-types.php')
    shutil.copytree(example / 'templates', site.root / 'templates', dirs_exist_ok=True)
    (site.root / 'assets/documents/issue.pdf').write_bytes(b'%PDF-1.6')
    image = dict(src='/assets/images/placeholder-image.webp', alt='Cover')
    issue = dict(cover=image, coverAction='pdf', title='Issue 1', description='<p>January</p>',
                 pdf=dict(href='/assets/documents/issue.pdf', text='Read'))
    for page, cols in [('home', 2), ('services__test', 3)]:
        write_json(site.root / f'content/pages/en_{page}.json', dict(page='en_'+page, lang='en', title=page, sections=[
            dict(id='issues', type='site-editions', data=dict(columns=cols, items=[issue])),
            dict(id='intro', type='text', title='Text', content='<p>Hello</p>'),
            dict(id='gallery', type='gallery', layout='grid', columns=3, images=[image])]))
    write_json(site.root / 'content/pages/en_services__receiver.json', dict(
        page='en_services__receiver', lang='en', title='Receiver',
        sections=[dict(id='intro', type='text', title='Introduction', content='<p>Hello</p>')]))
    write_json(site.root / 'content/news/2026-01-02-block-post.json', dict(
        id='2026-01-02-block-post', slug='block-post', lang='en', date='2026-01-02', title='Block post',
        excerpt='', hidden=False, sidebar=True, sections=[dict(id='text', type='text', content='<p>News</p>')],
        aside=[dict(id='side', type='text', content='<p>Aside</p>')]))
    site.start()
    try:
        admin = Client(site).login()
        editor = Client(site).login('editor')
        action = 'element-transfer'
        element = dict(format='nibbly', version=1, typeVersion=1, language='en', kind='item', type='publication', data=issue)
        dest = dict(area='page', parent='site-editions', count=1)
        def preview(obj, target=dest, valid=False):
            status, body = editor.api(action, op='preview', json=json.dumps(obj), target=json.dumps(target))
            assert status == (200 if valid else 400) and body['success'] == valid, (status, body)
            return body['data']
        assert preview(element, valid=True)['value'] == issue
        for space in ('&nbsp;', '&#160;', '&#xA0;', '\u00a0'):
            original = dict(issue, description=f'<p>January{space}<strong>2026</strong></p>')
            assert preview(dict(element, data=original), valid=True)['value'] == original
        preview(dict(element, data=dict(issue, description='<p>January&nbsp;<script>no</script></p>')))
        assert preview(element, dict(area='page'), True)['wrap']
        for target in [dict(dest,parent=[]),dict(dest, parent='gallery'),dict(dest,count=6),dict(area='aside'),dict(area='page',native=True)]:
            preview(element, target)
        for data in [dict(issue, id='no'), dict(issue, description='<script>no</script>'),
                     dict(issue, coverAction='custom'), dict(issue, pdf={'href':'/assets/documents/gone.pdf'}),
                     dict(issue, cover={'src':'/assets/images/../other'}),dict(issue, pdf={'extra':'no'})]:
            preview(dict(element, data=data))
        preview(dict(element,version=2))
        preview(dict(element,type='unknown'))
        block = dict(element, kind='block', type='text', data={'content':'<p>Text</p>'})
        preview(block, dict(area='page',left='card',right='project'))
        preview(block, dest)
        preview(dict(block,type='youtube',data={'videoId':'example'}),dict(area='aside'))
        assert preview(block,dict(area='page'),True)['value']['id'] != preview(block,dict(area='page'),True)['value']['id']
        preview(dict(block, data={'content':'<p><img src="/assets/images/gone.webp" alt="missing"></p>'}),dict(area='page'))
        # A stale preview and an edited child must both go through the existing guarded writer.
        base = admin.api('load',page='en_home')[1]
        path = site.root / 'content/pages/en_home.json'
        before = path.read_bytes()
        page = json.loads(before)
        page['sections'][0]['data']['items'].append(dict(issue,coverAction='invalid'))
        params = dict(page='en_home',element_parents='["issues"]',content=json.dumps(page))
        assert admin.api('save', **params)[0] == 428
        assert admin.api('save', revision='stale', **params)[0] == 409
        assert admin.api('save', revision=base['revision'], **params)[0] == 400
        assert path.read_bytes() == before
        assert Client(site).api(action, op='library')[0] >= 400
        assert editor.api(action, op='library',csrf_token='bad')[0] >= 400
        def library(client):
            return client.api(action,op='library')[1]['data']['items']
        fields = dict(op='save',json=json.dumps(element),name='Fixture')
        assert editor.api(action,**fields,shared='1')[0] == 400
        assert admin.api(action,**fields)[0] == 200
        assert not library(editor)
        row = library(admin)[0]
        assert Client(site).request('/content/element-templates/'+row['id']+'.json')[0] in (403,404)
        key = dict(templateId=row['id'],templateRevision=row['revision'])
        assert editor.api(action,op='check',**key)[0] == 400
        assert admin.api(action,**fields,shared='1',**key)[0] == 200
        assert admin.api(action,op='delete',**key)[0] == 409
        shared = library(editor)[0]
        assert shared['shared'] and not shared['canEdit'] and 'owner' not in shared
        key['templateRevision'] = shared['revision']
        assert editor.api(action,op='delete',**key)[0] == 400
        assert admin.api(action,op='delete',**key)[0] == 200
        print('PASS server validation, placement, media, template permissions and revisions',flush=True)
        if not os.getenv('API_ONLY'):
            subprocess.run(['node',str(ROOT/'tests/element-transfer-check.js')],check=True,timeout=100,
                env=dict(os.environ,REVIEW_URL=f'http://127.0.0.1:{site.port}',REVIEW_PASSWORD=site.password,REVIEW_ROOT=tmp))
    finally:
        site.close()
        log=(site.root/'server.log').read_text()
        for line in log.splitlines():
            if 'Fatal error' in line or 'PHP Warning' in line:
                print(line)
