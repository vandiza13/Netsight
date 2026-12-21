# Aturan Baku Versioning & Tag Rilis NETSIGHT

NETSIGHT mengikuti standar **Semantic Versioning (`vMAJOR.MINOR.PATCH`)** mulai dari baseline retrospektif **`v1.9.0`** (mencakup seluruh perkembangan sejak `v1.0.0` pada 14 Juli 2026 — lihat `CHANGELOG.md`).

---

## 1. Arti Tiga Angka Versi

| Posisi | Nama | Kapan Dinaikkan | Contoh | Prefix Commit |
| :--- | :--- | :--- | :--- | :--- |
| **`X.0.0`** | **MAJOR** | Perubahan arsitektur besar atau *breaking change* yang tidak kompatibel mundur (hapus kolom/API lama, wajib migrasi manual). | `v1.9.0 → v2.0.0` | `feat!:`, `BREAKING CHANGE:` |
| **`1.X.0`** | **MINOR** | Penambahan **fitur baru** yang kompatibel mundur (menu/tab/endpoint/modul baru, migrasi DB *additive*). Saat naik, `PATCH` reset ke `0`. | `v1.9.2 → v1.10.0` | `feat:` |
| **`1.9.X`** | **PATCH** | Perbaikan bug (*patching*), security patch, optimasi performa, atau penambahan/penyempurnaan kecil pada fitur yang sudah ada. | `v1.9.0 → v1.9.1` | `fix:`, `perf:`, `style:`, `refactor:` |
| *(tanpa naik)* | Internal | Perubahan internal (dokumentasi, test, tweak CI, komentar). Ikut terbawa di tag rilis berikutnya. | — | `chore:`, `docs:`, `ci:`, `test:` |

---

## 2. Pemisahan Versi `netsight-app` vs `netsight-vpn`

- **Aplikasi (`app` + `web`):** diatur lewat file root `VERSION` (saat ini **`1.9.0`**).
- **Container VPN (`netsight-vpn`):** diatur terpisah lewat `docker/vpn/VERSION` (saat ini **`1.0.0`**).
  - Jangan menaikkan `docker/vpn/VERSION` kecuali ada perubahan di dalam `docker/vpn/**`.
  - Efeknya: rilis rutin `v1.9.1`, `v1.10.0`, dst. **tidak pernah** me-rebuild atau me-restart tunnel WireGuard/OpenVPN klien.

---

## 3. Aturan Sinkronisasi 2 Repository

NETSIGHT terdiri dari dua repository yang saling berpasangan:
- `vandiza13/Netsight-core` (`packages/vandiza/netsight-core`)
- `vandiza13/Netsight` (root app + frontend + deploy)

**Wajib:** setiap tag rilis resmi harus **kembar** (`vX.Y.Z` sama persis) di kedua repo, dengan urutan rilis:

1. Perbarui `VERSION` dan tambah entri baru di `CHANGELOG.md` (selalu catat `[ADDED]`, `[FIXED]`, `[SECURITY]`, `[PERF]`, `[CHANGED]`).
2. Commit & push **`vandiza13/Netsight-core`** terlebih dahulu, lalu buat & push tag `vX.Y.Z`.
3. Commit & push **`vandiza13/Netsight`**, lalu buat & push tag `vX.Y.Z`.
4. Pantau GitHub Actions hingga `Build Immutable Images`, `Smoke Test & Hygiene Gate`, dan `Promote Tags & Generate Release Manifest` hijau.
5. Uji deploy canary ke **VPS B** (mis. `canary_tenant=sultannet`) sebelum rollout ke seluruh tenant dan klien On-Premise.

---

## 4. Aturan Channel & Tag

- **Push ke `main` (belum di-tag):** build, smoke test, dan promosi channel **`beta`**, tanpa deploy otomatis ke stack manual lama. Demo resmi `demo.netsight.xyz` di ex-server-01 diperbarui lewat `netsight-ctl update` dengan manifest dan bundle rilis.
- **Tag `vX.Y.Z-rc.N` (opsional):** pre-release untuk pengujian besar sebelum rilis stabil.
- **Tag `vX.Y.Z`:** otomatis lolos smoke test → promosi ke **`stable`**, `:X.Y.Z`, dan `:latest` → membuat `netsight-bundle-X.Y.Z.tar.zst`, `release-manifest.json`, `SHA256SUMS`, serta operator toolkit di GitHub Releases.

---

## 5. Aturan `min_from_version` & Disiplin Tag

- Pertahankan `min_from_version` selama migrasi database masih *expand-and-contract* (klien di versi lebih lama dapat loncat aman langsung ke versi terbaru).
- Naikkan `min_from_version` **hanya** jika rilis menghapus kolom/struktur lama yang membutuhkan versi perantara.
- **Dilarang menghapus atau memindahkan tag yang sudah dirilis ke klien.** Jika ditemukan bug pada rilis yang sudah tersebar, terbitkan patch baru (contoh: `v1.9.1`).
