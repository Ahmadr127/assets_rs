# API Assets RS

API JSON untuk integrasi aset, serah terima, dan user. Autentikasi memakai
**HTTP Basic (username + password)** pada setiap request. Tidak ada token.
Semua endpoint berada di prefix `/api`.

- Base URL lokal: `http://127.0.0.1:8000/api`
- Header wajib: `Accept: application/json`
- Header autentikasi: `Authorization: Basic <base64(username:password)>`

Permission yang dipakai **sama dengan permission web**, jadi satu role berlaku
untuk UI maupun API. Username boleh berupa `username` atau `email`.

---

## 1. Format Response

Sukses:

```json
{
  "success": true,
  "message": "Daftar aset",
  "data": [ ... ],
  "meta": {
    "current_page": 1,
    "per_page": 15,
    "total": 3826,
    "last_page": 256,
    "from": 1,
    "to": 15
  }
}
```

`meta` hanya muncul pada endpoint berpaginasi.

Gagal:

```json
{
  "success": false,
  "message": "Anda tidak memiliki izin: manage_users."
}
```

Validasi gagal (HTTP 422):

```json
{
  "success": false,
  "message": "The given data was invalid.",
  "errors": {
    "to_user_id": ["The to user id field is required."]
  }
}
```

Kode status yang dipakai: `200` OK, `201` dibuat, `401` kredensial tidak ada
atau salah, `403` tidak punya permission, `404` data tidak ditemukan,
`422` validasi gagal, `429` terlalu banyak permintaan.

---

## 2. Autentikasi

Setiap request API memakai **HTTP Basic**:

```text
Authorization: Basic base64(username:password)
```

Tidak ada endpoint login dan tidak ada token yang diterbitkan/dicabut.
Kredensial diverifikasi pada setiap request memakai jalur yang sama dengan
login web, termasuk just-in-time sync dari `sistem-user`.

| Field | Keterangan |
|---|---|
| username | `username` atau `email` user aset |
| password | password yang sama dengan login web |

Contoh curl:

```bash
curl "http://127.0.0.1:8000/api/me" \
  -H "Accept: application/json" \
  -u "admin:rahasia"
```

`curl -u` otomatis mengirim header Basic. Bila memakai HTTP client lain:

```text
Authorization: Basic YWRtaW46cmFoYXNpYQ==
```

### GET /api/me

Profil user yang sedang terautentikasi.

```json
{
  "success": true,
  "message": "Profil user",
  "data": {
    "id": 1,
    "nama_lengkap": "Administrator",
    "nip": "20120001",
    "username": "admin",
    "email": "administrator@rsazra.co.id",
    "unit_id": 1,
    "unit": "Administrator",
    "kode_unit": "UNIT001",
    "role": "Administrator"
  }
}
```

### Konfigurasi aplikasi integrasi

Tidak perlu API token. Simpan username/password di `.env` aplikasi pemanggil:

```env
ASSETS_API_URL=https://domain-assets-rs/api
ASSETS_API_USERNAME=username_api
ASSETS_API_PASSWORD=password_api
ASSETS_API_TIMEOUT=10000
```

Hapus/abaikan variabel lama `ASSETS_API_TOKEN`. Restart aplikasi integrasi
setelah mengubah `.env`.

**Catatan keamanan:**
- Wajib HTTPS di production; Basic Auth mengirim kredensial yang hanya
  di-encode base64, bukan dienkripsi.
- Gunakan akun khusus integrasi dengan permission seminimal mungkin
  (`manage_fixed_assets`, `manage_asset_handovers`, `manage_users` sesuai
  kebutuhan).
- Endpoint API dibatasi 120 request/menit per IP/user. Kredensial salah tetap
  ditolak dengan `401` dan header `WWW-Authenticate`.
- Tidak ada `POST /api/logout`; untuk "keluar" cukup berhenti mengirim
  kredensial atau ganti password akun.

---
## 3. Aset

Permission: `manage_fixed_assets`.

### GET /api/assets

Daftar aset berpaginasi. Urutan dan filter identik dengan halaman
`/fixed-assets` karena memakai `FixedAssetService` yang sama.

Query parameter:

| Parameter | Keterangan |
|---|---|
| `q` | pencarian teks bebas: nama aset, kode, kode manual, asset number, lokasi, PIC |
| `asset_type_id` | filter tipe |
| `status_id` | filter status |
| `condition_id` | filter kondisi |
| `pic_status` | `linked` (sudah terhubung user) atau `unlinked` (masih teks) |
| `date_from`, `date_to` | rentang `efektif_mulai` (`YYYY-MM-DD`) |
| `per_page` | 1Ã¢â‚¬â€œ100, default 15 |
| `page` | halaman |

```bash
curl "http://127.0.0.1:8000/api/assets?q=monitor&per_page=10" \
  -H "Accept: application/json" \
  -u "$ASSETS_API_USERNAME:$ASSETS_API_PASSWORD"
```

