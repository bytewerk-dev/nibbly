#!/usr/bin/env python3
"""Exercise the mailing list switch and both post editors without sending any mail."""
import os
import subprocess
import tempfile
from support import Client, ROOT, Site, write_json

with tempfile.TemporaryDirectory(prefix="nibbly-post-newsletter-") as folder:
    site = Site(folder)
    write_json(site.root / "content/settings.json", {"modules": {"newsletter": True}})
    mail = site.root / "content/newsletter"
    mail.mkdir()
    write_json(mail / "lists.json", {"lists": [{"id": "list_test", "name": "Post updates"}]})
    write_json(mail / "subscribers.json", {"subscribers": {
        "sample": {"id": "sample", "email": "sample@example.invalid", "status": "subscribed", "lists": ["list_test"]},
    }})
    write_json(site.root / "content/news/sample.json", {
        "id": "sample", "slug": "sample", "lang": "en", "title": "Sample post",
        "date": "2020-01-01", "excerpt": "Example description.", "sections": [],
    })
    site.start(ini={"sendmail_path": "/usr/bin/false"})
    try:
        session = Client(site).login().cookies["PHPSESSID"].value
        env = dict(os.environ, REVIEW_URL=f"http://127.0.0.1:{site.port}", REVIEW_SESSION=session)
        subprocess.run(["node", str(ROOT / "tests/newsletter-post-browser-check.js")], env=env, check=True, timeout=100)
    finally:
        site.close()
