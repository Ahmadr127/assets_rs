<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Unit aset. Replika dari `sistem-user` (db_user.units) yang disinkronkan
 * oleh `users:sync`. Aplikasi assets_rs tidak mengelola unit secara mandiri.
 */
class Unit extends Model
{
    use HasFactory;

    protected $fillable = [
        'kode_unit',
        'nama_unit',
        'deskripsi_unit',
        'status_unit',
    ];

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'unit_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status_unit', 'aktif');
    }
}
