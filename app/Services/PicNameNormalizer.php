<?php

namespace App\Services;

class PicNameNormalizer
{
    /**
     * Gelar/sapaan di awal nama yang tidak membantu pencocokan.
     * Ditulis tanpa titik karena tanda baca sudah dihapus lebih dulu.
     */
    private const LEADING_TITLES = [
        'zr', 'zrz', 'ny', 'nyonya', 'ibu', 'bu', 'bapak', 'bpk', 'pak',
        'sdr', 'sdri', 'tuan', 'dr', 'bd',
    ];

    /**
     * Normalisasi teks PIC lama untuk pencocokan nama user.
     *
     * Aturan:
     * - buang gelar setelah koma pertama ("DIAN MAHDIANI, S.Kep." -> "dian mahdiani"),
     * - lowercase,
     * - ganti tanda baca dengan spasi,
     * - hapus sapaan di awal (Zr., Ibu, Bapak, Bpk, dr., dst.),
     * - rapikan spasi.
     */
    public function normalize(?string $value): string
    {
        $value = trim((string) $value);

        if ($value === '' || $value === '-' || $value === '—') {
            return '';
        }

        // Gelar akademik umumnya berada setelah koma pertama.
        $value = explode(',', $value)[0];

        // Buang Apostrophe agar "O'Brien" menjadi "o brien", bukan "obrien".
        $value = preg_replace("/[^\p{L}\p{N}\s]+/u", ' ', $value) ?? '';

        $value = mb_strtolower($value);
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? '';

        do {
            $before = $value;

            foreach (self::LEADING_TITLES as $title) {
                $value = preg_replace(
                    '/^'.preg_quote($title, '/').'\b\s*/u',
                    '',
                    $value
                ) ?? '';
            }

            $value = trim($value);
        } while ($value !== $before);

        return $value;
    }
}