Satu item berisi kolom tabel index:

```json
{
  "no": 1,
  "id": 3845,
  "kode": "FAPUK/",
  "kode_manual": "FAPUK/1655",
  "nama_asset": "KIEV METAL CABINET SLIDE DOOR LIGHT BROWN",
  "tipe": "F/A PERALATAN UMUM DAN KANTOR",
  "lokasi": "Gudang Logistik",
  "status": "Aktif",
  "kondisi": "Baik",
  "pic": "ADE FIRMANSYAH",
  "nilai_awal": 1699000,
  "efektif_mulai": "2026-11-27",
  "taksiran_umur": 4,
  "asset_number": "FAPUK/1655/03257/PO/LOG/11/2026",
  "pic_user_id": 19,
  "umur": "6 hari",
  "status_id": 1,
  "condition_id": 1,
  "location_id": 4,
  "asset_type_id": 5
}
```

Catatan field:

- `no` = nomor urut global (lanjut antar halaman). `null` pada detail.
- `nilai_awal` dikirim sebagai angka (bukan string terformat) agar bisa
  dihitung langsung. Format rupiah dilakukan di sisi konsumen.
- `pic` memakai `pic_user` bila terhubung, fallback ke teks PIC lama, lalu `-`.
- `tipe`/`lokasi`/`status`/`kondisi` memakai nama master; bila FK masih kosong
  dipakai teks legacy (data lama yang belum dinormalisasi).
- `status_id`/`condition_id`/`location_id` bisa `null` walau `status`/`kondisi`
  terisi Ã¢â‚¬â€ ini kondisi data lama, bukan bug.

### GET /api/assets/{id}

Detail satu aset: seluruh field daftar ditambah `deskripsi`, `vendor`, `brand`,
`serial_number`, `po`, `harus_dicek_fisik`, `pic_user`, dan `handover_terakhir`.

```json
{
  "success": true,
  "message": "Detail aset",
  "data": {
    "id": 3845,
    "nama_asset": "KIEV METAL CABINET SLIDE DOOR LIGHT BROWN",
    "pic_user": {
      "id": 19,
      "nama_lengkap": "ADE FIRMANSYAH",
      "nip": "20121789",
      "unit": "Gizi"
    },
    "handover_terakhir": {
      "id": 9,
      "document_number": "BAST/2026/0001",
      "handover_date": "2026-12-01",
      "from_pic_name": null,
      "to_pic_name": "ADE FIRMANSYAH"
    }
  }
}
```

### GET /api/assets/tipe/{tipe}

Daftar aset **hanya untuk satu tipe** (mis. `komputer`). Endpoint ini memakai
query yang dioptimalkan: filter langsung pada `asset_type_id`, kolom ringan,
relasi seperlunya, dan index gabungan `(asset_type_id, created_at, id)`.

`{tipe}` menerima salah satu bentuk berikut:

| Bentuk | Contoh |
|---|---|
| id tipe | `3` |
| nama tanpa prefiks `F/A` | `PERALATAN KOMPUTER` |
| slug | `peralatan-komputer` |
| kata kunci unik | `komputer`, `medis`, `kendaraan` |

Catatan: nama lengkap memakai garis miring (`F/A ...`). Untuk URL, pakai
slug atau bentuk tanpa prefiks, mis. `peralatan-komputer`; garis miring pada
path tidak didukung router.

Kata kunci yang cocok ke lebih dari satu tipe (mis. `peralatan`) akan ditolak
`404` karena ambigu.

Query parameter sama dengan `GET /api/assets`, kecuali `asset_type_id`
(diabaikan karena tipe sudah ditentukan URL):

| Parameter | Keterangan |
|---|---|
| `q` | pencarian teks bebas: nama aset, kode, kode manual, asset number, lokasi, PIC |
| `status_id` | filter status |
| `condition_id` | filter kondisi |
| `pic_status` | `linked` atau `unlinked` |
| `pic_user_id` | filter PIC terhubung |
| `unit_id` | filter unit PIC |
| `location_id` | filter lokasi |
| `date_from`, `date_to` | rentang `efektif_mulai` (`YYYY-MM-DD`) |
| `per_page` | 1–100, default 15 |
| `page` | halaman |

```bash
curl "http://127.0.0.1:8000/api/assets/tipe/komputer?per_page=10" \
  -H "Accept: application/json" \
  -u "$ASSETS_API_USERNAME:$ASSETS_API_PASSWORD"
```

Bentuk item sama dengan `GET /api/assets`. `meta` menambahkan info tipe:

