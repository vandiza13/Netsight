# CHANGELOG

Semua pembaruan fitur, perbaikan (*patching*), peningkatan keamanan, dan optimasi pada NETSIGHT dicatat di file ini secara kronologis.

Aturan penomoran versi (**SemVer `vMAJOR.MINOR.PATCH`** — detail lengkap di `deploy/VERSIONING.md`):
- **MAJOR (`X.0.0`):** Perubahan arsitektur besar / *breaking change* yang tidak kompatibel mundur.
- **MINOR (`1.X.0`):** Penambahan **fitur baru** (mis. `1.9.0 → 1.10.0`).
- **PATCH (`1.9.X`):** Perbaikan bug (*patching*), security patch, optimasi, atau penyempurnaan pada fitur yang sudah ada (mis. `1.9.0 → 1.9.1`).

---

## [1.10.22] - 2027-01-03

- **[FIXED]** Menu bawah mobile tidak lagi tertutup drawer node Network Topology yang tertutup. Drawer kini benar-benar keluar layar, tidak terlihat, dan tidak menerima sentuhan saat tertutup; menu bawah berada di atas kontrol peta dan sheet node, sedangkan sidebar desktop tetap dipertahankan.
- **[FIXED]** Halaman Network Topology mengisi sisa tinggi aplikasi secara fullscreen dengan memperhitungkan banner trial, topbar, safe area, dan menu bawah. Pane Leaflet diisolasi agar z-index internal peta tidak menimpa navigasi aplikasi.
- **[SECURITY]** Dependency PHP dan frontend diperbarui ke versi stabil yang didukung, termasuk Laravel 12.78, Guzzle, CommonMark, Symfony, Carbon, Flysystem, Axios, Vue, Vite, dan shell-quote. Paket Babel prerelease hilang dari lockfile. Audit Composer dan npm sesudah update tidak menemukan advisory yang diketahui saat pemeriksaan.
- **[SECURITY]** Base VPN naik dari Alpine 3.20 yang sudah EOL ke Alpine 3.25, MongoDB naik bertahap dari 6.0 yang sudah EOL ke 7.0 dengan backup mongodump sebelum update dan FCV tetap 6.0 agar rollback image lama masih mungkin. Image PostgreSQL, Redis, MongoDB, GenieACS, PHP, Composer, Caddy, dan Alpine dipin digest. CI menjalankan audit Composer, audit npm, dan scan image Netsight sebagai gate, scan image infrastruktur sebagai laporan, Dependabot diaktifkan.

## [1.10.21] - 2027-01-02

- **[FIXED]** Socket VPN hidup lebih awal dengan status bootstrapping, DH OpenVPN dibuat paralel, installer dan update menunggu VPN ready sampai 300 detik dengan progress, dan doctor memeriksa socket serta status VPN live.
- **[FIXED]** Banner dan modal lisensi tidak tampil di login atau onboarding. Sesudah onboarding selesai, dashboard membuka aktivasi dengan tab Trial 30 Hari lebih dulu dan tab Sudah Punya Kunci tetap tersedia.

## [1.10.20] - 2027-01-02

- **[FIXED]** Install bersih dengan domain tidak lagi gagal health gate karena Caddy menolak directive `log` di dalam `handle`. Handler web dan log kini snippet terpisah, log hanya di level site untuk HTTP fallback, redirect HTTPS, domain HTTPS, dan ACS. Semua varian Caddyfile runtime divalidasi dengan `caddy adapt` dan `caddy validate` di test dan smoke rilis.
- **[FIXED]** Installer menunggu socket VPN sampai 120 detik dan memeriksa socket dari container `vpn` serta `app`, bukan path host. Sinkronisasi peer dilewati sampai trial atau lisensi aktif.
- **[SECURITY]** Password admin awal disimpan sebelum health gate ke `docker/secrets/admin_initial_password` mode 0600, sehingga SSH putus tidak menghilangkan password. Install ulang menampilkan lagi hanya bila password awal belum diganti dan membuang file basi sesudah password diganti. Perintah resmi `sudo netsight-ctl reset-admin-password` mereset password dari server, mencabut sesi API, wajib ganti saat login, dan tidak mengubah TOTP.

## [1.10.19] - 2027-01-02

