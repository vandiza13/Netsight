# Panduan Operator: Self-Hosted & On-Premise NETSIGHT

Seluruh instalasi dan pembaruan server Self-Hosted / On-Premise dikelola lewat CLI `netsight-ctl` menggunakan image immutable berversi (`netsight-app`, `netsight-web`, `netsight-vpn`). Server klien **tidak pernah** melakukan `docker compose --build`.

## Aturan Penomoran Versi (`vMAJOR.MINOR.PATCH`)

Lihat aturan lengkap di [VERSIONING.md](./VERSIONING.md). Ringkasnya:
- **`MAJOR` (`1.x.x`):** Perubahan arsitektur besar atau *breaking change* yang tidak kompatibel mundur.
- **`MINOR` (`1.X.0`):** Penambahan **fitur baru** (contoh: `1.9.0 → 1.10.0`).
- **`PATCH` (`1.x.X`):** Perbaikan bug (*patching*) atau penyempurnaan pada fitur yang sudah ada (contoh: `1.9.0 → 1.9.1`).
- Baseline rilis immutable resmi dimulai dari **`v1.9.0`** (sinkron dengan file `VERSION`, merekam sejarah `v1.0.0`–`v1.9.0`). Image `netsight-vpn` memiliki versi sendiri di `docker/vpn/VERSION` (`1.0.1`).

## 1. Fresh Install

### A. Paket Rilis Dibantu Operator (jalur client yang didukung)
Paket publik resmi berada di `https://install-netsight.vandiza.com`. Installer satu baris mengunduh bundle versi terbaru dan memverifikasi `SHA256SUMS` sebelum menjalankan `netsight-ctl`. Kunci lisensi opsional saat install dan dapat dilewati dengan Enter. Installer juga menanyakan mode deployment dan domain panel; prompt yang dilewati pada install ulang mempertahankan mode dan domain lama. Di akhir fresh install, password admin acak dicetak sekali, simpan segera. Login sebagai admin dengan password itu, lalu aktifkan trial atau lisensi dari dashboard. Dashboard tetap terkunci sampai kunci trial atau lisensi sah diaktifkan. Tanpa domain panel berjalan HTTP plaintext dan installer mencetak peringatan keras; jangan buka port panel ke internet tanpa HTTPS.

```bash
curl -sSL https://install-netsight.vandiza.com/install.sh | sudo bash
# Prompt kunci lisensi boleh dikosongkan. Sesudah install, aktifkan trial atau lisensi dari modal dashboard.
# atau langsung dengan lisensi:
curl -sSL https://install-netsight.vandiza.com/install.sh | sudo bash -s -- "LICENSE_KEY"
```

Untuk panel publik dengan domain yang DNS A recordnya sudah mengarah ke IP publik statis server:
```bash
sudo bash install.sh --mode vps-vpn --domain netsight.example.id --acme-email admin@example.id --manifest release-manifest.json --bundle netsight-bundle-1.10.0.tar.zst
```
Caddy menerbitkan HTTPS otomatis. Port yang diteruskan dari router hanya TCP 80, 443, 9090 untuk CWMP ONT, UDP 51820 untuk WireGuard RouterOS 7, dan TCP 1194 untuk OpenVPN RouterOS 6 bila mode VPN dipakai. Database, Redis, MongoDB, NBI, dan file server GenieACS tidak boleh dibuka ke publik.

### B. Mode Offline / Air-Gapped (LAN Tertutup)
1. Download paket rilis (`netsight-bundle-X.Y.Z.tar.zst`, `release-manifest.json`, `SHA256SUMS`, `netsight-ctl`, `compose.base.yml`, `env.defaults`) dari portal/mirror.
2. Transfer ke server melalui SCP atau Flashdisk.
3. Jalankan:
```bash
sudo netsight-ctl install \
  --mode lan \
  --bundle /path/netsight-bundle-1.10.0.tar.zst \
  --manifest /path/release-manifest.json
```

## 2. Cek & Update Versi (Aman, Auto-Backup & Auto-Rollback)

### Update dari Web
Admin membuka menu **Sistem**, menekan **Check for Update**, lalu **Update Sekarang** bila rilis tersedia. Web hanya menulis permintaan terstruktur ke antrean host. Service `netsight-updater.path` memicu updater root terbatas yang memvalidasi ulang rilis dan `SHA256SUMS`, mengunduh bundle, lalu menjalankan `netsight-ctl update` dengan backup, healthcheck, dan rollback otomatis. Container aplikasi tidak menerima Docker socket.

Bila tombol belum aktif pada instalasi lama, pasang updater sekali dari server:
```bash
sudo netsight-ctl install-updater
```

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
  --bundle /path/netsight-bundle-X.Y.Z.tar.zst \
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


## 8. Tiga Lokasi dan Hosting Bersama
Model yang didukung adalah satu server Netsight pusat, satu GenieACS, dan satu panel untuk ONT tiga lokasi. Lokasi dibedakan dengan tag area dan nama router. Setiap MikroTik lokasi menjadi peer VPN sendiri, subnet antar lokasi tidak boleh tumpang tindih, dan ACS URL semua ONT diarahkan ke alamat pusat port 9090. Task ONT dapat menunggu PeriodicInform berikutnya bila connection request terhalang NAT.

Hosting web dapat berada di PC yang sama hanya dengan pemisahan container atau VM, batas resource, backup terpisah, dan satu reverse proxy yang mengatur domain serta port 80 dan 443. Jangan menjalankan web host publik sebagai proses longgar di host yang sama. Untuk Netsight tiga lokasi plus hosting, gunakan minimal prosesor empat core, RAM 8 GB, dan SSD 256 GB.
