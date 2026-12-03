# Desain Implementasi Opsi B — Dual Connection

> **Status:** APPROVED — keputusan D1, 2026-12-03.
> **Database:** `db_asset` (assets_rs) + `db_user` (sistem-user), PostgreSQL 17.
> **Dokumen induk:** [PLAN-SINKRONISASI-USER-UNIT.md](PLAN-SINKRONISASI-USER-UNIT.md)
> **Task board:** [TASKS-SINKRONISASI-USER-UNIT.md](TASKS-SINKRONISASI-USER-UNIT.md)
> **Baseline:** [baseline-2026-12-03.txt](baseline-2026-12-03.txt)

---

## 1. Prinsip

1. `db_user` adalah **satu-satunya sumber data** untuk `users` dan `units`.
2. `db_asset` tetap menjadi database domain aset: `fixed_assets`, master aset, import, role/permission, PIC alias, dan serah terima.
3. Tidak ada job copy/sync. `assets_rs` membaca `db_user.users`/`units` secara **live** melalui koneksi `shared`.
4. Tidak ada foreign key lintas database. Integritas dijaga oleh:
   - validasi aplikasi ke koneksi `shared`,
   - command pemeriksaan/orphan cleanup,
   - snapshot nama/unit di riwayat serah terima.
5. Perubahan user/unit di `sistem-user` langsung terlihat di `assets_rs` tanpa lag.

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
   ┌──────────────┐                ┌──────────────┐
   │   db_user    │                │   db_asset   │
   │  public      │◄───────────────│  fixed_assets│
   │  users       │  connection    │  roles       │
   │  units       │  "shared"      │  permissions │
   │  activity... │  (read-only)   │  user_roles  │
   └──────────────┘                │  pic_aliases │
                                   │  handovers   │
                                   └──────────────┘
```

Koneksi:

| Koneksi | Database | Dipakai untuk |
|---|---|---|
| `pgsql` (default) | `db_asset` | aset, master, role, permission, import, session, cache, queue |
| `shared` | `db_user` | `users`, `units` (read-only dari sisi assets_rs) |

---

## 3. Konfigurasi

### 3.1 `config/database.php`

Tambahkan koneksi `shared`:

```php
'shared' => [
    'driver' => 'pgsql',
    'host' => env('SHARED_DB_HOST', '127.0.0.1'),
    'port' => env('SHARED_DB_PORT', '5432'),
    'database' => env('SHARED_DB_DATABASE', 'db_user'),
    'username' => env('SHARED_DB_USERNAME', 'postgres'),
    'password' => env('SHARED_DB_PASSWORD', ''),
    'charset' => 'utf8',
    'prefix' => '',
    'prefix_indexes' => true,
    'search_path' => 'public',
    'sslmode' => 'prefer',
],
```

### 3.2 `.env` assets_rs

```env
APP_NAME="Assets RS"

# Database aset (default)
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=db_asset
DB_USERNAME=postgres
DB_PASSWORD=

# Database user/unit (shared, read-only)
SHARED_DB_HOST=127.0.0.1
SHARED_DB_PORT=5432
SHARED_DB_DATABASE=db_user
SHARED_DB_USERNAME=postgres
SHARED_DB_PASSWORD=

# Pisahkan cookie/cache dari sistem-user
SESSION_COOKIE=assets_rs_session
CACHE_PREFIX=assets_rs
```

### 3.3 Rekomendasi hak akses database

Idealnya `assets_rs` memakai dua user database:

| Koneksi | User | Hak |
|---|---|---|
| default | `assets_app` | owner/full di `db_asset` |
| shared | `assets_shared_ro` | `CONNECT` ke `db_user`, `USAGE` schema `public`, `SELECT` hanya `users`, `units` |

Jika masih memakai `postgres`, aplikasi tetap berjalan, tetapi prinsip least privilege belum diterapkan.

### 3.4 Session/cookie

Karena kedua aplikasi biasanya diakses dari host yang sama (beda port), cookie session wajib berbeda:

```env
# assets_rs
SESSION_COOKIE=assets_rs_session
CACHE_PREFIX=assets_rs

