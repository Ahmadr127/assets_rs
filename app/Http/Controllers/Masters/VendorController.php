<?php

namespace App\Http\Controllers\Masters;

use App\Models\Vendor;

class VendorController extends BaseMasterController
{
    protected function model(): string
    {
        return Vendor::class;
    }

    protected function viewPrefix(): string
    {
        return 'masters.vendors';
    }

    protected function routePrefix(): string
    {
        return 'masters.vendors';
    }

    protected function viewItemKey(): string
    {
        return 'vendor';
    }

    protected function itemLabel(): string
    {
        return 'Vendor';
    }

    protected function rules(?int $id = null): array
    {
        return [
            'name' => 'required|string|max:255|unique:vendors,name'.($id ? ','.$id : ''),
            'contact' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'address' => 'nullable|string',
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

    public function edit(Vendor $vendor)
    {
        return $this->editView($vendor);
    }

    public function update(\Illuminate\Http\Request $request, Vendor $vendor)
    {
        return $this->updateModel($request, $vendor);
    }

    public function destroy(Vendor $vendor)
    {
        return $this->destroyModel($vendor);
    }
}
