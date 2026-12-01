#!/usr/bin/env python3
"""Existing undated imports remain editable; new/dated posts still need a date."""
import json
import tempfile
from support import Client, Site, write_json

with tempfile.TemporaryDirectory(prefix='nibbly-undated-news-') as folder:
    site = Site(folder).start()
    try:
        client = Client(site).login('admin')
        path = site.root / 'content/news/article-559.json'
        original = {'id': 'article-559', 'date': '', 'title': 'Imported event',
                    'slug': 'imported-event', 'lang': 'en', 'imageLayout': 'hidden',
                    'migration': {'source_url': 'https://example.invalid/original'},
                    'sections': [{'id': 'body', 'type': 'text', 'content': '<p>Original</p>'}]}
        write_json(path, original)
        for text in ('First edit', 'Second edit'):
            post = {**original, 'sections': [{'id': 'body', 'type': 'text', 'content': f'<p>{text}</p>'}]}
            status, result = client.api('save-news', post=json.dumps(post))
            assert status == 200 and result['success'], result
            saved = json.loads(path.read_text())
            assert saved['id'] == original['id'] and saved['date'] == ''
            assert saved['sections'][0]['content'] == f'<p>{text}</p>'
            assert saved['migration'] == original['migration'] and saved['imageLayout'] == 'hidden'
            assert result['data']['url'] == '/news/imported-event', result['data']['url']
        assert len(list((site.root / 'backups').glob('news__article-559_*.json'))) == 2
        unchanged = path.read_bytes()
        bad_posts = [dict(original, id=''), dict(original, id='missing-post'),
                     dict(original, title=''), dict(original, date='invalid'),
                     {k: v for k, v in original.items() if k != 'date'},
                     dict(original, id='../article-559')]
        dated = dict(original, id='dated-post', date='2024-11-05', slug='dated-post')
        write_json(site.root / 'content/news/dated-post.json', dated)
        bad_posts.append(dict(dated, date=''))
        for bad in bad_posts:
            _, result = client.api('save-news', post=json.dumps(bad))
            assert not result['success'], bad
        assert path.read_bytes() == unchanged
        _, result = client.api('save-news', post=json.dumps(dict(original, date='2024-11-05')))
        assert result['success'] and result['data']['date'] == '2024-11-05', result
        assert result['data']['id'] == '2024-11-05-imported-event'
        assert not path.exists()
        print('PASS: repeated undated saves, stable ID/URL, blocks/metadata, backups, validation, adding a date')
    finally:
        site.close()
