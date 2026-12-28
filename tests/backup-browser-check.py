#!/usr/bin/env python3
"""Run the browser journey only against disposable synthetic data."""
import os
import subprocess
import tempfile
from pathlib import Path
from support import Site, ROOT, write_json

with tempfile.TemporaryDirectory(prefix="nb-backup-browser-") as tmp:
    site = Site(tmp)
    write_json(site.root/'content/menus.json', {'menus':{}})
    write_json(site.root/'content/settings.json', {'backup':{'remote_targets':[
        {'type':'webdav','id':'sample','name':'Local test','enabled':True,
         'settings':{'url':'http://127.0.0.1:1/store'}}]}})
    site.start(ini={'upload_max_filesize':'32M','post_max_size':'34M'})
    try:
        (site.root / 'server.log').unlink()
        subprocess.run(['node',str(ROOT/'tests/backup-browser-check.js')],check=True,timeout=100,
                       env=dict(os.environ, REVIEW_PASSWORD=site.password, REVIEW_ROOT=tmp,
                                REVIEW_URL=f'http://127.0.0.1:{site.port}'))
    finally:
        site.close()
