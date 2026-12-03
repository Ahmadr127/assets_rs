<?php

namespace App\Http\Responses;

use App\Models\Permission;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PermissionResponse extends WebResponse
{
    public function index(LengthAwarePaginator $permissions): View
    {
        return $this->view('permissions.index', compact('permissions'));
    }

    public function create(): View
    {
        return $this->view('permissions.create');
    }

    public function edit(Permission $permission): View
    {
        return $this->view('permissions.edit', compact('permission'));
    }

    public function saved(bool $created): RedirectResponse
    {
        return $this->redirectToRoute(
            'permissions.index',
            [],
            $created ? 'Permission berhasil dibuat' : 'Permission berhasil diperbarui'
        );
    }

    public function deleted(): RedirectResponse
    {
        return $this->redirectToRoute('permissions.index', [], 'Permission berhasil dihapus');
    }
}
