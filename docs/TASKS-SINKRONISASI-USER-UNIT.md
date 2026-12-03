# Task Board — Opsi B: Shared User/Unit, PIC, Serah Terima, Refactor Controller

> **Status keseluruhan:** 🟨 IN PROGRESS — Opsi B dipilih, fondasi B1 dimulai.
> **Terakhir diperbarui:** 2026-12-03
> **Keputusan arsitektur:** ✅ **Opsi B — dual connection** (`db_asset` + `db_user` via koneksi `shared`).
> **Dokumen induk:** [PLAN-SINKRONISASI-USER-UNIT.md](PLAN-SINKRONISASI-USER-UNIT.md)
> **Desain teknis:** [DESIGN-OPSI-B.md](DESIGN-OPSI-B.md)
> **Baseline:** [baseline-2026-12-03.txt](baseline-2026-12-03.txt)
> **Template PIC:** [pic-mapping-template.csv](pic-mapping-template.csv)

---

## 0. Cara Update Task Board

1. Status task hanya memakai penanda:
   - `[ ]` = TODO
   - `[ ]` + `🟨 IN PROGRESS` = sedang dikerjakan
   - `[x]` + `✅ DONE` = selesai
   - `[ ]` + `⛔ BLOCKED` = menunggu keputusan/dependensi
2. Setiap task selesai wajib menulis bukti: path file, nama test, command, atau output.
3. Jangan menghapus task selesai; tambahkan catatan di **Update Log**.
4. Jika ruang lingkup berubah, tambah task baru; jangan menimpa task lama.
5. Perbarui **Dashboard Progres** setiap kali status berubah.
6. Jangan menjalankan migration/DDL baru sebelum backup dan review task terkait.

---

## 1. Dashboard Progres

| Phase | Total | ✅ Done | 🟨 In Progress | ⛔ Blocked | ⬜ Todo |
|---|---:|---:|---:|---:|---:|
| A — Analisa & dokumen | 6 | 5 | 1 | 0 | 0 |
| P0 — Persiapan & baseline | 7 | 5 | 0 | 0 | 2 |
| R1 — Fondasi refactor | 8 | 6 | 0 | 0 | 2 |
| S2 — Shared user/unit & auth | 10 | 5 | 0 | 5 | 0 |
| P3 — PIC linkage & mapping | 11 | 8 | 1 | 0 | 2 |
| H4 — Serah terima aset | 9 | 6 | 2 | 0 | 1 |
| R5 — Import & sisa controller | 8 | 0 | 0 | 0 | 8 |
| Q6 — QA, UAT, rollout | 8 | 0 | 0 | 1 | 7 |
| **TOTAL** | **67** | **35** | **4** | **6** | **22** |

**Status saat ini:** B1 inti + refactor R1 sebagian besar selesai. Lookup master dikonsolidasi, 6 master controller diringkas lewat `BaseMasterController`, I-01 diperbaiki, sequence handover direset (belum ada dokumen nyata). Menunggu review 93 PIC oleh user, UAT cetak, automated feature test, R1-05/07, R5, Q6. Cutover auth B2 ditunda.

---

## 2. Decision Log

| ID | Keputusan | Status | Keputusan/Resume | Dampak |
|---|---|---|---|---|
| **D1** | Opsi arsitektur database | ✅ **DECIDED 2026-12-03** | **Opsi B — dual connection.** `db_asset` tetap; `users`/`units` live dari `db_user` via koneksi `shared`. Tanpa FK lintas database; integritas via validasi + cleanup. | Menghindari migrasi 3.826 aset; PIC/handover memakai user shared |
| **D2** | Pemilik review 93 nilai PIC | ✅ **DECIDED 2026-12-03** | **User akan input sendiri lewat form review.** Siapkan import alias, UI review, dan aksi simpan. | P3-07/08/10 unblocked; tidak ada auto-map tanpa persetujuan user |
| **D3** | Role matrix aset | ✅ **DECIDED 2026-12-03** | **Pertahankan `admin` dan `user`.** Tidak menambah `asset_manager`/`viewer`; permission tetap per role. | S2-07/08 disederhanakan; B2 tetap menunggu D6 |
| **D4** | Scope handover MVP | ✅ **DECIDED 2026-12-03** | **Satu aset per dokumen + cetak HTML.** Lampiran opsional; riwayat per aset. | H4-04/05/07/08/09 unblocked |
| **D5** | PIC hanya berubah lewat handover? | ✅ **DECIDED 2026-12-03** | **Ya, edit PIC dikunci.** Form edit aset read-only; perubahan lewat handover. Koreksi data legacy lewat mapping PIC. | P3-09, H4-04/07 unblocked |
| **D6** | Jadwal staging/cutover B2/UAT | ✅ **DECIDED 2026-12-03** | **Lanjut B1 dulu; B2 ditunda.** Login tetap lokal sampai B1 selesai dan siap cutover. | S2-06/09/10, Q6-06 tetap ditunda |
| **D7** | Nama schema aset | ⚪ N/A | Hanya relevan untuk Opsi A | Tidak menghambat Opsi B |
| **D8** | Pembersihan master status/kondisi | ⛔ OPEN | Task terpisah setelah fitur utama | Filter legacy tetap pakai fallback |

