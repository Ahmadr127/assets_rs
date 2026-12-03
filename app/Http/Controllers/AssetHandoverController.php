<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAssetHandoverRequest;
use App\Http\Responses\AssetHandoverResponse;
use App\Models\AssetCondition;
use App\Models\AssetHandover;
use App\Models\AssetStatus;
use App\Models\FixedAsset;
use App\Models\Location;
use App\Services\AssetHandoverService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AssetHandoverController extends Controller
{
    public function index(FixedAsset $fixedAsset, AssetHandoverResponse $response)
    {
        $fixedAsset->load('picUser.unit');

        $handovers = $fixedAsset->handovers()
            ->with(['fromUser', 'toUser', 'fromUnit', 'toUnit', 'location', 'conditionRef', 'statusRef'])
            ->paginate(10);

        return $response->index($fixedAsset, $handovers);
    }

    public function create(FixedAsset $fixedAsset, AssetHandoverResponse $response)
    {
        $fixedAsset->load('picUser.unit');

        return $response->create($fixedAsset, [
            'locations' => Location::orderBy('name')->pluck('name', 'id'),
            'statuses' => AssetStatus::orderBy('name')->pluck('name', 'id'),
            'conditions' => AssetCondition::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(
        StoreAssetHandoverRequest $request,
        FixedAsset $fixedAsset,
        AssetHandoverService $service,
        AssetHandoverResponse $response
    ): RedirectResponse {
        $data = $request->validated();

        if ($request->hasFile('attachment')) {
            $data['attachment_path'] = $request->file('attachment')->store('handovers', 'local');
        }

        $handover = $service->create($fixedAsset, $data, auth()->id());

        return $response->stored($handover);
    }

    public function show(AssetHandover $handover, AssetHandoverResponse $response)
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

        return $response->show($handover);
    }

    public function print(AssetHandover $handover, AssetHandoverResponse $response)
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
        ]);

        return $response->print($handover);
    }

    public function attachment(AssetHandover $handover): StreamedResponse
    {
        abort_unless(
            $handover->attachment_path && Storage::disk('local')->exists($handover->attachment_path),
            404
        );

        return Storage::disk('local')->download($handover->attachment_path);
    }
}
