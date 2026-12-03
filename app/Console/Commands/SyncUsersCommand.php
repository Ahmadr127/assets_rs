<?php

namespace App\Console\Commands;

use App\Services\UserSyncService;
use Illuminate\Console\Command;

class SyncUsersCommand extends Command
{
    protected $signature = 'users:sync
                            {--dry-run : Hitung perubahan tanpa menulis ke database}';

    protected $description = 'Sinkronkan tabel users dan units dari sistem-user (db_user) ke database aset';

    public function handle(UserSyncService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');

        try {
            $stats = $service->sync($dryRun);
        } catch (\Throwable $exception) {
            $this->error('Sinkronisasi gagal: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['Tabel', 'Baru', 'Diperbarui', 'Tetap', 'Tidak ada di sumber'],
            [
                ['units', $stats['units_created'], $stats['units_updated'], $stats['units_unchanged'], '-'],
                ['users', $stats['users_created'], $stats['users_updated'], $stats['users_unchanged'], $stats['users_missing']],
            ]
        );

        if ($dryRun) {
            $this->comment('Dry-run: tidak ada data yang ditulis.');
        } else {
            $this->info('Sinkronisasi selesai. Password dan role lokal tidak diubah.');
        }

        if ($stats['users_missing'] > 0) {
            $this->warn("Ada {$stats['users_missing']} user lokal yang tidak lagi ada di sistem-user. Tidak dihapus otomatis; periksa manual.");
        }

        return self::SUCCESS;
    }
}
