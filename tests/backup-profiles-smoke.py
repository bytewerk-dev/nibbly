#!/usr/bin/env python3
"""Offline API round trips. Optionally pass an actual 2.18.0 fixture ZIP as argv[1]."""
import fcntl
import hashlib
import io
import json
from pathlib import Path
import warnings
import random
import shutil
import struct
import subprocess
import sys
import tempfile
import time
import zipfile
import zlib
from support import Client, ROOT, Site, write_json

REF = 'f5980e0a1ff7f7ec68df4deda6b59becbbbd62cd'
MARKER = '.nibbly-editorial.json'
IMAGE = 'assets/images/art/photo.png'
ARTICLE = 'content/news/first.json'
META = 'content/media-meta.json'


def png():
    def chunk(name, data):
        return struct.pack('>I', len(data)) + name + data + struct.pack('>I', zlib.crc32(name + data))
    rng = random.Random(18)
    data = b''.join(b'\0' + rng.randbytes(1536) for _ in range(512))
    return (b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>2I5B', 512, 512, 8, 2, 0, 0, 0))
            + chunk(b'IDAT', zlib.compress(data)) + chunk(b'IEND', b''))


def start(site):
    site.start(ini={'upload_max_filesize':'32M', 'post_max_size':'34M'})
    # Keep the changing PHP log outside the synthetic webroot.
    (site.root / 'server.log').unlink()
    return Client(site).login()


def api(c, action, ok=True, **args):
    status, result = c.api(action, **args)
    assert result['success'] == ok, (action, status, result)
    return result['data'] if ok else result['message']


def upload(c, data, action='backup-restore-preview', **fields):
    body = b''
    for name, value in dict(action=action, csrf_token=c.csrf, **fields).items():
        body += f'--nb\r\nContent-Disposition: form-data; name="{name}"\r\n\r\n{value}\r\n'.encode()
    body += b'--nb\r\nContent-Disposition: form-data; name="backup_zip"; filename="renamed.zip"\r\n'
    body += b'Content-Type: application/zip\r\n\r\n' + data + b'\r\n--nb--\r\n'
    status, _, reply = c.request('/admin/api.php', body, headers={'Content-Type':'multipart/form-data; boundary=nb'})
    assert status < 500, reply[:300]
    return json.loads(reply)


def cli(root, *args):
    return subprocess.check_output(['php','cli/backup.php',*args], cwd=root, text=True)


def snapshot(root):
    return {str(p.relative_to(root)): hashlib.sha256(p.read_bytes()).hexdigest()
            for p in root.rglob('*') if p.is_file() and not p.is_relative_to(root/'backups')
            and p.suffix not in ('.lock','.log')}


def legacy(base):
    if len(sys.argv) > 1:
        data = Path(sys.argv[1]).read_bytes()
    else:
        if not (ROOT/'.git').exists() or subprocess.run(['git','cat-file','-e',REF],cwd=ROOT,stderr=subprocess.DEVNULL).returncode:
            print('SKIP 2.18.0 archive only: run directly in a checkout containing',REF)
            return
        old = base/'old'
        old.mkdir()
        archive = subprocess.check_output(['git','archive',REF], cwd=ROOT)
        subprocess.run(['tar','-xf','-','-C',old], input=archive, check=True)
        s = Site(base/'baseline')
        for folder in ('admin','includes','api','cli'):
            shutil.copytree(old/folder,s.root/folder,dirs_exist_ok=True)
        write_json(s.root/'content/pages/de_home.json', {'page':'de_home','title':'Alt','lang':'de'})
        (s.root/'.env').write_text('never')
        cli(s.root,'--action=run','--tier=manual','--skip-remote')
        data = next((s.root/'backups').glob('*.zip')).read_bytes()
    with zipfile.ZipFile(io.BytesIO(data)) as z:
        assert not z.testzip() and '.env' not in z.namelist() and 'assets/images/favicon.svg' in z.namelist()
    for mode in ('full','content'):
        s = Site(base/mode)
        css = s.root/'css/style.css'
        css.write_text('target')
        extra = s.root/'content/pages/en_extra.json'
        write_json(extra, {'title':'Extra'})
        try:
            c = start(s)
            result = upload(c,data,'restore-site-backup',restore_mode=mode)
            assert result['success'], result
            assert json.loads((s.root/'content/pages/de_home.json').read_text())['title']=='Alt'
            assert (css.read_text()=='target') == (mode=='content')
            assert extra.exists() == (mode=='full')
        finally:
            s.close()
    print('PASS 2.18.0 full + content, SHA256',hashlib.sha256(data).hexdigest())


