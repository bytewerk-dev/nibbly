#!/usr/bin/env python3
"""Exercise draft creation through the authenticated endpoint, including retries and guest views."""
import argparse
import json
import os
import secrets
import subprocess
import tempfile
from pathlib import Path
from support import Site, Client, ROOT, write_json
from apache_support import ApacheSite


def check(site, browser=False):
    settings_file = site.root / 'content/settings.json'
    settings = json.loads(settings_file.read_text())
    settings.setdefault('modules', {})['newsletter'] = True
    settings['theme'] = {'preset': 'soft', 'primaryColor': '#e8b22a', 'font': 'inter',
                         'buttonRadius': 12, 'buttonGlow': False}
    write_json(settings_file, settings)
    admin = Client(site).login()
    editor = Client(site).login('editor')
    guest = Client(site)
    options = editor.api('load-create-options')[1]['data']
    assert 'people' in options['types'] and 'form' not in options['types']
    assert 'form' in admin.api('load-create-options')[1]['data']['types']
    assert guest.api('create-visual-draft')[0] == 401
    assert editor.request('/admin/api.php?action=create-visual-draft')[0] == 405
    assert editor.api('create-visual-draft', csrf_token='invalid')[0] == 403
    news = [key for key, entry in options['types'].items() if entry['kind'] == 'news']
    records = {}
    for kind in ['page', *news, 'events', 'people', 'newsletter']:
        title = 'Editorial draft ' + kind.replace('/', '-')
        args = dict(requestId=secrets.token_hex(16), type=kind, lang='en', title=title)
        if kind == 'page':
            args.update(segment='editorial-draft-page', contentType='page')
        if kind == 'events':
            args['date'] = '2027-03-10'
        status, response = editor.api('create-visual-draft', **args)
        assert status == 200 and response['success'], (kind, status, response)
        data = response['data']
        assert editor.api('create-visual-draft', **args)[1]['data'] == data
        assert editor.api('create-visual-draft', **{**args,'title':'Changed title'})[0] >= 400
        records[kind] = data
        if 'url' in data:
            url = data['url'].split('#')[0]
            assert guest.request(url)[0] == 404, url
            status, _, html = editor.request(url)
            assert status == 200 and title.encode() in html, (url, status, html[:100])
        if kind == 'newsletter':
            campaign = data['admin'].split('=')[-1]
            stored = json.loads((site.root / ('content/newsletter/campaigns/' + campaign + '.json')).read_text())
            assert stored['status'] == 'draft' and not stored['blocks']
        if kind == 'people':
            profiles = json.loads((site.root / 'content/people.json').read_text())['people']
            matching = [p for p in profiles if p['name'] == title]
            assert len(matching) == 1 and matching[0]['status'] == 'draft'
            assert guest.request('/people/' + matching[0]['slug'])[0] == 404
    # Parent identity and configured defaults apply before privacy is forced on the draft.
    write_json(site.root / 'content/content-types.json', {'report': {'label':'Report','defaults':{'published':True,'nav':['header'],'reportTag':'test'}}})
    parent = json.loads((site.root / 'content/pages/en_editorial-draft-page.json').read_text())
    status, child = editor.api('create-visual-draft', type='page', title='Nested draft', segment='child',
                               lang='en', parentId=parent['siteId'], contentType='report', requestId=secrets.token_hex(16))
    assert status == 200 and child['data']['url'] == '/editorial-draft-page/child'
    nested = json.loads((site.root / 'content/pages/en_editorial-draft-page__child.json').read_text())
    assert nested['reportTag'] == 'test' and not nested['published'] and nested['nav'] == []
    assert guest.request(child['data']['url'])[0] == 404
    assert b'Editorial draft' not in guest.request('/')[2]
    status, _, rss = guest.request('/feed.xml')
    assert status == 200 and b'<rss' in rss and b'Editorial draft' not in rss
    page = json.loads((site.root / 'content/pages/en_editorial-draft-page.json').read_text())
    assert page['published'] is False and page['sections'] == [] and page['nav'] == []
    status, result = editor.api('create-visual-draft', type='page', title='Collision', segment='editorial-draft-page',
                                lang='en', requestId=secrets.token_hex(16))
    assert status >= 400 and not result['success']
    write_json(site.root / 'content/redirects.json', {'redirects':[{'from':'^/old-address/?$', 'to':'/'}]})
    assert editor.api('create-visual-draft', type='page', title='Moved page', segment='old-address',
                      lang='en', requestId=secrets.token_hex(16))[0] >= 400
    assert not (site.root / 'content/pages/en_old-address.json').exists()
    # As in the PHP reader, only non-hidden JSON files are posts. The index cache is separate.
    posts = [json.loads(f.read_text()) for f in (site.root / 'content/news').glob('[!.]*.json')]
    for kind in news:
        [post] = [p for p in posts if p['title'] == 'Editorial draft ' + kind.replace('/', '-')]
        assert post['hidden'] and post['sections'] == []
        if '/' in kind: assert post['categories'] == [kind.split('/')[1]]
    assert 'Editorial draft' not in (site.root / 'content/search-index.json').read_text()
    if browser:
        subprocess.run(['node', str(Path(__file__).with_name('visual-create-browser.cjs'))], check=True,
                       env={**os.environ, 'REVIEW_URL':f'http://127.0.0.1:{site.port}', 'REVIEW_PASSWORD': site.password})
    for module, kind in [('people','people'),('newsletter','newsletter'),('events','events'),('news',news[0])]:
        settings['modules'][module] = False
        write_json(settings_file, settings)
        assert kind not in editor.api('load-create-options')[1]['data']['types']
        assert editor.api('create-visual-draft', type=kind, title='Unavailable', requestId=secrets.token_hex(16))[0] == 403
    print('PASS visual creation, permissions, draft rendering, indexing, categories, collisions and replay')


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--apache', action='store_true')
    parser.add_argument('--browser', action='store_true')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory() as folder:
        site = (ApacheSite if args.apache else Site)(folder)
        try:
            site.start()
            check(site, args.browser)
        finally:
            site.close()
