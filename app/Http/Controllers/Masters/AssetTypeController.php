<?php

namespace App\Http\Controllers\Masters;

use App\Models\AssetType;

class AssetTypeController extends BaseMasterController
{
    protected function model(): string
    {
        return AssetType::class;
    }

    protected function viewPrefix(): string
    {
        return 'masters.types';
    }

    protected function routePrefix(): string
    {
        return 'masters.types';
    }

    protected function viewItemKey(): string
    {
        return 'type';
    }

    protected function itemLabel(): string
    {
        return 'Tipe asset';
    }

    protected function rules(?int $id = null): array
    {
        return [
            'name' => 'required|string|max:255|unique:asset_types,name'.($id ? ','.$id : ''),
            'code' => 'nullable|string|max:50|unique:asset_types,code'.($id ? ','.$id : ''),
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

    public function edit(AssetType $type)
    {
        return $this->editView($type);
    }

    public function update(\Illuminate\Http\Request $request, AssetType $type)
    {
        return $this->updateModel($request, $type);
    }

    public function destroy(AssetType $type)
    {
        return $this->destroyModel($type);
    }
}
