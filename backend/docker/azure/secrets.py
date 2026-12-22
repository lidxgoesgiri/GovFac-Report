#!/usr/bin/env python3
"""Menyamakan rahasia di backend/.env dengan Azure Key Vault. Dijalankan di VM sebagai root.

    secrets.py pull   Key Vault -> .env   (dipanggil deploy.sh setiap pemasangan)
    secrets.py push   .env -> Key Vault   (sekali saja, saat pertama pindah ke Key Vault)

Nama vault dibaca dari KEY_VAULT_NAME di .env; bila kosong, skrip ini tidak melakukan apa pun.
VM masuk ke Key Vault dengan managed identity-nya, jadi tidak ada kunci tambahan yang disimpan.
Keluarannya hanya nama rahasia, tidak pernah isinya. Panduan: backend/docs/DEPLOY.md
"""
import json
import os
import re
import sys
import tempfile
import urllib.parse
import urllib.request

ENV_FILE = os.environ.get("ENV_FILE", "/home/azureuser/GovFac-Report/backend/.env")
IMDS = os.environ.get("IMDS", "http://169.254.169.254")
VAULT_URL = os.environ.get("VAULT_URL", "https://{name}.vault.azure.net")
API_VERSION = "7.4"

# Yang dipindahkan oleh `push`. `pull` mengambil semua yang ada di vault.
SECRET_KEYS = [
    "APP_KEY",
    "JWT_SECRET",
    "DB_PASSWORD",
    "REDIS_PASSWORD",
    "REVERB_APP_SECRET",
    "MAIL_PASSWORD",
    "ANTHROPIC_API_KEY",
    "GEMINI_API_KEY",
    "APPLICATIONINSIGHTS_CONNECTION_STRING",
]


def call(url, token=None, method="GET", body=None, headers=None):
    headers = dict(headers or {})
    if token:
        headers["Authorization"] = f"Bearer {token}"
    data = None
    if body is not None:
        data = json.dumps(body).encode()
        headers["Content-Type"] = "application/json"
    request = urllib.request.Request(url, data=data, method=method, headers=headers)
    with urllib.request.urlopen(request, timeout=20) as response:
        return json.load(response)


def parse_value(raw):
    """Isi seperti yang dibaca Docker Compose, atau None bila Compose bisa mengubahnya ($, \\, #)."""
    raw = raw.strip()
    if len(raw) >= 2 and raw[0] == raw[-1] == "'":
        return raw[1:-1]
    if re.search(r"[$\\]| #", raw):
        return None
    if len(raw) >= 2 and raw[0] == raw[-1] == '"':
        return raw[1:-1]
    return raw


def read_env():
    with open(ENV_FILE, encoding="utf-8", newline="") as file:
        lines = file.read().splitlines()
    values = {}
    for line in lines:
        match = re.match(r"([A-Z][A-Z0-9_]*)=(.*)$", line)
        if match:
            values[match.group(1)] = parse_value(match.group(2))
    return lines, values


def write_env(lines):
    """Ditulis ke berkas sementara lalu ditukar, supaya .env tidak pernah setengah jadi."""
    owner = os.stat(ENV_FILE)
    descriptor, path = tempfile.mkstemp(dir=os.path.dirname(ENV_FILE), prefix=".env.")
    try:
        with os.fdopen(descriptor, "w", encoding="utf-8", newline="\n") as file:
            file.write("\n".join(lines) + "\n")
        os.chmod(path, 0o600)
        if hasattr(os, "chown"):
            os.chown(path, owner.st_uid, owner.st_gid)
        os.replace(path, ENV_FILE)
    except BaseException:
        os.unlink(path)
        raise


def access_token():
    query = urllib.parse.urlencode({"api-version": "2018-02-01", "resource": "https://vault.azure.net"})
    return call(f"{IMDS}/metadata/identity/oauth2/token?{query}", headers={"Metadata": "true"})["access_token"]


def pull(vault, token):
    lines, current = read_env()
    names = []
    url = f"{vault}/secrets?api-version={API_VERSION}"
    while url:
        page = call(url, token)
        names += [item["id"].rsplit("/", 1)[-1] for item in page["value"] if item["attributes"]["enabled"]]
        url = page.get("nextLink")

    changed = []
    for name in sorted(names):
        key = name.replace("-", "_")
        if not re.fullmatch(r"[A-Z][A-Z0-9_]*", key):
            continue
        value = call(f"{vault}/secrets/{name}?api-version={API_VERSION}", token)["value"]
        if current.get(key) == value:
            continue
        if "'" in value or "\n" in value:
            sys.exit(f"Isi {name} memakai tanda kutip tunggal atau baris baru, tidak bisa ditulis ke .env.")
        # Kutip tunggal: Docker Compose membacanya apa adanya, termasuk tanda $.
        line = f"{key}='{value}'"
        positions = [i for i, old in enumerate(lines) if old.startswith(f"{key}=")]
        if positions:
            # Bila ada baris ganda, yang berlaku adalah yang terakhir.
            lines[positions[-1]] = line
        else:
            lines.append(line)
        changed.append(key)

    if changed:
        write_env(lines)
    print(f"Key Vault: {len(names)} rahasia, diperbarui: {', '.join(changed) or 'tidak ada'}")


def push(vault, token):
    _, current = read_env()
    for key in SECRET_KEYS:
        value = current.get(key, "")
        if value is None:
            print(f"{key}: DILEWATI, isinya memakai $, \\ atau #. Beri kutip tunggal di .env lalu ulangi")
            continue
        if value in ("", "null"):
            print(f"{key}: kosong, dilewati")
            continue
        name = key.replace("_", "-")
        call(f"{vault}/secrets/{name}?api-version={API_VERSION}", token, "PUT", {"value": value})
        stored = call(f"{vault}/secrets/{name}?api-version={API_VERSION}", token)["value"]
        print(f"{key}: {'tersimpan' if stored == value else 'TIDAK SAMA'}")


def main():
    if len(sys.argv) != 2 or sys.argv[1] not in ("pull", "push"):
        sys.exit("Pakai: secrets.py pull|push")
    name = read_env()[1].get("KEY_VAULT_NAME", "")
    if not name:
        print("KEY_VAULT_NAME kosong, Key Vault dilewati.")
        return
    {"pull": pull, "push": push}[sys.argv[1]](VAULT_URL.format(name=name), access_token())


main()