# sistem-user
SESSION_COOKIE=sistem_user_session
CACHE_PREFIX=sistem_user
```

`assets_rs` tetap memakai tabel `sessions` di `db_asset`; `sistem-user` memakai `sessions` di `db_user`.

---

## 4. Tahapan Implementasi

Opsi B dikerjakan dua tahap agar login admin tidak langsung terputus.

### Tahap B1 — Shared lookup, PIC, dan serah terima

Tujuan: user/unit sudah dibaca dari `db_user` untuk fitur aset, tetapi login `assets_rs` masih memakai mekanisme lama sampai role matrix siap.

1. Tambah koneksi `shared` dan env.
2. Buat `SharedUser` dan `SharedUnit` (model read-only ke `db_user`).
3. Buat endpoint pencarian user untuk picker PIC.
4. Tambah `fixed_assets.pic_user_id` (bigint, index, tanpa FK).
5. Tambah relasi `picUser()` dan accessor `pic_display`.
6. Buat `pic_aliases`, `PicMappingService`, command mapping.
7. Buat `asset_handovers` (user/unit ID bigint tanpa FK, snapshot nama).
8. Update form/index/show aset + fitur serah terima.
9. Test PIC dan handover.
10. Login masih lokal; role aset masih memakai `users.role_id` lokal.

### Tahap B2 — Cutover auth dan role aset

Tujuan: `assets_rs` login memakai `db_user.users`; role aset memakai pivot `user_roles`.

1. Buat tabel `user_roles` dan model `UserRole`.
2. Map admin `public.users` ke role `admin` aset.
3. Ubah `App\Models\User` ke koneksi `shared`; accessor `name` → `nama_lengkap`; relasi `unit`.
4. Ubah `hasPermission()`/`hasRole()` memakai pivot lokal + cache per request.
5. Hapus/ubah `Role::users()` yang masih mengasumsikan `users.role_id`.
6. Hapus register dan CRUD user lokal; ganti dengan daftar user shared + assign role.
7. Drop FK `import_batches_user_id_foreign`; `import_batches.user_id` menjadi referensi shared user tanpa FK.
8. Pisahkan session/cookie/cache.
9. Buat command pemeriksaan orphan.
10. Test login sample user, user tanpa role, dan rollback.

> **Catatan:** Jangan menjalankan B2 sebelum ada user admin shared dengan password yang diketahui dan role `admin` sudah dipetakan. Jika tidak, aplikasi bisa terkunci.

---

## 5. Model dan Auth (target B2)

### 5.1 `App\Models\User`

```php
namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $connection = 'shared';
    protected $table = 'users';

    protected $fillable = [
        'nama_lengkap', 'nip', 'username', 'email', 'password', 'unit_id',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function getNameAttribute(): string
    {
        return $this->nama_lengkap ?? '';
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function assetRoleAssignments(): HasMany
    {
        return $this->hasMany(UserRole::class, 'user_id');
    }

    public function hasRole(string $role): bool
    {
        $roleIds = $this->assetRoleAssignments()->pluck('role_id');
        return Role::whereIn('id', $roleIds)->where('name', $role)->exists();
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->permissionCache !== null) {
            return in_array($permission, $this->permissionCache, true);
        }

        $roleIds = $this->assetRoleAssignments()->pluck('role_id');

        $this->permissionCache = $roleIds->isEmpty()
            ? []
            : Permission::query()
                ->join('role_permission', 'permissions.id', '=', 'role_permission.permission_id')
                ->whereIn('role_permission.role_id', $roleIds)
                ->pluck('permissions.name')
                ->all();

        return in_array($permission, $this->permissionCache, true);
    }
}
```

Catatan:
- `UserRole`, `Role`, `Permission` berada di koneksi default `db_asset`.
- `$this->assetRoleAssignments()` adalah `hasMany` dari parent shared ke child default; query pivot berjalan di `db_asset`.
- `permissionCache` adalah properti instance (bukan static) agar aman per request/user.
- Jangan memakai `$user->assetRoles()->sync()` karena Eloquent dapat menulis pivot ke koneksi parent. Gunakan `UserRole::where('user_id', ...)->delete()` + insert/upsert di koneksi default.

### 5.2 `App\Models\Unit`

```php
class Unit extends Model
{
    protected $connection = 'shared';
    protected $table = 'units';

