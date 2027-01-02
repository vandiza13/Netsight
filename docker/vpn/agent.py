#!/usr/bin/env python3
"""
Netsight VPN Control Micro-API & Bootstrapper.
Runs inside netsight-vpn container (network_mode: host, NET_ADMIN) and exposes
an authenticated HTTP-over-Unix-Socket API strictly to netsight-app.
"""
import argparse
import base64
import hashlib
import hmac
import http.server
import ipaddress
import json
import os
import re
import secrets
import socket
import socketserver
import stat
import subprocess
import sys
import tempfile
import threading
import time
from typing import Any, Dict, List, Optional, Tuple

DATA_DIR = "/data"
WG_DIR = os.path.join(DATA_DIR, "wg")
OVPN_DIR = os.path.join(DATA_DIR, "ovpn")
PKI_DIR = os.path.join(OVPN_DIR, "pki")
CCD_DIR = os.path.join(OVPN_DIR, "ccd")
RUN_DIR = "/run/netsight-vpn"

SOCK_PATH = os.path.join(RUN_DIR, "agent.sock")
OVPN_MGMT_SOCK = os.path.join(RUN_DIR, "ovpn-mgmt.sock")
OVPN_STATUS_LOG = os.path.join(RUN_DIR, "ovpn-status.log")
PEERS_FILE = os.path.join(DATA_DIR, "peers.json")
ROUTES_FILE = os.path.join(DATA_DIR, "managed_routes.json")
AUTH_FILE = os.path.join(OVPN_DIR, "auth.json")
DATA_TOKEN_FILE = os.path.join(DATA_DIR, "api.token")
RUN_TOKEN_FILE = os.path.join(RUN_DIR, "api.token")
BOOTSTRAP_STATE_FILE = os.path.join(RUN_DIR, "bootstrap.state")

WG_PRIV_FILE = os.path.join(WG_DIR, "server_private.key")
WG_PUB_FILE = os.path.join(WG_DIR, "server_public.key")
WG_CONF_FILE = os.path.join(WG_DIR, "wg0.conf")

OVPN_CA_KEY = os.path.join(PKI_DIR, "ca.key")
OVPN_CA_CRT = os.path.join(PKI_DIR, "ca.crt")
OVPN_SRV_KEY = os.path.join(PKI_DIR, "server.key")
OVPN_SRV_CSR = os.path.join(PKI_DIR, "server.csr")
OVPN_SRV_CRT = os.path.join(PKI_DIR, "server.crt")
OVPN_DH_FILE = os.path.join(PKI_DIR, "dh.pem")
OVPN_CONF_FILE = os.path.join(OVPN_DIR, "server.conf")

SYNC_LOCK = threading.Lock()
BOOTSTRAP_STARTED_AT = time.time()


def set_bootstrap_state(state: str) -> None:
    if state not in ("bootstrapping", "ready", "error"):
        raise ValueError(f"Invalid bootstrap state: {state}")
    os.makedirs(RUN_DIR, exist_ok=True)
    tmp = BOOTSTRAP_STATE_FILE + ".tmp"
    with open(tmp, "w", encoding="utf-8") as f:
        f.write(state + "\n")
    os.chmod(tmp, 0o644)
    os.replace(tmp, BOOTSTRAP_STATE_FILE)


def bootstrap_state() -> str:
    try:
        with open(BOOTSTRAP_STATE_FILE, "r", encoding="utf-8") as f:
            state = f.read().strip()
    except OSError:
        return "bootstrapping"
    return state if state in ("bootstrapping", "ready", "error") else "bootstrapping"


USERNAME_RE = re.compile(r"^[a-zA-Z0-9._\-]{2,64}$")
WG_KEY_RE = re.compile(r"^[A-Za-z0-9+/]{43}=$")


def get_env_network_config() -> Dict[str, Any]:
    wg_subnet_raw = os.environ.get("VPN_WG_SUBNET", "10.10.70.0/24").strip() or "10.10.70.0/24"
    ovpn_subnet_raw = os.environ.get("VPN_OVPN_SUBNET", "10.10.60.0/24").strip() or "10.10.60.0/24"

    wg_net = ipaddress.IPv4Network(wg_subnet_raw, strict=False)
    ovpn_net = ipaddress.IPv4Network(ovpn_subnet_raw, strict=False)

    wg_srv_override = os.environ.get("VPN_WG_SERVER_IP", "").strip()
    ovpn_srv_override = os.environ.get("VPN_OVPN_SERVER_IP", "").strip()

    wg_server_ip = (
        str(ipaddress.IPv4Address(wg_srv_override))
        if wg_srv_override
        else str(wg_net.network_address + 1)
    )
    ovpn_server_ip = (
        str(ipaddress.IPv4Address(ovpn_srv_override))
        if ovpn_srv_override
        else str(ovpn_net.network_address + 1)
    )

    wg_port = int(os.environ.get("VPN_WG_PORT", "51820") or "51820")
    ovpn_port = int(os.environ.get("VPN_OVPN_PORT", "1194") or "1194")

    return {
        "wg_net": wg_net,
        "wg_subnet": str(wg_net),
        "wg_prefix": wg_net.prefixlen,
        "wg_server_ip": wg_server_ip,
        "wg_port": wg_port,
        "ovpn_net": ovpn_net,
        "ovpn_subnet": str(ovpn_net),
        "ovpn_network_addr": str(ovpn_net.network_address),
        "ovpn_netmask": str(ovpn_net.netmask),
        "ovpn_prefix": ovpn_net.prefixlen,
        "ovpn_server_ip": ovpn_server_ip,
        "ovpn_port": ovpn_port,
    }


