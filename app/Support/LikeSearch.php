<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Pencarian teks yang portabel antar driver.
 *
 * PostgreSQL punya ILIKE; SQLite/MySQL tidak. Untuk menjaga perilaku sama di
 * production (pgsql) dan test (sqlite), pencarian memakai LOWER(...) LIKE.
 */
class LikeSearch
{
    /**
     * Tambahkan kondisi "kolom mengandung $term" (case-insensitive).
     *
     * @param  array<int, string>  $columns
     */
    public static function any(Builder $query, array $columns, string $term): Builder
    {
        $term = trim($term);

        if ($term === '') {
            return $query;
        }

        $needle = '%'.mb_strtolower($term).'%';

        return $query->where(function (Builder $query) use ($columns, $needle) {
            foreach ($columns as $column) {
                $query->orWhereRaw("LOWER({$column}) LIKE ?", [$needle]);
            }
        });
    }

    /**
     * Operator LIKE yang sesuai driver (dipakai bila butuh query mentah).
     */
    public static function operator(): string
    {
        return DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
    }
}