def fixture(root):
    site = Site(root)
    config = root/'admin/config.php'
    config.write_text(config.read_text()+"\ndefine('NIBBLY_SITE_DOMAIN','sample.invalid');\n")
    write_json(root/'content/settings.json', {'backup':{'web_cron_token':'synthetic-only'}, 'modules':{'ai':False}})
    write_json(root/'content/pages/de_home.json', {'title':'Start','lang':'de','siteId':'home-de'})
    write_json(root/'content/pages/de_home__test.json', {'title':'Test','lang':'de','structure':{'parent':'home-de'}})
    write_json(root/'content/pages/en_private.json', {'title':'Private','visibility':{'passwordHash':'NEVER'}})
    write_json(root/'content/pages/footer.json', {'contact':{'phone':'123'}})
    write_json(root/'content/menus.json', {'menus':{'header':{'items':{'de':[{'uid':'m1','type':'page','page':'home/test'}]}}}})
    write_json(root/'content/people.json', {'people':[{'id':'p1','name':'Example'}]})
    write_json(root/'content/events.json', {'events':[{'id':'e1','date':'2026-01-15','title':{'en':'Event'}}]})
    write_json(root/ARTICLE, {'title':'Original','slug':'first','lang':'en','image':'/'+IMAGE})
    write_json(root/'content/news/second.json', {'title':'Zwei','slug':'second','lang':'de'})
    write_json(root/META, {'image':{'art/photo.png':{'ai':'generated'}},'image-trash':{'old.png':{'credit':'NEVER'}}})
    write_json(root/'content/project-files.json', {'paths':{'assets/images/local':'local'}})
    for name in ('mails','custom','ai-secrets','notification-history','forms/contact','newsletter/queue'):
        path = root/f'content/{name}.json'
        path.parent.mkdir(exist_ok=True)
        write_json(path, {'recipient':'NEVER'})
    (root/'en').mkdir()
    (root/'en/index.php').write_text('<img src="/assets/images/only-template.png">')
    for name in (IMAGE,'assets/images-originals/art/photo.png','assets/images-sizes/art/photo-320.png',
                 'assets/images/only-template.png','assets/images-trash/gone.png','assets/images/local/skip.png'):
        path = root/name
        path.parent.mkdir(parents=True,exist_ok=True)
        path.write_bytes(png())
    (root/'assets/documents/info.txt').write_text('Sample document')
    (root/'backups/old.zip').write_bytes(b'NEVER')
    (root/'assets/images/example.js').write_text('NEVER')
    return site