def run_cmd(args: List[str], input_data: Optional[str] = None, check: bool = True) -> subprocess.CompletedProcess:
    return subprocess.run(
        args,
        input=input_data,
        text=True,
        capture_output=True,
        check=check,
        shell=False,
    )


def ensure_api_token() -> str:
    # Priority: /run/secrets/vpn_api_token -> VPN_API_TOKEN env -> persistent /data/api.token
    token = ""
    secret_path = "/run/secrets/vpn_api_token"
    if os.path.isfile(secret_path):
        with open(secret_path, "r", encoding="utf-8") as f:
            token = f.read().strip()

    if not token:
        token = os.environ.get("VPN_API_TOKEN", "").strip()

    if not token and os.path.isfile(DATA_TOKEN_FILE):
        with open(DATA_TOKEN_FILE, "r", encoding="utf-8") as f:
            token = f.read().strip()

    if not token:
        token = secrets.token_hex(32)
        with open(DATA_TOKEN_FILE, "w", encoding="utf-8") as f:
            f.write(token)
        os.chmod(DATA_TOKEN_FILE, 0o600)

    os.makedirs(RUN_DIR, exist_ok=True)
    with open(RUN_TOKEN_FILE, "w", encoding="utf-8") as f:
        f.write(token)
    os.chmod(RUN_TOKEN_FILE, 0o644)
    return token


def read_expected_token() -> str:
    if os.path.isfile(RUN_TOKEN_FILE):
        with open(RUN_TOKEN_FILE, "r", encoding="utf-8") as f:
            return f.read().strip()
    return ensure_api_token()


def is_valid_wg_key(key: Any) -> bool:
    """Canonical WireGuard key: 44 char base64, satu '=' akhir, decode 32 byte,
    re-encode sama persis. RouterOS menolak key non-canonical."""
    if not isinstance(key, str):
        return False
    key = key.strip()
    if len(key) != 44 or not WG_KEY_RE.match(key):
        return False
    try:
        raw = base64.b64decode(key, validate=True)
    except Exception:
        return False
    return len(raw) == 32 and base64.b64encode(raw).decode("ascii") == key


def _read_key_file(path: str) -> str:
    try:
        with open(path, "r", encoding="utf-8") as f:
            return f.read().strip()
    except OSError:
        return ""


def _backup_invalid_key_file(path: str) -> None:
    if os.path.isfile(path):
        stamp = time.strftime("%Y%m%d%H%M%S")
        backup = f"{path}.invalid-{stamp}.bak"
        try:
            os.replace(path, backup)
            os.chmod(backup, 0o600)
        except OSError:
            pass


def _write_key_file(path: str, key: str, mode: int) -> None:
    with open(path, "w", encoding="utf-8") as f:
        f.write(key + "\n")
    os.chmod(path, mode)


def ensure_wg_keys() -> Tuple[str, str]:
    os.makedirs(WG_DIR, exist_ok=True)
    priv = _read_key_file(WG_PRIV_FILE)
    pub = _read_key_file(WG_PUB_FILE)

    if is_valid_wg_key(priv):
        # Private valid tidak pernah diganti diam-diam. Public diturunkan ulang
        # bila invalid atau tidak cocok, file lama dibackup dulu.
        derived_pub = run_cmd(["wg", "pubkey"], input_data=priv + "\n").stdout.strip()
        if not is_valid_wg_key(derived_pub):
            raise RuntimeError("wg pubkey menghasilkan public key tidak valid")
        if pub != derived_pub:
            if pub:
                _backup_invalid_key_file(WG_PUB_FILE)
            _write_key_file(WG_PUB_FILE, derived_pub, 0o644)
        return priv, derived_pub

    # Private hilang atau invalid: backup dulu, baru generate pasangan baru.
    if priv:
        _backup_invalid_key_file(WG_PRIV_FILE)
    if pub:
        _backup_invalid_key_file(WG_PUB_FILE)
    priv = run_cmd(["wg", "genkey"]).stdout.strip()
    pub = run_cmd(["wg", "pubkey"], input_data=priv + "\n").stdout.strip()
    if not is_valid_wg_key(priv) or not is_valid_wg_key(pub):
        raise RuntimeError("wg genkey menghasilkan key tidak valid")
    _write_key_file(WG_PRIV_FILE, priv, 0o600)
    _write_key_file(WG_PUB_FILE, pub, 0o644)
    return priv, pub


