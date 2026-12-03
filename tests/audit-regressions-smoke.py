#!/usr/bin/env python3
"""Offline regression suite for audit findings (B-01..B-21, V-04) in disposable sites."""
import json
import os
from pathlib import Path
import subprocess
import tempfile
import time
import traceback
import urllib.parse
import zipfile
from support import Client, Site, write_json


def run_php(root, code, args=(), check=True):
    """Run an inline PHP snippet inside a disposable site root."""
    return subprocess.run(
        ["php", "-d", "display_errors=1", "-d", "error_reporting=E_ALL", "-r", code, *args],
        cwd=root,
        capture_output=True,
        text=True,
        check=check,
    )


def header_map(headers):
    """Return lowercase header lookup map."""
    return {k.lower(): v for k, v in headers.items()}


def test_b01_draft_page_404_complete_html(site):
    """B-01: Guest request to published:false draft page returns complete 404 HTML without recursion."""
    write_json(
        site.root / "content/pages/en_draft-audit.json",
        {
            "page": "en_draft-audit",
            "path": "draft-audit",
            "lang": "en",
            "title": "Secret Draft Title B01",
            "published": False,
            "sections": [{"id": "intro", "type": "text", "content": "<p>DRAFT_SECRET_TEXT_B01</p>"}],
        },
    )
    (site.root / "en").mkdir(exist_ok=True)
    write_json(
        site.root / "content/pages/en_draft-tpl.json",
        {
            "page": "en_draft-tpl",
            "path": "draft-tpl",
            "lang": "en",
            "title": "Secret Template Draft B01",
            "published": False,
            "sections": [],
        },
    )
    (site.root / "en/draft-tpl.php").write_text(
        "<?php\n$contentPage = 'en_draft-tpl';\n$currentLang = 'en';\n$currentPage = 'draft-tpl';\n"
        "$basePath = '../';\ninclude __DIR__ . '/../includes/header.php';\n"
        "echo '<main>TEMPLATE_DRAFT_SECRET_B01</main>';\ninclude __DIR__ . '/../includes/footer.php';\n",
        encoding="utf-8",
    )

    guest = Client(site)
    for path, secret in (
        ("/draft-audit", b"DRAFT_SECRET_TEXT_B01"),
        ("/en/draft-tpl", b"TEMPLATE_DRAFT_SECRET_B01"),
    ):
        status, _, body = guest.request(path)
        assert status == 404, f"{path}: expected 404, got {status}"
        assert len(body) > 500, f"{path}: truncated 404 body ({len(body)} bytes)"
        assert b"</html>" in body.lower(), f"{path}: missing closing </html>"
        assert secret not in body, f"{path}: draft content leaked"
        assert b"Fatal error" not in body and b"Maximum function nesting" not in body, f"{path}: PHP error in 404"


def test_b02_form_tel_validation(site):
    """B-02: nibblyFormValidateSubmission rejects quotes and angle brackets in tel fields."""
    php = (
        "require 'includes/forms.php';"
        "$form = ['fields' => [['key' => 'phone', 'type' => 'tel', 'label' => 'Phone', 'required' => false]]];"
        "$_POST = ['phone' => $argv[1]];"
        "[$errors, $values] = nibblyFormValidateSubmission($form, 'en');"
        "echo json_encode(['errors' => $errors, 'values' => $values]);"
    )
    for bad in ('+43 "12345', '+43 <script>alert(1)</script>', '12345"'):
        res = json.loads(run_php(site.root, php, args=(bad,)).stdout)
        assert res["errors"], f"Invalid tel value was accepted: {bad!r}"
    for good in ("+43 1 555 0199", ""):
        res = json.loads(run_php(site.root, php, args=(good,)).stdout)
        assert not res["errors"], f"Valid tel value was rejected: {good!r} -> {res['errors']}"


