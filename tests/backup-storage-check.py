"""Synthetic WebDAV server, scheduled failover, import guards and actual dashboard transfers."""
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import json
import os
from pathlib import Path
import subprocess
import tempfile
import threading
from support import Client, ROOT, Site, write_json

store = {}
writes = []
fail = set()


class Dav(BaseHTTPRequestHandler):
    def reply(self, body=b'', status=200):
        self.send_response(status)
        self.send_header('Content-Length', str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def do_PUT(self):
        target = self.path.split('/')[1]
        writes.append(target)
        data = self.rfile.read(int(self.headers['Content-Length']))
        if target in fail:
            return self.reply(b'PRIVATE ERROR', 503)
        store[self.path] = data
        self.reply()

    def do_PROPFIND(self):
        self.rfile.read(int(self.headers['Content-Length']))
        if self.path.startswith('/fault/'):
            return self.reply(b'PRIVATE ERROR',503)
        items = [f'<response><href>{self.path}</href></response>']
        for path, data in store.items():
            if path.startswith(self.path):
                items.append(f'<response><href>{path}</href><propstat><prop><getcontentlength>{len(data)}</getcontentlength>'
                             '</prop><status>HTTP/1.1 200 OK</status></propstat></response>')
        self.reply(('<multistatus xmlns="DAV:">'+''.join(items)+'</multistatus>').encode(),207)

    def do_GET(self):
        self.reply(store[self.path])

    def log_message(self,*args):
        pass


def exercise(site, port):
    root = site.root
    cfg = root/'admin/config.php'
    cfg.write_text(cfg.read_text()+"\ndefine('NIBBLY_SITE_DOMAIN','sample.invalid');")
    targets = [dict(id=k,type='webdav',name=k,enabled=True,settings=dict(url=f'http://127.0.0.1:{port}/{k}'))
               for k in ['a','b','c']]
    settings = root/'content/settings.json'
    write_json(settings, dict(backup=dict(remote_targets=targets)))
    client = Client(site.start()).login()
    (root/'server.log').unlink()

    def api(action,ok=True,**args):
        status,body = client.api(action,**args)
        assert status<500 and body['success']==ok, (action,body)
        return body['data']

    def status():
        return json.loads(settings.read_text())['backup']

    keys = {v:k for k,v in api('backup-editorial-status')['target_ids'].items()}
    assert set(keys)==set('abc')
    def policy(editorial,mode,primary='b',reserve='a',ok=True):
        if editorial:
            args = dict(enabled='true',include_media='false',interval_days=1,daily=30,weekly=0,
                        monthly=0,yearly=0,storage_limit_mb=200,destinations=json.dumps(list(keys.values())))
            primary,reserve = keys.get(primary,primary),keys.get(reserve,reserve)
        else:
            args = dict(enabled='true',retention_daily=30)
        args['delivery'] = json.dumps(dict(mode=mode,primary=primary,reserve=reserve))
        api('backup-editorial-settings' if editorial else 'backup-update-settings',ok,**args)

    for editorial in (False,True):
        policy(editorial,'bogus',ok=False)
        policy(editorial,'fallback',reserve='b',ok=False)
        policy(editorial,'fallback',primary='unselected',ok=False)
        days = 0
        for mode,failed,expected,state in [
            ('all','','abc','success'),('local','','','success'),('fallback','','b','success'),
            ('fallback','b','ba','warning'),('fallback','ba','ba','error')]:
            policy(editorial,mode)
            days += 1
            fail.update(failed)
            writes.clear()
            fn = 'editorialScheduledRun($now,true)' if editorial else 'backupRun($now,"daily",true)'
            subprocess.run(['php','-r',f"""require 'includes/backup-helper.php';
                $now = time()+86400*{days};
                backupWithLock(fn()=>{fn});"""],cwd=root,check=True)
            data = status()['editorial'] if editorial else status()
            if not editorial and state=='success' and 'Recover ' in data['last_message']: state='warning'
            assert writes==list(expected) and data['last_status']==state,(writes,data['last_message'])
            assert 'PRIVATE ERROR' not in data['last_message']
            fail.clear()
        policy(editorial,'local')
    assert status()['delivery']['mode']==status()['editorial']['delivery']['mode']=='local'
    print('PASS both policies, default replication, local only, primary, failover, double outage, invalid choices')
    policy(False,'fallback')
    api('backup-update-settings',cron_mode='web')
    token = api('backup-status')['web_cron_token']
    fail.update(['a','b'])
    writes.clear()
    response = client.request('/api/backup-cron.php?token='+token)
    assert response[0]==500 and not json.loads(response[2])['success'] and b'PRIVATE ERROR' not in response[2]
    assert writes==['b','a']
    writes.clear()
    command = ['php','cli/backup.php','--action=run','--tier=manual']
    proc = subprocess.run(command,cwd=root,capture_output=True)
    assert proc.returncode==1 and writes==['b','a'], proc.stderr
    fail.remove('a')
    writes.clear()
    proc = subprocess.run(command,cwd=root,capture_output=True)
    assert proc.returncode==0 and writes==['b','a'], proc.stderr
    fail.clear()
    policy(False,'local')
    print('PASS web cron and CLI report failure after both targets fail, success on fallback')
    store.clear()
    writes.clear()
    for path in (root/'backups').rglob('*.zip'):
        path.unlink()
    full = api('create-site-backup')['filename']
    text = api('create-site-backup',profile='editorial',include_media='false')['filename']
    files = [root/'backups'/full,root/'backups/editorial'/text]
    folder = api('backup-editorial-status')['folder']
    for path,profile,directory in zip(files,['full','editorial'],['sample.invalid',folder]):
        fields = dict(profile=profile,file=path.name,target_id='a')
        api('backup-upload-remote',False,missing_only='1',target_revision='obsolete',**fields)
        api('backup-upload-remote',missing_only='1',**fields)
        item = '/a/'+directory+'/'+path.name
        original = store[item]
        assert original==path.read_bytes()
        path.unlink()
        for bad in [b'corrupt', b'0'*len(original), files[1].read_bytes() if profile=='full' else store['/a/sample.invalid/'+full]]:
            store[item] = bad
            api('backup-remote-import',False,**fields)
            assert not path.exists() and not list(path.parent.glob('.restore-*'))
        store[item] = original
        path.symlink_to(settings)
        api('backup-remote-import',False,**fields)
        assert path.is_symlink()
        path.unlink()
        api('backup-remote-import',False,**dict(fields,file='../'+path.name))
        api('backup-remote-import',False,**dict(fields,profile='invalid'))
        assert client.request('/admin/api.php',dict(fields,action='backup-remote-import'))[0] == 403
    assert writes==['a','a']
    print('PASS manual override, corrupt and wrong-profile ZIPs, partial cleanup, symlink, traversal, CSRF')
    targets.append(dict(id='fault',type='webdav',name='fault',enabled=True,
                        settings=dict(url=f'http://127.0.0.1:{port}/fault')))
    api('backup-update-settings',remote_targets=json.dumps(targets))
    subprocess.run(['node',str(ROOT/'tests/backup-storage-check.js')],cwd=ROOT,timeout=100,check=True,
                   env=dict(os.environ,REVIEW_URL=f'http://127.0.0.1:{site.port}',REVIEW_PASSWORD=site.password,
                            REVIEW_ROOT=str(root),REVIEW_FULL=full,REVIEW_TEXT=text))
    assert writes==['a','a','b','b','c'],writes
    assert files[0].read_bytes()==store['/a/sample.invalid/'+full]
    assert files[1].read_bytes()==store['/a/'+folder+'/'+text]


with tempfile.TemporaryDirectory(prefix='nb-storage-') as tmp:
    site = Site(Path(tmp)/'web')
    with ThreadingHTTPServer(('127.0.0.1',0),Dav) as server:
        threading.Thread(target=server.serve_forever,daemon=True).start()
        try:
            exercise(site,server.server_address[1])
        finally:
            site.close()
            server.shutdown()
