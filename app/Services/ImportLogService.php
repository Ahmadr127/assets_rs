<?php

namespace App\Services;

use App\Models\ImportBatch;
use App\Models\ImportLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Query log baris import: daftar berhalaman untuk halaman detail batch dan
 * data untuk unduhan Excel.
 */
class ImportLogService
{
    /**
     * @param  array{status?:string|null, search?:string|null, sort_by?:string|null, sort_order?:string|null}  $filters
     */
    public function paginateForBatch(ImportBatch $batch, array $filters, int $perPage = 50): LengthAwarePaginator
    {
        $query = $this->query($batch, $filters);

        $sortBy = $this->sortColumn($filters['sort_by'] ?? null);
        $sortOrder = strtolower((string) ($filters['sort_order'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';

        return $query
            ->orderBy($sortBy, $sortOrder)
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @param  array{status?:string|null, search?:string|null, sort_by?:string|null, sort_order?:string|null}  $filters
     * @return Collection<int, ImportLog>
     */
    public function downloadForBatch(ImportBatch $batch, string $type): Collection
    {
        $status = config('imports.download_statuses')[$type] ?? 'error';

        return ImportLog::query()
            ->where('import_batch_id', $batch->id)
            ->where('status', $status)
            ->orderBy('row_index')
            ->get();
    }

    public function downloadFilename(ImportBatch $batch, string $type): string
    {
        return "import_{$batch->id}_{$type}_".date('YmdHis').'.xlsx';
    }

    /**
     * @param  array{status?:string|null, search?:string|null}  $filters
     */
    private function query(ImportBatch $batch, array $filters): Builder
    {
        $query = ImportLog::query()->where('import_batch_id', $batch->id);

        $status = $filters['status'] ?? null;

        if ($status && $status !== 'all') {
            $query->where('status', $status);
        }

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $this->applySearch($query, $search);
        }

        return $query;
    }

    private function applySearch(Builder $query, string $search): void
    {
        $needle = '%'.mb_strtolower($search).'%';

        $query->where(function (Builder $query) use ($needle, $search) {
            // JSON disimpan sebagai teks; LOWER(...) LIKE portabel di pgsql & sqlite.
            $query->whereRaw('LOWER(CAST(mapped_data AS TEXT)) LIKE ?', [$needle])
                ->orWhereRaw('LOWER(CAST(row_data AS TEXT)) LIKE ?', [$needle])
                ->orWhere('row_index', 'like', '%'.$search.'%');
        });
    }

    /**
     * Batasi kolom sort agar tidak bisa dipakai untuk menyuntik SQL.
     */
    private function sortColumn(?string $column): string
    {
        $allowed = ['row_index', 'status', 'created_at', 'processed_at'];

        return in_array($column, $allowed, true) ? $column : 'row_index';
    }
}
