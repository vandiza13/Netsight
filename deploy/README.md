# Panduan Operator: Self-Hosted & On-Premise NETSIGHT

Seluruh instalasi dan pembaruan server Self-Hosted / On-Premise dikelola lewat CLI `netsight-ctl` menggunakan image immutable berversi (`netsight-app`, `netsight-web`, `netsight-vpn`). Server klien **tidak pernah** melakukan `docker compose --build`.

## Aturan Penomoran Versi (`vMAJOR.MINOR.PATCH`)

Lihat aturan lengkap di [VERSIONING.md](./VERSIONING.md). Ringkasnya:
- **`MAJOR` (`1.x.x`):** Perubahan arsitektur besar atau *breaking change* yang tidak kompatibel mundur.
- **`MINOR` (`1.X.0`):** Penambahan **fitur baru** (contoh: `1.9.0 → 1.10.0`).
- **`PATCH` (`1.x.X`):** Perbaikan bug (*patching*) atau penyempurnaan pada fitur yang sudah ada (contoh: `1.9.0 → 1.9.1`).
- Baseline rilis immutable resmi dimulai dari **`v1.9.0`** (sinkron dengan file `VERSION`, merekam sejarah `v1.0.0`–`v1.9.0`). Image `netsight-vpn` memiliki versi sendiri di `docker/vpn/VERSION` (`1.0.0`).

## 1. Fresh Install

### A. Mode Online (VPS / Server dengan Internet)
```bash
curl -fsSL https://install-netsight.vandiza.com/install.sh -o install.sh
sudo bash install.sh <LICENSE_KEY>
```

### B. Mode Offline / Air-Gapped (LAN Tertutup)
1. Download paket rilis (`netsight-bundle-vX.Y.Z.tar.zst`, `release-manifest.json`, `SHA256SUMS`, `netsight-ctl`, `compose.base.yml`, `env.defaults`) dari portal/mirror.
2. Transfer ke server melalui SCP atau Flashdisk.
3. Jalankan:
```bash
sudo netsight-ctl install \
  --mode lan \
  --license <LICENSE_KEY> \
  --bundle /path/netsight-bundle-1.9.0.tar.zst \
  --manifest /path/release-manifest.json
```

## 2. Cek & Update Versi (Aman, Auto-Backup & Auto-Rollback)

### Cek versi terbaru
```bash
sudo netsight-ctl check
```

### Simulasi tanpa menyentuh container (dry-run)
```bash
sudo netsight-ctl update --dry-run
```

### Update Online (dari Registry / Manifest)
```bash
sudo netsight-ctl update
```

### Update Offline / Air-Gapped
```bash
sudo netsight-ctl update \
  --bundle /path/netsight-bundle-1.10.0.tar.zst \
  --manifest /path/release-manifest.json
```

> **Catatan VPN:** Update aplikasi rutin (`app` + `web`) **tidak** me-restart container `netsight-vpn`, `db`, `redis`, `mongodb`, maupun `genieacs`. Tunnel WireGuard/OpenVPN ke MikroTik tetap aktif kecuali `requires_vpn_restart: true` pada manifest rilis.

## 3. Rollback Cepat
```bash
# Kembalikan image app + web ke versi sebelumnya (tanpa restore DB)
sudo netsight-ctl rollback

# Atau sekaligus restore database dari backup otomatis sebelum update
sudo netsight-ctl rollback --restore-db /opt/netsight/backups/netsight-backup-YYYYMMDD-HHMMSS.tar.gz
```

## 4. Backup, Restore & Pindah Server Baru
```bash
# Backup penuh (PostgreSQL + MongoDB + .env + docker/secrets + license.key + vpn_data + genieacs_ext)
sudo netsight-ctl backup

# Restore ke server baru (memastikan APP_KEY sama persis agar password MikroTik bisa didekripsi)
sudo netsight-ctl restore /path/netsight-backup-YYYYMMDD-HHMMSS.tar.gz
```

Rekomendasi cron backup harian (contoh jam 02:30):
```cron
30 2 * * * root /usr/local/bin/netsight-ctl backup --keep 14 >> /var/log/netsight-backup.log 2>&1
```

## 5. Update Database GeoIP2 (.mmdb)
```bash
sudo netsight-ctl update-geoip --bundle-dir /path/geoip-mmdb-folder
```

## 6. Diagnostik Server
```bash
sudo netsight-ctl status
sudo netsight-ctl doctor
```

## 7. Kustomisasi Lokal
Taruh override port, limit RAM, atau jaringan tambahan di `/opt/netsight/compose.override.yml`. File tersebut **tidak pernah** ditimpa saat `netsight-ctl update`.
