# Assets RS â€” Sistem Manajemen Aset Rumah Sakit

Aplikasi manajemen aset tetap rumah sakit berbasis **Laravel 12**: pendataan aset, PIC, serah terima aset (berita acara + cetak), QR code label aset, dan import data dari Excel.

Tabel `users` dan `units` di aplikasi ini adalah **replika** dari database `sistem-user`. Sinkronisasi berjalan **otomatis saat user login** (just-in-time) dan bisa ditarik sekaligus lewat tombol **Sinkronkan** di halaman Users â€” tanpa perlu command line.

---

## 1. Kebutuhan Sistem

| Kebutuhan | Versi / Catatan |
|---|---|
| PHP | **8.2+** (diuji pada 8.4) |
| Ekstensi PHP | `pdo_pgsql`, `pgsql`, `mbstring`, `openssl`, `fileinfo`, `zip`, `gd`, `intl`, `bcmath` |
| Composer | 2.x |
| Node.js + npm | Untuk build aset frontend (Vite + Tailwind) |
| Database | **PostgreSQL** (produksi). SQLite didukung untuk pengembangan lokal & testing |
| Web server | Apache/Nginx, atau `php artisan serve` untuk lokal |

Cek ekstensi yang sudah aktif:

```bash
php -m
```

---

## 2. Setup Cepat

```bash
# 1. Ambil kode & masuk ke folder proyek
git clone <repo-url> assets_rs
cd assets_rs

# 2. Install dependency PHP & JavaScript
composer install
npm install

# 3. Siapkan file environment
cp .env.example .env          # Windows PowerShell: Copy-Item .env.example .env

# 4. Generate application key
php artisan key:generate

# 5. Sesuaikan koneksi database di .env (lihat bagian 3)

# 6. Buat struktur tabel + data awal (role, permission, format cetak, admin)
php artisan migrate --seed

# 7. Build aset frontend (WAJIB â€” layout memakai @vite)
npm run build

# 8. Jalankan aplikasi
php artisan serve
```

Buka `http://127.0.0.1:8000` â€” Anda akan diarahkan ke halaman login.

---

## 3. Konfigurasi Database

### 3.1 Database utama (`db_asset`)

Aplikasi menyimpan seluruh data aset di database ini. Buat database-nya terlebih dahulu:

```bash
# PostgreSQL
createdb -U postgres db_asset

# atau lewat psql
psql -U postgres -c "CREATE DATABASE db_asset;"
```

Lalu sesuaikan `.env`:

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=db_asset
DB_USERNAME=postgres
DB_PASSWORD=password_anda
```

> **Perhatian:** nilai bawaan `.env.example` masih `DB_DATABASE=starter`. Ganti menjadi `db_asset`.

### 3.2 Database sumber user (`db_user`) â€” opsional

Hanya diperlukan bila Anda ingin **menyinkronkan** user & unit dari `sistem-user`. Tanpa koneksi ini, login user yang sudah ada di tabel lokal tetap berjalan; hanya penarikan user baru yang tidak bisa dilakukan.

```dotenv
SHARED_DB_HOST=127.0.0.1
SHARED_DB_PORT=5432
SHARED_DB_DATABASE=db_user
SHARED_DB_USERNAME=postgres
SHARED_DB_PASSWORD=password_anda

