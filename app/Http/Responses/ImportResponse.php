<?php

namespace App\Http\Responses;

use App\Models\ImportBatch;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ImportResponse extends WebResponse
{
    public function index(LengthAwarePaginator $batches): View
    {
        return $this->view('imports.index', compact('batches'));
    }

    public function uploadForm(): View
    {
        return $this->view('imports.upload');
    }

    public function mapping(ImportBatch $batch, array $headers): View
    {
        return $this->view('imports.mapping', [
            'batch' => $batch,
            'headers' => $headers,
            'availableFields' => config('imports.fields'),
        ]);
    }

    public function preview(ImportBatch $batch, array $validatedData, array $summary): View
    {
        return $this->view('imports.preview', compact('batch', 'validatedData', 'summary'));
    }

    public function progress(ImportBatch $batch, array $statistics): View
    {
        return $this->view('imports.progress', compact('batch', 'statistics'));
    }

    public function progressJson(array $statistics): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $statistics,
        ]);
    }

    public function show(ImportBatch $batch, array $statistics, LengthAwarePaginator $logs): View
    {
        return $this->view('imports.show', compact('batch', 'statistics', 'logs'));
    }

    public function downloaded(BinaryFileResponse $file): BinaryFileResponse
    {
        return $file;
    }

    public function uploaded(ImportBatch $batch): RedirectResponse
    {
        return $this->redirectToRoute(
            'imports.mapping',
            $batch,
            'File berhasil diupload. Silakan konfigurasi mapping kolom.'
        );
    }

    public function mapped(ImportBatch $batch): RedirectResponse
    {
        return $this->redirectToRoute(
            'imports.preview',
            $batch,
            'Mapping berhasil dikonfigurasi. Silakan preview data.'
        );
    }

    public function processed(ImportBatch $batch, bool $queued): RedirectResponse
    {
        return $queued
            ? $this->redirectToRoute('imports.progress', $batch, 'Import sedang diproses. Silakan tunggu...')
            : $this->redirectToRoute('imports.show', $batch, 'Import berhasil diproses!');
    }

    public function deleted(): RedirectResponse
    {
        return $this->redirectToRoute('imports.index', [], 'Batch import berhasil dihapus.');
    }

    public function cancelled(): RedirectResponse
    {
        return $this->backWithSuccess('Batch import berhasil dibatalkan.');
    }

    public function retried(ImportBatch $batch): RedirectResponse
    {
        return $this->redirectToRoute('imports.mapping', $batch, 'Batch siap untuk diproses ulang.');
    }
}
