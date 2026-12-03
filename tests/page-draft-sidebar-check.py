#!/usr/bin/env python3
"""Draft publication and inspector scrolling; isolated site only."""
import os, subprocess, tempfile
from support import Site, ROOT, write_json

with tempfile.TemporaryDirectory(prefix='nibbly-page-draft-') as folder:
    site = Site(folder)
    write_json(site.root / 'content/pages/en_services__test.json', {
        'page': 'en_services__test',
        'lang': 'en',
        'path': 'services/test',
        'title': 'Draft fixture',
        'siteId': 'draft-fixture',
        'nav': ['header'],
        'sections': [{'id': 'intro', 'type': 'text', 'content': '<p>Confidential draft body.</p>' * 70}],
    })
    write_json(site.root / 'content/menus.json', {
        'menus': {'header': {'label': {'en': 'Main'}, 'items': {'en': [{'type': 'page', 'page': 'services/test', 'label': 'Draft fixture'}]}}}
    })
    (site.root / 'draft-probe.php').write_text('''<?php
require 'admin/config.php'; require 'includes/search-helper.php'; require 'includes/menu-helpers.php';
header('Content-Type: application/json');
echo json_encode(['search' => nibblySearchIndexBuild(), 'menu' => getMenuItems('header', 'en', '', [])]);
''')
    site.start()
    try:
        subprocess.run(['node', str(ROOT / 'tests/page-draft-sidebar-check.js')], cwd=ROOT,
                       env=dict(os.environ, REVIEW_URL=f'http://127.0.0.1:{site.port}', REVIEW_PASSWORD=site.password),
                       check=True, timeout=100)
        assert list((site.root / 'backups').glob('en_services__test_*.json')), 'Saving must create backup'
    finally:
        site.close()
