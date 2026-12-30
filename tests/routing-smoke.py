#!/usr/bin/env python3
"""The same URL contract on PHP's dev server and a real Apache/PHP-FPM stack."""
import argparse
import hashlib
import html
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile
import urllib.parse
from support import Client, ROOT, Site, write_json


def local_path(base, target):
    url = urllib.parse.urlsplit(urllib.parse.urljoin('http://127.0.0.1' + base, target))
    assert url.hostname == '127.0.0.1', 'Redirect left the test origin'
    return url.path + ('?' + url.query if url.query else '')


def follow(client, path, data=None):
    for _ in range(6):
        status, headers, body = client.request(path, data)
        if status not in (301, 302, 303, 307, 308):
            return path, status, headers, body
        path = local_path(path, headers['Location'])
        if status in (301, 302, 303):
            data = None
    raise AssertionError('Redirect loop')


def check_assets(client, path, html):
    html = re.sub(rb'<!--.*?-->', b'', html, flags=re.S)
    styles = re.findall(rb'<link[^>]+href="([^\"]+\.css(?:\?[^\"]*)?)"', html)
    assert styles, f'No stylesheet in {path}'
    for href in styles:
        asset = local_path(path, href.decode())
        status, headers, _ = client.request(asset)
        assert status == 200 and headers.get('Content-Type', '').startswith('text/css'), (path, asset, status)


def check(site):
    guest = Client(site)
    query = '?redirect=%2Fservices%2Ftest%3Fprobe%3Da%252Fb%23section&check=1'
    aliases = [('/admin', '/admin/'), ('/login', '/admin/'), ('/login/', '/admin/'),
               ('/admin/dashboard', '/admin/dashboard.php'), ('/admin/dashboard/', '/admin/dashboard.php'),
               ('/admin/index/', '/admin/index.php'), ('/tools/entry/', '/tools/entry.php'),
               ('/portal', '/portal/')]
    for source, target in aliases:
        status, headers, _ = guest.request(source + query)
        assert status == 308 and local_path(source, headers['Location']) == target + query, (source, status, headers.get('Location'))
    for source in ['/admin', '/admin/', '/login', '/login/', '/admin/index/']:
        path, status, _, body = follow(Client(site), source)
        assert status == 200 and b'id="loginForm"' in body, source
        check_assets(guest, path, body)
    # A later fragment-directory addition must not turn a working PHP URL into a 404.
    assert guest.request('/tools/entry')[0] == 200
    (site.root / 'tools/entry').mkdir()
    for source in ['/tools/entry', '/tools/entry/']:
        status, headers, _ = guest.request(source)
        assert status == 308 and local_path(source, headers['Location']) == '/tools/entry.php'
        path, status, _, body = follow(guest, source)
        assert status == 200 and b'Endpoint fixture' in body
        check_assets(guest, path, body)
    # A directory canonicalization retains the HTTP method, body and script identity.
    path, status, _, body = follow(guest, '/portal?probe=a%2Fb', {'value': 'sentinel'})
    assert status == 200 and json.loads(body) == {'method': 'POST', 'value': 'sentinel', 'script': '/portal/index.php'}
    for source in ['/', '/en', '/en/', '/services/test', '/services/test/', '/en/services/test', '/en/services/test/']:
        path, status, _, body = follow(guest, source)
        assert status == 200 and b'Public fixture' in body, (source, path, status)
        check_assets(guest, path, body)
    settings_path = site.root / 'content/settings.json'
    settings = json.loads(settings_path.read_text())
    for mode, destination in [('auto', '/services/test?probe=a%2Fb#section'), ('dashboard', '/admin/dashboard.php')]:
        settings.setdefault('general', {})['frontendLoginRedirect'] = mode
        write_json(settings_path, settings)
        client = Client(site)
        source = '/admin?redirect=' + urllib.parse.quote('/services/test?probe=a%2Fb#section', safe='')
        status, headers, _ = client.request(source, {'username': 'admin', 'password': site.password})
        assert status == 308
        source = local_path(source, headers['Location'])
        status, headers, _ = client.request(source, {'username': 'admin', 'password': site.password})
        assert status == 302
        # Keep the fragment while comparing the returned Location.
        resolved = urllib.parse.urljoin('http://127.0.0.1' + source, headers['Location'])
        assert resolved == 'http://127.0.0.1' + destination, (mode, headers['Location'])
        path, status, _, body = follow(client, local_path(source, headers['Location']))
        assert status == 200 and (b'const CSRF_TOKEN' if mode == 'dashboard' else b'Public fixture') in body
        check_assets(client, path, body)
    admin = Client(site).login()
    assert admin.api('list-pages')[1]['success']
    for path in ['/missing-route', '/missing-route/', '/admin/missing-route', '/admin/missing-route/']:
        assert follow(guest, path)[1] == 404, path
    for path in ['/content/users.json', '/%63ontent/users.json', '/admin/config.php', '/admin/config/', '/.git/config']:
        assert follow(guest, path)[1] in (403, 404), path
    # The local working folder is never served, even when a file lies there (an existing file would be a 200 otherwise).
    (site.root / 'not-for-git').mkdir()
    (site.root / 'not-for-git/plan.md').write_text('private working note')
    (site.root / 'local-only').mkdir()
    (site.root / 'local-only/plan.md').write_text('private working note')
    for path in ['/local-only/plan.md', '/local-only/', '/Local-Only/plan.md', '/not-for-git/plan.md', '/not-for-git/', '/Not-For-Git/plan.md']:
        assert guest.request(path)[0] == 403, path
    assert guest.request('/admin/dashboard.php')[0] == 302
    print('PASS routing: login/slash aliases, preserved query/POST, future directory collisions, relative CSS, both login modes, pages/API/404/security')


