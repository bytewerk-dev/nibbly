"""Account notification migration, concurrent writers, expiry and clear/retry ordering."""
from concurrent.futures import ThreadPoolExecutor
import json
import os
from pathlib import Path
import subprocess
import tempfile
import time
from support import Client, Site

with tempfile.TemporaryDirectory() as folder:
    site = Site(folder)
    sessions = Path(folder) / "test-sessions"
    sessions.mkdir()
    site.start(ini={"session.save_path": str(sessions)})
    try:
        admin = Client(site).login()
        other_login = Client(site).login()
        editor = Client(site).login("editor")
        now = int(time.time() * 1000)
        day = 86400000
        def notice(key, when):
            return {"id": key, "time": when, "message": key, "source": "Test", "type": "info", "unread": False}

        def api(client, **op):
            status, reply = client.api("notifications", **op)
            assert status == 200 and reply["success"], reply
            return reply["data"]

        def seed_session(client, entries):
            state = {"revision": 29, "entries": {e["id"]: e for e in entries}}
            subprocess.run(["php", "-d", "session.save_path=" + str(sessions), "-r",
                "session_id($argv[1]); session_start();"
                "$_SESSION['notification_history']=json_decode(stream_get_contents(STDIN),true);",
                client.cookies["PHPSESSID"].value], input=json.dumps(state), text=True, check=True)

        first = notice("from-old-session", now - 1000)
        seed_session(admin, [first, notice("too-old", now - day - 1)])
        initial = api(admin)
        assert initial["entries"] == [first] and initial["revision"] > 29
        seed_session(other_login, [first, notice("second-session", now - 800)])
        assert len(api(other_login)["entries"]) == 2
        assert api(editor)["entries"] == []

        # Separate PHP processes write to the same account at once.
        def write(i):
            subprocess.run(["php", "-r", """require 'includes/notification-history.php';
                $e=json_decode($argv[1],true); nibblyNoticeTransaction('u_admin',['entry'=>$e,'revision'=>-1]);""",
                json.dumps(notice("parallel-" + str(i), now - 300 + i))], cwd=site.root, check=True)
        with ThreadPoolExecutor(8) as pool:
            list(pool.map(write, range(16)))
        current = api(admin)
        assert len(current["entries"]) == 18

        cleared = api(admin, clear="1", revision=current["revision"])
        assert cleared["entries"] == []
        assert api(other_login, **first)["entries"] == []
        seed_session(other_login, [notice("late-import", now - 900)])
        assert api(other_login)["entries"] == []
        after = notice("after-clear", now - 100)
        assert api(admin, revision=cleared["revision"], **after)["entries"] == [after]
        assert api(other_login, clear="1", revision=current["revision"])["entries"] == [after]

        # A public request cleans up a signed-out user's expired data as well.
        path = site.root / "content/notification-history.json"
        api(editor, **notice("expire-me", now - day + 30000))
        store = json.loads(path.read_text())
        store["accounts"]["u_editor"]["entries"]["expire-me"]["time"] = now - day - 10
        path.write_text(json.dumps(store))
        os.utime(str(path) + ".lock", (time.time() - 2, time.time() - 2))
        assert Client(site).request("/services/test")[0] == 200
        assert "u_editor" not in json.loads(path.read_text())["accounts"]
        assert api(admin)["entries"] == [after]
        role = subprocess.check_output(["php", "-r", """require 'includes/project-files.php';
            echo (new NibblyProjectFiles(getcwd()))->role('content/notification-history.json');"""], cwd=site.root, text=True)
        assert role == "local"

        # A storage fault must preserve both the file and the unmigrated session.
        good = path.read_bytes()
        path.write_text("invalid json")
        seed_session(editor, [notice("migration-retry", now)])
        assert editor.api("notifications")[0] == 503 and path.read_text() == "invalid json"
        path.write_bytes(good)
        assert api(editor)["entries"][0]["id"] == "migration-retry"
        print("PASS account migration, isolation, concurrent writes, clear/retry, site-wide expiration and backup exclusion")
    finally:
        site.close()
