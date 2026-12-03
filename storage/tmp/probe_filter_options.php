<?php

$root = dirname(__DIR__, 2);

require $root.'/vendor/autoload.php';

$app = require_once $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\FixedAsset;

echo 'total aset            : '.FixedAsset::count().PHP_EOL;
echo 'distinct nama         : '.FixedAsset::whereNotNull('nama_fixed_asset')->distinct()->count('nama_fixed_asset').PHP_EOL;
echo 'distinct kode_manual  : '.FixedAsset::whereNotNull('kode_manual')->where('kode_manual', '!=', '')->distinct()->count('kode_manual').PHP_EOL;
echo 'distinct asset_number : '.FixedAsset::whereNotNull('asset_number')->where('asset_number', '!=', '')->distinct()->count('asset_number').PHP_EOL;
echo 'pic teks tidak kosong : '.FixedAsset::whereNotNull('pic')->where('pic', '!=', '')->count().PHP_EOL;