# Opsional â€” kontrol sinkronisasi otomatis
USERS_SYNC_ENABLED=true
USERS_SYNC_JIT=true
USERS_SYNC_COOLDOWN=60
```

Struktur yang diharapkan pada `db_user`:

- `users` â†’ `nama_lengkap`, `nip`, `username`, `email`, `password`, `unit_id`
- `units` â†’ `kode_unit`, `nama_unit`, `deskripsi_unit`, `status_unit`

### 3.3 Menggunakan SQLite untuk pengembangan

Cocok untuk mencoba aplikasi tanpa PostgreSQL:

```dotenv
DB_CONNECTION=sqlite
DB_DATABASE=/path/absolut/ke/database/database.sqlite
```

```bash
touch database/database.sqlite      # Windows: New-Item database/database.sqlite
php artisan migrate --seed
```

---

## 4. Sinkronisasi User & Unit

Tabel `users` dan `units` di aplikasi ini adalah replika `sistem-user`. Sinkronisasi **tidak wajib** dijalankan manual â€” ada dua jalur otomatis:

| Jalur | Kapan | Cakupan |
|---|---|---|
| **Just-in-time (JIT)** | Saat user login dan belum ada di tabel lokal | Satu user tersebut |
| **Tombol "Sinkronkan"** | Saat admin menekan tombol di halaman **Users** | Seluruh user & unit |

Command line tetap tersedia untuk operasi massal atau otomasi:

```bash
# Lihat rencana perubahan tanpa menulis ke database
php artisan users:sync --dry-run

# Terapkan sinkronisasi seluruh user/unit
php artisan users:sync
```

### Cara kerja JIT saat login

1. Login mencari user di tabel lokal `users`.
2. Bila tidak ditemukan, aplikasi menanyakan `sistem-user` (`db_user.users`).
3. Password diverifikasi ke **hash bcrypt di `sistem-user`**.
4. Hanya bila password cocok, user disalin ke tabel lokal beserta hash password-nya.
5. Login berikutnya sepenuhnya lokal, tanpa menyentuh `db_user`.

Percobaan login dengan password salah **tidak** meninggalkan baris user baru.

Perilaku lain yang perlu diketahui:

- **ID disalin apa adanya** dari sumber, agar referensi (PIC, serah terima) tetap konsisten.
- **Password lokal yang sudah ada tidak ditimpa.** Hash sumber hanya dipakai untuk user yang baru disalin.
- **Baris lama hasil sinkronisasi versi sebelumnya** (yang password-nya berupa string acak sehingga tidak bisa login) akan diselaraskan dengan hash `sistem-user` pada login pertama yang berhasil, lalu dicatat di log.
- **`role_id` lokal tidak ditimpa.** Role dikelola di aplikasi ini; user baru otomatis mendapat role `user`.
- User yang hilang di sumber **tidak dihapus**, hanya dilaporkan.
- Bila `sistem-user` tidak dapat dihubungi, login user lokal **tetap berjalan**. Kegagalan koneksi di-cache selama `USERS_SYNC_COOLDOWN` detik agar login tidak menunggu timeout berulang.

### Konfigurasi

| Variabel `.env` | Default | Keterangan |
|---|---|---|
| `USERS_SYNC_ENABLED` | `true` | Matikan untuk memblokir seluruh sinkronisasi |
| `USERS_SYNC_JIT` | `true` | Matikan untuk mematikan penarikan user saat login |
| `USERS_SYNC_COOLDOWN` | `60` | Detik jeda setelah koneksi `sistem-user` gagal |

### Sumber kredensial

Login memakai password dari `sistem-user`. Kolom `password` di `db_user.users` berisi hash **bcrypt**, sehingga bisa diverifikasi dan disalin tanpa mengetahui password aslinya. Karena itu tidak perlu ada migrasi password atau permintaan user mengganti password saat cutover.

> **Catatan:** route `POST /login` dibatasi `throttle:10,1` (10 percobaan per menit) karena login dapat memicu verifikasi ke database `sistem-user`.

---

## 5. Akun Default

Setelah `migrate --seed`, tersedia akun administrator:

| Field | Nilai |
|---|---|
| Email | `admin@example.com` |
| Username | `admin` |
| Password | `password` |

Login menerima **email atau username**. Segera ubah password default ini sebelum dipakai di lingkungan nyata.

### 5.1 Role & permission per fitur

Hak akses memakai tabel `permissions` + pivot `role_permission` (role disimpan di `users.role_id`). Setiap menu dan aksi punya permission sendiri, sehingga role bisa diberi akses bertahap.

| Fitur | Permission aksi | Permission menu |
|---|---|---|
| Dashboard | `view_dashboard` | `menu_dashboard` |
| Fixed Assets (CRUD, import, master data) | `manage_fixed_assets` | `menu_fixed_assets`, `menu_import_data`, `menu_master_*` |
| Mapping PIC (`/pic-aliases`) | `manage_pic_mapping` | `menu_pic_mapping` |
| Serah terima aset | `manage_asset_handovers` | `menu_asset_handovers` |
| User / Role / Permission | `manage_users`, `manage_roles`, `manage_permissions` | `menu_users`, `menu_roles`, `menu_permissions` |

Catatan:

- `manage_fixed_assets` **tidak** memberi akses ke Mapping PIC maupun serah terima â€” keduanya permission terpisah agar bisa didelegasikan.
- Permission aksi memakai `group = NULL`; permission menu memakai `group = 'menu'` dan dipakai sidebar untuk menyembunyikan menu.
- Migration `2026_12_03_000008_add_pic_mapping_and_handover_permissions.php` menambahkan keempat permission baru dan memberikannya ke role `admin` saja (idempoten, aman dijalankan ulang).
- Role `user` bawaan hanya punya `view_dashboard` + `menu_dashboard`. Beri permission tambahan lewat halaman **Roles** bila user perlu mengakses aset atau serah terima.

---

## 6. Menjalankan Aplikasi

### Mode pengembangan

```bash
# Opsi A: satu perintah (server + queue + vite dev)
composer run dev

