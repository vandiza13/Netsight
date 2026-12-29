#!/usr/bin/env python3
"""Host-side Netsight updater triggered by a narrow file queue.

The web container can only write one structured request. This process ignores
URLs and commands from that request, independently resolves the latest trusted
release, verifies SHA256SUMS, and invokes the fixed netsight-ctl update path.
"""

from __future__ import annotations

import argparse
import fcntl
import hashlib
import json
import os
import re
import gzip
import shutil
import subprocess
import sys
import time
import urllib.error
import urllib.request
from datetime import datetime, timezone
from pathlib import Path
from typing import Any

SEMVER_RE = re.compile(r"^(\d+)\.(\d+)\.(\d+)$")
REQUEST_ID_RE = re.compile(r"^[A-Za-z0-9_-]{8,80}$")
DEFAULT_REPO = "vandiza13/Netsight"
TOOLKIT_FILES = (
    "netsight-ctl",
    "netsight-updater.py",
    "compose.base.yml",
    "env.defaults",
    "mongo-init.js",
    "install.sh",
)
ACTIVE_STATES = {"queued", "checking", "downloading", "verifying", "backing_up", "updating", "restarting"}


def now_iso() -> str:
    return datetime.now(timezone.utc).isoformat().replace("+00:00", "Z")


def parse_semver(value: str) -> tuple[int, int, int]:
    match = SEMVER_RE.match(str(value).strip().lstrip("v"))
    if not match:
        raise ValueError(f"Versi tidak valid: {value!r}")
    return tuple(int(part) for part in match.groups())  # type: ignore[return-value]


def sha256_file(path: Path) -> str:
    digest = hashlib.sha256()
    with path.open("rb") as handle:
        for chunk in iter(lambda: handle.read(1024 * 1024), b""):
            digest.update(chunk)
    return digest.hexdigest()


def parse_sha256sums(text: str) -> dict[str, str]:
    result: dict[str, str] = {}
    for line in text.splitlines():
        match = re.match(r"^([a-fA-F0-9]{64})\s+\*?(.+?)\s*$", line.strip())
        if match:
            result[Path(match.group(2)).name] = match.group(1).lower()
    return result


def atomic_write_json(path: Path, payload: dict[str, Any], mode: int = 0o640) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    tmp = path.with_name(f".{path.name}.{os.getpid()}.tmp")
    tmp.write_text(json.dumps(payload, indent=2) + "\n", encoding="utf-8")
    os.chmod(tmp, mode)
    os.replace(tmp, path)
    try:
        os.chown(path, 0, 82)
    except OSError:
        pass


def load_env(path: Path) -> dict[str, str]:
    values: dict[str, str] = {}
    if not path.is_file():
        return values
    for raw in path.read_text(encoding="utf-8", errors="replace").splitlines():
        line = raw.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, value = line.split("=", 1)
        value = value.strip().strip('"').strip("'")
        values[key.strip()] = value
    return values


def http_get(url: str, headers: dict[str, str] | None = None, timeout: int = 30) -> bytes:
    if not url.startswith("https://"):
        raise ValueError("URL rilis wajib HTTPS")
    request = urllib.request.Request(
        url,
        headers={"Accept": "application/json", "User-Agent": "netsight-updater/1.0", **(headers or {})},
    )
    with urllib.request.urlopen(request, timeout=timeout) as response:
        return response.read()


def download(url: str, destination: Path, progress=None) -> None:
    if not url.startswith("https://"):
        raise ValueError("URL unduhan wajib HTTPS")
    destination.parent.mkdir(parents=True, exist_ok=True)
    tmp = destination.with_name(destination.name + ".part")
    request = urllib.request.Request(url, headers={"User-Agent": "netsight-updater/1.0"})
    downloaded = 0
    with urllib.request.urlopen(request, timeout=60) as response, tmp.open("wb") as handle:
        total = int(response.headers.get("Content-Length") or 0)
        while True:
            chunk = response.read(1024 * 1024)
            if not chunk:
                break
            handle.write(chunk)
            downloaded += len(chunk)
            if progress:
                progress(downloaded, total)
    os.replace(tmp, destination)


