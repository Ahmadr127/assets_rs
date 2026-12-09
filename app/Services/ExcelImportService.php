<?php

namespace App\Services;

use App\Models\FixedAsset;
use App\Models\ImportBatch;
use App\Models\ImportLog;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ExcelImportService
{
    protected DataFilterService $filterService;

    protected ImportBatchService $batchService;

    public function __construct(DataFilterService $filterService, ImportBatchService $batchService)
    {
        $this->filterService = $filterService;
        $this->batchService = $batchService;
    }

    /**
     * Field yang tidak boleh masuk ke `fixed_assets` lewat import.
     *
     * PIC sengaja dikecualikan: perpindahan PIC hanya lewat serah terima agar
     * riwayat `asset_handovers` tidak bolong.
     *
     * @return list<string>
     */
    protected function ignoredFields(): array
    {
        return array_values((array) config('imports.ignored_fields', ['pic', 'pic_user_id']));
    }

    /**
     * Buang field terlarang dari hasil mapping.
     *
     * Mapping batch lama bisa saja masih menyebut `pic`/`pic_user_id`; nilai
     * itu diabaikan tanpa membuat proses gagal.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function withoutIgnoredFields(array $data): array
    {
        return array_diff_key($data, array_flip($this->ignoredFields()));
    }

    /**
     * Detect headers from Excel file
     */
    public function detectHeaders(ImportBatch $batch): array
    {
        try {
            $filePath = Storage::path($batch->stored_filename);
            $spreadsheet = IOFactory::load($filePath);
            $worksheet = $spreadsheet->getActiveSheet();

            // Get first row as headers
            $headers = [];
            $firstRow = $worksheet->getRowIterator(1, 1)->current();
            $cellIterator = $firstRow->getCellIterator();
            $cellIterator->setIterateOnlyExistingCells(false);

            foreach ($cellIterator as $cell) {
                // Get calculated value if it's a formula, otherwise get the raw value
                try {
                    $value = $cell->getCalculatedValue();
                } catch (\Exception $e) {
                    // If calculation fails, fallback to raw value
                    $value = $cell->getValue();
                }

                if ($value !== null && $value !== '') {
                    $headers[] = [
                        'excel_column' => $cell->getColumn(),
                        'excel_header' => trim($value),
                        'suggested_field' => $this->suggestDatabaseField(trim($value)),
                    ];
                }
            }

            return $headers;
        } catch (Exception $e) {
            throw new Exception('Failed to detect headers: '.$e->getMessage());
        }
    }

    /**
     * Suggest database field based on Excel header
     */
    protected function suggestDatabaseField(string $excelHeader): ?string
    {
        $mappings = [
            // Exact matches
            'kode' => 'kode',
            'kode_manual' => 'kode_manual',
            'po' => 'po',
            'asset_number' => 'asset_number',
            'asset number' => 'asset_number',
            'nomor asset' => 'asset_number',
            'nama_fixed_asset' => 'nama_fixed_asset',
            'nama fixed asset' => 'nama_fixed_asset',
            'tipe_fixed_asset' => 'tipe_fixed_asset',
            'tipe fixed asset' => 'tipe_fixed_asset',
            'taksiran_umur' => 'taksiran_umur',
            'taksiran umur' => 'taksiran_umur',
            'nilai_awal' => 'nilai_awal',
            'nilai awal' => 'nilai_awal',
            'efektif_mulai' => 'efektif_mulai',
            'efektif mulai' => 'efektif_mulai',
            'deskripsi' => 'deskripsi',
            'lokasi' => 'lokasi',
            'status' => 'status',
            'kondisi' => 'kondisi',
            'vendor' => 'vendor',
            'brand' => 'brand',
            'code_type' => 'code_type',
            'serial_number' => 'serial_number',
            'pic' => 'pic',
            'harus_dicek_fisik' => 'harus_dicek_fisik',

            // Alternative names
            'nama' => 'nama_fixed_asset',
            'name' => 'nama_fixed_asset',
            'asset name' => 'nama_fixed_asset',
            'tipe' => 'tipe_fixed_asset',
            'type' => 'tipe_fixed_asset',
            'umur' => 'taksiran_umur',
            'age' => 'taksiran_umur',
            'nilai' => 'nilai_awal',
            'value' => 'nilai_awal',
            'harga' => 'nilai_awal',
            'price' => 'nilai_awal',
            'tanggal' => 'efektif_mulai',
            'date' => 'efektif_mulai',
            'location' => 'lokasi',
            'condition' => 'kondisi',
            'serial' => 'serial_number',
            'sn' => 'serial_number',
            'purchase order' => 'po',
            'purchase_order' => 'po',
        ];

        $normalized = strtolower(trim($excelHeader));

        if (isset($mappings[$normalized])) {
            return $mappings[$normalized];
        }

        // Label template memakai teks manusia, mis. "Kode (Auto-generated
        // jika kosong)". Buang keterangan dalam tanda kurung lalu cocokkan
        // lagi, baik ke alias di atas maupun ke label `config/imports.fields`.
        $withoutNote = strtolower(trim(preg_replace('/\s*\([^)]*\)\s*/', ' ', $excelHeader)));

        if ($withoutNote !== '' && isset($mappings[$withoutNote])) {
            return $mappings[$withoutNote];
        }

        foreach ((array) config('imports.fields', []) as $field => $label) {
            $label = strtolower(trim((string) $label));
            $labelWithoutNote = strtolower(trim(preg_replace('/\s*\([^)]*\)\s*/', ' ', (string) $label)));

            if ($normalized === $label || $normalized === $labelWithoutNote
                || ($withoutNote !== '' && $withoutNote === $labelWithoutNote)) {
                return $field;
            }
        }

        return null;
    }

    /**
     * Read and map data from Excel file
     */
    public function readAndMapData(ImportBatch $batch): array
    {
        try {
            $filePath = Storage::path($batch->stored_filename);
            $spreadsheet = IOFactory::load($filePath);
            $worksheet = $spreadsheet->getActiveSheet();

            $mappingConfig = $batch->mapping_config ?? [];
            $ignoredFields = $this->ignoredFields();
            $data = [];
            $rowIndex = 1; // Start from 1 (header row)

            foreach ($worksheet->getRowIterator(2) as $row) { // Skip header row
                $rowIndex++;
                $cellIterator = $row->getCellIterator();
                $cellIterator->setIterateOnlyExistingCells(false);

                $rowData = [];
                $mappedData = [];

                foreach ($cellIterator as $cell) {
                    $column = $cell->getColumn();

                    // Get calculated value if it's a formula, otherwise get the raw value
                    try {
                        $value = $cell->getCalculatedValue();
                    } catch (\Exception $e) {
                        // If calculation fails, fallback to raw value
                        $value = $cell->getValue();
                    }

                    // Store original data
                    $rowData[$column] = $value;

                    // Map to database field if configured
                    if (isset($mappingConfig[$column])) {
                        $dbField = $mappingConfig[$column];
                        if ($dbField && $dbField !== 'skip' && ! in_array($dbField, $ignoredFields, true)) {
                            $mappedData[$dbField] = $this->formatValue($value, $dbField);
                        }
                    }
                }

                // Skip empty rows
                if (! empty(array_filter($mappedData))) {
                    $data[] = [
                        'row_index' => $rowIndex,
                        'row_data' => $rowData,
                        'mapped_data' => $mappedData,
                    ];
                }
            }

            return $data;
        } catch (Exception $e) {
            throw new Exception('Failed to read Excel data: '.$e->getMessage());
        }
    }

    /**
     * Format value based on field type
     */
    protected function formatValue($value, string $field)
    {
        if ($value === null || $value === '') {
            return null;
        }

        // Date fields
        if (in_array($field, ['efektif_mulai'])) {
            if (is_numeric($value)) {
                // Excel date serial number
                $date = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($value);

                return $date->format('Y-m-d');
            }

            return date('Y-m-d', strtotime($value));
        }

        // Numeric fields - taksiran_umur (years)
        if (in_array($field, ['taksiran_umur'])) {
            if (! is_numeric($value)) {
                return null;
            }
            // Round first to avoid decimal issues, then convert to int
            $numericValue = floatval($value);
            // Ensure positive value and reasonable range (1-100 years)
            $rounded = round(abs($numericValue));

            return ($rounded >= 1 && $rounded <= 100) ? (int) $rounded : null;
        }

        // Nilai awal - handle negative values
        if ($field === 'nilai_awal') {
            if (! is_numeric($value)) {
                return null;
            }
            // Convert negative to positive (absolute value)
            $numericValue = floatval($value);

            return abs($numericValue);
        }

        // Boolean fields
        if (in_array($field, ['harus_dicek_fisik'])) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }

        return trim($value);
    }

    /**
     * Validate and filter data
     */
    public function validateAndFilterData(ImportBatch $batch, array $data): array
    {
        $validData = [];
        $errorData = [];
        $duplicateData = [];

        foreach ($data as $item) {
            $rowIndex = $item['row_index'];
            $mappedData = $item['mapped_data'];

            // Validate required fields
            $errors = $this->filterService->validateRequiredFields($mappedData);

            if (! empty($errors)) {
                $errorData[] = [
                    'row_index' => $rowIndex,
                    'row_data' => $item['row_data'],
                    'mapped_data' => $mappedData,
                    'errors' => $errors,
                    'status' => 'error',
                ];

                continue;
            }

            // Check for duplicates
            $duplicateCheck = $this->filterService->checkDuplicate($mappedData);

            if ($duplicateCheck['is_duplicate']) {
                $duplicateData[] = [
                    'row_index' => $rowIndex,
                    'row_data' => $item['row_data'],
                    'mapped_data' => $mappedData,
                    'duplicate_key' => $duplicateCheck['key'],
                    'existing_record_id' => $duplicateCheck['existing_id'],
                    'status' => 'duplicate',
                ];

                continue;
            }

            $validData[] = [
                'row_index' => $rowIndex,
                'row_data' => $item['row_data'],
                'mapped_data' => $mappedData,
                'status' => 'valid',
            ];
        }

        return [
            'valid' => $validData,
            'errors' => $errorData,
            'duplicates' => $duplicateData,
        ];
    }

    /**
     * Process import - save valid data to database
     */
    public function processImport(ImportBatch $batch, array $validData, string $action = 'create'): array
    {
        $successCount = 0;
        $failedCount = 0;
        $updatedCount = 0;
        $results = [];

        $totalRows = count($validData);
        \Log::info('Starting import process', [
            'batch_id' => $batch->id,
            'total_rows' => $totalRows,
            'action' => $action,
        ]);

        foreach ($validData as $index => $item) {
            // Use individual transaction for each row to prevent cascading failures
            DB::beginTransaction();

            try {
                $mappedData = $this->withoutIgnoredFields($item['mapped_data']);

                // Check if this is an update action and item has existing_record_id
                $isUpdate = false;
                $existingAsset = null;

                if ($action === 'update' && isset($item['existing_record_id'])) {
                    $existingAsset = FixedAsset::find($item['existing_record_id']);
                    $isUpdate = true;
                } elseif ($action === 'update') {
                    // If action is update but no existing_record_id, check for duplicate
                    $duplicateCheck = $this->filterService->checkDuplicate($mappedData);
                    if ($duplicateCheck['is_duplicate']) {
                        $existingAsset = FixedAsset::find($duplicateCheck['existing_id']);
                        $isUpdate = true;
                    }
                }

                if ($isUpdate && $existingAsset) {
                    // Update existing record
                    // Preserve kode and kode_manual from existing record
                    $mappedData['kode'] = $existingAsset->kode;
                    $mappedData['kode_manual'] = $existingAsset->kode_manual;

                    // Resolve foreign keys and set defaults
                    $resolvedData = $this->filterService->resolveForeignKeys($mappedData);

                    $existingAsset->update($resolvedData);
                    $updatedCount++;
                    $status = 'updated';
                    $asset = $existingAsset;
                } else {
                    // Create new record
                    // Auto-generate kode if not provided
                    if (empty($mappedData['kode'])) {
                        $mappedData['kode'] = $this->generateUniqueKode();
                    }

                    // Auto-generate kode_manual if not provided (must be unique)
                    if (empty($mappedData['kode_manual'])) {
                        $mappedData['kode_manual'] = $this->generateUniqueKodeManual();
                    }

                    // Resolve foreign keys and set defaults
                    $resolvedData = $this->filterService->resolveForeignKeys($mappedData);

                    $asset = FixedAsset::create($resolvedData);
                    $successCount++;
                    $status = 'imported';
                }

                // Log success
                $logData = [
                    'import_batch_id' => $batch->id,
                    'row_index' => $item['row_index'],
                    'row_data' => $item['row_data'],
                    'mapped_data' => $resolvedData ?? $mappedData,
                    'status' => $status,
                    'processed_at' => now(),
                ];

                // Add duplicate info if this was an update
                if ($status === 'updated' && $existingAsset) {
                    $logData['existing_record_id'] = $existingAsset->id;
                    $logData['duplicate_key'] = $item['duplicate_key'] ?? 'auto-detected';
                }

                ImportLog::create($logData);

                DB::commit();

                $results[] = [
                    'row_index' => $item['row_index'],
                    'status' => 'success',
                    'id' => $asset->id,
                ];

                // Log progress every 100 rows
                if (($index + 1) % 100 === 0) {
                    $progress = round((($index + 1) / $totalRows) * 100, 2);
                    \Log::info('Import progress', [
                        'batch_id' => $batch->id,
                        'processed' => $index + 1,
                        'total' => $totalRows,
                        'progress' => $progress.'%',
                        'success' => $successCount,
                        'updated' => $updatedCount,
                        'failed' => $failedCount,
                    ]);
                }

            } catch (Exception $e) {
                DB::rollBack();
                $failedCount++;

                // Log error in separate transaction
                try {
                    DB::beginTransaction();
                    ImportLog::create([
                        'import_batch_id' => $batch->id,
                        'row_index' => $item['row_index'],
                        'row_data' => $item['row_data'],
                        'mapped_data' => $item['mapped_data'] ?? [],
                        'status' => 'error',
                        'errors' => ['message' => $e->getMessage()],
                        'processed_at' => now(),
                    ]);
                    DB::commit();
                } catch (Exception $logError) {
                    DB::rollBack();
                    // If logging fails, continue with next record
                }

                $results[] = [
                    'row_index' => $item['row_index'],
                    'status' => 'failed',
                    'error' => $e->getMessage(),
                ];
            }
        }

        // Log final summary
        \Log::info('Import process completed', [
            'batch_id' => $batch->id,
            'total_processed' => count($validData),
            'success' => $successCount,
            'failed' => $failedCount,
            'updated' => $updatedCount,
        ]);

        // Update batch statistics in final transaction
        try {
            DB::beginTransaction();
            $batch->update([
                'processed_rows' => $batch->processed_rows + count($validData),
                'success_rows' => $batch->success_rows + $successCount,
                'failed_rows' => $batch->failed_rows + $failedCount,
                'updated_rows' => $batch->updated_rows + $updatedCount,
                'status' => 'completed',
                'completed_at' => now(),
            ]);
            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            // Continue even if batch update fails
        }

        return [
            'success' => true,
            'success_count' => $successCount,
            'failed_count' => $failedCount,
            'updated_count' => $updatedCount,
            'results' => $results,
        ];
    }

    /**
     * Generate unique kode for fixed asset
     */
    protected function generateUniqueKode(): string
    {
        $prefix = 'FA';
        $date = date('Ymd');

        // Get last kode for today
        $lastAsset = FixedAsset::where('kode', 'like', $prefix.$date.'%')
            ->orderBy('kode', 'desc')
            ->first();

        if ($lastAsset) {
            // Extract sequence number and increment
            $lastSequence = (int) substr($lastAsset->kode, -4);
            $newSequence = $lastSequence + 1;
        } else {
            $newSequence = 1;
        }

        // Format: FA20250105-0001
        return $prefix.$date.'-'.str_pad($newSequence, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Generate unique kode_manual for fixed asset
     */
    protected function generateUniqueKodeManual(): string
    {
        $prefix = 'FAM';
        $date = date('Ymd');

        // Get last kode_manual for today
        $lastAsset = FixedAsset::where('kode_manual', 'like', $prefix.$date.'%')
            ->orderBy('kode_manual', 'desc')
            ->first();

        if ($lastAsset) {
            // Extract sequence number and increment
            $lastSequence = (int) substr($lastAsset->kode_manual, -4);
            $newSequence = $lastSequence + 1;
        } else {
            $newSequence = 1;
        }

        // Format: FAM20250108-0001
        return $prefix.$date.'-'.str_pad($newSequence, 4, '0', STR_PAD_LEFT);
    }
}
