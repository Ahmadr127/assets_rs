# Desain Implementasi — Replika Tabel User/Unit (Opsi B, revisi)

> **Status:** IMPLEMENTED (B1) — revisi D1, 2026-12-03.
> **Database:** `db_asset` (assets_rs) + `db_user` (sistem-user), PostgreSQL 17.
> **Dokumen induk:** [PLAN-SINKRONISASI-USER-UNIT.md](PLAN-SINKRONISASI-USER-UNIT.md)
> **Task board:** [TASKS-SINKRONISASI-USER-UNIT.md](TASKS-SINKRONISASI-USER-UNIT.md)
> **Baseline:** [baseline-2026-12-03.txt](baseline-2026-12-03.txt)

---

## 0. Ringkasan Revisi

Versi pertama desain ini membaca `db_user.users`/`units` secara **live** lewat koneksi
`shared`. Itu dibatalkan karena:

1. Tidak ada integritas referensial (PIC/handover hanya menyimpan angka tanpa FK).
2. Setiap render halaman aset menambah query lintas database.
3. Filter/laporan PIC harus resolve ID dulu (tidak bisa join).
4. `import_batches`, `pic_aliases`, dan handover menyimpan ID user yang tak bisa divalidasi DB.

**Keputusan final (D1 revisi):** tabel `users` dan `units` di `db_asset` adalah **replika**
dari `sistem-user`, diisi oleh command `php artisan users:sync`. PIC dan handover memakai
**FK lokal** ke `db_asset.users` / `db_asset.units`.

---

## 1. Prinsip

1. **Sumber kebenaran tetap `db_user`.** User/unit dibuat dan diubah di aplikasi `sistem-user`.
2. **`db_asset.users` dan `db_asset.units` adalah replika**, bukan tabel yang dikelola manual.
3. **Sinkronisasi satu arah** `db_user` → `db_asset` lewat command `users:sync` (idempoten).
4. **PIC dipilih dari tabel user aset** (`db_asset.users`), dengan FK lokal.
5. **Role aset tetap lokal** (`users.role_id` → `roles` → `role_permission`); tidak ada di sumber.
6. **Password lokal tidak ditimpa** oleh sinkronisasi sampai cutover auth (B2).
7. **Koneksi `shared` hanya dipakai command sinkronisasi**; runtime aplikasi tidak menyentuh `db_user`.

---

## 2. Topologi

```text
┌─────────────────────┐        ┌─────────────────────┐
│    sistem-user      │        │     assets_rs       │
│  (Laravel, UI user) │        │ (Laravel, UI aset)  │
└─────────┬───────────┘        └──────────┬──────────┘
          │                               │
          │ default                       │ default
          ▼                               ▼
   ┌──────────────┐   users:sync   ┌──────────────────┐
   │   db_user    │ ──────────────▶│    db_asset      │
   │  users       │   (read-only)  │  users (replika) │
   │  units       │                │  units (replika) │
   └──────────────┘                │  fixed_assets    │
                                   │  asset_handovers │
                                   │  pic_aliases     │
                                   │  roles/perms     │
                                   └──────────────────┘
```

| Koneksi | Database | Dipakai untuk |
|---|---|---|
| `pgsql` (default) | `db_asset` | **semua** operasi runtime: user, unit, aset, handover, role, import, session |
| `shared` | `db_user` | **hanya** `UserSyncService` (command `users:sync`) |

---

## 3. Skema Replika

### 3.1 `db_asset.units`

```sql
CREATE TABLE units (
    id            bigserial PRIMARY KEY,      -- sama dengan db_user.units.id
    kode_unit     varchar(255) NOT NULL UNIQUE,
    nama_unit     varchar(255) NOT NULL,
    deskripsi_unit text NULL,
    status_unit   varchar(255) NOT NULL DEFAULT 'aktif',
    created_at    timestamp NULL,
    updated_at    timestamp NULL
);
```

### 3.2 `db_asset.users` (kolom tambahan)

```sql
ALTER TABLE users
    ADD COLUMN nama_lengkap varchar(255) NULL AFTER name,
    ADD COLUMN nip          varchar(255) NULL AFTER nama_lengkap,
    ADD COLUMN unit_id      bigint NULL REFERENCES units(id) ON DELETE SET NULL,
    ADD COLUMN synced_at    timestamp NULL;

CREATE INDEX users_nip_index ON users (nip);
```

Kolom lama dipertahankan:

| Kolom | Peran setelah revisi |
|---|---|
| `name` | Diisi ulang dari `nama_lengkap` (kompatibilitas view/lama) |
| `username`, `email` | Replika dari sumber; unik |
| `password` | **Lokal**. Tidak ditimpa saat sync; user baru diberi password acak |
| `role_id` | **Lokal**. FK ke `roles`; tidak ada di sumber |
| `synced_at` | Jejak sinkronisasi terakhir |

### 3.3 FK lokal

```sql
-- PIC aset
ALTER TABLE fixed_assets
    ADD CONSTRAINT fixed_assets_pic_user_id_foreign
    FOREIGN KEY (pic_user_id) REFERENCES users(id) ON DELETE SET NULL;

-- Serah terima
ALTER TABLE asset_handovers
    ADD FOREIGN KEY (from_user_id) REFERENCES users(id) ON DELETE SET NULL,
    ADD FOREIGN KEY (to_user_id)   REFERENCES users(id) ON DELETE SET NULL,
    ADD FOREIGN KEY (from_unit_id) REFERENCES units(id) ON DELETE SET NULL,
    ADD FOREIGN KEY (to_unit_id)   REFERENCES units(id) ON DELETE SET NULL,
    ADD FOREIGN KEY (created_by)   REFERENCES users(id) ON DELETE SET NULL,
    ADD FOREIGN KEY (updated_by)   REFERENCES users(id) ON DELETE SET NULL;

-- Mapping PIC
ALTER TABLE pic_aliases
    ADD FOREIGN KEY (user_id)     REFERENCES users(id) ON DELETE SET NULL,
    ADD FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL;
```

### 3.4 Tabel yang dihapus

| Objek | Alasan |
|---|---|
| `user_roles` | Redundan; role aset disimpan di `users.role_id` |
| `App\Models\UserRole` | Tidak dipakai lagi |
| `Database\Seeders\UserRoleSeeder` | Tidak dipakai lagi |
| `App\Models\SharedUser`, `App\Models\SharedUnit` | Diganti `User`/`Unit` lokal |
| `App\Rules\ExistsInSharedUsers` | Diganti `exists:users,id` |

---

## 4. Sinkronisasi (`users:sync`)

### 4.1 Perilaku

```powershell
php artisan users:sync --dry-run   # hitung perubahan, tanpa menulis
php artisan users:sync             # tulis ke db_asset
```

| Aspek | Perilaku |
|---|---|
| Arah | `db_user` → `db_asset` (satu arah) |
| Kunci | `id` (ID disalin apa adanya agar referensi antar-aplikasi konsisten) |
| Unit | `updateOrCreate` berdasarkan `id` |
| User | `updateOrCreate` berdasarkan `id` |
| Password | **Tidak disentuh** untuk user yang sudah ada; user baru diberi password acak |
| Role | **Tidak disentuh**; user baru mendapat role default `user` |
| User hilang di sumber | **Tidak dihapus**; hanya dilaporkan (`users_missing`) |
| Idempoten | Ya — dijalankan dua kali berturut-turut menghasilkan 0 perubahan |
| Transaksi | Satu transaksi untuk seluruh batch |
| Sequence | Setelah sync, `users_id_seq`/`units_id_seq` dinaikkan ke `MAX(id)` (PostgreSQL) |

### 4.2 Output

```text
+-------+------+------------+-------+---------------------+
| Tabel | Baru | Diperbarui | Tetap | Tidak ada di sumber |
+-------+------+------------+-------+---------------------+
| units | 55   | 0          | 0     | -                   |
| users | 330  | 1          | 0     | 0                   |
+-------+------+------------+-------+---------------------+
```

### 4.3 Kapan dijalankan

- Setelah ada penambahan/perubahan/penonaktifan user di `sistem-user`.
- Disarankan terjadwal harian (mis. `Schedule::command('users:sync')->dailyAt('02:00')`).
- Sebelum go-live atau setelah import user massal.

### 4.4 Catatan penting

- **Jangan** membuat/menghapus user lewat UI `assets_rs` — perubahan akan tertimpa atau
  membuat data tidak sinkron. `UserController` hanya mengatur `role_id`.
- Sinkronisasi **tidak menghapus** user yang hilang agar riwayat aset/handover tidak rusak.
  Jika perlu, nonaktifkan di sumber dan tangani manual.
- ID user **wajib** sama antar database. Jangan pernah `TRUNCATE users` di `db_asset`
  lalu biarkan sequence berjalan sendiri.

---

## 5. Model

### 5.1 `App\Models\User`

