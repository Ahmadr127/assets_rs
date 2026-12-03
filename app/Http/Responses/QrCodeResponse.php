<?php

namespace App\Http\Responses;

use App\Models\FixedAsset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class QrCodeResponse
{
    public function image(string $content, string $format, ?string $filename = null): Response
    {
        $headers = [
            'Content-Type' => $format === 'svg' ? 'image/svg+xml' : 'image/png',
            'Cache-Control' => 'public, max-age=3600',
        ];

        if ($filename !== null) {
            $headers['Content-Disposition'] = 'inline; filename="'.$filename.'"';
        }

        return response($content, 200, $headers);
    }

    public function assetImage(string $content, string $format, FixedAsset $asset): Response
    {
        return $this->image(
            $content,
            $format,
            'asset_'.$this->sanitize($asset->kode).'_qrcode.'.$format
        );
    }

    public function printable(string $html): Response
    {
        return response($html)
            ->header('Content-Type', 'text/html')
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate');
    }

    public function download(string $content, FixedAsset $asset): Response
    {
        $filename = 'qrcode_'.$this->sanitize($asset->kode).'_'.now()->format('Ymd_His').'.svg';

        return response()->make($content, 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Content-Length' => strlen($content),
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    public function plainError(string $message, int $status = 500): Response
    {
        return response($message, $status)->header('Content-Type', 'text/plain');
    }

    public function jsonError(string $message, int $status = 500): JsonResponse
    {
        return response()->json(['error' => $message], $status);
    }

    private function sanitize(?string $code): string
    {
        return preg_replace('/[^a-zA-Z0-9_-]/', '_', (string) $code);
    }
}