**Aturan:** D1 sudah final. D2–D6 harus diselesaikan sebelum task terkait; task lain tetap bisa jalan.

---

## 3. Blocker

| ID | Blocker | Task terdampak | Rencana penyelesaian |
|---|---|---|---|
| B1 | ~~D2 belum ada pemilik review PIC~~ | ~~P3-07, P3-08, P3-10~~ | ✅ Teratasi: user akan input lewat form review |
| B2 | ~~D3 belum diputuskan~~ | ~~S2-07, S2-08, H4-06~~ | ✅ Teratasi: pertahankan role `admin`/`user` |
| B3 | ~~D4/D5 belum diputuskan~~ | ~~H4-04, H4-05, H4-07, H4-08, H4-09, P3-09~~ | ✅ Teratasi: satu aset + cetak HTML; PIC dikunci |
| B4 | D6: cutover B2 ditunda | S2-06, S2-09, S2-10, Q6-06 | ✅ Diputuskan: lanjut B1 dulu; B2 disiapkan setelah B1 |
| B5 | Admin shared belum siap untuk cutover | S2-06, S2-09, S2-10 | Pastikan admin `db_user` + password diketahui sebelum B2 |

---

## 4. Phase A — Analisa & Dokumen

- [x] **A-01** Inventarisasi struktur project, stack, route, dan database kedua aplikasi. — ✅ DONE (2026-12-03)
  - Bukti: Laravel 12/PHP 8.4/PostgreSQL; route list dan controller sudah dibaca.
- [x] **A-02** Analisa skema `users`, `units`, auth, dan RBAC di kedua aplikasi. — ✅ DONE (2026-12-03)
  - Bukti: `db_user.users` 331 (semua punya unit), `units` 55; `db_asset.users` 1; role hanya di `db_asset`.
- [x] **A-03** Analisa kualitas data PIC dan relasi aset legacy. — ✅ DONE (2026-12-03)
  - Bukti: 3.826 aset; 1.215 PIC; 2.611 tanpa PIC; 93 PIC unik; 20 kandidat kuat, 42 review, 29 belum cocok, 2 diabaikan.
- [x] **A-04** Analisa controller, service, request, response, dan duplication. — ✅ DONE (2026-12-03)
  - Bukti: `FixedAssetController` 311 baris, `ExcelImportController` 347 baris, `QRCodeController` 282 baris; lookup duplikat.
- [x] **A-05** Tulis plan, task board, desain Opsi B, template PIC, dan baseline. — ✅ DONE (2026-12-03)
  - Bukti: `docs/PLAN-SINKRONISASI-USER-UNIT.md`, `docs/DESIGN-OPSI-B.md`, `docs/TASKS-SINKRONISASI-USER-UNIT.md`, `docs/pic-mapping-template.csv`, `docs/baseline-2026-12-03.txt`.
- [ ] **A-06** Review plan/desain dengan stakeholder dan catat D2–D6. — 🟨 IN PROGRESS
  - Output: decision log final; plan disetujui untuk implementasi penuh.

---

## 5. Phase P0 — Persiapan & Baseline

- [x] **P0-01** Backup `db_asset`, `db_user`, dan storage. — ✅ DONE (2026-12-03)
  - Bukti: `C:\programming\backups\2026-12-03\db_asset.dump` (1.064.010 byte), `db_user.dump` (67.532 byte).
