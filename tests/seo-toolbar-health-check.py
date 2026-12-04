#!/usr/bin/env python3
"""Toolbar and page tools share rendered-heading checks; disposable data only."""
import os, subprocess, tempfile
from support import Site, ROOT

with tempfile.TemporaryDirectory(prefix='nibbly-seo-toolbar-') as folder:
    site = Site(folder)
    site.start()
    try:
        subprocess.run(['node', str(ROOT / 'tests/seo-toolbar-health-check.js')], cwd=ROOT,
                       env=dict(os.environ, REVIEW_URL=f'http://127.0.0.1:{site.port}', REVIEW_PASSWORD=site.password),
                       check=True, timeout=120)
    finally:
        site.close()