def ensure_ovpn_dh() -> None:
    os.makedirs(PKI_DIR, exist_ok=True)
    if not os.path.isfile(OVPN_DH_FILE):
        # Tulis ke file sementara lalu rename atomik. Bootstrap dapat
        # menjalankan ini paralel dengan WireGuard dan iptables; OpenVPN
        # hanya dimulai sesudah thread selesai, jadi dh.pem tidak pernah
        # terlihat setengah jadi.
        tmp = OVPN_DH_FILE + ".tmp"
        if os.path.exists(tmp):
            os.unlink(tmp)
        run_cmd(["openssl", "dhparam", "-out", tmp, "2048"])
        os.chmod(tmp, 0o644)
        os.replace(tmp, OVPN_DH_FILE)


def ensure_ovpn_pki(include_dh: bool = True) -> None:
    os.makedirs(PKI_DIR, exist_ok=True)
    os.makedirs(CCD_DIR, exist_ok=True)

    if not os.path.isfile(OVPN_CA_CRT) or not os.path.isfile(OVPN_CA_KEY):
        run_cmd([
            "openssl", "req", "-x509", "-newkey", "rsa:2048", "-nodes",
            "-keyout", OVPN_CA_KEY,
            "-out", OVPN_CA_CRT,
            "-days", "3650",
            "-sha256",
            "-subj", "/CN=Netsight-VPN-CA/O=Netsight",
        ])
        os.chmod(OVPN_CA_KEY, 0o600)

    public_host = os.environ.get("VPN_PUBLIC_HOST", "").strip()
    san_marker = os.path.join(PKI_DIR, "server_host.txt")
    prev_host = ""
    if os.path.isfile(san_marker):
        with open(san_marker, "r", encoding="utf-8") as f:
            prev_host = f.read().strip()

    need_srv_cert = (
        not os.path.isfile(OVPN_SRV_CRT)
        or not os.path.isfile(OVPN_SRV_KEY)
        or (public_host and public_host != prev_host)
    )

    if need_srv_cert:
        cn_value = public_host if public_host else "netsight-vpn-server"
        san_entries = ["DNS:netsight-vpn-server"]
        if public_host:
            try:
                ipaddress.IPv4Address(public_host)
                san_entries.insert(0, f"IP:{public_host}")
            except ValueError:
                if re.match(r"^[a-zA-Z0-9.\-]+$", public_host):
                    san_entries.insert(0, f"DNS:{public_host}")

        run_cmd([
            "openssl", "req", "-newkey", "rsa:2048", "-nodes",
            "-keyout", OVPN_SRV_KEY,
            "-out", OVPN_SRV_CSR,
            "-sha256",
            "-subj", f"/CN={cn_value}/O=Netsight",
        ])
        ext_path = os.path.join(PKI_DIR, "server.ext")
        with open(ext_path, "w", encoding="utf-8") as f:
            f.write(
                "basicConstraints=CA:FALSE\n"
                "keyUsage=digitalSignature,keyEncipherment\n"
                "extendedKeyUsage=serverAuth\n"
                f"subjectAltName={','.join(san_entries)}\n"
            )
        run_cmd([
            "openssl", "x509", "-req",
            "-in", OVPN_SRV_CSR,
            "-CA", OVPN_CA_CRT,
            "-CAkey", OVPN_CA_KEY,
            "-CAcreateserial",
            "-out", OVPN_SRV_CRT,
            "-days", "3650",
            "-sha256",
            "-extfile", ext_path,
        ])
        os.chmod(OVPN_SRV_KEY, 0o600)
        with open(san_marker, "w", encoding="utf-8") as f:
            f.write(public_host)

    if include_dh:
        ensure_ovpn_dh()


def render_ovpn_server_conf(cfg: Dict[str, Any]) -> None:
    # ROS v6 compatible OpenVPN TCP server config:
    # - proto tcp-server (ROS v6 only supports TCP)
    # - topology net30 (compatible with all ROS v6 versions)
    # - cipher AES-256-CBC + auth SHA1 (ROS v6 only supports sha1/md5/none; certs remain SHA-256)
    # - no tls-auth/tls-crypt, no comp-lzo
    # - verify-client-cert none + username/password auth via PBKDF2 script
    conf = f"""port {cfg['ovpn_port']}
proto tcp-server
dev tun0
topology net30
server {cfg['ovpn_network_addr']} {cfg['ovpn_netmask']}
ca {OVPN_CA_CRT}
cert {OVPN_SRV_CRT}
key {OVPN_SRV_KEY}
dh {OVPN_DH_FILE}
cipher AES-256-CBC
data-ciphers AES-256-CBC
data-ciphers-fallback AES-256-CBC
auth SHA1
tls-version-min 1.2
verify-client-cert none
username-as-common-name
script-security 2
auth-user-pass-verify /usr/local/bin/ovpn-auth.py via-file
client-config-dir {CCD_DIR}
tun-mtu 1420
mssfix 1380
keepalive 10 60
persist-key
persist-tun
status {OVPN_STATUS_LOG} 5
status-version 2
management {OVPN_MGMT_SOCK} unix
verb 3
"""
    with open(OVPN_CONF_FILE, "w", encoding="utf-8") as f:
        f.write(conf)

    if not os.path.isfile(AUTH_FILE):
        with open(AUTH_FILE, "w", encoding="utf-8") as f:
            json.dump({}, f)
        os.chmod(AUTH_FILE, 0o600)


