#!/bin/bash
set -euo pipefail
# curl -sSL https://install-netsight.vandiza.com/install.sh | sudo bash
# curl -sSL https://install-netsight.vandiza.com/install.sh | sudo bash -s -- "LICENSE_KEY"
# Paket dan checksum publik. Kunci lisensi opsional saat install; lisensi sah tetap wajib untuk aktivasi dashboard.
echo "================================================="
echo "       NETSIGHT SELF-HOSTED / ON-PREMISE         "
echo "================================================="
if [ "$EUID" -ne 0 ]; then echo "Harap jalankan sebagai root (sudo)."; exit 1; fi
INSTALL_DIR="${NETSIGHT_INSTALL_DIR:-/opt/netsight}"
DIST_URL="${NETSIGHT_DIST_URL:-https://install-netsight.vandiza.com}"; DIST_URL="${DIST_URL%/}"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]:-$0}")" 2>/dev/null && pwd || pwd)"
need_cmd() { command -v "$1" >/dev/null 2>&1; }
install_packages() {
  if need_cmd apt-get; then apt-get update -qq; DEBIAN_FRONTEND=noninteractive apt-get install -y -qq "$@";
  elif need_cmd dnf; then dnf install -y "$@";
  else echo "Paket wajib belum ada: $*"; exit 1; fi
}
need_cmd curl || install_packages curl ca-certificates
need_cmd python3 || install_packages python3
need_cmd sha256sum || install_packages coreutils
need_cmd zstd || install_packages zstd
if ! need_cmd docker; then
  echo "[!] Docker belum terinstal. Sedang menginstal Docker..."
  if need_cmd apt-get; then
    apt-get update -qq
    if ! DEBIAN_FRONTEND=noninteractive apt-get install -y -qq docker.io docker-compose-v2; then
      curl -fsSL https://get.docker.com -o /tmp/get-docker.sh; sh /tmp/get-docker.sh; rm -f /tmp/get-docker.sh
    fi
  else
    curl -fsSL https://get.docker.com -o /tmp/get-docker.sh; sh /tmp/get-docker.sh; rm -f /tmp/get-docker.sh
  fi
fi
docker compose version >/dev/null 2>&1 || { echo "Plugin docker compose v2 wajib tersedia."; exit 1; }
systemctl enable --now docker >/dev/null 2>&1 || service docker start >/dev/null 2>&1 || true
LICENSE=""; MODE=""; DOMAIN=""; BUNDLE_ARG=""; ARGS=()
while [ $# -gt 0 ]; do
  case "$1" in
    --license) LICENSE="${2:-}"; shift 2 ;;
    --mode) MODE="${2:-}"; shift 2 ;;
    --domain) DOMAIN="${2:-}"; shift 2 ;;
    --bundle) BUNDLE_ARG="${2:-}"; ARGS+=("$1" "${2:-}"); shift 2 ;;
    --manifest) ARGS+=("$1" "${2:-}"); shift 2 ;;
    --non-interactive) shift ;;
    --*) ARGS+=("$1"); if [ $# -gt 1 ] && [[ "${2:-}" != --* ]]; then ARGS+=("$2"); shift; fi; shift ;;
    *) if [ -z "$LICENSE" ]; then LICENSE="$1"; else ARGS+=("$1"); fi; shift ;;
  esac
done
prompt_tty() { local label="$1" value=""; if { exec 3<>/dev/tty; } 2>/dev/null; then printf '%s' "$label" >&3; IFS= read -r value <&3 || true; exec 3>&-; fi; printf '%s' "$value"; }
[ -n "$LICENSE" ] || LICENSE="$(prompt_tty 'Kunci Lisensi Netsight (opsional, tekan Enter untuk skip): ')"
LICENSE_ARGS=(); if [ -n "$LICENSE" ]; then LICENSE_ARGS=(--license "$LICENSE"); else echo "Kunci lisensi dilewati. Dashboard tetap terkunci sampai kunci trial atau lisensi diaktifkan."; fi
# Install ulang: prompt yang dilewati mempertahankan mode dan domain lama
# dari .env (netsight-ctl yang memutuskan bila --mode/--domain tidak dikirim).
EXISTING_VPN=""; EXISTING_DOMAIN=""
if [ -f "$INSTALL_DIR/.env" ]; then
  EXISTING_VPN="$(grep -E '^VPN_ENABLED=' "$INSTALL_DIR/.env" | tail -n 1 | cut -d= -f2- || true)"
  EXISTING_DOMAIN="$(grep -E '^NETSIGHT_DOMAIN=' "$INSTALL_DIR/.env" | tail -n 1 | cut -d= -f2- || true)"
