<?php

namespace App\Services;

use App\Models\AssetCondition;
use App\Models\AssetStatus;
use App\Models\AssetType;
use App\Models\Brand;
use App\Models\Location;
use App\Models\Vendor;

class MasterLookupService
{
    /**
     * Map field ID => [model, field teks dari form].
     *
     * @var array<string, array{0: class-string, 1: string}>
     */
    private const MAP = [
        'asset_type_id' => [AssetType::class, 'asset_type_id_text'],
        'location_id' => [Location::class, 'location_id_text'],
        'status_id' => [AssetStatus::class, 'status_id_text'],
        'condition_id' => [AssetCondition::class, 'condition_id_text'],
        'vendor_id' => [Vendor::class, 'vendor_id_text'],
        'brand_id' => [Brand::class, 'brand_id_text'],
    ];

    /**
     * Resolve master IDs dari field teks. Master baru dibuat jika belum ada
     * dan teks minimal 2 karakter.
     *
     * @return array<string, int> ID yang berhasil di-resolve/dibuat
     */
    public function resolveIds(array $data): array
    {
        $merged = [];

        foreach (self::MAP as $field => [$model, $textField]) {
            if (! empty($data[$field])) {
                continue;
            }

            $text = trim((string) ($data[$textField] ?? ''));

            if ($text === '') {
                continue;
            }

            $existing = $model::whereRaw('LOWER(name) = ?', [mb_strtolower($text)])->first();

            if ($existing) {
                $merged[$field] = $existing->id;

                continue;
            }

            if (mb_strlen($text) >= 2) {
                $merged[$field] = $model::create(['name' => $text])->id;
            }
        }

        return $merged;
    }
}
