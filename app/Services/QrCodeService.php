<?php

namespace App\Services;

use App\Helpers\SvgHelper;
use App\Models\FixedAsset;
use App\Models\PrintFormat;
use Illuminate\Support\Facades\Cache;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * Pembuatan QR code aset: gambar langsung, halaman cetak, dan unduhan.
 *
 * Semua efek samping (cache, logging) tetap di controller; service ini murni
 * menghasilkan konten dan metadata yang dibutuhkan response.
 */
class QrCodeService
{
    /**
     * QR code untuk URL bebas. Hasil di-cache satu jam.
     */
    public function forUrl(string $url, int $size = 200, string $format = 'png', int $margin = 2): string
    {
        $cacheKey = 'qrcode_'.md5($url.$size.$format.$margin);

        return Cache::remember($cacheKey, 3600, function () use ($url, $size, $format, $margin) {
            return QrCode::format($format === 'svg' ? 'svg' : 'png')
                ->size($size)
                ->margin($margin)
                ->generate($url);
        });
    }

    public function assetUrl(FixedAsset $asset): string
    {
        return route('asset.public.show', $asset);
    }

    /**
     * QR code PNG/SVG untuk satu aset.
     */
    public function forAsset(FixedAsset $asset, int $size = 200, string $format = 'png', int $margin = 2): string
    {
        return QrCode::format($format === 'svg' ? 'svg' : 'png')
            ->size($size)
            ->margin($margin)
            ->errorCorrection('M')
            ->generate($this->assetUrl($asset));
    }

    /**
     * Ukuran QR (px @300dpi) per kode format cetak.
     */
    public function printQrSize(PrintFormat $format): int
    {
        $sizes = [
            '6x5' => 295,
            '5x3' => 248,
            '5x2.5' => 260,
            '5x2' => 213,
        ];

        return $sizes[$format->code] ?? 295;
    }

    public function printTemplate(PrintFormat $format): string
    {
        $templates = [
            '6x5' => 'qr-codes.print-6x5',
            '5x3' => 'qr-codes.print-5x3',
            '5x2.5' => 'qr-codes.print-5x25',
            '5x2' => 'qr-codes.print-5x2',
        ];

        return $templates[$format->code] ?? 'qr-codes.print-6x5';
    }

    /**
     * Format cetak yang diminta, atau default aktif.
     */
    public function resolvePrintFormat(?string $code): ?PrintFormat
    {
        if ($code) {
            $format = PrintFormat::where('code', $code)->where('is_active', true)->first();

            if ($format) {
                return $format;
            }
        }

        return PrintFormat::getDefault();
    }

    /**
     * Render halaman cetak QR aset menjadi HTML.
     */
    public function printableHtml(FixedAsset $asset, PrintFormat $format): string
    {
        $url = $this->assetUrl($asset);
        $size = $this->printQrSize($format);

        $raw = QrCode::format('svg')
            ->size($size)
            ->margin(0)
            ->errorCorrection('M')
            ->generate($url);

        return view($this->printTemplate($format), [
            'fixedAsset' => $asset,
            'qrCodeSvg' => SvgHelper::fixSvgSize($raw, $size, 300),
            'printFormat' => $format,
            'url' => $url,
            'generatedAt' => now()->format('d/m/Y H:i'),
        ])->render();
    }

    /**
     * SVG untuk unduhan. SVG dipakai agar tidak butuh ekstensi imagick.
     */
    public function downloadSvg(FixedAsset $asset, int $size = 400): string
    {
        return QrCode::format('svg')
            ->size($size)
            ->margin(2)
            ->errorCorrection('H')
            ->generate($this->assetUrl($asset));
    }

    /**
     * Nama file aman dari karakter non-alfanumerik.
     */
    public function safeCode(FixedAsset $asset): string
    {
        return preg_replace('/[^a-zA-Z0-9_-]/', '_', (string) $asset->kode);
    }
}
