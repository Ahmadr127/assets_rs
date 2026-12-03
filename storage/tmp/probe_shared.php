<?php

$root = dirname(__DIR__, 2);

require $root.'/vendor/autoload.php';

$app = require_once $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$shared = Illuminate\Support\Facades\DB::connection('shared');

echo 'source db: '.$shared->getDatabaseName().PHP_EOL;

$cols = $shared->select("
    SELECT column_name, data_type, is_nullable
    FROM information_schema.columns
    WHERE table_name = 'users'
    ORDER BY ordinal_position
");

echo "kolom users (sumber):".PHP_EOL;
foreach ($cols as $c) {
    echo "  - {$c->column_name} ({$c->data_type}, nullable={$c->is_nullable})".PHP_EOL;
}

$sample = $shared->table('users')->select(['id', 'username', 'email', 'password'])->limit(3)->get();

echo PHP_EOL."contoh hash password:".PHP_EOL;
foreach ($sample as $u) {
    $algo = 'unknown';
    $hash = (string) $u->password;
    if (str_starts_with($hash, '$2y$')) {
        $algo = 'bcrypt';
    } elseif (str_starts_with($hash, '$argon2id$')) {
        $algo = 'argon2id';
    } elseif (str_starts_with($hash, '$2a$')) {
        $algo = 'bcrypt($2a$)';
    }

    echo "  id={$u->id} user={$u->username} algo={$algo} prefix=".substr($hash, 0, 7).PHP_EOL;
}

echo PHP_EOL.'total users: '.$shared->table('users')->count().PHP_EOL;

// Cek duplikasi login key
$dupEmail = $shared->table('users')->select('email')->groupBy('email')->havingRaw('COUNT(*) > 1')->count();
$dupUser = $shared->table('users')->select('username')->groupBy('username')->havingRaw('COUNT(*) > 1')->count();
echo 'email duplikat: '.$dupEmail.' | username duplikat: '.$dupUser.PHP_EOL;

// Bandingkan hash lokal vs sumber untuk user yang ada di keduanya
$localAdmin = App\Models\User::where('username', 'admin')->first();
if ($localAdmin) {
    $srcAdmin = $shared->table('users')->where('username', 'admin')->first();
    echo PHP_EOL.'admin lokal ada: ya'.PHP_EOL;
    echo '  hash lokal == hash sumber: '.json_encode($srcAdmin && $localAdmin->password === $srcAdmin->password).PHP_EOL;
}

// Berapa user lokal yang password-nya "placeholder" (tidak bisa login)?
echo 'users lokal dengan synced_at: '.App\Models\User::whereNotNull('synced_at')->count().PHP_EOL;
echo 'users lokal total: '.App\Models\User::count().PHP_EOL;
