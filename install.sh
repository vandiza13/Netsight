#!/bin/bash
set -e

echo "================================================="
echo "       NETSIGHT ON-PREMISE INSTALLATION          "
echo "================================================="

# Pastikan script dijalankan sebagai root
if [ "$EUID" -ne 0 ]; then
  echo "Harap jalankan script ini sebagai root (Gunakan sudo)."
  exit 1
fi

# Pastikan Docker dan Docker Compose sudah terinstal
if ! command -v docker &> /dev/null; then
    echo "[!] Docker belum terinstal. Sedang menginstal Docker..."
    curl -fsSL https://get.docker.com -o get-docker.sh
    sh get-docker.sh
    rm get-docker.sh
fi

# Minta License Key jika tidak dipasangkan di argumen
LICENSE_KEY=$1
if [ -z "$LICENSE_KEY" ]; then
    read -p "Masukkan Kunci Lisensi (License Key) Netsight Anda: " LICENSE_KEY
fi

if [ -z "$LICENSE_KEY" ]; then
    echo "Instalasi dibatalkan: Kunci Lisensi wajib diisi."
    exit 1
fi

INSTALL_DIR="/opt/netsight"
echo "[1/4] Membuat direktori instalasi di $INSTALL_DIR..."
mkdir -p "$INSTALL_DIR"
cd "$INSTALL_DIR"

# Download Source Code / Installer (Di-host di VPS A)
# Di dalam tar.gz ini sudah berisi kode netsight-core yang di-obfuscate
DOWNLOAD_URL="https://install-netsight.vandiza.com/netsight-onpremise-latest.tar.gz"
echo "[2/4] Mengunduh paket Netsight terbaru..."
curl -sSL -o netsight.tar.gz "$DOWNLOAD_URL"

echo "[3/4] Mengekstrak file..."
tar -xzf netsight.tar.gz
rm netsight.tar.gz

echo "[4/4] Mengonfigurasi Environment dan Lisensi..."
if [ ! -f .env ]; then
    cp .env.example .env
fi

set_env_var() {
    local key="$1"
    local val="$2"
    if grep -q "^${key}=" .env; then
        sed -i "s|^${key}=.*|${key}=${val}|" .env
    else
        echo "${key}=${val}" >> .env
    fi
}

get_env_var() {
    local key="$1"
    grep -m1 "^${key}=" .env 2>/dev/null | cut -d'=' -f2- || true
}

# Memasukkan lisensi ke dalam file .env secara idempotent (tidak duplikat saat rerun)
set_env_var "LICENSE_KEY" "${LICENSE_KEY}"

# Pastikan secret GenieACS & VPN tidak pernah memakai nilai default statis
if [ -z "$(get_env_var GENIEACS_NBI_SECRET)" ] || [ "$(get_env_var GENIEACS_NBI_SECRET)" = "netsight_genieacs_secret_key" ]; then
    set_env_var "GENIEACS_NBI_SECRET" "$(openssl rand -hex 24)"
fi
if [ -z "$(get_env_var GENIEACS_UI_JWT_SECRET)" ] || [ "$(get_env_var GENIEACS_UI_JWT_SECRET)" = "netsight_genieacs_secret_key" ]; then
    set_env_var "GENIEACS_UI_JWT_SECRET" "$(openssl rand -hex 24)"
fi
if [ -z "$(get_env_var VPN_API_TOKEN)" ]; then
    set_env_var "VPN_API_TOKEN" "$(openssl rand -hex 32)"
fi

# Gunakan permission ketat (aplikasi tidak lagi menulis .env; lisensi web disimpan di storage/app/license.key)
chown 0:82 .env 2>/dev/null || true
chmod 640 .env

# ====== TAMBAHAN WAJIB UNTUK SECRETS ======
echo "[4.5/5] Menyiapkan Kunci Keamanan (Secrets)..."
mkdir -p docker/secrets
cd docker/secrets
# Gunakan openssl untuk menggenerate password secara acak agar aman
if [ ! -f db_password ]; then
    openssl rand -base64 16 > db_password
fi
if [ ! -f redis_password ]; then
    openssl rand -base64 16 > redis_password
