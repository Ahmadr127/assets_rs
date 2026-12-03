<?php

$root = dirname(__DIR__, 2);

require $root.'/vendor/autoload.php';

$app = require_once $root.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use Illuminate\Http\Request;

$admin = User::whereHas('role', fn ($q) => $q->where('name', 'admin'))->first();
auth()->setUser($admin);

$request = Request::create('/fixed-assets', 'GET');
$request->headers->set('Accept', 'text/html');
$response = $kernel->handle($request);
$html = (string) $response->getContent();

file_put_contents($root.'/storage/tmp/index_new.html', $html);

echo 'status: '.$response->getStatusCode().PHP_EOL;
echo 'panjang html: '.strlen($html).PHP_EOL;

echo PHP_EOL.'--- input/select name ---'.PHP_EOL;
preg_match_all('/<(?:input|select)[^>]*name="([^"]+)"/', $html, $m);
echo implode(', ', array_unique($m[1])).PHP_EOL;

echo PHP_EOL.'--- konfigurasi filterDropdown ---'.PHP_EOL;
preg_match_all("/filterDropdown\(\{\s*name:\s*'([^']+)'/", $html, $m2);
echo implode(', ', $m2[1]).PHP_EOL;

echo PHP_EOL.'--- jumlah filterDropdown ---'.PHP_EOL;
echo substr_count($html, 'filterDropdown({').PHP_EOL;

echo PHP_EOL.'--- placeholder input cari ---'.PHP_EOL;
if (preg_match('/name="q"[\s\S]{0,600}?placeholder="([^"]*)"/', $html, $m3)) {
    echo $m3[1].PHP_EOL;
}
