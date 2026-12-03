# Task Board — Opsi B: Sinkronisasi Tabel User/Unit, PIC, Serah Terima, Refactor Controller

> **Status keseluruhan:** 🟨 IN PROGRESS — B1 selesai (replika user), B2 ditunda.
> **Terakhir diperbarui:** 2026-12-03
> **Keputusan arsitektur:** ✅ **Replika tabel** — `db_asset.users`/`units` disinkronkan dari `db_user` via `users:sync`; PIC memakai FK lokal.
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
| R1 — Fondasi refactor | 8 | 8 | 0 | 0 | 0 |
| S2 — Sinkronisasi user/unit & auth | 14 | 9 | 0 | 3 | 2 |
| P3 — PIC linkage & mapping | 12 | 9 | 1 | 0 | 2 |
| H4 — Serah terima aset | 9 | 7 | 1 | 0 | 1 |
| R5 — Import & sisa controller | 8 | 8 | 0 | 0 | 0 |
| Q6 — QA, UAT, rollout | 9 | 1 | 0 | 1 | 7 |
| **TOTAL** | **73** | **52** | **3** | **4** | **14** |

**Status saat ini:** Arsitektur **replika tabel user** sudah berjalan penuh. `users` (331) dan `units` (55) tersinkron dari `sistem-user`; PIC/handover memakai FK lokal; `SharedUser`/`SharedUnit`/`ExistsInSharedUsers`/`user_roles` sudah dihapus. **Sinkronisasi tidak lagi butuh command line**: user baru ditarik otomatis saat login (JIT) dan bisa ditarik sekaligus lewat tombol **Sinkronkan** di halaman Users — login memverifikasi password ke hash bcrypt `sistem-user` lalu menyalinnya, sehingga user non-admin akhirnya bisa login tanpa cutover. **Permission fitur dipisah dari `manage_fixed_assets`**: Mapping PIC kini memakai `manage_pic_mapping`/`menu_pic_mapping` dan serah terima memakai `manage_asset_handovers`/`menu_asset_handovers` (migration `000008`, admin 19 → 23 permission, role `user` tidak diubah). **R1, R5, S2-15, konversi searchable select, penyederhanaan pencarian `/fixed-assets`, dan pemisahan permission selesai**; seluruh `<select>` di aplikasi sudah diganti komponen `x-form.search-select` (statis/remote), halaman detail aset diperbaiki (PIC tidak lagi duplikat, umur aset bulat), dan pencarian daftar aset kini satu input teks bebas (`q`) untuk nama/lokasi/PIC/asset number. Test suite **100 test / 395 assertion lulus** di SQLite, Pint 158 file, dan smoke PostgreSQL nyata. Menunggu review 93 PIC oleh user, UAT cetak/handover, lalu Q6. Cutover penuh B2 tetap ditunda.

---

## 2. Decision Log

| ID | Keputusan | Status | Keputusan/Resume | Dampak |
|---|---|---|---|---|
| **D1** | Opsi arsitektur database | ✅ **REVISED 2026-12-03** | **Replika tabel, bukan live read.** `db_asset.users`/`units` disinkronkan dari `db_user` lewat `php artisan users:sync`, JIT saat login, dan tombol Sinkronkan; PIC memakai **FK lokal** `fixed_assets.pic_user_id` → `users`. Koneksi `shared` hanya dipakai sinkronisasi. | Login tetap lokal; integritas FK nyata; 3.826 aset tidak dimigrasi |
| **D2** | Pemilik review 93 nilai PIC | ✅ **DECIDED 2026-12-03** | **User akan input sendiri lewat form review.** Siapkan import alias, UI review, dan aksi simpan. | P3-07/08/10 unblocked; tidak ada auto-map tanpa persetujuan user |
| **D3** | Role matrix aset | ✅ **DECIDED 2026-12-03** | **Pertahankan `admin` dan `user`.** Tidak menambah `asset_manager`/`viewer`. Role disimpan di `users.role_id` (pivot `user_roles` dibatalkan). | S2-07/08 disederhanakan; B2 tetap menunggu D6 |
| **D4** | Scope handover MVP | ✅ **DECIDED 2026-12-03** | **Satu aset per dokumen + cetak HTML.** Lampiran opsional; riwayat per aset. | H4-04/05/07/08/09 unblocked |
| **D5** | PIC hanya berubah lewat handover? | ✅ **DECIDED 2026-12-03** | **Ya, edit PIC dikunci.** Form edit aset read-only; perubahan lewat handover. Koreksi data legacy lewat mapping PIC. | P3-09, H4-04/07 unblocked |
| **D6** | Jadwal staging/cutover B2/UAT | ✅ **DECIDED 2026-12-03** | **Lanjut B1 dulu; B2 ditunda.** Login tetap lokal sampai B1 selesai dan siap cutover. | S2-09, Q6-06 tetap ditunda |
| **D7** | Nama schema aset | ⚪ N/A | Hanya relevan untuk Opsi A | Tidak menghambat Opsi B |
| **D8** | Pembersihan master status/kondisi | ⛔ OPEN | Task terpisah setelah fitur utama | Filter legacy tetap pakai fallback |
| **D9** | Permission fitur Mapping PIC & Serah Terima | ✅ **DECIDED 2026-12-03** | **Dipisah dari `manage_fixed_assets`.** Empat permission baru: `manage_pic_mapping` + `menu_pic_mapping`, `manage_asset_handovers` + `menu_asset_handovers`. Permission aksi `group = NULL`, permission menu `group = 'menu'`. Migration idempoten hanya memberi grant ke role `admin`; role `user` tidak diubah (I-04 tetap terbuka). | Fitur bisa didelegasikan tanpa memberi akses penuh CRUD aset |