- **[SECURITY]** Lisensi kedaluwarsa atau tidak valid kini juga menghentikan pekerjaan latar: polling SNMP router dan OLT, sinkronisasi user PPPoE, sinkronisasi perangkat dan task ACS, operasi bulk ACS, evaluasi alert ACS, agregasi traffic, dan sinkronisasi VPN. Gagal tertutup, data lama tidak dihapus, pekerjaan jalan lagi sesudah lisensi sah. Offline grace yang sama dengan HTTP berlaku, maks 72 jam sejak valid terakhir dan tidak lewat masa lisensi. Watchdog sesi Torch tetap jalan demi keamanan router.
- **[SECURITY]** `trustProxies` dipersempit dari semua proxy menjadi rentang privat dan loopback di Netsight dan Central. Header `X-Forwarded-For` palsu dari klien publik langsung diabaikan, IP asli untuk rate limit login dan trial tetap terbaca lewat proxy privat. Topologi lain dapat menimpa lewat env `TRUSTED_PROXIES`.
- **[FIXED]** Test lisensi, ACS, SNMP, autentikasi, RBAC, dan update diselaraskan ke kontrak v1.10.18: aktivasi wajib sesi admin penuh, signed state wajib, status publik hanya status dan banner.

## [1.10.18] - 2027-01-02

- **[SECURITY]** Admin awal tidak lagi memakai password default. `netsight-ctl` membuat password acak saat fresh install, meneruskannya hanya sebagai env sementara `NETSIGHT_ADMIN_PASSWORD` ke seeder, dan mencetaknya sekali di akhir install. Seeder hanya membuat admin bila belum ada; install ulang tidak mereset password atau TOTP, dan password tidak disimpan plaintext di `.env`.
- **[FIXED]** Install ulang mempertahankan mode VPN dan domain lama dari `.env` bila prompt dilewati atau non-interactive.
- **[SECURITY]** Bila domain terpasang, HTTP diarahkan ke HTTPS kecuali probe kesehatan `/up`. Tanpa domain, installer mencetak peringatan keras bahwa panel berjalan HTTP plaintext.
- **[FIXED]** Install kini melewati health gate web, database, supervisor, dan GenieACS sebelum dinyatakan sukses; `.current_version` hanya ditulis sesudah sehat.
- **[SECURITY]** Domain berupa alamat IP ditolak dan email ACME divalidasi. File `.env`, `.env.images`, dan secret dibuat dengan permission aman sejak awal; `doctor` menandai `.env` 0644 dan secret yang terlalu terbuka.
- **[SECURITY]** Kunci lisensi baru dari installer tidak menimpa kunci lama di storage atau `.env` sebelum terverifikasi; `.env` disamakan ke kunci storage yang precedence-nya menang, dan penggantian kunci dilakukan admin dari dashboard.
- **[SECURITY]** Modal aktivasi mengarahkan login admin dulu bila belum login atau sesi berakhir (401), dan tidak lagi menampilkan kunci lisensi hasil trial.

## [1.10.17] - 2027-01-02

- **[CHANGED]** Kunci lisensi kini opsional saat install. Prompt boleh dikosongkan untuk melewati aktivasi awal; dashboard dapat dibuka ke modal aktivasi, tetapi API fitur tetap terkunci sampai kunci lisensi dimasukkan atau trial 30 hari diaktifkan dari dashboard.
- **[FIXED]** Install ulang dengan prompt lisensi kosong tidak menghapus kunci lisensi yang sudah tersimpan.
- **[SECURITY]** Instalasi tanpa lisensi tidak membuka fitur Netsight. Hanya endpoint aktivasi, permintaan trial, dan pemeriksaan lisensi yang dapat diakses sebelum lisensi sah. Trial dashboard terikat installation ID dan sidik mesin; retry mengembalikan kunci yang sama tanpa mereset masa trial.

## [1.10.16] - 2026-12-29

- **[ADDED]** Listen port WireGuard di MikroTik kini bisa dipilih per peer (1 sampai 65535, default 13231 sesuai default RouterOS, berbeda dari endpoint server 51820 dan Zabbix 10050/10051). Script memakai listen-port pilihan; bila MikroTik sudah punya WireGuard lain, pilih port berbeda.

## [1.10.15] - 2026-12-29

- **[FIXED]** Script WireGuard MikroTik tidak lagi berisi placeholder atau key non-canonical yang ditolak RouterOS dengan "failure: invalid public key". Key server, private, dan preshared divalidasi canonical 44 karakter; peer WireGuard baru dan rotasi ditolak 422 bila service VPN belum aktif atau public key server tidak valid.
- **[FIXED]** Agent VPN memvalidasi key server saat start, menurunkan ulang public key dari private yang valid, dan membackup file key invalid sebelum perbaikan. Image VPN naik ke 1.0.1.
- **[FIXED]** Tombol Copy Script nonaktif bila script tidak valid; mode demo tidak lagi memberi script dengan key palsu.

## [1.10.14] - 2026-12-29

- **[FIXED]** Horizon environment `demo` kini punya supervisor, worker demo benar-benar jalan.

## [1.10.13] - 2026-12-29

