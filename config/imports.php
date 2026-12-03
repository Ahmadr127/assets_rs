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
        'pic' => 'PIC',
        'harus_dicek_fisik' => 'Harus Dicek Fisik',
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
