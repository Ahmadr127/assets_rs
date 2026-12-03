<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssetQrCodeRequest;
use App\Http\Requests\DownloadQrCodeRequest;
use App\Http\Requests\GenerateQrCodeRequest;
use App\Http\Requests\PrintableQrCodeRequest;
use App\Http\Responses\QrCodeResponse;
use App\Models\FixedAsset;
use App\Services\QrCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * QR code aset. Controller hanya memvalidasi input lewat FormRequest,
 * memanggil `QrCodeService`, lalu membungkus hasilnya dengan
 * `QrCodeResponse`. Logging kegagalan tetap di sini karena terkait request.
 */
class QRCodeController extends Controller
{
    public function __construct(
        private readonly QrCodeService $service,
        private readonly QrCodeResponse $response,
    ) {}

    public function generate(GenerateQrCodeRequest $request): Response|JsonResponse
    {
        $url = $request->input('url');
        $size = (int) $request->input('size', 200);
        $format = $request->input('format', 'png');
        $margin = (int) $request->input('margin', 2);

        try {
            $content = $this->service->forUrl($url, $size, $format, $margin);

            return $this->response->image($content, $format, 'qrcode.'.$format);
        } catch (\Exception $e) {
            Log::error('QR Code generation failed', [
                'url' => $url,
                'error' => $e->getMessage(),
            ]);

            return $this->response->jsonError('Failed to generate QR code');
        }
    }

    public function fixedAsset(AssetQrCodeRequest $request, FixedAsset $fixedAsset): Response|JsonResponse
    {
        $size = (int) $request->input('size', 200);
        $format = $request->input('format', 'png');
        $margin = (int) $request->input('margin', 2);

        try {
            $content = $this->service->forAsset($fixedAsset, $size, $format, $margin);

            return $this->response->assetImage($content, $format, $fixedAsset);
        } catch (\Exception $e) {
            Log::error('Fixed Asset QR Code generation failed', [
                'asset_id' => $fixedAsset->id,
                'asset_code' => $fixedAsset->kode,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return $this->response->plainError('QR Code generation failed: '.$e->getMessage());
        }
    }

    public function printableAsset(PrintableQrCodeRequest $request, FixedAsset $fixedAsset): Response|JsonResponse
    {
        try {
            $format = $this->service->resolvePrintFormat($request->input('format'));

            if (! $format) {
                throw new \Exception('No print format available. Please run PrintFormatSeeder.');
            }

            return $this->response->printable($this->service->printableHtml($fixedAsset, $format));
        } catch (\Exception $e) {
            Log::error('Printable QR Code generation failed', [
                'asset_id' => $fixedAsset->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return $this->response->jsonError('Failed to generate printable QR code: '.$e->getMessage());
        }
    }

    public function download(DownloadQrCodeRequest $request, FixedAsset $fixedAsset): Response|JsonResponse
    {
        $size = (int) $request->input('size', 400);

        try {
            return $this->response->download($this->service->downloadSvg($fixedAsset, $size), $fixedAsset);
        } catch (\Exception $e) {
            Log::error('QR Code download failed', [
                'asset_id' => $fixedAsset->id,
                'asset_code' => $fixedAsset->kode,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return $this->response->jsonError('Failed to download QR code: '.$e->getMessage());
        }
    }
}