def archives(c, root):
    status = api(c,'backup-status')
    assert not status['enabled'] and not (root/'backups/editorial').exists()
    assert 'disabled' in cli(root,'--action=status')
    assert not json.loads(c.request('/api/backup-cron.php?token=synthetic-only')[2])['data']['status']['enabled']
    for options in ({'profile':'x'},{'include_media':'false'},{'profile':'editorial','include_media':'maybe'}):
        api(c,'backup-create-now',False,**options)
    files = []
    for options in ({},{'profile':'editorial'},{'profile':'editorial','include_media':'false'}):
        preview = api(c,'backup-preview',**options)
        started = time.monotonic()
        result = api(c,'create-site-backup',preview_revision=preview['revision'],**options)
        elapsed = time.monotonic()-started
        name = result['filename']
        files.append(name)
        path = root/'backups'/('editorial' if options else '')/name
        get = '/admin/api.php?action=download-site-backup&token='+result['token']+'&csrf_token='+c.csrf
        assert c.request(get)[2] == path.read_bytes() and c.request(get)[0]==403
        assert c.request('/'+str(path.relative_to(root)))[0] in (403,404)
        with zipfile.ZipFile(path) as z:
            payload = {i.filename:i.file_size for i in z.infolist() if not i.is_dir()
                       and i.filename not in (MARKER,'.nibbly-backup.json')}
            assert sum(g['count'] for g in preview['groups'].values()) == len(payload)
            assert sum(g['bytes'] for g in preview['groups'].values()) == sum(payload.values())
            assert not any(n.endswith('.zip') for n in payload)
            if options:
                manifest = json.loads(z.read(MARKER))
                assert set(manifest['files'])==set(payload)
                assert manifest['groups']==preview['groups'] and manifest['omitted']==1
                assert not any(b'NEVER' in z.read(n) for n in z.namelist())
                assert all(n.startswith(('content/','assets/')) for n in payload)
                assert ARTICLE in payload and 'content/menus.json' in payload
                assert not {'content/settings.json','content/users.json','content/project-files.json'} & payload.keys()
                for n in (IMAGE,META,'assets/images/only-template.png','assets/images-originals/art/photo.png',
                          'assets/images-sizes/art/photo-320.png','assets/documents/info.txt'):
                    assert (n in payload) == manifest['include_media']
                assert api(c,'backup-status')==status
            else:
                status = api(c,'backup-status')
                assert status['count']==1 and name.startswith('sample.invalid-backup-') and name.endswith('-manual.zip')
                baseline = result['size']
            print(name,len(payload),sum(payload.values()),result['size'],round(elapsed,3),round(100*(1-result['size']/baseline),2))
    assert api(c,'backup-create-now')['tier']=='manual'
    return files


def corruptions(c, data):
    with zipfile.ZipFile(io.BytesIO(data)) as archive:
        files = {n:archive.read(n) for n in archive.namelist()}
    for kind in ('site','format','profile','include_media','missing','extra','traversal','link','hash','schema','duplicate','collision','secret','type'):
        changed = dict(files)
        m = json.loads(files[MARKER])
        if kind in m: m[kind] = 'wrong'
        elif kind=='missing': del changed[ARTICLE]
        elif kind=='extra': changed['admin/config.php']=b'bad'
        elif kind=='traversal': changed['../evil']=b'bad'
        elif kind=='collision': changed[IMAGE.upper()]=files[IMAGE]
        elif kind=='hash': changed[ARTICLE]=files[ARTICLE].replace(b'Original',b'Modified')
        elif kind in ('schema','secret','type'):
            key = IMAGE if kind=='type' else ARTICLE
            changed[key] = {'schema':b'[]','secret':b'{"slug":"first","title":"A","token":"a"}','type':b'fake png'}[kind]
            m['files'][key].update(size=len(changed[key]),sha256=hashlib.sha256(changed[key]).hexdigest())
            m['groups'][m['files'][key]['group']]['bytes'] += len(changed[key])-len(files[key])
        changed[MARKER]=json.dumps(m).encode()
        out = io.BytesIO()
        with zipfile.ZipFile(out,'w',zipfile.ZIP_DEFLATED) as z:
            z.comment=b'nibbly-editorial/1'
            for name,value in changed.items():
                entry=zipfile.ZipInfo(name)
                if kind=='link' and name==ARTICLE: entry.external_attr=0o120777<<16
                z.writestr(entry,value)
            if kind=='duplicate':
                with warnings.catch_warnings():
                    warnings.filterwarnings('ignore', message='Duplicate name:')
                    z.writestr(ARTICLE,files[ARTICLE])
        result=upload(c,out.getvalue())
        assert not result['success'], kind
    assert not upload(c,b'corrupt')['success']
    assert not upload(c,data,'restore-site-backup',restore_mode='full')['success']