def test_b03_router_blocks_sensitive_files_and_scripts(site):
    """B-03: Built-in router returns 403 for /local-only/*, *.orig, *.bak and 404 for dashboard script fragments."""
    (site.root / "local-only").mkdir(exist_ok=True)
    (site.root / "local-only/test.txt").write_text("local secret", encoding="utf-8")
    (site.root / "admin/dashboard.php.orig").write_text("orig secret", encoding="utf-8")
    (site.root / "site.bak").write_text("bak secret", encoding="utf-8")
    (site.root / "admin/settings.bak").write_text("admin bak secret", encoding="utf-8")

    guest = Client(site)
    for path in ("/local-only/test.txt", "/admin/dashboard.php.orig", "/site.bak", "/admin/settings.bak"):
        status, _, _ = guest.request(path)
        assert status == 403, f"{path}: expected 403, got {status}"

    status, _, _ = guest.request("/admin/dashboard/scripts/page-directory.php")
    assert status == 404, f"Direct dashboard script returned {status}, expected 404"


def test_b04_content_restore_creates_safety_backup_first(site):
    """B-04: restore-site-backup with restore_mode=content creates a pre-restore safety ZIP before extracting."""
    admin = Client(site).login()
    page_path = site.root / "content/pages/en_home.json"
    write_json(
        page_path,
        {
            "page": "en_home",
            "lang": "en",
            "title": "Before Backup Marker B04",
            "sections": [{"id": "intro", "type": "text", "content": "<p>Baseline B04</p>"}],
        },
    )
    status, created = admin.api("create-site-backup")
    assert status == 200 and created["success"], created
    source_zip = created["data"]["filename"]

    write_json(
        page_path,
        {
            "page": "en_home",
            "lang": "en",
            "title": "Pre-Restore Content B04",
            "sections": [{"id": "intro", "type": "text", "content": "<p>Pre-restore content to preserve B04</p>"}],
        },
    )
    existing_zips = set((site.root / "backups").glob("*.zip"))
    status, restored = admin.api("restore-site-backup", pool_file=source_zip, restore_mode="content")
    assert status == 200 and restored["success"], restored
    assert json.loads(page_path.read_text())["title"] == "Before Backup Marker B04"

    new_zips = sorted(set((site.root / "backups").glob("*.zip")) - existing_zips)
    assert len(new_zips) == 1, f"Expected 1 pre-restore safety backup ZIP, found {new_zips}"
    with zipfile.ZipFile(new_zips[0]) as archive:
        saved_page = json.loads(archive.read("content/pages/en_home.json"))
        assert saved_page["title"] == "Pre-Restore Content B04", saved_page


def test_b05_news_seo_exclusions(site):
    """B-05: News post with hidden:false and seo exclusions is omitted from sitemap.xml and search index."""
    write_json(
        site.root / "content/news/2026-03-01-public-news.json",
        {
            "id": "2026-03-01-public-news",
            "slug": "public-news",
            "lang": "en",
            "title": "Public News Item",
            "date": "2026-03-01",
            "hidden": False,
            "content": "<p>Public story</p>",
        },
    )
    write_json(
        site.root / "content/news/2026-03-02-unlisted-news.json",
        {
            "id": "2026-03-02-unlisted-news",
            "slug": "unlisted-news",
            "lang": "en",
            "title": "Unlisted News Item",
            "date": "2026-03-02",
            "hidden": False,
            "seo": {"sitemap": False, "searchable": False, "robots": "noindex, nofollow"},
            "content": "<p>Unlisted story</p>",
        },
    )
    write_json(
        site.root / "content/news/2026-03-03-noindex-news.json",
        {
            "id": "2026-03-03-noindex-news",
            "slug": "noindex-news",
            "lang": "en",
            "title": "Noindex News Item",
            "date": "2026-03-03",
            "hidden": False,
            "seo": {"robots": "noindex, nofollow"},
            "content": "<p>Noindex story</p>",
        },
    )

    status, _, sitemap = Client(site).request("/sitemap.xml")
    assert status == 200
    assert b"public-news" in sitemap
    assert b"unlisted-news" not in sitemap, "Excluded news post appeared in sitemap.xml"
    assert b"noindex-news" not in sitemap, "Noindex news post appeared in sitemap.xml"

    ids = json.loads(
        run_php(
            site.root,
            "require 'admin/config.php'; require 'includes/search-helper.php'; "
            "echo json_encode(array_column(nibblySearchIndexBuild(), 'id'));",
        ).stdout
    )
    assert "2026-03-01-public-news" in ids, ids
    assert "2026-03-02-unlisted-news" not in ids, f"Excluded news post appeared in search index: {ids}"
    assert "2026-03-03-noindex-news" not in ids, f"Noindex news post appeared in search index: {ids}"