# Opsi B: manual
php artisan serve
npm run dev
```

### Mode produksi

```bash
npm run build
php artisan migrate --force
php artisan optimize        # cache config, route, view
```

Set juga pada `.env` produksi:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://domain-anda.ac.id
SESSION_SECURE_COOKIE=true
```

> Aplikasi memaksa skema HTTPS secara otomatis saat `APP_ENV=production`.

### Queue

Bawaan `QUEUE_CONNECTION=sync` â€” import Excel diproses langsung dalam request, cocok untuk shared hosting tanpa worker.

Bila memakai driver `database` (file besar, banyak baris), jalankan worker:

```bash
php artisan queue:work --tries=3
```

---

## 7. Perintah Artisan Penting

| Perintah | Fungsi |
|---|---|
| `php artisan users:sync` | Sinkronkan seluruh user & unit dari `sistem-user` (opsional â€” UI & login sudah otomatis) |
| `php artisan users:sync --dry-run` | Simulasi sinkronisasi tanpa menulis |
| `php artisan assets:import-pic-aliases` | Impor teks PIC lama dari CSV ke tabel `pic_aliases` (status `pending`) |
| `php artisan assets:map-pic --dry-run` | Tampilkan rencana pemetaan PIC |
| `php artisan assets:map-pic --apply` | Hubungkan aset ke user berdasarkan alias yang sudah diverifikasi |

Alur pemetaan PIC:

1. `php artisan assets:import-pic-aliases` (template: `docs/pic-mapping-template.csv`)
2. Admin meninjau alias lewat menu **Mapping PIC** (`/pic-aliases`)
3. `php artisan assets:map-pic --dry-run`, lalu `--apply`

---

## 8. Testing

Test memakai SQLite in-memory (lihat `phpunit.xml`), jadi **tidak perlu** menyiapkan database khusus:

```bash
php artisan test

# atau
composer test
```

Menjalankan test tertentu:

```bash
php artisan test --filter=FixedAssetCrudTest
```

Merapikan format kode (Laravel Pint):

```bash
vendor/bin/pint            # Windows: vendor\bin\pint
vendor/bin/pint --test     # cek tanpa mengubah file
```

---

## 9. Troubleshooting

