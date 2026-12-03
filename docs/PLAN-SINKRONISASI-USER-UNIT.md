# Plan Sinkronisasi User/Unit, PIC, Serah Terima, dan Refactor Controller

> **Status:** APPROVED — Opsi B (dual connection) dipilih 2026-12-03; keputusan ruang lingkup lain menyusul.
> **Terakhir diperbarui:** 2026-12-03
> **Scope aplikasi:** `C:\programming\assets_rs`, `C:\programming\sistem-user`
> **Database aktual:** PostgreSQL `db_asset` (assets_rs) dan `db_user` (sistem-user), server `127.0.0.1:5432`.
> **Dokumen terkait:** [DESIGN-OPSI-B.md](DESIGN-OPSI-B.md), [TASKS-SINKRONISASI-USER-UNIT.md](TASKS-SINKRONISASI-USER-UNIT.md), [pic-mapping-template.csv](pic-mapping-template.csv), [baseline-2026-12-03.txt](baseline-2026-12-03.txt), [sql-proposal.sql](sql-proposal.sql) (khusus Opsi A / target jangka panjang).

---

## 1. Ringkasan Eksekutif

### 1.1 Keputusan arsitektur

**Dipilih: Opsi B — dual connection.**

- `assets_rs` tetap memakai `db_asset` sebagai database utama.
- `users` dan `units` dibaca **live** dari `db_user` melalui koneksi `shared`.
- Tidak ada job copy; perubahan user/unit di `sistem-user` langsung terlihat di `assets_rs`.
- `pic_user_id`, `user_roles`, dan referensi user di `asset_handovers` berupa `bigint` **tanpa FK lintas database**.
- Integritas dijaga aplikasi: validasi ke koneksi `shared`, command pemeriksaan orphan, dan snapshot nama/unit di riwayat serah terima.

Detail teknis dan tahapan B1/B2: **[DESIGN-OPSI-B.md](DESIGN-OPSI-B.md)**.

**Konsekuensi yang diterima:**

1. Tidak ada FK asli ke `public.users`; user yang dihapus bisa meninggalkan ID yatim sampai cleanup dijalankan.
2. Tidak bisa `JOIN` SQL langsung antara `fixed_assets` dan `users`; filter PIC harus resolve ID user lebih dulu.
3. Backup dan monitoring dua database.
4. Role aset tetap di `db_asset` dan harus diberikan terpisah; user tanpa role tidak otomatis mendapat akses.

**Target jangka panjang: Opsi A** — satu database `db_user` dengan schema `assets`, FK asli, dan join lintas schema. Opsi B dirancang agar data PIC/role/handover bisa dimigrasikan ke Opsi A tanpa membuang data. Desain A di bagian 5 dipertahankan sebagai arah migrasi berikutnya, bukan implementasi saat ini.

### 1.2 Kondisi saat ini (ringkas)

| Aspek | `assets_rs` | `sistem-user` |
|---|---|---|
| Database | `db_asset` | `db_user` |
| Tabel user | `users`: `id`, `name`, `username`, `email`, `password`, `role_id` | `users`: `id`, `nama_lengkap`, `nip`, `username`, `email`, `password`, `unit_id` |
| Tabel unit | Tidak ada | `units`: 55 baris |
| Jumlah user | 1 (`admin`) | 331 |
| Auth/RBAC | roles, permissions, role_permission | Tidak ada role; user + unit |
| Jumlah aset | 3.826 `fixed_assets` | — |
| PIC | Teks bebas `pic`; 1.215 terisi, 2.611 kosong, 93 nilai unik | — |

### 1.3 Temuan paling penting

1. **PIC masih teks bebas dan tidak terhubung ke user.** Dari 93 nilai PIC unik: 20 kandidat kuat (`auto_map`), 42 perlu review, 29 belum cocok, dan 2 bukan user (diabaikan). Banyak PIC berupa nama panggilan/gelar (`Zr. Dian`, `Ibu Elfa`, `Anshar IT`), bukan nama lengkap.
2. **Sebagian besar aset belum punya PIC.** 2.611 dari 3.826 aset (68%) tidak punya PIC. Fitur serah terima harus tetap mengizinkan aset tanpa PIC lama.
3. **Role user aset hanya ada di `db_asset`.** User `sistem-user` tidak punya role. Jika auth langsung diarahkan ke `db_user`, 331 user bisa login tetapi tidak punya akses menu; `hasPermission()` juga berpotensi error karena `role` null. Perlu pivot role aset dan kebijakan pemberian akses.
4. **Ada risiko tabrakan session/cookie.** Kedua aplikasi memakai `APP_NAME=Laravel`, sehingga nama cookie session default sama (`laravel-session`) dan prefix cache sama. Jika diakses pada domain yang sama (beda port tetap berbagi cookie), login di satu aplikasi dapat menimpa session aplikasi lain. Ini harus diperbaiki dengan `SESSION_COOKIE`, `SESSION_TABLE`, dan `CACHE_PREFIX` yang berbeda.
5. **Migrasi `sistem-user` menghapus roles/permissions.** Migration `2026_12_01_000000_simplify_to_user_unit_schema.php` men-drop tabel `roles`, `permissions`, `role_permission`. Jika tabel aset diletakkan di `public` dan migration ini dijalankan ulang, RBAC aset bisa hilang. Karena itu tabel aset harus berada di schema terpisah (`assets`), bukan bercampur di `public`.
6. **Controller masih gemuk.** `FixedAssetController` ±311 baris, `ExcelImportController` ±347 baris, `QRCodeController` ±282 baris. Validasi, lookup creation, backfill legacy, query, dan redirect masih bercampur di controller. `MasterLookupController` dan `DinamicLookupController` juga duplikat.
7. **Filter status/kondisi tidak konsisten dengan data lama.** 1.773 aset punya teks `status` tetapi `status_id` null; 1.756 aset punya teks `kondisi` tetapi `condition_id` null. Filter yang hanya memakai `status_id`/`condition_id` akan menyembunyikan baris lama. Ini perlu ditangani saat refactor service/filter.
8. **Belum ada fitur serah terima dan riwayat PIC.** Perubahan PIC saat ini hanya menimpa kolom `pic`; tidak ada old/new PIC, tanggal, dokumen, atau berita acara.
9. **Belum ada test inti.** Hanya ada contoh test. Perubahan database/auth/PIC/handover berisiko tinggi tanpa feature test.

---

## 2. Analisa File dan Logic

### 2.1 Peta database

**`db_user` (11 tabel):**

- `users` — 331 baris, semua punya `unit_id`.
- `units` — 55 baris (54 aktif, 1 non-aktif).
- `activity_logs`, `cache`, `cache_locks`, `failed_jobs`, `job_batches`, `jobs`, `migrations`, `password_reset_tokens`, `sessions`.

**`db_asset` (22 tabel):**

- Aset: `fixed_assets` (3.826), `locations` (698), `asset_statuses` (42), `asset_conditions` (14), `vendors` (131), `brands` (36), `asset_types` (9).
- Import: `import_batches` (1), `import_logs` (8.775).
- Cetak: `print_formats` (4).
- Auth/RBAC: `users` (1), `roles` (2), `permissions` (19), `role_permission` (21 baris).
- Pendukung: `cache`, `cache_locks`, `failed_jobs`, `job_batches`, `jobs`, `migrations`, `password_reset_tokens`, `sessions`.

### 2.2 Perbedaan skema user

