#!/usr/bin/env python3
"""Offline upload and recovery contracts. Redirect cURL and stub FTP/SSH only in a disposable copy."""
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import hashlib
import json
from pathlib import Path
import re
import subprocess
import tempfile
import threading
from urllib.parse import unquote, parse_qs, urlsplit
from support import Client, Site, write_json

requests = []
folders = {}
onedrive_folders = {'root!id': '', 'existing!id': '/one'}
uploads = []
fail = set()
cloud_files = {}
objects = {}


class Provider(BaseHTTPRequestHandler):
    protocol_version = 'HTTP/1.1'

    def receive(self):
        path = unquote(self.path.replace('+', ' '))
        body = self.rfile.read(int(self.headers.get('Content-Length', 0)))
        requests.append((self.command, path))
        response = {}
        code = 200
        dest = None
        if '/files/list_folder' in path:
            folder = json.loads(body)['path']
            assert folder.startswith('/drop/')
            response = {'entries':[{'.tag':'file', 'name':name, 'size':len(data)}
                                   for name,data in self.files(folder)]}
        elif '/files/download' in path:
            name = json.loads(self.headers['Dropbox-API-Arg'])['path'].split('/')[-1]
            response = objects[json.loads(self.headers['Dropbox-API-Arg'])['path']]
        elif '/files/upload' in path:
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
        elif '?alt=media' in path:
            response = objects[list(objects)[int(path.split('/files/')[1].split('?')[0])]]
        elif 'googleapis.com/drive/' in path:
            if 'drive' not in cloud_files:
                response = {'files':[]}
            elif "mimeType='application/vnd.google-apps.folder'" in path:
                name = path.split("name='")[1].split("'")[0]
                parent = path.split("' in parents")[0].split("'")[-1]
                folder_path = folders.get(parent, '/drive')+'/'+name
                matches = [k for k,v in folders.items() if v == folder_path]
                response = {'files':[{'id':matches[-1]}] if matches else []}
            else:
                folder = folders[path.split("' in parents")[0].split("'")[-1]]
                response = {'files':[{'id':str(list(objects).index(folder+'/'+name)), 'name':name,'size':str(len(data))}
                                     for name,data in self.files(folder) if "name='" not in path or "name='"+name+"'" in path]}
        elif path.endswith('/special/approot'):
            assert self.command == 'GET' and self.headers['Authorization'] == 'Bearer fake'
            response = {'id':'root!id', 'folder':{}}
        elif path.endswith('/special/approot/children'):
            # OneDrive can reject the old unconditional create even without a 409.
            code, response = 400, {'error':{'code':'invalidRequest'}}
        elif '/me/drive/items/' in path:
            assert self.headers['Authorization'] == 'Bearer fake'
            parent, child = path.split('/me/drive/items/')[1].split('/', 1)
            if self.command == 'POST':
                assert child == 'children'
                info = json.loads(body)
                assert info['folder'] == {} and info['@microsoft.graph.conflictBehavior'] == 'fail'
                folder = onedrive_folders[parent] + '/' + info['name']
                if folder in onedrive_folders.values() or info['name'] == 'invalid':
                    code, response = 400, {'error':{'code':'invalidRequest'}}
                else:
                    item = 'folder!' + str(len(onedrive_folders))
                    onedrive_folders[item] = folder
                    code, response = 201, {'id':item, 'folder':{}}
                    if info['name'] in ('race400', 'race409'):
                        code, response = int(info['name'][-3:]), {'error':{'code':'conflict'}}
            elif self.command == 'GET':
                assert parent.endswith(':') and '/' not in child
                folder = onedrive_folders[parent[:-1]] + '/' + child
                item = next((k for k,v in onedrive_folders.items() if v == folder), None)
                if child == 'denied':
                    code, response = 403, {'error':{'code':'accessDenied'}}
                elif child == 'file':
                    response = {'id':'file!id', 'file':{}}
                elif item is None:
                    code, response = 404, {'error':{'code':'itemNotFound'}}
                else:
                    response = {'id':item, 'folder':{}}
            else:
                assert self.command == 'PUT' and parent.endswith(':') and re.fullmatch(r'[^/]+:/content', child)
                dest = onedrive_folders[parent[:-1]] + '/' + child.split(':/content')[0]
        elif '/children?' in path:
            response = {'value':[{'file':{'mimeType':'application/zip'},'name':name,'size':len(data)}
                                 for name,data in self.files(path.split('approot:')[1].split(':/children')[0])]}
        elif ':/content' in path and self.command == 'GET':
            assert self.headers.get('Authorization') == 'Bearer fake'
            code = 302
        elif path.startswith('/https://download.example.invalid/'):
            assert 'Authorization' not in self.headers
            response = objects[path.split('invalid',1)[1]]
        elif '/bucket/' in path and self.command == 'GET':
            if '?' in path:
                query = parse_qs(urlsplit(self.path).query)
                folder = query['prefix'][0].rstrip('/')
                more = 'continuation-token' not in query
                content = '<NextContinuationToken>token+2</NextContinuationToken>' if more else ''.join(
                    f'<Contents><Key>{folder}/{name}</Key><Size>{len(data)}</Size></Contents>'
                    for name,data in self.files('/'+folder))
                response = ('<ListBucketResult xmlns="http://s3.amazonaws.com/doc/2006-03-01/"><IsTruncated>'
                    +str(more).lower()+'</IsTruncated>'+content+'</ListBucketResult>').encode()
            else:
                response = objects[path.split('/bucket')[1]]
        elif self.command == 'PROPFIND':
            assert self.headers['Depth'] == '1'
            folder = path.split('/dav',1)[1].rstrip('/')
            content = ''.join(f'<d:response><d:href>/dav{folder}/{name}</d:href><d:propstat>'
                f'<d:prop><d:getcontentlength>{len(data)}</d:getcontentlength></d:prop>'
                '<d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>' for name,data in self.files(folder))
            code = 207
            response = ('<d:multistatus xmlns:d="DAV:"><d:response><d:href>/dav'+folder+'/</d:href></d:response>'
                        +content+'</d:multistatus>').encode()
        elif '/dav/' in path and self.command == 'GET':
            response = objects[path.split('/dav',1)[1]]
        elif '/bucket/' in path:
            assert hashlib.sha256(body).hexdigest() == self.headers['x-amz-content-sha256']
            dest = path.split('/bucket')[1]
        elif '/dav/' in path:
            dest = path.split('/dav',1)[1]
        elif '/oauth2/token' in path:
            response = {'access_token':'fresh','refresh_token':'rotated','expires_in':3600}
        elif '/create_folder_v2' not in path:
            code = 400
        if dest:
            objects[dest] = body
            key = dest.split('/')[1]
            if key in ['one','drive','drop'] and '/sample.invalid/' in dest:
                cloud_files[key] = {dest.split('/')[-1]:body}
            uploads.append((dest,hashlib.sha256(body).hexdigest()))
            if any(dest.startswith('/'+name+'/') for name in fail):
                code = 503
                response = {'error':'SYNTHETIC_PRIVATE_SERVICE_MESSAGE'}
        payload = response if isinstance(response,bytes) else json.dumps(response).encode()
        self.send_response(code)
        if code == 302:
            scheme = 'http' if 'insecure' in fail else 'https'
            self.send_header('Location',scheme+'://download.example.invalid'+path.split('approot:')[1].split(':/content')[0])
        self.send_header('Content-Length',str(len(payload)))
        self.end_headers()
        self.wfile.write(payload)

    def files(self,folder):
        return [(k.split('/')[-1],data) for k,data in objects.items() if k.rsplit('/',1)[0] == folder]

    do_GET = do_PUT = do_POST = do_PROPFIND = receive

    def log_message(self,*args):
        pass


