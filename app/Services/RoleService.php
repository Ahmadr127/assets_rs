<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class RoleService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{search?:string|null, date_from?:string|null, date_to?:string|null}  $filters
     */
    public function paginate(array $filters, int $perPage = 10): LengthAwarePaginator
    {
        $query = Role::with('permissions');

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('display_name', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        return $query->latest()->paginate($perPage)->withQueryString();
    }

    /**
     * @return Collection<int, Permission>
     */
    public function permissions(): Collection
    {
        return Permission::orderBy('name')->get();
    }

    public function create(array $data): Role
    {
        $role = Role::create([
            'name' => $data['name'],
            'display_name' => $data['display_name'],
            'description' => $data['description'] ?? null,
        ]);

        $permissionIds = $data['permissions'] ?? [];

        $role->permissions()->sync($permissionIds);
        $this->auditPermissionChanges($role, [], $permissionIds);

        return $role;
    }

    public function update(Role $role, array $data): Role
    {
        $role->update([
            'name' => $data['name'],
            'display_name' => $data['display_name'],
            'description' => $data['description'] ?? null,
        ]);

        $oldPermissionIds = $role->permissions()->pluck('permissions.id')->all();
        $permissionIds = $data['permissions'] ?? [];

        $role->permissions()->sync($permissionIds);
        $this->auditPermissionChanges($role, $oldPermissionIds, $permissionIds);

        return $role;
    }

    public function delete(Role $role): void
    {
        $role->delete();
    }

    /**
     * Perubahan tabel pivot role_permission tidak memicu event Eloquent,
     * jadi dicatat eksplisit sebagai perubahan relasi `permissions`.
     *
     * @param  array<int, int|string>  $old
     * @param  array<int, int|string>  $new
     */
    private function auditPermissionChanges(Role $role, array $old, array $new): void
    {
        $old = array_values(array_unique(array_map('intval', $old)));
        $new = array_values(array_unique(array_map('intval', $new)));

        sort($old);
        sort($new);

        if ($old === $new) {
            return;
        }

        $this->audit->record(
            'updated',
            $role,
            ['permissions' => $old],
            ['permissions' => $new]
        );
    }
}