def restore(c, root, names):
    full, media, text = names
    pool = root/'backups/editorial'
    article = root/ARTICLE
    image = root/IMAGE
    original = article.read_bytes()
    write_json(article,{'slug':'first','title':'Changed'})
    write_json(root/'content/pages/en_extra.json',{'title':'New'})
    write_json(root/'content/news/later.json',{'title':'Later','slug':'later'})
    write_json(root/'content/mails.json',{'message':'New inquiry'})
    write_json(root/META,{'image':{'extra.png':{'ai':'modified'}},'image-trash':{'other.png':{}}})
    (root/'assets/images/extra.png').write_bytes(png())
    image.unlink()
    image.parent.rmdir()
    before = snapshot(root)
    preview = lambda: api(c,'backup-restore-preview',pool_file=text)
    confirm = lambda v,ok: api(c,'restore-site-backup',ok,pool_file=text,restore_mode='editorial',confirmation=v['confirmation'])
    assert IMAGE in preview()['missing']
    v=preview()
    other=Client(c.site).login()
    api(other,'restore-site-backup',False,pool_file=text,restore_mode='editorial',confirmation=v['confirmation'])
    before=snapshot(root)
    with (root/'backups/.backup.lock').open() as lock:
        fcntl.flock(lock,fcntl.LOCK_EX)
        confirm(v,False)
    v = preview()
    api(c,'backup-restore-cancel')
    confirm(v,False)
    v=preview()
    api(c,'restore-site-backup',False,pool_file=text,restore_mode='content',confirmation=v['confirmation'])
    api(c,'backup-restore-preview',False,pool_file=text,csrf_token='bad')
    v=preview()
    article.write_bytes(original)
    confirm(v,False)
    write_json(article,{'slug':'first','title':'Changed'})
    events=root/'content/events.json'
    event_bytes=events.read_bytes()
    write_json(events,{'events':[{'id':'e2'}]})
    conflict=preview()
    assert 'content/events.json' in conflict['conflicts'] and 'confirmation' not in conflict
    assert 'e2' in str(conflict['warnings'])
    events.write_bytes(event_bytes)
    corruptions(c,(pool/media).read_bytes())
    assert before==snapshot(root)
    template = root/'en/index.php'
    saved = template.read_bytes()
    template.write_text('Different template')
    api(c,'backup-restore-preview',False,pool_file=text)
    template.write_bytes(saved)
    saved = article.read_bytes()
    article.write_text('{')
    assert ARTICLE in api(c,'backup-create-now',False,profile='editorial')
    article.write_bytes(saved)
    v=api(c,'backup-preview',profile='editorial')
    article.write_bytes(original)
    api(c,'backup-create-now',False,profile='editorial',preview_revision=v['revision'])
    article.write_bytes(saved)
    # A changed but valid image is not touched by a text-only restore.
    image.parent.mkdir()
    image.write_bytes(png()+b'CHANGED')
    before=snapshot(root)
    v=preview()
    assert ARTICLE in v['changed'] and 'content/news/later.json' in v['only']
    safety=confirm(v,True)['safety']
    assert safety.endswith('-manual.zip')
    with zipfile.ZipFile(root/'backups'/safety) as copy:
        assert json.loads(copy.read(ARTICLE))['title']=='Changed'
        assert not any(n.startswith('backups/editorial/') or n.endswith('.zip') for n in copy.namelist())
    before[ARTICLE]=hashlib.sha256(original).hexdigest()
    assert before==snapshot(root)
    assert not preview()['changed'] and 'confirmation' not in preview()
    image.unlink()
    image.parent.rmdir()
    data=(pool/media).read_bytes()
    before=snapshot(root)
    v=upload(c,data)['data']
    assert IMAGE in v['new'] and not v['conflicts'],v
    assert snapshot(root)==before
    assert not upload(c,(pool/text).read_bytes(),'restore-site-backup',restore_mode='editorial',confirmation=v['confirmation'])['success']
    v=upload(c,data)['data']
    restored=upload(c,data,'restore-site-backup',restore_mode='editorial',confirmation=v['confirmation'])
    assert restored['success'] and restored['data']['extracted']==2, restored
    after=snapshot(root)
    assert after.pop(IMAGE)==hashlib.sha256(png()).hexdigest() and json.loads(article.read_bytes())['image']=='/'+IMAGE
    assert 'extra.png' in json.loads((root/META).read_bytes())['image']
    del before[META],after[META]
    assert before==after
    assert not list((root/'backups').glob('.restore-*'))
    # A missing marker must never waive the legacy page and core checks.
    for missing in ('route.php','content/pages/'):
        buf=io.BytesIO()
        with zipfile.ZipFile(root/'backups'/full) as original_zip, zipfile.ZipFile(buf,'w',zipfile.ZIP_DEFLATED) as incomplete:
            for n in original_zip.namelist():
                if not n.startswith(missing): incomplete.writestr(n,original_zip.read(n))
        assert not upload(c,buf.getvalue(),'restore-site-backup',restore_mode='full')['success']
    print('PASS preview, exclusions, stale, abort, scope hashes, both media modes, later records, upload, invalid archives')