- **[FIXED]** Poll SNMP tidak lagi menumpuk: job unique per router/OLT, job basi dibuang, queue khusus `snmp`, traffic 10 detik dan health 60 detik terpisah dengan stagger, timeout pendek, circuit breaker target mati.
- **[FIXED]** Health target mati tampil gagal dengan nilai kosong, bukan CPU/RAM/uptime nol.
- **[SECURITY]** Community SNMP terenkripsi di database, tidak tampil di API/UI, teredaksi di audit log, tanpa default `public`. OID Debugger khusus ADMIN dengan validasi target/OID dan throttle.
- **[FIXED]** Profil OLT duplikat `vsol_epon` dirapikan; profil belum terverifikasi ditandai.
- **[CHANGED]** Deploy demo tidak lagi otomatis saat tag rilis; demo diperbarui manual atau lewat Update Sekarang.

## [1.10.12] - 2026-12-29

- **[FIXED]** Tautan changelog kini ke https://netsight.xyz/changelog, bukan GitHub.

## [1.10.11] - 2026-12-29

- **[FIXED]** Rate limit halaman Sistem kini terpisah per endpoint (cek versi 30/menit, status 120/menit, update 10/menit) dan tidak lagi berbagi bucket dengan route lain. Pesan batas percobaan berbahasa Indonesia dan menyebut waktu coba lagi.

## [1.10.10] - 2026-12-29

- **[FIXED]** Versi default installer dan contoh env kini sinkron dengan rilis aplikasi.

## [1.10.9] - 2026-12-29

- **[FIXED]** Banner update tidak lagi error karena import route dan computed hilang.

## [1.10.8] - 2026-12-29

- **[FIXED]** Update manual kini menyinkronkan compose dan toolkit rilis, termasuk mount host updater, dari folder staging yang benar.
- **[FIXED]** Tombol Update Sekarang menampilkan alasan bila nonaktif. Admin asli pada instance demo bisa update, sandbox demo tetap ditolak.
- **[FIXED]** Doctor memeriksa mount host updater di container aplikasi.

## [1.10.7] - 2026-12-29

- **[FIXED]** Versi default installer dan contoh env kini sinkron dengan rilis aplikasi.

## [1.10.6] - 2026-12-29

- **[FIXED]** Layout desktop halaman Sistem kini sejajar sidebar dan header. Panel serta tombol update tidak lagi tertutup atau terpotong.

## [1.10.5] - 2026-12-29

- Trial 30 hari sejak aktivasi pertama, batas 5 router, banner sisa trial, dan offline grace maks 72 jam.

## [1.10.4] - 2026-12-29

- Halaman Sistem ringkas: versi, status, Check for Update, Update Sekarang.
- Host updater mendukung layout legacy VPS A dengan backup, healthcheck, dan rollback.
- Deploy VPS A memasang updater dan memperbaiki egress container untuk cek rilis.

## [1.10.3] - 2026-12-29

### Deploy VPS A
- **[FIXED]** Tag rilis kini otomatis deploy ke VPS A (netsight.vandiza.com). Sebelumnya job deploy hanya jalan manual sehingga instance tertinggal di versi lama tanpa menu Sistem.
- **[FIXED]** Deploy VPS A membuat backup database dan compose dulu, tidak lagi mereset akun demo, membuat ulang container app dan Caddy sesudah swap folder public, healthcheck, dan rollback otomatis bila gagal.

## [1.10.2] - 2026-12-29

### Host Updater Instalasi Baru
- **[FIXED]** Instalasi baru kini memasang systemd path host updater, dan tombol Update Sekarang hanya aktif bila host updater benar benar terpasang.

## [1.10.1] - 2026-12-29

### Installer Publik
- **[FIXED]** Prompt lisensi, mode, dan domain pada installer satu script kini membaca terminal dengan benar saat script dijalankan lewat pipe curl.
- **[ADDED]** Script publikasi rilis terverifikasi ke kanal publik install-netsight.vandiza.com.

## [1.10.0] - 2026-12-29

### Update dari Web
- **[ADDED]** Halaman Sistem admin dengan tombol Check for Update dan Update Sekarang, status progres, changelog, breaking changes, serta peringatan restart VPN dan setup ACS.
- **[ADDED]** Host updater terbatas lewat systemd path dan antrean file terstruktur. Container aplikasi tidak mendapat Docker socket atau akses root bebas; updater memvalidasi rilis tepercaya dan SHA256SUMS, lalu memakai backup, healthcheck, dan rollback `netsight-ctl`.
- **[FIXED]** Pemeriksaan update memakai Central bila menyediakan aset lengkap, lalu fallback GitHub Release stabil dengan verifikasi manifest terhadap SHA256SUMS.

## [1.9.8] - 2026-12-29

### Perbaikan Installer Paket Rilis
- **[FIXED]** `netsight-ctl` kini menemukan `compose.base.yml`, `env.defaults`, dan `mongo-init.js` pada layout repo, layout `install.sh`, dan aset rilis datar. Instalasi bersih dari paket rilis tidak lagi berhenti karena `mongo-init.js` tidak ditemukan.

