<?php

namespace App\Console\Commands;

use App\Models\FixedAsset;
use App\Models\PicAlias;
use App\Services\PicMappingService;
use Illuminate\Console\Command;

class MapPicCommand extends Command
{
    protected $signature = 'assets:map-pic
                            {--dry-run : Tampilkan rencana tanpa mengubah data (default)}
                            {--apply : Terapkan alias berstatus mapped ke fixed_assets}
                            {--suggest= : Hitung saran kandidat untuk satu teks PIC}';

    protected $description = 'Petakan teks PIC lama ke user shared berdasarkan pic_aliases yang sudah diverifikasi';

    public function handle(PicMappingService $service): int
    {
        if ($this->option('suggest') !== null) {
            return $this->showSuggestions($service, (string) $this->option('suggest'));
        }

        $mapped = PicAlias::query()->mapped()->whereNotNull('user_id')->count();
        $pending = PicAlias::query()->pending()->count();
        $ignored = PicAlias::query()->where('status', PicAlias::STATUS_IGNORED)->count();

        $this->info("Alias: mapped={$mapped}, pending={$pending}, ignored={$ignored}");

        if ($mapped === 0) {
            $this->warn('Belum ada alias mapped. Tidak ada yang dapat diterapkan.');

            return self::SUCCESS;
        }

        $rows = [];
        $totalAssets = 0;

        PicAlias::query()
            ->with('user')
            ->mapped()
            ->whereNotNull('user_id')
            ->orderBy('alias')
            ->chunkById(100, function ($aliases) use (&$rows, &$totalAssets) {
                foreach ($aliases as $alias) {
                    $count = FixedAsset::where('pic', $alias->alias)->count();
                    $totalAssets += $count;
                    $rows[] = [
                        $alias->alias,
                        $alias->user_id,
                        $alias->user?->nama_lengkap ?? '-',
                        $count,
                    ];
                }
            });

        $this->table(['Alias PIC', 'User ID', 'User', 'Aset'], $rows);
        $this->line("Total aset yang akan terhubung: {$totalAssets}");

        if (! $this->option('apply')) {
            $this->comment('Dry-run: tidak ada data yang diubah. Jalankan dengan --apply untuk menerapkan.');

            return self::SUCCESS;
        }

        $stats = $service->applyAll(function (PicAlias $alias, string $reason) {
            $this->warn("Dilewati: {$alias->alias} ({$reason})");
        });

        $this->info("Selesai: {$stats['aliases']} alias, {$stats['assets']} aset, {$stats['skipped']} dilewati.");

        return self::SUCCESS;
    }

    private function showSuggestions(PicMappingService $service, string $legacyPic): int
    {
        $result = $service->suggest($legacyPic);

        $this->line("Normalisasi: '{$result['normalized']}'");
        $this->line("Rekomendasi: {$result['recommendation']}");

        if ($result['candidates'] === []) {
            $this->warn('Tidak ada kandidat.');

            return self::SUCCESS;
        }

        $this->table(
            ['User ID', 'Nama', 'Unit', 'Confidence'],
            array_map(fn (array $candidate) => [
                $candidate['user_id'],
                $candidate['nama_lengkap'],
                $candidate['unit'] ?? '-',
                number_format($candidate['confidence'], 4),
            ], $result['candidates'])
        );

        return self::SUCCESS;
    }
}