- [x] **P0-02** Catat baseline row count dan data penting. — ✅ DONE (2026-12-03)
  - Bukti: `docs/baseline-2026-12-03.txt`; 3.826 aset; 331 user; 55 unit; 93 PIC unik.
- [ ] **P0-03** Buat branch/tag `pre-opsi-b` di `assets_rs`. — ⬜ TODO
  - Kriteria: branch/tag bisa di-checkout; perubahan user yang ada tidak tertimpa.
- [x] **P0-04** Jalankan baseline test dan `route:list`; simpan output. — ✅ DONE (2026-12-03)
  - Bukti: `php artisan test` 15 lulus; `docs/route-list-2026-12-03.txt` (104 baris setelah route handover).
- [ ] **P0-05** Siapkan staging dan uji restore backup. — ⬜ TODO
  - Kriteria: login lama dan daftar aset berfungsi di staging.
- [x] **P0-06** Konfirmasi D2–D6 (reviewer PIC, role matrix, scope handover, jadwal). — ✅ DONE (2026-12-03)
  - Bukti: D2 user input via form; D3 admin/user; D4 satu aset + cetak HTML; D5 PIC dikunci; D6 lanjut B1 dulu.
- [x] **P0-07** Tulis decision record final di plan/task board. — ✅ DONE (2026-12-03)
  - Bukti: Decision Log D1–D6 diperbarui; blocker B1–B3 ditutup.

---

## 6. Phase R1 — Fondasi Refactor

- [x] **R1-01** Buat struktur `app/Http/Requests`, `app/Http/Responses`, dan base `WebResponse`. — ✅ DONE (2026-12-03)
  - Bukti: `app/Http/Responses/WebResponse.php`; folder Requests/Responses sudah dipakai; service tetap di `app/Services` mengikuti konvensi proyek.
- [x] **R1-02** Pindahkan `normalizeLookups()` ke `MasterLookupService`. — ✅ DONE (2026-12-03)
  - Bukti: `app/Services/MasterLookupService.php` dengan `resolveIds()`; dipakai `StoreFixedAssetRequest` dan `UpdateFixedAssetRequest`.
- [x] **R1-03** Refactor `FixedAssetController` menjadi request/service/response. — ✅ DONE (2026-12-03)
  - Bukti: `StoreFixedAssetRequest`, `UpdateFixedAssetRequest`, `FixedAssetService`, `FixedAssetResponse`; controller 150 baris → tipis; uji render + store/update tetap lulus.
- [x] **R1-04** Refactor `Masters\*Controller` memakai base controller bersama. — ✅ DONE (2026-12-03)
  - Bukti: `app/Http/Controllers/Masters/BaseMasterController.php`; 6 master controller (Location/Type/Brand/Status/Condition/Vendor) menjadi tipis; route dan signature binding tetap sama.
- [ ] **R1-05** Refactor `AuthController` menjadi `LoginRequest`, `AuthService`, `AuthResponse`; hapus register. — ⬜ TODO
- [x] **R1-06** Konsolidasi `MasterLookupController` dan `DinamicLookupController`. — ✅ DONE (2026-12-03)
  - Bukti: `MasterLookupController` dihapus; `DinamicLookupController` menangani search/store + slug status/kondisi; route `masters.lookup.*` tetap.
- [ ] **R1-07** Feature test baseline: login, index/create/update/delete aset, filter status/kondisi. — ⬜ TODO
- [x] **R1-08** Jalankan Pint dan pastikan route tidak berubah tanpa catatan. — ✅ DONE (2026-12-03)
  - Bukti: Pint lulus; `route:list` tetap 104 baris; seluruh 15 test lulus setelah refactor.

---

## 7. Phase S2 — Shared User/Unit & Auth

### B1 — Shared lookup (tidak memutus login)

- [x] **S2-01** Tambah koneksi `shared` ke `db_user` + env `SHARED_DB_*`. — ✅ DONE (2026-12-03)
  - Bukti: `config/database.php` koneksi `shared`; `SharedUser::count()` = 331; `SharedUnit::count()` = 55.
- [x] **S2-02** Buat model `SharedUser`/`SharedUnit` dan endpoint pencarian user. — ✅ DONE (2026-12-03)
  - Bukti: `app/Models/SharedUser.php`, `app/Models/SharedUnit.php`, `UserLookupController`, route `lookup/users`; uji `q=admin` mengembalikan Administrator + unit; limit 20.
