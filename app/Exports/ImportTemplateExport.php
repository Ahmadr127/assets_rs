<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Template Excel untuk import aset.
 *
 * Header diambil dari `config('imports.fields')` supaya struktur file yang
 * diunduh user SELALU identik dengan field yang bisa dipetakan di halaman
 * mapping. Menambah/menghapus kolom cukup di config, bukan di dua tempat.
 *
 * Kolom `pic` tetap disertakan demi kompatibilitas file lama, tetapi nilainya
 * tidak diimpor (lihat `config('imports.ignored_fields')`).
 */
class ImportTemplateExport implements FromArray, ShouldAutoSize, WithHeadings, WithStyles
{
    /**
     * @return array<int, array<int, mixed>>
     */
    public function array(): array
    {
        // Satu baris contoh agar user melihat format tanggal, angka, dan boolean.
        return [[
            '',                       // kode (kosong = auto-generate)
            'FAM-0001',               // kode_manual
            'PO/2026/001',            // po
            'AST-0001',               // asset_number
            'Monitor Pasien 24 inch', // nama_fixed_asset
            'F/A PERALATAN KOMPUTER', // tipe_fixed_asset
            5,                        // taksiran_umur
            4500000,                  // nilai_awal
            '2026-01-15',             // efektif_mulai
            'Contoh deskripsi aset',  // deskripsi
            'IGD',                    // lokasi
            'Aktif',                  // status
            'Baik',                   // kondisi
            'Nama Vendor',            // vendor
            'Epson',                  // brand
            'Elektronik',             // code_type
            'SN-CONTOH-001',          // serial_number
            '',                       // pic (tidak diimpor)
            1,                        // harus_dicek_fisik
        ]];
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return array_values((array) config('imports.fields', []));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'E2E8F0'],
                ],
            ],
        ];
    }
}
