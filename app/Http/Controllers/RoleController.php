<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRoleRequest;
use App\Http\Requests\UpdateRoleRequest;
use App\Http\Responses\RoleResponse;
use App\Models\Role;
use App\Services\RoleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RoleController extends Controller
{
    public function __construct(
        private readonly RoleService $service,
        private readonly RoleResponse $response,
    ) {}

    public function index(Request $request): View
    {
        return $this->response->index(
            $this->service->paginate($request->only(['search', 'date_from', 'date_to']))
        );
    }

    public function create(): View
    {
        return $this->response->create($this->service->permissions());
    }

    public function store(StoreRoleRequest $request): RedirectResponse
    {
        $role = $this->service->create($request->validated());

        return $this->response->saved($role, true);
    }

    public function edit(Role $role): View
    {
        return $this->response->edit($role, $this->service->permissions());
    }

    public function update(UpdateRoleRequest $request, Role $role): RedirectResponse
    {
        $role = $this->service->update($role, $request->validated());

        return $this->response->saved($role, false);
    }

    public function destroy(Role $role): RedirectResponse
    {
        $this->service->delete($role);

        return $this->response->deleted();
    }
}
