#!/usr/bin/env python3
"""Browser check: list limits (min/max) and horizontal reordering in the visual editor. Requires Playwright/Chromium."""
import os
from pathlib import Path
import subprocess
import tempfile
from support import ROOT, Site, write_json

with tempfile.TemporaryDirectory(prefix="nibbly-list-limits-") as folder:
    site = Site(folder).start()
    write_json(site.root / "content/pages/en_limits.json", {
        "page": "en_limits", "lang": "en", "title": "Limits",
        "row": {"0": {"title": "Alpha"}, "1": {"title": "Beta"}}})
    (site.root / "en").mkdir(exist_ok=True)
    (site.root / "en/limits.php").write_text(
        "<?php $contentPage = 'en_limits'; $currentLang = 'en'; $currentPage = 'limits'; $basePath = '../';\n"
        "include __DIR__ . '/../includes/header.php'; require_once __DIR__ . '/../includes/content-loader.php'; ?>\n"
        "<main style=\"padding:120px 40px\"><div class=\"row\" style=\"display:flex;gap:24px\""
        "<?php echo editableListAttrs($contentPage, 'row', ['title' => 'New'], ['min' => 2, 'max' => 3]); ?>>\n"
        "<?php foreach (editableListItems($contentPage, 'row') as $i => $item): ?>"
        "<div class=\"cell\" style=\"width:220px;height:120px;border:1px solid #999;padding:12px\""
        "<?php echo editableListItemAttrs($contentPage, 'row', $i); ?>>"
        "<?php echo editableText($contentPage, \"row.$i.title\", 'Item'); ?></div>"
        "<?php endforeach; ?></div></main>\n"
        "<?php include __DIR__ . '/../includes/footer.php';\n")
    screenshots = Path(tempfile.mkdtemp(prefix="nibbly-browser-evidence-list-limits-"))
    try:
        environment = dict(os.environ, REVIEW_PASSWORD=site.password, REVIEW_ROOT=str(site.root),
                           REVIEW_URL=f"http://127.0.0.1:{site.port}", REVIEW_SCREENSHOTS=str(screenshots))
        subprocess.run(["node", str(ROOT / "tests/list-limits-check.js")], env=environment, cwd=ROOT, check=True, timeout=180)
    finally:
        print("Screenshots:", screenshots)
        site.close()