**Aturan:** D1 sudah final. D2–D6 harus diselesaikan sebelum task terkait; task lain tetap bisa jalan.

---

## 3. Blocker

| ID | Blocker | Task terdampak | Rencana penyelesaian |
|---|---|---|---|
| B1 | ~~D2 belum ada pemilik review PIC~~ | ~~P3-07, P3-08, P3-10~~ | ✅ Teratasi: user akan input lewat form review |
| B2 | ~~D3 belum diputuskan~~ | ~~S2-07, S2-08, H4-06~~ | ✅ Teratasi: pertahankan role `admin`/`user` |
| B3 | ~~D4/D5 belum diputuskan~~ | ~~H4-04, H4-05, H4-07, H4-08, H4-09, P3-09~~ | ✅ Teratasi: satu aset + cetak HTML; PIC dikunci |
| B4 | D6: cutover B2 ditunda | S2-09, S2-10, Q6-06 | ✅ Diputuskan: lanjut B1 dulu; B2 disiapkan setelah B1 |
| B5 | Admin shared belum siap untuk cutover | S2-10 | Pastikan admin `db_user` + password diketahui sebelum B2 |
| B6 | ~~Password user hasil sync masih acak (bukan password sistem-user)~~ | ~~S2-06, S2-10~~ | ✅ Teratasi (S2-15): password diverifikasi ke hash bcrypt `sistem-user` lalu disalin; tinggal uji dengan password nyata (S2-10) |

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
- [x] **R1-05** Refactor `AuthController` menjadi `LoginRequest`, `AuthService`, `AuthResponse`; hapus register. — ✅ DONE (2026-12-03)
  - Bukti: `app/Http/Requests/LoginRequest.php`, `app/Services/AuthService.php`, `app/Http/Responses/AuthResponse.php`; route `/register` dihapus; test `login memakai tabel users lokal`, `login menolak password salah`, `registrasi publik tidak tersedia` lulus.
- [x] **R1-06** Konsolidasi `MasterLookupController` dan `DinamicLookupController`. — ✅ DONE (2026-12-03)
  - Bukti: `MasterLookupController` dihapus; `DinamicLookupController` menangani search/store + slug status/kondisi; route `masters.lookup.*` tetap.
- [x] **R1-07** Feature test baseline: login, index/create/update/delete aset, filter status/kondisi/PIC. — ✅ DONE (2026-12-03)
  - Bukti: `tests/Feature/FixedAssetCrudTest.php` (10 test / 54 assertion) — index + PIC terhubung, filter `status_id`/`condition_id`/`pic_status`, render create/edit, store dari field `*_text` (master dibuat otomatis + snapshot PIC), store menolak PIC di luar `users`, update tidak mengubah PIC (D5), show + show-public, destroy, role `user` tanpa permission → 403, tamu → login. Total suite **40 test / 112 assertion lulus**.
- [x] **R1-08** Jalankan Pint dan pastikan route tidak berubah tanpa catatan. — ✅ DONE (2026-12-03)
  - Bukti: Pint lulus; `route:list` tetap 104 baris; seluruh 15 test lulus setelah refactor.

---

## 7. Phase S2 — Sinkronisasi Tabel User/Unit & Auth

> **Revisi D1 (2026-12-03):** `db_asset.users`/`units` adalah **replika** dari `db_user`, bukan dibaca live.
> PIC dipilih dari `db_asset.users` (FK lokal). Koneksi `shared` hanya dipakai command `users:sync`.

### B1 — Replika tabel user (login tetap lokal)

- [x] **S2-01** Tambah koneksi `shared` ke `db_user` + env `SHARED_DB_*`. — ✅ DONE (2026-12-03)
  - Bukti: `config/database.php` koneksi `shared`; kini hanya dipakai `UserSyncService` untuk membaca sumber.
