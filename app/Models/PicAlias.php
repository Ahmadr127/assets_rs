<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PicAlias extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_MAPPED = 'mapped';

    public const STATUS_IGNORED = 'ignored';

    protected $fillable = [
        'alias',
        'normalized_alias',
        'user_id',
        'status',
        'confidence',
        'notes',
        'verified_by',
        'verified_at',
    ];

    protected $casts = [
        'confidence' => 'float',
        'verified_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Aset legacy yang masih memakai teks PIC ini.
     */
    public function fixedAssets(): HasMany
    {
        return $this->hasMany(FixedAsset::class, 'pic', 'alias');
    }

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeMapped($query)
    {
        return $query->where('status', self::STATUS_MAPPED);
    }
}
