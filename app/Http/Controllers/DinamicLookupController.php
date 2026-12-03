<?php

namespace App\Http\Controllers;

use App\Models\AssetCondition;
use App\Models\AssetStatus;
use App\Models\AssetType;
use App\Models\Brand;
use App\Models\Location;
use App\Models\Vendor;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lookup JSON untuk komponen async-select master data.
 * Mendukung search dan create-on-the-fly (dengan slug untuk status/kondisi).
 */
class DinamicLookupController extends Controller
{
    /**
     * @return array{0: class-string, 1: bool}|null [model, hasSlug]
     */
    protected function resolve(string $entity): ?array
    {
        return match ($entity) {
            'locations' => [Location::class, false],
            'statuses' => [AssetStatus::class, true],
            'conditions' => [AssetCondition::class, true],
            'vendors' => [Vendor::class, false],
            'brands' => [Brand::class, false],
            'types' => [AssetType::class, false],
            default => null,
        };
    }

    /**
     * GET /masters/lookup/{entity}?q=...
     */
    public function search(Request $request, string $entity)
    {
        $resolved = $this->resolve($entity);

        if (! $resolved) {
            return response()->json(['message' => 'Unknown entity'], Response::HTTP_BAD_REQUEST);
        }

        [$model] = $resolved;
        $q = trim((string) $request->query('q', ''));
        $query = $model::query()->select(['id', 'name']);

        if ($q !== '') {
            $query->where('name', 'like', '%'.$q.'%');
        }

        return response()->json([
            'data' => $query->orderBy('name')->limit(25)->get(),
        ]);
    }

    /**
     * POST /masters/lookup/{entity}
     * body: { name: string }
     */
    public function store(Request $request, string $entity)
    {
        $resolved = $this->resolve($entity);

        if (! $resolved) {
            return response()->json(['message' => 'Unknown entity'], Response::HTTP_BAD_REQUEST);
        }

        [$model, $hasSlug] = $resolved;

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2'],
        ]);

        $name = trim($data['name']);

        $existing = $model::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->select(['id', 'name'])
            ->first();

        if ($existing) {
            return response()->json(['data' => $existing], Response::HTTP_OK);
        }

        $payload = ['name' => $name];

        if ($hasSlug) {
            $slug = Str::slug($name) ?: Str::random(6);
            $base = $slug;
            $suffix = 1;

            while ($model::where('slug', $slug)->exists()) {
                $slug = $base.'-'.$suffix++;
            }

            $payload['slug'] = $slug;
        }

        $created = $model::create($payload);

        return response()->json([
            'data' => ['id' => $created->id, 'name' => $created->name],
        ], Response::HTTP_CREATED);
    }
}