## [1.9.7] - 2026-12-28

### Kesiapan Self-Hosted Client
- **[FIXED]** Public key lisensi resmi kini menjadi trust anchor di aplikasi, env default, install, update, dan restore. Instalasi bersih tidak lagi menolak lisensi valid karena `NETSIGHT_PUBLIC_KEY` kosong, dan env lama kosong disembuhkan saat update.
- **[ADDED]** Domain panel opsional dengan HTTPS otomatis Caddy melalui `--domain`, preflight arsitektur, RAM, port, dan interface VPN sebelum install.
- **[FIXED]** Bundle offline menyertakan PostgreSQL, Redis, MongoDB, dan Alpine; checksum bundle wajib dan `SHA256SUMS` mencakup toolkit operator.
- **[FIXED]** Backup gagal keras bila dump atau volume gagal. Restore memverifikasi checksum, membuat backup pengaman, menolak path arsip tidak aman, serta memulihkan PostgreSQL, MongoDB, config, secrets, dan volume.
- **[FIXED]** Update menyegarkan compose dan env defaults dari toolkit baru; rollback menukar versi dua arah dan wajib lulus healthcheck.

## [1.9.6] - 2026-12-21

### Perbaikan Bundle Offline
- **[FIXED]** Bundle offline v1.9.5 terbit hanya 13 byte karena image GenieACS hasil pull digest belum diberi tag lokal sebelum `docker save`, dan kegagalan pipeline tertutup zstd. Workflow kini memberi tag `drumsergio/genieacs:1.2.16.10`, memakai `pipefail`, dan menolak bundle di bawah 10 MiB. Isi produk sama dengan v1.9.5, GenieACS tetap 1.2.16.
- **[CHANGED]** Menyinkronkan `VERSION` dan default `APP_VERSION` ke `1.9.6`.

## [1.9.5] - 2026-12-21

### Upgrade Keamanan GenieACS
- **[SECURITY]** Menaikkan GenieACS dari 1.2.9 ke 1.2.16 lewat image `drumsergio/genieacs:1.2.16.10` yang dipin dengan digest. Versi ini memuat perbaikan keamanan GenieACS 1.2.15 untuk RCE kritis endpoint ping dan perbaikan regresi UI 1.2.16. NBI, file server, database, Redis, dan MongoDB tetap hanya di jaringan Docker internal, CWMP tetap satu satunya jalur ACS yang diteruskan ke ONT.
- **[FIXED]** `netsight-ctl update` kini menarik dan mengganti container GenieACS dari image manifest, memeriksa kesehatan CWMP dan NBI, serta mengembalikan GenieACS sebelumnya saat rollback atau update gagal. Bundle offline kini menyertakan image GenieACS.
- **[FIXED]** Port file server GenieACS yang diekspos internal dikoreksi dari 7548 ke 7567 sesuai image GenieACS.
- **[CHANGED]** Menyinkronkan `VERSION` dan default `APP_VERSION` ke `1.9.5`. Push `main` tidak lagi mendeploy otomatis ke stack demo lama manual, demo resmi diperbarui lewat `netsight-ctl`.

## [1.9.4] - 2026-12-20

### Perbaikan Rate Limit Demo di Belakang Proxy
- **[FIXED]** Caddy web kini mempercayai `X-Forwarded-For` dari reverse proxy privat (`trusted_proxies static private_ranges`), sehingga Laravel melihat IP pengunjung asli saat instance berada di belakang proxy TLS atau gateway. Sebelumnya semua pengunjung tercatat sebagai IP container web dan berbagi satu bucket limit klaim demo 5 kali per 24 jam serta limit percobaan login, sehingga demo bisa kena limit untuk semua orang. Klien publik langsung tetap tidak dipercaya, jadi header palsu dari internet diabaikan.
- **[CHANGED]** Menyinkronkan `VERSION` dan default `APP_VERSION` di `deploy/env.defaults` ke `1.9.4`.

## [1.9.3] - 2026-12-20