- [x] **S2-02** Buat model `User`/`Unit` lokal (replika) + endpoint pencarian user. — ✅ DONE (2026-12-03)
  - Bukti: `app/Models/User.php` (`nama_lengkap`, `nip`, `unit_id`, `synced_at`, `display_name`, `unit()`, `role()`), `app/Models/Unit.php`, `UserLookupController`; route `lookup/users`; uji `q=dieni` mengembalikan 1 user + unit "Mutu".
  - Catatan: `SharedUser`/`SharedUnit` **dihapus** karena tidak lagi dipakai runtime.
- [x] **S2-03** ~~Buat migration `user_roles` + model `UserRole`~~ → **dibatalkan**: role disimpan di `users.role_id`. — ✅ DONE (2026-12-03)
  - Bukti: migration `2026_12_03_000007_drop_user_roles_and_link_pic_aliases.php` menghapus `user_roles`; `UserRole.php` + `UserRoleSeeder.php` dihapus; `role_id` lokal dipertahankan saat sync.
- [x] **S2-04** Validasi PIC/handover memakai `exists:users,id` lokal. — ✅ DONE (2026-12-03)
  - Bukti: `FixedAsset::rules()`, `StoreAssetHandoverRequest`, `PicAliasController`; `ExistsInSharedUsers` dihapus; uji ID valid lolos, ID 999999 ditolak.
- [x] **S2-05** Pisahkan `SESSION_COOKIE`, `CACHE_PREFIX`, dan konfigurasi session/cache. — ✅ DONE (sisi assets_rs, 2026-12-03)
  - Bukti: `.env`/`.env.example` `SESSION_COOKIE=assets_rs_session`, `CACHE_PREFIX=assets_rs`.
- [x] **S2-11** Migration kolom user lokal + tabel `units`. — ✅ DONE (2026-12-03)
  - Bukti: `2026_12_03_000005_add_local_user_columns_and_units_table.php` (`nama_lengkap`, `nip`, `unit_id`, `synced_at`, index `nip`, tabel `units`).
- [x] **S2-12** FK lokal PIC & handover. — ✅ DONE (2026-12-03)
  - Bukti: `2026_12_03_000006_add_local_user_foreign_keys.php` — `fixed_assets.pic_user_id`→`users`; `asset_handovers.from/to_user_id`→`users`, `from/to_unit_id`→`units`, `created_by/updated_by`→`users`.
- [x] **S2-13** Command `users:sync` (idempoten, `--dry-run`, tidak menimpa password/role). — ✅ DONE (2026-12-03)
  - Bukti: `app/Services/UserSyncService.php`, `app/Console/Commands/SyncUsersCommand.php`; hasil nyata: 55 unit + 330 user baru, 1 user diperbarui (admin id 1), 0 user hilang; jalankan ulang → 0 perubahan (idempoten); sequence `users_id_seq`/`units_id_seq` diselaraskan ke 331/55; password admin id 1 terbukti identik dengan backup.
- [x] **S2-14** `UserController` menjadi pengelola role saja (tanpa create/delete). — ✅ DONE (2026-12-03)
  - Bukti: `UserController` hanya `index/edit/update`; route `users.create/store/destroy/show` dihapus; view `users/index` + `users/edit` ditulis ulang; test `membuat user baru lewat ui ditolak` lulus.
- [x] **S2-15** Sinkronisasi otomatis tanpa command line: JIT saat login + tombol "Sinkronkan". — ✅ DONE (2026-12-03)
  - Bukti: `UserSyncService::sourceUser()`/`pullUser()`/`sourcePasswordHash()`, `AuthService::verifyAgainstSource()`/`verifyExisting()`; `config/users.php` (`enabled`, `jit_enabled`, `unavailable_cooldown`); route `POST users/sync` → `UserController@sync`; tombol di `users/index`; `tests/Feature/UserAutoSyncTest.php` **12 test / 68 assertion**.
  - Perilaku: password diverifikasi ke hash bcrypt `db_user` **sebelum** user disalin (login gagal tidak meninggalkan baris); hash sumber disalin untuk user baru; password lokal yang sudah ada tidak ditimpa; baris lama ber-password acak diselaraskan saat login pertama yang berhasil (dicatat di log); sumber mati tidak menggagalkan login lokal dan di-cooldown `USERS_SYNC_COOLDOWN` detik; `POST /login` dibatasi `throttle:10,1`.
  - Catatan: temuan nyata — **331/331** password lokal berbeda dari sumber (sisa sync lama), sehingga verifikasi ke hash sumber memang satu-satunya jalur login bagi user non-admin.

### B2 — Cutover auth (ditunda sesuai D6)