```php
class User extends Authenticatable
{
    protected $fillable = [
        'name', 'nama_lengkap', 'nip', 'username', 'email',
        'password', 'role_id', 'unit_id', 'synced_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'synced_at' => 'datetime',
        ];
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->nama_lengkap ?: ($this->name ?? '');
    }

    public function unit(): BelongsTo { return $this->belongsTo(Unit::class, 'unit_id'); }
    public function role(): BelongsTo { return $this->belongsTo(Role::class); }

    public function hasRole($role): bool { /* null-safe, string atau Role */ }
    public function hasPermission($permission): bool { /* null-safe via role */ }
}
```

`display_name` adalah satu-satunya cara membaca nama user di view/PDF agar konsisten.

### 5.2 `App\Models\Unit`

```php
class Unit extends Model
{
    protected $fillable = ['kode_unit', 'nama_unit', 'deskripsi_unit', 'status_unit'];

    public function users(): HasMany { return $this->hasMany(User::class, 'unit_id'); }
    public function scopeActive($query) { return $query->where('status_unit', 'aktif'); }
}
```

### 5.3 Relasi aset & handover

```php
// FixedAsset
public function picUser(): BelongsTo
{
    return $this->belongsTo(User::class, 'pic_user_id');
}

public function getPicDisplayAttribute(): string
{
    return $this->picUser?->display_name ?: ($this->pic ?: '-');
}

// AssetHandover
public function fromUser(): BelongsTo  { return $this->belongsTo(User::class, 'from_user_id'); }
public function toUser(): BelongsTo    { return $this->belongsTo(User::class, 'to_user_id'); }
public function fromUnit(): BelongsTo  { return $this->belongsTo(Unit::class, 'from_unit_id'); }
public function toUnit(): BelongsTo    { return $this->belongsTo(Unit::class, 'to_unit_id'); }
public function creator(): BelongsTo   { return $this->belongsTo(User::class, 'created_by'); }
```

---

## 6. Validasi

Karena semua tabel berada di `db_asset`, validasi memakai rule bawaan:

```php
'pic_user_id' => 'nullable|integer|exists:users,id',
'to_user_id'  => ['required', 'integer', 'exists:users,id'],
'user_id'     => ['nullable', 'integer', 'exists:users,id'],
```

Tidak ada lagi custom rule lintas koneksi. `ON DELETE SET NULL` pada FK menjadi jaring
pengaman terakhir bila user benar-benar dihapus dari `db_asset.users`.

---

## 7. Pencarian User (picker PIC)

Endpoint `GET /lookup/users?q=...` mencari di `db_asset.users`:

```php
$query = User::query()->with('unit:id,kode_unit,nama_unit');
LikeSearch::any($query, ['nama_lengkap', 'nip', 'username', 'email'], $search);
$users = $query->orderBy('nama_lengkap')->limit(20)->get([...]);
```

`LikeSearch` memakai `LOWER(kolom) LIKE ?` agar portabel (PostgreSQL produksi, SQLite test).
Response berisi `id`, `text` (nama + unit), `nama_lengkap`, `nip`, `username`, `unit_id`, `unit`.

---

## 8. PIC Linkage

### 8.1 Kolom

`fixed_assets.pic_user_id` — FK ke `users.id`, `ON DELETE SET NULL`.

Kolom `pic` (varchar) tetap dipertahankan sebagai:
- fallback untuk 1.215 aset yang PIC-nya masih teks,
- snapshot teks asli,
- cadangan bila `pic_user_id` null.

### 8.2 Mapping PIC lama (`pic_aliases`)

| Kolom | Tipe | Catatan |
|---|---|---|
| `alias` | varchar(255) unique | teks PIC asli |
| `normalized_alias` | varchar(255) index | **tidak unique** (varian teks bisa menyatu) |
| `user_id` | bigint null | FK `users.id` |
| `status` | varchar(20) | `pending`, `mapped`, `ignored` |
| `confidence` | numeric(5,4) | 0–1 |
| `notes` | text | catatan review |
| `verified_by` | bigint null | FK `users.id` |
| `verified_at` | timestamp | — |

Alur:
1. `assets:import-pic-aliases` → 93 alias `pending`.
2. User mereview di menu **Mapping PIC** (`/pic-aliases`): pilih user atau `ignored`.
3. `assets:map-pic --dry-run` → cek jumlah.
4. `assets:map-pic --apply` → isi `fixed_assets.pic_user_id` dari alias `mapped`.
5. Kolom `pic` tidak diubah.

### 8.3 Filter PIC