fi
if [ ! -f app_key ]; then
    echo "base64:$(openssl rand -base64 32)" > app_key
fi
if [ ! -f vpn_api_token ]; then
    openssl rand -hex 32 > vpn_api_token
fi
chmod 600 db_password redis_password app_key vpn_api_token 2>/dev/null || true
cd ../..
# ==========================================

echo ""
echo "Pilih Mode Deployment Netsight:"
echo "  1) On-Premise (LAN Langsung, tanpa Built-in VPN) [Default]"
echo "  2) Self-Hosted VPS / Multi-POP (Aktifkan Built-in WireGuard ROS v7 + OpenVPN ROS v6)"
read -p "Pilihan Anda [1/2] (default: 1): " DEPLOY_MODE
DEPLOY_MODE="${DEPLOY_MODE:-1}"

COMPOSE_PROFILE_ARGS=""
if [ "$DEPLOY_MODE" = "2" ]; then
    DETECTED_IP="$(curl -fsS --max-time 5 ifconfig.me 2>/dev/null || true)"
    echo ""
    echo "[VPN] Konfigurasi Built-in Dual-Engine VPN Server..."
    read -p "IP Publik VPS / Domain DNS-only untuk VPN [${DETECTED_IP}]: " INPUT_VPN_HOST
    VPN_PUBLIC_HOST="${INPUT_VPN_HOST:-$DETECTED_IP}"

    read -p "Subnet WireGuard untuk MikroTik ROS v7+ [10.10.70.0/24]: " INPUT_WG_SUBNET
    VPN_WG_SUBNET="${INPUT_WG_SUBNET:-10.10.70.0/24}"

    read -p "Subnet OpenVPN TCP untuk MikroTik ROS v6 [10.10.60.0/24]: " INPUT_OVPN_SUBNET
    VPN_OVPN_SUBNET="${INPUT_OVPN_SUBNET:-10.10.60.0/24}"

    set_env_var "VPN_ENABLED" "true"
    set_env_var "VPN_PUBLIC_HOST" "${VPN_PUBLIC_HOST}"
    set_env_var "VPN_WG_SUBNET" "${VPN_WG_SUBNET}"
    set_env_var "VPN_OVPN_SUBNET" "${VPN_OVPN_SUBNET}"
    COMPOSE_PROFILE_ARGS="--profile vpn"
else
    set_env_var "VPN_ENABLED" "false"
fi

echo "[5/5] Memulai Layanan Netsight dengan Docker Compose..."
# Menggunakan docker-compose khusus onpremise
docker compose -f docker-compose.onpremise.yml ${COMPOSE_PROFILE_ARGS} up -d --build

echo "Menunggu database siap (10 detik)..."
sleep 10

echo "Menyiapkan Database dan Akun Admin Default..."
docker compose -f docker-compose.onpremise.yml exec -T app php artisan migrate --force
docker compose -f docker-compose.onpremise.yml exec -T app php artisan db:seed --class=TenantInitialSeeder --force

if [ "$DEPLOY_MODE" = "2" ]; then
    docker compose -f docker-compose.onpremise.yml exec -T app php artisan netsight:vpn-sync || true
fi

echo "================================================="
echo " NETSIGHT BERHASIL DIINSTAL!                     "
echo " Akses aplikasi Anda melalui browser:            "
echo " http://$(curl -fsS --max-time 5 ifconfig.me 2>/dev/null || echo '<IP_SERVER_ANDA>')                   "
echo " Gunakan Akun Default:                           "
echo " Email: admin@netsight.xyz                       "
echo " Password: admin                                 "
if [ "$DEPLOY_MODE" = "2" ]; then
echo "-------------------------------------------------"
echo " BUILT-IN VPN AKTIF (WireGuard + OpenVPN TCP)    "
echo " Pastikan port firewall VPS berikut terbuka:     "
echo "   - UDP 51820 (WireGuard - RouterOS v7+)        "
echo "   - TCP 1194  (OpenVPN   - RouterOS v6.43+)     "
echo " Kelola tunnel & copy script di menu: VPN Tunnels"
fi
echo "================================================="
