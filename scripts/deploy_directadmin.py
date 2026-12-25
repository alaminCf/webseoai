#!/usr/bin/env python3
"""
Deploy Web SEO AI (Next.js static frontend + Laravel backend source) to DirectAdmin.
Reads credentials exclusively from environment variables:
  DA_HOST      e.g. drh3.hostwhitelabel.com (or https://drh3.hostwhitelabel.com:2222)
  DA_USER      DirectAdmin username
  DA_PASSWORD  DirectAdmin password or Login Key
  DA_DOMAIN    Optional, defaults to webseoai.techboloy.com
"""

import base64
import json
import os
import ssl
import sys
import time
import urllib.parse
import urllib.request
import uuid


def normalize_host(raw_host: str) -> str:
    host = raw_host.strip().rstrip("/")
    if not host.startswith("http://") and not host.startswith("https://"):
        host = f"https://{host}"
    if ":" not in host.split("://", 1)[1]:
        host = f"{host}:2222"
    return host


class DirectAdminClient:
    def __init__(self, host: str, user: str, password: str) -> None:
        self.host = normalize_host(host)
        token = base64.b64encode(f"{user}:{password}".encode("utf-8")).decode("ascii")
        self.auth_header = f"Basic {token}"
        self.ssl_ctx = ssl.create_default_context()
        self.ssl_ctx.check_hostname = False
        self.ssl_ctx.verify_mode = ssl.CERT_NONE

    def _check_response(self, label: str, status: int, body: str, allow_missing: bool = False) -> None:
        stripped = body.strip()
        # Reject HTML login/rate-limit/error pages masquerading as HTTP 200
        if stripped.lower().startswith("<!doctype") or stripped.lower().startswith("<html"):
            raise RuntimeError(
                f"DirectAdmin {label} returned HTML instead of API response (HTTP {status}): {stripped[:300]}"
            )
        parsed = urllib.parse.parse_qs(stripped)
        if "error" not in parsed:
            raise RuntimeError(
                f"DirectAdmin {label} returned unexpected response without error flag (HTTP {status}): {stripped[:300]}"
            )
        err_val = parsed["error"][0]
        if status >= 400 or (err_val != "0" and not allow_missing):
            detail = parsed.get("details", parsed.get("text", [stripped[:300]]))[0]
            raise RuntimeError(f"DirectAdmin {label} failed (HTTP {status}, error={err_val}): {detail}")
        print(f"OK [{label}] HTTP {status} error={err_val}")

    def _pace(self) -> None:
        time.sleep(0.4)

    def post(self, endpoint: str, data: dict, label: str, allow_missing: bool = False) -> str:
        self._pace()
        encoded = urllib.parse.urlencode(data).encode("utf-8")
        req = urllib.request.Request(
            f"{self.host}/{endpoint}",
            data=encoded,
            headers={
                "Authorization": self.auth_header,
                "Content-Type": "application/x-www-form-urlencoded",
            },
        )
        with urllib.request.urlopen(req, timeout=120, context=self.ssl_ctx) as resp:
            body = resp.read().decode("utf-8", errors="replace")
            self._check_response(label, resp.status, body, allow_missing=allow_missing)
            return body

    def upload(self, remote_dir: str, filename: str, file_path: str, label: str) -> str:
        self._pace()
        with open(file_path, "rb") as fh:
            content_bytes = fh.read()
        boundary = "----WebSeoAiDeploy" + uuid.uuid4().hex
        parts = []
        for k, v in [("action", "upload"), ("path", remote_dir)]:
            parts.append(
                f"--{boundary}\r\n"
                f'Content-Disposition: form-data; name="{k}"\r\n\r\n'
                f"{v}\r\n".encode("utf-8")
            )
        parts.append(
            (
                f"--{boundary}\r\n"
                f'Content-Disposition: form-data; name="file1"; filename="{filename}"\r\n'
                f"Content-Type: application/octet-stream\r\n\r\n"
            ).encode("utf-8")
            + content_bytes
            + b"\r\n"
        )
        parts.append(f"--{boundary}--\r\n".encode("utf-8"))
        req = urllib.request.Request(
            f"{self.host}/CMD_API_FILE_MANAGER",
            data=b"".join(parts),
            headers={
                "Authorization": self.auth_header,
                "Content-Type": f"multipart/form-data; boundary={boundary}",
            },
        )
        with urllib.request.urlopen(req, timeout=180, context=self.ssl_ctx) as resp:
            body = resp.read().decode("utf-8", errors="replace")
            self._check_response(label, resp.status, body)
            return body

    def extract(self, archive_remote_path: str, target_dir: str, label: str) -> None:
        self.post(
            "CMD_API_FILE_MANAGER",
            {
                "action": "extract",
                "page": "2",
                "path": archive_remote_path,
                "directory": target_dir,
            },
            label=label,
        )

    def delete(self, parent_dir: str, target_remote_path: str, label: str, allow_missing: bool = False) -> None:
        self.post(
            "CMD_API_FILE_MANAGER",
            {
                "action": "multiple",
                "button": "delete",
                "trash": "0",
                "path": parent_dir,
                "select0": target_remote_path,
            },
            label=label,
            allow_missing=allow_missing,
        )


