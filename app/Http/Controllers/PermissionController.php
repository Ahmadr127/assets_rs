<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePermissionRequest;
use App\Http\Requests\UpdatePermissionRequest;
use App\Http\Responses\PermissionResponse;
use App\Models\Permission;
use App\Services\PermissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PermissionController extends Controller
{
    public function __construct(
        private readonly PermissionService $service,
        private readonly PermissionResponse $response,
    ) {}

    public function index(Request $request): View
    {
        return $this->response->index(
            $this->service->paginate($request->only(['search', 'date_from', 'date_to']))
        );
    }

    public function create(): View
    {
        return $this->response->create();
    }

    public function store(StorePermissionRequest $request): RedirectResponse
    {
        $this->service->create($request->validated());

        return $this->response->saved(true);
    }

    public function edit(Permission $permission): View
    {
        return $this->response->edit($permission);
    }

    public function update(UpdatePermissionRequest $request, Permission $permission): RedirectResponse
    {
        $this->service->update($permission, $request->validated());

        return $this->response->saved(false);
    }

    public function destroy(Permission $permission): RedirectResponse
    {
        $this->service->delete($permission);

        return $this->response->deleted();
    }
}
