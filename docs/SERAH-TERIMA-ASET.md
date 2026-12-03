# Serah Terima Aset — Panduan Operasional (Draft)

Status: **draft**, menunggu persetujuan kebijakan retensi oleh manajemen.

## 1. Tujuan

Serah terima mencatat perpindahan penanggung jawab (PIC) aset dari satu user ke user lain,
sekaligus menyimpan bukti dokumen dan riwayat perubahan PIC.

## 2. Kebijakan

- PIC aset hanya berubah melalui serah terima (D5). Form edit aset tidak dapat mengubah PIC.
- PIC baru wajib user dari database `sistem-user` (`db_user.users`).
- Koreksi data PIC lama (teks) dilakukan lewat menu **Mapping PIC**, bukan edit aset.
- Satu dokumen serah terima berlaku untuk **satu aset** (D4).

## 3. Alur Penggunaan

1. Buka detail aset: **Fixed Assets → pilih aset**.
2. Klik **Serah Terima**.
3. Pilih **PIC Baru** melalui pencarian nama/NIP/username.
4. Isi tanggal serah terima (default hari ini).
5. Opsional: pilih lokasi, kondisi, status aset, catatan, dan lampiran
   (PDF/JPG/PNG, maksimal 5 MB).
6. Simpan. Sistem akan:
   - membuat nomor dokumen otomatis,
   - menyimpan snapshot nama/unit PIC lama dan baru,
   - memindahkan `pic_user_id` aset ke PIC baru,
   - memperbarui kolom teks `pic` sebagai snapshot nama baru.
7. Dokumen dapat dilihat, dicetak, atau diunduh lampirannya.

## 4. Nomor Dokumen

Format: `BAST/YYYY/NNNN`.

- `YYYY` = tahun tanggal serah terima.
- `NNNN` = urutan global dari sequence `asset_handover_number_seq`, minimal 4 digit.
- Nomor unik secara global, bukan per aset.
- Jika transaksi gagal, nomor yang sudah diambil tidak dipakai ulang (gap diperbolehkan).

## 5. Riwayat dan Cetak

- Riwayat per aset tersedia di halaman detail aset dan menu riwayat.
- Cetak berita acara memakai halaman HTML ukuran A4; gunakan **Cetak / Simpan PDF**
  dari browser.
- Snapshot PIC membuat riwayat tetap terbaca walaupun nama user berubah atau user dihapus.

## 6. Penyimpanan Lampiran

- Disk: `local` (privat, tidak dapat diakses langsung dari web).
- Unduhan melalui route `handovers.attachment` dengan autentikasi.
- Hapus/soft delete dokumen tidak menghapus file lampiran secara otomatis;
  pembersihan dilakukan manual bila diperlukan.

## 7. Retensi (usulan, perlu persetujuan)

- Dokumen serah terima dan lampiran disimpan minimal **5 tahun** atau mengikuti
  kebijakan retensi aset rumah sakit yang berlaku.
- Riwayat elektronik tidak dihapus permanen; koreksi dilakukan dengan dokumen baru
  atau pembatalan yang tercatat.

## 8. Batasan Saat Ini

- Belum ada pembatalan dokumen (status `cancelled` sudah tersedia di model, UI belum).
- Belum ada tanda tangan digital; tanda tangan dilakukan manual pada hasil cetak.
- Automated feature test handover belum ditambahkan; verifikasi saat ini melalui
  skrip integrasi dan UAT manual.
