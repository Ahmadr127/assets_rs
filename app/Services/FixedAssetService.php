<?php

namespace App\Services;

use App\Models\AssetCondition;
use App\Models\AssetStatus;
use App\Models\AssetType;
use App\Models\Brand;
use App\Models\FixedAsset;
use App\Models\Location;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class FixedAssetService
{
    /**
     * Query daftar aset dengan filter yang sama seperti halaman index lama.
     */
    public function paginate(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $query = FixedAsset::with([
            'location',
            'statusRef',
            'conditionRef',
            'vendorRef',
            'brandRef',
            'typeRef',
            'picUser.unit',
        ]);

        if (! empty($filters['nama_fixed_asset'])) {
            $query->where('nama_fixed_asset', $filters['nama_fixed_asset']);
        }

        if (! empty($filters['kode'])) {
            $query->where('kode_manual', $filters['kode']);
        }

        if (! empty($filters['asset_number'])) {
            $query->where('asset_number', $filters['asset_number']);
        }

        if (! empty($filters['location_id'])) {
            $query->where('location_id', $filters['location_id']);
        }

        if (! empty($filters['asset_type_id'])) {
            $query->where('asset_type_id', $filters['asset_type_id']);
        }

        if (! empty($filters['status_id'])) {
            $query->where('status_id', $filters['status_id']);
        }

        if (! empty($filters['condition_id'])) {
            $query->where('condition_id', $filters['condition_id']);
        }

        if (! empty($filters['pic_status'])) {
            if ($filters['pic_status'] === 'linked') {
                $query->whereNotNull('pic_user_id');
            } elseif ($filters['pic_status'] === 'unlinked') {
                $query->whereNull('pic_user_id')
                    ->whereNotNull('pic')
                    ->where('pic', '<>', '');
            }
        }

        if (! empty($filters['date_from'])) {
            $query->where('efektif_mulai', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->where('efektif_mulai', '<=', $filters['date_to']);
        }

        return $query
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Opsi dropdown filter index (nilai unik + master data).
     */
    public function filterOptions(): array
    {
        return [
            'namaOptions' => FixedAsset::whereNotNull('nama_fixed_asset')
                ->where('nama_fixed_asset', '!=', '')
                ->distinct()
                ->orderBy('nama_fixed_asset')
                ->pluck('nama_fixed_asset', 'nama_fixed_asset'),
            'kodeOptions' => FixedAsset::whereNotNull('kode_manual')
                ->where('kode_manual', '!=', '')
                ->distinct()
                ->orderBy('kode_manual')
                ->pluck('kode_manual', 'kode_manual'),
            'assetNumberOptions' => FixedAsset::whereNotNull('asset_number')
                ->where('asset_number', '!=', '')
                ->distinct()
                ->orderBy('asset_number')
                ->pluck('asset_number', 'asset_number'),
            'locations' => Location::orderBy('name')->pluck('name', 'id'),
            'types' => AssetType::orderBy('name')->pluck('name', 'id'),
            'statuses' => AssetStatus::orderBy('name')->pluck('name', 'id'),
            'conditions' => AssetCondition::orderBy('name')->pluck('name', 'id'),
        ];
    }

    /**
     * Master data untuk form create/edit.
     */
    public function formData(): array
    {
        return [
            'locations' => Location::orderBy('name')->pluck('name', 'id'),
            'statuses' => AssetStatus::orderBy('name')->pluck('name', 'id'),
            'conditions' => AssetCondition::orderBy('name')->pluck('name', 'id'),
            'vendors' => Vendor::orderBy('name')->pluck('name', 'id'),
            'brands' => Brand::orderBy('name')->pluck('name', 'id'),
            'types' => AssetType::orderBy('name')->pluck('name', 'id'),
        ];
    }

    public function create(array $data): FixedAsset
    {
        return FixedAsset::create($this->prepareData($data, true));
    }

    public function update(FixedAsset $asset, array $data): FixedAsset
    {
        $asset->update($this->prepareData($data, false));

        return $asset;
    }

    public function delete(FixedAsset $asset): void
    {
        $asset->delete();
    }

    /**
     * Samakan perilaku lama: kolom legacy tetap diisi dari master terpilih,
     * PIC disimpan sebagai snapshot teks dari user aset.
     */
    private function prepareData(array $data, bool $creating): array
    {
        $data['harus_dicek_fisik'] = (bool) ($data['harus_dicek_fisik'] ?? false);

        if ($creating) {
            $data['pic'] = $this->resolvePicSnapshot($data['pic_user_id'] ?? null);
        } else {
            unset($data['pic'], $data['pic_user_id']);
        }

        unset($data['pic_user_id_text']);

        if (empty($data['tipe_fixed_asset']) && ! empty($data['asset_type_id'])) {
            $data['tipe_fixed_asset'] = AssetType::find($data['asset_type_id'])?->name;
        }

        if (empty($data['lokasi']) && ! empty($data['location_id'])) {
            $data['lokasi'] = Location::find($data['location_id'])?->name;
        }

        if (empty($data['vendor']) && ! empty($data['vendor_id'])) {
            $data['vendor'] = Vendor::find($data['vendor_id'])?->name;
        }

        if (empty($data['brand']) && ! empty($data['brand_id'])) {
            $data['brand'] = Brand::find($data['brand_id'])?->name;
        }

        return $data;
    }

    /**
     * Snapshot teks PIC dari user aset yang dipilih.
     */
    private function resolvePicSnapshot(mixed $picUserId): ?string
    {
        if (! $picUserId) {
            return null;
        }

        $user = User::find($picUserId);

        return $user ? mb_substr($user->display_name, 0, 255) : null;
    }
}