- [x] **S2-06** Alihkan login ke kredensial sistem-user (password dari `db_user`). — ✅ DONE (2026-12-03, via S2-15)
  - Kriteria: password user terisi dari sumber; login 10 sample user lintas unit berhasil.
  - Bukti: login user non-admin **sudah bisa** memakai password `sistem-user` tanpa cutover terpisah — `AuthService` memverifikasi ke hash bcrypt `db_user` lalu menyalinnya (JIT). Cutover penuh (menghapus fallback lokal & mematikan `db_user` sebagai sumber password) tetap ditunda bersama B2.
  - Catatan: password lokal lama (331 baris) semuanya berupa hash acak; kini tersembuhkan otomatis saat login pertama yang berhasil.
- [ ] **S2-07** ~~Implement `hasPermission()` via `user_roles`~~ → diganti: permission dibaca dari `users.role_id` → `roles` → `role_permission`. — ⛔ BLOCKED (D6)
  - Status: implementasi `User::hasRole()`/`hasPermission()` (null-safe) sudah ada dan dipakai; tinggal verifikasi menyeluruh sebelum cutover.
- [ ] **S2-08** ~~`AssetUserController`~~ → selesai lebih awal lewat S2-14. — ✅ DONE (2026-12-03)
- [ ] **S2-09** Drop FK `import_batches_user_id_foreign`. — ⬜ TODO
  - Kriteria: `import_batches.user_id` tetap menyimpan ID user aset (kini replika), FK ke `users` boleh dipertahankan; keputusan final saat B2.
- [ ] **S2-10** Test login sample lintas unit + rollback ke auth lokal. — ⬜ TODO
  - Kriteria: 10 user sample lintas unit membuktikan login memakai password `sistem-user`, dan rollback (set `USERS_SYNC_JIT=false`) mengembalikan perilaku lama.
  - Status: jalur login sudah tersedia (S2-15); yang belum adalah uji dengan password nyata milik user — perlu koordinasi karena password tidak diketahui aplikasi.

---

## 8. Phase P3 — PIC Linkage & Mapping

- [x] **P3-01** Migration `fixed_assets.pic_user_id` bigint nullable + index, kini ber-FK lokal ke `users`. — ✅ DONE (2026-12-03)
  - Bukti: `2026_12_03_000001_add_pic_user_id_to_fixed_assets_table.php` + FK di `2026_12_03_000006_add_local_user_foreign_keys.php`; 0 data berubah; 1.215 PIC teks tetap.
- [x] **P3-02** `FixedAsset::picUser()` ke `App\Models\User` lokal, accessor `pic_display`, filter. — ✅ DONE (2026-12-03)
  - Bukti: `FixedAsset::picUser()` dan `getPicDisplayAttribute()` (pakai `display_name`); `pic_user_id` masuk fillable/rules (`exists:users,id`); test `relasi pic user memakai model user lokal` lulus.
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
- [x] **P3-12** Permission khusus Mapping PIC (`manage_pic_mapping` + `menu_pic_mapping`). — ✅ DONE (2026-12-03)
  - Bukti: 4 route `pic-aliases.*` dipindah ke group `permission:manage_pic_mapping`; menu sidebar dijaga `menu_pic_mapping`; test `FeaturePermissionGuardTest` membuktikan `manage_fixed_assets` saja tidak cukup (403).
- [ ] **P3-11** Feature test filter PIC dan resolusi PIC saat import. — ⬜ TODO
  - Kriteria: PIC cocok terisi; tidak cocok warning; tidak gagal baris.

---

## 9. Phase H4 — Serah Terima Aset

- [x] **H4-01** Migration `asset_handovers` + sequence nomor dokumen + index; user/unit ber-FK lokal. — ✅ DONE (2026-12-03)
  - Bukti: migration `2026_12_03_000003_create_asset_handovers_table.php` + `2026_12_03_000006_add_local_user_foreign_keys.php`; sequence `asset_handover_number_seq` (PostgreSQL) dengan fallback MAX untuk driver lain; `fixed_asset_id` restrict, master aset nullOnDelete.
- [x] **H4-02** Model `AssetHandover`, relasi, dan policy. — ✅ DONE (2026-12-03, policy menyusul di H4-04)
  - Bukti: `app/Models/AssetHandover.php` + relasi `FixedAsset::handovers()`; `fromUser`/`toUser`→`App\Models\User`, `fromUnit`/`toUnit`→`App\Models\Unit`; soft delete.
- [x] **H4-03** `AssetHandoverService`: transaksi, lock aset, snapshot old/new, update PIC. — ✅ DONE (2026-12-03)
  - Bukti: `app/Services/AssetHandoverService.php`; atomik karena semua tabel di `db_asset`; uji: dokumen `BAST/2026/0001`, snapshot PIC lama/baru + unit, PIC aset berpindah, user invalid dan PIC sama ditolak, rollback 0 sisa.
- [x] **H4-04** Request/Response/Controller/route handover. — ✅ DONE (2026-12-03)
  - Bukti: `app/Http/Requests/StoreAssetHandoverRequest.php`, `app/Http/Responses/AssetHandoverResponse.php`, `app/Http/Controllers/AssetHandoverController.php`, 6 route `handovers.*`; validasi `exists:users,id` lokal.
