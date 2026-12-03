<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * User aset (replika dari `sistem-user`).
 *
 * Sumber kebenaran user adalah db_user.users. Data di tabel ini disinkronkan
 * oleh command `users:sync`; assets_rs tidak membuat user sendiri.
 */
class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'nama_lengkap',
        'nip',
        'username',
        'email',
        'password',
        'role_id',
        'unit_id',
        'synced_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'synced_at' => 'datetime',
        ];
    }

    /**
     * Nama tampilan: pakai nama_lengkap replika, fallback ke name lama.
     */
    public function getDisplayNameAttribute(): string
    {
        return $this->nama_lengkap ?: ($this->name ?? '');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * Aset yang PIC-nya user ini (FK lokal `fixed_assets.pic_user_id`).
     */
    public function fixedAssets(): HasMany
    {
        return $this->hasMany(FixedAsset::class, 'pic_user_id');
    }

    public function hasRole($role)
    {
        if (is_string($role)) {
            return $this->role?->name === $role;
        }

        return $this->role?->id === $role->id;
    }

    public function hasPermission($permission)
    {
        return (bool) $this->role?->hasPermission($permission);
    }
}
