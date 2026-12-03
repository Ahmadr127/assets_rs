<?php

namespace App\Http\Controllers\Masters;

use App\Models\Location;

class LocationController extends BaseMasterController
{
    protected function model(): string
    {
        return Location::class;
    }

    protected function viewPrefix(): string
    {
        return 'masters.locations';
    }

    protected function routePrefix(): string
    {
        return 'masters.locations';
    }

    protected function viewItemKey(): string
    {
        return 'location';
    }

    protected function itemLabel(): string
    {
        return 'Lokasi';
    }

    protected function rules(?int $id = null): array
    {
        return [
            'name' => 'required|string|max:255|unique:locations,name'.($id ? ','.$id : ''),
            'code' => 'nullable|string|max:50|unique:locations,code'.($id ? ','.$id : ''),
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

    public function edit(Location $location)
    {
        return $this->editView($location);
    }

    public function update(\Illuminate\Http\Request $request, Location $location)
    {
        return $this->updateModel($request, $location);
    }

    public function destroy(Location $location)
    {
        return $this->destroyModel($location);
    }
}