### Perbaikan Tampilan Mobile & Satu Pola Menu Ponsel
- **[FIXED]** Kartu Traffic Monitoring di dashboard tidak lagi terpotong di ponsel: padding kartu diperkecil, judul dan pilihan rentang waktu (Live sampai 30D) tersusun grid 4 kolom dengan target sentuh 44px, grid grafik memakai `minmax(min(350px, 100%), 1fr)` dan `min-width: 0` sehingga panel RX/TX, tooltip grafik, dan strip MAX/MIN/AVG/P95/VOLUME tetap utuh di dalam viewport pada lebar 360, 390, dan 430px tanpa gulir mendatar halaman.
- **[FIXED]** Menu ganda di ponsel dihilangkan: hamburger kiri atas disembunyikan pada lebar ponsel karena tab Menu pada navigasi bawah membuka drawer yang sama dengan seluruh rute penting (Dashboard, Network Topology, Edge Routers, VPN Tunnels, OLT Infrastructure, ACS Devices, Traffic Inspector, Staff & Roles, Audit & Security). Desktop tetap memakai sidebar. Label drawer kini rata kiri.
- **[FIXED]** Strip statistik ACS (7 kartu KPI) dan tombol aksi header ACS tersusun grid dua kolom di ponsel, tab OLT (Master OLT, Redaman ONU, OID Debugger) dan tab filter VPN tersusun grid tiga kolom, sehingga tidak ada teks terpotong atau strip geser mendatar yang menyembunyikan isi.
- **[CHANGED]** Menyinkronkan `VERSION` dan default `APP_VERSION` di `deploy/env.defaults` ke `1.9.3`. Rilis ini juga membawa optimasi UI/UX Android lintas halaman dan modal dari commit sebelumnya yang belum terbit.

## [1.9.2] - 2026-12-19

### Perbaikan Hasil Rehearsal VPS B (Mode `vps-vpn` & Bundle Offline)
- **[FIXED]** Menghapus `command: /bin/sh -c "genieacs-cwmp & genieacs-nbi & genieacs-fs & wait -n"` dari `deploy/compose.base.yml` dan `docker-compose.onpremise.yml` karena `drumsergio/genieacs:1.2.9` memakai `/bin/sh` (tidak mendukung `wait -n`) dan binary berada di `/opt/genieacs/dist/bin`; container kini berjalan stabil memakai `supervisord` bawaan image.
- **[FIXED]** Memperbaiki `Permission denied` pada `/run/secrets/*` untuk worker `www-data` (`php-fpm`, `horizon`, `scheduler`, termasuk error Redis `NOAUTH`) dengan menyalin secrets ke `/run/netsight-secrets` (`root:www-data`, `0440`) di dalam `docker/entrypoint-app.sh` tanpa melemahkan permission file secret di host (`0600 root:root`), serta menambahkan cek `is_readable()` di `bootstrap/app.php`.
- **[FIXED]** Memperbaiki `netsight-ctl` agar menormalkan referensi image menjadi *tag-only* (tanpa `@sha256:...`) saat memakai `--bundle` offline dan menambahkan `--pull never` saat `netsight-ctl update --bundle`, sehingga instalasi/update air-gapped tidak lagi mencoba menarik digest dari GHCR.
- **[FIXED]** Menambahkan tunggu readiness socket `/run/netsight-vpn/agent.sock` (hingga 30 detik) di `netsight-ctl install` dan `update --update-vpn` sebelum menjalankan `netsight:vpn-sync`.
- **[FIXED]** Menyamakan token `VPN_API_TOKEN` di `.env` dan `docker/secrets/vpn_api_token` saat fresh install agar tidak pernah berbeda.
- **[FIXED]** Mengatur `redirectGuestsTo` dan `shouldRenderJsonWhen` untuk rute `api/*` di `bootstrap/app.php` agar request API tanpa header `Accept: application/json` mengembalikan HTTP `401` JSON (bukan `500 Route [login] not defined`).
- **[CHANGED]** Menyinkronkan default `APP_VERSION` di `deploy/env.defaults` ke `1.9.2` dan menambah verifikasi smoke test CI untuk header/status `/api/system/version` (`401`) serta bebas warning PHP pada `/api/settings/license-check`.

## [1.9.1] - 2026-12-19

### Patch Paket Rilis On-Premise & Integrasi Publish Manifest
- **[FIXED]** Menyertakan `docker/mongo-init.js` ke dalam aset GitHub Release / operator toolkit dan memperbarui `install.sh` + `netsight-ctl install` agar memvalidasi keberadaan file tersebut sebelum `docker compose up -d` (mencegah Docker membuat direktori kosong `mongo-init.js` saat fresh install offline).
- **[FIXED]** Memastikan `rm -rf /mnt/public.new /mnt/public.old` di jalur fallback legacy `deploy.yml` berjalan di dalam container `--user root` (menghindari error `Permission denied` UID 82).
- **[ADDED]** Step opsional webhook `POST /api/v1/releases/publish` di CI (aktif otomatis bila GitHub Secret `CENTRAL_RELEASES_TOKEN` diisi).
- **[CHANGED]** Memperbarui 6 test lama ke namespace `Vandiza\NetsightCore\*` (`91/91` pass) dan menaikkan seluruh GitHub Actions ke runtime Node 24 native.

## [1.9.0] - 2026-12-19

