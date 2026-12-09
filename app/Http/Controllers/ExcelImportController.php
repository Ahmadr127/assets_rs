<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExcelUploadRequest;
use App\Http\Requests\ImportConfirmationRequest;
use App\Http\Requests\MappingConfigurationRequest;
use App\Http\Responses\ImportResponse;
use App\Models\ImportBatch;
use App\Services\ImportService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Alur import aset. Controller ini hanya menerjemahkan request menjadi
 * pemanggilan `ImportService` dan mengembalikan response.
 *
 * Otorisasi kepemilikan batch ditangani `ImportBatchPolicy` lewat
 * `$this->authorize(...)`.
 */
class ExcelImportController extends Controller
{
    public function __construct(
        private readonly ImportService $service,
        private readonly ImportResponse $response,
    ) {}

    public function index(): View
    {
        return $this->response->index(
            $this->service->paginateForUser(auth()->id())
        );
    }

    public function create(): View
    {
        return $this->response->uploadForm();
    }

    /**
     * Unduh template Excel import.
     *
     * Header template dibangun dari `config('imports.fields')` sehingga
     * strukturnya tidak pernah berbeda dengan field yang bisa dipetakan.
     */
    public function downloadTemplate(): BinaryFileResponse
    {
        return Excel::download(
            new \App\Exports\ImportTemplateExport,
            'template-import-aset.xlsx'
        );
    }

    public function uploadAndDetect(ExcelUploadRequest $request): RedirectResponse
    {
        try {
            $batch = $this->service->upload(
                $request->file('file'),
                auth()->id(),
                $request->input('entity_type', 'fixed_assets')
            );
        } catch (Exception $e) {
            return $this->response->backWithError('Gagal upload file: '.$e->getMessage());
        }

        return $this->response->uploaded($batch);
    }

    public function showMapping(ImportBatch $batch): View|RedirectResponse
    {
        $this->authorize('view', $batch);

        try {
            $headers = $this->service->headers($batch);
        } catch (Exception $e) {
            return $this->response->redirectToRoute(
                'imports.index',
                [],
                null
            )->withErrors(['error' => 'Gagal membaca file: '.$e->getMessage()]);
        }

        return $this->response->mapping($batch, $headers);
    }

    public function configureMapping(MappingConfigurationRequest $request, ImportBatch $batch): RedirectResponse
    {
        $this->authorize('update', $batch);

        try {
            $this->service->saveMapping($batch, $request->input('mapping'));
        } catch (Exception $e) {
            return $this->response->backWithError('Gagal menyimpan mapping: '.$e->getMessage());
        }

        return $this->response->mapped($batch);
    }

    public function preview(ImportBatch $batch): View|RedirectResponse
    {
        $this->authorize('view', $batch);

        try {
            $result = $this->service->preview($batch);
        } catch (Exception $e) {
            return $this->response->redirectToRoute('imports.index', [], null)
                ->withErrors(['error' => 'Gagal memproses data: '.$e->getMessage()]);
        }

        return $this->response->preview($batch, $result['validatedData'], $result['summary']);
    }

    public function processImport(ImportConfirmationRequest $request, ImportBatch $batch): RedirectResponse
    {
        $this->authorize('update', $batch);

        try {
            $queued = $this->service->process($batch, $request->input('action', 'create'));
        } catch (Exception $e) {
            return $this->response->backWithError('Gagal memproses import: '.$e->getMessage());
        }

        return $this->response->processed($batch, $queued);
    }

    public function progress(ImportBatch $batch): View
    {
        $this->authorize('view', $batch);

        return $this->response->progress($batch, $this->service->statistics($batch));
    }

    public function getProgress(ImportBatch $batch): JsonResponse
    {
        $this->authorize('view', $batch);

        return $this->response->progressJson($this->service->statistics($batch));
    }

    public function downloadFilteredData(Request $request, ImportBatch $batch): BinaryFileResponse|RedirectResponse
    {
        $this->authorize('view', $batch);

        try {
            $file = $this->service->download($batch, $request->input('type', 'errors'));
        } catch (Exception $e) {
            return $this->response->backWithError('Gagal download data: '.$e->getMessage());
        }

        return $this->response->downloaded($file);
    }

    public function show(Request $request, ImportBatch $batch): View
    {
        $this->authorize('view', $batch);

        $filters = $request->only(['status', 'search', 'sort_by', 'sort_order']);

        return $this->response->show(
            $batch,
            $this->service->statistics($batch),
            $this->service->logs($batch, $filters)
        );
    }

    public function destroy(ImportBatch $batch): RedirectResponse
    {
        $this->authorize('delete', $batch);

        try {
            $this->service->delete($batch);
        } catch (Exception $e) {
            return $this->response->backWithError('Gagal menghapus batch: '.$e->getMessage());
        }

        return $this->response->deleted();
    }

    public function cancel(ImportBatch $batch): RedirectResponse
    {
        $this->authorize('update', $batch);

        try {
            $this->service->cancel($batch);
        } catch (Exception $e) {
            return $this->response->backWithError('Gagal membatalkan batch: '.$e->getMessage());
        }

        return $this->response->cancelled();
    }

    public function retry(ImportBatch $batch): RedirectResponse
    {
        $this->authorize('update', $batch);

        try {
            $this->service->retry($batch);
        } catch (Exception $e) {
            return $this->response->backWithError('Gagal retry batch: '.$e->getMessage());
        }

        return $this->response->retried($batch);
    }
}
