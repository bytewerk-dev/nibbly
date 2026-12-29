"""Exercise a disposable S3 server. Requires rclone, openssl and PHP with curl, ZIP and DOM."""
from contextlib import contextmanager
import hashlib
import http.client
import json
import os
from pathlib import Path
import secrets
import socket
import ssl
import subprocess
import tempfile
import time
import zipfile

from support import Client, Site, write_json


@contextmanager
def local_s3(directory):
    storage = directory / 'data'
    bucket = storage / 'nibbly-test'
    bucket.mkdir(parents=True)
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        port = sock.getsockname()[1]
    access = secrets.token_hex(10)
    secret = secrets.token_hex(24)
    env = {k:v for k,v in os.environ.items() if not k.startswith('RCLONE_')}
    env['RCLONE_AUTH_KEY'] = f'"{access},{secret}"'
    addr = f'127.0.0.1:{port}'
    cert, key = directory/'cert.pem', directory/'key.pem'
    config = directory/'openssl.cnf'
    config.write_text('[req]\nprompt=no\ndistinguished_name=dn\nx509_extensions=ext\n'
                      '[dn]\nCN=localhost\n[ext]\nbasicConstraints=critical,CA:TRUE\nsubjectAltName=IP:127.0.0.1\n')
    subprocess.run(['openssl','req','-x509','-newkey','rsa:2048','-nodes','-days','1',
                    '-config',config,'-keyout',key,'-out',cert], check=True, capture_output=True)
    process = subprocess.Popen(['rclone', 'serve', 's3', str(storage), '--config', os.devnull,
                                '--addr', addr, '--force-path-style','--cert',cert,'--key',key], env=env)
    try:
        context = ssl.create_default_context(cafile=str(cert))
        for _ in range(100):
            if process.poll() is not None:
                raise RuntimeError('rclone stopped during startup')
            try:
                connection = http.client.HTTPSConnection(addr, timeout=3, context=context)
                connection.request('GET', '/nibbly-test/?list-type=2')
                break
            except ConnectionRefusedError:
                connection.close()
                time.sleep(.05)
        else:
            raise RuntimeError('S3 server failed to start')
        response = connection.getresponse()
        assert response.status in (401,403) or (response.status == 400 and b'UnsupportedAlgorithm' in response.read())
        connection.close()
        print('PASS HTTPS with temporary certificate, anonymous access rejected')
        yield bucket, dict(endpoint=f'https://{addr}/', bucket=bucket.name, region='eu-central-1',
                           access_key=access, secret_key=secret, prefix='Nibbly Test/Österreich + 1', path_style=True)
    finally:
        process.terminate()
        process.wait(timeout=10)