def test_b06_news_and_events_revisions_and_ids(site):
    """B-06: save-news preserves seo & checks revision; save-event generates unique IDs & checks revision."""
    editor = Client(site).login("editor")

    # 1) save-news preserves existing seo when omitted and returns 409 on stale revision
    news_file = site.root / "content/news/2026-09-10-seo-news.json"
    write_json(
        news_file,
        {
            "id": "2026-09-10-seo-news",
            "slug": "seo-news",
            "lang": "en",
            "title": "Initial News",
            "date": "2026-09-10",
            "hidden": False,
            "content": "<p>Initial</p>",
            "seo": {"title": "Preserved SEO Title", "robots": "noindex, nofollow", "sitemap": False},
        },
    )
    status, _, raw = editor.request("/admin/api.php?action=load-news-post&id=2026-09-10-seo-news")
    assert status == 200
    loaded_news = json.loads(raw)
    rev_news = loaded_news.get("revision")

    save_fields = {
        "post": json.dumps(
            {
                "id": "2026-09-10-seo-news",
                "slug": "seo-news",
                "lang": "en",
                "title": "Updated News Title",
                "date": "2026-09-10",
                "hidden": False,
                "content": "<p>Updated</p>",
            }
        )
    }
    if rev_news:
        save_fields["revision"] = rev_news
    status, saved_news = editor.api("save-news", **save_fields)
    assert status == 200 and saved_news["success"], saved_news

    stored_news = json.loads(news_file.read_text())
    assert stored_news.get("seo") == {"title": "Preserved SEO Title", "robots": "noindex, nofollow", "sitemap": False}, stored_news

    stale_news_rev = rev_news or ("0" * 64)
    status, conflict = editor.api(
        "save-news",
        revision=stale_news_rev,
        post=json.dumps(
            {
                "id": "2026-09-10-seo-news",
                "slug": "seo-news",
                "lang": "en",
                "title": "Stale Overwrite",
                "date": "2026-09-10",
                "content": "<p>Stale</p>",
            }
        ),
    )
    assert status == 409 and not conflict["success"] and conflict.get("data", {}).get("conflict") is True, (status, conflict)
    assert json.loads(news_file.read_text())["title"] == "Updated News Title"

    # 2) save-event with non-ASCII titles on the same date creates distinct unique IDs
    status, _, raw_events = editor.request("/admin/api.php?action=load-events")
    assert status == 200
    ev_load = json.loads(raw_events)
    rev_ev0 = ev_load.get("revision") or ev_load.get("data", {}).get("revision")

    ev1_fields = {"event": json.dumps({"date": "2026-10-15", "title": {"en": "ÄÖÜ"}})}
    if rev_ev0:
        ev1_fields["revision"] = rev_ev0
    status, ev1 = editor.api("save-event", **ev1_fields)
    assert status == 200 and ev1["success"], ev1
    id1 = ev1["data"]["id"]
    rev_ev1 = ev1.get("revision") or ev1.get("data", {}).get("revision")

    ev2_fields = {"event": json.dumps({"date": "2026-10-15", "title": {"en": "ß€@"}})}
    if rev_ev1:
        ev2_fields["revision"] = rev_ev1
    status, ev2 = editor.api("save-event", **ev2_fields)
    assert status == 200 and ev2["success"], ev2
    id2 = ev2["data"]["id"]

    assert id1 and id2 and id1 != id2, f"Expected unique non-ASCII event IDs, got {id1!r} and {id2!r}"
    events_on_disk = json.loads((site.root / "content/events.json").read_text())["events"]
    assert {e["id"] for e in events_on_disk} >= {id1, id2}, events_on_disk

    # 3) save-event returns 409 on stale revision
    stale_ev_rev = rev_ev1 or rev_ev0 or ("0" * 64)
    status, ev_conflict = editor.api(
        "save-event",
        revision=stale_ev_rev,
        event=json.dumps({"id": id1, "date": "2026-10-15", "title": {"en": "Stale Event"}}),
    )
    assert status == 409 and not ev_conflict["success"] and ev_conflict.get("data", {}).get("conflict") is True, (
        status,
        ev_conflict,
    )