- [x] **S2-03** Buat migration `user_roles` + model `UserRole`; mapping admin. — ✅ DONE (2026-12-03)
  - Bukti: migration `2026_12_03_000002_create_user_roles_table.php`, `app/Models/UserRole.php`, `UserRoleSeeder`; admin shared id 1 → role `admin`.
- [x] **S2-04** Buat custom rule `ExistsInSharedUsers` dan pakai untuk validasi PIC/handover. — ✅ DONE (2026-12-03)
  - Bukti: `app/Rules/ExistsInSharedUsers.php`; `FixedAsset::rules()` memakai rule ini; ID 1 lolos, ID 999999 ditolak.
- [x] **S2-05** Pisahkan `SESSION_COOKIE`, `CACHE_PREFIX`, dan konfigurasi session/cache. — ✅ DONE (sisi assets_rs, 2026-12-03)
  - Bukti: `.env`/`.env.example` `SESSION_COOKIE=assets_rs_session`, `CACHE_PREFIX=assets_rs`. Catatan: `sistem-user` masih memakai cookie default sehingga sudah berbeda; perubahan eksplisit di sisi sistem-user belum dilakukan.

### B2 — Cutover auth (ditunda sesuai D6)

- [ ] **S2-06** Ubah `App\Models\User` ke koneksi `shared`; accessor `name`, relasi `unit`, hapus `role_id`. — ⛔ BLOCKED (D6)
  - Kriteria: login memakai `nama_lengkap`/`username`/`email` shared; tidak ada query `users.role_id`.
- [ ] **S2-07** Implement `hasPermission()`/`hasRole()` via `user_roles` + cache per request, null-safe. — ⛔ BLOCKED (D6)
  - Kriteria: user tanpa role tidak error; role `admin`/`user` dibaca dari pivot.
- [ ] **S2-08** Ganti `UserController` menjadi `AssetUserController` (read-only + assign role). — ⛔ BLOCKED (D6)
  - Kriteria: tidak ada create/delete user; assign role menulis `user_roles`.
- [ ] **S2-09** Drop FK `import_batches_user_id_foreign`; `ImportBatch::user()` memakai shared user. — ⛔ BLOCKED (S2-06)
  - Kriteria: import batch baru bisa dibuat dengan user shared; data lama tetap terbaca.
- [ ] **S2-10** Hapus register/seeder user lokal; test login sample + rollback + command cleanup. — ⛔ BLOCKED (S2-06)
  - Kriteria: 10 sample user lintas unit bisa login; user tanpa role aman; rollback ke auth lokal terbukti.

---

## 8. Phase P3 — PIC Linkage & Mapping

- [x] **P3-01** Migration `fixed_assets.pic_user_id` bigint nullable + index (tanpa FK). — ✅ DONE (2026-12-03)
  - Bukti: migration `2026_12_03_000001_add_pic_user_id_to_fixed_assets_table.php`; kolom + index ada; 0 data berubah; 1.215 PIC teks tetap.
- [x] **P3-02** Tambah `FixedAsset::picUser()` ke `SharedUser`, accessor `pic_display`, scope filter. — ✅ DONE (2026-12-03)
  - Bukti: `FixedAsset::picUser()` dan `getPicDisplayAttribute()`; uji relasi ke user 1 = Administrator; `pic_user_id` masuk fillable/rules.
- [x] **P3-03** Buat `PicNameNormalizer` + unit test. — ✅ DONE (2026-12-03)
  - Bukti: `app/Services/PicNameNormalizer.php`; `tests/Unit/PicNameNormalizerTest.php` 13 kasus lulus (sapaan, gelar, slash, apostrophe, strip, kosong).
- [x] **P3-04** Buat migration `pic_aliases` + `PicMappingService`. — ✅ DONE (2026-12-03)
  - Bukti: migration `2026_12_03_000004_create_pic_aliases_table.php`, `app/Models/PicAlias.php`, `app/Services/PicMappingService.php`; `normalized_alias` sengaja non-unique untuk varian teks; uji save/apply/resolve/rollback lulus.
- [x] **P3-05** Buat komponen picker PIC + endpoint user lookup. — ✅ DONE (2026-12-03)
  - Bukti: `resources/views/components/form/user-picker.blade.php` + `UserLookupController`; komponen berhasil dirender (5.251 byte) dan memuat endpoint `/lookup/users`. Integrasi ke form aset tetap di P3-09.