| Kebutuhan | `db_asset.users` | `db_user.users` | Dampak |
|---|---|---|---|
| Nama tampilan | `name` | `nama_lengkap` | View/layout memakai `$user->name`; perlu accessor atau ubah view. |
| NIP | Tidak ada | `nip` | Bisa ditampilkan di pemilihan PIC. |
| Unit | Tidak ada | `unit_id` → `units` | PIC otomatis terhubung ke unit. |
| Role | `role_id` → `roles` | Tidak ada | Perlu `assets.user_roles` atau kolom role terpisah. |
| Password | bcrypt | bcrypt | Login bisa memakai hash yang sama. |
| Registrasi | Ada | Tidak ada | Registrasi aset sebaiknya dinonaktifkan; user dibuat di sistem-user. |

### 2.3 Analisa PIC

Angka aktual:

- Total aset: **3.826**
- Aset dengan PIC: **1.215**
- Aset tanpa PIC: **2.611 (68,2%)**
- Nilai PIC unik: **93**
- Exact match mentah (case-insensitive) ke `users.nama_lengkap`: **0**
- Kandidat kuat setelah normalisasi (hapus title + gelar setelah koma): **20** (`recommendation=auto_map`)
- Perlu review manual: **42**
- Belum cocok / skor rendah: **29**
- Bukan user / vendor: **2** (`-`, `Paramount Bed Indonesia, PT`)
- Total: **93** (20 + 42 + 29 + 2)

> Catatan: `auto_map` di template berarti **kandidat kuat yang tetap wajib diverifikasi**, bukan langsung diterapkan. Keputusan akhir ada di kolom `decision` (`mapped` / `ignored` / `pending`).

Contoh yang perlu perhatian:

- Nama panggilan: `Zr. Dian`, `Zr. Eka`, `Zr. Yuli`, `Ibu Elfa`, `Pak Miftah`.
- Nama ambigu: `Zr. Dian` bisa merujuk ke lebih dari satu user.
- Bukan satu user: `Umar / Anshar IT`, `Anshar IT`.
- Bukan user: `Paramount Bed Indonesia, PT`, `-`.
- Nama dengan title/gelar: `Zr. Dian Mahdiani` → `DIAN MAHDIANI, S.Kep., Ners` (kandidat kuat).
- Nama dengan ejaan berbeda: `Bpk Regawa Parrikesit` → `REGAWA PARRIKESIT., A. MD` (kandidat kuat).

**Implikasi:** auto-mapping tidak boleh dipaksakan. Perlu tabel alias + layar review manual. Nilai `pic` lama tetap disimpan sebagai fallback dan jejak audit.

### 2.4 Analisa relasi aset dan data legacy

| Kolom FK | Null | Teks legacy terisi tetapi FK null | Catatan |
|---|---:|---:|---|
| `location_id` | 1.658 | 1 | Hampir semua lokasi sudah termapping. |
| `status_id` | 1.773 | 1.773 | Nilai status lama tidak selalu cocok dengan slug master. |
| `condition_id` | 1.756 | 1.756 | Nilai kondisi lama tidak selalu cocok dengan slug master. |
| `vendor_id` | 2.059 | 0 | Vendor aman; null karena teks memang kosong. |
| `brand_id` | 3.689 | 0 | Brand aman; null karena teks memang kosong. |
| `asset_type_id` | 0 | 0 | Semua tipe sudah termapping. |

**Implikasi refactor:** service filter harus mendukung fallback ke kolom teks legacy atau data status/kondisi perlu dibersihkan lebih dulu. Minimal, filter `status`/`kondisi` jangan hanya `where('status_id', ...)`.

### 2.5 Analisa controller dan logic

| Controller | Baris (approx.) | Masalah utama | Target |
|---|---:|---|---|
| `AuthController` | 74 | Validasi inline, registrasi masih aktif, hash manual | `LoginRequest`, `AuthService`, `AuthResponse`; hapus register. |
| `UserController` | 97 | CRUD user lokal + role; akan konflik dengan sistem-user | `AssetUserController` read-only + assign role; `UserRequest`, `AssetUserService`, `AssetUserResponse`. |
| `RoleController` | 106 | Validasi inline, create/update langsung di controller | `Role\StoreRequest`, `Role\UpdateRequest`, `RoleService`, `RoleResponse`. |
| `PermissionController` | 95 | Validasi inline | `Permission\StoreRequest`, `Permission\UpdateRequest`, `PermissionService`, `PermissionResponse`. |
| `FixedAssetController` | 311 | `normalizeLookups`, backfill legacy, query filter, validasi manual, CRUD | `FixedAsset\IndexRequest`, `StoreRequest`, `UpdateRequest`, `FixedAssetService`, `MasterLookupService`, `FixedAssetResponse`. |
| `ExcelImportController` | 347 | Orkestrasi + ownership check berulang + query log + field list | `Import\*Request`, `ImportService`, `ImportLogService`, `ImportResponse`, `ImportBatchPolicy`. |
| `QRCodeController` | 282 | Validasi, cache, template, filename di controller | `QrCode\*Request`, `QrCodeService`, `QrCodeResponse`. |
| `Masters\*Controller` | 46–53 each | CRUD + validasi berulang, 5 controller hampir sama | `MasterDataService` generik / service per master, `Master\*Request`, `MasterDataResponse`. |
| `DinamicLookupController` | 72 | Duplikat dengan `MasterLookupController` | `LookupService`, `LookupRequest`, `LookupResponse`; hapus salah satu. |
| `MasterLookupController` | 103 | Tidak terdaftar di route, duplikat logic | Hapus setelah verifikasi tidak dipakai. |
| `DashboardController` | 13 | Hanya view; copy stale "Perpustakaan" | `DashboardService` bila perlu; perbaiki copy. |
| `Controller` | 6 | Kosong | Tetap sebagai base. |

**Pola yang diinginkan setelah refactor:**

```text
app/Http/
├── Controllers/        ← tipis: terima request, panggil service, kembalikan response
├── Requests/           ← validasi, authorize, prepareForValidation
├── Responses/          ← format view/redirect/JSON secara konsisten
└── Services/           ← business logic, transaksi, query, mapping
```

Service domain yang sudah ada (`ExcelImportService`, `DataFilterService`, `ImportBatchService`) tetap di `app/Services` karena bukan service HTTP. Service baru yang dipakai controller masuk `app/Http/Services`, mengikuti pola `sistem-user` (`App\Http\Services\UserService`, `UnitService`).

**Contoh target method controller:**

```php
public function store(StoreRequest $request, FixedAssetResponse $response): RedirectResponse
{
    $asset = $this->fixedAssetService->create($request->validated());

    return $response->created($asset);
}
```

### 2.6 Analisa auth/RBAC

- `assets_rs` memakai `User::hasPermission()` → `role->hasPermission()`.
- `sistem-user` tidak punya role. Setelah auth diarahkan ke `db_user`, `role` bisa null dan `hasPermission()` harus null-safe.
- Sidebar memanggil `hasPermission()` untuk ±15 menu. Dengan multi-role/pivot, permission harus di-load sekali per request, bukan berulang.
- `Role::hasPermission()` saat ini mengasumsikan satu role. Jika memakai pivot multi-role, ubah menjadi pengecekan koleksi role.
- Role/permission aset perlu tetap ada karena `sistem-user` tidak mengelolanya. Tempatkan di schema `assets`.
- User aset lama (`admin@example.com`) tidak sama dengan admin `db_user` (`admin` / `administrator@rsazra.co.id`). Login lama tidak otomatis berlaku; perlu komunikasi dan reset password bila perlu.

### 2.7 Analisa session/cache/queue

Kedua `.env` saat ini:

```env
APP_NAME=Laravel
SESSION_DRIVER=database
SESSION_COOKIE=laravel-session   # default dari APP_NAME
CACHE_STORE=database
QUEUE_CONNECTION=database (sistem-user) / sync (assets_rs)
```

Risiko:

- Cookie `laravel-session` sama untuk kedua aplikasi. Cookie tidak memandang port; login di `localhost:8000` dan `localhost:8001` dapat saling menimpa.
- `APP_KEY` berbeda, jadi cookie aplikasi lain tidak bisa didekripsi dengan benar.
- Prefix cache default sama (`laravel`), berpotensi tabrakan key jika cache store dibagi.
- Jika satu database dipakai bersama, tabel `sessions`, `cache`, `jobs` juga harus dipisah per schema/aplikasi.

Rekomendasi:

```env
# assets_rs
APP_NAME="Assets RS"
SESSION_COOKIE=assets_rs_session
SESSION_TABLE=assets.sessions
CACHE_PREFIX=assets_rs
DB_CACHE_TABLE=assets.cache
DB_QUEUE_TABLE=assets.jobs
```

```env
# sistem-user
APP_NAME="Sistem User RS"
SESSION_COOKIE=sistem_user_session
SESSION_TABLE=sessions
CACHE_PREFIX=sistem_user
```

### 2.8 Analisa import

- `ExcelImportService` sudah memisahkan deteksi header, mapping, validasi, dan proses.
- `DataFilterService::resolveForeignKeys()` membuat master otomatis dari teks (location/status/condition/vendor/brand/type).
- PIC hanya divalidasi sebagai string; tidak di-resolve ke user.
- `ImportBatch` memiliki `user_id` yang saat ini mengarah ke satu admin aset.
- `ExcelImportController` mengulang pengecekan ownership `if ($batch->user_id !== auth()->id()) abort(403)` di hampir semua method; sebaiknya menjadi policy/authorization.
- `getAvailableFields()` masih hardcoded di controller; pindahkan ke service/config.

**Perubahan yang direncanakan:**

- Resolve `pic` ke `pic_user_id` lewat `PicMappingService` (alias → exact → fuzzy; tanpa membuat user baru).
- Jika PIC tidak cocok, simpan teks `pic`, `pic_user_id = null`, dan catat warning di ringkasan import. Jangan menggagalkan baris.
- Tambahkan field import `pic` dengan label "PIC (nama; dicocokkan ke user)".
- Import update tidak membuat handover; handover hanya dari fitur serah terima. Import adalah koreksi data dan tetap dicatat di `import_logs`.

### 2.9 Data quality lain yang perlu dicatat

- `asset_statuses` memiliki 42 nilai, banyak varian typo/duplikat: `Titipan dari Keuangan`, `Dijual`, `Diijual`, `Mobl Ambulan`, `Terpasang`, `Terpsanag`, dll.
- `asset_conditions` memiliki 14 nilai, termasuk typo: `Bik`, `Biak`, `Bak`, `Bar`.
- Ini bukan blocker untuk fitur PIC/serah terima, tetapi memengaruhi filter dan laporan. Masukkan sebagai task pembersihan terpisah setelah fitur utama stabil.
- Dashboard masih menulis "Sistem Manajemen Perpustakaan" — perbaiki copy saat refactor.

---

## 3. Kebutuhan dan Kriteria Penerimaan

### 3.1 Kebutuhan fungsional

1. `assets_rs` memakai user dan unit yang sama dengan `sistem-user`.
2. Perubahan user/unit di `sistem-user` langsung terlihat di `assets_rs` tanpa job sinkronisasi.
3. Field PIC aset terhubung ke user; nama PIC lama tetap tersedia sebagai fallback.
4. Ada pemetaan PIC lama ke user (otomatis + review manual).
5. Ada fitur serah terima aset dengan:
   - PIC lama (user dan/atau nama snapshot),
   - PIC baru (user),
   - tanggal, nomor dokumen, catatan,
   - update PIC aset secara transaksional,
   - riwayat dan halaman cetak berita acara.
6. Controller memakai FormRequest, Response class, dan Service; tidak ada validasi/query bisnis besar di controller.
7. Login, role, dan permission tetap berfungsi setelah user dipindahkan ke `db_user`.

### 3.2 Kriteria penerimaan utama

- [ ] Jumlah user yang terlihat di `assets_rs` = 331 (atau sesuai data final).
- [ ] Jumlah unit = 55.
- [ ] Jumlah `fixed_assets` tetap 3.826 setelah migrasi.
- [ ] Login user `sistem-user` berhasil di `assets_rs` dengan password yang sama.
- [ ] User tanpa role tidak error; hanya melihat menu yang diizinkan (default: none/dashboard).
- [ ] Tidak ada error 500 saat sidebar dirender untuk user tanpa role.
- [ ] `pic_user_id` terisi untuk seluruh alias `mapped` yang disetujui (20 kandidat kuat + hasil review manual).
- [ ] Aset tanpa PIC tetap bisa diserahterimakan (PIC lama null).
- [ ] Serah terima mengubah `pic_user_id` dan `pic` aset, serta menyimpan snapshot old/new.
- [ ] Riwayat serah terima tampil di halaman aset dan bisa dicetak.
- [ ] Tidak ada perubahan data pada `db_asset`/`db_user` sebelum backup dan approval.
- [ ] Semua feature test baru lulus.
- [ ] Rollback terbukti di staging.

---

## 4. Opsi Implementasi dan Rekomendasi

### 4.1 Opsi A — Satu database `db_user` + schema `assets` (target jangka panjang)

**Bentuk akhir:**

```text
db_user
├── public/                  ← sistem-user
│   ├── users                (331)
│   ├── units                (55)
│   ├── activity_logs
│   ├── sessions
│   └── ...
└── assets/                  ← assets_rs
    ├── fixed_assets         (3.826)
    ├── asset_handovers      (baru)
    ├── pic_aliases          (baru)
    ├── user_roles           (baru)
    ├── roles
    ├── permissions
    ├── role_permission
    ├── locations, asset_statuses, asset_conditions, vendors, brands, asset_types
    ├── import_batches, import_logs
    ├── print_formats
    ├── sessions
    ├── cache, cache_locks
    └── jobs, job_batches, failed_jobs
```

**Konfigurasi `assets_rs`:**

```env
DB_DATABASE=db_user
DB_SEARCH_PATH=assets,public
DB_MIGRATION_TABLE=assets.migrations
SESSION_TABLE=assets.sessions
SESSION_COOKIE=assets_rs_session
DB_CACHE_TABLE=assets.cache
CACHE_PREFIX=assets_rs
DB_QUEUE_TABLE=assets.jobs
APP_NAME="Assets RS"
```

**Keuntungan:**

- Satu sumber data user/unit; tidak ada sinkronisasi terjadwal.
- Foreign key asli: `assets.fixed_assets.pic_user_id → public.users.id`; `assets.asset_handovers.from_user_id/to_user_id → public.users.id`.
- Join/filter lintas schema bisa (mis. `fixed_assets` join `public.users`).
- Satu backup database; konsistensi transaksi lebih mudah.
- Tabel aset tidak akan terhapus oleh migration `sistem-user` karena berada di schema `assets`.

**Konsekuensi:**

- Perlu migrasi satu kali 3.826 aset + 22 tabel.
- Perlu penyesuaian migration history (`assets.migrations`), search path, session/cache/queue.
- Perlu koordinasi deployment dan downtime singkat.
- Dua aplikasi menjadi bergantung pada satu database; perubahan skema harus dikoordinasikan.

