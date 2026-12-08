<?php

use App\Http\Controllers\Api\AssetHandoverApiController;
use App\Http\Controllers\Api\AuthApiController;
use App\Http\Controllers\Api\FixedAssetApiController;
use App\Http\Controllers\Api\UserApiController;
use Illuminate\Support\Facades\Route;

Route::middleware(['throttle:120,1', 'auth.api.basic'])->group(function () {
    Route::get('me', [AuthApiController::class, 'me']);

    // Aset
    Route::middleware('api.permission:manage_fixed_assets')->group(function () {
        Route::get('assets', [FixedAssetApiController::class, 'index']);
        Route::post('assets', [FixedAssetApiController::class, 'store']);
        Route::get('master/options', [FixedAssetApiController::class, 'options']);

        // Daftar & detail khusus satu tipe (mis. /assets/tipe/komputer).
        Route::get('assets/tipe/{tipe}', [FixedAssetApiController::class, 'byType']);
        Route::get('assets/tipe/{tipe}/{asset}', [FixedAssetApiController::class, 'showByType'])->whereNumber('asset');

        Route::get('assets/{asset}', [FixedAssetApiController::class, 'show'])->whereNumber('asset');
        Route::put('assets/{asset}', [FixedAssetApiController::class, 'update'])->whereNumber('asset');
        Route::patch('assets/{asset}', [FixedAssetApiController::class, 'update'])->whereNumber('asset');
        Route::delete('assets/{asset}', [FixedAssetApiController::class, 'destroy'])->whereNumber('asset');
        Route::get('handover-options', [AssetHandoverApiController::class, 'options']);
    });

    // Serah terima
    Route::middleware('api.permission:manage_asset_handovers')->group(function () {
        Route::get('handovers', [AssetHandoverApiController::class, 'index']);
        Route::get('handovers/{handover}', [AssetHandoverApiController::class, 'show'])->whereNumber('handover');
        Route::get('handovers/{handover}/attachment', [AssetHandoverApiController::class, 'attachment'])->whereNumber('handover');
        Route::get('assets/{asset}/handovers', [AssetHandoverApiController::class, 'forAsset'])->whereNumber('asset');
        Route::post('assets/{asset}/handovers', [AssetHandoverApiController::class, 'store'])->whereNumber('asset');
    });

    // User & unit (untuk memilih PIC baru)
    Route::middleware('api.permission:manage_users')->group(function () {
        Route::get('users', [UserApiController::class, 'index']);
        Route::get('users/{user}', [UserApiController::class, 'show'])->whereNumber('user');
        Route::get('units', [UserApiController::class, 'units']);
        Route::post('sync/users', [UserApiController::class, 'sync']);
    });
});
