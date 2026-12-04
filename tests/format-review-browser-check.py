#!/usr/bin/env python3
"""Formatting review against a disposable site; no AI calls or live content changes."""
import json, os, subprocess, tempfile
from html.parser import HTMLParser
from support import Client, Site, ROOT, write_json
with tempfile.TemporaryDirectory(prefix='nibbly-format-review-') as folder:
    site = Site(folder)
    write_json(site.root/'content/pages/en_home.json', {'page':'en_home','lang':'en','title':'Formatting fixture','sections':[
        {'id':'intro','type':'text','content':'<p class="MsoNormal"><span style="font-size:22px;color:red;font-weight:bold">Imported text</span> <a href="/en/services/test">Link</a></p>'},
        {'id':'second','type':'text','content':'<div style="font-size:18px">Second paragraph</div><div>Third paragraph</div>'}]})
    write_json(site.root/'content/news/format-test.json', {'id':'format-test','slug':'format-test','lang':'en','title':'Formatting news','date':'2026-01-01','sections':[{'id':'news-text','type':'text','content':'<p style="color:red">News text</p>'}]})
    site.start()
    try:
        subprocess.run(['node',str(ROOT/'tests/format-review-browser-check.js')],cwd=ROOT,env=dict(os.environ,REVIEW_URL=f'http://127.0.0.1:{site.port}',REVIEW_PASSWORD=site.password),check=True,timeout=140)
        # Check the server save and guest-rendering paths, including absolute same-site links.
        links = {
            'external': ('https://music.example/album', '', '_blank'),
            'explicit': ('https://music.example/track', ' target="_self"', '_self'),
            'absolute': (f'http://127.0.0.1:{site.port}/about', '', ''),
            'internal': ('/about', '', ''),
            'newtab': ('/about', ' target="_blank"', '_blank'),
            'email': ('mailto:editor@example.com', '', ''),
        }
        html = ''.join(f'<a id="link-{key}" href="{href}" rel="nofollow"{extra}>{key}</a>'
                       for key, (href, extra, _) in links.items())
        admin = Client(site).login()
        _, saved = admin.api('save-news', post=json.dumps({
            'slug': 'link-settings', 'title': 'Link settings', 'date': '2020-01-01', 'lang': 'en', 'content': html
        }))
        assert saved['success'], saved
        class LinkParser(HTMLParser):
            def handle_starttag(self, tag, attrs):
                row = dict(attrs)
                if tag == 'a' and row.get('id', '').startswith('link-'):
                    self.links[row['id'][5:]] = row
        _, _, body = Client(site).request('/news/link-settings')
        stored = json.loads((site.root / 'content/news/2020-01-01-link-settings.json').read_text())
        for markup in (stored['content'], body.decode()):
            parser = LinkParser()
            parser.links = {}
            parser.feed(markup)
            for key, (_, _, target) in links.items():
                link = parser.links[key]
                assert link.get('target', '') == target, (key, link)
                rel = link['rel'].split()
                assert 'nofollow' in rel
                assert ('noreferrer' in rel) == (target in ['_blank', '_self']), (key, rel)
                if target == '_blank': assert 'noopener' in rel
        print('PASS saved link choices and guest rendering for external, internal and email addresses')
    finally: site.close()
