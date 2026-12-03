<?php

namespace App\Http\Controllers;

use App\Models\FixedAsset;
use App\Models\PicAlias;
use App\Services\PicMappingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PicAliasController extends Controller
{
    public function index(Request $request): View
    {
        $query = PicAlias::query()
            ->with('user.unit')
            ->withCount('fixedAssets');

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(function ($query) use ($search) {
                $query->where('alias', 'ilike', "%{$search}%")
                    ->orWhere('normalized_alias', 'ilike', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $aliases = $query
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'mapped' THEN 1 ELSE 2 END")
            ->orderByDesc('fixed_assets_count')
            ->orderBy('alias')
            ->paginate(20)
            ->withQueryString();

        $stats = [
            'pending' => PicAlias::where('status', PicAlias::STATUS_PENDING)->count(),
            'mapped' => PicAlias::where('status', PicAlias::STATUS_MAPPED)->count(),
            'ignored' => PicAlias::where('status', PicAlias::STATUS_IGNORED)->count(),
            'assets' => FixedAsset::whereNotNull('pic')->where('pic', '<>', '')->count(),
        ];

        return view('pic-aliases.index', compact('aliases', 'stats'));
    }

    public function edit(PicAlias $picAlias): View
    {
        $picAlias->load('user.unit')->loadCount('fixedAssets');

        return view('pic-aliases.edit', compact('picAlias'));
    }

    public function update(Request $request, PicAlias $picAlias, PicMappingService $service): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([
                PicAlias::STATUS_PENDING,
                PicAlias::STATUS_MAPPED,
                PicAlias::STATUS_IGNORED,
            ])],
            'user_id' => [
                'nullable',
                'integer',
                'min:1',
                'exists:users,id',
                Rule::requiredIf($request->input('status') === PicAlias::STATUS_MAPPED),
            ],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $service->saveAlias(
            $picAlias->alias,
            isset($data['user_id']) ? (int) $data['user_id'] : null,
            $data['status'],
            $picAlias->confidence,
            $data['notes'] ?? null,
            auth()->id()
        );

        return redirect()
            ->route('pic-aliases.index')
            ->with('success', "Alias '{$picAlias->alias}' berhasil disimpan.");
    }

    public function apply(PicMappingService $service): RedirectResponse
    {
        $stats = $service->applyAll();

        return redirect()
            ->route('pic-aliases.index')
            ->with('success', "Mapping diterapkan: {$stats['aliases']} alias, {$stats['assets']} aset, {$stats['skipped']} dilewati.");
    }
}