def setup_iptables() -> None:
    # Idempotent dedicated chains so host firewall is never polluted or duplicated
    commands = [
        # NAT chain: MASQUERADE traffic leaving through wg0/tun0 so MikroTik sees server VPN IP
        ["iptables", "-t", "nat", "-N", "NETSIGHT_VPN_NAT"],
        ["iptables", "-t", "nat", "-F", "NETSIGHT_VPN_NAT"],
        ["iptables", "-t", "nat", "-A", "NETSIGHT_VPN_NAT", "-o", "wg0", "-j", "MASQUERADE"],
        ["iptables", "-t", "nat", "-A", "NETSIGHT_VPN_NAT", "-o", "tun0", "-j", "MASQUERADE"],
        # FORWARD isolation chain: allow server/Docker -> VPN, block peer-to-peer & internet relay
        ["iptables", "-N", "NETSIGHT_VPN_FWD"],
        ["iptables", "-F", "NETSIGHT_VPN_FWD"],
        ["iptables", "-A", "NETSIGHT_VPN_FWD", "-i", "wg0", "-o", "wg0", "-j", "DROP"],
        ["iptables", "-A", "NETSIGHT_VPN_FWD", "-i", "tun0", "-o", "tun0", "-j", "DROP"],
        ["iptables", "-A", "NETSIGHT_VPN_FWD", "-i", "wg0", "-o", "tun0", "-j", "DROP"],
        ["iptables", "-A", "NETSIGHT_VPN_FWD", "-i", "tun0", "-o", "wg0", "-j", "DROP"],
        ["iptables", "-A", "NETSIGHT_VPN_FWD", "-i", "wg0", "-m", "conntrack", "--ctstate", "ESTABLISHED,RELATED", "-j", "ACCEPT"],
        ["iptables", "-A", "NETSIGHT_VPN_FWD", "-i", "tun0", "-m", "conntrack", "--ctstate", "ESTABLISHED,RELATED", "-j", "ACCEPT"],
        ["iptables", "-A", "NETSIGHT_VPN_FWD", "-o", "wg0", "-j", "ACCEPT"],
        ["iptables", "-A", "NETSIGHT_VPN_FWD", "-o", "tun0", "-j", "ACCEPT"],
        ["iptables", "-A", "NETSIGHT_VPN_FWD", "-i", "wg0", "-j", "DROP"],
        ["iptables", "-A", "NETSIGHT_VPN_FWD", "-i", "tun0", "-j", "DROP"],
    ]
    for cmd in commands:
        run_cmd(cmd, check=False)

    # Jump into custom chains once (check before insert)
    if run_cmd(["iptables", "-t", "nat", "-C", "POSTROUTING", "-j", "NETSIGHT_VPN_NAT"], check=False).returncode != 0:
        run_cmd(["iptables", "-t", "nat", "-I", "POSTROUTING", "1", "-j", "NETSIGHT_VPN_NAT"], check=False)

    if run_cmd(["iptables", "-C", "FORWARD", "-j", "NETSIGHT_VPN_FWD"], check=False).returncode != 0:
        run_cmd(["iptables", "-I", "FORWARD", "1", "-j", "NETSIGHT_VPN_FWD"], check=False)


def load_saved_peers() -> List[Dict[str, Any]]:
    if not os.path.isfile(PEERS_FILE):
        return []
    try:
        with open(PEERS_FILE, "r", encoding="utf-8") as f:
            data = json.load(f)
            return data if isinstance(data, list) else []
    except Exception:
        return []


def ensure_wg0_interface(cfg: Dict[str, Any]) -> None:
    if run_cmd(["ip", "link", "show", "dev", "wg0"], check=False).returncode != 0:
        run_cmd(["ip", "link", "add", "dev", "wg0", "type", "wireguard"])

    run_cmd(["ip", "addr", "flush", "dev", "wg0"], check=False)
    run_cmd(["ip", "addr", "replace", f"{cfg['wg_server_ip']}/{cfg['wg_prefix']}", "dev", "wg0"])
    run_cmd(["ip", "link", "set", "mtu", "1420", "up", "dev", "wg0"])


