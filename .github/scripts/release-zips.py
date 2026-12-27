"""Build stock Nibbly deployment packages from published tags on main."""
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import tempfile
from zipfile import ZipFile, ZIP_DEFLATED

REPO = "bytewerk-dev/nibbly"
TAG = re.compile(r"v[0-9]+\.[0-9]+\.[0-9]+")


def output(*args):
    return subprocess.check_output(args, text=True).strip()


def build(tag, destination):
    if not TAG.fullmatch(tag):
        raise ValueError(f"Unexpected release tag: {tag}")
    ref = f"refs/tags/{tag}"
    subprocess.run(["git", "merge-base", "--is-ancestor", ref, "HEAD"], check=True)
    with tempfile.TemporaryDirectory(dir=destination.parent) as tmp:
        source = Path(tmp) / "source"
        package = Path(tmp) / "package"
        archive = Path(tmp) / "source.zip"
        subprocess.run(["git", "archive", "--format=zip", "-o", archive, ref], check=True)
        with ZipFile(archive) as files:
            files.extractall(source)
        if (source / "VERSION").read_text().strip() != tag[1:]:
            raise ValueError(f"VERSION mismatch for {tag}")
        # The tagged PHP code only needs the executable search path.
        env = {"PATH": os.environ["PATH"]}
        subprocess.run(["php", "cli/package.php", "preview"], cwd=source, env=env,
                       stdout=subprocess.DEVNULL, check=True)
        subprocess.run(["php", "cli/package.php", "build", package], cwd=source,
                       env=env, check=True)
        with ZipFile(destination, "x", ZIP_DEFLATED) as files:
            for path in sorted(package.rglob("*")):
                files.write(path, path.relative_to(package))
        with ZipFile(destination) as files:
            if files.testzip() or files.read("webroot/VERSION").decode().strip() != tag[1:]:
                raise ValueError(f"Invalid deployment package for {tag}")
            for name in ("webroot/.htaccess", "webroot/admin/setup.php", "webroot/index.php",
                         "webroot/content/.htaccess", "webroot/LICENSE", "seed/content/menus.json"):
                files.getinfo(name)


def publish(selected):
    pages = json.loads(output("gh", "api", "--paginate", "--slurp",
                              f"repos/{REPO}/releases?per_page=100"))
    found = False
    for release in (item for page in pages for item in page):
        tag = release["tag_name"]
        if release["draft"] or (selected and selected != tag):
            continue
        if not TAG.fullmatch(tag):
            continue
        found = True
        name = f"nibbly-{tag[1:]}-deployment.zip"
        existing = next((a for a in release["assets"] if a["name"] == name), None)
        if existing:
            if existing["state"] != "uploaded" or not existing["size"]:
                raise RuntimeError(f"Check incomplete asset {name} manually")
            print(f"Already published: {name}")
            continue
        # Older releases were packaged once using the 2.18.0 file rules.
        if tuple(map(int, tag[1:].split("."))) < (2, 11, 0):
            raise RuntimeError(f"{tag} predates cli/package.php and needs manual packaging")
        with tempfile.TemporaryDirectory() as tmp:
            path = Path(tmp) / name
            build(tag, path)
            digest = "sha256:" + hashlib.sha256(path.read_bytes()).hexdigest()
            subprocess.run(["gh", "release", "upload", tag, path, "--repo", REPO], check=True)
            data = json.loads(output("gh", "api", f"repos/{REPO}/releases/{release['id']}"))
            asset = next(a for a in data["assets"] if a["name"] == name)
            if asset["state"] != "uploaded" or asset["digest"] != digest:
                raise RuntimeError(f"Upload verification failed for {tag}")
            print(f"Verified {name} {digest}")
    if selected and not found:
        raise ValueError(f"No published version matching {selected}")


if __name__ == "__main__":
    publish(sys.argv[1])
