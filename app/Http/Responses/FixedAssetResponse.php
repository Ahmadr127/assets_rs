<?php

namespace App\Http\Responses;

use App\Models\FixedAsset;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class FixedAssetResponse extends WebResponse
{
    public function index(LengthAwarePaginator $fixedAssets, array $options): View
    {
        return $this->view('fixed-assets.index', array_merge([
            'fixedAssets' => $fixedAssets,
        ], $options));
    }

    public function create(array $formData): View
    {
        return $this->view('fixed-assets.create', $formData);
    }

    public function stored(): RedirectResponse
    {
        return $this->redirectToRoute('fixed-assets.index', [], 'Fixed Asset berhasil ditambahkan');
    }

    public function show(FixedAsset $fixedAsset, Collection $handovers): View
    {
        return $this->view('fixed-assets.show', compact('fixedAsset', 'handovers'));
    }

    public function showPublic(FixedAsset $fixedAsset): View
    {
        return $this->view('fixed-assets.show-public', compact('fixedAsset'));
    }

    public function edit(FixedAsset $fixedAsset, array $formData): View
    {
        return $this->view('fixed-assets.edit', array_merge([
            'fixedAsset' => $fixedAsset,
        ], $formData));
    }

    public function updated(): RedirectResponse
    {
        return $this->redirectToRoute('fixed-assets.index', [], 'Fixed Asset berhasil diperbarui');
    }

    public function deleted(): RedirectResponse
    {
        return $this->redirectToRoute('fixed-assets.index', [], 'Fixed Asset berhasil dihapus');
    }
}