- [x] **P3-06** Buat command `assets:map-pic --dry-run` dan `--apply`. — ✅ DONE (2026-12-03)
  - Bukti: `app/Console/Commands/MapPicCommand.php`; opsi `--dry-run`, `--apply`, `--suggest`; dry-run dengan 0 alias tidak mengubah data; apply hanya alias `mapped` (diuji di service).
- [x] **P3-07** Import 93 alias dan jalankan auto-suggest. — ✅ DONE (2026-12-03)
  - Bukti: `assets:import-pic-aliases` mengimpor 93 alias (0 invalid); 77 punya kandidat, 16 tanpa kandidat, 93 `pending`; tidak ada aset diubah.
- [ ] **P3-08** Review 42 PIC + verifikasi 20 kandidat kuat + 29 belum cocok. — 🟨 IN PROGRESS (user)
  - Bukti: menu **Mapping PIC** + form review siap; uji simpan status `mapped`/user 70 berhasil dan rollback bersih. Menunggu input user.
- [x] **P3-09** Update form create/edit/index/show/show-public + filter PIC. — ✅ DONE (2026-12-03)
  - Bukti: `fixed-assets/create` memakai `x-form.user-picker`; `edit` menampilkan PIC read-only + link serah terima; index/show/show-public memakai `pic_display` + unit; filter `pic_status=linked|unlinked` (uji: 1.215 belum terhubung, 0 terhubung).
- [ ] **P3-10** Backfill `pic_user_id` + laporan mapping. — ⬜ TODO
  - Kriteria: jumlah aset `pic_user_id` = aset dengan alias `mapped`; 0 ID invalid. Tombol/command sudah tersedia, dijalankan setelah review.
- [ ] **P3-11** Feature test filter PIC dan resolusi PIC saat import. — ⬜ TODO
  - Kriteria: PIC cocok terisi; tidak cocok warning; tidak gagal baris.

---

## 9. Phase H4 — Serah Terima Aset

- [x] **H4-01** Migration `asset_handovers` + sequence nomor dokumen + index (user/unit ID tanpa FK). — ✅ DONE (2026-12-03)
  - Bukti: migration `2026_12_03_000003_create_asset_handovers_table.php`; sequence `asset_handover_number_seq`; FK lokal `fixed_asset_id` restrict, master aset nullOnDelete; user/unit bigint tanpa FK.
- [x] **H4-02** Model `AssetHandover`, relasi, dan policy. — ✅ DONE (2026-12-03, policy menyusul di H4-04)
  - Bukti: `app/Models/AssetHandover.php` + relasi `FixedAsset::handovers()`; relasi `fromUser`/`toUser`/unit/master; soft delete.
- [x] **H4-03** `AssetHandoverService`: transaksi, lock aset, snapshot old/new, update PIC. — ✅ DONE (2026-12-03)
  - Bukti: `app/Services/AssetHandoverService.php`; uji rollback: dokumen `BAST/2026/0001`, snapshot `Ade` → `Mutu`, PIC aset berpindah, user invalid dan PIC sama ditolak, rollback mengembalikan 0 perubahan.
- [x] **H4-04** Request/Response/Controller/route handover. — ✅ DONE (2026-12-03)
  - Bukti: `app/Http/Requests/StoreAssetHandoverRequest.php`, `app/Http/Responses/AssetHandoverResponse.php`, `app/Http/Controllers/AssetHandoverController.php`, 6 route `handovers.*`; validasi PIC/tanggal/master/lampiran.
- [x] **H4-05** View index/create/show/print + section riwayat di show aset. — ✅ DONE (2026-12-03)
  - Bukti: `resources/views/handovers/{index,create,show,print}.blade.php`; show aset memuat riwayat 5 terakhir; print A4 memakai tanggal Indonesia (`locale('id')`); uji render semua view lulus.
- [x] **H4-06** Permission/menu handover memakai `manage_fixed_assets` (role admin/user). — ✅ DONE (2026-12-03)
  - Bukti: seluruh route handover berada dalam group `permission:manage_fixed_assets`; menu **Mapping PIC** memakai `menu_fixed_assets`; tidak ada role/permission baru.