def faults(site, names):
    root=site.root
    site.close()
    # Inject deterministic I/O faults only in disposable copies, never in the product.
    for name, file, old, new in [
        ('space','backup-editorial.php','$free = @disk_free_space(BACKUP_PATH);','$free = 0;'),
        ('safety','backup-archive.php',"$safety = backupCreate('manual', null, $full);","$safety = ['ok'=>false];"),
        ('rollback','restore-helper.php','$ok = $operation[',"""if (count($applied) === 2) throw new RuntimeException('injected');
            $ok = $operation["""),
        ('recovery','restore-helper.php','$ok = $operation[',"""if (count($applied) === 2) throw new RuntimeException('injected');
            $ok = $operation["""),
        ('limit','../admin/config.php','<?php',"<?php define('NIBBLY_RESTORE_MAX_MIB',1);")]:
        p=root/'includes'/file
        saved=p.read_text()
        assert old in saved
        patch = saved.replace(old,new,1)
        if name=='recovery':
            patch=patch.replace('@rename($old, $target)','false')
        p.write_text(patch)
        try:
            c=start(site)
            for record in ['first','second']:
                write_json(root/f'content/news/{record}.json',{'title':'changed','slug':record})
            (root/IMAGE).unlink(missing_ok=True)
            if (root/IMAGE).parent.exists(): (root/IMAGE).parent.rmdir()
            before=snapshot(root)
            if name in ('space','limit'):
                api(c,'backup-restore-preview',False,pool_file=names[1])
            else:
                v=api(c,'backup-restore-preview',pool_file=names[1])
                msg=api(c,'restore-site-backup',False,pool_file=names[1],restore_mode='editorial',confirmation=v['confirmation'])
                if name=='rollback': assert 'injected' in msg,msg
                if name=='recovery':
                    stage=next((root/'backups').glob('.restore-*'))
                    assert stage.name in msg and 'recovery.json' in msg,msg
                    mapping=json.loads((stage/'recovery.json').read_text())
                    assert mapping and ARTICLE in mapping,mapping
                    for filename,old in mapping.items():
                        (stage/old).replace(root/filename)
                    shutil.rmtree(stage)
            assert snapshot(root)==before and not (root/IMAGE).parent.exists()
            assert not list((root/'backups').glob('.restore-*'))
        finally:
            site.close()
            p.write_text(saved)
    print('PASS space, safety failure, rollback including new directory, manual recovery map, limit')



def editorial_zip(c,root,media):
    result=api(c,'create-site-backup',profile='editorial',include_media='true' if media else 'false')
    return root/'backups/editorial'/result['filename']


