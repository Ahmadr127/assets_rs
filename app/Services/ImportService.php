<?php

namespace App\Services;

use App\Jobs\ProcessExcelImport;
use App\Models\ImportBatch;
use App\Models\ImportLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Orkestrasi alur import aset: unggah → mapping → preview → proses → riwayat.
 *
 * Controller hanya menerjemahkan request menjadi pemanggilan service ini dan
 * mengembalikan response; seluruh urutan langkah ada di sini.
 */
class ImportService
{
    public function __construct(
        private readonly ExcelImportService $excel,
        private readonly ImportBatchService $batches,
        private readonly DataFilterService $filters,
        private readonly ImportLogService $logs,
    ) {}

    /**
     * Batch milik user, terbaru lebih dulu.
     */
    public function paginateForUser(int $userId, int $perPage = 10): LengthAwarePaginator
    {
        return ImportBatch::query()
            ->where('user_id', $userId)
            ->recent()
            ->paginate($perPage);
    }

    /**
     * Simpan file unggahan lalu deteksi header.
     */
    public function upload(UploadedFile $file, int $userId, string $entityType = 'fixed_assets'): ImportBatch
    {
        $batch = $this->batches->createImportBatch($file, $userId, $entityType);

        $this->excel->detectHeaders($batch);

        return $batch;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function headers(ImportBatch $batch): array
    {
        return $this->excel->detectHeaders($batch);
    }

    public function saveMapping(ImportBatch $batch, array $mapping): ImportBatch
    {
        return $this->batches->saveMappingConfig($batch, $mapping);
    }

    /**
     * Baca ulang file, validasi, simpan hasil validasi, dan buat ringkasan.
     *
     * @return array{validatedData:array<string, mixed>, summary:array<string, mixed>}
     */
    public function preview(ImportBatch $batch): array
    {
        $data = $this->excel->readAndMapData($batch);
        $validatedData = $this->excel->validateAndFilterData($batch, $data);

        $this->batches->saveValidationResults($batch, $validatedData);

        return [
            'validatedData' => $validatedData,
            'summary' => $this->filters->generateImportSummary($validatedData),
        ];
    }

    /**
     * Proses batch. Queue `sync` dijalankan langsung agar cocok untuk shared
     * hosting; driver lain memakai job latar.
     *
     * @return bool true bila diproses lewat queue (belum selesai)
     */
    public function process(ImportBatch $batch, string $action): bool
    {
        if (config('queue.default') === 'sync') {
            // Batas waktu & memori dinaikkan untuk file besar.
            @set_time_limit(600);
            @ini_set('memory_limit', '512M');

            ProcessExcelImport::dispatchSync($batch, $action);

            return false;
        }

        ProcessExcelImport::dispatch($batch, $action);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function statistics(ImportBatch $batch): array
    {
        return $this->batches->getBatchStatistics($batch);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function logs(ImportBatch $batch, array $filters): LengthAwarePaginator
    {
        return $this->logs->paginateForBatch($batch, $filters);
    }

    public function download(ImportBatch $batch, string $type): BinaryFileResponse
    {
        /** @var Collection<int, ImportLog> $logs */
        $logs = $this->logs->downloadForBatch($batch, $type);

        return Excel::download(
            new \App\Exports\ImportLogsExport($logs),
            $this->logs->downloadFilename($batch, $type)
        );
    }

    public function delete(ImportBatch $batch): void
    {
        $this->batches->deleteBatch($batch);
    }

    public function cancel(ImportBatch $batch): ImportBatch
    {
        return $this->batches->cancelBatch($batch);
    }

    public function retry(ImportBatch $batch): ImportBatch
    {
        return $this->batches->retryBatch($batch);
    }
}
