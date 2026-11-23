#!/usr/bin/env python3
"""Real HTTP authorization, nonce, report and CSV tests against a disposable site."""
import csv
import html
import http.cookiejar
import io
import json
import os
import re
import urllib.error
import urllib.parse
import urllib.request

base = os.environ["KREATIV_ILM_BASE_URL"].rstrip("/")
password = os.environ["KREATIV_ILM_ADMIN_PASSWORD"]
passed = 0


def check(ok, label):
    global passed
    if not ok:
        raise AssertionError(label)
    passed += 1
    print("PASS", label)


def client():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))


def fetch(opener, path, values=None):
    url = path if path.startswith("http") else base + path
    request = urllib.request.Request(url, data=urllib.parse.urlencode(values).encode() if values is not None else None)
    try:
        response = opener.open(request, timeout=30)
    except urllib.error.HTTPError as error:
        response = error
    return response.code, response.read(), response.headers


def login(opener, username, secret):
    fetch(opener, "/wp-login.php")
    return fetch(opener, "/wp-login.php", {"log": username, "pwd": secret, "wp-submit": "Log In", "testcookie": "1", "redirect_to": base + "/wp-admin/"})


anonymous = client()
status, body, _ = fetch(anonymous, "/wp-admin/admin-ajax.php", {"action": "kreativ_ilm", "task": "start"})
check(status in (400, 403), "Anonymous AJAX denied")
status, _, _ = fetch(anonymous, "/wp-admin/admin-post.php?action=kreativ_ilm_export&report=explorer")
check(status in (302, 400, 403), "Anonymous export unavailable")

admin = client()
login(admin, os.getenv("KREATIV_ILM_ADMIN_USER", "admin"), password)
status, body, _ = fetch(admin, "/wp-admin/admin.php?page=kreativ-ilm")
check(status == 200 and b'kilm-stat' in body, "Authenticated dashboard renders")
config = json.loads(re.search(rb"var kreativILM = (\{[^\n]+\});", body).group(1))
status, _, _ = fetch(admin, "/wp-admin/admin-ajax.php", {"action": "kreativ_ilm", "task": "start"})
check(status == 403, "Administrator action without nonce denied")
status, _, _ = fetch(admin, "/wp-admin/admin-ajax.php", {"action": "kreativ_ilm", "task": "start", "nonce": "invalid"})
check(status == 403, "Administrator action with invalid nonce denied")
status, _, _ = fetch(admin, "/wp-admin/admin-ajax.php?" + urllib.parse.urlencode({"action": "kreativ_ilm", "task": "start", "nonce": config["nonce"]}))
check(status == 405, "Authenticated GET cannot mutate scan state")
status, _, _ = fetch(admin, "/wp-admin/admin-ajax.php", {"action": "kreativ_ilm", "task": "insert", "nonce": config["nonce"], "operation": "unknown-operation"})
check(status == 400, "Invalid insertion operation denied")
status, _, _ = fetch(admin, "/wp-admin/admin-post.php?action=kreativ_ilm_export&report=history")
check(status == 403, "Administrator export without nonce denied")
status, body, _ = fetch(admin, "/wp-admin/admin-ajax.php", {"action": "kreativ_ilm", "task": "status", "nonce": config["nonce"]})
check(status == 200 and json.loads(body)["success"], "Nonce-authorized scan status works")

for page in ("orphaned", "weak", "explorer", "suggestions", "history", "settings"):
    status, body, _ = fetch(admin, "/wp-admin/admin.php?page=kreativ-ilm-" + page)
    check(status == 200 and b'wrap kilm' in body and b'critical error' not in body, "Report HTTP render: " + page)
    if page == "settings":
        continue
    export_url = html.unescape(re.search(r'href="([^"]*action=kreativ_ilm_export[^"]*)"', body.decode()).group(1))
    if page == "orphaned":
        invalid_url = export_url.replace("report=orphaned", "report=unknown")
        invalid_status, _, _ = fetch(admin, invalid_url)
        check(invalid_status == 400, "Unknown report export rejected")
    status, csv_body, headers = fetch(admin, export_url)
    rows = list(csv.reader(io.StringIO(csv_body.decode("utf-8-sig"))))
    check(status == 200 and "text/csv" in headers.get("Content-Type", "") and len(rows[0]) >= 8 and csv_body.startswith(b"\xef\xbb\xbf"), "Authorized UTF-8 CSV: " + page)

if os.getenv("KREATIV_ILM_SUBSCRIBER_PASSWORD"):
    subscriber = client()
    login(subscriber, os.getenv("KREATIV_ILM_SUBSCRIBER_USER", "kilm-subscriber"), os.environ["KREATIV_ILM_SUBSCRIBER_PASSWORD"])
    status, _, _ = fetch(subscriber, "/wp-admin/admin-ajax.php", {"action": "kreativ_ilm", "task": "start", "nonce": config["nonce"]})
    check(status == 403, "Subscriber denied even with an administrator nonce")
    status, _, _ = fetch(subscriber, "/wp-admin/admin-post.php?action=kreativ_ilm_export&report=history&_wpnonce=invalid")
    check(status == 403, "Subscriber export denied")
else:
    print("SKIP Subscriber credentials not provided")

print(f"RESULT {passed} HTTP checks passed")