def exact(site):
    root=site.root
    c=start(site)
    text=editorial_zip(c,root,False)
    media=editorial_zip(c,root,True)
    page='content/pages/de_later.json'
    news='content/news/later.json'
    image='assets/images/later.png'
    private='content/pages/en_private.json'
    people='content/people.json'
    original=snapshot(root)
    write_json(root/page,{'title':'New'})
    write_json(root/news,{'title':'New','lang':'de','slug':'later'})
    write_json(root/private,{'title':'Now public'})
    write_json(root/people,{'people':[{'id':'p1','name':'Example'},{'id':'p2','name':'Later'},{'id':'p3','name':'Other'}]})
    write_json(root/ARTICLE,{'title':'Edited','lang':'en','slug':'first'})
    (root/image).write_bytes(png())
    meta=json.loads((root/META).read_text())
    meta['image']['later.png']={'credit':'Later'}
    meta['image-trash']['old.png']={'credit':'Private'}
    write_json(root/META,meta)
    before=snapshot(root)
    args=dict(pool_file=text.name,restore_strategy='exact')
    def preview():
        v=api(c,'backup-restore-preview',**args)
        assert v['exact'] and not v['conflicts'],v
        return v
    def apply(v,ok=True,**changes):
        fields=dict(**args,restore_mode='editorial',confirmation=v['confirmation'],confirm_exact='1')
        return api(c,'restore-site-backup',ok,**{**fields,**changes})
    basic=api(c,'backup-restore-preview',pool_file=text.name)
    assert basic['conflicts']==[people] and not basic['remove']
    v=preview()
    assert set(v['remove'])=={page,news} and v['replace_shared']==[people] and v['only']==[private],v
    assert all(key in str(v['warnings']) for key in ('p2','p3'))
    apply(v,False,confirm_exact='0')
    apply(v,False)
    apply(preview(),False,restore_strategy='additive')
    api(c,'backup-restore-preview',False,pool_file=text.name,restore_strategy='unknown')
    v=preview()
    write_json(root/page,{'title':'Different'})
    apply(v,False)
    write_json(root/page,{'title':'New'})
    assert snapshot(root)==before
    site.close()
    helper=root/'includes/restore-helper.php'
    saved=helper.read_text()
    helper.write_text(saved.replace('$applied[] = $target;',"""$applied[] = $target;
            if ($operation['new'] === null) throw new RuntimeException('after deletion');"""))
    try:
        c=start(site)
        rollback_before=snapshot(root)
        assert 'after deletion' in apply(preview(),False)
        assert snapshot(root)==rollback_before
    finally:
        site.close()
        helper.write_text(saved)
    c=start(site)
    before=snapshot(root)
    result=apply(preview())
    with zipfile.ZipFile(root/'backups'/result['safety']) as z:
        assert not z.testzip() and z.read(image)==png()
        assert all(path in z.namelist() for path in (page,news,people))
    after=snapshot(root)
    assert not {page,news} & after.keys()
    assert all(after[p]==original[p] for p in (ARTICLE,people))
    assert all(after[p]==before[p] for p in (META,image,private,'content/settings.json','content/users.json'))
    assert not preview().get('confirmation')
    args['pool_file']=media.name
    assert preview()['remove']==[image] and 'later.png' in str(preview()['warnings'])
    apply(preview())
    assert not (root/image).exists()
    assert json.loads((root/META).read_text())=={'image':{'art/photo.png':{'ai':'generated'}},'image-trash':meta['image-trash']}
    assert not preview().get('confirmation')
    (root/META).unlink()
    args['pool_file']=editorial_zip(c,root,True).name
    write_json(root/META,meta)
    (root/image).write_bytes(png())
    apply(preview())
    assert json.loads((root/META).read_text())=={'image-trash':meta['image-trash']}
    assert not (root/image).exists()
    # Deletion only, even when additive has nothing to apply.
    write_json(root/page,{'title':'Later'})
    v=preview()
    assert not v['new'] and not v['changed'] and v['remove']==[page],v
    assert apply(v)['extracted']==1 and not (root/page).exists()
    print('PASS exact mirror, stale plans, double consent, shared data, protection, media metadata, deletion-only and rollback')


