#!/usr/bin/env python3
"""Media library listing cache: list-media reuses content/.media-listing-cache.json while the media
folders stay unchanged, notices files added outside the admin (FTP) by the folder times, is cleared by
writes through the admin API, and still finds originals and responsive sizes from one folder index.
The pixel-size and listing caches never count as places that use a file."""
import json
import shutil
import time

from support import Client, Site


def listing(admin):
    status, _, raw = admin.request("/admin/api.php?action=list-media&type=image")
    data = json.loads(raw)
    assert status == 200 and data["success"], data
    return data["data"]


with __import__("tempfile").TemporaryDirectory(prefix="nibbly-media-cache-") as folder:
    site = Site(folder).start()
    try:
        images = site.root / "assets/images"
        cache = site.root / "content/.media-listing-cache.json"
        (images / "gallery").mkdir()
        shutil.copyfile(images / "favicon.svg", images / "gallery/one.svg")
        # Responsive sizes and an original made by an earlier version, found by the folder index
        shutil.copyfile(images / "placeholder-image.webp", images / "gallery/photo.webp")
        (site.root / "assets/images-sizes/gallery").mkdir(parents=True)
        shutil.copyfile(images / "placeholder-image.webp", site.root / "assets/images-sizes/gallery/photo-640.webp")
        (site.root / "assets/images-originals/gallery").mkdir(parents=True)
        shutil.copyfile(images / "placeholder-image.webp", site.root / "assets/images-originals/gallery/photo.png")
        time.sleep(2.1)  # folders changed in the last second are not trusted for the cache
        admin = Client(site).login("admin")

        first = listing(admin)
        photo = next(i for i in first["items"] if i["name"] == "gallery/photo.webp")
        assert photo["sizes"] == [640] and photo["thumb"].endswith("images-sizes/gallery/photo-640.webp"), photo
        assert photo["original"]["name"] == "gallery/photo.png", photo
        assert "sizes" in next(i for i in first["items"] if i["name"] == "gallery/one.svg")
        assert "gallery" in first["folders"], first["folders"]
        assert cache.is_file(), "listing is cached once the folders are settled"

        # Cached: same answer; an entry changed in the cache file itself shows it is really reused
        stored = json.loads(cache.read_text())
        key = next(iter(stored))
        stored[key]["items"][0]["size"] = "CACHED"
        cache.write_text(json.dumps(stored))
        again = listing(admin)
        assert again["items"][0]["size"] == "CACHED", again["items"][0]
        assert [i["name"] for i in again["items"]] == [i["name"] for i in first["items"]]

        # A file copied in over FTP changes its folder's time: the listing notices it
        time.sleep(1.1)
        shutil.copyfile(images / "favicon.svg", images / "gallery/ftp.svg")
        names = [i["name"] for i in listing(admin)["items"]]
        assert "gallery/ftp.svg" in names, names

        # A write through the admin API drops the cache
        time.sleep(2.1)
        listing(admin)
        assert cache.is_file()
        status, result = admin.api("create-media-folder", type="image", folder="fresh")
        assert result["success"], result
        assert not cache.is_file(), "admin writes clear the listing cache"
        assert "fresh" in listing(admin)["folders"]

        # The pixel-size cache (content/media-dimensions.json) is no reference to a file
        assert (site.root / "content/media-dimensions.json").is_file()
        status, renamed = admin.api("rename-media", type="image", filename="gallery/photo.webp", newName="photo2.webp", scanReferences="1")
        assert renamed["success"] and not renamed["data"].get("references"), renamed
        print("PASS media listing cache: reused while folders are unchanged, FTP additions noticed, admin writes "
              "clear it, originals and sizes found from the folder index, caches are no references")
    finally:
        site.close()
