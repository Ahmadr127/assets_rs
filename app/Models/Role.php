<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'display_name',
        'description',
    ];

    /**
     * Cache nama permission per instance agar sidebar yang memanggil
     * `hasPermission()` berkali-kali tidak memindai koleksi berulang.
     *
     * @var array<int, string>|null
     */
    private ?array $permissionNames = null;

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function permissions()
    {
        return $this->belongsToMany(Permission::class, 'role_permission');
    }

    public function hasPermission($permission)
    {
        if (is_string($permission)) {
            return in_array($permission, $this->permissionNames(), true);
        }

        return (bool) $permission->intersect($this->permissions)->count();
    }

    /**
     * @return array<int, string>
     */
    private function permissionNames(): array
    {
        return $this->permissionNames ??= $this->permissions->pluck('name')->all();
    }
}