Karena satu database, filter bisa langsung memakai kolom:

```php
// terhubung
$query->whereNotNull('pic_user_id');

// belum terhubung
$query->whereNull('pic_user_id')->whereNotNull('pic')->where('pic', '<>', '');
```

Eager load `picUser.unit` hanya untuk tampilan.

---

## 9. Serah Terima

### 9.1 Skema `asset_handovers`

| Kolom | Tipe | Catatan |
|---|---|---|
| `fixed_asset_id` | bigint | FK `fixed_assets`, restrict |
| `document_number` | varchar(100) unique | `BAST/YYYY/NNNN` |
| `handover_date` | date | wajib |
| `from_user_id` | bigint null | FK `users.id` |
| `from_pic_name` | varchar(255) null | snapshot |
| `from_unit_id` | bigint null | FK `units.id` |
| `to_user_id` | bigint null | FK `users.id` |
| `to_pic_name` | varchar(255) | snapshot wajib |
| `to_unit_id` | bigint null | FK `units.id` |
| `location_id`, `condition_id`, `status_id` | bigint null | FK master aset |
| `notes` | text | — |
| `attachment_path` | varchar(500) | opsional |
| `status` | varchar(20) | `draft`, `completed`, `cancelled` |
| `created_by`, `updated_by` | bigint null | FK `users.id` |

Nomor dokumen:

```sql
CREATE SEQUENCE asset_handover_number_seq START 1;
```

Service memakai `nextval()` di PostgreSQL; untuk driver lain (test SQLite) memakai
`MAX(document_number)` agar test suite tetap jalan.

### 9.2 Alur service

```php
return DB::transaction(function () use ($asset, $data, $actorId) {
    $locked   = FixedAsset::whereKey($asset->getKey())->lockForUpdate()->firstOrFail();
    $fromUser = $locked->picUser;
    $toUser   = User::with('unit')->find($data['to_user_id']);

    // tolak user tidak ada / PIC sama
    $toName = mb_substr($toUser->display_name, 0, 255);

    $handover = AssetHandover::create([
        'fixed_asset_id'  => $locked->id,
        'document_number' => $this->nextDocumentNumber($data['handover_date']),
        'handover_date'   => $data['handover_date'],
        'from_user_id'    => $fromUser?->id,
        'from_pic_name'   => $fromUser ? mb_substr($fromUser->display_name, 0, 255) : $locked->pic,
        'from_unit_id'    => $fromUser?->unit_id,
        'to_user_id'      => $toUser->id,
        'to_pic_name'     => $toName,
        'to_unit_id'      => $toUser->unit_id,
        'status'          => AssetHandover::STATUS_COMPLETED,
        'created_by'      => $actorId ?? auth()->id(),
        // location/condition/status/notes/attachment...
    ]);

    $locked->update(['pic_user_id' => $toUser->id, 'pic' => $toName]);

    return $handover;
});
```

Karena semua tabel ada di `db_asset`, seluruh operasi **atomik** (tidak ada lagi
perbedaan antara validasi user dan penulisan).

### 9.3 UI

- `fixed-assets/{asset}/handovers` — riwayat
- `fixed-assets/{asset}/handovers/create` — form
- `handovers/{handover}` — detail
- `handovers/{handover}/print` — berita acara HTML + `window.print()`
- Section riwayat di `fixed-assets/show.blade.php`
- Permission: `manage_asset_handovers` (route) + `menu_asset_handovers` (tombol/menu),
  terpisah dari `manage_fixed_assets`. Ditambahkan lewat migration
  `2026_12_03_000008_add_pic_mapping_and_handover_permissions.php`.

---

## 10. Login & User Management

### 10.1 Login (masih lokal, B1)

`AuthService::attempt()` mencari user di `db_asset.users` berdasarkan `username` atau `email`,
lalu `Hash::check` ke `password` lokal.

- Registrasi publik **dihapus** (`/register` → 404).
- User non-admin hasil sync belum bisa login (password acak) sampai cutover B2.
- Admin lokal (`id = 1`) tetap bisa login; password **tidak** diubah oleh sync.

### 10.2 User management

`UserController` hanya:

| Method | Perilaku |
|---|---|
| `index` | Daftar user replika + filter (cari, unit, role) + statistik sync |
| `edit` | Form **role saja**; data induk read-only |
| `update` | Hanya menulis `role_id` |
| `create`/`store`/`destroy` | Route dihapus; permintaan diarahkan ke pesan "kelola di sistem-user" |

---

## 11. Konsistensi

