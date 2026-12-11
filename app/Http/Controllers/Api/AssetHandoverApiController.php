<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAssetHandoverRequest;
use App\Http\Resources\AssetHandoverResource;
use App\Http\Responses\ApiResponse;
use App\Models\AssetCondition;
use App\Models\AssetHandover;
use App\Models\AssetStatus;
use App\Models\FixedAsset;
use App\Models\Location;
use App\Services\AssetHandoverService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * API serah terima aset.
 *
 * Aturan bisnis tetap di `AssetHandoverService` (transaksi + pemindahan PIC),
 * jadi API dan UI web tidak bisa berbeda hasil.
 */
class AssetHandoverApiController extends Controller
{
    public function __construct(
        private readonly AssetHandoverService $service,
    ) {}

    /**
     * GET /api/handovers
     *
     * Query: asset_id, user_id (from/to), status, date_from, date_to,
     *        per_page, page.
     */
    public function index(Request $request): JsonResponse
    {
        $query = AssetHandover::query()->with([
            'fixedAsset.location',
            'fixedAsset.typeRef',
            'fromUser',
            'toUser',
            'fromUnit',
            'toUnit',
            'location',
            'conditionRef',
            'statusRef',
        ]);

        if ($request->filled('asset_id')) {
            $query->where('fixed_asset_id', $request->query('asset_id'));
        }

        if ($request->filled('user_id')) {
            $userId = $request->query('user_id');
            $query->where(fn ($q) => $q->where('from_user_id', $userId)
                ->orWhere('to_user_id', $userId));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('date_from')) {
            $query->whereDate('handover_date', '>=', $request->query('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('handover_date', '<=', $request->query('date_to'));
        }

        if ($request->filled('q')) {
            $term = '%'.mb_strtolower(trim((string) $request->query('q'))).'%';
            $query->where(fn ($q) => $q
                ->whereRaw('LOWER(document_number) LIKE ?', [$term])
                ->orWhereRaw('LOWER(from_pic_name) LIKE ?', [$term])
                ->orWhereRaw('LOWER(to_pic_name) LIKE ?', [$term]));
        }

        $handovers = $query
            ->orderByDesc('handover_date')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return ApiResponse::paginated(
            $handovers,
            AssetHandoverResource::collection($handovers->getCollection())->resolve(),
            'Daftar serah terima'
        );
    }

    /**
     * GET /api/assets/{asset}/handovers
     */
    public function forAsset(Request $request, FixedAsset $asset): JsonResponse
    {
        $asset->load('picUser.unit');

        $handovers = $asset->handovers()
            ->with(['fromUser', 'toUser', 'fromUnit', 'toUnit', 'location', 'conditionRef', 'statusRef'])
            ->paginate($this->perPage($request));

        return ApiResponse::paginated(
            $handovers,
            [
                'asset' => [
                    'id' => $asset->id,
                    'kode' => $asset->kode,
                    'nama_asset' => $asset->nama_fixed_asset,
                    'pic' => $asset->pic_display,
                    'pic_user_id' => $asset->pic_user_id,
                ],
                'handovers' => AssetHandoverResource::collection($handovers->getCollection())->resolve(),
            ],
            'Riwayat serah terima aset'
        );
    }

    /**
     * GET /api/handovers/{handover}
     */
    public function show(AssetHandover $handover): JsonResponse
    {
        $handover->load([
            'fixedAsset.location',
            'fixedAsset.typeRef',
            'fromUser',
            'toUser',
            'fromUnit',
            'toUnit',
            'location',
            'conditionRef',
            'statusRef',
            'creator',
        ]);

        return ApiResponse::success(
            (new AssetHandoverResource($handover))->toArray(request()) + [
                'created_by_name' => $handover->creator?->display_name,
            ],
            'Detail serah terima'
        );
    }

    /**
     * POST /api/assets/{asset}/handovers
     *
     * Body: to_user_id (wajib), handover_date (wajib), location_id,
     *       condition_id, status_id, notes, attachment (file).
     *
     * Efek samping: PIC aset berpindah ke to_user_id (dalam satu transaksi).
     */
    public function store(StoreAssetHandoverRequest $request, FixedAsset $asset): JsonResponse
    {
        $data = $request->validated();

        if ($request->hasFile('attachment')) {
            $data['attachment_path'] = $request->file('attachment')->store('handovers', 'local');
        }

        $handover = $this->service->create($asset, $data, $request->user()?->id);

        $handover->load(['fixedAsset.location', 'fixedAsset.typeRef', 'fromUnit', 'toUnit']);

        return ApiResponse::success(
            (new AssetHandoverResource($handover))->toArray(request()),
            'Serah terima '.$handover->document_number.' berhasil dibuat',
            201
        );
    }

    /**
     * GET /api/handovers/{handover}/attachment
     *
     * Memakai guard yang sama dengan endpoint web (file privat di disk local).
     */
    public function attachment(AssetHandover $handover): StreamedResponse|JsonResponse
    {
        if (! $handover->attachment_path || ! Storage::disk('local')->exists($handover->attachment_path)) {
            return ApiResponse::error('Lampiran tidak ditemukan.', 404);
        }

        return Storage::disk('local')->download($handover->attachment_path);
    }

    /**
     * GET /api/handover-options
     *
     * Master data yang dibutuhkan form serah terima lewat API.
     */
    public function options(): JsonResponse
    {
        return ApiResponse::success([
            'locations' => Location::orderBy('name')->get(['id', 'name']),
            'conditions' => AssetCondition::orderBy('name')->get(['id', 'name']),
            'statuses' => AssetStatus::orderBy('name')->get(['id', 'name']),
        ], 'Opsi serah terima');
    }

    private function perPage(Request $request): int
    {
        $perPage = (int) $request->query('per_page', 15);

        return max(1, min($perPage, 100));
    }
}