```json
{
  "success": true,
  "message": "Daftar aset tipe F/A PERALATAN KOMPUTER",
  "data": [ ... ],
  "meta": {
    "current_page": 1,
    "per_page": 10,
    "total": 716,
    "last_page": 72,
    "from": 1,
    "to": 10,
    "asset_type": {
      "id": 3,
      "name": "F/A PERALATAN KOMPUTER"
    }
  }
}
```

### GET /api/assets/tipe/{tipe}/{id}

Detail aset yang dipastikan termasuk tipe pada URL. Bila aset ada tetapi
tipenya berbeda, response `404` (bukan membocorkan data tipe lain).

```bash
curl "http://127.0.0.1:8000/api/assets/tipe/komputer/123" \
  -H "Accept: application/json" \
  -u "$ASSETS_API_USERNAME:$ASSETS_API_PASSWORD"
```

Isi `data` sama dengan `GET /api/assets/{id}`.

---

## 4. Serah Terima

Permission: `manage_asset_handovers`.

### GET /api/handovers

Daftar seluruh dokumen serah terima, terbaru dulu.

| Parameter | Keterangan |
|---|---|
| `asset_id` | hanya untuk satu aset |
| `user_id` | dokumen yang melibatkan user tsb (sebagai `from` atau `to`) |
| `status` | `draft`, `completed`, `cancelled` |
| `date_from`, `date_to` | rentang `handover_date` |
| `q` | cari nomor dokumen / nama PIC lama / nama PIC baru |
| `per_page`, `page` | paginasi |

### GET /api/assets/{id}/handovers

Riwayat serah terima satu aset. Response memuat ringkasan aset (termasuk PIC
saat ini) dan daftar dokumennya:

```json
{
  "success": true,
  "data": {
    "asset": {
      "id": 3845,
      "kode": "FAPUK/",
      "nama_asset": "KIEV METAL CABINET SLIDE DOOR LIGHT BROWN",
      "pic": "ADE FIRMANSYAH",
      "pic_user_id": 19
    },
    "handovers": [ ... ]
  },
  "meta": { "current_page": 1, "total": 1, "...": "..." }
}
```

### GET /api/handovers/{id}

Detail satu dokumen.

### POST /api/assets/{id}/handovers

Membuat serah terima **dan** memindahkan PIC aset dalam satu transaksi.

Body (`application/json`):

| Field | Wajib | Keterangan |
|---|---|---|
| `to_user_id` | ya | id user penerima (dari `GET /api/users`) |
| `handover_date` | ya | `YYYY-MM-DD` |
| `location_id` | tidak | lokasi baru aset |
| `condition_id` | tidak | kondisi baru aset |
| `status_id` | tidak | status baru aset |
| `notes` | tidak | maks 2000 karakter |
| `attachment` | tidak | file `pdf/jpg/jpeg/png`, maks 5 MB (`multipart/form-data`) |

```bash
curl -X POST "http://127.0.0.1:8000/api/assets/3845/handovers" \
  -H "Accept: application/json" \
  -u "$ASSETS_API_USERNAME:$ASSETS_API_PASSWORD" \
  -H "Content-Type: application/json" \
  -d '{"to_user_id":19,"handover_date":"2026-12-03","notes":"Serah terima unit"}'
```

Response `201`:

```json
{
  "success": true,
  "message": "Serah terima BAST/2026/0002 berhasil dibuat",
  "data": {
    "id": 10,
    "document_number": "BAST/2026/0002",
    "handover_date": "2026-12-03",
    "status": "completed",
    "fixed_asset_id": 3845,
    "asset": { "id": 3845, "kode": "FAPUK/", "nama_asset": "..." },
    "from": { "user_id": null, "nama": null, "unit_id": null, "unit": null },
    "to": { "user_id": 19, "nama": "ADE FIRMANSYAH", "unit_id": 3, "unit": "Gizi" },
    "notes": "Serah terima unit",
    "has_attachment": false,
    "attachment_url": null,
    "created_by": 1,
    "created_at": "2026-12-03T08:50:04+00:00"
  }
}
```

Aturan yang ditegakkan service (response `422` bila dilanggar):

- `to_user_id` harus ada di tabel user aset (replika sistem-user).
- PIC baru tidak boleh sama dengan PIC lama.
- Nomor dokumen dibuat otomatis dengan format `BAST/{tahun}/{urut:4}`.
- Aset hanya berubah PIC lewat serah terima Ã¢â‚¬â€ tidak ada endpoint lain yang
  mengubah `pic_user_id`.

### GET /api/handovers/{id}/attachment

Mengunduh lampiran. `404` bila tidak ada lampiran. Memerlukan kredensial
Basic; file disimpan di disk privat (`storage/app/local/handovers`).

### GET /api/handover-options

Master data untuk form serah terima:

```json
{
  "success": true,
  "data": {
    "locations": [{ "id": 4, "name": "Gudang Logistik" }],
    "conditions": [{ "id": 1, "name": "Baik" }],
    "statuses": [{ "id": 1, "name": "Aktif" }]
  }
}
```