| Kejadian | Efek |
|---|---|
| User baru di `sistem-user` | Belum terlihat di `assets_rs` sampai `users:sync` dijalankan |
| Nama/unit user diubah | Terlihat setelah `users:sync`; snapshot handover lama tetap |
| User dihapus di `db_asset` | FK `ON DELETE SET NULL` mengosongkan PIC; snapshot handover tetap |
| Role diubah di `assets_rs` | Berlaku pada request berikutnya; **tidak** tertimpa sync |
| Password diubah di `assets_rs` | **Tidak** tertimpa sync |

Pemeriksaan berkala:

```sql
-- user lokal yang tidak ada di sumber (dilaporkan command)
SELECT count(*) FROM users WHERE synced_at IS NULL;

-- PIC terhubung vs belum
SELECT count(*) FILTER (WHERE pic_user_id IS NOT NULL) AS terhubung,
       count(*) FILTER (WHERE pic_user_id IS NULL AND btrim(coalesce(pic,'')) <> '') AS belum
FROM fixed_assets;
```

---

## 12. Testing

Suite berjalan di SQLite in-memory (`php artisan test`), 30 test / 58 assertion:

- `tests/Unit/PicNameNormalizerTest.php` — 13 kasus normalisasi.
- `tests/Feature/LocalUserArchitectureTest.php` — 15 test:
  - validasi `pic_user_id` terhadap `users` lokal (valid lolos, invalid ditolak),
  - relasi `picUser`/`unit` + accessor `pic_display`,
  - fallback teks PIC lama,
  - handover: snapshot lama/baru, perpindahan PIC, PIC sama ditolak, user tidak ada ditolak,
  - alias PIC hanya bisa `mapped` ke user lokal + apply ke aset legacy,
  - login lokal berhasil/gagal,
  - `/register` tidak tersedia,
  - halaman users hanya menampilkan replika,
  - create user via UI ditolak,
  - lookup user mengembalikan unit,
  - seeder hanya membuat role `admin`/`user`.

Portabilitas test dijaga oleh:
- guard `DB::getDriverName()` di migration legacy PostgreSQL-only,
- fallback nomor dokumen handover untuk non-PostgreSQL,
- `App\Support\LikeSearch` untuk pencarian case-insensitive.

---

## 13. Risiko & Mitigasi

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Lupa menjalankan `users:sync` | User/unit baru tidak muncul | Jadwalkan harian + tampilkan `synced_at` di UI users |
| ID user berbeda antar DB | PIC/handover menunjuk user salah | ID disalin apa adanya; jangan reset sequence sumber |
| User dihapus di sumber | Replika masih ada (tidak dihapus) | Command melaporkan `users_missing`; tindakan manual |
| Password user hasil sync acak | User non-admin belum bisa login | Disengaja sampai cutover B2 |
| Dua sumber data saat transisi | Perubahan role/password bisa tertimpa bila sync salah | Sync **tidak** menyentuh `password` dan `role_id` |
| `users.name` dan `nama_lengkap` tidak sinkron | Tampilan ganda | Sync mengisi keduanya; view memakai `display_name` |

---

## 14. Kapan Pindah ke Opsi A (satu database)

Pertimbangkan Opsi A jika:

- integritas FK lintas aplikasi menjadi kebutuhan audit wajib;
- laporan lintas user/aset makin kompleks;
- ada jendela downtime yang disetujui.

Migrasi replika → satu database tidak membuang data: tabel `users`/`units` lokal cukup
di-drop, lalu `assets_rs` diarahkan ke `db_user` dengan `search_path=assets,public`.

---

## 15. Keputusan

| ID | Keputusan | Status |
|---|---|---|
| D1 | **Replika tabel** user/unit via `users:sync`; PIC FK lokal | ✅ DECIDED 2026-12-03 (revisi) |
| D2 | User mereview 93 alias PIC lewat `/pic-aliases` | ✅ DECIDED 2026-12-03 |
| D3 | Role hanya `admin` dan `user`; disimpan di `users.role_id` | ✅ DECIDED 2026-12-03 |
| D4 | Handover MVP: satu aset per dokumen + cetak HTML | ✅ DECIDED 2026-12-03 |
| D5 | PIC hanya berubah lewat handover | ✅ DECIDED 2026-12-03 |
| D6 | B1 dulu; cutover auth B2 ditunda | ✅ DECIDED 2026-12-03 |
| D7 | Nama schema (tidak relevan) | ⚪ N/A |
| D8 | Pembersihan master status/kondisi legacy | ⛔ OPEN |
