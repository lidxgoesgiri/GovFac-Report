#!/usr/bin/env python3
"""Menguji alur lintas peran di staging lewat API, seperti yang dilakukan pengguna di browser.

Dijalankan `staging.sh test`. Akunnya dari AccountSeeder, dan skrip ini menolak alamat produksi
karena membuat laporan sungguhan. Setiap langkah ditulis LOLOS atau GAGAL.

Env: UAT_URL, UAT_PASSWORD, dan UAT_CONNECT (alamat IP tujuan, bila berbeda dari DNS).
"""
import datetime
import http.cookiejar
import json
import os
import random
import socket
import struct
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid
import zlib

BASE = os.environ["UAT_URL"].rstrip("/")
PASSWORD = os.environ["UAT_PASSWORD"]

if urllib.parse.urlsplit(BASE).port in (None, 80, 443):
    sys.exit("UAT hanya untuk staging (port 8443), bukan produksi.")

if os.environ.get("UAT_CONNECT"):
    resolve = socket.getaddrinfo
    host = urllib.parse.urlsplit(BASE).hostname
    socket.getaddrinfo = lambda name, *rest, **more: resolve(os.environ["UAT_CONNECT"] if name == host else name, *rest, **more)

failures = 0


def check(label, passed, detail=""):
    global failures
    failures += not passed
    print(("LOLOS  " if passed else "GAGAL  ") + label + ("" if passed else f"  -> {str(detail)[:300]}"))
    return passed


def must(label, passed, detail=""):
    """Langkah yang dibutuhkan langkah berikutnya: bila gagal, sisanya tidak ada artinya."""
    if not check(label, passed, detail):
        finish()


def finish():
    print("Semua langkah lolos." if failures == 0 else f"{failures} langkah gagal.")
    sys.exit(1 if failures else 0)


def png(width, height):
    """Gambar acak, supaya tidak dianggap foto kembar dari uji sebelumnya."""
    rows = b"".join(b"\0" + random.randbytes(width * 3) for _ in range(height))
    chunk = lambda kind, data: struct.pack(">I", len(data)) + kind + data + struct.pack(">I", zlib.crc32(kind + data))
    return b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR", struct.pack(">2I5B", width, height, 8, 2, 0, 0, 0)) + chunk(b"IDAT", zlib.compress(rows)) + chunk(b"IEND", b"")


def multipart(fields, files):
    boundary = uuid.uuid4().hex
    body = b""
    for name, value in fields:
        body += f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"\r\n\r\n{value}\r\n'.encode()
    for name, content in files:
        body += f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"; filename="{name.strip("[]")}.png"\r\nContent-Type: image/png\r\n\r\n'.encode() + content + b"\r\n"
    return body + f"--{boundary}--\r\n".encode(), f"multipart/form-data; boundary={boundary}"


class Session:
    """Satu peran di satu browser: cookie dan token CSRF-nya sendiri."""

    def __init__(self, email=None):
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))
        if email:
            status, body, _ = self.call("POST", "/auth/login", {"email": email, "password": PASSWORD})
            must(f"login {email}", status == 200, body.get("message", status))

    def call(self, method, path, data=None, files=None):
        headers = {"Accept": "application/json", "Origin": BASE}
        body = None
        if files is not None:
            body, headers["Content-Type"] = multipart(data, files)
        elif data is not None:
            body, headers["Content-Type"] = json.dumps(data).encode(), "application/json"
        for cookie in self.jar:
            if cookie.name == "XSRF-TOKEN":
                headers["X-XSRF-TOKEN"] = urllib.parse.unquote(cookie.value)
        request = urllib.request.Request(f"{BASE}/api/v1{path}", data=body, method=method, headers=headers)
        try:
            with self.opener.open(request, timeout=30) as response:
                status, raw, kind = response.status, response.read(), response.headers.get_content_type()
        except urllib.error.HTTPError as error:
            status, raw, kind = error.code, error.read(), error.headers.get_content_type()
        return status, json.loads(raw) if kind == "application/json" and raw else {"raw": raw}, kind

    def report(self, report_id):
        return self.call("GET", f"/reports/{report_id}")[1].get("data", {})


def after_ai(session, report_id):
    for _ in range(30):
        report = session.report(report_id)
        if report.get("status") != "ai_validation":
            break
        time.sleep(1)
    return report


def submit(session, title, description, code):
    fields = [
        ("title", title), ("description", description), ("location", f"Jalan Uji {code}, Surabaya"),
        ("latitude", round(random.uniform(-7.9, -7.2), 6)), ("longitude", round(random.uniform(112.1, 112.8), 6)),
        ("tags[]", "ujicoba"), ("tags[]", "jalan"),
    ]
    status, body, _ = session.call("POST", "/reports", fields, [("photos[]", png(120, 90))])
    must(f"warga mengirim laporan: {title}", status == 201, body)
    return body["data"]["id"]


