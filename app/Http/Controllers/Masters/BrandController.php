<?php

namespace App\Http\Controllers\Masters;

use App\Models\Brand;

class BrandController extends BaseMasterController
{
    protected function model(): string
    {
        return Brand::class;
    }

    protected function viewPrefix(): string
    {
        return 'masters.brands';
    }

    protected function routePrefix(): string
    {
        return 'masters.brands';
    }

    protected function viewItemKey(): string
    {
        return 'brand';
    }

    protected function itemLabel(): string
    {
        return 'Brand';
    }

    protected function rules(?int $id = null): array
    {
        return [
            'name' => 'required|string|max:255|unique:brands,name'.($id ? ','.$id : ''),
            'code' => 'nullable|string|max:50|unique:brands,code'.($id ? ','.$id : ''),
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

    public function edit(Brand $brand)
    {
        return $this->editView($brand);
    }

    public function update(\Illuminate\Http\Request $request, Brand $brand)
    {
        return $this->updateModel($request, $brand);
    }

    public function destroy(Brand $brand)
    {
        return $this->destroyModel($brand);
    }
}