def validate_peer_record(peer: Dict[str, Any]) -> Dict[str, Any]:
    proto = str(peer.get("protocol", "")).lower().strip()
    if proto not in ("wireguard", "openvpn"):
        raise ValueError(f"Unsupported protocol: {proto}")

    assigned_ip = str(ipaddress.IPv4Address(str(peer.get("assigned_ip", "")).strip()))
    enabled = bool(peer.get("is_enabled", True))

    clean_subnets: List[str] = []
    for raw_cidr in (peer.get("remote_subnets") or []):
        net = ipaddress.IPv4Network(str(raw_cidr).strip(), strict=False)
        clean_subnets.append(str(net))

    cleaned: Dict[str, Any] = {
        "protocol": proto,
        "assigned_ip": assigned_ip,
        "is_enabled": enabled,
        "remote_subnets": clean_subnets,
    }

    if proto == "wireguard":
        pub = str(peer.get("wg_public_key", "")).strip()
        if not is_valid_wg_key(pub):
            raise ValueError("Invalid WireGuard public key format")
        cleaned["wg_public_key"] = pub

        psk = str(peer.get("wg_preshared_key", "") or "").strip()
        if psk:
            if not is_valid_wg_key(psk):
                raise ValueError("Invalid WireGuard preshared key format")
            cleaned["wg_preshared_key"] = psk
    else:
        uname = str(peer.get("ovpn_username", "")).strip()
        if not USERNAME_RE.match(uname):
            raise ValueError("Invalid OpenVPN username format")
        peer_ip = str(ipaddress.IPv4Address(str(peer.get("ovpn_peer_ip", "")).strip()))
        cleaned["ovpn_username"] = uname
        cleaned["ovpn_peer_ip"] = peer_ip
        if peer.get("ovpn_password"):
            cleaned["ovpn_password"] = str(peer["ovpn_password"])
        elif peer.get("ovpn_password_hash") and peer.get("ovpn_password_salt"):
            cleaned["ovpn_password_hash"] = str(peer["ovpn_password_hash"])
            cleaned["ovpn_password_salt"] = str(peer["ovpn_password_salt"])

    return cleaned


def disconnect_ovpn_user(username: str) -> bool:
    if not USERNAME_RE.match(username) or not os.path.exists(OVPN_MGMT_SOCK):
        return False
    try:
        s = socket.socket(socket.AF_UNIX, socket.SOCK_STREAM)
        s.settimeout(3.0)
        s.connect(OVPN_MGMT_SOCK)
        s.recv(4096)
        s.sendall(f"kill {username}\n".encode("utf-8"))
        time.sleep(0.1)
        s.recv(4096)
        s.sendall(b"quit\n")
        s.close()
        return True
    except Exception:
        return False


def sync_routes(peers: List[Dict[str, Any]]) -> None:
    old_routes: List[Dict[str, str]] = []
    if os.path.isfile(ROUTES_FILE):
        try:
            with open(ROUTES_FILE, "r", encoding="utf-8") as f:
                old_routes = json.load(f)
        except Exception:
            old_routes = []

    desired: List[Dict[str, str]] = []
    for p in peers:
        if not p.get("is_enabled", True):
            continue
        dev = "wg0" if p["protocol"] == "wireguard" else "tun0"
        for cidr in p.get("remote_subnets", []):
            desired.append({"cidr": cidr, "dev": dev})

    desired_set = {(r["cidr"], r["dev"]) for r in desired}

    # Remove stale managed routes
    for r in old_routes:
        key = (r.get("cidr", ""), r.get("dev", ""))
        if key not in desired_set and key[0] and key[1]:
            run_cmd(["ip", "route", "del", key[0], "dev", key[1]], check=False)

    # Apply desired routes only if device is up
    active_devs = set()
    for d in ("wg0", "tun0"):
        if run_cmd(["ip", "link", "show", "dev", d], check=False).returncode == 0:
            active_devs.add(d)

    for cidr, dev in desired_set:
        if dev in active_devs:
            run_cmd(["ip", "route", "replace", cidr, "dev", dev], check=False)

    with open(ROUTES_FILE, "w", encoding="utf-8") as f:
        json.dump([{"cidr": c, "dev": d} for c, d in sorted(desired_set)], f, indent=2)


