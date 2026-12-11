<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFixedAssetRequest;
use App\Http\Requests\UpdateFixedAssetRequest;
use App\Http\Responses\FixedAssetResponse;
use App\Models\FixedAsset;
use App\Services\FixedAssetService;
use Illuminate\Http\Request;

class FixedAssetController extends Controller
{
    public function __construct(
        private readonly FixedAssetService $service,
        private readonly FixedAssetResponse $response,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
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

        return $this->response->index(
            $this->service->paginate($filters),
            $this->service->filterOptions()
        );
    }

    /**
     * Get filter options asynchronously.
     */
    public function filterOptions(Request $request)
    {
        $field = $request->query('field');

        switch ($field) {
            case 'nama_fixed_asset':
                return FixedAsset::whereNotNull('nama_fixed_asset')
                    ->where('nama_fixed_asset', '!=', '')
                    ->distinct()
                    ->orderBy('nama_fixed_asset')
                    ->pluck('nama_fixed_asset', 'nama_fixed_asset');
            case 'kode':
                return FixedAsset::whereNotNull('kode_manual')
                    ->where('kode_manual', '!=', '')
                    ->distinct()
                    ->orderBy('kode_manual')
                    ->pluck('kode_manual', 'kode_manual');
            case 'asset_number':
                return FixedAsset::whereNotNull('asset_number')
                    ->where('asset_number', '!=', '')
                    ->distinct()
                    ->orderBy('asset_number')
                    ->pluck('asset_number', 'asset_number');
            case 'year':
                return FixedAsset::whereNotNull('efektif_mulai')
                    ->selectRaw('EXTRACT(YEAR FROM efektif_mulai) as year')
                    ->distinct()
                    ->orderBy('year', 'desc')
                    ->pluck('year', 'year');
            case 'location_id':
                return Location::orderBy('name')->pluck('name', 'id');
            case 'asset_type_id':
                return AssetType::orderBy('name')->pluck('name', 'id');
            case 'status_id':
                return AssetStatus::orderBy('name')->pluck('name', 'id');
            case 'condition_id':
                return AssetCondition::orderBy('name')->pluck('name', 'id');
            default:
                return [];
        }
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return $this->response->create($this->service->formData());
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreFixedAssetRequest $request)
    {
        $this->service->create($request->validated());

        return $this->response->stored();
    }

    /**
     * Display the specified resource (Admin/Auth view with layout).
     */
    public function show(FixedAsset $fixedAsset)
    {
        $fixedAsset->load([
            'location',
            'statusRef',
            'conditionRef',
            'vendorRef',
            'brandRef',
            'typeRef',
            'picUser.unit',
        ]);

        $handovers = $fixedAsset->handovers()
            ->with(['fromUnit', 'toUnit'])
            ->limit(5)
            ->get();

        return $this->response->show($fixedAsset, $handovers);
    }

    /**
     * Display the specified resource for public (QR scanning - no layout).
     */
    public function showPublic(FixedAsset $fixedAsset)
    {
        $fixedAsset->load([
            'location',
            'statusRef',
            'conditionRef',
            'vendorRef',
            'brandRef',
            'typeRef',
            'picUser.unit',
        ]);

        return $this->response->showPublic($fixedAsset);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(FixedAsset $fixedAsset)
    {
        $fixedAsset->load('picUser.unit');

        return $this->response->edit($fixedAsset, $this->service->formData());
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateFixedAssetRequest $request, FixedAsset $fixedAsset)
    {
        $this->service->update($fixedAsset, $request->validated());

        return $this->response->updated();
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(FixedAsset $fixedAsset)
    {
        $this->service->delete($fixedAsset);

        return $this->response->deleted();
    }
}