def test_b07_settings_redacts_secrets(folder):
    """B-07: load-settings and save-settings never return smtpPassword or web_cron_token plaintext."""
    site = Site(folder)
    settings_path = site.root / "content/settings.json"
    write_json(
        settings_path,
        {
            "modules": {"ai": False},
            "email": {"smtpPassword": "smtp-secret-value-b07"},
            "backup": {"web_cron_token": "cron-secret-value-b07"},
        },
    )
    site.start()
    try:
        admin = Client(site).login()
        status, _, raw = admin.request("/admin/api.php?action=load-settings")
        assert status == 200
        loaded = json.loads(raw)
        assert loaded["success"], loaded
        assert b"smtp-secret-value-b07" not in raw and b"cron-secret-value-b07" not in raw
        assert "smtpPassword" not in loaded["data"]["email"], loaded["data"]["email"]
        assert "web_cron_token" not in loaded["data"].get("backup", {}), loaded["data"].get("backup")
        assert loaded["data"]["email"].get("hasSmtpPassword") is True
        assert loaded["data"].get("backup", {}).get("hasWebCronToken") is True

        status, _, save_raw = admin.request(
            "/admin/api.php",
            {
                "action": "save-settings",
                "csrf_token": admin.csrf,
                "revision": loaded["revision"],
                "settings": json.dumps({"branding": {"name": "B07 Safe Site"}}),
            },
        )
        assert status == 200
        saved = json.loads(save_raw)
        assert saved["success"], saved
        assert b"smtp-secret-value-b07" not in save_raw and b"cron-secret-value-b07" not in save_raw
        assert "smtpPassword" not in saved["data"]["email"]
        assert "web_cron_token" not in saved["data"].get("backup", {})
        assert saved["data"]["email"].get("hasSmtpPassword") is True
        assert saved["data"].get("backup", {}).get("hasWebCronToken") is True

        persisted = json.loads(settings_path.read_text())
        assert persisted["email"]["smtpPassword"] == "smtp-secret-value-b07"
        assert persisted["backup"]["web_cron_token"] == "cron-secret-value-b07"

        # Empty secrets produce false presence flags.
        write_json(settings_path, {"modules": {"ai": False}, "email": {"smtpPassword": ""}, "backup": {"web_cron_token": ""}})
        status, _, empty_raw = admin.request("/admin/api.php?action=load-settings")
        assert status == 200
        empty_loaded = json.loads(empty_raw)
        assert empty_loaded["data"]["email"].get("hasSmtpPassword") is False
        assert empty_loaded["data"].get("backup", {}).get("hasWebCronToken") is False
    finally:
        site.close()


def test_b09_seo_bulk_admin_gate_and_draft_status(folder):
    """B-09: seo-bulk-create returns 403 for editor; load-seo-bulk-catalog marks published:false as draft."""
    site = Site(folder)
    write_json(site.root / "content/settings.json", {"modules": {"ai": True}})
    write_json(
        site.root / "content/pages/en_draft-catalog.json",
        {
            "page": "en_draft-catalog",
            "lang": "en",
            "title": "Draft Catalog Page",
            "published": False,
            "visibility": {"status": "public"},
            "sections": [],
        },
    )
    site.start()
    try:
        editor = Client(site).login("editor")
        status, res = editor.api(
            "seo-bulk-create",
            keys=json.dumps(["en_home"]),
            mode="missing",
            fields=json.dumps(["title"]),
        )
        assert status == 403 and not res["success"], (status, res)

        admin = Client(site).login("admin")
        status, catalog = admin.api("load-seo-bulk-catalog")
        assert status == 200 and catalog["success"], catalog
        row = next(item for item in catalog["data"] if item["key"] == "en_draft-catalog")
        assert row["status"] == "draft", row
    finally:
        site.close()


