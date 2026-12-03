<?php

namespace App\Console\Commands;

use App\Models\PicAlias;
use App\Models\User;
use App\Services\PicMappingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportPicAliasesCommand extends Command
{
    protected $signature = 'assets:import-pic-aliases
                            {file=docs/pic-mapping-template.csv : Path CSV template mapping}
                            {--reset : Hapus semua alias yang belum mapped sebelum import}';

    protected $description = 'Import teks PIC lama dan kandidat user dari CSV ke pic_aliases (status pending)';

    public function handle(PicMappingService $service): int
    {
        $path = base_path($this->argument('file'));

        if (! is_file($path)) {
            $this->error("File tidak ditemukan: {$path}");

            return self::FAILURE;
        }

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            $this->error("Tidak bisa membuka file: {$path}");

            return self::FAILURE;
        }

        $header = fgetcsv($handle);

        if ($header === false) {
            fclose($handle);
            $this->error('CSV kosong.');

            return self::FAILURE;
        }

        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
        $header = array_map(
            fn ($column) => trim(trim((string) $column), "\" \t\n\r\0\x0B"),
            $header
        );

        $required = ['legacy_pic', 'suggested_user_id', 'confidence', 'recommendation', 'notes'];

        foreach ($required as $column) {
            if (! in_array($column, $header, true)) {
                fclose($handle);
                $this->error("Kolom wajib tidak ditemukan: {$column}");

                return self::FAILURE;
            }
        }

        if ($this->option('reset')) {
            $deleted = PicAlias::query()->where('status', '!=', PicAlias::STATUS_MAPPED)->delete();
            $this->warn("Reset: {$deleted} alias non-mapped dihapus.");
        }

        $validUserIds = array_flip(User::pluck('id')->all());

        $stats = [
            'imported' => 0,
            'existing' => 0,
            'skipped' => 0,
            'invalid_user' => 0,
        ];

        DB::beginTransaction();

        try {
            while (($row = fgetcsv($handle)) !== false) {
                if (count($row) !== count($header)) {
                    $stats['skipped']++;

                    continue;
                }

                $data = array_combine($header, $row);
                $alias = trim((string) ($data['legacy_pic'] ?? ''));

                if ($alias === '') {
                    $stats['skipped']++;

                    continue;
                }

                if (PicAlias::where('alias', $alias)->exists()) {
                    $stats['existing']++;

                    continue;
                }

                $suggestedId = is_numeric($data['suggested_user_id'] ?? null)
                    ? (int) $data['suggested_user_id']
                    : null;

                if ($suggestedId !== null && ! isset($validUserIds[$suggestedId])) {
                    $suggestedId = null;
                    $stats['invalid_user']++;
                }

                $confidence = is_numeric($data['confidence'] ?? null)
                    ? round((float) $data['confidence'], 4)
                    : null;

                $notes = $this->buildNotes($data);

                PicAlias::create([
                    'alias' => $alias,
                    'normalized_alias' => $service->normalize($alias),
                    'user_id' => $suggestedId,
                    'status' => PicAlias::STATUS_PENDING,
                    'confidence' => $confidence,
                    'notes' => $notes,
                ]);

                $stats['imported']++;
            }

            DB::commit();
        } catch (\Throwable $exception) {
            DB::rollBack();
            fclose($handle);
            $this->error('Import gagal: '.$exception->getMessage());

            return self::FAILURE;
        }

        fclose($handle);

        $this->table(
            ['Import', 'Sudah ada', 'Dilewati', 'User tidak valid'],
            [[$stats['imported'], $stats['existing'], $stats['skipped'], $stats['invalid_user']]]
        );

        $this->info('Alias masuk sebagai status pending; tidak ada aset yang diubah.');

        return self::SUCCESS;
    }

    private function buildNotes(array $data): string
    {
        $parts = [];

        $recommendation = trim((string) ($data['recommendation'] ?? ''));
        if ($recommendation !== '') {
            $parts[] = "Rekomendasi: {$recommendation}";
        }

        $suggestedName = trim((string) ($data['suggested_user_name'] ?? ''));
        if ($suggestedName !== '') {
            $confidence = trim((string) ($data['confidence'] ?? ''));
            $parts[] = 'Kandidat: '.$suggestedName.($confidence !== '' ? " ({$confidence})" : '');
        }

        $altName = trim((string) ($data['alt_user_name'] ?? ''));
        if ($altName !== '') {
            $altConfidence = trim((string) ($data['alt_confidence'] ?? ''));
            $parts[] = 'Alternatif: '.$altName.($altConfidence !== '' ? " ({$altConfidence})" : '');
        }

        $notes = trim((string) ($data['notes'] ?? ''));
        if ($notes !== '') {
            $parts[] = $notes;
        }

        return implode('; ', $parts);
    }
}
