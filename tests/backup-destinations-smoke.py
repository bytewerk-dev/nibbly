#!/usr/bin/env python3
"""Offline upload contracts. Redirect cURL and stub FTP/SSH only in a disposable copy."""
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import hashlib
import json
from pathlib import Path
import re
import subprocess
import tempfile
import threading
from urllib.parse import unquote
from support import Client, Site, write_json

requests = []
folders = {}
uploads = []
fail = set()


class Provider(BaseHTTPRequestHandler):
    protocol_version = 'HTTP/1.1'

    def receive(self):
        path = unquote(self.path)
        body = self.rfile.read(int(self.headers.get('Content-Length', 0)))
        requests.append((self.command, path))
        response = {}
        code = 200
        dest = None
        if '/files/upload' in path:
            dest = json.loads(self.headers['Dropbox-API-Arg'])['path']
        elif '/upload/drive/' in path:
            boundary = self.headers['Content-Type'].split('boundary=')[1].encode()
            parts = body.split(b'--' + boundary)
            assert parts[-1] == b'--'
            info = json.loads(parts[1].split(b'\r\n\r\n',1)[1])
            dest = folders[info['parents'][0]] + '/' + info['name']
            body = parts[2].split(b'\r\n\r\n',1)[1][:-2]
        elif 'googleapis.com/drive/' in path and self.command == 'POST':
            info = json.loads(body)
            new = 'folder' + str(len(folders))
            folders[new] = folders.get(info['parents'][0], '/drive') + '/' + info['name']
            response = {'id':new}
            if 'folder' in fail:
                response = {}
        elif 'googleapis.com/drive/' in path:
            response = {'files':[]}
        elif ':/content' in path:
            dest = path.split('approot:')[1].split(':/content')[0]
        elif '/bucket/' in path:
            assert hashlib.sha256(body).hexdigest() == self.headers['x-amz-content-sha256']
            dest = path.split('/bucket')[1]
        elif '/dav/' in path:
            dest = path.split('/dav',1)[1]
        elif '/oauth2/token' in path:
            response = {'access_token':'fresh','refresh_token':'rotated','expires_in':3600}
        elif '/create_folder_v2' not in path and not path.endswith('/children'):
            code = 400
        if dest:
            uploads.append((dest,hashlib.sha256(body).hexdigest()))
            if any(dest.startswith('/'+name+'/') for name in fail):
                code = 503
                response = {'error':'SYNTHETIC_PRIVATE_SERVICE_MESSAGE'}
        payload = json.dumps(response).encode()
        self.send_response(code)
        self.send_header('Content-Length',str(len(payload)))
        self.end_headers()
        self.wfile.write(payload)

    do_GET = do_PUT = do_POST = receive

    def log_message(self,*args):
        pass


def intercept(root, port):
    helper = root/'includes/backup-helper.php'
    src = helper.read_text()
    assert src.count('curl_init($url)') == 1
    src = src.replace('curl_init($url)', f"curl_init('http://127.0.0.1:{port}/' . $url)")
    src = re.sub(r'\b(ftp_|ssh2_)',r'mock_\1',src)
    helper.write_text(src + r"""
if (!defined('FTP_BINARY')) define('FTP_BINARY', 2);
function mock_capture($path,$local) {
    file_put_contents(__DIR__ . '/../../received.log',json_encode([$path,hash_file('sha256',$local)]) . "\n", FILE_APPEND);
    return true;
}
function mock_ftp_connect() { return (object)['dir'=>'','scheme'=>'ftp']; }
function mock_ftp_ssl_connect() { return (object)['dir'=>'','scheme'=>'ftps']; }
function mock_ftp_login() { return true; }
function mock_ftp_pasv() { return true; }
function mock_ftp_chdir($conn,$part) {
    $conn->dir = $part === '/' ? '' : $conn->dir . '/' . $part;
    return true;
}
function mock_ftp_put($conn,$name,$file) {
    return str_starts_with($conn->dir, '/'.$conn->scheme.'/') && mock_capture($conn->dir.'/'.$name,$file);
}
function mock_ftp_close() {}
function mock_ssh2_connect() { return true; }
function mock_ssh2_auth_password() { return true; }
function mock_ssh2_sftp() { return true; }
function mock_ssh2_sftp_mkdir($s,$path) { $GLOBALS['remote'] = $path; }
function mock_ssh2_scp_send($conn,$file,$path) {
    return dirname($path) === $GLOBALS['remote'] && mock_capture($path,$file);
}
""")