    protected $fillable = [
        'kode_unit', 'nama_unit', 'deskripsi_unit', 'status_unit',
    ];

    public function members(): HasMany
    {
        return $this->hasMany(User::class, 'unit_id');
    }
}
```

### 5.3 `App\Models\UserRole`

```php
class UserRole extends Model
{
    protected $table = 'user_roles';
    protected $fillable = ['user_id', 'role_id'];
}
```

### 5.4 `Role` dan `Permission`

- `Role::permissions()` tetap `belongsToMany` di `db_asset`.
- `Role::users()` yang lama (`hasMany(User::class)` → `users.role_id`) **harus dihapus** karena `db_user.users` tidak punya `role_id`.
- Ganti dengan:

```php
public function userRoles(): HasMany
{
    return $this->hasMany(UserRole::class, 'role_id');
}
```

Untuk menampilkan user per role:

```php
$userIds = $role->userRoles()->pluck('user_id');
$users = User::whereIn('id', $userIds)->get();
```

### 5.5 Validasi exists lintas koneksi

Rule `exists:users,id` akan mencari di `db_asset`, bukan `db_user`. Buat custom rule:

```php
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

class ExistsInSharedUsers implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $exists = DB::connection('shared')
            ->table('users')
            ->where('id', $value)
            ->exists();

        if (! $exists) {
            $fail('User tidak ditemukan di database user.');
        }
    }
}
```

Dipakai untuk `pic_user_id`, `to_user_id`, dan `verified_by`.

### 5.6 Login dan user management

- `AuthController::login` tetap mencari `User` (sekarang shared) berdasarkan username/email dan `Hash::check`.
- `showRegister`/`register` dihapus; user hanya dibuat di `sistem-user`.
- `UserController` diganti `AssetUserController`:
  - `index`: daftar user shared + unit + role aset.
  - `edit`: form assign role.
  - `update`: sync `user_roles` lewat `UserRole` (bukan `sync()` relasi).
  - Tidak ada create/delete user.
- `User` tanpa role: `hasPermission()` mengembalikan `false`, sidebar tetap dirender, tidak error 500.

---

## 6. PIC Linkage

### 6.1 Skema

Di `db_asset.fixed_assets`:

```sql
ALTER TABLE fixed_assets ADD COLUMN pic_user_id bigint NULL;
CREATE INDEX fixed_assets_pic_user_id_index ON fixed_assets (pic_user_id);
-- Tidak ada FK ke db_user.users
```

Kolom `pic` (varchar) tetap dipertahankan sebagai:
- fallback untuk 2.611 aset tanpa PIC,
- snapshot teks asli,
- cadangan jika user dihapus/tidak ditemukan.

### 6.2 Relasi model

```php
public function picUser(): BelongsTo
{
    return $this->belongsTo(SharedUser::class, 'pic_user_id');
}

public function getPicDisplayAttribute(): string
{
    return $this->picUser?->nama_lengkap ?: ($this->pic ?: '-');
}
```

`SharedUser` (tahap B1) membaca `db_user.users`; pada B2 relasi diarahkan ke `User` shared.

### 6.3 Pencarian user untuk picker

Endpoint:

```text
GET /lookup/users?q=...
```

Query ke `shared`:

```php
SharedUser::with('unit')
    ->where(function ($q) use ($search) {
        $q->where('nama_lengkap', 'ilike', "%{$search}%")
          ->orWhere('nip', 'ilike', "%{$search}%")
          ->orWhere('username', 'ilike', "%{$search}%");
    })
    ->orderBy('nama_lengkap')
    ->limit(20)
    ->get(['id', 'nama_lengkap', 'nip', 'username', 'unit_id']);