def apply_peers(raw_peers: List[Dict[str, Any]], cfg: Dict[str, Any], persist: bool = True) -> Dict[str, Any]:
    with SYNC_LOCK:
        cleaned_peers = [validate_peer_record(p) for p in raw_peers]
        wg_priv, _ = ensure_wg_keys()

        # 1. Render WireGuard config (wg syncconf format — zero-downtime!)
        wg_lines = [
            "[Interface]",
            f"PrivateKey = {wg_priv}",
            f"ListenPort = {cfg['wg_port']}",
            "",
        ]
        wg_count = 0
        for p in cleaned_peers:
            if p["protocol"] != "wireguard" or not p["is_enabled"]:
                continue
            allowed = [f"{p['assigned_ip']}/32"] + p["remote_subnets"]
            wg_lines.append("[Peer]")
            wg_lines.append(f"PublicKey = {p['wg_public_key']}")
            if p.get("wg_preshared_key"):
                wg_lines.append(f"PresharedKey = {p['wg_preshared_key']}")
            wg_lines.append(f"AllowedIPs = {', '.join(allowed)}")
            wg_lines.append("")
            wg_count += 1

        with open(WG_CONF_FILE, "w", encoding="utf-8") as f:
            f.write("\n".join(wg_lines))
        os.chmod(WG_CONF_FILE, 0o600)

        if run_cmd(["ip", "link", "show", "dev", "wg0"], check=False).returncode == 0:
            run_cmd(["wg", "syncconf", "wg0", WG_CONF_FILE])

        # 2. Update OpenVPN CCD files & PBKDF2 auth database (zero-downtime!)
        os.makedirs(CCD_DIR, exist_ok=True)
        existing_auth: Dict[str, Any] = {}
        if os.path.isfile(AUTH_FILE):
            try:
                with open(AUTH_FILE, "r", encoding="utf-8") as f:
                    existing_auth = json.load(f)
            except Exception:
                existing_auth = {}

        new_auth: Dict[str, Any] = {}
        active_ovpn_users = set()
        ovpn_count = 0

        for p in cleaned_peers:
            if p["protocol"] != "openvpn":
                continue
            uname = p["ovpn_username"]
            active_ovpn_users.add(uname)

            # Build/reuse salted PBKDF2 hash
            if p.get("ovpn_password"):
                salt_hex = secrets.token_hex(16)
                digest = hashlib.pbkdf2_hmac(
                    "sha256",
                    p["ovpn_password"].encode("utf-8"),
                    bytes.fromhex(salt_hex),
                    100000,
                ).hex()
                p["ovpn_password_salt"] = salt_hex
                p["ovpn_password_hash"] = digest
                del p["ovpn_password"]
            elif p.get("ovpn_password_salt") and p.get("ovpn_password_hash"):
                salt_hex = p["ovpn_password_salt"]
                digest = p["ovpn_password_hash"]
            elif uname in existing_auth:
                salt_hex = existing_auth[uname]["salt"]
                digest = existing_auth[uname]["hash"]
                p["ovpn_password_salt"] = salt_hex
                p["ovpn_password_hash"] = digest
            else:
                continue

            new_auth[uname] = {
                "salt": salt_hex,
                "hash": digest,
                "enabled": p["is_enabled"],
            }

            ccd_path = os.path.join(CCD_DIR, uname)
            if p["is_enabled"]:
                ccd_lines = [f"ifconfig-push {p['assigned_ip']} {p['ovpn_peer_ip']}"]
                for cidr in p["remote_subnets"]:
                    net = ipaddress.IPv4Network(cidr, strict=False)
                    ccd_lines.append(f"iroute {net.network_address} {net.netmask}")
                new_ccd = "\n".join(ccd_lines) + "\n"
                prev_ccd = None
                if os.path.isfile(ccd_path):
                    with open(ccd_path, "r", encoding="utf-8") as f:
                        prev_ccd = f.read()
                with open(ccd_path, "w", encoding="utf-8") as f:
                    f.write(new_ccd)
                if prev_ccd is not None and prev_ccd != new_ccd:
                    disconnect_ovpn_user(uname)
                ovpn_count += 1
            else:
                if os.path.isfile(ccd_path):
                    os.remove(ccd_path)
                disconnect_ovpn_user(uname)

        # Clean up removed OpenVPN users & disconnect them immediately
        for old_user in set(existing_auth.keys()) - active_ovpn_users:
            old_ccd = os.path.join(CCD_DIR, old_user)
            if os.path.isfile(old_ccd):
                os.remove(old_ccd)
            disconnect_ovpn_user(old_user)

        tmp_auth = AUTH_FILE + ".tmp"
        with open(tmp_auth, "w", encoding="utf-8") as f:
            json.dump(new_auth, f, indent=2)
        os.chmod(tmp_auth, 0o600)
        os.replace(tmp_auth, AUTH_FILE)

        # 3. Persist peers (without plaintext passwords) for reboot resilience
        if persist:
            tmp_peers = PEERS_FILE + ".tmp"
            with open(tmp_peers, "w", encoding="utf-8") as f:
                json.dump(cleaned_peers, f, indent=2)
            os.chmod(tmp_peers, 0o600)
            os.replace(tmp_peers, PEERS_FILE)

        # 4. Sync Linux kernel static routes for remote subnets
        sync_routes(cleaned_peers)

        return {
            "synced": True,
            "wireguard_active_peers": wg_count,
            "openvpn_active_peers": ovpn_count,
        }