- [ ] **H4-07** Feature test handover normal, tanpa PIC, PIC sama, rollback, unauthorized. — 🟨 IN PROGRESS
  - Bukti manual: skrip integrasi `check_handover_ui.php` menguji render, store + lampiran, snapshot, PIC lock, dan rollback (0 sisa). Automated feature test tertunda karena test suite memakai SQLite sementara migration/sequence memakai PostgreSQL.
- [ ] **H4-08** UAT cetak berita acara + validasi old/new. — ⬜ TODO
  - Kriteria: hasil cetak diterima user; snapshot benar.
- [ ] **H4-09** Dokumentasi alur serah terima, format nomor, retensi. — 🟨 IN PROGRESS
  - Bukti: `docs/SERAH-TERIMA-ASET.md` (draft) memuat alur, format `BAST/YYYY/NNNN`, lampiran, dan usulan retensi 5 tahun; menunggu persetujuan manajemen.

---

## 10. Phase R5 — Import & Sisa Controller

- [ ] **R5-01** Refactor `ExcelImportController` menjadi `ImportService`, `ImportLogService`, request/response. — ⬜ TODO
- [ ] **R5-02** Pindahkan ownership check `ImportBatch` ke `ImportBatchPolicy`. — ⬜ TODO
- [ ] **R5-03** Resolve PIC di `DataFilterService`/`ImportService` memakai `PicMappingService`. — ⬜ TODO
- [ ] **R5-04** Refactor `RoleController` dan `PermissionController`. — ⬜ TODO
- [ ] **R5-05** Refactor `QRCodeController` menjadi `QrCodeService`/request/response. — ⬜ TODO
- [ ] **R5-06** Rapikan `DashboardController` + copy "Perpustakaan" → "Aset RS". — ⬜ TODO
- [ ] **R5-07** Pindahkan `getAvailableFields()` ke service/config; update seeder permission/menu. — ⬜ TODO
- [ ] **R5-08** Jalankan Pint, test suite, dan cek N+1 sidebar/index. — ⬜ TODO

---

## 11. Phase Q6 — QA, UAT, Rollout

- [ ] **Q6-01** Full test suite dan perbaiki regresi. — ⬜ TODO
- [ ] **Q6-02** Rekonsiliasi data: users, units, assets, PIC mapping, handover. — ⬜ TODO
- [ ] **Q6-03** UAT role: admin, asset_manager, viewer, user tanpa role. — ⬜ TODO
- [ ] **Q6-04** UAT handover, cetak, dan import file contoh. — ⬜ TODO
- [ ] **Q6-05** Performance check index PIC/handover, filter aset, sidebar permission. — ⬜ TODO
- [ ] **Q6-06** Deploy + monitoring 1×24 jam. — ⛔ BLOCKED (D6)
- [ ] **Q6-07** Verifikasi rollback di staging. — ⬜ TODO
- [ ] **Q6-08** Update plan/task board + laporan go-live. — ⬜ TODO

---

## 12. Update Log

