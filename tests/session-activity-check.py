#!/usr/bin/env python3
"""Real short-lived sessions in disposable sites, including browser-only editing."""
import json, os, subprocess, tempfile, time
from support import Site, Client, ROOT, write_json
with tempfile.TemporaryDirectory(prefix='nibbly-session-') as folder:
 site=Site(folder)
 config=site.root/'admin/config.php'
 config.write_text(config.read_text().replace("define('SESSION_LIFETIME', 3600)", "define('SESSION_LIFETIME', 8)"))
 site.start()
 try:
  client=Client(site).login()
  initial=client.cookies['PHPSESSID']['expires']
  time.sleep(1.1)
  code,headers,body=client.request('/admin/api.php', {'action':'keepalive','csrf_token':client.csrf})
  assert code==200 and json.loads(body)['success']
  assert client.cookies['PHPSESSID']['expires'] != initial, 'Cookie expiry did not move'
  cookie=headers['Set-Cookie'];assert 'HttpOnly' in cookie and 'SameSite=Strict' in cookie and 'path=/' in cookie
  expires=client.cookies['PHPSESSID']['expires']
  code,headers,_=client.request('/admin/api.php',{'action':'keepalive','csrf_token':'wrong'})
  assert code==403 and 'Set-Cookie' not in headers, 'Invalid CSRF extended session'
  # Retain the cookie deliberately: the server must reject stale state even without browser expiry.
  time.sleep(9)
  code,_,body=client.request('/admin/api.php',{'action':'keepalive','csrf_token':client.csrf})
  assert code==401 and json.loads(body)['session_expired']
  client=Client(site).login()
  site.users[0]['passwordHash']='revoked';write_json(site.root/'content/users.json',{'users':site.users})
  assert client.api('keepalive')[0]==401, 'Revoked account survived renewal'
  # Editor account remains usable, independently of the revoked admin.
  assert Client(site).login('editor').api('keepalive')[0]==200
  # Restore account for browser exercise.
  site.users[0]['passwordHash']=site.users[1]['passwordHash'];write_json(site.root/'content/users.json',{'users':site.users})
  subprocess.run(['node',str(ROOT/'tests/session-activity-browser.js')],cwd=ROOT,
    env=dict(os.environ,REVIEW_URL=f'http://127.0.0.1:{site.port}',REVIEW_PASSWORD=site.password),check=True,timeout=80)
  print('PASS rolling cookie, CSRF, server idle expiry, account revocation and active browser sessions')
 finally:site.close()
