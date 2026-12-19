#!/usr/bin/env python3
"""
OpenVPN auth-user-pass-verify (via-file) script for Netsight ROS v6 peers.
Verifies credentials against PBKDF2-SHA256 hashes stored in /data/ovpn/auth.json.
"""
import hashlib
import hmac
import json
import os
import sys

AUTH_FILE = "/data/ovpn/auth.json"


def main() -> int:
    if len(sys.argv) < 2:
        return 1

    cred_path = sys.argv[1]
    if not os.path.isfile(cred_path) or not os.path.isfile(AUTH_FILE):
        return 1

    try:
        with open(cred_path, "r", encoding="utf-8") as f:
            lines = f.read().splitlines()
        if len(lines) < 2:
            return 1
        username = lines[0].strip()
        password = lines[1]

        with open(AUTH_FILE, "r", encoding="utf-8") as f:
            auth_db = json.load(f)

        entry = auth_db.get(username)
        if not entry or not entry.get("enabled", False):
            return 1

        salt_hex = entry.get("salt", "")
        expected_hex = entry.get("hash", "")
        if not salt_hex or not expected_hex:
            return 1

        derived = hashlib.pbkdf2_hmac(
            "sha256",
            password.encode("utf-8"),
            bytes.fromhex(salt_hex),
            100000,
        ).hex()

        if hmac.compare_digest(derived, expected_hex):
            return 0
        return 1
    except Exception:
        return 1


if __name__ == "__main__":
    sys.exit(main())
