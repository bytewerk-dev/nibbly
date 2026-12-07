"""Private campaign editing, optimistic concurrency and atomic structure changes in an isolated site."""
import json
from pathlib import Path
import tempfile
from concurrent.futures import ThreadPoolExecutor
from threading import Barrier

from support import Client, Site, write_json

with tempfile.TemporaryDirectory(prefix='nibbly-draft-') as tmp:
    site = Site(tmp)
    settings = site.root / 'content/settings.json'
    config = json.loads(settings.read_text()) if settings.exists() else {}
    config.setdefault('modules', {})['newsletter'] = True
    write_json(settings, config)
    site.start(ini={'sendmail_path': '/usr/bin/false'})
    try:
        editor = Client(site).login('editor')
        admin = Client(site).login('admin')
        guest = Client(site)
        status, response = editor.api('newsletter-save-campaign', campaign=json.dumps({'subject': 'Draft', 'blocks': []}))
        assert status == 200 and response['success']
        detail = response['data']
        cid = detail['campaign']['id']
        store = site.root / 'content/newsletter'
        path = store / 'campaigns' / (cid + '.json')
        preview = '/admin/newsletter-draft.php?id=' + cid
        read = lambda: json.loads(path.read_text())
        def revision():
            return editor.api('load-newsletter-campaign', id=cid)[1]['data']['revision']
        def change(rev, operation, user=editor):
            return user.api('newsletter-edit-draft', id=cid, revision=rev, change=json.dumps(operation))[0]

        write_json(store / 'settings.json', {'webVersion': False})
        assert guest.request(preview)[0] == 302
        status, headers, body = editor.request(preview)
        assert status == 200 and b'data-draft-action="first"' in body and 'no-store' in headers['Cache-Control']
        assert change(detail['revision'], {'op': 'insert', 'index': 0, 'type': 'text', 'fields': {'html': '<p>One</p>'}}) == 200
        fixture = read()
        fixture['blocks'][0]['editorMetadata'] = 'kept on move'
        fixture['lists'] = ['preserve-list']
        fixture['custom'] = {'site': True}
        write_json(path, fixture)
        assert change(revision(), {'op': 'insert', 'index': 1, 'type': 'heading', 'fields': {'text': 'Two'}}) == 200
        assert change(revision(), {'op': 'move', 'index': 1, 'step': -1}) == 200
        assert read()['blocks'][1] == fixture['blocks'][0]
        unchanged = path.read_bytes()
        assert change(revision(), {'op': 'move', 'index': 0, 'step': -1}) == 422
        assert change(revision(), {'op': 'edit', 'index': 1, 'fields': {'type': 'image'}}) == 422
        assert path.read_bytes() == unchanged
        rev = revision()
        gate = Barrier(2)
        def race(user):
            gate.wait()
            return change(rev, {'op': 'delete', 'index': 0}, user)
        with ThreadPoolExecutor(2) as pool:
            assert sorted(pool.map(race, [admin, editor])) == [200, 409]
        assert read()['blocks'] == fixture['blocks']
        assert read()['lists'] == fixture['lists'] and read()['custom'] == fixture['custom']
        assert editor.api('newsletter-save-campaign', id=cid, campaign=json.dumps({'subject': 'Old', 'blocks': [], 'revision': rev}))[0] == 409
        fixture = read()
        fixture['blocks'] = [{'type': 'divider'}] * 60
        write_json(path, fixture)
        assert change(revision(), {'op': 'insert', 'index': 60, 'type': 'divider'}) == 422
        assert len(read()['blocks']) == 60
        for state in ['scheduled', 'sending', 'paused', 'sent']:
            write_json(path, dict(fixture, status=state))
            assert editor.request(preview)[1]['Location'] == 'dashboard.php#newsletter/' + cid
            assert change(revision(), {'op': 'delete', 'index': 0}) == 422
        assert not list(path.parent.glob('*.rcpt.json')) and not (store/'mail-log.jsonl').exists()
    finally:
        site.close()
print('Private draft, structure, native revision guards, concurrent edits, limit and status locks passed.')
