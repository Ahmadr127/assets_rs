# Assets RS — Sistem Manajemen Aset Rumah Sakit

Aplikasi manajemen aset tetap rumah sakit berbasis **Laravel 12**: pendataan aset, PIC, serah terima aset (berita acara + cetak), QR code label aset, dan import data dari Excel.

Tabel `users` dan `units` di aplikasi ini adalah **replika** dari database `sistem-user`. Sinkronisasi dilakukan lewat command `users:sync`, bukan pembacaan lintas database saat runtime.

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

# 7. Build aset frontend (WAJIB — layout memakai @vite)
npm run build

# 8. Jalankan aplikasi
php artisan serve
```

Buka `http://127.0.0.1:8000` — Anda akan diarahkan ke halaman login.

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

### 3.2 Database sumber user (`db_user`) — opsional

Hanya diperlukan bila Anda ingin **menyinkronkan** user & unit dari `sistem-user`. Aplikasi tetap bisa berjalan tanpanya (login memakai tabel `users` lokal).

```dotenv
SHARED_DB_HOST=127.0.0.1
SHARED_DB_PORT=5432
SHARED_DB_DATABASE=db_user
SHARED_DB_USERNAME=postgres
SHARED_DB_PASSWORD=password_anda
```

Struktur yang diharapkan pada `db_user`:

- `users` → `nama_lengkap`, `nip`, `username`, `email`, `password`, `unit_id`
- `units` → `kode_unit`, `nama_unit`, `deskripsi_unit`, `status_unit`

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

Setelah `.env` bagian `SHARED_DB_*` benar dan database `db_user` tersedia:

```bash
# Lihat rencana perubahan tanpa menulis ke database
php artisan users:sync --dry-run

# Terapkan sinkronisasi
php artisan users:sync
```

Perilaku yang perlu diketahui:

- **ID disalin apa adanya** dari sumber, agar referensi tetap konsisten.
- **Password lokal tidak ditimpa.** User baru hasil sinkronisasi diberi password acak sehingga belum bisa login sampai cutover autentikasi dilakukan.
- **`role_id` lokal tidak ditimpa.** Role dikelola di aplikasi ini.
- User yang hilang di sumber **tidak dihapus**, hanya dilaporkan.

Jalankan ulang command ini setiap kali ada perubahan user/unit di `sistem-user` (aman dijalankan berulang — idempoten).

---

## 5. Akun Default

Setelah `migrate --seed`, tersedia akun administrator:

| Field | Nilai |
|---|---|
| Email | `admin@example.com` |
| Username | `admin` |
| Password | `password` |

Login menerima **email atau username**. Segera ubah password default ini sebelum dipakai di lingkungan nyata.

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

Bawaan `QUEUE_CONNECTION=sync` — import Excel diproses langsung dalam request, cocok untuk shared hosting tanpa worker.

Bila memakai driver `database` (file besar, banyak baris), jalankan worker:

```bash
php artisan queue:work --tries=3
```

---

## 7. Perintah Artisan Penting

| Perintah | Fungsi |
|---|---|
| `php artisan users:sync` | Sinkronkan user & unit dari `sistem-user` |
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

**`users:sync` gagal koneksi**
Bagian `SHARED_DB_*` belum benar atau database `db_user` belum ada. Command ini opsional — aplikasi tetap berjalan tanpanya.

**Login gagal padahal user ada**
User hasil `users:sync` diberi password acak dan belum bisa login. Gunakan akun admin lokal, atau set password user tersebut terlebih dahulu.

**Perubahan `.env` tidak berpengaruh**
Bersihkan cache konfigurasi:

```bash
php artisan optimize:clear
```

---

## 10. Struktur Direktori Ringkas

```
app/
├── Console/Commands/     users:sync, assets:map-pic, assets:import-pic-aliases
├── Http/
│   ├── Controllers/      controller tipis (menerjemahkan request → service)
│   ├── Requests/         validasi & otorisasi form
│   └── Responses/        penyusunan view/redirect/json
├── Models/               FixedAsset, User (replika), Unit, AssetHandover, PicAlias, ...
├── Policies/             otorisasi kepemilikan batch import
└── Services/             logika bisnis (aset, handover, import, sinkronisasi user, QR)

config/imports.php        daftar kolom mapping & status unduhan import
database/migrations/      skema database
database/seeders/         role, permission, menu, format cetak, admin
docs/                     desain teknis, rencana, task board, template CSV
resources/views/          Blade + Tailwind
routes/web.php            seluruh route web
```

---

## 11. Dokumentasi Lanjutan

| Dokumen | Isi |
|---|---|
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