### Immutable Release & Self-Hosted / On-Premise Update Engine
- **[ADDED]** Pipeline CI/CD *Build Once → Smoke Test & Hygiene Gate → Promote → Release Manifest* dengan 3 image immutable berversi (`netsight-app`, `netsight-web`, dan `netsight-vpn` berversi terpisah di `docker/vpn/VERSION`).
- **[ADDED]** CLI `netsight-ctl` (`install`, `check`, `update`, `rollback`, `backup`, `restore`, `update-geoip`, `status`, `doctor`), template modular `deploy/compose.base.yml`, `deploy/env.defaults`, `deploy/compose.override.example.yml`, dan `deploy/README.md`.
- **[ADDED]** Offline update bundle `.tar.zst` + `release-manifest.json` + `SHA256SUMS` terbit otomatis di GitHub Releases pada setiap tag SemVer.
- **[ADDED]** Endpoint read-only `GET /api/system/version` (khusus `ADMIN`, aman air-gapped) dan komponen notifikasi `UpdateBanner.vue`.
- **[ADDED]** File tunggal `VERSION` (sinkron ke config Laravel, Docker label, dan `TopBar.vue`), `deploy/VERSIONING.md`, serta test suite `LicenseHardeningTest`, `SystemUpdateCheckTest`, dan `deploy/tests/test_netsight_ctl.py`.
- **[CHANGED]** `install.sh` diubah menjadi thin bootstrapper (tanpa `docker compose --build`); standar infrastruktur baru: `postgres:17-alpine` (override `postgres:16-alpine` tetap didukung untuk VPS lama) dan `redis:7.4-alpine` (mengganti `redis:8.6-alpine` yang EOL).
- **[CHANGED]** Memensiunkan pipeline ganda `yakpro-po` dan `build-onpremise.bat`; menambahkan dukungan template tenant immutable `docker-compose.tenant-immutable.yml` dan *canary rollout* di VPS B.
- **[SECURITY]** Menambahkan `.dockerignore`, menghapus `ARG GITHUB_TOKEN` dari `Dockerfile`, menutup route `/debug-log`, menghapus `public/test_snmp.php`, menghentikan `chmod 666 .env` (menjadi `0640`), memperketat `POST /api/settings/license` (throttle, verifikasi RSA sebelum simpan atomik ke `storage/app/license.key`, auth `ADMIN` saat lisensi aktif), serta *fail-closed* `NETSIGHT_PUBLIC_KEY` di environment `production`.
- **[SECURITY]** Memindahkan seluruh pemanggilan `env()` langsung di luar `config/` ke `config/*.php` dan mengikat Redis `6379` / Grafana `3000` di `docker-compose.prod.yml` ke `127.0.0.1` / bridge privat.
- **[FIXED]** Memperbaiki volume persisten `storage_app` & `storage_logs`, menghapus `target: final` rusak dan *double Horizon* di `docker-compose.prod.yml`, menjadikan PHP-FPM tunable (`pm = dynamic`), memperbaiki bug cache TTL `LicenseGuardMiddleware`, dan mencegah `cache:clear` global saat update lisensi.
- **[FIXED]** Mengaktifkan Unix socket `supervisorctl` di `docker/supervisord.conf` agar healthcheck smoke test & `netsight-ctl` berjalan akurat.
- **[FIXED]** Menambahkan `--project-directory .` pada validasi template Compose bersarang di CI dan membersihkan file `__pycache__` dari repository.

## [1.8.0] - 2026-12-19

### Built-in Dual-Engine VPN Server & Penyempurnaan Alert ACS
- **[ADDED]** Container terisolasi `netsight-vpn` (WireGuard RouterOS v7+ & OpenVPN TCP RouterOS v6.43+), `VpnManagerService`, halaman UI `VpnManagementPage.vue`, command `netsight:vpn-sync`, profile `--profile vpn` pada Compose & installer, serta test `VpnManagerTest` & `VpnSubnetAndScriptTest`.
- **[ADDED]** Fitur *mark-as-read* pada alert ACS tanpa menandai selesai, badge/banner alert belum dibaca, filter view, dan endpoint deduplikasi alert usang.
- **[FIXED]** Memperbaiki posisi floating alert badge, tumpang-tindih pill `AKTIF`, bug UI & keselarasan ambang RX di seluruh modal ACS, serta menghapus mapping port UDP 3478 STUN GenieACS yang tidak terpakai.

## [1.7.0] - 2026-10-18 s.d. 2026-11-18