def transfer(base):
    a=fixture(base/'staging')
    b=fixture(base/'live')
    try:
        for site,domain in [(a,'xyz.staging.invalid'),(b,'liveprojekt.invalid')]:
            config=site.root/'admin/config.php'
            config.write_text(config.read_text().replace('sample.invalid',domain))
        ca,cb=start(a),start(b)
        legacy=editorial_zip(ca,a.root,False).read_bytes()
        assert not upload(cb,legacy)['success']
        def project(c,key,ok=True):
            return api(c,'backup-editorial-settings',ok,project_id=key,enabled='false',include_media='true',
                       interval_days=1,daily=2,weekly=1,monthly=1,yearly=1,storage_limit_mb=20)
        project(ca,'../bad',False)
        sa=project(ca,'example-2026')
        assert not sa['enabled'] and upload(ca,legacy)['success']
        write_json(a.root/ARTICLE,{'title':'On staging','slug':'first','lang':'en'})
        data=editorial_zip(ca,a.root,True).read_bytes()
        assert not upload(cb,data)['success']
        project(cb,'different')
        mismatch=upload(cb,data)
        assert not mismatch['success'] and 'project' in mismatch['message'].lower()
        sb=project(cb,'example-2026')
        assert sa['folder']!=sb['folder'] and not upload(cb,legacy)['success']
        local=b.root/'content/settings.json'
        preserved=local.read_bytes()
        template=b.root/'includes/header.php'
        orig=template.read_bytes()
        template.write_bytes(orig+b' ')
        assert not upload(cb,data)['success']
        template.write_bytes(orig)
        v=upload(cb,data)['data']
        assert v and not v['conflicts'],v
        project(cb,'changed')
        assert not upload(cb,data,'restore-site-backup',restore_mode='editorial',confirmation=v['confirmation'])['success']
        project(cb,'example-2026')
        v=upload(cb,data)['data']
        assert upload(cb,data,'restore-site-backup',restore_mode='editorial',confirmation=v['confirmation'])['success']
        assert local.read_bytes()==preserved and (a.root/ARTICLE).read_bytes()==(b.root/ARTICLE).read_bytes()
        write_json(b.root/ARTICLE,{'title':'On live','slug':'first','lang':'en'})
        extra=a.root/'content/pages/en_later.json'
        write_json(extra,{'title':'Later'})
        data=editorial_zip(cb,b.root,False).read_bytes()
        v=upload(ca,data,restore_strategy='exact')['data']
        assert 'content/pages/en_later.json' in v['remove'],v
        assert upload(ca,data,'restore-site-backup',restore_mode='editorial',restore_strategy='exact',
                      confirm_exact=1,confirmation=v['confirmation'])['success']
        assert not extra.exists() and (a.root/ARTICLE).read_bytes()==(b.root/ARTICLE).read_bytes()
        assert project(ca,'')['folder']==sa['folder'] and not upload(ca,data)['success']
        print('PASS staging to live and back, project opt-in, changed IDs, template mismatch, separate remote folders')
    finally:
        a.close()
        b.close()



if __name__=='__main__':
    with tempfile.TemporaryDirectory(prefix='nb-profiles-') as tmp:
        base=Path(tmp)
        test=fixture(base/'mirror')
        try:
            exact(test)
        finally:
            test.close()
        transfer(base)
        legacy(base)
        site=fixture(base/'web')
        try:
            c=start(site)
            names=archives(c,site.root)
            restore(c,site.root,names)
            editor=Client(site).login('editor')
            api(editor,'backup-preview',False,profile='editorial')
            with (site.root/'backups/.backup.lock').open() as lock:
                fcntl.flock(lock,fcntl.LOCK_EX)
                api(c,'backup-create-now',False,profile='editorial')
            api(c,'backup-delete',pool_file='',file=names[2])
            assert not (site.root/'backups/editorial'/names[2]).exists()
            faults(site,names)
        finally:
            site.close()
