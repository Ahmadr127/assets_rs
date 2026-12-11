<?php

use App\Http\Controllers\AssetHandoverController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DinamicLookupController;
use App\Http\Controllers\ExcelImportController;
use App\Http\Controllers\FixedAssetController;
use App\Http\Controllers\Masters\AssetConditionController;
use App\Http\Controllers\Masters\AssetStatusController;
use App\Http\Controllers\Masters\AssetTypeController;
use App\Http\Controllers\Masters\BrandController;
use App\Http\Controllers\Masters\LocationController;
use App\Http\Controllers\Masters\VendorController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\PicAliasController;
use App\Http\Controllers\QRCodeController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserLookupController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will be
| assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {
    return redirect('/login');
});

// Authentication routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    // Dibatasi karena login dapat memicu verifikasi ke database sistem-user.
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
});

// Protected routes
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // User Management routes — user adalah replika sistem-user; hanya role yang dikelola.
    Route::middleware('permission:manage_users')->group(function () {
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::post('users/sync', [UserController::class, 'sync'])->name('users.sync');
        Route::get('users/{user}/edit', [UserController::class, 'edit'])->whereNumber('user')->name('users.edit');
        Route::put('users/{user}', [UserController::class, 'update'])->whereNumber('user')->name('users.update');
    });

    // Role Management routes
    Route::middleware('permission:manage_roles')->group(function () {
        Route::resource('roles', RoleController::class);
    });

    // Permission Management routes
    Route::middleware('permission:manage_permissions')->group(function () {
        Route::resource('permissions', PermissionController::class);
    });

    // Fixed Assets Management routes
    Route::middleware('permission:manage_fixed_assets')->group(function () {
        Route::get('lookup/users', UserLookupController::class)->name('lookup.users');

        // Filter Options (Async)
        Route::get('fixed-assets/filter-options', [FixedAssetController::class, 'filterOptions'])->name('fixed-assets.filter-options');
        Route::resource('fixed-assets', FixedAssetController::class);

        // Excel Import routes
        Route::prefix('imports')->as('imports.')->group(function () {
            Route::get('/', [ExcelImportController::class, 'index'])->name('index');
            Route::get('/create', [ExcelImportController::class, 'create'])->name('create');
            Route::get('/template', [ExcelImportController::class, 'downloadTemplate'])->name('template');
            Route::post('/upload', [ExcelImportController::class, 'uploadAndDetect'])->name('upload');
            Route::get('/{batch}/mapping', [ExcelImportController::class, 'showMapping'])->name('mapping');
            Route::post('/{batch}/configure-mapping', [ExcelImportController::class, 'configureMapping'])->name('configure-mapping');
            Route::get('/{batch}/preview', [ExcelImportController::class, 'preview'])->name('preview');
            Route::post('/{batch}/process', [ExcelImportController::class, 'processImport'])->name('process');
            Route::get('/{batch}/progress', [ExcelImportController::class, 'progress'])->name('progress');
            Route::get('/{batch}/progress-data', [ExcelImportController::class, 'getProgress'])->name('progress-data');
            Route::get('/{batch}/download-filtered', [ExcelImportController::class, 'downloadFilteredData'])->name('download-filtered');
            Route::get('/{batch}', [ExcelImportController::class, 'show'])->name('show');
            Route::delete('/{batch}', [ExcelImportController::class, 'destroy'])->name('destroy');
            Route::post('/{batch}/cancel', [ExcelImportController::class, 'cancel'])->name('cancel');
            Route::post('/{batch}/retry', [ExcelImportController::class, 'retry'])->name('retry');
        });

        // Masters (Lokasi, Status, Kondisi, Vendor, Brand, Tipe)
        Route::prefix('masters')->as('masters.')->group(function () {
            Route::resource('locations', LocationController::class)->except(['show']);
            Route::resource('statuses', AssetStatusController::class)->except(['show']);
            Route::resource('conditions', AssetConditionController::class)->except(['show']);
            Route::resource('vendors', VendorController::class)->except(['show']);
            Route::resource('brands', BrandController::class)->except(['show']);
            Route::resource('types', AssetTypeController::class)->except(['show']);

            // JSON lookup endpoints (search and create)
            Route::get('lookup/{entity}', [DinamicLookupController::class, 'search'])->name('lookup.search');
            Route::post('lookup/{entity}', [DinamicLookupController::class, 'store'])->name('lookup.store');
        });
    });

    // Mapping PIC legacy ke user aset (permission terpisah dari aset).
    Route::middleware('permission:manage_pic_mapping')->group(function () {
        Route::get('pic-aliases', [PicAliasController::class, 'index'])->name('pic-aliases.index');
        Route::post('pic-aliases/apply', [PicAliasController::class, 'apply'])->name('pic-aliases.apply');
        Route::get('pic-aliases/{picAlias}/edit', [PicAliasController::class, 'edit'])->name('pic-aliases.edit');
        Route::patch('pic-aliases/{picAlias}', [PicAliasController::class, 'update'])->name('pic-aliases.update');
    });

    // Serah terima aset (permission terpisah dari CRUD aset).
    Route::middleware('permission:manage_asset_handovers')->group(function () {
        // Single aset per dokumen.
        Route::get('fixed-assets/{fixedAsset}/handovers', [AssetHandoverController::class, 'index'])->name('fixed-assets.handovers.index');
        Route::get('fixed-assets/{fixedAsset}/handovers/create', [AssetHandoverController::class, 'create'])->name('fixed-assets.handovers.create');
        Route::post('fixed-assets/{fixedAsset}/handovers', [AssetHandoverController::class, 'store'])->name('fixed-assets.handovers.store');
        Route::get('handovers/{handover}', [AssetHandoverController::class, 'show'])->name('handovers.show');
        Route::get('handovers/{handover}/print', [AssetHandoverController::class, 'print'])->name('handovers.print');
        Route::get('handovers/{handover}/attachment', [AssetHandoverController::class, 'attachment'])->name('handovers.attachment');
    });

});

// Public routes (no auth required) - placed at the end to avoid conflicts
// Public view for asset (QR code scanning) - separate from admin routes
Route::get('/asset/{fixedAsset}', [FixedAssetController::class, 'showPublic'])->name('asset.public.show');

// QR Code routes (public)
Route::prefix('qr')->name('qr.')->group(function () {
    // General QR code generation
    Route::get('generate', [QRCodeController::class, 'generate'])->name('generate');

    // Fixed Asset specific QR codes
    Route::get('asset/{fixedAsset}', [QRCodeController::class, 'fixedAsset'])->name('asset');
    Route::get('asset/{fixedAsset}/print', [QRCodeController::class, 'printableAsset'])->name('asset.print');
    Route::get('asset/{fixedAsset}/download', [QRCodeController::class, 'download'])->name('asset.download');
});
