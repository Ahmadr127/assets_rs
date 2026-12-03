<?php

namespace App\Http\Responses;

use App\Models\AssetHandover;
use App\Models\FixedAsset;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class AssetHandoverResponse extends WebResponse
{
    public function index(FixedAsset $fixedAsset, LengthAwarePaginator $handovers): View
    {
        return $this->view('handovers.index', compact('fixedAsset', 'handovers'));
    }

    public function create(FixedAsset $fixedAsset, array $masters): View
    {
        return $this->view('handovers.create', array_merge(['fixedAsset' => $fixedAsset], $masters));
    }

    public function stored(AssetHandover $handover): RedirectResponse
    {
        return $this->redirectToRoute(
            'handovers.show',
            $handover,
            "Serah terima {$handover->document_number} berhasil dibuat."
        );
    }

    public function show(AssetHandover $handover): View
    {
        return $this->view('handovers.show', compact('handover'));
    }

    public function print(AssetHandover $handover): View
    {
        return $this->view('handovers.print', compact('handover'));
    }
}