def collect_live_status() -> Dict[str, Any]:
    now = int(time.time())
    wg_peers: Dict[str, Any] = {}
    ovpn_peers: Dict[str, Any] = {}

    # 1. WireGuard dump: pubkey, psk, endpoint, allowed-ips, latest-handshake, rx, tx, keepalive
    res = run_cmd(["wg", "show", "wg0", "dump"], check=False)
    if res.returncode == 0:
        lines = res.stdout.strip().splitlines()
        for line in lines[1:]:
            parts = line.split("\t")
            if len(parts) >= 7:
                pub = parts[0]
                endpoint = parts[2] if parts[2] != "(none)" else None
                latest_hs = int(parts[4]) if parts[4].isdigit() else 0
                rx_bytes = int(parts[5]) if parts[5].isdigit() else 0
                tx_bytes = int(parts[6]) if parts[6].isdigit() else 0
                online = latest_hs > 0 and (now - latest_hs) < 180
                wg_peers[pub] = {
                    "online": online,
                    "endpoint": endpoint,
                    "latest_handshake": latest_hs if latest_hs > 0 else None,
                    "rx_bytes": rx_bytes,
                    "tx_bytes": tx_bytes,
                }

    # 2. OpenVPN status-version 2 log
    if os.path.isfile(OVPN_STATUS_LOG):
        try:
            with open(OVPN_STATUS_LOG, "r", encoding="utf-8") as f:
                for line in f:
                    if line.startswith("CLIENT_LIST,"):
                        parts = line.strip().split(",")
                        # CLIENT_LIST,CommonName,RealAddr,VirtualAddr,VirtIPv6,BytesRx,BytesTx,ConnSince,ConnSinceTimeT,...
                        if len(parts) >= 9:
                            uname = parts[1]
                            ovpn_peers[uname] = {
                                "online": True,
                                "endpoint": parts[2] or None,
                                "virtual_ip": parts[3] or None,
                                "rx_bytes": int(parts[5]) if parts[5].isdigit() else 0,
                                "tx_bytes": int(parts[6]) if parts[6].isdigit() else 0,
                                "connected_since": int(parts[8]) if parts[8].isdigit() else None,
                            }
        except Exception:
            pass

    return {
        "timestamp": now,
        "wireguard": wg_peers,
        "openvpn": ovpn_peers,
    }


def collect_health(cfg: Dict[str, Any]) -> Dict[str, Any]:
    _, wg_pub = ensure_wg_keys()
    wg_up = run_cmd(["ip", "link", "show", "dev", "wg0"], check=False).returncode == 0
    ovpn_up = run_cmd(["ip", "link", "show", "dev", "tun0"], check=False).returncode == 0
    ca_cert = ""
    if os.path.isfile(OVPN_CA_CRT):
        with open(OVPN_CA_CRT, "r", encoding="utf-8") as f:
            ca_cert = f.read().strip()

    san_marker = os.path.join(PKI_DIR, "server_host.txt")
    cert_host = ""
    if os.path.isfile(san_marker):
        with open(san_marker, "r", encoding="utf-8") as f:
            cert_host = f.read().strip()

    state = bootstrap_state()
    return {
        "ok": state == "ready",
        "state": state,
        "bootstrap_elapsed_seconds": max(0, int(time.time() - BOOTSTRAP_STARTED_AT)),
        "wg_up": wg_up,
        "ovpn_up": ovpn_up,
        "wg_server_public_key": wg_pub,
        "wg_server_ip": cfg["wg_server_ip"],
        "wg_subnet": cfg["wg_subnet"],
        "wg_prefix": cfg["wg_prefix"],
        "wg_port": cfg["wg_port"],
        "ovpn_server_ip": cfg["ovpn_server_ip"],
        "ovpn_subnet": cfg["ovpn_subnet"],
        "ovpn_prefix": cfg["ovpn_prefix"],
        "ovpn_port": cfg["ovpn_port"],
        "ovpn_ca_cert": ca_cert,
        "ovpn_cert_host": cert_host,
    }


class UnixHTTPServer(socketserver.ThreadingMixIn, http.server.HTTPServer):
    address_family = socket.AF_UNIX
    daemon_threads = True


