<?php

namespace App\Http\Responses;

use App\Models\Role;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class RoleResponse extends WebResponse
{
    public function index(LengthAwarePaginator $roles): View
    {
        return $this->view('roles.index', compact('roles'));
    }

    /**
     * @param  Collection<int, \App\Models\Permission>  $permissions
     */
    public function create(Collection $permissions): View
    {
        return $this->view('roles.create', compact('permissions'));
    }

    /**
     * @param  Collection<int, \App\Models\Permission>  $permissions
     */
    public function edit(Role $role, Collection $permissions): View
    {
        return $this->view('roles.edit', compact('role', 'permissions'));
    }

    public function saved(Role $role, bool $created): RedirectResponse
    {
        return $this->redirectToRoute(
            'roles.index',
            [],
            $created ? 'Role berhasil dibuat' : 'Role berhasil diperbarui'
        );
    }

    public function deleted(): RedirectResponse
    {
        return $this->redirectToRoute('roles.index', [], 'Role berhasil dihapus');
    }
}