fi
if [ -z "$MODE" ]; then
  default_choice=1; case "$EXISTING_VPN" in true|1|yes|on) default_choice=2 ;; esac
  if { exec 3<>/dev/tty; } 2>/dev/null; then exec 3>&-; echo "Pilih mode: 1) LAN langsung  2) VPS VPN untuk MikroTik di balik NAT" > /dev/tty; fi
  choice="$(prompt_tty "Pilihan [1/2] (Enter untuk pertahankan mode lama, default $default_choice): ")"
  if [ "$choice" = "2" ]; then MODE="vps-vpn"; elif [ "$choice" = "1" ]; then MODE="lan"; fi
fi
if [ -z "$DOMAIN" ]; then
  if [ -n "$EXISTING_DOMAIN" ]; then
    DOMAIN="$(prompt_tty "Domain panel untuk HTTPS (Enter untuk pertahankan $EXISTING_DOMAIN): ")"
  else
    DOMAIN="$(prompt_tty 'Domain panel untuk HTTPS (kosongkan untuk LAN HTTP plaintext): ')"
  fi
fi
MODE_ARGS=(); if [ -n "$MODE" ]; then MODE_ARGS=(--mode "$MODE"); fi
mkdir -p "$INSTALL_DIR/scripts" "$INSTALL_DIR/docker" "$INSTALL_DIR/releases"
# Paket lokal/offline
if [ -n "$BUNDLE_ARG" ]; then
  if [ -f "$SCRIPT_DIR/SHA256SUMS" ]; then echo "[0/3] Memverifikasi SHA256 paket lokal..."; (cd "$SCRIPT_DIR" && sha256sum -c SHA256SUMS); fi
  copy_local() { if [ -f "$1" ]; then cp "$1" "$3"; elif [ -f "$2" ]; then cp "$2" "$3"; else echo "File paket hilang: $2"; exit 1; fi; }
  copy_local "$SCRIPT_DIR/deploy/scripts/netsight-ctl" "$SCRIPT_DIR/netsight-ctl" "$INSTALL_DIR/scripts/netsight-ctl"
  copy_local "$SCRIPT_DIR/deploy/scripts/netsight-updater.py" "$SCRIPT_DIR/netsight-updater.py" "$INSTALL_DIR/scripts/netsight-updater.py"
  copy_local "$SCRIPT_DIR/deploy/compose.base.yml" "$SCRIPT_DIR/compose.base.yml" "$INSTALL_DIR/compose.base.yml"
  copy_local "$SCRIPT_DIR/deploy/env.defaults" "$SCRIPT_DIR/env.defaults" "$INSTALL_DIR/env.defaults"
  copy_local "$SCRIPT_DIR/docker/mongo-init.js" "$SCRIPT_DIR/mongo-init.js" "$INSTALL_DIR/docker/mongo-init.js"
  chmod +x "$INSTALL_DIR/scripts/netsight-ctl" "$INSTALL_DIR/scripts/netsight-updater.py"
  ln -sf "$INSTALL_DIR/scripts/netsight-ctl" /usr/local/bin/netsight-ctl
  if [ -n "$DOMAIN" ]; then exec /usr/local/bin/netsight-ctl --dir "$INSTALL_DIR" install "${LICENSE_ARGS[@]}" "${MODE_ARGS[@]}" --domain "$DOMAIN" --non-interactive "${ARGS[@]}";
  else exec /usr/local/bin/netsight-ctl --dir "$INSTALL_DIR" install "${LICENSE_ARGS[@]}" "${MODE_ARGS[@]}" --non-interactive "${ARGS[@]}"; fi