def check_subdirectory(implementation, apache, browser):
    """The dashboard has a same-named fragment directory under the installation."""
    prefix = '/nibbly-2.18.0'
    with tempfile.TemporaryDirectory(prefix='nibbly-prefix-') as folder:
        site = implementation(Path(folder) / prefix[1:])
        # Serve the parent, with no second Nibbly installation at the document root.
        site.root = Path(folder)
        try:
            if apache:
                site.start()
            else:
                site.start(prefix[1:] + '/router.php')
            client = Client(site)
            path, status, _, body = follow(client, prefix)
            assert path == prefix + '/' and status == 200 and b'Public fixture' in body
            dashboard = prefix + '/admin/dashboard.php'
            login = prefix + '/admin/'
            query = '?tab=content&probe=a%2Fb'
            for source, target in [('/admin', login), ('/login', login), ('/login/', login),
                                   ('/admin/dashboard', dashboard), ('/admin/dashboard/', dashboard)]:
                status, headers, _ = client.request(prefix + source + query)
                assert status == 308 and local_path(prefix + source, headers['Location']) == target + query, source
            path, status, _, body = follow(client, prefix + '/login/')
            assert status == 200 and b'id="loginForm"' in body
            check_assets(client, path, body)
            for alias in ('/login', '/login/', '/admin/', '/admin/dashboard'):
                source = login + '?logout=1&redirect=' + urllib.parse.quote(prefix + alias, safe='')
                status, headers, _ = client.request(source)
                assert status == 302 and headers['Location'] == prefix + '/'
            path, status, _, body = follow(client, login, {'username': 'admin', 'password': site.password})
            assert path == dashboard and status == 200 and b'const CSRF_TOKEN' in body
            check_assets(client, path, body)
            logout = html.unescape(re.search(rb'href="([^"]+)" class="[^"]*sidebar-logout', body)[1].decode())
            assert local_path(path, logout).startswith(dashboard + '?logout=1&csrf_token=')
            for page in ('/', '/services/test', '/services/test/', '/en/services/test'):
                path, status, _, body = follow(client, prefix + page)
                assert status == 200 and b'Public fixture' in body, page
                check_assets(client, path, body)
                for key, target in [('BASE_URL', login), ('API_URL', login + 'api.php')]:
                    url = re.search(r'window.NB_ADMIN_' + key + r' = "([^"]+)"', body.decode())[1]
                    assert local_path(path, url) == target, page
            assert client.request(prefix + '/js/inline-editor.js')[0] == 200
            assert json.loads(client.request(login + 'api.php?action=list-pages')[2])['success']
            for private in ('/admin/config.php', '/content/users.json', '/%63ontent/users.json'):
                assert client.request(prefix + private)[0] in (403, 404)
            # Old bookmarks and a browser with a cached DirectorySlash redirect still work.
            path, status, _, body = follow(client, prefix + '/admin/dashboard/?' + logout.split('?', 1)[1])
            assert path == login + 'index.php' and status == 200 and b'id="loginForm"' in body
            assert client.request(dashboard)[0] == 302
            if browser:
                subprocess.run(['node', str(ROOT / 'tests/subdirectory-check.js')], check=True, timeout=60,
                               env=dict(os.environ, REVIEW_URL=f'http://127.0.0.1:{site.port}{prefix}',
                                        REVIEW_PASSWORD=site.password))
            print('PASS subdirectory: login, dashboard aliases, preview assets/API and logout at ' + prefix)
        finally:
            site.close()


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--apache', action='store_true')
    parser.add_argument('--browser', action='store_true', help='Click the preview and logout links in Chromium')
    args = parser.parse_args()
    if args.apache:
        from apache_support import ApacheSite
        implementation = ApacheSite
    else:
        implementation = Site
    with tempfile.TemporaryDirectory(prefix='nibbly-routing-') as folder:
        site = implementation(folder)
        (site.root / 'tools').mkdir()
        (site.root / 'tools/entry.php').write_text('<link rel="stylesheet" href="style.css"><h1>Endpoint fixture</h1>')
        (site.root / 'tools/style.css').write_text('body { color: #123; }')
        (site.root / 'portal').mkdir()
        (site.root / 'portal/index.php').write_text("<?php header('Content-Type: application/json'); echo json_encode(['method'=>$_SERVER['REQUEST_METHOD'],'value'=>$_POST['value']??null,'script'=>$_SERVER['SCRIPT_NAME']]);")
        try:
            site.start()
            check(site)
            if args.apache:
                print(site.server_version + '; ' + site.php_version)
                print('Root installation; .htaccess SHA256 ' + hashlib.sha256((site.root / '.htaccess').read_bytes()).hexdigest())
        finally:
            site.close()
    check_subdirectory(implementation, args.apache, args.browser)