**Estimasi:** 5–8 hari developer + 1–2 hari UAT.

### 4.2 Opsi B — Dual connection: `db_asset` + `db_user` (DIPILIH)

**Bentuk:**

- `assets_rs` tetap memakai `db_asset` sebagai koneksi default.
- Tambah koneksi `shared` ke `db_user`.
- Model `User` dan `Unit` memakai `protected $connection = 'shared'`.
- `fixed_assets.pic_user_id` hanya `bigint` tanpa FK lintas database.
- Role/permission tetap di `db_asset`; pivot `user_roles` menyimpan ID user dari `db_user` tanpa FK.

**Keuntungan:**

- Tidak perlu memindahkan 3.826 aset.
- User/unit selalu live dari `db_user` (tidak ada copy).
- Reversible: cukup hapus koneksi dan kembalikan model.
- Waktu implementasi lebih cepat: 2–4 hari.

**Konsekuensi:**

- Tidak ada FK lintas database; integritas dijaga aplikasi + job pengecekan berkala.
- Tidak bisa join SQL langsung; `whereHas` lintas koneksi tidak aman. Filter PIC harus resolve ID user dulu (`whereIn`).
- Backup dua database.
- User yang dihapus di `db_user` bisa meninggalkan `pic_user_id`/`user_roles` yatim; perlu cleanup job.
- `exists:users,id` harus diganti validasi custom ke koneksi `shared`.

**Kesimpulan:** layak sebagai interim jika ada tekanan waktu, tetapi target jangka panjang tetap Opsi A.

### 4.3 Opsi C — Sinkronisasi terjadwal (TIDAK DIREKOMENDASIKAN)

- Copy `users`/`units` ke `db_asset` setiap N menit.
- Kelebihan: FK lokal dan join lokal.
- Kekurangan: lag, drift, duplikasi identitas, butuh job/trigger, konflik saat user dihapus/diubah, dan tetap ada dua sumber kebenaran.
- Hanya dipakai jika akses lintas database benar-benar tidak memungkinkan.

### 4.4 Matriks keputusan

| Kriteria | Bobot | Opsi A | Opsi B | Opsi C |
|---|---:|---:|---:|---:|
| Sinkronisasi user/unit | 25% | 5 | 5 | 3 |
| Integritas data (FK) | 20% | 5 | 2 | 4 |
| Risiko migrasi | 15% | 2 | 5 | 4 |
| Kecepatan implementasi | 15% | 2 | 5 | 4 |
| Kemudahan maintenance | 15% | 5 | 3 | 2 |
| Kualitas query/laporan | 10% | 5 | 2 | 3 |
| **Skor tertimbang** | 100% | **4,10** | **3,80** | **3,25** |

**Keputusan:** **Opsi B dipilih pada 2026-12-03.** Implementasi mengikuti [DESIGN-OPSI-B.md](DESIGN-OPSI-B.md), dengan tahap B1 (shared lookup, PIC, handover) dan B2 (cutover auth/role). Opsi A tetap menjadi target jangka panjang; jangan menjalankan migrasi schema A sebelum ada keputusan baru.

---

## 5. Desain Target Jangka Panjang (Opsi A — belum dipilih)

> **Catatan:** Bagian ini adalah arah migrasi jangka panjang, bukan implementasi saat ini. Implementasi Opsi B yang dipilih ada di [DESIGN-OPSI-B.md](DESIGN-OPSI-B.md).

### 5.1 Kepemilikan schema

| Schema | Aplikasi | Tabel |
|---|---|---|
| `public` | `sistem-user` | `users`, `units`, `activity_logs`, `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations` |
| `assets` | `assets_rs` | `fixed_assets`, master aset, `import_batches`, `import_logs`, `print_formats`, `roles`, `permissions`, `role_permission`, `user_roles`, `pic_aliases`, `asset_handovers`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations` |

Catatan:

- `public.users` tidak lagi punya `role_id`. Role aset dikelola lewat `assets.user_roles`.
- `public.users` tetap dikelola oleh `sistem-user`; `assets_rs` hanya membaca dan mengatur role aset.
- `assets_rs` tidak boleh menjalankan migration yang membuat/mengubah `public.users` atau `public.units`.

### 5.2 Auth dan RBAC

**Model `App\Models\User` (assets_rs):**

```php
protected $table = 'users'; // resolve ke public.users via search_path assets,public

public function getNameAttribute(): string
{
    return $this->nama_lengkap;
}

public function assetRoles(): BelongsToMany
{
    return $this->belongsToMany(Role::class, 'user_roles', 'user_id', 'role_id');
}

public function hasRole($role): bool
{
    $roles = $this->relationLoaded('assetRoles')
        ? $this->assetRoles
        : $this->assetRoles()->get();

    return $roles->contains(fn ($r) => is_string($role)
        ? $r->name === $role
        : $r->id === $role->id);
}

public function hasPermission($permission): bool
{
    $this->loadMissing('assetRoles.permissions');

    return $this->assetRoles->contains(
        fn ($role) => $role->permissions->contains('name', $permission)
    );
}
```

**Perubahan auth:**

- Login tetap via `username` atau `email`; password hash bcrypt kompatibel.
- Hapus route/`register` dan `showRegister` dari `assets_rs`.
- `UserController` diganti menjadi `AssetUserController`:
  - `index`: daftar user shared + unit + role aset.
  - `edit`: assign role aset (multi-select).
  - `update`: sync `user_roles`.
  - Tidak ada create/delete user (dikelola `sistem-user`).
- `DatabaseSeeder` tidak lagi membuat user admin; assign role admin ke `user_id = 1` jika ada.
- `UserFactory` disesuaikan atau dihapus dari alur produksi.
- `CheckPermission` harus null-safe:

```php
if (!Auth::user()->hasPermission($permission)) {
    abort(403);
}
```

**Kebijakan role awal:**

| Role | Akses |
|---|---|
| `admin` | Semua menu + manage users/roles/permissions + handover |
| `asset_manager` (baru) | Fixed assets, import, master, handover; tanpa user/role management |
| `viewer` (baru) | Dashboard + lihat aset; tanpa edit/handover |

Untuk 331 user, jangan memberi role otomatis ke semua. Assign manual lewat `AssetUserController` atau seed berdasarkan unit (mis. unit IT/IPSRS) setelah disetujui.

### 5.3 PIC linkage

**Kolom baru di `assets.fixed_assets`:**

| Kolom | Tipe | Null | Keterangan |
|---|---|---|---|
| `pic_user_id` | bigint | Ya | FK ke `public.users.id`, `ON DELETE SET NULL`. |
| `pic` | varchar(255) | Ya | Tetap dipertahankan sebagai teks legacy/fallback dan snapshot nama. |

**Relasi model:**

```php
public function picUser(): BelongsTo
{
    return $this->belongsTo(User::class, 'pic_user_id');
}

