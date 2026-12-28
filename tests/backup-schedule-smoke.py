#!/usr/bin/env python3
"""Cron/CLI and pool separation with a loopback-only fake WebDAV receiver."""
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import fcntl
import json
from pathlib import Path
import subprocess
import tempfile
import threading
import zipfile
import io
from support import Client, Site, write_json

uploads = []


class Receiver(BaseHTTPRequestHandler):
    def do_PUT(self):
        data = self.rfile.read(int(self.headers['Content-Length']))
        with zipfile.ZipFile(io.BytesIO(data)) as archive:
            uploads.append((self.path,'.nibbly-editorial.json' in archive.namelist()))
        self.send_response(201)
        self.end_headers()

    def log_message(self,*args):
        pass


def test(site, port):
    root = site.root
    settings = root/'content/settings.json'
    target = {'type':'webdav','id':'sample','enabled':True,'name':'Fixture',
              'settings':{'url':f'http://127.0.0.1:{port}/store'}}
    write_json(settings,{'backup':{'enabled':True,'web_cron_token':'synthetic','cron_mode':'web',
                                  'remote_targets':[target]}})
    config = root/'admin/config.php'
    config.write_text(config.read_text()+"\ndefine('NIBBLY_SITE_DOMAIN','sample.invalid');")
    c = Client(site.start()).login()
    cron = lambda: json.loads(c.request('/api/backup-cron.php?token=synthetic')[2])
    full = lambda: list((root/'backups').glob('*.zip'))
    editorial = lambda: list((root/'backups/editorial').glob('*.zip'))
    def cli(*args, expected=0):
        proc = subprocess.run(['php','cli/backup.php',*args],cwd=root,text=True,capture_output=True)
        assert proc.returncode==expected,(proc.stdout,proc.stderr)
        return proc.stdout

    def php(code):
        return subprocess.check_output(['php','-r',"require 'includes/backup-helper.php';"+code],cwd=root,text=True)

    def plan(**changes):
        args = dict(enabled='true',include_media='false',interval_days=1,daily=2,weekly=1,monthly=1,yearly=1,
                    storage_limit_mb=12,webdav='')
        return c.api('backup-editorial-settings',**{**args,**changes})[1]

    assert not c.api('backup-editorial-status')[1]['data']['enabled']
    assert 'editorial' not in json.loads(settings.read_text())['backup']
    assert cron()['success'] and len(full())==1 and not editorial()
    assert uploads==[('/store/sample.invalid/'+full()[0].name,False)]
    cli('--action=run','--skip-remote')
    assert len(full())==2 and not editorial()
    cli('--action=run','--profile=unknown',expected=2)
    cli('--action=run','--profile=editorial','--tier=manual','--include-media=false')
    manual = editorial()[0]
    assert 'manual' in manual.name and 'text' in manual.name
    assert manual.name in cli('--action=list','--profile=editorial')
    assert manual.name not in cli('--action=list')
    cli('--action=upload-remote','--file='+manual.name,expected=2)
    assert not plan(webdav='sample')['success']
    status=plan()['data']
    assert status['enabled'] and not status['webdav']
    dest=next(iter(status['targets']))
    php("backupSaveConfig(['last_run'=>null]);")
    cli('--action=run')
    assert len(uploads)==2 and not uploads[-1][1] and len(editorial())==2
    assert 'yearly' in next(p.name for p in editorial() if p!=manual)
    previous = php("""
        $t = backupConfig()['remote_targets'][0];
        echo backupRevision([$t['id'],$t['settings']['url'],'',editorialSite()]);
    """)
    saved=json.loads(settings.read_text())
    saved['backup']['editorial'].pop('destinations')
    saved['backup']['editorial']['webdav']=previous
    write_json(settings,saved)
    assert c.api('backup-editorial-status')[1]['data']['destinations']==[dest]
    assert plan(webdav=dest,include_media='true')['success']
    php("backupSaveConfig(['last_run'=>null,'editorial'=>['last_run'=>'2000-01-01','last_joint_trigger'=>0]]);")
    result=cron()
    assert result['success'],result
    assert [m for _,m in uploads]==[False,False,False,True],uploads
    assert uploads[-1][0].startswith('/store/'+status['folder']+'/editorial-media-')
    counts=(len(full()),len(editorial()),len(uploads))
    assert cron()['success'] and counts==(len(full()),len(editorial()),len(uploads))
    with (root/'backups/.backup.lock').open() as lock:
        fcntl.flock(lock,fcntl.LOCK_EX)
        cli('--action=run',expected=3)
        assert c.request('/api/backup-cron.php?token=synthetic')[0]==423
    php("backupSaveConfig(['enabled'=>false,'editorial'=>['last_run'=>'2000-01-01','last_joint_trigger'=>0]]);")
    old=c.api('backup-status')[1]['data']
    assert cron()['success'] and c.api('backup-status')[1]['data']==old
    assert len(full())==counts[0] and len(editorial())==counts[1]+1
    assert json.loads(cli('--action=status','--profile=editorial'))['last_status']=='success'
    # Reschedule four days with a small local budget and no remote delivery.
    assert plan(webdav='',daily=1,weekly=0,monthly=0,yearly=0)['success']
    php("for ($i=1;$i<=4;$i++) backupWithLock(fn()=>editorialScheduledRun(time()+86400*$i,false));")
    assert len(editorial())==2 and manual.exists()
    daily=next(p for p in editorial() if p!=manual)
    with daily.open('ab') as archive:
        archive.write(b'X'*1100000)
    assert plan(storage_limit_mb=1)['success']
    cli('--action=prune','--profile=editorial')
    assert editorial()==[manual] and len(full())==counts[0]
    cli('--action=run','--tier=manual','--skip-remote')
    php("backupSaveConfig(['storage_limit_mb'=>1]);")
    cli('--action=prune')
    assert len(full())==1 and 'manual' in full()[0].name and editorial()==[manual]
    # Simulate incomplete local inventory, unrelated remote objects, manual files and another site.
    candidates = php("""
        $daily='sample.invalid-backup-2024-01-01_000000-daily.zip';
        $manual=str_replace('daily','manual',$daily);
        $foreign=str_replace('sample','other',$daily);
        $unknown=str_replace('daily','weekly',$daily);
        $partial=editorialList()[0]['file'];
        $deleted=[$daily,$manual,$foreign,$partial];
        $remote=array_map(fn($file)=>compact('file'),array_merge($deleted,[$unknown]));
        echo json_encode([backupRemotePruneCandidates([],$remote,$deleted),
            backupRemotePruneCandidates(backupListAll(),$remote,[]),
            backupRemotePruneCandidates(backupListAll(),$remote,$deleted)]);
    """)
    assert json.loads(candidates)==[[],[],['sample.invalid-backup-2024-01-01_000000-daily.zip']]
    print('PASS old CLI/web cron, full priority, intervals, no double start, lock, WebDAV opt-in/paths, separate budgets and prune')


with tempfile.TemporaryDirectory(prefix='nb-schedule-') as tmp:
    site=Site(Path(tmp))
    with ThreadingHTTPServer(('127.0.0.1',0),Receiver) as server:
        threading.Thread(target=server.serve_forever,daemon=True).start()
        try:
            test(site,server.server_address[1])
        finally:
            site.close()
            server.shutdown()