def test_b11_sitemap_ignores_untrusted_host_header(folder):
    """B-11: /sitemap.xml ignores forged Host header when siteUrl and NIBBLY_SITE_URL are empty."""
    site = Site(folder)
    settings_path = site.root / "content/settings.json"
    write_json(settings_path, {"modules": {"ai": False}, "seo": {"siteUrl": ""}})
    site.start()
    try:
        status, _, body = Client(site).request("/sitemap.xml", headers={"Host": "untrusted-host.example"})
        assert status == 200
        assert b"untrusted-host.example" not in body, "Forged Host header leaked into sitemap.xml"

        write_json(settings_path, {"modules": {"ai": False}, "seo": {"siteUrl": "https://trusted.example"}})
        status, _, body = Client(site).request("/sitemap.xml", headers={"Host": "untrusted-host.example"})
        assert status == 200
        assert b"https://trusted.example/" in body
        assert b"untrusted-host.example" not in body
    finally:
        site.close()


def test_b12_save_rejects_unsafe_canonical_urls(site):
    """B-12: save rejects or strips javascript: and data: canonical URLs."""
    admin = Client(site).login()
    page_path = site.root / "content/pages/en_home.json"
    rev = admin.api("load", page="en_home")[1]["revision"]

    for bad_canonical in ("javascript://comment%0avoid(0)", "data:text/html,<script>alert(1)</script>"):
        payload = {"page": "en_home", "lang": "en", "title": "Home", "seo": {"canonical": bad_canonical}, "sections": []}
        status, res = admin.api("save", page="en_home", revision=rev, content=json.dumps(payload))
        saved_disk = json.loads(page_path.read_text())
        saved_canon = saved_disk.get("seo", {}).get("canonical", "")
        if res["success"]:
            assert saved_canon == "", f"Unsafe canonical was persisted: {saved_canon!r}"
            rev = res["revision"]
        else:
            assert status >= 400
            assert "javascript:" not in saved_canon.lower() and "data:" not in saved_canon.lower()

    valid_payload = {
        "page": "en_home",
        "lang": "en",
        "title": "Home",
        "seo": {"canonical": "https://example.test/valid-page"},
        "sections": [],
    }
    status, ok = admin.api("save", page="en_home", revision=rev, content=json.dumps(valid_payload))
    assert status == 200 and ok["success"], ok
    assert json.loads(page_path.read_text())["seo"]["canonical"] == "https://example.test/valid-page"


def test_b13_svg_sanitizer_strips_external_imports_and_hrefs(site):
    """B-13: nibblySanitizeSvgFile strips <style>@import and external hrefs on <image>/<use>, keeping <rect>."""
    import xml.etree.ElementTree as ET

    svg_path = site.root / "assets/images/test-b13.svg"
    svg_path.write_text(
        '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 100 100">'
        '<style>@import url("https://evil.example/a.css"); .ok { fill: red; }</style>'
        '<rect x="0" y="0" width="50" height="50" fill="blue"/>'
        '<image href="https://evil.example/track.png" width="10" height="10"/>'
        '<use xlink:href="https://evil.example/sprite.svg#x"/>'
        '<use href="http://evil.example/sprite2.svg#y"/>'
        '<use href="#local-symbol"/>'
        "</svg>",
        encoding="utf-8",
    )
    out = run_php(
        site.root,
        "require 'includes/svg-sanitizer.php'; echo nibblySanitizeSvgFile($argv[1]) ? '1' : '0';",
        args=(str(svg_path),),
    ).stdout
    assert out == "1", "nibblySanitizeSvgFile returned false"
    cleaned = svg_path.read_text(encoding="utf-8")
    assert "<rect" in cleaned, "Valid SVG geometry <rect> was removed"
    assert "#local-symbol" in cleaned, "Valid local <use href='#local-symbol'> was removed"
    assert "@import" not in cleaned.lower(), f"@import survived sanitization: {cleaned}"
    assert "evil.example" not in cleaned.lower(), f"External URL survived sanitization: {cleaned}"
    tree = ET.fromstring(cleaned)
    for elem in tree.iter():
        tag = elem.tag.split("}")[-1].lower()
        if tag in ("image", "use"):
            for attr in ("href", "{http://www.w3.org/1999/xlink}href"):
                val = (elem.attrib.get(attr) or "").strip().lower()
                assert not val.startswith(("http://", "https://")), f"External {attr} remained on <{tag}>: {val}"