def intercept(root, port):
    helper = root/'includes/backup-helper.php'
    src = helper.read_text()
    assert src.count('curl_init($url)') == 1
    src = src.replace('curl_init($url)', f"curl_init('http://127.0.0.1:{port}/' . $url)")
    src = re.sub(r'\b(ftp_|ssh2_)',r'mock_\1',src)
    storage = root/'includes/backup-storage.php'
    storage.write_text(storage.read_text().replace('ssh2_sftp_', 'mock_ssh2_sftp_').replace(
        "'ssh2.sftp://' . (int)$sftp . $path", "$path"))
    helper.write_text(src + r"""
if (!defined('FTP_BINARY')) define('FTP_BINARY', 2);
function mock_store($path) { return __DIR__.'/../../store/'.ltrim($path,'/'); }
function mock_ftp_nlist($conn) { return scandir(mock_store($conn->dir)); }
function mock_ftp_size($conn,$name) { return filesize(mock_store($conn->dir.'/'.$name)); }
function mock_ftp_mdtm() { return -1; }
if (!defined('FTP_FINISHED')) { define('FTP_FINISHED',1); define('FTP_MOREDATA',2); }
function mock_ftp_nb_fget($conn,$stream,$name) {
    $in = fopen(mock_store($conn->dir.'/'.$name),'rb');
    stream_copy_to_stream($in,$stream);
    fclose($in);
    return FTP_MOREDATA;
}
function mock_ftp_nb_continue() { return FTP_FINISHED; }
function mock_ssh2_sftp_realpath($sftp,$dir) { return realpath(mock_store($dir)); }
function mock_ssh2_sftp_lstat($sftp,$path) { return lstat($path); }
function mock_capture($path,$local) {
    @mkdir(dirname(mock_store($path)),0700,true);
    copy($local,mock_store($path));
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
    def graph_creates():
        return [path for method,path in requests if method=='POST' and 'graph.microsoft.com/' in path]
    assert len(graph_creates()) == len(folder.split('/'))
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
    assert len(graph_creates()) == len(folder.split('/')), 'Repeated upload recreated OneDrive folders'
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
    subprocess.run(['php','-r',"""require 'includes/backup-helper.php';
        foreach (array_slice(backupConfig()['remote_targets'],0,3) as $t) {
            $list = backupRemoteList($t);
            if (!$list['ok'] || array_column($list['files'],'file') !== [basename($argv[1])]) {
                throw new RuntimeException($t['type'].' list failed');
            }
            $r = backupRemoteDownload(basename($argv[1]),$t,'received.zip');
            if (!$r['ok'] || hash_file('sha256','received.zip') !== hash_file('sha256',$argv[1])) {
                throw new RuntimeException($t['type'].' '.$r['message']);
            }
            unlink('received.zip');
        }""",str(full)],cwd=root,check=True)
    select(list(keys.values()))
    for archive,profile in [(full,'full'),(scheduled,'editorial')]:
        expected = archive.read_bytes()
        for key in keys:
            query = '/admin/api.php?action=backup-remote-list&target_id='+key+'&profile='+profile
            result = json.loads(client.request(query)[2])
            assert result['success'],(key,result)
            matches = [f for f in result['data']['files'] if f['file']==archive.name]
            assert len(matches)==1 and matches[0]['profile']==profile and matches[0]['size']==len(expected),(key,result)
            if profile=='editorial': assert matches[0]['include_media']
            archive.unlink()
            api('backup-remote-import',target_id=key,profile=profile,file=archive.name)
            assert archive.read_bytes()==expected
            api('backup-remote-import',False,target_id=key,profile=profile,file=archive.name)
            api('backup-upload-remote',False,target_id=key,profile=profile,file=archive.name,missing_only=1)
            assert archive.read_bytes()==expected
    print('PASS 16 inventory and import round trips, both pools, no overwrite or duplicate uploads')
    select([])
    assert not json.loads(client.request('/admin/api.php?action=backup-remote-list&target_id=dav&profile=editorial')[2])['success']
    api('backup-remote-import',False,profile='editorial',file=scheduled.name,target_id='dav')
    fail.add('insecure')
    subprocess.run(['php','-r',"""require 'includes/backup-helper.php';
        $r = backupRemoteDownload($argv[1],backupRemoteTargetById('one'),'received.zip');
        if ($r['ok'] || file_exists('received.zip') || $r['message'] !== 'Invalid OneDrive download redirect.') exit(1);
        """,full.name],cwd=root,check=True)
    assert not any('http://download.example.invalid' in path for _,path in requests)
    print('PASS simulated cloud lists, download digests and OneDrive redirect without bearer token')
    before = len(graph_creates())
    api('backup-test-remote', target_id='one')
    assert len(graph_creates()) == before
    assert len(uploads) == 1 and uploads[0][0].startswith('/one/sample.invalid/nibbly-remote-test-')
    assert not list((root/'backups').glob('nibbly-remote-test-*'))
    print('PASS OneDrive dashboard connection test reuses the full backup folder')

    def check_folder(path, expected, creates):
        before = len(graph_creates())
        result = subprocess.run(['php','-r',"""require 'includes/backup-helper.php';
            try { echo backupRemoteEnsureOneDriveFolder('fake', $argv[1]); }
            catch (RuntimeException $e) { echo $e->getCode() ?: $e->getMessage(); }
            """, path],cwd=root,check=True,capture_output=True,text=True)
        if expected is None:
            item = next(k for k,v in onedrive_folders.items() if v == '/' + path)
            expected = 'https://graph.microsoft.com/v1.0/me/drive/items/' + item.replace('!', '%21')
        assert result.stdout == expected, (path, result.stdout)
        assert len(graph_creates()) == before + creates, path

    for path in ['one/0/Test & Prüfung', 'one/race400', 'one/race409']:
        check_folder(path, None, path.count('/'))
        check_folder(path, None, 0)
    check_folder('one/denied', '403', 0)
    check_folder('one/file', 'Invalid OneDrive folder.', 0)
    check_folder('one/invalid', '400', 1)
    check_folder('one/../other', 'Invalid OneDrive folder path.', 0)
    print('PASS OneDrive existing and nested folders, repeated uploads, conflicts, failed creation and denied access')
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
