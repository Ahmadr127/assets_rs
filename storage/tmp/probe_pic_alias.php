<?php

$root = dirname(__DIR__, 2);

require $root.'/vendor/autoload.php';

$app = require_once $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\FixedAsset;
use App\Models\PicAlias;

echo '=== status alias ==='.PHP_EOL;
foreach (['pending', 'mapped', 'ignored'] as $s) {
    echo str_pad($s, 10).': '.PicAlias::where('status', $s)->count().PHP_EOL;
}
echo str_pad('total', 10).': '.PicAlias::count().PHP_EOL;

echo PHP_EOL.'=== aset ==='.PHP_EOL;
echo 'total aset            : '.FixedAsset::count().PHP_EOL;
echo 'PIC teks terisi       : '.FixedAsset::whereNotNull('pic')->where('pic', '<>', '')->count().PHP_EOL;
echo 'PIC user terhubung    : '.FixedAsset::whereNotNull('pic_user_id')->count().PHP_EOL;
echo 'PIC teks tanpa user   : '.FixedAsset::whereNull('pic_user_id')->whereNotNull('pic')->where('pic', '<>', '')->count().PHP_EOL;

echo PHP_EOL.'=== 5 alias pending teratas (paling banyak aset) ==='.PHP_EOL;
$top = PicAlias::withCount('fixedAssets')
    ->where('status', 'pending')
    ->orderByDesc('fixed_assets_count')
    ->limit(5)
    ->get();

foreach ($top as $a) {
    echo '- "'.$a->alias.'" | norm="'.$a->normalized_alias.'" | aset='.$a->fixed_assets_count.' | confidence='.var_export($a->confidence, true).PHP_EOL;
}

echo PHP_EOL.'=== contoh isi notes (saran sistem) ==='.PHP_EOL;
$contoh = PicAlias::whereNotNull('notes')->where('notes', '!=', '')->first();
if ($contoh) {
    echo 'alias : '.$contoh->alias.PHP_EOL;
    echo 'notes : '.$contoh->notes.PHP_EOL;
}

echo PHP_EOL.'=== alias mapped (jika ada) ==='.PHP_EOL;
foreach (PicAlias::with('user')->where('status', 'mapped')->limit(5)->get() as $a) {
    echo '- "'.$a->alias.'" -> user_id='.$a->user_id.' ('.($a->user?->nama_lengkap ?? '??').')'.PHP_EOL;
}
