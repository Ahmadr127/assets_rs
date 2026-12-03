<?php

$root = dirname(__DIR__, 2);

require $root.'/vendor/autoload.php';

$app = require_once $root.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use App\Services\FixedAssetService;
use Illuminate\Http\Request;

$admin = User::whereHas('role', fn ($q) => $q->where('name', 'admin'))->first();
auth()->setUser($admin);

$service = app(FixedAssetService::class);

$kasus = [
    'KIEV METAL CABINET',
    'kiev metal',
    'FAPUK/1655',
    '03257',
    'ICU',
    'dieni',
    'Zr.',
    'xyz-tidak-ada',
];

foreach ($kasus as $q) {
    $paginator = $service->paginate(['q' => $q]);

    $contoh = collect($paginator->items())
        ->pluck('nama_fixed_asset')
        ->take(3)
        ->map(fn ($n) => mb_substr((string) $n, 0, 32))
        ->all();

    echo str_pad('"'.$q.'"', 22).' total='.str_pad((string) $paginator->total(), 5).' '.implode(' | ', $contoh).PHP_EOL;
}

// Tanpa q = semua aset.
$semua = $service->paginate([]);
echo PHP_EOL.'tanpa q -> total='.$semua->total().PHP_EOL;

// Pagination membawa q.
$denganQ = $service->paginate(['q' => 'monitor']);
echo 'url halaman 2: '.$denganQ->url(2).PHP_EOL;

// Halaman index tetap sehat.
$request = Request::create('/fixed-assets', 'GET');
$request->headers->set('Accept', 'text/html');
$response = $kernel->handle($request);
$html = (string) $response->getContent();

echo PHP_EOL.'halaman index status : '.$response->getStatusCode().PHP_EOL;
echo 'input name="q"       : '.json_encode(str_contains($html, 'name="q"')).PHP_EOL;
echo 'jumlah filterDropdown: '.substr_count($html, 'filterDropdown({').PHP_EOL;
echo 'select biasa         : '.preg_match_all('/<select/i', $html).PHP_EOL;
echo 'ada error blade      : '.json_encode((bool) preg_match('/Undefined variable|Undefined array key|Attempt to read property/', $html)).PHP_EOL;