def exercise(site, bucket, settings, ini=None):
    root = site.root
    config = root/'admin/config.php'
    config.write_text(config.read_text()+"\ndefine('NIBBLY_SITE_DOMAIN','sample.invalid');")
    media = 'assets/documents/test.txt'
    (root/media).write_text(secrets.token_urlsafe(3 * 1024 * 1024))
    target = dict(id='s3local', type='s3', name='S3 local', enabled=True, settings=settings)
    path = root/'content/settings.json'
    write_json(path, {'backup':{'remote_targets':[target], 'enabled':True, 'cron_mode':'web',
                               'web_cron_token':'synthetic-only'}})
    client = Client(site.start(ini={'upload_max_filesize':'256M', 'post_max_size':'272M',
                                    'session.save_path':root.parent, **(ini or {})})).login()

    def api(action, ok=True, **args):
        status, reply = client.api(action, **args)
        assert status < 500 and reply['success'] == ok, (action, status, reply.get('error'), reply.get('message'))
        return reply.get('data')

    def inventory(profile):
        _, _, body = client.request('/admin/api.php?action=backup-remote-list&target_id=s3local&profile='+profile)
        reply = json.loads(body)
        assert reply['success'], reply.get('error')
        return {f['file']:f for f in reply['data']['files']}

    api('backup-test-remote', target_id='s3local')
    base = bucket/settings['prefix']
    assert len(list((base/'sample.invalid').glob('nibbly-remote-test-*.txt'))) == 1
    assert not inventory('full')
    status = api('backup-editorial-status')
    assert not status['destinations'] and len(status['targets']) == 1
    api('backup-editorial-settings', enabled='true', include_media='true', interval_days=1,
        daily=7, weekly=4, monthly=12, yearly=3, storage_limit_mb=100,
        destinations=json.dumps(list(status['targets'])))
    assert not inventory('editorial')
    print('PASS dashboard test, empty inventories')
    page = root/'content/pages/en_home.json'
    original = json.loads(page.read_text())
    document = (root/media).read_bytes()
    for profile, include in [('full',True), ('editorial',True), ('editorial',False)]:
        options = {} if profile == 'full' else dict(profile=profile, include_media=str(include).lower())
        name = api('create-site-backup', **options)['filename']
        local = root/'backups'/('' if profile == 'full' else 'editorial')/name
        remote = base/('sample.invalid' if profile == 'full' else status['folder'])/name
        args = dict(target_id='s3local', profile=profile, file=name)
        with zipfile.ZipFile(local) as z:
            assert (media in z.namelist()) == include
        digest = hashlib.sha256(local.read_bytes()).digest()
        api('backup-upload-remote', missing_only=1, **args)
        assert hashlib.sha256(remote.read_bytes()).digest() == digest
        entry = inventory(profile)[name]
        assert entry['size'] == local.stat().st_size and entry['profile'] == profile
        assert name not in inventory('editorial' if profile == 'full' else 'full')
        api('backup-upload-remote', False, missing_only=1, **args)
        api('backup-remote-import', False, **args)
        local.unlink()
        api('backup-remote-import', **args)
        assert hashlib.sha256(local.read_bytes()).digest() == digest
        if profile == 'full':
            full = name
        else:
            write_json(page, dict(original, title='New title'))
            (root/media).write_text('new content')
            preview = api('backup-restore-preview', pool_file=name)
            api('restore-site-backup', pool_file=name, restore_mode='editorial', confirmation=preview['confirmation'])
            assert json.loads(page.read_text()) == original
            assert (root/media).read_bytes() == (document if include else b'new content')
            (root/media).write_bytes(document)
        print('PASS', profile, 'media' if include else 'text', local.stat().st_size,
              'bytes, upload, inventory, duplicate protection, verified import')
    def cron():
        assert json.loads(client.request('/api/backup-cron.php?token=synthetic-only')[2])['success']

    cron()
    for profile, folder in [('full','sample.invalid'),('editorial',status['folder'])]:
        yearly, = (base/folder).glob('*-yearly*.zip')
        assert yearly.name in inventory(profile)
    before = sorted(base.rglob('*.zip'))
    cron()
    assert sorted(base.rglob('*.zip')) == before and len(before) == 5
    print('PASS both cron uploads, no duplicate run')
    saved = json.loads(path.read_text())
    saved['backup']['remote_targets'][0]['settings']['secret_key'] = 'incorrect'
    write_json(path, saved)
    api('backup-test-remote', False, target_id='s3local')
    failed = api('create-site-backup')['filename']
    failed_path = root/'backups'/failed
    before = hashlib.sha256(failed_path.read_bytes()).digest()
    api('backup-upload-remote', False, target_id='s3local', file=failed)
    assert hashlib.sha256(failed_path.read_bytes()).digest() == before
    assert not (base/'sample.invalid'/failed).exists()
    print('PASS incorrect S3 secret rejected, local copy preserved')
    write_json(page, dict(original, title='New title'))
    (root/media).unlink()
    api('restore-site-backup', pool_file=full, restore_mode='full')
    assert json.loads(page.read_text()) == original and (root/media).read_bytes() == document
    print('PASS full and both editorial restores from reimported ZIPs')


if __name__ == '__main__':
    os.environ['NO_PROXY'] = os.environ['no_proxy'] = '127.0.0.1,localhost'
    with tempfile.TemporaryDirectory(prefix='nb-s3-local-') as tmp:
        with local_s3(Path(tmp)) as (bucket, settings):
            site = Site(Path(tmp)/'web')
            try:
                exercise(site, bucket, settings, {k:Path(tmp)/'cert.pem' for k in ('curl.cainfo','openssl.cafile')})
            finally:
                site.close()