public function getPicDisplayAttribute(): string
{
    return $this->picUser?->nama_lengkap ?: ($this->pic ?: '-');
}
```

**UI:**

- Form create/edit: ganti input teks PIC menjadi `user-select` (searchable, optional).
- Index: tampilkan `picUser->nama_lengkap` + unit; fallback `pic`.
- Filter: tambah dropdown PIC user; dukung filter "PIC belum terhubung".
- Show/public: tampilkan PIC user + unit; fallback teks.
- Edit: PIC read-only + tombol "Serah Terima" (disarankan) agar perubahan resmi tercatat. Jika tetap ingin edit langsung, wajib log activity.

**Tabel `assets.pic_aliases`:**

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigserial | PK |
| `alias` | varchar(255) | Teks PIC asli. |
| `normalized_alias` | varchar(255) unique | Hasil normalisasi untuk matching. |
| `user_id` | bigint null | FK `public.users`, `ON DELETE SET NULL`. |
| `status` | varchar(20) | `pending`, `mapped`, `ignored`. |
| `confidence` | numeric(5,4) null | Skor matching. |
| `notes` | text null | Catatan review. |
| `verified_by` | bigint null | FK `public.users`. |
| `verified_at` | timestamp null | Waktu verifikasi. |
| `created_at`, `updated_at` | timestamp | — |

**Alur mapping:**

1. Kumpulkan 93 nilai PIC unik.
2. Normalisasi: lowercase, hapus title (`Zr.`, `Ibu`, `Bapak`, `Bpk`, `Pak`, `Bu`, `dr.`, `Bd.`), hapus gelar setelah koma, hapus tanda baca, rapikan spasi.
3. Exact match ke `nama_lengkap`/`username`/`email`.
4. Token/fuzzy match; simpan kandidat + confidence.
5. Nilai dengan confidence tinggi dan tidak ambigu → `mapped`.
6. Nilai ambigu/nama panggilan → `pending`, review manual.
7. Nilai non-user (`-`, nama vendor) → `ignored`.
8. Saat disimpan, update semua `fixed_assets` dengan teks PIC tersebut.
9. Import berikutnya memakai alias yang sama.

**Perintah yang direncanakan:**

```bash
php artisan assets:map-pic --dry-run
php artisan assets:map-pic --apply
```

**Halaman admin (disarankan):**

- Route `GET /pic-mappings` — daftar alias, jumlah aset, kandidat user, status.
- `PUT /pic-mappings/{alias}` — simpan user/status.
- Permission: `manage_pic_mapping`.
- Tombol "Terapkan ke aset" per alias.
- Ini lebih aman daripada auto-apply 72 nilai yang tidak cocok.

### 5.4 Fitur serah terima aset

**Tabel `assets.asset_handovers`:**

| Kolom | Tipe | Null | Keterangan |
|---|---|---|---|
| `id` | bigserial | Tidak | PK |
| `fixed_asset_id` | bigint | Tidak | FK `assets.fixed_assets`, restrict (audit; aset dengan riwayat tidak boleh dihapus permanen). |
| `document_number` | varchar(100) unique | Tidak | Nomor berita acara. |
| `handover_date` | date | Tidak | Tanggal serah terima. |
| `from_user_id` | bigint | Ya | FK `public.users`, set null. |
| `from_pic_name` | varchar(255) | Ya | Snapshot nama PIC lama. |
| `from_unit_id` | bigint | Ya | Snapshot unit lama. |
| `to_user_id` | bigint | Ya | FK `public.users`, set null. |
| `to_pic_name` | varchar(255) | Tidak | Snapshot nama PIC baru. |
| `to_unit_id` | bigint | Ya | Snapshot unit baru. |
| `location_id` | bigint | Ya | FK `assets.locations`, set null. |
| `condition_id` | bigint | Ya | FK `assets.asset_conditions`, set null. |
| `status_id` | bigint | Ya | FK `assets.asset_statuses`, set null. |
| `notes` | text | Ya | Catatan. |
| `attachment_path` | varchar(255) | Ya | Dokumen pendukung (opsional). |
| `status` | varchar(20) | Tidak | `completed` (default), `draft`, `cancelled`. |
| `created_by` | bigint | Ya | FK `public.users`, set null. |
| `updated_by` | bigint | Ya | FK `public.users`, set null. |
| `created_at`, `updated_at` | timestamp | Ya | — |
| `deleted_at` | timestamp | Ya | Soft delete untuk audit. |

**Alur transaksi `AssetHandoverService::create()`:**

1. `DB::transaction`.
2. Lock baris aset: `FixedAsset::whereKey($asset->id)->lockForUpdate()->firstOrFail()`.
3. Ambil PIC lama dari `picUser`; snapshot `from_user_id`, `from_pic_name`, `from_unit_id`.
4. Validasi PIC baru:
   - `to_user_id` wajib ada di `public.users`.
   - Tidak boleh sama dengan PIC lama jika PIC lama terhubung user.
   - User baru harus aktif (jika nanti ada status user) / unit aktif.
5. Generate `document_number` (sequence + format `BAST/YYYY/0001`).
6. Insert `asset_handovers` dengan snapshot old/new.
7. Update aset:
   - `pic_user_id = to_user_id`
   - `pic = to_user.nama_lengkap`
   - opsional: `location_id`, `condition_id`, `status_id` jika diisi.
8. Commit.
9. Redirect ke halaman aset/handover dengan flash sukses.
10. (Opsional) kirim activity log/notifikasi.

**Validasi:**

- `to_user_id` required, exists.
- `handover_date` required, date, tidak di masa depan (opsional).
- `notes` nullable, max 2000.
- `document_number` nullable/unique; jika kosong generate otomatis.
- `location_id`, `condition_id`, `status_id` nullable, exists.
- `attachment` nullable, file pdf/jpg/png, max 5MB.
- Tolak handover ke PIC yang sama.

**Route yang direncanakan:**

```php
Route::get('fixed-assets/{fixedAsset}/handovers', [AssetHandoverController::class, 'index'])->name('fixed-assets.handovers.index');
Route::get('fixed-assets/{fixedAsset}/handovers/create', [AssetHandoverController::class, 'create'])->name('fixed-assets.handovers.create');
Route::post('fixed-assets/{fixedAsset}/handovers', [AssetHandoverController::class, 'store'])->name('fixed-assets.handovers.store');
Route::get('handovers/{handover}', [AssetHandoverController::class, 'show'])->name('handovers.show');
Route::get('handovers/{handover}/print', [AssetHandoverController::class, 'print'])->name('handovers.print');
```

**View:**

- `resources/views/fixed-assets/handovers/index.blade.php`
- `resources/views/fixed-assets/handovers/create.blade.php`
- `resources/views/fixed-assets/handovers/show.blade.php`
- `resources/views/fixed-assets/handovers/print.blade.php`
- Section riwayat di `resources/views/fixed-assets/show.blade.php`.
- Print HTML + `window.print()`; tidak perlu package PDF baru. Jika nanti butuh PDF server-side, tambahkan `barryvdh/laravel-dompdf` sebagai task terpisah.

**Permission baru:**

- `menu_handovers`
- `view_handovers`
- `manage_handovers`
- `manage_pic_mapping`

### 5.5 Struktur folder refactor

```text
app/Http/
├── Controllers/
│   ├── AuthController.php
│   ├── DashboardController.php
│   ├── FixedAssetController.php
│   ├── AssetHandoverController.php
│   ├── AssetUserController.php
│   ├── RoleController.php
│   ├── PermissionController.php
│   ├── ImportController.php
│   ├── QrCodeController.php
│   └── Masters/
│       ├── LocationController.php
│       ├── AssetStatusController.php
│       ├── AssetConditionController.php
│       ├── VendorController.php
│       ├── BrandController.php
│       └── AssetTypeController.php
├── Requests/
│   ├── Auth/LoginRequest.php
│   ├── FixedAsset/IndexRequest.php
│   ├── FixedAsset/StoreRequest.php
│   ├── FixedAsset/UpdateRequest.php
│   ├── Handover/StoreRequest.php
│   ├── Handover/IndexRequest.php
│   ├── AssetUser/UpdateRoleRequest.php
│   ├── Role/StoreRequest.php
│   ├── Role/UpdateRequest.php
│   ├── Permission/StoreRequest.php
│   ├── Permission/UpdateRequest.php
│   ├── Master/StoreRequest.php
│   ├── Master/UpdateRequest.php
│   ├── Import/UploadRequest.php
│   ├── Import/MappingRequest.php
│   ├── Import/ProcessRequest.php
│   ├── Import/ShowRequest.php
│   ├── QrCode/GenerateRequest.php
│   └── QrCode/AssetRequest.php
├── Responses/
│   ├── WebResponse.php
│   ├── AuthResponse.php
│   ├── FixedAssetResponse.php
│   ├── AssetHandoverResponse.php
│   ├── AssetUserResponse.php
│   ├── RoleResponse.php
│   ├── PermissionResponse.php
│   ├── MasterDataResponse.php
│   ├── ImportResponse.php
│   ├── QrCodeResponse.php
│   └── ApiResponse.php
└── Services/
    ├── AuthService.php
    ├── FixedAssetService.php
    ├── AssetHandoverService.php
    ├── PicMappingService.php
    ├── PicNameNormalizer.php
    ├── AssetUserService.php
    ├── RoleService.php
    ├── PermissionService.php
    ├── MasterDataService.php
    ├── MasterLookupService.php
    ├── ImportService.php
    ├── ImportLogService.php
    └── QrCodeService.php
