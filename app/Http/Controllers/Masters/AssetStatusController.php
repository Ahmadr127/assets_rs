<?php

namespace App\Http\Controllers\Masters;

use App\Models\AssetStatus;

class AssetStatusController extends BaseMasterController
{
    protected function model(): string
    {
        return AssetStatus::class;
    }

    protected function viewPrefix(): string
    {
        return 'masters.statuses';
    }

    protected function routePrefix(): string
    {
        return 'masters.statuses';
    }

    protected function viewItemKey(): string
    {
        return 'status';
    }

    protected function itemLabel(): string
    {
        return 'Status';
    }

    protected function hasSlug(): bool
    {
        return true;
    }

    protected function rules(?int $id = null): array
    {
        return [
            'name' => 'required|string|max:255|unique:asset_statuses,name'.($id ? ','.$id : ''),
            'slug' => 'nullable|string|max:255|unique:asset_statuses,slug'.($id ? ','.$id : ''),
            'description' => 'nullable|string',
        ];
    }

    public function index()
    {
        return $this->indexView();
    }

    public function create()
    {
        return $this->createView();
    }

    public function store(\Illuminate\Http\Request $request)
    {
        return $this->storeModel($request);
    }

    public function edit(AssetStatus $status)
    {
        return $this->editView($status);
    }

    public function update(\Illuminate\Http\Request $request, AssetStatus $status)
    {
        return $this->updateModel($request, $status);
    }

    public function destroy(AssetStatus $status)
    {
        return $this->destroyModel($status);
    }
}