---

## 5. User & Unit

Permission: `manage_users`.

### GET /api/users

Daftar user aset (replika) untuk memilih PIC baru.

| Parameter | Keterangan |
|---|---|
| `q` | cari nama, NIP, username, atau email |
| `unit_id` | filter unit |
| `role_id` | filter role |
| `per_page` (1Ã¢â‚¬â€œ100, default 20), `page` | paginasi |

```json
{
  "id": 19,
  "nama_lengkap": "ADE FIRMANSYAH",
  "nip": "20121789",
  "username": "ade.firmansyah",
  "email": "ade.firmansyah@rsazra.co.id",
  "unit_id": 3,
  "unit": "Gizi",
  "kode_unit": "UNIT003",
  "role": "Pengguna"
}
```

Password dan `remember_token` tidak pernah dikirim (ada di `$hidden` model).

### GET /api/users/{id}

Detail user + `jumlah_aset_dikelola`.

### GET /api/units

Seluruh unit untuk filter/pilihan.

---

## 6. Ringkasan Endpoint

| Method | Endpoint | Permission |
|---|---|---|
| GET | `/api/me` | Basic Auth |
| GET | `/api/assets` | `manage_fixed_assets` |
| GET | `/api/assets/tipe/{tipe}` | `manage_fixed_assets` |
| GET | `/api/assets/tipe/{tipe}/{id}` | `manage_fixed_assets` |
| GET | `/api/assets/{id}` | `manage_fixed_assets` |
| GET | `/api/handover-options` | `manage_fixed_assets` |
| GET | `/api/handovers` | `manage_asset_handovers` |
| GET | `/api/handovers/{id}` | `manage_asset_handovers` |
| GET | `/api/handovers/{id}/attachment` | `manage_asset_handovers` |
| GET | `/api/assets/{id}/handovers` | `manage_asset_handovers` |
| POST | `/api/assets/{id}/handovers` | `manage_asset_handovers` |
| GET | `/api/users` | `manage_users` |
| GET | `/api/users/{id}` | `manage_users` |
| GET | `/api/units` | `manage_users` |

---

## 7. Contoh Alur Lengkap

```bash
BASE=http://127.0.0.1:8000/api
USER=admin
PASS=rahasia

# 1. Cek kredensial dan profil
curl -s "$BASE/me" -H "Accept: application/json" \
  -u "$USER:$PASS" | jq '.data.username'

# 2. Cari aset
curl -s "$BASE/assets?q=monitor" -H "Accept: application/json" \
  -u "$USER:$PASS" | jq '.data[0]'

# 3. Cari calon PIC
curl -s "$BASE/users?q=ade" -H "Accept: application/json" \
  -u "$USER:$PASS" | jq '.data[0].id'

# 4. Buat serah terima
curl -s -X POST "$BASE/assets/3845/handovers" \
  -H "Accept: application/json" -u "$USER:$PASS" \
  -H "Content-Type: application/json" \
  -d '{"to_user_id":19,"handover_date":"2026-12-03"}' | jq '.data.document_number'

# 5. Riwayat aset
curl -s "$BASE/assets/3845/handovers" -H "Accept: application/json" \
  -u "$USER:$PASS" | jq '.data.handovers'
```

---

## 8. Catatan Teknis

- **Setup pertama kali:** `php artisan migrate` (termasuk tabel `audit_logs`).
- **Tidak ada token:** tabel `personal_access_tokens` dari versi lama boleh
  dibiarkan; aplikasi tidak lagi membuat/membacanya. Tidak ada endpoint
  `POST /api/login` maupun `POST /api/logout`.
- **Audit log otomatis:** setiap perubahan model Eloquent
  (`created`/`updated`/`deleted`/`restored`) dicatat ke tabel `audit_logs`:
  user pelaku, tipe & id data, nilai lama/baru, URL, method, IP, dan user agent.
  Password/token/secret disimpan sebagai `[REDACTED]`.
  ```sql
  SELECT * FROM audit_logs ORDER BY id DESC LIMIT 50;
  ```
  Mass update/delete lewat query builder tidak memicu event Eloquent; operasi
  semacam itu ditangani eksplisit di service terkait (mis. pemetaan PIC).
- **Permission gagal** -> `403` dengan pesan nama permission, bukan redirect ke
  login (middleware `api.permission`).
- **Rate limit:** grup API dibatasi `120` request/menit per IP/user.
- **Basic Auth + Apache:** pastikan header `Authorization` diteruskan ke PHP.
  `public/.htaccess` sudah memuat aturan `HTTP:Authorization`.
- **Wajib HTTPS** di production agar username/password tidak dikirim terbuka.
- Test kontrak API: `php artisan test --filter=ApiTest` dan
  `php artisan test --filter=AuditLogTest`.