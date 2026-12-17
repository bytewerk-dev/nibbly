"""Exercise post duplication with parallel requests, imported records and editor permissions."""
import json
import tempfile
from concurrent.futures import ThreadPoolExecutor
from support import Client, Site, write_json

with tempfile.TemporaryDirectory(prefix='nibbly-post-duplicate-') as folder:
    site = Site(folder).start()
    try:
        posts = site.root / 'content/news'
        source = {
            'id': 'imported-99', 'slug': 'brussels', 'lang': 'de', 'hidden': False,
            'title': 'Brüssel', 'date': '2080-08-03', 'publishTime': '09:30',
            'excerpt': 'Lead', 'author': 'Desk', 'content': '<p>Legacy text</p>',
            'sections': [{'id': 'intro', 'type': 'text', 'content': '<p>Text</p>'}],
            'aside': [{'type': 'image', 'src': '/assets/images/favicon.svg', 'caption': 'Attribution'}],
            'categories': ['media'], 'tags': ['eu'], 'flags': ['review'], 'comments': False,
            'sourceUrl': 'https://example.org/article', 'cardTitle': 'Card',
            'seo': {'description': 'Desc', 'canonical': 'https://example.org/old'},
            'wpId': 99, 'source': {'id': 99, 'type': 'post'}, 'migration': {'publicationDate': '2005-04-04'},
            'gallery': [{'src': '/assets/images/favicon.svg'}],
        }
        original = posts / 'legacy-file.json'
        write_json(original, source)
        original_bytes = original.read_bytes()
        write_json(posts / 'old-copy.json', {'id': 'old-copy', 'slug': 'brussels-copy', 'lang': 'de', 'date': '2000-01-01'})
        write_json(site.root / 'content/news-aliases.json', {'brussels-copy-2': 'other'})
        admin = Client(site).login()
        editor = Client(site).login('editor')
        action = 'duplicate-news'
        assert Client(site).api(action, source='legacy-file')[0] == 401
        assert admin.request('/admin/api.php?action=' + action)[0] == 405
        assert admin.api(action, source='legacy-file', csrf_token='invalid')[0] == 403
        assert not admin.api(action, source='../other')[1]['success']
        assert admin.api(action, source='missing')[0] == 404
        rows = json.loads(admin.request('/admin/api.php?action=load-news')[2])['data']
        assert next(row for row in rows if row['id'] == 'imported-99')['duplicateSource'] == 'legacy-file'
        with ThreadPoolExecutor(max_workers=2) as pool:
            result = list(pool.map(lambda client: client.api(action, source='legacy-file'), [admin,editor]))
        assert all(status == 200 and response['success'] for status, response in result), result
        assert {response['data']['slug'] for _, response in result} == {'brussels-copy-3','brussels-copy-4'}
        for _, response in result:
            post_id = response['data']['id']
            duplicate = json.loads((posts / (post_id + '.json')).read_bytes())
            assert post_id.endswith('-de') and duplicate['lang'] == 'de' and duplicate['hidden']
            assert duplicate['title'] == 'Brüssel (Copy)'
            assert duplicate['date'] != '2080-08-03' and duplicate['publishTime'] == ''
            assert duplicate['seo'] == {'description': 'Desc'}
            assert not ({'migration', 'wpId', 'source', '_file'} & duplicate.keys())
            for key in ('excerpt', 'author', 'content', 'sections', 'aside', 'categories', 'tags', 'flags',
                        'comments', 'sourceUrl', 'cardTitle', 'gallery'):
                assert duplicate[key] == source[key], key
        assert original.read_bytes() == original_bytes
        print('PASS: independent drafts, parallel duplicates, alias collisions, source language, import identity, full record and permissions')
    finally:
        site.close()
