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
            'nama_fixed_asset',
            'kode',
            'asset_number',
            'location_id',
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
