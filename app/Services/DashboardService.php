<?php

namespace App\Services;

use App\Models\AssetHandover;
use App\Models\FixedAsset;
use App\Models\User;

/**
 * Angka ringkas untuk halaman dashboard aset.
 */
class DashboardService
{
    /**
     * @return array<string, int>
     */
    public function statistics(): array
    {
        return [
            'total_assets' => FixedAsset::count(),
            'assets_with_pic' => FixedAsset::whereNotNull('pic_user_id')->count(),
            'assets_without_pic' => FixedAsset::whereNull('pic_user_id')
                ->whereNotNull('pic')
                ->where('pic', '<>', '')
                ->count(),
            'handovers_this_month' => AssetHandover::whereYear('created_at', now()->year)
                ->whereMonth('created_at', now()->month)
                ->count(),
            'total_users' => User::count(),
        ];
    }
}
