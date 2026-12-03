<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\FixedAssetResource;
use App\Http\Responses\ApiResponse;
use App\Models\FixedAsset;
use App\Services\FixedAssetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API daftar & detail aset.
 *
 * Memakai ulang `FixedAssetService::paginate()` supaya filter, pencarian, dan
 * urutan hasilnya identik dengan halaman /fixed-assets (satu sumber logika).
 */
class FixedAssetApiController extends Controller
{
    public function __construct(private readonly FixedAssetService $service) {}

    /**
     * GET /api/assets
     *
     * Query: q, asset_type_id, status_id, condition_id, pic_status,
     *        date_from, date_to, per_page, page.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->only([
            'q',
            'asset_type_id',
            'status_id',
            'condition_id',
            'date_from',
            'date_to',
            'pic_status',
        ]);

        $perPage = $this->perPage($request);

        $assets = $this->service->paginate($filters, $perPage);

        // Nomor urut global (lanjut antar halaman), sesuai kolom "No".
        $start = ($assets->currentPage() - 1) * $assets->perPage();

        $items = collect($assets->items())
            ->values()
            ->map(fn (FixedAsset $asset, int $index) => (new FixedAssetResource($asset))
                ->withNo($start + $index + 1));

        return ApiResponse::paginated($assets, $items, 'Daftar aset');
    }

    /**
     * GET /api/assets/{asset}
     *
     * Detail satu aset, termasuk PIC terhubung, vendor/brand, dan ringkasan
     * serah terima terakhir.
     */
    public function show(FixedAsset $asset): JsonResponse
    {
        $asset->load([
            'location',
            'statusRef',
            'conditionRef',
            'vendorRef',
            'brandRef',
            'typeRef',
            'picUser.unit',
        ]);

        $data = (new FixedAssetResource($asset))->toArray(request());

        // Field yang hanya relevan untuk detail (tidak dimuat pada daftar).
        $data['deskripsi'] = $asset->deskripsi;
        $data['vendor'] = $asset->vendorRef?->name ?? $asset->vendor;
        $data['brand'] = $asset->brandRef?->name ?? $asset->brand;
        $data['serial_number'] = $asset->serial_number;
        $data['po'] = $asset->po;
        $data['harus_dicek_fisik'] = (bool) $asset->harus_dicek_fisik;
        $data['pic_user'] = $asset->picUser ? [
            'id' => $asset->picUser->id,
            'nama_lengkap' => $asset->picUser->display_name,
            'nip' => $asset->picUser->nip,
            'unit' => $asset->picUser->unit?->nama_unit,
        ] : null;
        $data['handover_terakhir'] = $asset->handovers()
            ->with(['fromUnit', 'toUnit'])
            ->first()
            ?->only(['id', 'document_number', 'handover_date', 'from_pic_name', 'to_pic_name']);

        return ApiResponse::success($data, 'Detail aset');
    }

    private function perPage(Request $request): int
    {
        $perPage = (int) $request->query('per_page', 15);

        // Batasi agar satu permintaan tidak menarik seluruh tabel.
        return max(1, min($perPage, 100));
    }
}
