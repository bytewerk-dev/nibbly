#!/usr/bin/env python3
"""Check manual post notifications using the dashboard API and a private mail sink."""
import json
import subprocess
import tempfile
from datetime import date
from email import policy
from email.parser import BytesParser
from html import escape
from pathlib import Path
from support import Client, Site, write_json


def subscriber(name):
    return {'id': name, 'email': name + '@example.invalid', 'status': 'subscribed',
            'lang': 'de', 'lists': ['list_blog'], 'token': 'fixture-token'}


with tempfile.TemporaryDirectory(prefix='newsletter-post-') as folder:
    site = Site(folder)
    directory = site.root / 'content/newsletter'
    directory.mkdir()
    store = directory / 'subscribers.json'
    write_json(site.root / 'content/settings.json', {
        'branding': {'name':'Example Journal'}, 'modules': {'newsletter': True}, 'email': {'method': 'sendmail'},
        'seo': {'siteUrl': 'https://example.invalid'},
    })
    write_json(directory / 'settings.json', {'senderEmail': 'from@example.invalid', 'reminders': 0, 'accentColor': '#013ba3'})
    write_json(directory / 'lists.json', {'lists': [{'id': 'list_blog', 'name': 'Articles'}, {'id': 'list_else', 'name': 'Other'}]})
    write_json(store, {'subscribers': {'first': subscriber('first'), 'outside': dict(subscriber('outside'), lists=['list_else'])}})
    post = {'id': 'interview', 'slug': 'interview', 'lang': 'de', 'title': 'Ein Interview',
            'categories': ['interview'], 'date': '2015-03-01', 'hidden': True,
            'image': '/assets/images/interview.webp', 'imageAlt': 'Gespräch im Archiv'}
    write_json(site.root / 'content/news/interview.json', post)

    output = Path(folder) / 'mail'
    output.mkdir()
    capture = Path(folder) / 'capture.sh'
    capture.write_text(f'#!/bin/sh\ncat > "$(mktemp "{output}/message.XXXXXXXX")"\n')
    capture.chmod(0o700)
    site.start(ini={'sendmail_path': str(capture)})
    try:
        admin = Client(site).login()

        def run_worker():
            subprocess.run(['php', '-d', 'sendmail_path=' + str(capture), 'cli/newsletter.php'],
                           cwd=site.root, stdout=subprocess.DEVNULL, check=True)

        def review():
            status, _, body = admin.request('/admin/api.php?action=load-post-mail&post=interview&preview=1')
            assert status == 200
            return json.loads(body)['data']

        def send(mode, revision, ids=(), **options):
            return admin.api('approve-post-mail', post='interview', mode=mode,
                             recipients=json.dumps(ids), revision=revision, **options)[0]

        assert admin.request('/admin/api.php?action=load-post-mail&post=interview')[0] == 404
        assert admin.api('newsletter-save-settings', settings=json.dumps({'postList': 'missing-list'}))[0] == 422
        assert admin.api('newsletter-save-settings', settings=json.dumps({'postList': 'list_blog', 'postImprint':'/start/impressum'}))[0] == 200
        assert not review()['published']
        assert admin.api('toggle-news-status', post_id='interview')[0] == 200
        run_worker()
        assert not list(output.iterdir())
        initial = review()
        intro = 'Auf Example Journal wurde ein neuer Beitrag veröffentlicht, der dich vielleicht interessiert.'
        image = 'src="https://example.invalid/assets/images/interview.webp" alt="Gespräch im Archiv"'
        first_html = initial['mail']['html']
        copyright_line = f'© {date.today().year} Example Journal'
        imprint = 'https://example.invalid/start/impressum'
        assert initial['mail']['intro'] == intro and intro in first_html and first_html.index('<h3') < first_html.index(image)
        assert 'width="144"' in first_html and copyright_line in first_html
        assert f'href="{imprint}"' in first_html
        assert 'Georgia,serif' in first_html and 'color:#013ba3;text-decoration:none;">Ein Interview' in first_html
        assert set(initial['available']) == {'first'}
        assert not initial['resendable']
        def save_footer(value):
            assert admin.api('newsletter-save-settings', settings=json.dumps({'postFooterText': value}))[0] == 200

        custom_footer = '© {year} Redaktion & Archiv\n\nDanke fürs Lesen!'
        save_footer(custom_footer)
        assert send('all', initial['revision']) == 409
        initial = review()
        assert 'Redaktion &amp; Archiv' in initial['mail']['html'] and copyright_line not in initial['mail']['html']
        edited_first = 'Aus dem Archiv: Österreich & Europa <im Gespräch> {year}.'
        assert send('all', initial['revision'], intro='x' * 1001) == 422
        assert send('all', initial['revision'], intro=edited_first) == 200
        run_worker()
        assert send('all', initial['revision']) == 409
        assert review()['sent'] == 1

        data = json.loads(store.read_bytes())
        data['subscribers']['later'] = subscriber('later')
        data['subscribers']['off'] = dict(subscriber('off'), status='unsubscribed')
        write_json(store, data)
        later = review()
        followup = 'Dieser Beitrag auf Example Journal könnte dich vielleicht interessieren.'
        assert later['mail']['intro'] == followup
        assert followup in later['mail']['html'] and intro not in later['mail']['html']
        assert later['approved'] and set(later['available']) == {'later'}
        assert set(later['resendable']) == {'first'}
        assert send('selected', later['revision'], ['first']) == 409
        save_footer('')
        later = review()
        assert 'Redaktion' not in later['mail']['html'] and copyright_line not in later['mail']['html']
        assert 'Du erhältst diese E-Mail' not in later['mail']['html']
        edited_later = 'Wie besprochen, hier der Beitrag für dich.'
        assert send('selected', later['revision'], ['later'], intro=edited_later) == 200
        run_worker()
        assert len(list(output.iterdir())) == 2
        for path in output.iterdir():
            mail = BytesParser(policy=policy.default).parsebytes(path.read_bytes())
            expected = edited_first if 'first@' in str(mail['To']) else edited_later
            html = mail.get_body(preferencelist=('html',)).get_content()
            assert escape(expected) in html and image in html
            assert html.index('<h3') < html.index(image) and f'href="{imprint}"' in html
            plain = mail.get_body(preferencelist=('plain',)).get_content()
            assert expected in plain and imprint in plain
            for body in (plain, html):
                assert copyright_line not in body
                assert 'Du erhältst diese E-Mail' not in body
                assert (f'© {date.today().year} Redaktion' in body) == ('first@' in str(mail['To']))
                assert ('Danke fürs Lesen!' in body) == ('first@' in str(mail['To']))
            assert 'unsubscribe' in plain and 'unsubscribe' in html
        data = json.loads(store.read_bytes())
        assert not data['blogOutbox']
        assert len(data['subscribers']['first']['blogPosts']) == 1
        assert data['subscribers']['first']['blogPosts'] == data['subscribers']['later']['blogPosts']
        assert 'blogPosts' not in data['subscribers']['off']

        # A fresh manual approval can resend even when nobody remains for bulk selection.
        repeat = review()
        assert repeat['count'] == 0 and repeat['resendableCount'] == 2
        assert repeat['mail']['intro'] == followup
        previous_mails = set(output.iterdir())
        assert send('selected-with-resends', repeat['revision'], ['first'], intro='') == 200
        run_worker()
        repeat_mail = BytesParser(policy=policy.default).parsebytes((set(output.iterdir()) - previous_mails).pop().read_bytes())
        assert 'nl-post-intro' not in repeat_mail.get_body(preferencelist=('html',)).get_content()
        assert followup not in repeat_mail.get_body(preferencelist=('plain',)).get_content()
        assert send('selected-with-resends', repeat['revision'], ['first']) == 409
        assert len(list(output.iterdir())) == 3 and review()['sent'] == 2

        data = json.loads(store.read_bytes())
        assert len(data['subscribers']['first']['blogPosts']) == 1
        data['subscribers']['later']['status'] = 'unsubscribed'
        data['subscribers']['new'] = subscriber('new')
        write_json(store, data)
        mixed = review()
        assert set(mixed['available']) == {'new'} and set(mixed['resendable']) == {'first'}
        assert send('selected-with-resends', mixed['revision'], ['later']) == 409
        assert send('selected-with-resends', mixed['revision'], ['new', 'first']) == 200
        run_worker()
        assert len(list(output.iterdir())) == 5
        assert len(json.loads(store.read_bytes())['subscribers']['first']['blogPosts']) == 1
        assert admin.api('newsletter-save-settings', settings=json.dumps({'postList':''}))[0] == 200
        assert admin.request('/admin/api.php?action=load-post-mail&post=interview')[0] == 404
        print('PASS: manual first delivery, follow-up, explicit resends, mixed selection and duplicate protection')
    finally:
        site.close()
