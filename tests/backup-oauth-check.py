"""Exercise browser OAuth without any external connections or real accounts."""
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import os
import subprocess
import tempfile
import threading
from urllib.parse import parse_qs, urlencode, urlsplit
from support import Client, ROOT, Site, write_json


def check_direct(site):
    client = Client(site).login()
    for key, provider, host in [('dropbox','dropbox','www.dropbox.com'), ('google','google_drive','accounts.google.com'),
                                ('onedrive','onedrive','login.microsoftonline.com')]:
        data = dict(action='backup-' + key + '-oauth-start', target_id=provider, csrf_token=client.csrf)
        status, headers, _ = client.request('/admin/api.php', data)
        auth = urlsplit(headers['Location'])
        query = parse_qs(auth.query)
        assert status == 303 and auth.hostname == host
        assert query['code_challenge_method'] == ['S256'] and len(query['code_challenge'][0]) == 43
        assert query['client_id'] == ['fixture-id']
        callback = '/admin/api.php?action=backup-' + key + '-oauth-callback'
        assert query['redirect_uri'] == [f'http://127.0.0.1:{site.port}' + callback]
        if key == 'dropbox':
            assert query['token_access_type'] == ['offline']
        elif key == 'google':
            assert query['access_type'] == ['offline'] and query['scope'] == ['https://www.googleapis.com/auth/drive.file']
        else:
            assert 'offline_access' in query['scope'][0]
        url = callback + '&' + urlencode(dict(state=query['state'][0], code='fixture'))
        assert b'connected</title>' in client.request(url)[2], provider
        assert b'expired' in client.request(url)[2]
    print('PASS direct OAuth starts, offline grants, PKCE, callback and replay checks')


def check_refresh(site):
    subprocess.run(['php', '-r', """
        require 'admin/config.php';
        require 'includes/backup-helper.php';
        $targets = backupConfig()['remote_targets'];
        if (count($targets) !== 3) exit(1);
        foreach ($targets as $target) {
            $grant = $target['settings']['grant_id'];
            $target['settings']['expires_at'] = 1;
            backupRemoteRefreshTarget($target);
            $s = $target['settings'];
            if ($s['access_token'] !== 'renewed' || $s['refresh_token'] !== 'rotated'
                || $s['expires_at'] <= time() || $s['grant_id'] !== $grant) exit(2);
            backupRemoteRefreshTarget($target); // the new grant must be reused
        }
    """], cwd=site.root, check=True)
    print('PASS refresh, rotation, grant stability and token reuse')


class Broker(BaseHTTPRequestHandler):
    def do_GET(self):
        self.send_response(200)
        self.send_header('Content-Type', 'text/html')
        self.end_headers()
        self.wfile.write(b'<a>Return</a>')

    def log_message(self, *args):
        pass


with ThreadingHTTPServer(('127.0.0.1', 0), Broker) as broker, tempfile.TemporaryDirectory(prefix='nibbly-oauth-') as tmp:
    threading.Thread(target=broker.serve_forever, daemon=True).start()
    if os.environ.get('REVIEW_APACHE'):
        from apache_support import ApacheSite
        implementation = ApacheSite
    else:
        implementation = Site
    site = implementation(tmp)
    config = site.root / 'admin/config.php'
    origin = f'http://localhost:{broker.server_port}'
    config.write_text(config.read_text().replace('https://auth.nibbly.dev', origin))
    targets = [dict(id=p, name=p, type=p, enabled=True, settings={})
               for p in ['dropbox', 'google_drive', 'onedrive']]
    write_json(site.root / 'content/settings.json', {'backup': {'remote_targets': targets}})
    helper = site.root / 'includes/backup-helper.php'
    needle = 'function backupRemoteCurl($url, array $options = []) {'
    source = helper.read_text()
    assert source.count(needle) == 1
    helper.write_text(source.replace(needle, needle + r"""
    parse_str($options['body'] ?? '', $params);
    if (($params['grant_type'] ?? '') === 'refresh_token' || $url === NIBBLY_AUTH_BROKER_URL . '/token/refresh') {
        if ($params['refresh_token'] !== 'mock-refresh') throw new RuntimeException('Unexpected refresh');
        $fresh = ['access_token'=>'renewed', 'refresh_token'=>'rotated', 'expires_in'=>3600];
        if (NIBBLY_AUTH_BROKER_URL !== '') {
            if (!in_array($params['provider'], ['dropbox','google_drive','onedrive'],true)) throw new RuntimeException();
            return ['body'=>json_encode(['ok'=>true,'token'=>$fresh])];
        }
        if (!str_contains($url,'dropbox') && ($params['client_secret'] ?? '') !== 'fixture-secret') {
            throw new RuntimeException('Missing configured secret');
        }
        return ['body'=>json_encode($fresh)];
    }
    if (str_ends_with($url, '/token') && $params['client_id'] === 'fixture-id') {
        if (empty($params['code_verifier'])) throw new RuntimeException('Missing PKCE verifier');
        if (!str_contains($url,'dropbox') && ($params['client_secret'] ?? '') !== 'fixture-secret') {
            throw new RuntimeException('Missing configured secret');
        }
        return ['body'=>json_encode(['access_token'=>'mock-access','refresh_token'=>'mock-refresh'])];
    }
    if ($url !== NIBBLY_AUTH_BROKER_URL . '/token/exchange' || empty($params['exchange_secret'])) {
        throw new RuntimeException('Unexpected request');
    }
    $token = ['access_token'=>'mock-access', 'expires_in'=>3600];
    if ($params['exchange_id'] === str_repeat('a',32)) $token['refresh_token'] = 'mock-refresh';
    return ['body'=>json_encode(['ok'=>true,'token'=>$token])];
"""))
    mock_helper = helper.read_text()
    try:
        site.start()
        client = Client(site).login()
        for provider in ['dropbox', 'google', 'onedrive']:
            path = '/admin/api.php?action=backup-' + provider + '-oauth-start'
            assert client.request(path)[0] == 405
            assert client.request(path, {})[0] == 403
            assert Client(site).login('editor').api('backup-' + provider + '-oauth-start')[0] == 403
        subprocess.run(['node', str(ROOT/'tests/backup-oauth-check.js')], cwd=ROOT, timeout=100, check=True,
                       env=dict(os.environ, BROKER=origin, REVIEW_PASSWORD=site.password, REVIEW_URL=f'http://127.0.0.1:{site.port}'))
        check_refresh(site)
    finally:
        site.close()
        broker.shutdown()

with tempfile.TemporaryDirectory(prefix='nibbly-direct-') as tmp:
    site = implementation(tmp)
    (site.root / 'includes/backup-helper.php').write_text(mock_helper)
    config = site.root / 'admin/config.php'
    config.write_text(config.read_text().replace('https://auth.nibbly.dev', '') + """
define('NIBBLY_DROPBOX_APP_KEY', 'fixture-id');
define('NIBBLY_GOOGLE_CLIENT_ID', 'fixture-id');
define('NIBBLY_GOOGLE_CLIENT_SECRET', 'fixture-secret');
define('NIBBLY_ONEDRIVE_CLIENT_ID', 'fixture-id');
define('NIBBLY_ONEDRIVE_CLIENT_SECRET', 'fixture-secret');
""")
    for target in targets:
        target['settings'] = {'client_secret':''}
    write_json(site.root / 'content/settings.json', {'backup': {'remote_targets': targets}})
    try:
        site.start()
        check_direct(site)
        check_refresh(site)
    finally:
        site.close()