class Updater:
    def __init__(self, install_dir: Path):
        self.install_dir = install_dir
        self.root = install_dir / "updater"
        self.queue = self.root / "queue"
        self.status_path = self.root / "status.json"
        self.log_path = self.root / "logs" / "updater.log"
        self.request: dict[str, Any] = {}
        self.status: dict[str, Any] = {}

    def ensure_layout(self) -> None:
        for path in (self.queue, self.root / "logs", self.root / "downloads"):
            path.mkdir(parents=True, exist_ok=True)
            try:
                os.chown(path, 0, 82)
                os.chmod(path, 0o2770)
            except OSError:
                pass

    def set_status(self, state: str, message: str, **extra: Any) -> None:
        self.status.update(
            {
                "request_id": self.request.get("request_id"),
                "state": state,
                "message": message,
                "target_version": self.request.get("target_version"),
                "updated_at": now_iso(),
                **extra,
            }
        )
        atomic_write_json(self.status_path, self.status)
        self.log_path.parent.mkdir(parents=True, exist_ok=True)
        with self.log_path.open("a", encoding="utf-8") as handle:
            handle.write(f"{now_iso()} [{state}] {message}\n")

    def is_legacy(self) -> bool:
        return (self.install_dir / "docker-compose.yml").is_file() and not (self.install_dir / "compose.base.yml").is_file()

    def current_version(self) -> str:
        marker = self.install_dir / ".current_version"
        if marker.is_file():
            return marker.read_text(encoding="utf-8").strip().lstrip("v")
        env = load_env(self.install_dir / ".env.images")
        if env.get("APP_VERSION"):
            return env["APP_VERSION"].lstrip("v")
        env = load_env(self.install_dir / ".env")
        return env.get("APP_VERSION", "0.0.0").lstrip("v")

    def resolve_github_release(self, target: str) -> dict[str, Any]:
        env = load_env(self.install_dir / ".env")
        repo = env.get("NETSIGHT_GITHUB_REPO", DEFAULT_REPO).strip() or DEFAULT_REPO
        if not re.fullmatch(r"[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+", repo):
            raise RuntimeError("Konfigurasi repo rilis tidak valid")
        payload = json.loads(http_get(f"https://api.github.com/repos/{repo}/releases/latest"))
        tag = str(payload.get("tag_name", "")).lstrip("v")
        if tag != target:
            raise RuntimeError(f"Versi terbaru tepercaya adalah v{tag}, bukan v{target}. Cek update lagi.")
        assets = {
            str(asset.get("name")): str(asset.get("browser_download_url"))
            for asset in payload.get("assets", [])
            if isinstance(asset, dict)
        }
        required = ["release-manifest.json", "SHA256SUMS", f"netsight-bundle-{target}.tar.zst", *TOOLKIT_FILES]
        missing = [name for name in required if not assets.get(name, "").startswith("https://github.com/")]
        if missing:
            raise RuntimeError("Aset rilis tidak lengkap: " + ", ".join(missing))
        return {"version": target, "assets": assets, "source": "github"}

    def resolve_central_release(self, target: str) -> dict[str, Any] | None:
        env = load_env(self.install_dir / ".env")
        channel = env.get("NETSIGHT_UPDATE_CHANNEL", "stable")
        url = env.get("NETSIGHT_RELEASES_URL", "").strip() or "https://install-netsight.vandiza.com/latest.json"
        if False:
            central = env.get("NETSIGHT_CENTRAL_URL", "https://central.vandiza.com").rstrip("/")
            url = f"{central}/api/v1/releases?channel={channel}"
        headers = {}
        if env.get("LICENSE_KEY") and not url.endswith("/latest.json"):
            headers["X-License-Key"] = env["LICENSE_KEY"]
        try:
            payload = json.loads(http_get(url, headers=headers, timeout=10))
        except Exception:
            return None
        if not isinstance(payload, dict) or str(payload.get("version", "")).lstrip("v") != target:
            return None
        assets = payload.get("assets") if isinstance(payload.get("assets"), dict) else {}
        # Central metadata alone is not enough to execute an update. It must
        # provide the same checksum-bearing asset set as GitHub releases.
        required = ["release-manifest.json", "SHA256SUMS", f"netsight-bundle-{target}.tar.zst", *TOOLKIT_FILES]
        if any(not str(assets.get(name, "")).startswith("https://") for name in required):
            return None
        return {"version": target, "assets": {str(k): str(v) for k, v in assets.items()}, "source": "public" if url.endswith("/latest.json") else "central"}

    def prepare_release(self, target: str) -> tuple[Path, Path, dict[str, Any]]:
        release = self.resolve_central_release(target) or self.resolve_github_release(target)
        assets: dict[str, str] = release["assets"]
        stage = self.root / "downloads" / target
        if stage.exists():
            shutil.rmtree(stage)
        stage.mkdir(parents=True)

        self.set_status("downloading", "Mengunduh manifest dan checksum rilis", progress_percent=5)
        download(assets["SHA256SUMS"], stage / "SHA256SUMS")
        sums = parse_sha256sums((stage / "SHA256SUMS").read_text(encoding="utf-8"))
        if not sums:
            raise RuntimeError("SHA256SUMS kosong atau tidak valid")

        for name in ("release-manifest.json", *TOOLKIT_FILES):
            download(assets[name], stage / name)
            expected = sums.get(name, "")
            if not expected or sha256_file(stage / name) != expected:
                raise RuntimeError(f"Checksum tidak cocok untuk {name}")

        manifest = json.loads((stage / "release-manifest.json").read_text(encoding="utf-8"))
        if str(manifest.get("version", "")).lstrip("v") != target:
            raise RuntimeError("Versi manifest tidak cocok dengan target update")
        bundle_name = f"netsight-bundle-{target}.tar.zst"
        bundle_meta = manifest.get("offline_bundle") if isinstance(manifest.get("offline_bundle"), dict) else {}
        expected_bundle = str(bundle_meta.get("sha256", "")).lower()
        if not expected_bundle or sums.get(bundle_name) != expected_bundle:
            raise RuntimeError("Checksum bundle pada manifest dan SHA256SUMS tidak cocok")

        def progress(done: int, total: int) -> None:
            percent = 10 + int((done / total) * 45) if total else 25
            self.set_status(
                "downloading",
                "Mengunduh paket update Netsight",
                progress_percent=min(percent, 55),
                downloaded_bytes=done,
                total_bytes=total or None,
            )

        download(assets[bundle_name], stage / bundle_name, progress=progress)
        self.set_status("verifying", "Memverifikasi checksum paket update", progress_percent=58)
        if sha256_file(stage / bundle_name) != expected_bundle:
            raise RuntimeError("Checksum bundle update tidak cocok")
        return stage, stage / bundle_name, manifest

    def install_toolkit(self, stage: Path) -> None:
        scripts = self.install_dir / "scripts"
        scripts.mkdir(parents=True, exist_ok=True)
        replacements = {
            "netsight-ctl": scripts / "netsight-ctl",
            "netsight-updater.py": scripts / "netsight-updater.py",
        }
        if not self.is_legacy():
            replacements.update({
                "compose.base.yml": self.install_dir / "compose.base.yml",
                "env.defaults": self.install_dir / "env.defaults",
                "mongo-init.js": self.install_dir / "docker" / "mongo-init.js",
                "install.sh": self.install_dir / "install.sh",
            })
        for name, destination in replacements.items():
            destination.parent.mkdir(parents=True, exist_ok=True)
            if destination.is_file():
                shutil.copy2(destination, destination.with_name(destination.name + ".previous"))
            shutil.copy2(stage / name, destination)
        os.chmod(scripts / "netsight-ctl", 0o755)
        os.chmod(scripts / "netsight-updater.py", 0o755)
        if not self.is_legacy():
            os.chmod(self.install_dir / "install.sh", 0o755)
        link = Path("/usr/local/bin/netsight-ctl")
        try:
            if link.exists() or link.is_symlink():
                link.unlink()
            link.symlink_to(scripts / "netsight-ctl")
        except OSError:
            pass

    def run_update(self, stage: Path, bundle: Path) -> None:
        ctl = self.install_dir / "scripts" / "netsight-ctl"
        self.set_status("backing_up", "Membuat backup sebelum update", progress_percent=62)
        command = [
            sys.executable,
            str(ctl),
            "--dir",
            str(self.install_dir),
            "update",
            "--manifest",
            str(stage / "release-manifest.json"),
            "--bundle",
            str(bundle),
            "--yes",
        ]
        process = subprocess.Popen(
            command,
            stdout=subprocess.PIPE,
            stderr=subprocess.STDOUT,
            text=True,
            bufsize=1,
        )
        tail: list[str] = []
        assert process.stdout is not None
        for line in process.stdout:
            clean = line.rstrip()
            if clean:
                tail = (tail + [clean])[-30:]
                lower = clean.lower()
                if "backup" in lower:
                    state, percent = "backing_up", 68
                elif "rollback" in lower:
                    state, percent = "restarting", 90
                elif "healthcheck" in lower or "kesehatan" in lower:
                    state, percent = "restarting", 88
                elif "mengalihkan" in lower or "migrasi" in lower:
                    state, percent = "updating", 80
                else:
                    state, percent = "updating", 74
                self.set_status(state, clean[:240], progress_percent=percent, log_tail=tail)
        return_code = process.wait()
        if return_code != 0:
            raise RuntimeError("netsight-ctl update gagal. Rollback otomatis sudah dicoba oleh netsight-ctl.")


    def _run(self, command: list[str], *, check: bool = True) -> subprocess.CompletedProcess[str]:
        return subprocess.run(command, cwd=self.install_dir, text=True, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, check=check)

    def _legacy_health(self) -> bool:
        env = load_env(self.install_dir / ".env")
        url = env.get("NETSIGHT_LEGACY_HEALTH_URL", "http://127.0.0.1:8080/up")
        host = env.get("NETSIGHT_LEGACY_HEALTH_HOST", "netsight.vandiza.com")
        for _ in range(30):
            result = subprocess.run(
                ["curl", "-fsS", "--max-time", "5", "-H", f"Host: {host}", url],
                stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, check=False,
            )
            if result.returncode == 0:
                return True
            time.sleep(2)
        return False

    def run_legacy_update(self, bundle: Path, manifest: dict[str, Any], target: str) -> None:
        images = manifest.get("images") if isinstance(manifest.get("images"), dict) else {}
        app_ref = str(images.get("app", "")).split("@")[0]
        web_ref = str(images.get("web", "")).split("@")[0]
        if not app_ref.endswith(f":{target}") or not web_ref.endswith(f":{target}"):
            raise RuntimeError("Image rilis tidak cocok dengan versi target")

        backup = self.root / "backups" / f"{datetime.now(timezone.utc):%Y%m%d%H%M%S}-v{target}"
        backup.mkdir(parents=True, exist_ok=False)
        os.chmod(backup, 0o700)
        self.set_status("backing_up", "Membuat backup", progress_percent=62)
        dump = subprocess.Popen(
            ["docker", "compose", "exec", "-T", "db", "pg_dump", "-U", "netsight", "netsight"],
            cwd=self.install_dir, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
        )
        assert dump.stdout is not None
        with gzip.open(backup / "database.sql.gz", "wb") as handle:
            shutil.copyfileobj(dump.stdout, handle)
        if dump.wait() != 0:
            raise RuntimeError("Backup database gagal")
        for name in ("docker-compose.yml", ".env", ".current_version"):
            source = self.install_dir / name
            if source.is_file():
                shutil.copy2(source, backup / name)
        previous = self._run(["docker", "inspect", "netsight-app", "--format", "{{.Image}}"]).stdout.strip()
        (backup / "previous_app_image.txt").write_text(previous + "\n", encoding="utf-8")

        self.set_status("updating", "Memuat paket update", progress_percent=70)
        if shutil.which("zstd") is None:
            raise RuntimeError("zstd belum terpasang di server")
        zstd = subprocess.Popen(["zstd", "-dc", str(bundle)], stdout=subprocess.PIPE)
        load = subprocess.Popen(["docker", "load"], stdin=zstd.stdout, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True)
        assert zstd.stdout is not None
        zstd.stdout.close()
        load_out, _ = load.communicate()
        if zstd.wait() != 0 or load.returncode != 0:
            raise RuntimeError("Gagal memuat image update: " + load_out[-300:])

        public = self.install_dir / "public"
        public_new = self.install_dir / "public.new"
        public_old = self.install_dir / "public.old"
        try:
            self._run(["docker", "tag", app_ref, "netsight-app:latest"])
            self._run([
                "docker", "run", "--rm", "--entrypoint", "sh", "--user", "root",
                "-v", f"{self.install_dir}:/mnt", web_ref, "-c",
                "rm -rf /mnt/public.new /mnt/public.old && cp -r /var/www/html/public /mnt/public.new && chown -R 82:82 /mnt/public.new && chmod -R 755 /mnt/public.new",
            ])
            if public.exists():
                os.replace(public, public_old)
            os.replace(public_new, public)
            self.set_status("restarting", "Menyalakan versi baru", progress_percent=82)
            self._run(["docker", "compose", "up", "-d", "--no-build", "--force-recreate", "app", "caddy"])
            self._run(["docker", "compose", "exec", "-T", "app", "php", "artisan", "optimize:clear"])
            self._run(["docker", "compose", "exec", "-T", "app", "php", "artisan", "migrate", "--force"])
            self._run(["docker", "compose", "exec", "-T", "app", "php", "artisan", "queue:restart"], check=False)
            if not self._legacy_health():
                raise RuntimeError("Healthcheck gagal")
        except Exception:
            self.set_status("restarting", "Memulihkan versi lama", progress_percent=90)
            if previous:
                self._run(["docker", "tag", previous, "netsight-app:latest"], check=False)
            if public_old.exists():
                failed = self.install_dir / "public.failed"
                shutil.rmtree(failed, ignore_errors=True)
                if public.exists():
                    os.replace(public, failed)
                os.replace(public_old, public)
            self._run(["docker", "compose", "up", "-d", "--no-build", "--force-recreate", "app", "caddy"], check=False)
            self._legacy_health()
            raise
        (self.install_dir / ".current_version").write_text(target + "\n", encoding="utf-8")
        shutil.rmtree(public_old, ignore_errors=True)

    def process(self) -> int:
        self.ensure_layout()
        request_path = self.queue / "request.json"
        if not request_path.is_file():
            return 0
        lock_path = self.root / "updater.lock"
        with lock_path.open("a+") as lock:
            try:
                fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            except BlockingIOError:
                return 0
            claimed = self.queue / f"processing-{os.getpid()}.json"
            try:
                os.replace(request_path, claimed)
            except FileNotFoundError:
                return 0
            try:
                self.request = json.loads(claimed.read_text(encoding="utf-8"))
                request_id = str(self.request.get("request_id", ""))
                target = str(self.request.get("target_version", "")).lstrip("v")
                if not REQUEST_ID_RE.fullmatch(request_id):
                    raise RuntimeError("ID permintaan update tidak valid")
                parse_semver(target)
                current = self.current_version()
                if parse_semver(target) <= parse_semver(current):
                    raise RuntimeError(f"Target v{target} tidak lebih baru dari v{current}")
                self.status = {
                    "current_version": current,
                    "started_at": now_iso(),
                    "progress_percent": 1,
                }
                self.set_status("checking", "Memvalidasi rilis terbaru", progress_percent=2)
                stage, bundle, manifest = self.prepare_release(target)
                self.install_toolkit(stage)
                # Refresh systemd units from the newly verified toolkit.
                subprocess.run(
                    [sys.executable, str(self.install_dir / "scripts" / "netsight-ctl"), "--dir", str(self.install_dir), "install-updater"],
                    check=False,
                    stdout=subprocess.DEVNULL,
                    stderr=subprocess.DEVNULL,
                )
                if self.is_legacy():
                    self.run_legacy_update(bundle, manifest, target)
                else:
                    self.run_update(stage, bundle)
                new_version = self.current_version()
                if new_version != target:
                    raise RuntimeError(f"Update selesai tetapi versi terbaca v{new_version}, bukan v{target}")
                self.set_status(
                    "succeeded",
                    f"Update berhasil ke v{target}",
                    progress_percent=100,
                    current_version=new_version,
                    finished_at=now_iso(),
                )
                return 0
            except Exception as exc:
                self.set_status(
                    "failed",
                    str(exc)[:500],
                    progress_percent=100,
                    current_version=self.current_version(),
                    finished_at=now_iso(),
                )
                return 1
            finally:
                claimed.unlink(missing_ok=True)


def main() -> int:
    parser = argparse.ArgumentParser(description="Netsight host updater")
    parser.add_argument("--dir", default="/opt/netsight")
    args = parser.parse_args()
    if hasattr(os, "geteuid") and os.geteuid() != 0:
        print("netsight-updater harus berjalan sebagai root", file=sys.stderr)
        return 1
    return Updater(Path(args.dir)).process()


if __name__ == "__main__":
    raise SystemExit(main())
