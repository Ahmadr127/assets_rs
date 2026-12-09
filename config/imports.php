<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Kolom yang bisa dipetakan saat import aset
    |--------------------------------------------------------------------------
    |
    | Dipakai halaman mapping kolom (imports.mapping). Key = nama kolom
    | `fixed_assets` / field hasil mapping; value = label yang dilihat user.
    |
    | STRUKTUR FILE EXCEL IMPORT TIDAK BOLEH BERUBAH: daftar ini adalah
    | sumber tunggal untuk template unduhan dan pilihan mapping. Menambah
    | atau menghapus kolom di sini berarti memaksa user menyusun ulang file
    | Excel mereka.
    |
    | Catatan: kolom `pic` tetap ada demi kompatibilitas file lama, tetapi
    | nilainya TIDAK diimpor (lihat `ignored_fields`). Perpindahan PIC hanya
    | lewat serah terima agar riwayat `asset_handovers` selalu lengkap.
    |
    */

    'fields' => [
        'kode' => 'Kode (Auto-generated jika kosong)',
        'kode_manual' => 'Kode Manual',
        'po' => 'Purchase Order (PO)',
        'asset_number' => 'Asset Number',
        'nama_fixed_asset' => 'Nama Fixed Asset',
        'tipe_fixed_asset' => 'Tipe Fixed Asset',
        'taksiran_umur' => 'Taksiran Umur (tahun)',
        'nilai_awal' => 'Nilai Awal',
        'efektif_mulai' => 'Efektif Mulai',
        'deskripsi' => 'Deskripsi',
        'lokasi' => 'Lokasi',
        'status' => 'Status',
        'kondisi' => 'Kondisi',
        'vendor' => 'Vendor',
        'brand' => 'Brand',
        'code_type' => 'Code Type',
        'serial_number' => 'Serial Number',
        'pic' => 'PIC (tidak diimpor)',
        'harus_dicek_fisik' => 'Harus Dicek Fisik',
    ],

    /*
    |--------------------------------------------------------------------------
    | Field yang selalu dibuang saat import
    |--------------------------------------------------------------------------
    |
    | Kolom PIC tidak diimpor. Kalau file mapping lama masih menyebut `pic`
    | atau `pic_user_id`, nilainya diabaikan agar PIC aset tidak berpindah
    | tanpa dokumen serah terima.
    |
    */

    'ignored_fields' => [
        'pic',
        'pic_user_id',
    ],

    /*
    |--------------------------------------------------------------------------
    | Status log yang bisa diunduh
    |--------------------------------------------------------------------------
    |
    | Key = nilai `type` pada query string, value = status kolom `import_logs`.
    |
    */

    'download_statuses' => [
        'errors' => 'error',
        'duplicates' => 'duplicate',
        'valid' => 'valid',
    ],

];