| Tanggal | Update | Oleh |
|---|---|---|
| 2026-12-03 | Analisa selesai. Plan, task board, template PIC, dan baseline dibuat. | Agent |
| 2026-12-03 | **D1 diputuskan: Opsi B — dual connection.** Desain teknis `DESIGN-OPSI-B.md` dibuat; plan diperbarui. | Agent |
| 2026-12-03 | Backup `db_asset` + `db_user` selesai; baseline row count dicatat. Belum ada perubahan kode/DDL. | Agent |
| 2026-12-03 | Koneksi `shared` + `SharedUser`/`SharedUnit` tervalidasi (331 user, 55 unit). | Agent |
| 2026-12-03 | Migration `pic_user_id` + relasi/accessor `FixedAsset` selesai; 0 data diubah. | Agent |
| 2026-12-03 | Migration `user_roles` + `UserRole` + mapping admin shared (id 1) ke role `admin`. | Agent |
| 2026-12-03 | Custom rule `ExistsInSharedUsers`, endpoint `/lookup/users`, dan komponen `form.user-picker` selesai. | Agent |
| 2026-12-03 | Migration `asset_handovers`, model, dan `AssetHandoverService` selesai; diuji dengan rollback. | Agent |
| 2026-12-03 | `PicNameNormalizer` + 13 unit test, migration `pic_aliases`, `PicMappingService`, dan command `assets:map-pic` selesai. Belum ada alias/aset yang diubah. | Agent |
| 2026-12-03 | Baseline test diperbaiki (route `/` memang redirect ke `/login`); seluruh test lulus. `route:list` disimpan di `docs/route-list-2026-12-03.txt`. | Agent |
| 2026-12-03 | UI handover (index/create/show/print), request/response/controller/route selesai; uji render + store + lampiran + rollback lulus. | Agent |
| 2026-12-03 | Form aset: create memakai picker PIC, edit PIC dikunci, index/show/show-public memakai `pic_display` + unit, filter status PIC ditambahkan. | Agent |
| 2026-12-03 | Print berita acara memakai tanggal Indonesia (`locale('id')`); dokumen operasional `docs/SERAH-TERIMA-ASET.md` dibuat (draft). | Agent |
| 2026-12-03 | `route:list` diperbarui menjadi 104 baris; seluruh 15 test tetap lulus. | Agent |
| 2026-12-03 | R1-01..03: `WebResponse`, `MasterLookupService`, `FixedAssetService`, `Store/UpdateFixedAssetRequest`, `FixedAssetResponse`; `FixedAssetController` menjadi tipis. | Agent |
| 2026-12-03 | Verifikasi refactor: render index/create/show/edit/public, store/update aset, validasi unique update, PIC tetap terkunci; semua lulus dan data uji rollback bersih. | Agent |
| 2026-12-03 | R1-04/R1-06: `BaseMasterController` untuk 6 master CRUD; `MasterLookupController` dihapus, `DinamicLookupController` dikonsolidasi dengan dukungan slug. I-01 diperbaiki. | Agent |
| 2026-12-03 | Sequence `asset_handover_number_seq` direset ke 1 (belum ada handover nyata; semua uji rollback). | Agent |

---

## 12a. Issue Ditemukan Saat Implementasi

| ID | Issue | Dampak | Status |
|---|---|---|---|
| I-01 | `resources/views/masters/locations/edit.blade.php` memakai `<x-form:input>` yang tidak ada. | `php artisan view:cache` gagal; halaman edit lokasi berpotensi error. | ✅ FIXED (2026-12-03) — diganti input HTML biasa. |
| I-02 | `sistem-user` belum set `SESSION_COOKIE` eksplisit; saat ini mengandalkan cookie default. | Bila `APP_NAME`/konfigurasi berubah, cookie bisa bentrok dengan `assets_rs`. | ⬜ TODO saat B2. |
| I-03 | Test suite memakai SQLite in-memory, sedangkan migration/sequence memakai PostgreSQL. | Automated feature test handover belum bisa langsung dibuat. | ⬜ TODO — buat test suite integrasi PostgreSQL atau portability test. |
| I-04 | Role `user` baru punya 2 permission (dashboard); belum punya akses aset/handover. | Setelah B2, user non-admin tidak bisa membuka aset/handover. | ⬜ TODO sebelum B2 — tetapkan permission role `user`. |

---

## 13. Bukti & Artefak

- Plan: `docs/PLAN-SINKRONISASI-USER-UNIT.md`
- Desain Opsi B: `docs/DESIGN-OPSI-B.md`
- Task board: `docs/TASKS-SINKRONISASI-USER-UNIT.md`
- Template PIC: `docs/pic-mapping-template.csv`
- Panduan serah terima: `docs/SERAH-TERIMA-ASET.md`
- Baseline: `docs/baseline-2026-12-03.txt`
- Backup: `C:\programming\backups\2026-12-03\db_asset.dump`, `db_user.dump`
- Draft SQL Opsi A (tidak dipakai untuk B): `docs/sql-proposal.sql`

---

## 14. Next Action

1. **User** menyelesaikan review 93 alias PIC lewat menu **Mapping PIC**.
2. Setelah review selesai: jalankan `php artisan assets:map-pic --dry-run`, lalu `--apply`; simpan laporan (P3-10).
3. **UAT handover**: buat satu serah terima nyata, cetak berita acara, validasi PIC lama/baru dan unit (H4-08).
4. Tambah automated feature test handover dengan test suite PostgreSQL (H4-07, I-03).
5. Lanjut **R1** — refactor `FixedAssetController` ke request/response/service, sekaligus perbaiki I-01 (`x-form:input`).
6. Lanjut **R5** — import & controller sisa; **Q6** — QA/rollout.
7. Sebelum B2: tetapkan permission role `user` (I-04), pastikan admin shared punya password, drop FK `import_batches_user_id_foreign`, staging + rollback.