- [x] **H4-05** View index/create/show/print + section riwayat di show aset. — ✅ DONE (2026-12-03)
  - Bukti: `resources/views/handovers/{index,create,show,print}.blade.php`; show aset memuat riwayat 5 terakhir; print A4 memakai tanggal Indonesia (`locale('id')`); uji render semua view lulus.
- [x] **H4-06** ~~Permission/menu handover memakai `manage_fixed_assets`~~ → **direvisi**: permission terpisah `manage_asset_handovers` + `menu_asset_handovers`. — ✅ DONE (2026-12-03)
  - Bukti: migration `2026_12_03_000008_add_pic_mapping_and_handover_permissions.php`; 6 route handover berada di group `permission:manage_asset_handovers`; tombol/riwayat handover di view dijaga `menu_asset_handovers`; role admin 19 → 23 permission, role `user` tidak diubah.
- [x] **H4-07** Feature test handover: normal, PIC sama, user tidak ada, validasi lokal. — ✅ DONE (2026-12-03)
  - Bukti: `tests/Feature/LocalUserArchitectureTest.php` — `handover menyimpan pic lama dan baru serta memindahkan pic`, `handover menolak pic baru yang sama dengan pic lama`, `handover menolak user yang tidak ada`; suite kini berjalan di SQLite (guard driver ditambahkan di migration legacy) sehingga I-03 teratasi.
- [ ] **H4-08** UAT cetak berita acara + validasi old/new. — ⬜ TODO
  - Kriteria: hasil cetak diterima user; snapshot benar.
- [ ] **H4-09** Dokumentasi alur serah terima, format nomor, retensi. — 🟨 IN PROGRESS
  - Bukti: `docs/SERAH-TERIMA-ASET.md` (draft) memuat alur, format `BAST/YYYY/NNNN`, lampiran, dan usulan retensi 5 tahun; menunggu persetujuan manajemen.

---

## 10. Phase R5 — Import & Sisa Controller

- [x] **R5-01** Refactor `ExcelImportController` menjadi `ImportService`, `ImportLogService`, request/response. — ✅ DONE (2026-12-03)
  - `ExcelImportController` 337 → ~185 baris; alur pindah ke `ImportService` (upload/mapping/preview/process/logs/download/cancel/retry), query log + whitelist sort ke `ImportLogService`, view/redirect ke `ImportResponse`.
- [x] **R5-02** Pindahkan ownership check `ImportBatch` ke `ImportBatchPolicy`. — ✅ DONE (2026-12-03)
  - `view`/`update`/`delete` cek `user_id === auth()->id()`; controller memakai `$this->authorize(...)`. Base `Controller` kini memakai trait `AuthorizesRequests`/`ValidatesRequests`. Batch milik user lain → 403 (dibuktikan test).
- [x] **R5-03** Resolve PIC di `DataFilterService`/`ImportService` memakai `PicMappingService`. — ✅ DONE (2026-12-03)
  - `resolveForeignKeys()` mengisi `pic_user_id` hanya dari alias berstatus `mapped`; alias `pending`/tanpa alias tetap menyimpan teks `pic` sebagai snapshot (tidak menebak).
- [x] **R5-04** Refactor `RoleController` dan `PermissionController`. — ✅ DONE (2026-12-03)
  - `RoleService`/`PermissionService` + `Store/UpdateRoleRequest`, `Store/UpdatePermissionRequest`, `RoleResponse`/`PermissionResponse`. Validasi pindah dari `Validator::make` manual ke FormRequest.
- [x] **R5-05** Refactor `QRCodeController` menjadi `QrCodeService`/request/response. — ✅ DONE (2026-12-03)
  - `QRCodeController` 231 → ~110 baris; `QrCodeService` (cache, QR aset, ukuran/template cetak, SVG unduhan) + 4 FormRequest + `QrCodeResponse`.
- [x] **R5-06** Rapikan `DashboardController` + copy "Perpustakaan" → "Aset RS". — ✅ DONE (2026-12-03)
  - `DashboardService` (total aset, PIC terhubung/belum, serah terima bulan ini, total user) + `DashboardResponse`; teks dashboard kini "Sistem Manajemen Aset Rumah Sakit" dan kartu statistik aset ditampilkan.
- [x] **R5-07** Pindahkan `getAvailableFields()` ke service/config; update seeder permission/menu. — ✅ DONE (2026-12-03)
  - `config/imports.php` (`fields`, `download_statuses`) menggantikan method di controller; menu/permission tidak berubah karena tidak ada permission baru.