def main():
    code = uuid.uuid4().hex[:6].upper()
    days = lambda count: (datetime.datetime.now(datetime.timezone(datetime.timedelta(hours=7))).date() + datetime.timedelta(days=count)).isoformat()

    print(f"UAT {BASE}")
    with urllib.request.urlopen(f"{BASE}/admin/dashboard", timeout=20) as page:
        check("halaman web terbuka", b'<div id="root"' in page.read())

    guest = Session()
    check("tamu ditolak (401)", guest.call("GET", "/auth/me")[0] == 401)

    citizen, admin, government = (Session(f"{name}@benahi.local") for name in ("warga", "admin", "pemerintah"))
    check("warga tidak bisa membuka antrean admin (403)", citizen.call("GET", "/admin/reports/queue")[0] == 403)
    check("admin tidak bisa membuka antrean pemerintah (403)", admin.call("GET", "/gov/reports/queue")[0] == 403)

    print("\nAlur 1: laporan sampai dijadwalkan")
    report_id = submit(citizen, f"Jembatan ambruk {code}", "Bahaya besar, tepi jembatan ambruk lima meter dan mengancam pengendara.", code)
    report = after_ai(citizen, report_id)
    must("lolos pemeriksaan AI", report.get("status") == "admin_review", report.get("status"))
    photo = report["photos"][0]["url"]
    with urllib.request.urlopen(photo, timeout=20) as image:
        check("foto terbuka dari tautannya", image.read(4) == b"\x89PNG")
    try:
        urllib.request.urlopen(photo.split("?")[0], timeout=20)
        check("foto tidak terbuka tanpa tautan sah", False, "terbuka")
    except urllib.error.HTTPError:
        check("foto tidak terbuka tanpa tautan sah", True)

    listed = lambda session, path: any(item["id"] == report_id for item in session.call("GET", path)[1].get("data", []))
    check("muncul di antrean admin", listed(admin, "/admin/reports/queue"))
    status, body, _ = admin.call("POST", f"/admin/reports/{report_id}/approve", {"note": "Bukti jelas."})
    must("admin menyetujui", status == 200, body)
    check("muncul di komunitas", listed(citizen, "/feed"))
    status, body, _ = admin.call("POST", f"/admin/reports/{report_id}/forward", {})
    must("admin meneruskan ke pemerintah", status == 200, body)
    check("muncul di antrean pemerintah", listed(government, "/gov/reports/queue"))

    signer = [("signer_name", "Pejabat Uji"), ("signer_title", "Kepala Dinas Uji")]
    status, body, _ = government.call("POST", f"/gov/reports/{report_id}/approve", signer, [("signature", png(300, 120))])
    must("pemerintah menyetujui dengan tanda tangan", status == 200, body)
    status, body, _ = government.call("POST", f"/gov/reports/{report_id}/schedule", {"start_date": days(2), "target_end_date": days(10), "executor_name": "PT Uji"})
    must("pemerintah membuat jadwal", status == 201, body)
    status, body, _ = government.call("PATCH", f"/gov/reports/{report_id}/schedule", {"start_date": days(2), "target_end_date": days(14), "reason": "Prakiraan hujan lebat."})
    check("pemerintah menggeser jadwal", status == 200, body)

    schedule = citizen.call("GET", f"/reports/{report_id}/schedule")[1].get("data", {})
    check("warga melihat jadwal baru dan alasannya", schedule.get("target_end_date") == days(14) and len(schedule.get("changes", [])) == 1, schedule)
    for name, session in (("warga", citizen), ("admin", admin), ("pemerintah", government)):
        status, body, kind = session.call("GET", f"/reports/{report_id}/pdf")
        check(f"{name} mengunduh PDF", status == 200 and body.get("raw", b"").startswith(b"%PDF"), status)
    history = [item["to_status"] for item in citizen.call("GET", f"/reports/{report_id}/history")[1].get("data", [])]
    check("riwayat status lengkap", history == ["ai_validation", "admin_review", "approved", "forwarded", "gov_approved", "scheduled"], history)
    check("warga menerima notifikasi", citizen.call("GET", "/notifications/unread-count")[1].get("data", {}) != {} and citizen.call("GET", "/notifications")[1].get("data") != [])

    print("\nAlur 2: ditolak, diperbaiki, lalu disetujui")
    report_id = submit(citizen, f"Lampu mati {code}", "Lampu rusak.", code)
    report = after_ai(citizen, report_id)
    must("AI menolak deskripsi yang terlalu singkat", report.get("status") == "rejected", report.get("status"))
    revision = {"title": f"Lampu jalan mati {code}", "description": "Lima tiang lampu mati total sepanjang dua ratus meter sejak seminggu lalu.", "tags": ["lampu"]}
    status, body, _ = citizen.call("PUT", f"/reports/{report_id}", revision)
    must("warga memperbaiki laporan", status == 200, body)
    report = after_ai(citizen, report_id)
    must("perbaikan lolos AI", report.get("status") == "admin_review", report.get("status"))
    status, body, _ = admin.call("POST", f"/admin/reports/{report_id}/reject", {"reason_category": "unclear_evidence", "note": "Foto kurang jelas."})
    check("admin menolak dengan alasan", status == 200 and citizen.report(report_id).get("status") == "rejected", body)

    print()
    finish()


main()