fi
# Publik online: latest.json penunjuk, semua file wajib cocok SHA256SUMS.
STAGE="$(mktemp -d "$INSTALL_DIR/releases/.download.XXXXXX")"; trap 'rm -rf "$STAGE"' EXIT
echo "[1/4] Mengambil metadata rilis publik..."
curl -fsSL --retry 3 "$DIST_URL/latest.json" -o "$STAGE/latest.json"
curl -fsSL --retry 3 "$DIST_URL/SHA256SUMS" -o "$STAGE/SHA256SUMS"
curl -fsSL --retry 3 "$DIST_URL/release-manifest.json" -o "$STAGE/release-manifest.json"
VERSION="$(python3 - "$STAGE/latest.json" "$STAGE/release-manifest.json" <<'PY'
import json,re,sys
latest=json.load(open(sys.argv[1],encoding="utf-8")); manifest=json.load(open(sys.argv[2],encoding="utf-8"))
version=str(manifest.get("version","")).lstrip("v")
if not re.fullmatch(r"\d+\.\d+\.\d+",version): raise SystemExit("Versi manifest tidak valid")
if str(latest.get("version","")).lstrip("v") != version: raise SystemExit("latest.json dan manifest tidak sama versi")
assets=latest.get("assets") if isinstance(latest.get("assets"),dict) else {}
required=["release-manifest.json","SHA256SUMS",f"netsight-bundle-{version}.tar.zst","netsight-ctl","netsight-updater.py","compose.base.yml","env.defaults","mongo-init.js","install.sh"]
missing=[n for n in required if not str(assets.get(n,"")).startswith("https://")]
if missing: raise SystemExit("Aset latest.json tidak lengkap: "+", ".join(missing))
print(version)
PY
)"
BUNDLE_NAME="netsight-bundle-${VERSION}.tar.zst"
echo "[2/4] Mengunduh toolkit dan bundle Netsight v${VERSION}..."
for name in netsight-ctl netsight-updater.py compose.base.yml env.defaults mongo-init.js "$BUNDLE_NAME"; do echo "  $name"; curl -fL --retry 3 --progress-bar "$DIST_URL/$name" -o "$STAGE/$name"; done
echo "[3/4] Memverifikasi SHA256 manifest, toolkit, dan bundle..."
(cd "$STAGE"; for name in release-manifest.json netsight-ctl netsight-updater.py compose.base.yml env.defaults mongo-init.js "$BUNDLE_NAME"; do grep -E "^[a-fA-F0-9]{64}[[:space:]]+\*?${name}$" SHA256SUMS | sha256sum -c -; done)
python3 - "$STAGE/release-manifest.json" "$STAGE/SHA256SUMS" "$BUNDLE_NAME" <<'PY'
import json,sys
manifest=json.load(open(sys.argv[1],encoding="utf-8")); sums={}
for line in open(sys.argv[2],encoding="utf-8"):
 p=line.split();
 if len(p)==2: sums[p[1].lstrip("*")]=p[0].lower()
expected=str((manifest.get("offline_bundle") or {}).get("sha256","")).lower()
if not expected or sums.get(sys.argv[3]) != expected: raise SystemExit("Checksum bundle manifest dan SHA256SUMS tidak cocok")
PY
RELEASE_DIR="$INSTALL_DIR/releases/$VERSION"; mkdir -p "$RELEASE_DIR"
cp "$STAGE/latest.json" "$STAGE/SHA256SUMS" "$STAGE/release-manifest.json" "$STAGE/$BUNDLE_NAME" "$RELEASE_DIR/"
cp "$STAGE/netsight-ctl" "$INSTALL_DIR/scripts/netsight-ctl"
cp "$STAGE/netsight-updater.py" "$INSTALL_DIR/scripts/netsight-updater.py"
cp "$STAGE/compose.base.yml" "$INSTALL_DIR/compose.base.yml"
cp "$STAGE/env.defaults" "$INSTALL_DIR/env.defaults"
cp "$STAGE/mongo-init.js" "$INSTALL_DIR/docker/mongo-init.js"
sed -i 's/\r$//' "$INSTALL_DIR/scripts/netsight-ctl"
chmod +x "$INSTALL_DIR/scripts/netsight-ctl" "$INSTALL_DIR/scripts/netsight-updater.py"
ln -sf "$INSTALL_DIR/scripts/netsight-ctl" /usr/local/bin/netsight-ctl
rm -rf "$STAGE"; trap - EXIT
echo "[4/4] Memasang Netsight v${VERSION}${MODE:+ mode $MODE}..."
if [ -n "$DOMAIN" ]; then exec /usr/local/bin/netsight-ctl --dir "$INSTALL_DIR" install "${LICENSE_ARGS[@]}" "${MODE_ARGS[@]}" --domain "$DOMAIN" --manifest "$RELEASE_DIR/release-manifest.json" --bundle "$RELEASE_DIR/$BUNDLE_NAME" --non-interactive "${ARGS[@]}";
else exec /usr/local/bin/netsight-ctl --dir "$INSTALL_DIR" install "${LICENSE_ARGS[@]}" "${MODE_ARGS[@]}" --manifest "$RELEASE_DIR/release-manifest.json" --bundle "$RELEASE_DIR/$BUNDLE_NAME" --non-interactive "${ARGS[@]}"; fi