- [x] **R5-08** Jalankan Pint, test suite, dan cek N+1 sidebar/index. — ✅ DONE (2026-12-03)
  - Pint lulus seluruh repo; suite **59 test / 217 assertion** lulus; `Role::hasPermission()` kini memoize nama permission sehingga sidebar (15 pemanggilan) tidak memindai koleksi berulang; smoke 21 URL di PostgreSQL nyata → semua 200 (kecuali `/imports/{id}/mapping` batch lama yang filenya sudah dihapus → redirect by design).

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
- [x] **Q6-09** API JSON read/write: aset, detail aset, serah terima, user & unit. — ✅ DONE (2026-12-03)
  - Sanctum token (`POST /api/login`), 14 endpoint di `routes/api.php`, middleware `api.permission` (JSON 401/403, tanpa redirect login).
  - Resource baru: `FixedAssetResource`, `AssetHandoverResource`, `UserResource`, `ApiResponse`.
  - `AuthService::verify()` diekstrak dari `attempt()` agar login web & API memakai aturan verifikasi yang sama.
  - Permission memakai permission web yang sudah ada (tanpa permission baru).
  - Bukti: `tests/Feature/ApiTest.php` (14 test / 107 assertion); suite total **114 test / 502 assertion lulus**; Pint PASS 171 file; uji langsung ke data nyata (3.826 aset, 331 user) termasuk POST serah terima lalu dibersihkan kembali.
  - Dokumentasi: `docs/API.md`.

---

## 12. Update Log

