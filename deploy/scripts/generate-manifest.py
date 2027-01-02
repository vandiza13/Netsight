#!/usr/bin/env python3
"""
Generate a signed-ready release manifest JSON and SHA256SUMS for NETSIGHT.
Uses Python standard library only so it runs identically in CI and locally.
"""
import argparse
import hashlib
import json
import os
import sys
from datetime import datetime, timezone
from pathlib import Path


def parse_bool(value: str) -> bool:
    return str(value).strip().lower() in ("1", "true", "yes", "y", "on")


def sha256_file(path: Path) -> str:
    h = hashlib.sha256()
    with path.open("rb") as f:
        for chunk in iter(lambda: f.read(1024 * 1024), b""):
            h.update(chunk)
    return h.hexdigest()


def build_manifest(args: argparse.Namespace) -> dict:
    manifest: dict = {
        "schema_version": 1,
        "product": "netsight",
        "version": args.version.lstrip("v"),
        "vpn_version": args.vpn_version.lstrip("v"),
        "channel": args.channel,
        "released_at": datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ"),
        "commit_sha": args.commit_sha or "",
        "min_from_version": args.min_from_version.lstrip("v"),
        "requires_backup": True,
        "requires_acs_setup": parse_bool(args.requires_acs_setup),
        "requires_vpn_restart": parse_bool(args.requires_vpn_restart),
        "breaking_changes": [c.strip() for c in (args.breaking_changes or "").split(";") if c.strip()],
        "images": {
            "app": args.app_image,
            "web": args.web_image,
            "vpn": args.vpn_image,
            "genieacs": args.genieacs_image,
        },
        "infrastructure": {
            "postgres": "postgres:17-alpine@sha256:84962f84a57fd2e6333de040999ad81cb6497e10bbf428579955fec06c5db325",
            "redis": "redis:7.4-alpine@sha256:7f7d30b7fdd09467bac58198a1f166dd69789d348d4fe859cccb20e0cf287fbe",
            "mongodb": "mongo:7.0@sha256:2e7d41a1f44c2298ee549ab9be485f1e09fc80864b39d55b2a738d7bd8651208",
            "genieacs": args.genieacs_image,
        },
        "changelog_url": args.changelog_url
        or f"https://netsight.xyz/changelog#v{args.version.lstrip('v')}",
    }

    if args.offline_bundle:
        bundle_path = Path(args.offline_bundle)
        if not bundle_path.is_file():
            raise FileNotFoundError(f"Offline bundle not found: {bundle_path}")
        size_bytes = bundle_path.stat().st_size
        manifest["offline_bundle"] = {
            "filename": bundle_path.name,
            "url": args.offline_bundle_url or "",
            "sha256": sha256_file(bundle_path),
            "size_bytes": size_bytes,
            "size_mb": round(size_bytes / (1024 * 1024), 2),
        }

    return manifest


def main() -> int:
    parser = argparse.ArgumentParser(description="Generate NETSIGHT release manifest.")
    parser.add_argument("--version", required=True)
    parser.add_argument("--vpn-version", required=True)
    parser.add_argument("--channel", required=True, choices=["beta", "stable", "lts"])
    parser.add_argument("--commit-sha", default="")
    parser.add_argument("--min-from-version", default="1.9.0")
    parser.add_argument("--requires-acs-setup", default="false")
    parser.add_argument("--requires-vpn-restart", default="false")
    parser.add_argument("--breaking-changes", default="")
    parser.add_argument("--app-image", required=True)
    parser.add_argument("--web-image", required=True)
    parser.add_argument("--vpn-image", required=True)
    parser.add_argument("--genieacs-image", default="drumsergio/genieacs:1.2.16.10@sha256:6f5eb1cce0cd5ac7d23332a5a1becd417004b4dcb87eac8e5d03024711f83671")
    parser.add_argument("--offline-bundle", default="")
    parser.add_argument("--offline-bundle-url", default="")
    parser.add_argument("--changelog-url", default="")
    parser.add_argument("--output", required=True)
    parser.add_argument("--checksums-output", default="")
    parser.add_argument("--checksum-file", action="append", default=[])
    args = parser.parse_args()

    manifest = build_manifest(args)

    out_path = Path(args.output)
    out_path.parent.mkdir(parents=True, exist_ok=True)
    out_path.write_text(json.dumps(manifest, indent=2) + "\n", encoding="utf-8")

    if args.checksums_output:
        lines = [f"{sha256_file(out_path)}  {out_path.name}"]
        if args.offline_bundle:
            bundle_path = Path(args.offline_bundle)
            lines.append(f"{manifest['offline_bundle']['sha256']}  {bundle_path.name}")
        for extra in args.checksum_file:
            extra_path = Path(extra)
            if not extra_path.is_file():
                raise FileNotFoundError(f"Checksum file tidak ditemukan: {extra_path}")
            lines.append(f"{sha256_file(extra_path)}  {extra_path.name}")
        checksum_path = Path(args.checksums_output)
        checksum_path.parent.mkdir(parents=True, exist_ok=True)
        checksum_path.write_text("\n".join(lines) + "\n", encoding="utf-8")

    print(f"Generated manifest: {out_path}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