def verify_live_urls(domain: str) -> None:
    urls = [
        f"https://{domain}/",
        f"https://{domain}/admin",
        f"https://{domain}/upgrade",
        f"https://{domain}/favicon.ico",
        f"https://{domain}/brand/webseoai-logo.png",
        f"https://{domain}/brand/webseoai-icon.png",
        f"https://{domain}/privacy",
        f"https://{domain}/terms",
    ]
    for url in urls:
        req = urllib.request.Request(url, headers={"User-Agent": "WebSeoAi-CI-Verifier/1.0"})
        with urllib.request.urlopen(req, timeout=30) as resp:
            size = len(resp.read())
            print(f"LIVE CHECK OK [{resp.status}] {url} ({size} bytes)")
            if resp.status != 200 or size == 0:
                raise RuntimeError(f"Live verification failed for {url}: HTTP {resp.status} ({size} bytes)")

    expected_commit = os.environ.get("EXPECTED_COMMIT", "").strip()
    if expected_commit:
        meta_url = f"https://{domain}/deploy-meta.json?t={int(time.time())}"
        req = urllib.request.Request(meta_url, headers={"User-Agent": "WebSeoAi-CI-Verifier/1.0", "Cache-Control": "no-cache"})
        with urllib.request.urlopen(req, timeout=30) as resp:
            meta = json.loads(resp.read().decode("utf-8", errors="replace"))
            live_commit = str(meta.get("commit", "")).strip()
            print(f"LIVE DEPLOY META OK: commit={live_commit} (expected={expected_commit})")
            if live_commit != expected_commit:
                raise RuntimeError(
                    f"Live site is still serving stale commit {live_commit} instead of {expected_commit}!"
                )


def main() -> int:
    host = os.environ.get("DA_HOST", "").strip()
    user = os.environ.get("DA_USER", "").strip()
    password = os.environ.get("DA_PASSWORD", "").strip()
    domain = os.environ.get("DA_DOMAIN", "webseoai.techboloy.com").strip()

    if not host or not user or not password:
        print(
            "ERROR: Missing required secrets/env vars: DA_HOST, DA_USER, DA_PASSWORD.\n"
            "Add them in GitHub Repo -> Settings -> Secrets and variables -> Actions.",
            file=sys.stderr,
        )
        return 1

    backend_tar = os.environ.get("BACKEND_ARCHIVE", "/tmp/backend_deploy.tar.gz")
    public_tar = os.environ.get("PUBLIC_ARCHIVE", "/tmp/public_deploy.tar.gz")

    da = DirectAdminClient(host, user, password)
    backend_dir = f"/domains/{domain}/backend"
    public_dir = f"/domains/{domain}/public_html"

    # 1. Deploy Laravel backend source updates (preserving .env, vendor/, storage/)
    if os.path.isfile(backend_tar):
        archive_name = "backend_deploy.tar.gz"
        da.upload(backend_dir, archive_name, backend_tar, "upload backend archive")
        da.extract(f"{backend_dir}/{archive_name}", backend_dir, "extract backend archive")
        da.delete(backend_dir, f"{backend_dir}/{archive_name}", "cleanup backend archive", allow_missing=True)
        # Clear stale compiled Laravel route/config caches so newly added API routes take effect immediately!
        cache_dir = f"{backend_dir}/bootstrap/cache"
        da.delete(cache_dir, f"{cache_dir}/routes-v7.php", "clear stale routes-v7.php cache", allow_missing=True)
        da.delete(cache_dir, f"{cache_dir}/config.php", "clear stale config.php cache", allow_missing=True)

    # 2. Deploy Next.js static frontend export (preserving .htaccess & api-bridge.php)
    if os.path.isfile(public_tar):
        archive_name = "public_deploy.tar.gz"
        da.delete(public_dir, f"{public_dir}/_next", "remove stale _next chunks", allow_missing=True)
        da.upload(public_dir, archive_name, public_tar, "upload frontend archive")
        da.extract(f"{public_dir}/{archive_name}", public_dir, "extract frontend archive")
        da.delete(public_dir, f"{public_dir}/{archive_name}", "cleanup frontend archive", allow_missing=True)

    # 3. Verify live site & new brand assets
    verify_live_urls(domain)
    print(f"DEPLOYMENT COMPLETE: https://{domain}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
