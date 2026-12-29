"""Run the AI connection UI against a disposable installation."""
import os
import subprocess
import tempfile
from support import ROOT, Site, write_json

with tempfile.TemporaryDirectory(prefix="nibbly-ai-connections-") as directory:
    site = Site(directory)
    write_json(site.root / "content/settings.json", {"modules": {"ai": True}})
    (site.root / 'assets/images/sample-style.webp').write_bytes((site.root / 'assets/images/placeholder-image.webp').read_bytes())
    site.start()
    try:
        env = dict(os.environ, REVIEW_URL=f"http://127.0.0.1:{site.port}", REVIEW_PASSWORD=site.password)
        subprocess.run(["node", str(ROOT / "tests/ai-local-connection-browser-check.js")],
                       env=env, cwd=ROOT, check=True, timeout=60)
    finally:
        site.close()
