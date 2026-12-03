<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Base CRUD untuk master data sederhana.
 * Child mendefinisikan konfigurasi dan aturan validasi.
 */
abstract class BaseMasterController extends Controller
{
    /** @return class-string<Model> */
    abstract protected function model(): string;

    abstract protected function viewPrefix(): string;

    abstract protected function routePrefix(): string;

    /** Nama variabel view untuk item tunggal (mis. 'location'). */
    abstract protected function viewItemKey(): string;

    abstract protected function itemLabel(): string;

    /**
     * @return array<string, mixed>
     */
    abstract protected function rules(?int $id = null): array;

    protected function hasSlug(): bool
    {
        return false;
    }

    protected function indexView(): View
    {
        $items = $this->model()::orderBy('name')->paginate(15);

        return view($this->viewPrefix().'.index', compact('items'));
    }

    protected function createView(): View
    {
        return view($this->viewPrefix().'.create');
    }

    protected function storeModel(Request $request): RedirectResponse
    {
        $data = $this->prepareData($request->validate($this->rules()));
        $this->model()::create($data);

        return redirect()
            ->route($this->routePrefix().'.index')
            ->with('success', $this->itemLabel().' berhasil ditambahkan');
    }

    protected function editView(Model $item): View
    {
        return view($this->viewPrefix().'.edit', [$this->viewItemKey() => $item]);
    }

    protected function updateModel(Request $request, Model $item): RedirectResponse
    {
        $data = $this->prepareData($request->validate($this->rules($item->getKey())));
        $item->update($data);

        return redirect()
            ->route($this->routePrefix().'.index')
            ->with('success', $this->itemLabel().' berhasil diperbarui');
    }

    protected function destroyModel(Model $item): RedirectResponse
    {
        $item->delete();

        return redirect()
            ->route($this->routePrefix().'.index')
            ->with('success', $this->itemLabel().' berhasil dihapus');
    }

    protected function prepareData(array $data): array
    {
        if ($this->hasSlug() && empty($data['slug']) && ! empty($data['name'])) {
            $data['slug'] = Str::slug($data['name']);
        }

        return $data;
    }
}
