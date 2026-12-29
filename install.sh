#!/bin/bash
set -euo pipefail

# ==============================================================================
# NETSIGHT Thin Bootstrapper Installer (Self-Hosted VPS / On-Premise LAN)
# ==============================================================================
# Memasang CLI `netsight-ctl` & template Compose immutable tanpa build lokal.
# Mendukung instalasi Online (unduh dari mirror) maupun Offline (dari folder lokal).
#
# Usage:
#   Online : sudo bash install.sh --license <LICENSE_KEY>
#   Offline: sudo bash install.sh --license <LICENSE_KEY> --bundle netsight-bundle-X.Y.Z.tar.zst --manifest release-manifest.json
#   Legacy : sudo bash install.sh <LICENSE_KEY>

echo "================================================="
echo "       NETSIGHT SELF-HOSTED / ON-PREMISE         "
echo "================================================="

if [ "$EUID" -ne 0 ]; then
  echo "Harap jalankan script ini sebagai root (Gunakan sudo)."
  exit 1
fi

# Pastikan Docker tersedia
if ! command -v docker &> /dev/null; then
  echo "[!] Docker belum terinstal. Sedang menginstal Docker..."
  curl -fsSL https://get.docker.com -o /tmp/get-docker.sh
  sh /tmp/get-docker.sh
  rm -f /tmp/get-docker.sh
fi

# Pastikan python3 tersedia (dibutuhkan oleh netsight-ctl)
if ! command -v python3 &> /dev/null; then
  echo "[!] Python 3 belum terinstal. Sedang menginstal python3..."
  if command -v apt-get &> /dev/null; then
    apt-get update -qq && apt-get install -y -qq python3
  elif command -v dnf &> /dev/null; then
    dnf install -y python3
  else
    echo "Harap instal python3 secara manual terlebih dahulu."
    exit 1
  fi
fi

INSTALL_DIR="${NETSIGHT_INSTALL_DIR:-/opt/netsight}"
DIST_URL="${NETSIGHT_DIST_URL:-https://install-netsight.vandiza.com}"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

mkdir -p "$INSTALL_DIR/scripts" "$INSTALL_DIR/docker"

copy_or_fetch() {
  local local_repo="$1"
  local local_flat="$2"
  local remote_path="$3"
  local dest="$4"
  if [ -f "$local_repo" ]; then
    cp "$local_repo" "$dest"
  elif [ -f "$local_flat" ]; then
    cp "$local_flat" "$dest"
  else
    echo "Mengunduh ${remote_path}..."
    curl -fsSL "${DIST_URL}/${remote_path}" -o "$dest"
  fi
}

# Bila paket rilis menyertakan SHA256SUMS, verifikasi semua toolkit lokal sebelum dieksekusi.
if [ -f "${SCRIPT_DIR}/SHA256SUMS" ]; then
  echo "[0/3] Memverifikasi SHA256 toolkit..."
  (cd "$SCRIPT_DIR" && sha256sum -c SHA256SUMS)
fi

echo "[1/3] Menyiapkan netsight-ctl & template Compose..."
copy_or_fetch "${SCRIPT_DIR}/deploy/scripts/netsight-ctl" "${SCRIPT_DIR}/netsight-ctl" "netsight-ctl" "${INSTALL_DIR}/scripts/netsight-ctl"
copy_or_fetch "${SCRIPT_DIR}/deploy/scripts/netsight-updater.py" "${SCRIPT_DIR}/netsight-updater.py" "netsight-updater.py" "${INSTALL_DIR}/scripts/netsight-updater.py"
copy_or_fetch "${SCRIPT_DIR}/deploy/compose.base.yml" "${SCRIPT_DIR}/compose.base.yml" "compose.base.yml" "${INSTALL_DIR}/compose.base.yml"
copy_or_fetch "${SCRIPT_DIR}/deploy/env.defaults" "${SCRIPT_DIR}/env.defaults" "env.defaults" "${INSTALL_DIR}/env.defaults"
copy_or_fetch "${SCRIPT_DIR}/docker/mongo-init.js" "${SCRIPT_DIR}/mongo-init.js" "mongo-init.js" "${INSTALL_DIR}/docker/mongo-init.js"

sed -i 's/\r$//' "${INSTALL_DIR}/scripts/netsight-ctl"
chmod +x "${INSTALL_DIR}/scripts/netsight-ctl" "${INSTALL_DIR}/scripts/netsight-updater.py"
ln -sf "${INSTALL_DIR}/scripts/netsight-ctl" /usr/local/bin/netsight-ctl

echo "[2/3] Menjalankan netsight-ctl install..."
# Kompatibilitas mundur: jika argumen pertama bukan flag (--...), anggap itu LICENSE_KEY
if [ $# -ge 1 ] && [[ "$1" != -* ]]; then
  LICENSE_ARG="$1"
  shift
  exec /usr/local/bin/netsight-ctl --dir "$INSTALL_DIR" install --license "$LICENSE_ARG" "$@"
else
  exec /usr/local/bin/netsight-ctl --dir "$INSTALL_DIR" install "$@"
fi