**`could not find driver` saat migrate**
Ekstensi `pdo_pgsql` belum aktif. Aktifkan di `php.ini`:

```ini
extension=pdo_pgsql
extension=pgsql
```

**Halaman tampil tanpa CSS / error `Vite manifest not found`**
Aset frontend belum di-build:

```bash
npm run build
```

**`SQLSTATE[08006]` atau koneksi database gagal**
Periksa `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` di `.env`, lalu:

```bash
php artisan config:clear
```

**Sinkronisasi user gagal koneksi ke `sistem-user`**
Bagian `SHARED_DB_*` belum benar atau database `db_user` belum ada. Login user lokal **tetap berjalan**; hanya penarikan user baru yang tertunda. Perbaiki `.env`, lalu jalankan `php artisan config:clear` dan tekan tombol **Sinkronkan** di halaman Users.

**Login gagal padahal user ada di `sistem-user`**
Periksa pesan di `storage/logs/laravel.log`. Bila sumber tidak bisa dihubungi, aplikasi menyimpan status "tidak tersedia" selama `USERS_SYNC_COOLDOWN` detik â€” login akan gagal sampai masa tenggang habis dan koneksi pulih. Untuk memaksa percobaan ulang segera:

```bash
php artisan cache:clear
```

**Perubahan `.env` tidak berpengaruh**
Bersihkan cache konfigurasi:

```bash
php artisan optimize:clear
```

---

## 10. Struktur Direktori Ringkas

```
app/
â”œâ”€â”€ Console/Commands/     users:sync, assets:map-pic, assets:import-pic-aliases
â”œâ”€â”€ Http/
â”‚   â”œâ”€â”€ Controllers/      controller tipis (menerjemahkan request â†’ service)
â”‚   â”‚   â””â”€â”€ Api/          endpoint JSON (aset, serah terima, user, auth Basic)
â”‚   â”œâ”€â”€ Middleware/       CheckPermission (web), CheckApiPermission (JSON)
â”‚   â”œâ”€â”€ Requests/         validasi & otorisasi form
â”‚   â”œâ”€â”€ Resources/        bentuk JSON untuk API
â”‚   â””â”€â”€ Responses/        penyusunan view/redirect/json
â”œâ”€â”€ Models/               FixedAsset, User (replika), Unit, AssetHandover, PicAlias, AuditLog, ...
â”œâ”€â”€ Policies/             otorisasi kepemilikan batch import
â””â”€â”€ Services/             logika bisnis (aset, handover, import, sinkronisasi user, QR, audit log)

config/imports.php        daftar kolom mapping & status unduhan import
database/migrations/      skema database
database/seeders/         role, permission, menu, format cetak, admin
docs/                     desain teknis, rencana, task board, template CSV
resources/views/          Blade + Tailwind
routes/web.php            seluruh route web
routes/api.php            seluruh route API (HTTP Basic username + password)
```

---

## 11. Dokumentasi Lanjutan

| Dokumen | Isi |
|---|---|
| `docs/API.md` | Referensi API JSON (autentikasi username/password, aset, serah terima, user) |
| `docs/DESIGN-OPSI-B.md` | Desain teknis arsitektur replika user/unit |
| `docs/PLAN-SINKRONISASI-USER-UNIT.md` | Rencana lengkap & analisis |
| `docs/TASKS-SINKRONISASI-USER-UNIT.md` | Task board, decision log, daftar issue |
| `docs/SERAH-TERIMA-ASET.md` | Spesifikasi fitur serah terima aset |
| `docs/pic-mapping-template.csv` | Template CSV pemetaan PIC |

---

## 12. Deployment (Ringkas)

```bash
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
```

Pastikan folder berikut dapat ditulis oleh web server:

```
storage/
bootstrap/cache/
```

Tambahkan cron untuk scheduler (bila nanti dipakai):

```
* * * * * cd /path/ke/assets_rs && php artisan schedule:run >> /dev/null 2>&1
```
