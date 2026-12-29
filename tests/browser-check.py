#!/usr/bin/env python3
"""Optional UI checks. Requires a local Playwright/Chromium installation."""
import os
from pathlib import Path
import subprocess
import tempfile
import sys
import json
from support import ROOT, Site

with tempfile.TemporaryDirectory(prefix="nibbly-browser-review-") as folder:
    script = sys.argv[1] if len(sys.argv) > 1 else 'browser-check.js'
    limits = {'upload_max_filesize':'32M','post_max_size':'34M'} if script == 'responsive-check.js' else None
    site = Site(folder).start(ini=limits)
    if script in ('dashboard-feedback-check.js', 'notifications-browser-check.js'):
        (site.root / 'content/settings.json').write_text(json.dumps({
            'modules': {'ai': True}, 'email': {'method': 'smtp', 'smtpHost': 'smtp.example.invalid', 'recipientEmail': 'inbox@example.invalid'}
        }))
        (site.root / 'content/ai-settings.json').write_text(json.dumps({
            'enabled': True, 'provider': 'openai-compatible', 'allowLocalProvider': True,
            'providerCredentials': {'openai-compatible': {'apiKey': 'fixture', 'baseUrl': 'http://127.0.0.1:9'}}
        }))
    if script == 'icon-placement-check.js':
        (site.root / 'en').mkdir(exist_ok=True)
        (site.root / 'en/placements.php').write_text("""<?php
$contentPage = 'en_placements';
$currentLang = 'en';
$currentPage = 'placements';
$basePath = '../';
include __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/content-loader.php';
echo '<main class="main-content"><h1>Icon placements</h1>';
echo renderFeatureGrid($contentPage);
echo editableIcon($contentPage, 'standalone.icon', 'useanimations-mail');
echo '</main>';
include __DIR__ . '/../includes/footer.php';
""")
        (site.root / 'en/lazy.php').write_text("""<?php
$contentPage = 'en_lazy';
$currentLang = 'en';
$currentPage = 'lazy';
$basePath = '../';
include __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/content-loader.php';
echo '<main class="main-content"><h1>Lazy icons</h1><div id="lazy-card" data-nb-icon-host>';
echo renderIconSvg('useanimations-globe', 'width="48" height="48" aria-hidden="true"') . '</div></main>';
include __DIR__ . '/../includes/footer.php';
""")
        (site.root / 'content/pages/en_lazy.json').write_text(json.dumps({'page': 'en_lazy', 'lang': 'en', 'title': 'Lazy'}))
        mail = 'useanimations-mail'
        (site.root / 'content/pages/en_placements.json').write_text(json.dumps({
            'page': 'en_placements', 'lang': 'en', 'title': 'Placements', 'standalone': {'icon': mail},
            'features': {'items': [{'icon': mail, 'title': title, 'desc': title} for title in ['One', 'Two']]}}))
        library = json.loads((site.root / 'includes/default-iconset.json').read_text())[mail]
        library['svg'] = library['svg'].replace('data-nb-ua=', 'data-nb-play="click-replay" data-nb-reverse="true" data-nb-ua=')
        (site.root / 'content/settings').mkdir(exist_ok=True)
        (site.root / 'content/settings/iconset.json').write_text(json.dumps({mail: library}))
    if script == 'responsive-check.js':
        menu_page = site.root / 'content/pages/en_services__test.json'
        menu_content = json.loads(menu_page.read_text())
        menu_content['title'] = 'Leistungen für internationale Geschäftskunden'
        menu_page.write_text(json.dumps(menu_content))
        settings = json.loads((site.root / 'content/settings.json').read_text())
        settings['modules']['ai'] = True
        settings['email'] = {'method': 'smtp', 'smtpHost': 'smtp.example.invalid', 'recipientEmail': 'test@example.invalid', 'fromEmail': 'site@example.invalid', 'smtpPort': 587, 'smtpEncryption': 'tls'}
        (site.root / 'content/ai-settings.json').write_text(json.dumps({'enabled': True, 'provider': 'kie', 'baseUrl': 'https://api.kie.ai', 'apiKey': 'fixture-only', 'features': {'backendAssistant': False, 'seoTextGeneration': True, 'imageGeneration': True}}))
        settings['backup'] = {'remote_targets': [{'id': 'review-s3', 'type': 's3',
            'name': 'Website backup with a longer descriptive name', 'enabled': False,
            'settings': {'endpoint': 'https://storage.example.invalid', 'region': 'eu-west-1',
                         'bucket': 'website-archive', 'prefix': 'nibbly/production', 'access_key': 'fixture'}}]}
        (site.root / 'content/settings.json').write_text(json.dumps(settings))
    screenshots = Path(tempfile.mkdtemp(prefix="nibbly-browser-evidence-"))
    try:
        environment = dict(os.environ, REVIEW_PASSWORD=site.password,
                           REVIEW_URL=f"http://127.0.0.1:{site.port}", REVIEW_SCREENSHOTS=str(screenshots))
        if script == 'backup-tier-contrast-check.js':
            environment['REVIEW_SETTINGS'] = str(site.root / 'content/settings.json')
        if script == 'responsive-check.js':
            subprocess.run(['php','cli/backup.php','--action=run','--tier=manual','--skip-remote'],
                           cwd=site.root, check=True)
            environment['REVIEW_ARCHIVE'] = str(next((site.root/'backups').glob('*.zip')))
        subprocess.run(["node", str(ROOT / "tests" / script)], env=environment, cwd=ROOT, check=True, timeout=120)
    finally:
        print("Screenshots:", screenshots)
        site.close()
