<?php

$root = dirname(__DIR__, 2);

require $root.'/vendor/autoload.php';

$app = require_once $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

// Simulasikan hash dari sistem-user (bcrypt cost 12, sama dengan config).
$sourceHash = Hash::make('rahasia-dari-sistem-user');

echo 'config BCRYPT_ROUNDS: '.config('hashing.bcrypt.rounds').PHP_EOL;
echo 'hash prefix: '.substr($sourceHash, 0, 7).PHP_EOL;
echo 'isHashed: '.json_encode(Hash::isHashed($sourceHash)).PHP_EOL;

DB::beginTransaction();

try {
    $user = User::forceCreate([
        'name' => 'Uji Salin Hash',
        'nama_lengkap' => 'Uji Salin Hash',
        'username' => 'ujisalin',
        'email' => 'ujisalin@example.test',
        'password' => $sourceHash,
        'role_id' => null,
    ]);

    $fresh = User::find($user->id);

    echo 'tersimpan identik: '.json_encode($fresh->password === $sourceHash).PHP_EOL;
    echo 'Hash::check password asli: '.json_encode(Hash::check('rahasia-dari-sistem-user', $fresh->password)).PHP_EOL;
} catch (Throwable $e) {
    echo 'GAGAL: '.get_class($e).': '.$e->getMessage().PHP_EOL;
}

// Uji skenario cost berbeda (mis. sumber memakai cost 10).
$differentCost = '$2y$10$'.substr(Hash::make('x'), 7);
echo PHP_EOL.'--- uji cost berbeda ---'.PHP_EOL;

try {
    $user2 = User::forceCreate([
        'name' => 'Uji Cost Beda',
        'nama_lengkap' => 'Uji Cost Beda',
        'username' => 'ujicost',
        'email' => 'ujicost@example.test',
        'password' => $differentCost,
        'role_id' => null,
    ]);
    echo 'tersimpan: ya'.PHP_EOL;
} catch (Throwable $e) {
    echo 'GAGAL: '.get_class($e).': '.$e->getMessage().PHP_EOL;
}

DB::rollBack();
