<?php

namespace App\Http\Controllers\Masters;

use App\Models\AssetCondition;

class AssetConditionController extends BaseMasterController
{
    protected function model(): string
    {
        return AssetCondition::class;
    }

    protected function viewPrefix(): string
    {
        return 'masters.conditions';
    }

    protected function routePrefix(): string
    {
        return 'masters.conditions';
    }

    protected function viewItemKey(): string
    {
        return 'condition';
    }

    protected function itemLabel(): string
    {
        return 'Kondisi';
    }

    protected function hasSlug(): bool
    {
        return true;
    }

    protected function rules(?int $id = null): array
    {
        return [
            'name' => 'required|string|max:255|unique:asset_conditions,name'.($id ? ','.$id : ''),
            'slug' => 'nullable|string|max:255|unique:asset_conditions,slug'.($id ? ','.$id : ''),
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

    public function edit(AssetCondition $condition)
    {
        return $this->editView($condition);
    }

    public function update(\Illuminate\Http\Request $request, AssetCondition $condition)
    {
        return $this->updateModel($request, $condition);
    }

    public function destroy(AssetCondition $condition)
    {
        return $this->destroyModel($condition);
    }
}