def test_b14_header_loads_session_lifetime_before_session_start(folder):
    """B-14: Including header.php before config.php initializes session with configured SESSION_LIFETIME."""
    site = Site(folder)
    config = site.root / "admin/config.php"
    config.write_text(config.read_text().replace("define('SESSION_LIFETIME', 3600)", "define('SESSION_LIFETIME', 7200)"))
    code = (
        "$_COOKIE[session_name()] = 'b14probefixture1';"
        "$_SERVER['REQUEST_URI'] = '/b14-probe.php';"
        "$pageTitle = 'Probe'; $pageDescription = ''; $currentLang = 'en'; $currentPage = 'home'; $basePath = '';"
        "ob_start();"
        "include __DIR__ . '/includes/header.php';"
        "ob_end_clean();"
        "echo json_encode(["
        "'gc_maxlifetime' => (int)ini_get('session.gc_maxlifetime'),"
        "'cookie_lifetime' => session_get_cookie_params()['lifetime'] ?? null,"
        "'session_status' => session_status(),"
        "]);"
    )
    res = run_php(site.root, code)
    info = json.loads(res.stdout)
    assert info["session_status"] == 2, info
    assert info["gc_maxlifetime"] >= 7200, f"Expected gc_maxlifetime >= 7200, got {info}"
    assert info["cookie_lifetime"] == 7200, f"Expected cookie_lifetime == 7200, got {info}"


def test_b15_hidden_news_post_admin_preview_vs_guest_404(site):
    """B-15: Admin gets 200 with private/no-store + X-Robots-Tag:noindex for hidden news post; guest gets 404."""
    write_json(
        site.root / "content/news/2026-04-01-hidden-preview.json",
        {
            "id": "2026-04-01-hidden-preview",
            "slug": "hidden-preview",
            "lang": "en",
            "title": "Hidden Preview Post B15",
            "date": "2026-04-01",
            "hidden": True,
            "content": "<p>HIDDEN_PREVIEW_BODY_B15</p>",
        },
    )
    guest = Client(site)
    status, _, body = guest.request("/news/hidden-preview")
    assert status == 404 and b"HIDDEN_PREVIEW_BODY_B15" not in body, (status, len(body))

    admin = Client(site).login()
    status, headers, body = admin.request("/news/hidden-preview")
    assert status == 200 and b"HIDDEN_PREVIEW_BODY_B15" in body, status
    h = header_map(headers)
    assert "private" in h.get("cache-control", "").lower() and "no-store" in h.get("cache-control", "").lower(), h
    assert "noindex" in h.get("x-robots-tag", "").lower(), h


def test_b17_load_news_preserves_index_cache_mtime(site):
    """B-17: GET load-news reuses content/news/.index-cache.json without bumping mtime on unchanged files."""
    write_json(
        site.root / "content/news/2026-05-01-cached-news.json",
        {
            "id": "2026-05-01-cached-news",
            "slug": "cached-news",
            "lang": "en",
            "title": "Cached News B17",
            "date": "2026-05-01",
            "hidden": False,
            "content": "<p>Cached body</p>",
        },
    )
    admin = Client(site).login()
    status, _, first = admin.request("/admin/api.php?action=load-news")
    assert status == 200 and json.loads(first)["success"]

    cache_path = site.root / "content/news/.index-cache.json"
    assert cache_path.is_file(), "Expected .index-cache.json after first load-news"
    pinned = int(time.time()) - 120
    os.utime(cache_path, (pinned, pinned))

    status, _, second = admin.request("/admin/api.php?action=load-news")
    payload = json.loads(second)
    assert status == 200 and payload["success"]
    assert any(item["id"] == "2026-05-01-cached-news" for item in payload["data"])
    assert int(cache_path.stat().st_mtime) == pinned, "load-news unnecessarily rewrote .index-cache.json"