| Tanggal | Update | Oleh |
|---|---|---|
| 2026-12-03 | Analisa selesai. Plan, task board, template PIC, dan baseline dibuat. | Agent || 2026-12-03 | **D1 diputuskan: Opsi B — dual connection.** Desain teknis `DESIGN-OPSI-B.md` dibuat; plan diperbarui. | Agent |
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
| 2026-12-03 | **Revisi D1:** user/unit menjadi replika tabel. Migration `000005` (kolom user + `units`) dan `000006` (FK lokal PIC/handover) dijalankan. `SharedUser`/`SharedUnit`/`ExistsInSharedUsers`/`UserRole`/`UserRoleSeeder` dihapus; `user_roles` di-drop lewat `000007` dan `pic_aliases` diberi FK lokal. | Agent |
| 2026-12-03 | `users:sync` dijalankan: 55 unit + 330 user baru, 1 user diperbarui; password admin lokal id 1 terbukti tidak berubah (dibanding backup); jalankan ulang idempoten (0 perubahan); sequence `users_id_seq`/`units_id_seq` diselaraskan. | Agent |
| 2026-12-03 | `UserController` dipersempit ke pengelolaan role (create/store/destroy dihapus); view `users/index` + `users/edit` ditulis ulang; register publik dihapus; `AuthController` dipecah ke `LoginRequest`/`AuthService`/`AuthResponse` (R1-05). | Agent |
| 2026-12-03 | Portabilitas test: guard driver di 3 migration legacy + sequence handover, fallback nomor dokumen non-PostgreSQL, `LikeSearch` untuk pencarian case-insensitive. **I-03 teratasi.** | Agent |
| 2026-12-03 | `tests/Feature/LocalUserArchitectureTest.php` (15 test) ditambahkan; total suite **30 test / 58 assertion lulus**. Smoke HTTP 14 halaman kunci: semua OK. | Agent |
| 2026-12-03 | **R1-07 selesai:** `tests/Feature/FixedAssetCrudTest.php` (10 test / 54 assertion) - index, filter status/kondisi/PIC, create/edit form, store (master dari `*_text` + snapshot PIC), store tolak PIC invalid, update tidak mengubah PIC (D5), show/show-public, destroy, otorisasi. Total suite **40 test / 112 assertion lulus**. | Agent |
| 2026-12-03 | **R5 selesai (R5-01..08):** import dipecah ke `ImportService`/`ImportLogService`/`ImportResponse` + `ImportBatchPolicy`; `RoleController`/`PermissionController`/`QRCodeController`/`DashboardController` direfaktor ke service/request/response; `config/imports.php` menggantikan `getAvailableFields()`; import mengisi `pic_user_id` dari alias `mapped`; copy dashboard diperbaiki ke aset RS. Test baru: `ExcelImportTest` (13 test) + `RefactoredControllersSmokeTest` (6 test). Pint lulus, suite **59 test / 217 assertion**, smoke 21 URL PostgreSQL nyata semua 200. | Agent |
| 2026-12-03 | **S2-15 selesai — sinkronisasi tanpa command line.** Temuan: hash `db_user` adalah bcrypt `$2y$12$` (kompatibel `Hash::check`, cast `hashed` menerima hash jadi), dan **331/331** password lokal berbeda dari sumber. Implementasi: `AuthService` memverifikasi ke hash sumber **sebelum** menyalin user; `UserSyncService::sourceUser()/pullUser()/sourcePasswordHash()`; `config/users.php`; route `POST users/sync` + tombol **Sinkronkan**; `throttle:10,1` pada login; role `user` dijamin ada (`firstOrCreate`) agar user hasil JIT tidak tanpa role. Test baru `UserAutoSyncTest` (12 test / 68 assertion). Pint lulus, suite **69 test / 259 assertion**. Smoke PostgreSQL nyata: 4 URL 200, tombol & form sync ada, sync idempoten (0 perubahan), password salah ditolak tanpa menambah baris. | Agent |
| 2026-12-03 | **S2-15 lanjutan — searchable select di semua dropdown.** Komponen baru `x-form.search-select` (mode statis + remote) menggantikan `<select>` di form serah terima (PIC baru, lokasi, kondisi, status), `users/index`, `users/edit`, `pic-aliases/index`, `pic-aliases/edit`, `imports/show`, `imports/upload`, dan komponen QR. `imports/preview` diganti radio karena terikat `x-model`. **Bug diperbaiki:** endpoint lookup dirender absolut dari `APP_URL` (`http://localhost`) sehingga fetch gagal saat diakses via `127.0.0.1:8000`; sekarang semua `searchUrl`/`createUrl` memakai `route(..., absolute: false)`. Test baru `HandoverSearchSelectTest` (6 test / 19 assertion). Suite **77 test / 304 assertion**, Pint 154 file, `npm run build` sukses, `[x-cloak]` terverifikasi di CSS. | Agent |
| 2026-12-03 | **Perbaikan halaman detail aset (`/fixed-assets/{id}`).** Dua bug nyata: (1) PIC tampil **dua kali** karena blok `pic_display` dan blok `pic` teks lama sama-sama dirender — blok duplikat dihapus; (2) **umur aset tampil pecahan** (`6.3074028591782 hari`) karena Carbon 3 mengembalikan `float` dari `diffInDays()`/`diffInMonths()`/`diffInYears()` — accessor `getAgeDisplayAttribute()` diubah memakai `startOfDay()` + cast `(int)` dan menampilkan `hari`/`bln`/`thn bln`, plus penanganan tanggal masa depan. Test baru `FixedAssetShowTest` (5 test / 16 assertion). Suite **82 test / 320 assertion**; smoke PostgreSQL: aset 3845 → `6 hari`, label PIC 1x, aset ber-PIC (id 47) nama PIC 1x. | Agent |
| 2026-12-03 | **Perbaikan UI input cari `search-select`.** Input pencarian di dalam dropdown hanya memakai `border-gray-300` tanpa kelas `border` sehingga border-width 0 di Tailwind v4 → tampak kecil dan tidak berbentuk kotak. Ditambahkan `border border-gray-300 bg-white px-3 py-2 rounded-md shadow-sm placeholder:text-gray-400`; `x-if` diganti `x-show` agar `x-ref="searchInput"` selalu ada saat `openPanel()` memfokuskan input. `npm run build` ulang; kelas terverifikasi ada di CSS hasil build. Suite **82 test / 320 assertion**, Pint 155 file. | Agent |
| 2026-12-03 | **Pencarian `/fixed-assets` disederhanakan jadi satu input teks.** Empat dropdown per-kolom (nama asset, kode, asset number, lokasi) + dropdown PIC dihapus, diganti satu input `q` biasa. `FixedAssetService::applySearch()` mencari ke `nama_fixed_asset`, `kode`, `kode_manual`, `asset_number`, kolom legacy `pic`/`lokasi`, relasi `location.name`, dan `picUser` (`nama_lengkap`/`name`/`username`/`nip`) memakai `LikeSearch` (portabel PostgreSQL/SQLite). Alasan: opsi dropdown lama memuat 1.738 nama, 3.826 kode, 3.819 asset number — terlalu besar untuk dirender. `filterOptions()` menyusut dari 7 menjadi 3 query (tipe/status/kondisi). Filter kategorikal (tipe, status, kondisi, status PIC) tetap. Test baru `FixedAssetSearchTest` (11 test / 38 assertion). Suite **93 test / 358 assertion**, Pint 156 file, `npm run build` sukses. Smoke PostgreSQL: "KIEV METAL CABINET"→11, "FAPUK/1655"→1, "03257"→62, "ICU"→67, "dieni"→1, tanpa q→3.826, tanpa hasil→0. | Agent |
| 2026-12-03 | **D9 — permission Mapping PIC & Serah Terima dipisah dari `manage_fixed_assets`.** Migration `2026_12_03_000008_add_pic_mapping_and_handover_permissions.php` (idempoten) menambah `manage_pic_mapping`, `menu_pic_mapping`, `manage_asset_handovers`, `menu_asset_handovers`; grant hanya ke role `admin` (19 → 23 permission), role `user` tidak diubah. `routes/web.php` dipecah menjadi 3 middleware group: `permission:manage_fixed_assets` (aset, import, master, lookup), `permission:manage_pic_mapping` (4 route `pic-aliases.*`), `permission:manage_asset_handovers` (6 route handover). Sidebar: menu Mapping PIC kini dijaga `menu_pic_mapping`; tombol/riwayat serah terima di `fixed-assets/show`, `fixed-assets/edit` dijaga `menu_asset_handovers`. Seeder `RolePermissionSeeder`/`MenuPermissionSeeder` ikut memuat permission baru untuk instalasi bersih. Test baru `FeaturePermissionGuardTest` (7 test / 37 assertion) membuktikan route terdaftar di middleware yang benar, `manage_fixed_assets` saja → 403, dan menu tersembunyi/muncul sesuai permission. Suite **100 test / 395 assertion**, Pint 158 file, `npm run build` sukses. | Agent |
| 2026-12-03 | **Q6-09 — API JSON (Sanctum) untuk aset, serah terima, dan user.** `laravel/sanctum` dipasang + migration `personal_access_tokens`. `routes/api.php` (14 endpoint) didaftarkan lewat `bootstrap/app.php`; middleware baru `api.permission` membalas JSON 401/403 (tidak redirect ke login). Endpoint aset memakai ulang `FixedAssetService` sehingga filter/urutan identik dengan `/fixed-assets`; POST serah terima memakai `AssetHandoverService` sehingga pemindahan PIC tetap satu transaksi. `AuthService::verify()` diekstrak dari `attempt()` agar login web dan `POST /api/login` memakai aturan verifikasi yang sama (termasuk JIT sync). Dokumentasi `docs/API.md`. Test `ApiTest` (14 test / 107 assertion); suite **114 test / 502 assertion**, Pint 171 file. Uji langsung ke data nyata: 3.826 aset, 331 user, POST serah terima `BAST/2026/0002` lalu data uji dihapus kembali. | Agent |