```

Response: `id`, `text` (nama + unit), `nip`, `unit`.

### 6.4 Mapping PIC lama

Tabel `db_asset.pic_aliases`:

| Kolom | Tipe | Catatan |
|---|---|---|
| `id` | bigserial | PK |
| `alias` | varchar(255) unique | teks PIC asli |
| `normalized_alias` | varchar(255) index | hasil normalisasi; **tidak unique** karena varian teks dapat menyatu |
| `user_id` | bigint null | ID `db_user.users`, tanpa FK |
| `status` | varchar(20) | `pending`, `mapped`, `ignored` |
| `confidence` | numeric(5,4) | 0–1 |
| `notes` | text | catatan review |
| `verified_by` | bigint null | ID user shared, tanpa FK |
| `verified_at` | timestamp | — |

> **Catatan implementasi:** `normalized_alias` tidak diberi unique constraint karena data nyata memiliki varian seperti `Umar / Anshar IT` dan `Umar/Anshar IT` yang normalisasinya sama. Keunikan dijaga pada kolom `alias`.

Alur:
1. Import 93 alias dari `pic-mapping-template.csv`.
2. Auto-suggest 20 kandidat kuat, 42 review, 29 belum cocok, 2 ignored.
3. Reviewer memverifikasi; isi `user_id`/`ignored`.
4. `assets:map-pic --apply` mengisi `fixed_assets.pic_user_id` berdasarkan alias `mapped`.
5. `pic` asli tidak diubah.

### 6.5 Filter PIC

Karena tidak bisa join lintas database:

1. Cari user di `shared` berdasarkan nama/unit → `$userIds`.
2. `FixedAsset::whereIn('pic_user_id', $userIds)`.
3. Untuk filter "belum terhubung": `whereNull('pic_user_id')->whereNotNull('pic')`.

Jangan memakai `whereHas('picUser', ...)` untuk filter yang kompleks; eager load `picUser.unit` hanya untuk display.

### 6.6 Orphan cleanup

Command `assets:check-shared-users`:

- Ambil semua ID user shared (chunk).
- Bandingkan dengan:
  - `user_roles.user_id`
  - `fixed_assets.pic_user_id`
  - `pic_aliases.user_id` / `verified_by`
  - `asset_handovers.from_user_id` / `to_user_id`
  - `import_batches.user_id`
- Laporkan ID yang tidak ada.
- `--fix`:
  - `fixed_assets.pic_user_id = NULL` (fallback ke `pic`),
  - hapus `user_roles` yatim,
  - `pic_aliases.user_id = NULL` + status `pending`,
  - handover: **jangan hapus**; `from_pic_name`/`to_pic_name` adalah snapshot. ID boleh tetap sebagai referensi historis.

Jalankan manual setelah ada perubahan user besar, atau schedule harian.

---

## 7. Serah Terima

### 7.1 Skema `db_asset.asset_handovers`

| Kolom | Tipe | Catatan |
|---|---|---|
| `id` | bigserial | PK |
| `fixed_asset_id` | bigint | FK `fixed_assets`, restrict |
| `document_number` | varchar(100) unique | `BAST/YYYY/0001` |
| `handover_date` | date | wajib |
| `from_user_id` | bigint null | ID shared, tanpa FK |
| `from_pic_name` | varchar(255) | snapshot |
| `from_unit_id` | bigint null | snapshot unit |
| `to_user_id` | bigint null | ID shared, tanpa FK |
| `to_pic_name` | varchar(255) | snapshot wajib |
| `to_unit_id` | bigint null | snapshot unit |
| `location_id` | bigint null | FK lokal |
| `condition_id` | bigint null | FK lokal |
| `status_id` | bigint null | FK lokal |
| `notes` | text | — |
| `attachment_path` | varchar(500) | opsional |
| `status` | varchar(20) | `draft`, `completed`, `cancelled` |
| `created_by` | bigint null | ID shared |
| `updated_by` | bigint null | ID shared |
| `created_at`, `updated_at`, `deleted_at` | timestamp | — |

Sequence nomor dokumen:

```sql
CREATE SEQUENCE asset_handover_number_seq START 1;
-- service: BAST/YYYY/ + lpad(nextval(...), 4, '0')
```

### 7.2 Alur service

```php
DB::transaction(function () use ($asset, $data) {
    $locked = FixedAsset::whereKey($asset->id)->lockForUpdate()->firstOrFail();

    $fromUser = $locked->picUser;                 // query shared
    $toUser = SharedUser::with('unit')->find($data['to_user_id']);

    if (! $toUser) {
        throw ValidationException::withMessages([
            'to_user_id' => 'User PIC baru tidak ditemukan.',
        ]);
    }

    if ($fromUser && $fromUser->id === $toUser->id) {
        throw ValidationException::withMessages([
            'to_user_id' => 'PIC baru tidak boleh sama dengan PIC lama.',
        ]);
    }

    $handover = AssetHandover::create([
        'fixed_asset_id' => $locked->id,
        'document_number' => $documentNumber,
        'handover_date' => $data['handover_date'],
        'from_user_id' => $fromUser?->id,
        'from_pic_name' => $fromUser?->nama_lengkap ?: $locked->pic,
        'from_unit_id' => $fromUser?->unit_id,
        'to_user_id' => $toUser->id,
        'to_pic_name' => $toUser->nama_lengkap,
        'to_unit_id' => $toUser->unit_id,
        'location_id' => $data['location_id'] ?? null,
        'condition_id' => $data['condition_id'] ?? null,
        'status_id' => $data['status_id'] ?? null,
        'notes' => $data['notes'] ?? null,
        'status' => 'completed',
        'created_by' => auth()->id(),
    ]);

    $locked->update([
        'pic_user_id' => $toUser->id,
        'pic' => $toUser->nama_lengkap,
    ]);
});
```

Catatan:
- Transaksi hanya mencakup `db_asset`. User divalidasi ke `shared` sebelum/selama transaksi; tidak ada atomicity lintas database.
- `from_pic_name` dan `to_pic_name` adalah snapshot; riwayat tetap terbaca jika user dihapus.
- Untuk aset tanpa PIC lama, `from_user_id`/`from_pic_name` null dan handover tetap diizinkan.
- Jangan mengandalkan FK untuk mencegah PIC baru invalid; validasi custom rule wajib.

### 7.3 UI

- `fixed-assets/{asset}/handovers` — riwayat.
- `fixed-assets/{asset}/handovers/create` — form.
- `handovers/{handover}` — detail.
- `handovers/{handover}/print` — berita acara HTML + `window.print()`.
- Section riwayat di `fixed-assets/show.blade.php`.
- Permission: `menu_handovers`, `view_handovers`, `manage_handovers`.

---

## 8. Import

- `DataFilterService`/`ImportService` memakai `PicMappingService` untuk resolve `pic` → `pic_user_id`.
- Jika PIC tidak cocok: simpan `pic`, `pic_user_id = null`, catat warning; jangan gagal baris.
- Import tidak membuat user baru.
- Pada B2, `import_batches.user_id` harus menjadi shared user ID:
  - drop FK `import_batches_user_id_foreign`;
  - `ImportBatch::user()` tetap `belongsTo(User::class)`, sekarang shared.
- Batch lama dengan `user_id = 1` tetap valid selama ID 1 ada di `db_user` (saat ini Administrator).

---

## 9. Konsistensi dan Sinkronisasi

Tidak ada job sinkronisasi. Yang ada:

| Kejadian | Efek |
|---|---|
| User baru di `sistem-user` | langsung muncul di picker PIC (query shared) |
| Nama user diubah | tampilan PIC berubah; snapshot handover lama tetap |
| Unit user diubah | unit PIC berubah; snapshot handover lama tetap |
| User dihapus | `pic_user_id` perlu dibersihkan; handover tetap punya snapshot |
| Role diubah di assets_rs | berlaku pada request berikutnya; cache per request |

Pemeriksaan:
- `assets:check-shared-users` — orphan ID.
- Query manual:
  ```sql
  -- db_asset: hitung PIC yang terhubung
  SELECT count(*) FILTER (WHERE pic_user_id IS NOT NULL) AS terhubung,
         count(*) FILTER (WHERE pic_user_id IS NULL AND btrim(coalesce(pic,'')) <> '') AS belum_terhubung
  FROM fixed_assets;
  ```
- Validasi aplikasi setiap kali menyimpan PIC/handover.

---

## 10. Testing

### B1

- `SharedUser` mengembalikan 331 user; `SharedUnit` 55 unit.
- Picker PIC mencari berdasarkan nama/NIP/username.
- Simpan aset dengan `pic_user_id` valid.
- Simpan aset dengan `pic_user_id` tidak valid → ditolak.
- Handover mengisi snapshot lama/baru dan mengubah PIC aset.
- Handover aset tanpa PIC lama berhasil.
- Handover ke PIC yang sama ditolak.
- Print berita acara menampilkan data benar.

### B2

- Login user shared (sample 10 user) berhasil.
- User tanpa role tidak error; menu terbatas.
- Assign role via `AssetUserController` tersimpan di `user_roles`.
- `hasPermission` membaca pivot; tidak query `users.role_id`.
- `import_batches` bisa dibuat dengan user shared (FK sudah drop).
- Session `assets_rs` dan `sistem-user` tidak saling menimpa.
- Rollback ke auth lokal terbukti.

---

## 11. Risiko Opsi B

| Risiko | Dampak | Mitigasi |
|---|---|---|
| User dihapus → ID yatim | PIC/handover menunjuk user yang tidak ada | Validasi aplikasi + cleanup command + snapshot nama |
| Tidak ada FK | Integritas lemah | Custom rule, command harian, test |
| Tidak bisa join | Filter/laporan PIC lebih rumit | Resolve ID user dulu, `whereIn` |
| `Role::users()` lama error | Halaman role/user rusak | Hapus/ubah relasi saat B2 |
| `import_batches` FK ke user lokal | Import gagal setelah auth shared | Drop FK saat B2 |
| Login admin terkunci | Tidak bisa masuk | Jangan B2 sebelum admin shared + role siap |
| Session cookie bentrok | Saling logout | `SESSION_COOKIE` berbeda |
| Dua database backup | Operasional | Backuprutin + monitoring |

---

## 12. Kapan Pindah ke Opsi A

Pertimbangkan Opsi A jika:

- jumlah aset/user terus bertambah dan laporan lintas user/aset makin kompleks;
- integritas FK menjadi kebutuhan audit wajib;
- ada jendela downtime yang disetujui;
- ingin satu backup dan satu sumber data penuh.

Migrasi B → A tidak membuang data:
- `pic_user_id` tinggal dijadikan FK ke `public.users`;
- `user_roles` tinggal diberi FK;
- `asset_handovers` tinggal diberi FK;
- tabel aset dipindahkan ke schema `assets`;
- `assets_rs` diarahkan ke `db_user` dengan `search_path=assets,public`.

---

## 13. Keputusan yang Masih Dibutuhkan

| ID | Keputusan | Status |
|---|---|---|
| D1 | Opsi B | ✅ APPROVED 2026-12-03 |
| D2 | Pemilik review 93 PIC | ⛔ OPEN |
| D3 | Role matrix (admin/asset_manager/viewer) | ⛔ OPEN |
| D4 | Scope handover MVP (single asset, print HTML, lampiran) | ⛔ OPEN |
| D5 | PIC hanya berubah lewat handover? | ⛔ OPEN |
| D6 | Jadwal cutover B2, staging, UAT | ⛔ OPEN |
| D7 | Nama schema (tidak relevan untuk B; hanya untuk A) | ⛔ OPEN |
