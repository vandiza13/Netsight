# CHANGELOG

Semua pembaruan pada aplikasi Netsight akan dicatat di file ini agar terstruktur dan mudah dilacak sebelum di-deploy ke Production.

Aturan penomoran versi (**SemVer `vMAJOR.MINOR.PATCH`**):
- **MAJOR (`1.x.x`):** Perubahan arsitektur besar / *breaking change* yang tidak kompatibel mundur.
- **MINOR (`1.X.0`):** Penambahan **fitur baru** (mis. `1.1.0`, `1.2.0`).
- **PATCH (`1.x.X`):** Perbaikan bug (*patching*) atau penyempurnaan pada fitur yang sudah ada (mis. `1.0.1`, `1.0.2`).

## [1.0.0] - 2026-12-19

### Baseline Rilis Immutable & Self-Hosted / On-Premise
- **[ADDED]** Menetapkan **`v1.0.0`** sebagai baseline rilis resmi (sinkron dengan `VERSION`, label Docker, manifest rilis, dan tampilan TopBar).
- **[ADDED]** Pipeline CI/CD *Build Once → Smoke Test → Promote* dengan 3 image immutable (`netsight-app`, `netsight-web`, dan `netsight-vpn` berversi terpisah di `docker/vpn/VERSION`).
- **[ADDED]** Engine CLI `netsight-ctl` (install online/offline, check, update atomik + auto-backup + auto-rollback, restore, GeoIP, status, doctor), `deploy/compose.base.yml`, `deploy/env.defaults`, dan banner notifikasi update khusus `ADMIN`.
- **[ADDED]** Built-in Dual-Engine VPN Server (WireGuard RouterOS v7+ & OpenVPN TCP RouterOS v6.43+), ACS TR-069 Fase 0–5 + alert read/dedup, OLT SNMP, Network Map, dan Torch Live Diagnostics.
- **[FIXED]** Hardening keamanan lisensi (`NETSIGHT_PUBLIC_KEY` fail-closed di production, verifikasi RSA sebelum simpan ke `storage/app/license.key`), `.dockerignore`, penutupan `/debug-log`, penghapusan `public/test_snmp.php`, dan penghapusan `chmod 666 .env`.
- **[CHANGED]** Standar infrastruktur instalasi baru: `postgres:17-alpine` (override `postgres:16-alpine` tetap didukung untuk VPS lama) dan `redis:7.4-alpine`.

## [Unreleased / Ready to Deploy] - 2026-08-01

### UI/UX & Data Tampilan
- **[FIXED]** Memperbaiki properti *Uptime* OLT yang sebelumnya gagal terkirim (hanya tampil `--d --h`). Menambahkan fungsi *Accessor* (`getUptimeAttribute`) dan mengatur array `$appends` pada Model `Olt.php` (di repositori `Netsight-core`) agar selalu terserialisasi ke JSON API.
- **[CHANGED]** Merombak tata letak CSS pada tombol *action* (View Chart & Delete) di komponen `TorchHistoryTable.vue`. Mematenkan dimensi dan menerapkan `flex-direction: row` untuk memastikan tombol tidak *stretch* secara vertikal.
- **[CHANGED]** Membersihkan aplikasi dari ikon *emoji* standar OS (seperti 👈, 🗑️, 📊) dan menggantinya dengan ikon *Outline SVG* modern (`lucide-icons` kompatibel) di seluruh halaman `InspectPage.vue`, `TorchViewer.vue`, dan tabel riwayat agar desain tampak premium dan seragam.
- **[ADDED]** Dokumentasi struktur proyek `PROJECT_STRUCTURE.md` untuk mengklarifikasi alur pemisahan dan penggabungan sistem repositori (`Netsight` dan `Netsight-core`), serta instruksi penanganan GitHub Actions.

## [Unreleased / Ready to Deploy] - 2026-07-25

### UI/UX & Tampilan Utama (Dashboard NOC)
- **[REMOVED]** Menghapus grafik *PppoeDistributionChart* dan *RouterHealthGrid* (kartu kotak-kotak) yang terlalu memakan tempat dan membingungkan secara visual.
- **[ADDED]** Menambahkan komponen baru `RouterHealthTable.vue`. Menampilkan seluruh status router dalam format tabel baris yang sangat padat informasi (Nama, IP, RouterOS, Status Koneksi 🟢🔴, Last Sync).
- **[CHANGED]** Merombak tata letak `DashboardPage.vue` menjadi sistem *Split Layout* 70/30:
  - 70% Layar Kiri: Tabel Monitoring Router.
  - 30% Layar Kanan: Log Aktivitas Sistem & Riwayat Diagnostik (Torch).
- **[FIXED]** Memperbaiki atribusi aktor di `ActivityFeed.vue`. Mengubah relasi dari `user` menjadi `staff_noc_id` (`log.staff?.name`) sehingga nama asli staf (misal: "Administrator" atau "Budi") muncul di log, bukan sekadar tulisan "System".
- **[CHANGED]** Menerjemahkan seluruh riwayat tindakan API mentah di `ActivityFeed.vue` menjadi Bahasa Indonesia yang cerdas dan kontekstual (contoh: "menghapus router BimaNet" atau "memantau aliran jaringan (Torch)").

### Fitur Visualisasi Interface Router (Backend & Frontend)
- **[ADDED]** Modul `RouterInterfaceViewer` dan desain *Metal Rack* realistis untuk melihat *port-port* fisik (RJ45 / SFP) beserta lampu LED indikator *link* menyala/mati secara visual.
- **[ADDED]** Tabel Database baru via migrasi: `2026_07_23_000001_create_router_interfaces_cache_table.php` untuk menyimpan *cache state interface* (mengurangi beban API MikroTik).
- **[ADDED]** Model `RouterInterfaceCache` pada modul internal `Netsight-core`.
- **[ADDED]** Penambahan *endpoint* khusus pada `RouterController.php` (di dalam `Netsight-core`) untuk mengambil pembaruan trafik antarmuka (*live traffic monitoring*) tanpa perlu me-refresh halaman.
- **[FIXED]** Memperbaiki sistem *fallback* pembacaan kecepatan jaringan untuk *port* berbasis serat optik SFP+ (10Gbps) di `MikrotikApiService.php`.
- **[CHANGED]** Pengelompokan tipe *interface* pada UI menjadi jauh lebih teratur: memisahkan antarmuka fisik (Ethernet/SFP), antarmuka Virtual (VLAN/Bonding/Bridge), dan Tunnel (VPN/PPPoE).