```

Service domain lama tetap:

```text
app/Services/
├── ExcelImportService.php
├── DataFilterService.php
├── ImportBatchService.php
└── (opsional) ActivityLogService.php
```

### 5.6 Kontrak service/response yang disarankan

**FixedAssetService**

```php
public function paginate(array $filters): LengthAwarePaginator;
public function create(array $data): FixedAsset;
public function update(FixedAsset $asset, array $data): FixedAsset;
public function delete(FixedAsset $asset): bool;
public function formData(): array;
public function syncPic(FixedAsset $asset, ?int $picUserId, ?string $legacyPic): void;
```

**AssetHandoverService**

```php
public function history(FixedAsset $asset): LengthAwarePaginator;
public function create(FixedAsset $asset, array $data): AssetHandover;
public function printable(AssetHandover $handover): array;
```

**PicMappingService**

```php
public function suggest(string $legacyPic): array; // candidates + confidence
public function saveAlias(string $alias, ?int $userId, string $status): PicAlias;
public function apply(PicAlias $alias): int; // jumlah aset terupdate
public function resolveUserId(string $legacyPic): ?int;
```

**Response class**

```php
class FixedAssetResponse
{
    public function index(array $data) { return view('fixed-assets.index', $data); }
    public function create(array $data) { return view('fixed-assets.create', $data); }
    public function show(FixedAsset $asset) { return view('fixed-assets.show', compact('asset')); }
    public function created(FixedAsset $asset): RedirectResponse { ... }
    public function updated(FixedAsset $asset): RedirectResponse { ... }
    public function deleted(): RedirectResponse { ... }
}
```

Controller hanya boleh:

- menerima FormRequest,
- memanggil service,
- mengembalikan response class.

### 5.7 Rencana pemetaan PIC (data migration)

**Langkah:**

1. Backup `db_asset` dan `db_user`.
2. Buat `assets.pic_aliases`.
3. Import 93 nilai unik ke alias dengan status `pending`; hitung `normalized_alias`.
4. Jalankan auto-suggest; 20 kandidat kuat dicatat sebagai `pending` + `confidence`, **bukan langsung** `mapped`. Setelah diverifikasi reviewer, ubah ke `mapped`.
5. Review 42 nilai yang punya kandidat (top 2 tersedia di `pic-mapping-template.csv`) dan 29 nilai yang belum cocok; isi `user_id` atau `ignored`.
6. Tandai 2 nilai non-user (`-`, `Paramount Bed Indonesia, PT`) sebagai `ignored`.
7. Verifikasi 20 kandidat kuat + review 71 nilai lain lewat UI/CSV.
8. Jalankan `assets:map-pic --apply` untuk update `fixed_assets.pic_user_id`.
9. Verifikasi:
   - jumlah aset dengan `pic_user_id` = jumlah aset dengan alias `mapped`;
   - tidak ada `pic_user_id` yang tidak ada di `public.users`;
   - aset tanpa PIC tetap null.
10. Simpan laporan: total mapped/ignored/pending per PIC.

**Aturan confidence:**

| Confidence / kondisi | Aksi |
|---|---|
| ≥ 0.90, exact normalized, hanya 1 kandidat | Kandidat kuat; setelah verifikasi → `mapped`. |
| 0.50–0.89 atau >1 kandidat | `pending`, review manual. |
| < 0.50 atau tidak ada kandidat | `pending` / `ignored`, review manual. |

**Jangan auto-map:**

- Nama panggilan yang bisa lebih dari satu user (`Zr. Dian`, `Zr. Eka`).
- PIC berisi dua nama (`Umar / Anshar IT`).
- Nama vendor/perusahaan.
- `-` atau kosong.

### 5.8 Rencana migrasi database Opsi A

**Persiapan:**

1. `pg_dump -Fc db_asset > backup_db_asset_YYYYMMDD.dump`
2. `pg_dump -Fc db_user > backup_db_user_YYYYMMDD.dump`
3. Backup storage `assets_rs/storage/app` (file import).
4. Catat row count semua tabel.
5. Pastikan tidak ada job import berjalan (`import_batches` status processing/validating).
6. Maintenance mode kedua aplikasi.

**Migrasi:**

1. `CREATE SCHEMA assets;` di `db_user`.
2. Dump tabel bisnis aset dari `db_asset`:
   - `locations`, `asset_statuses`, `asset_conditions`, `vendors`, `brands`, `asset_types`, `fixed_assets`, `import_batches`, `import_logs`, `print_formats`, `roles`, `permissions`, `role_permission`.
3. Restore ke schema `assets` (gunakan dump dengan schema rewrite `public` → `assets`, atau restore ke database staging lalu `ALTER TABLE ... SET SCHEMA assets`).
4. Set sequence `assets.*_id_seq` ke nilai max(id) masing-masing tabel.
5. Buat tabel baru: `assets.user_roles`, `assets.pic_aliases`, `assets.asset_handovers`, `assets.sessions`, `assets.cache`, `assets.cache_locks`, `assets.jobs`, `assets.job_batches`, `assets.failed_jobs`, `assets.migrations`.
6. Recreate FK:
   - `assets.fixed_assets.*` → master aset (schema assets).
   - `assets.import_batches.user_id` → `public.users.id` (`ON DELETE CASCADE`/`SET NULL` — sesuaikan; batch import sebaiknya `CASCADE` atau `SET NULL`).
   - `assets.asset_handovers.*` → `public.users.id`, `public.units.id`, master aset.
   - `assets.user_roles.user_id` → `public.users.id`; `role_id` → `assets.roles.id`.
7. Mapping role lama:
   - Insert `assets.user_roles (user_id, role_id)` dari `db_asset.users.role_id` (admin id 1 → admin).
8. Hapus/arsipkan tabel `users` lama di `db_asset` setelah verifikasi; jangan langsung drop sampai rollback window selesai.
9. Set `.env` `assets_rs` ke `db_user`, `DB_SEARCH_PATH=assets,public`, session/cache/queue baru.
10. Set migration table `assets.migrations`; tandai migration lama sebagai sudah jalan atau gunakan schema dump baseline.
11. `php artisan config:clear && php artisan cache:clear && php artisan view:clear`.
12. Smoke test.

**Verifikasi row count:**

```sql
SELECT 'fixed_assets' AS tabel, count(*) FROM assets.fixed_assets
UNION ALL SELECT 'locations', count(*) FROM assets.locations
UNION ALL SELECT 'import_logs', count(*) FROM assets.import_logs
-- bandingkan dengan db_asset
;
```

**Verifikasi FK yatim:**

```sql
SELECT count(*) FROM assets.fixed_assets fa
LEFT JOIN public.users u ON u.id = fa.pic_user_id
WHERE fa.pic_user_id IS NOT NULL AND u.id IS NULL;
-- harus 0
```

**Catatan migration history:**

- Jangan menjalankan `php artisan migrate` di `assets_rs` sebelum migration table dan baseline schema siap.
- Opsi paling aman: buat `database/schema/assets-schema.sql` dari staging, lalu gunakan sebagai baseline untuk instalasi baru; migration incremental dimulai setelah baseline.
- Jangan mencampur `public.migrations` (sistem-user) dengan `assets.migrations`.

**Rollback:**

1. Aktifkan maintenance.
2. Restore `db_user` dari dump (atau drop schema `assets` dan restore `db_asset`).
3. Kembalikan `.env` `assets_rs` ke `db_asset`.
4. Deploy tag sebelumnya.
5. `php artisan config:clear`.
6. Verifikasi login dan data.
7. Simpan `db_asset` read-only minimal 7 hari setelah go-live.

---

## 6. Rencana Implementasi Bertahap

> Estimasi bersifat indikatif untuk 1 developer; sesuaikan dengan UAT dan ketersediaan user.

### Phase 0 — Persiapan dan baseline (0,5–1 hari)

- Backup `db_asset`, `db_user`, storage.
- Catat row count dan daftar PIC.
- Buat branch/tag `pre-sync-user-unit`.
- Pastikan test baseline (`php artisan test`) dan route list.
- Konfirmasi Opsi A/B, kebijakan role, dan ruang lingkup handover.
- Buat jadwal downtime.

**Deliverable:** backup terverifikasi, decision log, task board aktif.

### Phase 1 — Fondasi refactor (1–1,5 hari)

- Buat folder `Requests`, `Responses`, `Services`.
- Refactor `FixedAssetController` + `Masters\*` + `AuthController` tanpa mengubah perilaku.
- Pindahkan `normalizeLookups` ke `MasterLookupService`.
- Hapus/alias `MasterLookupController` yang duplikat.
- Buat feature test untuk index/create/update/delete aset dan login.
- Pastikan route/response sama.

**Deliverable:** controller tipis, service/request/response untuk modul inti, test hijau.

### Phase 2 — Sinkronisasi user/unit + auth (1,5–2 hari)

> **Status:** Opsi B dipilih. Rincian tahap B1/B2 ada di [DESIGN-OPSI-B.md](DESIGN-OPSI-B.md). Blok Opsi A di bawah hanya referensi migrasi jangka panjang.

**Opsi B — Tahap B1 (shared lookup, tanpa memutus login):**

- Tambah koneksi `shared` ke `db_user`.
- Buat `SharedUser`/`SharedUnit` dan endpoint pencarian user.
- PIC dan handover memakai user shared; auth masih lokal.
- Tambah `user_roles` dan custom exists rule.
- Pisahkan session/cookie/cache.

**Opsi B — Tahap B2 (cutover auth):**

- Ubah `User` ke koneksi shared; accessor `nama_lengkap`; relasi unit.
- `hasPermission`/`hasRole` memakai pivot `user_roles` + cache per request.
- Hapus register/CRUD user lokal; ganti dengan daftar user shared + assign role.
- Drop FK `import_batches_user_id_foreign`; `user_id` menjadi shared ID.
- Test login sample user, user tanpa role, dan rollback.

**Opsi A (jangka panjang, belum dijalankan):**

- Pindahkan tabel aset ke schema `assets` di `db_user`.
- Buat `assets.user_roles`; mapping admin.
- Sesuaikan `User`/`Unit` model, auth, role/permission.
- Hapus registrasi; ubah `UserController` menjadi `AssetUserController`.
- Set session/cookie/cache/queue terpisah.
- Test login 331 user (sample) dan permission.

**Deliverable:** user/unit satu sumber, login berfungsi, RBAC aman.

### Phase 3 — PIC linkage dan mapping (1–1,5 hari)

- Migration `pic_user_id` + index + FK (Opsi A) / tanpa FK (Opsi B).
- Model relation, accessor, scope/filter.
- `PicNameNormalizer`, `PicMappingService`.
- Tabel `pic_aliases` + halaman review/CSV.
- Command `assets:map-pic`.
- Update form create/edit/index/show/public.
- Backfill 20 kandidat kuat; review 42 + 29 manual; 2 nilai diabaikan.
- Feature test filter/PIC.

**Deliverable:** PIC terhubung, laporan mapping, fallback legacy aman.

### Phase 4 — Serah terima aset (1,5–2 hari)

- Migration `asset_handovers` + sequence dokumen.
- Model, relation, policy, service.
- FormRequest/Response/Controller/route.
- Views index/create/show/print + riwayat di show aset.
- Permission/menu.
- Transaksi + lock + validasi.
- Feature test: old/new PIC, aset tanpa PIC, rollback, duplicate PIC.
- UAT cetak berita acara.

**Deliverable:** fitur serah terima end-to-end.

### Phase 5 — Integrasi import + sisa controller (1–1,5 hari)

- Resolve PIC di `DataFilterService`/`ImportService`.
- Pindahkan ownership check ke `ImportBatchPolicy`.
- Refactor `ExcelImportController`, `RoleController`, `PermissionController`, `QRCodeController`, `DashboardController`.
- Pindahkan `getAvailableFields` ke service/config.
- Update menu/permission seeder.
- Perbaiki copy dashboard.

**Deliverable:** semua controller memakai pola request/response/service; import PIC berfungsi.

### Phase 6 — QA, UAT, rollout (1–2 hari)

- Jalankan full test suite.
- Data reconciliation.
- UAT per role: admin, asset manager, viewer.
- Uji handover + cetak.
- Uji import file contoh (`sampleExcel/FA TERAMEDIK-SEPTEMBER 2025.xlsx`).
- Performance check (index filter, sidebar query).
- Deploy + monitoring 1x24 jam.
- Update `TASKS.md` dan dokumentasi.

**Deliverable:** go-live, laporan UAT, rollback plan teruji.

**Total estimasi:** 7–10 hari kerja (Opsi A), 5–7 hari (Opsi B).

---

## 7. Testing dan QA

### 7.1 Feature test minimum

```text
tests/Feature/Auth/LoginTest.php
tests/Feature/FixedAsset/IndexFilterTest.php
tests/Feature/FixedAsset/StoreUpdateTest.php
tests/Feature/FixedAsset/PicFilterTest.php
tests/Feature/Handover/CreateHandoverTest.php
tests/Feature/Handover/PrintHandoverTest.php
tests/Feature/Import/PicResolutionTest.php
tests/Feature/Role/PermissionTest.php
```

### 7.2 Unit test

- `PicNameNormalizerTest` — title, gelar, tanda baca, nama kosong.
- `PicMappingServiceTest` — exact, fuzzy, ambiguous, ignored.
- `HandoverNumberGeneratorTest` — format dan uniqueness.
- `FixedAssetServiceTest` — filter status fallback legacy, sync PIC.

### 7.3 Skenario UAT

| No | Skenario | Hasil yang diharapkan |
|---|---|---|
| 1 | Login user `sistem-user` di `assets_rs` | Berhasil, nama/unit tampil. |
| 2 | User tanpa role login | Tidak error; menu terbatas. |
| 3 | Admin assign role aset | Role tersimpan, menu berubah. |
| 4 | Filter aset by PIC | Hanya aset PIC tersebut. |
| 5 | Create aset dengan PIC user | `pic_user_id` dan `pic` terisi. |
| 6 | Create aset tanpa PIC | Berhasil, PIC null. |
| 7 | Handover aset dengan PIC lama | Riwayat menampilkan old/new, aset berubah. |
| 8 | Handover aset tanpa PIC | Old PIC null, new PIC tersimpan. |
| 9 | Handover ke PIC yang sama | Ditolak dengan pesan. |
| 10 | Cetak berita acara | Data old/new/tanggal/asset benar. |
| 11 | Import file contoh dengan PIC | PIC cocok terisi; tidak cocok warning. |
| 12 | User dihapus di sistem-user | `pic_user_id` menjadi null; nama lama tetap di riwayat. |
| 13 | Session kedua aplikasi | Login di satu aplikasi tidak logout aplikasi lain. |
| 14 | Rollback staging | Data kembali seperti sebelum migrasi. |

### 7.4 Performance

- Eager load: `fixed_assets.picUser.unit`, `assetHandovers.toUser`, `fromUser`.
- Index: `fixed_assets.pic_user_id`, `asset_handovers.fixed_asset_id`, `asset_handovers.handover_date`, `pic_aliases.normalized_alias`.
- Cache permission per request di `User`.
- Pagination tetap 15/25; jangan load semua 3.826 aset.
- Cek query sidebar setelah `hasPermission` di-cache.

---

## 8. Risiko dan Mitigasi

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Data aset hilang saat pindah schema | Tinggi | Backup, dry-run staging, row-count reconciliation, rollback dump. |
| Migration `sistem-user` menghapus role aset | Tinggi | Tabel aset di schema `assets`, bukan `public`; jangan jalankan migration sistem-user setelah merge. |
| Login lama tidak berlaku | Sedang | Komunikasi, reset password, uji sample 331 user, sediakan fallback admin. |
| User tanpa role error | Sedang | Null-safe `hasPermission`, default role viewer/no menu, UAT. |
| PIC salah map | Sedang | Confidence threshold, review manual, simpan `pic` asli, mudah dikoreksi. |
| Tabrakan cookie/session | Sedang | `SESSION_COOKIE`, `SESSION_TABLE`, `CACHE_PREFIX` berbeda; uji dua aplikasi. |
| FK user dihapus | Rendah–sedang | `ON DELETE SET NULL` + snapshot nama; cleanup job untuk Opsi B. |
| Cross-DB query tidak bisa join (Opsi B) | Sedang | Resolve ID dulu, `whereIn`, hindari `whereHas` lintas koneksi. |
| Master status/kondisi kotor | Sedang | Task cleanup terpisah; filter fallback legacy. |
| Import besar memblokir | Sedang | Queue/`dispatchSync` sudah ada; pastikan tidak ada batch berjalan saat migrasi. |
| Rollback rumit | Tinggi | Simpan `db_asset` read-only, tag rilis, uji rollback di staging. |

---

## 9. Keputusan yang Dibutuhkan Sebelum Implementasi

1. **Opsi arsitektur:** ✅ **Opsi B dipilih 2026-12-03.** Fokus berikutnya adalah D2–D6; Opsi A hanya target jangka panjang.
2. **Siapa pemilik review mapping PIC?** 93 nilai: 20 kandidat kuat diverifikasi, 42 review, 29 belum cocok, 2 diabaikan. Perlu 1–2 hari kerja user/HR/IT.
3. **Kebijakan role aset:** role apa saja, siapa yang mendapat akses, apakah per unit?
4. **Apakah user management di `assets_rs` dihapus total** dan diganti halaman assign role? Rekomendasi: ya.
5. **Ruang lingkup handover:** satu aset per dokumen (MVP) atau bulk handover? Cetak HTML atau PDF? Perlu upload lampiran?
6. **Apakah PIC di form edit dikunci** dan perubahan hanya lewat handover? Rekomendasi: ya, dengan halaman mapping untuk koreksi data.
7. **Jadwal downtime** dan siapa yang menguji.
8. **Apakah data status/kondisi kotor dibersihkan sekarang** atau task terpisah setelah go-live?
9. **Nama schema:** `assets` (rekomendasi) atau `asset`.
10. **Retensi backup** dan masa `db_asset` read-only.

---

## 10. File Penting yang Dianalisa

### assets_rs

- `app/Http/Controllers/FixedAssetController.php` — CRUD aset, lookup, validasi manual.
- `app/Http/Controllers/ExcelImportController.php` — orkestrasi import.
- `app/Http/Controllers/QRCodeController.php` — QR dan cetak.
- `app/Http/Controllers/AuthController.php` — login/register.
- `app/Http/Controllers/UserController.php` — user lokal + role.
- `app/Http/Controllers/RoleController.php`, `PermissionController.php` — RBAC.
- `app/Http/Controllers/Masters/*` — master data.
- `app/Http/Controllers/DinamicLookupController.php`, `Masters/MasterLookupController.php` — duplikat lookup.
- `app/Models/FixedAsset.php` — model aset, `pic` masih string.
- `app/Models/User.php` — role tunggal, `name`.
- `app/Services/ExcelImportService.php`, `DataFilterService.php`, `ImportBatchService.php`.
- `app/Http/Middleware/CheckPermission.php`.
- `routes/web.php`.
- `resources/views/fixed-assets/{create,edit,index,show,show-public}.blade.php`.
- `resources/views/layouts/app.blade.php` — sidebar dan `hasPermission`.
- `database/migrations/*` — skema aset, user, role, import.
- `database/seeders/{RolePermissionSeeder,MenuPermissionSeeder,DatabaseSeeder}.php`.
- `config/database.php`, `config/session.php`, `config/cache.php`, `config/queue.php`.
- `.env`, `.env.example`.

### sistem-user

- `app/Models/User.php` — `nama_lengkap`, `nip`, `unit_id`.
- `app/Models/Unit.php` — `kode_unit`, `nama_unit`, `status_unit`.
- `app/Http/Controllers/UserController.php`, `UnitController.php`.
- `app/Http/Requests/User/{Store,Update}.php`, `Unit/{Store,Update,AddMember}.php`.
- `app/Http/Services/UserService.php`, `UnitService.php`.
- `app/Services/ActivityLogService.php`, `app/Traits/Auditable.php`.
- `database/migrations/0001_01_01_000000_create_users_table.php`.
- `database/migrations/2026_12_01_000000_simplify_to_user_unit_schema.php` — **drop roles/permissions**.
- `database/migrations/2026_09_14_000001_create_activity_logs_table.php`.
- `routes/web.php`.
- `resources/views/users/*`, `units/*`, `layouts/*`.

---

## 11. Catatan Penutup

- Dokumen ini **belum mengubah kode produksi atau database**. Semua perubahan akan dicatat di `TASKS-SINKRONISASI-USER-UNIT.md`.
- Setelah Opsi A/B dipilih, perbarui bagian **Keputusan** di dokumen ini dan status task terkait.
- Task board wajib diperbarui setiap kali task dimulai/selesai, disertai bukti (file, command, hasil test, screenshot).
- Jika ada perubahan ruang lingkup (mis. bulk handover, PDF, notifikasi), tambahkan task baru dan catat di **Update Log** task board.