### ACS TR-069 Enterprise (Fase 0–5) & Akurasi Telemetry Inspect
- **[ADDED]** **Fase 0–1:** Engine sinkronisasi chunked + background scheduler, badge status sync, tombol sync manual, filter vendor dinamis, scope status, sorting multi-kolom, dan redesign tabel + stat card interaktif + ekspor CSV.
- **[ADDED]** **Fase 2:** Wi-Fi QR Code modal, terminal diagnostik live, grafik optik sparkline (`acs_device_metrics`), relasi perangkat, dan client inspect.
- **[ADDED]** **Fase 3:** Zero-touch provisioning profiles (`acs_profiles`), bulk operations floating bar, live batch progress modal, area auto-tagging, dan inbox ONT baru.
- **[ADDED]** **Fase 4:** Alert rules engine, notifikasi Telegram & WhatsApp, deteksi degradasi optik, analitik spektrum optik, dan tab korelasi lintas modul.
- **[ADDED]** **Fase 5:** RBAC gating ACS UI, modal konfirmasi Serial Number untuk factory reset/delete, enkripsi secret notifikasi, rate limit per aksi/perangkat, circuit breaker & abort batch, serta audit trail viewer & `AcsSecurityAndAuditTest`.
- **[ADDED]** Task tracker tab, dukungan TR-181, dan penanganan respons `202 Accepted` GenieACS.
- **[FIXED]** Penyempurnaan besar akurasi `Inspect` / `monitor-traffic`, guardrail API MikroTik, presisi counter SNMP, grafik/PDF, dan ownership RBAC (`6673f5c` / `2a13396`).
- **[FIXED]** Pembersihan pesan eksekusi ACS dan perbaikan bug penanganan backend TR-181 & alert.

## [1.6.0] - 2026-08-17 s.d. 2026-09-27

### Network Map (Leaflet) & Smart Sync
- **[ADDED]** Halaman `NetworkMapPage.vue` berbasis Leaflet dengan node & fiber line (`network_nodes`, `fiber_lines`), marker cluster, drawer detail node, filter dinamis, smart sync dengan debounce, pagination `per_page`, dan dukungan data demo schema.
- **[CHANGED]** Redesign halaman Login dengan animasi jaringan 3D; beralih ke OSM tiles dengan CSS invert untuk mode gelap tanpa ketergantungan API key pihak ketiga.
- **[PERF]** Mengurangi query N+1 dan mengoptimalkan ukuran payload GeoJSON pada API Network Map.
- **[FIXED]** Memperbaiki infinite loop Leaflet, fetch API drawer node, reset state, transparansi/z-index dropdown smart sync, pencarian case-insensitive PostgreSQL (`ILIKE`), kolom query OLT smart sync (`ip_address`, `vendor_code`), logika status live router `HEALTHY`, dan styling badge aktif.

## [1.5.0] - 2026-08-15 s.d. 2026-08-17

### Sistem Lisensi RSA, Arsitektur On-Premise & Migrasi GHCR
- **[ADDED]** Middleware `LicenseGuardMiddleware`, endpoint cek/update lisensi (`LicenseUpdateController`) dengan fallback persistent storage, serta arsitektur awal instalasi On-Premise.
- **[CHANGED]** Memigrasikan pipeline deployment VPS A/B dari SCP tarball ke GitHub Container Registry (GHCR).
- **[SECURITY]** Memperketat bypass skema tenant PostgreSQL (`DB_SCHEMA` via env) dan perlindungan file `.env*` / `docker/secrets` saat deploy.
- **[FIXED]** Memperbaiki permission `chmod`/copy folder `public` saat rolling update tenant, menghapus duplikasi route lisensi lama, menstabilkan cache lisensi 24 jam, memperbaiki batas RAM & supervisord GenieACS, serta memperbaiki isu `rsync` vanishing files.

## [1.4.0] - 2026-08-02 s.d. 2026-08-14

### Integrasi TR-069 GenieACS v1 & Isolasi Multi-Tenant
- **[ADDED]** Layanan inti `GenieAcsService`, halaman `AcsManagementPage.vue`, polling connected clients, remote konfigurasi Wi-Fi Dual-Band & lanjutan, konfigurasi PPPoE jarak jauh, diagnostik Ping & UploadDiagnostics, factory reset, delete device, kolom `Last Inform`, auto-setup provision on boot, dan mock data demo sandbox untuk ACS.
- **[ADDED]** Dukungan XPON ZICG GM220-S (MAC & RX Power), profil ZTE, serta isolasi multi-tenant ketat (`_tags`) di `GenieAcsService` dan pembatasan RBAC menu ACS.
- **[PERF]** Mengoptimalkan `SyncGenieAcsDevicesJob` dari `updateOrCreate` menjadi bulk upsert.
- **[FIXED]** Menyelesaikan 9+ bug GenieACS (anti-overload RMS, exception connection request, mapping TR-098/TR-181, `env()` → `config()` di `GenieAcsService`, pencegahan Fault 9008, double URL-encoding device ID, timeout NAT 15s, deteksi client WLAN vs LAN ZTE, migrasi `has_5g`, isolasi cache key per schema, pembersihan device usang, dan perbaikan mapping `MaxClients`/SVG Wi-Fi).

## [1.3.0] - 2026-07-30 s.d. 2026-08-02

