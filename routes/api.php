<?php

use App\Http\Controllers\Api\AssetHandoverApiController;
use App\Http\Controllers\Api\AuthApiController;
use App\Http\Controllers\Api\FixedAssetApiController;
use App\Http\Controllers\Api\UserApiController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Didaftarkan di bootstrap/app.php dengan prefix /api dan middleware `api`.
| Autentikasi memakai Bearer token Sanctum (POST /api/login).
|
| Permission mengikuti permission web yang sama, sehingga satu role berlaku
| untuk UI maupun API:
| - manage_fixed_assets  : daftar & detail aset, opsi serah terima
| - manage_asset_handovers: riwayat & pembuatan serah terima
| - manage_users         : daftar user & unit untuk memilih PIC
|
*/

Route::post('login', [AuthApiController::class, 'login'])->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('me', [AuthApiController::class, 'me']);
    Route::post('logout', [AuthApiController::class, 'logout']);

    // Aset
    Route::middleware('api.permission:manage_fixed_assets')->group(function () {
        Route::get('assets', [FixedAssetApiController::class, 'index']);
        Route::post('assets', [FixedAssetApiController::class, 'store']);
        Route::get('master/options', [FixedAssetApiController::class, 'options']);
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