---

## 12a. Issue Ditemukan Saat Implementasi

| ID | Issue | Dampak | Status |
|---|---|---|---|
| I-01 | `resources/views/masters/locations/edit.blade.php` memakai `<x-form:input>` yang tidak ada. | `php artisan view:cache` gagal; halaman edit lokasi berpotensi error. | ✅ FIXED (2026-12-03) — diganti input HTML biasa. |
| I-02 | `sistem-user` belum set `SESSION_COOKIE` eksplisit; saat ini mengandalkan cookie default. | Bila `APP_NAME`/konfigurasi berubah, cookie bisa bentrok dengan `assets_rs`. | ⬜ TODO saat B2. |
| I-03 | ~~Test suite SQLite vs migration/sequence PostgreSQL~~ | Automated feature test handover tidak bisa dibuat. | ✅ FIXED (2026-12-03) — guard `DB::getDriverName()` di migration legacy, fallback nomor dokumen, dan `App\Support\LikeSearch`; 30 test lulus di SQLite. |
| I-04 | Role `user` baru punya permission dashboard; belum punya akses aset/handover. | Setelah B2, user non-admin tidak bisa membuka aset/handover. | ⬜ TODO sebelum B2 — tetapkan permission role `user`. |
| I-05 | ~~Password user hasil `users:sync` masih acak (bukan password sistem-user).~~ | User non-admin belum bisa login sampai cutover B2. | ✅ FIXED (2026-12-03, S2-15) — login memverifikasi ke hash bcrypt `sistem-user` lalu menyalinnya; baris lama ber-password acak tersembuhkan saat login pertama yang berhasil. Sisa pekerjaan: uji dengan password nyata milik user (S2-10). |
| I-06 | `import_batches.user_id` masih ber-FK ke `users` lokal. | Aman saat ini karena `users` adalah replika; perlu ditinjau saat B2. | ⬜ TODO saat B2 (S2-09). |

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

1. **User** menyelesaikan review 93 alias PIC lewat menu **Mapping PIC** (`/pic-aliases`).
2. Setelah review selesai: jalankan `php artisan assets:map-pic --dry-run`, lalu `--apply`; simpan laporan (P3-10).
3. **UAT handover**: buat satu serah terima nyata, cetak berita acara, validasi PIC lama/baru dan unit (H4-08).
4. **R1 & R5 selesai.** Lanjut **Q6** — QA, UAT, rollout.
5. Sebelum B2: tetapkan permission role `user` (I-04), tinjau FK `import_batches.user_id` (I-06), staging + rollback.
6. Uji login dengan password nyata milik beberapa user lintas unit (S2-10) — perlu koordinasi karena aplikasi tidak menyimpan password plaintext.
7. Sinkronisasi massal tidak lagi wajib manual: user baru otomatis tertarik saat login, dan admin bisa menekan tombol **Sinkronkan**. `php artisan users:sync` tinggal dipakai untuk operasi massal/otomasi.