class VpnApiHandler(http.server.BaseHTTPRequestHandler):
    def log_message(self, format: str, *args: Any) -> None:
        # Keep stdout clean in production
        pass

    def _send_json(self, code: int, payload: Dict[str, Any]) -> None:
        body = json.dumps(payload).encode("utf-8")
        self.send_response(code)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def _check_auth(self) -> bool:
        expected = read_expected_token()
        provided = (self.headers.get("X-VPN-Token") or "").strip()
        if not expected or not provided or not hmac.compare_digest(provided, expected):
            self._send_json(401, {"error": "Unauthorized"})
            return False
        return True

    def _read_json_body(self) -> Dict[str, Any]:
        length = int(self.headers.get("Content-Length", "0") or "0")
        if length <= 0:
            return {}
        if length > 2 * 1024 * 1024:
            raise ValueError("Payload too large")
        raw = self.rfile.read(length)
        return json.loads(raw.decode("utf-8"))

    def do_GET(self) -> None:
        if not self._check_auth():
            return
        try:
            cfg = get_env_network_config()
            if self.path == "/health":
                health = collect_health(cfg)
                self._send_json(200 if health["ok"] else 503, health)
            elif bootstrap_state() != "ready":
                self._send_json(503, {"ok": False, "state": bootstrap_state(), "error": "VPN masih bootstrapping"})
            elif self.path == "/status":
                self._send_json(200, collect_live_status())
            else:
                self._send_json(404, {"error": "Not found"})
        except Exception as e:
            self._send_json(500, {"error": str(e)})

    def do_POST(self) -> None:
        if not self._check_auth():
            return
        try:
            cfg = get_env_network_config()
            if bootstrap_state() != "ready":
                self._send_json(503, {"ok": False, "state": bootstrap_state(), "error": "VPN masih bootstrapping"})
            elif self.path == "/peers/generate-wg-keypair":
                priv = run_cmd(["wg", "genkey"]).stdout.strip()
                pub = run_cmd(["wg", "pubkey"], input_data=priv + "\n").stdout.strip()
                psk = run_cmd(["wg", "genpsk"]).stdout.strip()
                if not (is_valid_wg_key(priv) and is_valid_wg_key(pub) and is_valid_wg_key(psk)):
                    raise RuntimeError("wg menghasilkan keypair tidak valid")
                self._send_json(200, {
                    "private_key": priv,
                    "public_key": pub,
                    "preshared_key": psk,
                })
            elif self.path == "/peers/sync":
                body = self._read_json_body()
                peers = body.get("peers", [])
                if not isinstance(peers, list):
                    self._send_json(422, {"error": "peers must be an array"})
                    return
                result = apply_peers(peers, cfg, persist=True)
                self._send_json(200, result)
            elif self.path == "/peers/disconnect-ovpn":
                body = self._read_json_body()
                uname = str(body.get("username", "")).strip()
                if not USERNAME_RE.match(uname):
                    self._send_json(422, {"error": "Invalid username"})
                    return
                disconnected = disconnect_ovpn_user(uname)
                self._send_json(200, {"disconnected": disconnected})
            else:
                self._send_json(404, {"error": "Not found"})
        except ValueError as ve:
            self._send_json(422, {"error": str(ve)})
        except Exception as e:
            self._send_json(500, {"error": str(e)})


def bootstrap() -> None:
    set_bootstrap_state("bootstrapping")
    cfg = get_env_network_config()
    ensure_api_token()

    # DH 2048 adalah bagian bootstrap paling lama di VPS kecil. Jalankan
    # paralel sejak awal; socket API sudah hidup dengan state bootstrapping,
    # sedangkan OpenVPN tetap menunggu DH selesai dan atomik.
    dh_error: List[BaseException] = []

    def build_dh() -> None:
        try:
            ensure_ovpn_dh()
        except BaseException as exc:  # diteruskan ke thread utama di bawah
            dh_error.append(exc)

    dh_thread = threading.Thread(target=build_dh, name="netsight-ovpn-dh", daemon=True)
    dh_thread.start()
    try:
        ensure_wg_keys()
        ensure_ovpn_pki(include_dh=False)
        setup_iptables()
        ensure_wg0_interface(cfg)
        saved_peers = load_saved_peers()
        apply_peers(saved_peers, cfg, persist=False)
    except BaseException:
        set_bootstrap_state("error")
        raise
    dh_thread.join()
    if dh_error:
        set_bootstrap_state("error")
        raise RuntimeError(f"Pembuatan DH OpenVPN gagal: {dh_error[0]}") from dh_error[0]
    render_ovpn_server_conf(cfg)
    print(
        f"[netsight-vpn] Bootstrap selesai: wg0={cfg['wg_server_ip']}/{cfg['wg_prefix']} (UDP {cfg['wg_port']}), "
        f"tun0={cfg['ovpn_server_ip']}/{cfg['ovpn_prefix']} (TCP {cfg['ovpn_port']}), "
        f"restored_peers={len(saved_peers)}",
        flush=True,
    )


def serve() -> None:
    os.makedirs(RUN_DIR, exist_ok=True)
    ensure_api_token()
    if not os.path.isfile(BOOTSTRAP_STATE_FILE):
        set_bootstrap_state("bootstrapping")
    if os.path.exists(SOCK_PATH):
        os.unlink(SOCK_PATH)

    server = UnixHTTPServer(SOCK_PATH, VpnApiHandler)
    # Private named volume shared ONLY between netsight-vpn and netsight-app;
    # auth enforced via X-VPN-Token header on every request.
    os.chmod(SOCK_PATH, 0o666)
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        pass
    finally:
        server.server_close()
        if os.path.exists(SOCK_PATH):
            os.unlink(SOCK_PATH)


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--bootstrap", action="store_true")
    parser.add_argument("--sync-routes", action="store_true")
    parser.add_argument("--serve", action="store_true")
    parser.add_argument("--prepare", action="store_true")
    parser.add_argument("--mark-ready", action="store_true")
    parser.add_argument("--mark-error", action="store_true")
    args = parser.parse_args()

    if args.prepare:
        os.makedirs(RUN_DIR, exist_ok=True)
        ensure_api_token()
        set_bootstrap_state("bootstrapping")
    elif args.mark_ready:
        set_bootstrap_state("ready")
    elif args.mark_error:
        set_bootstrap_state("error")
    elif args.bootstrap:
        bootstrap()
    elif args.sync_routes:
        sync_routes(load_saved_peers())
    elif args.serve:
        serve()
    else:
        parser.print_help()
        sys.exit(1)
