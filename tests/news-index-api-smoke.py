#!/usr/bin/env python3
"""Post index through the real API: the dashboard list reads it, a saved post shows up at once, and the
media library's reference scan does not report the index file as a place that uses an image."""
import json
import shutil
import tempfile

from support import Client, Site, write_json

with tempfile.TemporaryDirectory(prefix="nibbly-news-index-api-") as folder:
    site = Site(folder).start()
    try:
        images = site.root / "assets/images"
        shutil.copyfile(images / "favicon.svg", images / "cover.svg")
        for i in range(1, 4):
            write_json(site.root / f"content/news/2026-11-0{i}-post-{i}.json", {
                "id": f"2026-11-0{i}-post-{i}", "slug": f"post-{i}", "lang": "en", "date": f"2026-11-0{i}",
                "title": f"Post {i}", "image": "/assets/images/cover.svg", "hidden": False,
                "sections": [{"id": "a", "type": "text", "content": "<p>Text</p>"},
                             {"type": "image", "src": "/assets/images/cover.svg", "alt": "Cover" if i != 2 else ""}]})
        admin = Client(site).login("admin")

        status, _, raw = admin.request("/admin/api.php?action=load-news")
        listed = json.loads(raw)["data"]
        assert status == 200 and [p["slug"] for p in listed] == ["post-3", "post-2", "post-1"], listed
        assert "sections" not in listed[0] and listed[0]["url"], listed[0]
        assert (site.root / "content/news/.index-cache.json").is_file(), "index written"
        health = listed[0]["seoHealth"]
        assert set(health) == {"status", "score", "label", "issues"}, health
        assert not any("H1" in issue for issue in health["issues"]), health
        assert listed[1]["seoHealth"]["score"] == health["score"] - 4, listed
        # List and individual tools use the same assessment without returning article bodies.
        detail = json.loads(admin.request("/admin/api.php?action=load-page-tools&contentPage=news:" + listed[0]["id"])[2])
        assert detail["success"] and detail["data"]["health"] == health, detail
        assert all("sections" not in p and "seo" not in p for p in listed), listed

        # A post saved through the editor is in the list right away
        post = {"title": "Fresh post", "date": "2026-11-20", "slug": "fresh-post", "lang": "en",
                "sections": [{"type": "text", "content": "<p>New</p>"}]}
        status, saved = admin.api("save-news", post=json.dumps(post))
        assert saved["success"], saved
        listed = json.loads(admin.request("/admin/api.php?action=load-news")[2])["data"]
        assert listed[0]["slug"] == "fresh-post", [p["slug"] for p in listed]

        # Renaming an image: references are the posts, never the index cache
        status, result = admin.api("rename-media", type="image", filename="cover.svg", newName="cover-new.svg", scanReferences="1")
        files = [ref["file"] for ref in (result.get("data") or {}).get("references", [])]
        assert sorted(files) == ["news/2026-11-01-post-1.json", "news/2026-11-02-post-2.json", "news/2026-11-03-post-3.json"], files
        print("PASS news index API: dashboard list from the index, saved post listed at once, rename reference scan lists the posts, not the post index or the search index")
    finally:
        site.close()
