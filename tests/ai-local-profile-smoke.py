#!/usr/bin/env python3
"""Check AI profile selection and credentials without contacting a provider."""
import json
import subprocess
import tempfile
from support import Client, Site, write_json

with tempfile.TemporaryDirectory(prefix="nibbly-ai-profiles-") as directory:
    site = Site(directory)
    content = site.root / "content"
    local = site.root / "local-only/ai"
    write_json(content / "settings.json", {"modules": {"ai": True}})
    settings = content / "ai-settings.json"
    secrets = content / "ai-secrets.json"
    write_json(settings, {"enabled": True, "chatModel": "site-model"})
    write_json(secrets, {"providerCredentials": {"openai-compatible": {"apiKey": "site-secret"}}})
    original = settings.read_bytes(), secrets.read_bytes()
    site.start()
    try:
        admin = Client(site).login()
        editor = Client(site).login("editor")

        def load(host=None):
            status, _, body = admin.request("/admin/api.php?action=load-ai-settings",
                                           headers={"Host": host} if host else {})
            assert status == 200 and b"site-secret" not in body and b"local-secret" not in body
            return json.loads(body)["data"]["settings"]

        def switch(profile):
            assert admin.api("ai-switch-profile", profile=profile)[1]["success"]

        assert not load()["localProfile"] and not local.exists()
        assert editor.api("ai-discover-local")[0] == 403
        assert admin.request("/admin/api.php?action=ai-discover-local")[0] == 405
        assert admin.request("/admin/api.php", {"action": "ai-discover-local"})[0] == 403
        assert admin.request("/admin/api.php", {"action": "ai-discover-local", "csrf_token": admin.csrf},
                             headers={"Host": "example.invalid"})[0] == 403
        edit_url = "/admin/api.php?action=load-ai-settings&editProfile=local"
        assert admin.request(edit_url, headers={"Host": "example.invalid"})[0] == 403
        assert editor.request(edit_url)[0] == 403
        draft = json.loads(admin.request(edit_url)[2])["data"]["settings"]
        assert draft["newLocalConnection"] and not draft["activeLocalProfile"] and not draft["hasApiKey"]
        assert not local.exists() and load()["chatModel"] == "site-model"
        saved = admin.api("save-ai-settings", editProfile="local", activeProfile="site", settings=json.dumps(draft))
        assert saved[1]["success"] and not saved[1]["data"]["settings"]["activeLocalProfile"]
        assert load()["chatModel"] == "site-model" and not (local / "active").exists()
        assert editor.api("ai-switch-profile", profile="local")[0] == 403
        assert admin.request("/admin/api.php", {"action": "ai-switch-profile", "profile": "local"})[0] == 403
        assert admin.request("/admin/api.php?action=ai-switch-profile&profile=local")[0] == 405
        switch("local")
        assert admin.api("save-ai-settings", editProfile="local", activeProfile="site", settings=json.dumps(draft))[0] == 400
        initial = load()
        assert initial["localProfile"] and not initial["hasApiKey"] and not initial["enabled"]
        assert initial["providerConfigured"] and initial["allowLocalProvider"]
        assert initial["baseUrl"] == "http://127.0.0.1:1234/v1"
        assert not initial["chatModel"] and not initial["textModel"]
        assert not initial["features"]["imageGeneration"]
        assert not (local / "ai-secrets.json").exists()
        assert admin.api("save-ai-settings", settings="{}")[0] == 400  # stale site form
        assert admin.api("ai-clear-secret", target="provider:openai-compatible")[0] == 400
        form = dict(initial, chatModel="local-model", textModel="local-text", enabled=True)
        form["imageService"] = {"provider": "drawthings", "model": "flux_3_klein_q8p.ckpt"}
        invalid = dict(form, imageService={"provider": "drawthings", "model": "unknown.ckpt"})
        assert admin.api("save-ai-settings", settings=json.dumps(invalid))[0] == 400
        assert admin.api("save-ai-settings", settings=json.dumps(dict(form, localProfile=False)),
                         editProfile="site", activeProfile="local")[0] == 400
        assert admin.api("save-ai-settings", settings=json.dumps(form))[1]["success"]
        # No local bridge installed here. Never enqueue masked jobs on HTTP or without a mask.
        for flags in ({"useMask": "1"}, {"requireGrpc": "1"}):
            rejected = admin.api("ai-generate-image", prompt="test mask", imageService="drawthings", **flags)[1]
            assert not rejected["success"] and "ai.mask_" not in rejected["message"]
        assert not list((content / "ai-image-jobs").glob("job_*.json"))
        active = load()["imageServiceStatus"]["active"]
        assert active["id"] == "drawthings" and active["usable"] and active["priceTable"]["default"] == 0
        assert load()["providerConfigured"] and not load()["hasApiKey"]
        assert b"window.NB_PAGE_TOOLS_AI_AVAILABLE = true" in admin.request("/admin/dashboard.php")[2]
        assert load("example.invalid")["chatModel"] == "site-model"
        assert admin.request("/admin/api.php", {"action": "ai-switch-profile", "profile": "site",
                             "csrf_token": admin.csrf}, headers={"Host": "example.invalid"})[0] == 403
        # A loopback host alone cannot activate the local profile for a remote client.
        probe = """$_SERVER['HTTP_HOST']='localhost:8000'; $_SERVER['REMOTE_ADDR']='192.0.2.7';
                   require 'includes/ai/ai-helper.php'; echo nibblyAiLoadSettings(true)['chatModel'];"""
        assert subprocess.check_output(["php", "-r", probe], cwd=site.root) == b"site-model"
        form["apiKey"] = "local-secret"
        assert admin.api("save-ai-settings", settings=json.dumps(form))[1]["success"]
        assert load()["hasApiKey"]
        moved = dict(form, baseUrl="http://127.0.0.1:11434/v1", apiKey="")
        assert admin.api("save-ai-settings", settings=json.dumps(moved))[0] == 400
        assert b"local-secret" in (local / "ai-secrets.json").read_bytes()
        assert b"local-secret" not in (local / "ai-settings.json").read_bytes()
        switch("site")
        assert load()["chatModel"] == "site-model" and load()["hasApiKey"]
        assert admin.api("save-ai-settings", settings=json.dumps(form))[0] == 400
        switch("local")
        assert load()["chatModel"] == "local-model" and load()["textModel"] == "local-text"
        assert admin.api("ai-clear-secret", target="provider:openai-compatible", localProfile="1")[1]["success"]
        assert not load()["hasApiKey"] and load()["providerConfigured"]
        assert original == (settings.read_bytes(), secrets.read_bytes())
        print("PASS local AI profile, keyless access, admin/CSRF checks, host and client checks, stale tabs, isolated keys")
    finally:
        site.close()