def exercise(site, port):
    root = site.root
    intercept(root, port)
    log = root.parent/'received.log'
    config = root/'admin/config.php'
    config.write_text(config.read_text()+"\ndefine('NIBBLY_SITE_DOMAIN','sample.invalid');")
    targets = []
    def add(kind, key, **settings):
        targets.append(dict(type=kind,id=key,name=key,enabled=True,settings=settings,last_status='old'))
    add('dropbox','drop',access_token='fake',path='/drop',app_key='test',refresh_token='initial')
    add('google_drive','drive',access_token='fake',folder_id='parent')
    add('onedrive','one',access_token='fake',folder_path='/one')
    add('s3','s3',access_key='test',secret_key='fake',bucket='bucket',path_style=True,
        endpoint='https://storage.invalid',prefix='s3')
    add('webdav','dav',url='https://storage.invalid/dav/dav')
    for protocol in ['ftp','ftps','sftp']:
        add('sftp' if protocol=='sftp' else 'ftp',protocol,host='storage.invalid',username='test',
            password='fake',remote_path='/'+protocol,ssl=protocol=='ftps')
    settings = root/'content/settings.json'
    write_json(settings,{'backup':{'remote_targets':targets}})
    client = Client(site.start()).login()
    (root/'server.log').unlink()

    def api(action,ok=True,**args):
        status,reply=client.api(action,**args)
        assert status<500 and reply['success']==ok and 'SYNTHETIC_PRIVATE' not in str(reply),reply
        return reply['data']

    def select(keys,ok=True,enabled='false'):
        return api('backup-editorial-settings',ok,enabled=enabled,include_media='true',interval_days=1,
                   daily=2,weekly=1,monthly=1,yearly=1,storage_limit_mb=20,destinations=json.dumps(keys))

    def verify(file,folder,expected):
        native = [tuple(json.loads(x)) for x in log.read_text().splitlines()] if log.exists() else []
        got = uploads+native
        digest = hashlib.sha256(file.read_bytes()).hexdigest()
        paths = {('/drive/nibbly Backups' if k=='drive' else '/'+k)+'/'+folder+'/'+file.name for k in expected}
        assert len(got)==len(paths) and {x[0] for x in got}==paths,got
        assert all(x[1]==digest for x in got)
        uploads.clear()
        log.unlink(missing_ok=True)

    assert 'remote_targets' not in api('load-settings')['backup']
    status=api('backup-editorial-status')
    folder=status['folder']
    keys={v:k for k,v in status['targets'].items()}
    assert len(keys)==8 and not status['destinations']
    name=api('create-site-backup',profile='editorial')['filename']
    file=root/'backups/editorial'/name
    send=lambda ok=True,**args:api('backup-upload-remote',ok,profile='editorial',file=name,**args)
    send(False)
    select(['drop'],False)
    assert not requests
    select(list(keys.values()))
    send()
    verify(file,folder,keys)
    assert api('backup-editorial-status')['targets']==status['targets']
    config=json.loads(settings.read_text())['backup']
    assert all(t['last_status']=='old' for t in config['remote_targets']) and 'last_run' not in config
    assert config['remote_targets'][0]['settings']['access_token']=='fresh'
    cli=['php','cli/backup.php','--action=upload-remote','--profile=editorial','--file='+name]
    subprocess.run(cli+['--target=ftp'],cwd=root,check=True,capture_output=True)
    verify(file,folder,['ftp'])
    fail.add('drop')
    result=send(False)
    assert len(result['results'])==8 and file.exists()
    verify(file,folder,keys)
    fail.clear()
    select([keys['drive']])
    fail.add('folder')
    send(False)
    assert not uploads
    fail.clear()
    send(False,target_id='dav')
    send()
    verify(file,folder,['drive'])
    select([keys['s3']])
    config['remote_targets'][3]['settings']['bucket']='other'
    data=json.loads(settings.read_text())
    data['backup']['remote_targets']=config['remote_targets']
    write_json(settings,data)
    send(False)
    select([keys['s3']],False)
    assert not uploads
    config['remote_targets'][3]['settings']['bucket']='bucket'
    write_json(settings,data)
    select(list(keys.values()),enabled='true')
    subprocess.run(['php','cli/backup.php','--action=run'],cwd=root,check=True,capture_output=True)
    scheduled=next(file.parent.glob('*-yearly-*.zip'))
    verify(scheduled,folder,keys)
    select([])
    send(False)
    assert not uploads and not log.exists()
    full=root/'backups'/api('create-site-backup')['filename']
    api('backup-upload-remote',False,profile='editorial',file=full.name)
    api('backup-upload-remote',False,file=name)
    select([keys['s3']])
    file.write_bytes(full.read_bytes())
    send(False)
    assert not uploads
    subprocess.run(['php','-r',"""require 'includes/backup-helper.php';
        foreach (backupConfig()['remote_targets'] as $t) {
            $r=backupRemoteUpload($argv[1],$t);
            if (!$r['ok']) throw new RuntimeException($r['message']);
        }""",str(full)],cwd=root,check=True)
    verify(full,'sample.invalid',keys)
    assert all(method!='DELETE' and '/delete' not in path for method,path in requests)
    print('PASS 8 destinations, manual/CLI/scheduled, ZIP digests, full paths, token rotation, no fallback or delete, opt-out and failures')


with tempfile.TemporaryDirectory(prefix='nb-destinations-') as tmp:
    site=Site(Path(tmp)/'web')
    with ThreadingHTTPServer(('127.0.0.1',0),Provider) as server:
        threading.Thread(target=server.serve_forever,daemon=True).start()
        try:
            exercise(site,server.server_address[1])
        finally:
            site.close()
            server.shutdown()