### OLT & ONU SNMP Management
- **[ADDED]** Model & UI `OltManagementPage.vue`, `OltProfileManager` (HiOSO/C-Data v2 25355 OIDs, VSOL, HSan, ZTE, Huawei, plus profil V-SOL EPON Old Firmware & Fastlink GPON KingType), `OltSnmpService`, polling background dengan auto-matching, custom SNMP port, OID Debugger Tool, tombol Sync Redaman, riwayat sinyal ONU (`olt_onu_histories`), polling `sysUpTime`, dan `sysDescr`.
- **[FIXED]** Memaksa fallback SNMP v1 & heuristik anti-truncation untuk walk OLT besar (HiOSO/C-Data), menambah sleep antar walk agar OLT tidak overload, menaikkan timeout SNMP walk pada jalur VPN, memperbaiki parsing indeks `Board.PON.ONU`, formula daya optik `hioso_v2`, OID MAC `.11`, dan serialisasi accessor `uptime` OLT.

## [1.2.0] - 2026-07-28 s.d. 2026-07-31

### SNMP Live Traffic, Traffic History 30 Hari & Router Health Cards
- **[ADDED]** `SnmpTrafficService`, `SnmpHealthService`, dashboard trafik live SNMP, ekstensi PHP `snmp` di Docker, dropdown dinamis interface yang dipantau, penyimpanan histori & tren trafik 30 hari (ala Zabbix: metrik MIN/MAX/AVG/P95/Total Volume), Health Card Grid dengan CPU/RAM/Uptime/core CPU/board name, kapasitas bandwidth per router, helper skrip quick-setup SNMP 1-klik, tooltip interaktif form router, dan login demo 1-klik.
- **[FIXED]** Memperbaiki parsing string counter 64-bit agar tidak kehilangan presisi, fallback 32-bit / `NoSuchInstance`, fallback OID `host`/`ip_address` & voltage PSU, lonjakan/drop perhitungan akibat interval polling terlalu rapat, downsampling bucket 12H/24H/7D/30D, serta menampilkan status offline SNMP dengan rapi.

## [1.1.0] - 2026-07-22 s.d. 2026-07-27

### Aksi Remediasi Live, Interface Metal Rack & Redesign Dashboard
- **[ADDED]** Tombol **Kick Session** & **Ping-ONT** langsung di header Live Inspection, badge vendor modem (`MacVendorHelper`), inspektor log disconnect pelanggan, smart diagnostic engine 4-tier, logo SVG brand resmi di `TorchViewer.vue`, `RouterInterfaceViewer` bergaya *Metal Rack* (port RJ45/SFP + LED link + Live Monitor slide panel), revamp Dashboard split 70/30 (`RouterHealthTable`, `ActivityFeed`), dan pembaruan Design System (tema gelap/terang, aksesibilitas, toast global).
- **[FIXED]** Memperbaiki fallback kecepatan SFP+ 10Gbps, sync interface on-demand, atribusi aktor `staff_noc_id` di `ActivityFeed`, terjemahan aktivitas API ke Bahasa Indonesia, dimensi tombol `TorchHistoryTable`, penggantian emoji ke SVG outline, regex username PPPoE mendukung karakter `@`, dan perbaikan error stream demo `TorchStreamController`.

## [1.0.0] - 2026-07-14 s.d. 2026-07-17

### Rilis Fondasi: Auth, Torch Engine, Demo Sandbox & SaaS Multi-Tenant
- **[ADDED]** Autentikasi staf NOC dengan **TOTP 2FA**, **RBAC** (`ADMIN`, `TIER_2`, `TIER_1`), **Audit Trail**, manajemen Router & Staff, **Torch Live Diagnostics** (guardrail CPU, SSE stream, watchdog sesi yatim), layout cetak A4 PDF, `ProfilePage`, tombol salin manual TOTP key, serta tombol Test Connection router.
- **[ADDED]** Pemisahan arsitektur package privat **`vandiza/netsight-core`**, pool **Demo Sandbox** berbasis schema PostgreSQL (20 pool, throttle 5/hari), dukungan user **RADIUS** (Active Sessions & rate limit Simple Queues), serta fondasi deployment **SaaS Multi-Tenant** (VPS A & VPS B) + Docker Secrets (`bootstrap/app.php`) + volume persisten `geoip_data`.
- **[SECURITY]** Memblokir CRUD staf untuk akun demo, memaksa skema HTTPS di produksi, dan menyembunyikan port DB/Redis dari publik.
- **[FIXED]** Memperbaiki alur TOTP/demo schema pada login, SSE URL demo, `Class Not Found` `PppoeUserCache`, responsif mobile seluruh halaman utama, routing Laravel di `Caddyfile`, password Redis dari Docker secret, dan pipeline deploy GitHub Actions awal.