def test_b20_page_prepare_new_no_deprecation_warnings(site):
    """B-20: nibblyPagePrepareNew(['lang'=>'en','title'=>'Test'], null) emits zero deprecation warnings."""
    res = run_php(
        site.root,
        "require 'admin/config.php'; require 'includes/page-directory.php'; "
        "echo json_encode(nibblyPagePrepareNew(['lang' => 'en', 'title' => 'Test'], null));",
    )
    combined = res.stdout + res.stderr
    assert not res.stderr, f"Unexpected stderr: {res.stderr}"
    for marker in ("Deprecated", "Warning", "Notice"):
        assert marker not in combined, f"PHP diagnostic emitted: {combined}"
    data = json.loads(res.stdout)
    assert data["contentType"] == "page", data


def test_b21_search_highlight_preserves_html_entities(site):
    """B-21: nibblySearchHighlight preserves &amp; and other entities while highlighting literal words."""
    res = run_php(
        site.root,
        "require 'includes/search-helper.php';"
        "echo json_encode(["
        "'entity' => nibblySearchHighlight('Tier & Mensch', [['amp']]),"
        "'mixed' => nibblySearchHighlight('Tier & Camp', [['amp']]),"
        "'quotes' => nibblySearchHighlight('<a \"b\"> & quot', [['quot'], ['lt']]),"
        "]);",
    )
    out = json.loads(res.stdout)
    assert out["entity"] == "Tier &amp; Mensch", out
    assert out["mixed"] == "Tier &amp; C<mark>amp</mark>", out
    assert "&<mark>quot</mark>;" not in out["quotes"] and "&<mark>lt</mark>;" not in out["quotes"], out
    assert "<mark>quot</mark>" in out["quotes"], out


def test_v04_logout_requires_csrf_token(site):
    """V-04: GET /admin/index.php?logout=1 without valid csrf_token leaves session active; valid token logs out."""
    admin = Client(site).login()
    assert admin.api("list-pages")[0] == 200

    admin.request("/admin/index.php?logout=1")
    status, res = admin.api("list-pages")
    assert status == 200 and res["success"], "Missing CSRF token still logged out the session"

    admin.request("/admin/index.php?logout=1&csrf_token=invalid-csrf-token")
    status, res = admin.api("list-pages")
    assert status == 200 and res["success"], "Invalid CSRF token still logged out the session"

    status, _, _ = admin.request("/admin/index.php?logout=1&csrf_token=" + urllib.parse.quote(admin.csrf, safe=""))
    assert status == 302, status
    assert admin.api("list-pages")[0] == 401, "Valid CSRF token did not log out the session"


if __name__ == "__main__":
    failures = []
    with tempfile.TemporaryDirectory(prefix="nibbly-audit-reg-") as folder:
        base = Path(folder)
        shared_dir = base / "shared"
        shared_dir.mkdir()
        site = Site(shared_dir).start()
        try:
            shared_tests = (
                test_b01_draft_page_404_complete_html,
                test_b02_form_tel_validation,
                test_b03_router_blocks_sensitive_files_and_scripts,
                test_b04_content_restore_creates_safety_backup_first,
                test_b05_news_seo_exclusions,
                test_b06_news_and_events_revisions_and_ids,
                test_b12_save_rejects_unsafe_canonical_urls,
                test_b13_svg_sanitizer_strips_external_imports_and_hrefs,
                test_b15_hidden_news_post_admin_preview_vs_guest_404,
                test_b17_load_news_preserves_index_cache_mtime,
                test_b20_page_prepare_new_no_deprecation_warnings,
                test_b21_search_highlight_preserves_html_entities,
                test_v04_logout_requires_csrf_token,
            )
            for fn in shared_tests:
                try:
                    fn(site)
                    print("PASS", fn.__name__)
                except Exception:
                    failures.append(fn.__name__)
                    traceback.print_exc()
        finally:
            site.close()

        isolated_tests = (
            ("b07", test_b07_settings_redacts_secrets),
            ("b09", test_b09_seo_bulk_admin_gate_and_draft_status),
            ("b11", test_b11_sitemap_ignores_untrusted_host_header),
            ("b14", test_b14_header_loads_session_lifetime_before_session_start),
        )
        for slug, fn in isolated_tests:
            sub = base / slug
            sub.mkdir()
            try:
                fn(sub)
                print("PASS", fn.__name__)
            except Exception:
                failures.append(fn.__name__)
                traceback.print_exc()

    if failures:
        raise SystemExit("Failed: " + ", ".join(failures))
    print("PASS audit-regressions-smoke")
