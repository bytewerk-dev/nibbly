#!/usr/bin/env python3
"""Exercise scheduled publication with the authenticated API and guest-facing routes."""
import json
import subprocess
import tempfile
from datetime import datetime, timedelta
from zoneinfo import ZoneInfo
from support import Client, Site, write_json

with tempfile.TemporaryDirectory(prefix='nibbly-news-publication-') as folder:
    site = Site(folder).start()
    try:
        admin = Client(site).login()
        guest = Client(site)
        zone = 'America/New_York'
        def save_zone(value):
            _, current = admin.api('load-settings')
            return admin.api('save-settings', revision=current['revision'],
                             settings=json.dumps({'news': {'timezone': value}}))[1]

        settings = save_zone(zone)
        assert settings['success'] and settings['data']['news']['timezone'] == zone, settings
        _, config = admin.api('load-news-config')
        assert config['data']['settings']['timezone'] == zone
        invalid = save_zone('Unknown/Place')
        assert invalid['data']['news']['timezone'] == zone
        # The repeated autumn hour uses its later occurrence. The spring gap has no instant.
        times = subprocess.check_output(['php', '-r', """
            require 'includes/news-helper.php';
            echo json_encode([
                nibblyNewsPublicationTime('2030-03-10', '02:30') === null,
                nibblyNewsPublicationTime('2030-11-03', '01:30')->format('P'),
                nibblyNewsPublicationTime('2030-01-01')->format('H:i')
            ]);
        """], cwd=site.root)
        assert json.loads(times) == [True, '-05:00', '00:00']
        release = (datetime.now(ZoneInfo(zone)) + timedelta(days=2)).replace(hour=12, minute=34, second=0, microsecond=0)
        post = {'id': 'release', 'slug': 'release', 'lang': 'en', 'title': 'Fixture premiere',
                'date': release.date().isoformat(), 'publishTime': '12:34', 'content': '<p>Fixture premiere</p>'}
        write_json(site.root/'content/news/release.json', post)

        def visibility(visible):
            assert guest.request('/news/release')[0] == (200 if visible else 404)
            for path in ['/feed.xml', '/sitemap.xml', '/search?q=premiere']:
                status, _, body = guest.request(path)
                link = b'href="news/release"' if path.startswith('/search') else b'/news/release'
                assert status == 200 and (link in body) == visible, (path, status)

        visibility(False)
        code, headers, _ = admin.request('/news/release')
        assert code == 200 and 'no-store' in headers['Cache-Control']
        _, _, body = admin.request('/admin/api.php?action=load-news')
        row = next(item for item in json.loads(body)['data'] if item['id'] == 'release')
        assert row['scheduledAt'] == int(release.timestamp()) and row['publishTime'] == '12:34'
        _, tools = admin.api('load-page-tools', contentPage='news:release', withNewsSettings='1')
        assert tools['data']['newsSettings']['timezone'] == zone
        def update(ident, fields):
            _, _, body = admin.request('/admin/api.php?action=load-news-post&id=' + ident)
            revision = json.loads(body)['data']['revision']
            _, result = admin.api('save-news', post=json.dumps({'id': ident}), revision=revision,
                                  settingsPatch=json.dumps({'news': fields}))
            assert result['success'], result
            return result['data']['id']

        def publication_fields(instant):
            local = instant.astimezone(ZoneInfo(zone))
            return {'date': local.date().isoformat(), 'publishTime': local.strftime('%H:%M')}

        # Exercise the guest routes on either side of the current minute with an already-built index.
        now = datetime.now(ZoneInfo('UTC'))
        ident = update('release', publication_fields(now + timedelta(minutes=3)))
        visibility(False)
        ident = update(ident, publication_fields(now - timedelta(hours=2)))
        visibility(True)
        update(ident, {'hidden': True})
        visibility(False)
        print('PASS publication time zone, DST gaps and overlaps, article settings, drafts, guest routes, search, feed and sitemap')
    finally:
        site.close()
